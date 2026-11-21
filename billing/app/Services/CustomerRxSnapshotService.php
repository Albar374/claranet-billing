<?php

namespace App\Services;

use App\Models\OnuData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Menyalin redaman ONU (onu_data, di-pin ke DB A & dipakai bersama) ke kolom
 * pelanggan di masing-masing DB perusahaan:
 *
 *  captureInitial() → customers.rx_initial  : HANYA bila masih kosong (redaman
 *                     pertama kali terbaca). Dipanggil setiap sinkron ONU.
 *  captureDaily()   → customers.rx_last     : ditimpa setiap sinkron penuh harian
 *                     (jadwal onu-full-sync-daily, default 03:00). Juga mengisi
 *                     rx_initial yang masih kosong.
 *
 * Ditulis via query builder (bukan Eloquent) supaya CustomerObserver / audit
 * tidak terpicu ribuan kali hanya karena angka redaman berubah.
 */
class CustomerRxSnapshotService
{
    public function captureInitial(): int
    {
        return $this->run(false);
    }

    public function captureDaily(): int
    {
        return $this->run(true);
    }

    private function run(bool $daily): int
    {
        $total = 0;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                if (!Schema::connection($conn)->hasColumn('customers', 'rx_initial')) continue;
            } catch (\Throwable $e) {
                continue; // DB B tak tersedia
            }

            DB::connection($conn)->table('customers')
                ->whereNotNull('olt_device_id')
                ->whereNotNull('olt_port')->where('olt_port', '!=', '')
                ->whereNotNull('olt_ont_id')->where('olt_ont_id', '!=', '')
                ->when(!$daily, fn ($q) => $q->whereNull('rx_initial'))
                ->select('id', 'olt_device_id', 'olt_port', 'olt_ont_id', 'rx_initial')
                ->orderBy('id')
                ->chunk(500, function ($customers) use ($conn, $daily, &$total) {
                    $onus = OnuData::whereIn('olt_device_id', $customers->pluck('olt_device_id')->unique()->values())
                        ->whereIn('port', $customers->pluck('olt_port')->map(fn ($v) => (string) $v)->unique()->values())
                        ->whereIn('onu_id', $customers->pluck('olt_ont_id')->map(fn ($v) => (string) $v)->unique()->values())
                        ->whereNotNull('rx_power')
                        ->get(['olt_device_id', 'port', 'onu_id', 'rx_power', 'last_synced_at'])
                        ->keyBy(fn ($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);

                    $now = now();
                    foreach ($customers as $c) {
                        $o = $onus[$c->olt_device_id . '|' . $c->olt_port . '|' . $c->olt_ont_id] ?? null;
                        if (!$o) continue;
                        $at  = $o->last_synced_at ?: $now;
                        $set = [];
                        if ($c->rx_initial === null) {
                            $set['rx_initial'] = $o->rx_power;
                            $set['rx_initial_at'] = $at;
                        }
                        if ($daily) {
                            $set['rx_last'] = $o->rx_power;
                            $set['rx_last_at'] = $at;
                        }
                        if ($set) {
                            DB::connection($conn)->table('customers')->where('id', $c->id)->update($set);
                            $total++;
                        }
                    }
                });
        }
        return $total;
    }

    /** Pembungkus aman untuk scheduler: kegagalan snapshot tak boleh menggagalkan sinkron ONU. */
    public static function safely(string $method): void
    {
        try {
            app(self::class)->{$method}();
        } catch (\Throwable $e) {
            Log::warning("[CustomerRxSnapshot] {$method} gagal: " . $e->getMessage());
        }
    }
}
