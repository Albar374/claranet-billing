<?php
namespace App\Console\Commands;

use App\Models\CustomerRxHistory;
use App\Models\OnuData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rekam redaman ONU semua pelanggan ber-data OLT ke customer_rx_histories, lalu
 * hapus rekaman yang lebih tua dari 1 bulan.
 *
 * Dijadwalkan tgl 1, 5, 10, 15, 20, 25 (routes/console.php). Sumber = onu_data
 * (di-pin ke DB A, dipakai bersama A & B) hasil sinkron OLT; pelanggan dibaca per
 * DB perusahaan. Idempoten: upsert per (customer_id, recorded_on).
 */
class RecordCustomerRxHistory extends Command
{
    protected $signature = 'customers:record-rx-history
                            {--force : Rekam walau hari ini bukan tanggal jadwal}
                            {--date= : Tanggal rekaman (Y-m-d), default hari ini}';

    protected $description = 'Rekam riwayat redaman ONU pelanggan (tgl 1,5,10,15,20,25) & hapus data > 1 bulan';

    public function handle(): int
    {
        $date = $this->option('date') ? \Carbon\Carbon::parse($this->option('date')) : now();

        if (!$this->option('force') && !in_array((int) $date->day, CustomerRxHistory::RECORD_DAYS, true)) {
            $this->info("Tanggal {$date->toDateString()} bukan jadwal perekaman — lewati (pakai --force untuk memaksa).");
            return self::SUCCESS;
        }

        $cutoff = now()->subMonth()->toDateString();

        foreach (['mysql', 'mysql_b'] as $conn) {
            try {
                if (!Schema::connection($conn)->hasTable('customer_rx_histories')) continue;
            } catch (\Throwable $e) {
                continue; // koneksi B tak tersedia
            }

            $saved = 0;
            DB::connection($conn)->table('customers')
                ->whereNotNull('olt_device_id')
                ->whereNotNull('olt_port')->where('olt_port', '!=', '')
                ->whereNotNull('olt_ont_id')->where('olt_ont_id', '!=', '')
                ->select('id', 'olt_device_id', 'olt_port', 'olt_ont_id')
                ->orderBy('id')
                ->chunk(500, function ($customers) use ($conn, $date, &$saved) {
                    $onus = OnuData::whereIn('olt_device_id', $customers->pluck('olt_device_id')->unique()->values())
                        ->whereIn('port', $customers->pluck('olt_port')->map(fn ($v) => (string) $v)->unique()->values())
                        ->whereIn('onu_id', $customers->pluck('olt_ont_id')->map(fn ($v) => (string) $v)->unique()->values())
                        ->get(['olt_device_id', 'port', 'onu_id', 'rx_power', 'tx_power', 'status', 'last_synced_at'])
                        ->keyBy(fn ($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);

                    $now  = now();
                    $rows = [];
                    foreach ($customers as $c) {
                        $o = $onus[$c->olt_device_id . '|' . $c->olt_port . '|' . $c->olt_ont_id] ?? null;
                        if (!$o) continue; // ONU tak ada di data monitoring
                        $rows[] = [
                            'customer_id' => $c->id,
                            'recorded_on' => $date->toDateString(),
                            'rx_power'    => $o->rx_power,
                            'tx_power'    => $o->tx_power,
                            'onu_status'  => $o->status,
                            'synced_at'   => $o->last_synced_at,
                            'created_at'  => $now,
                            'updated_at'  => $now,
                        ];
                    }
                    if ($rows) {
                        DB::connection($conn)->table('customer_rx_histories')->upsert(
                            $rows, ['customer_id', 'recorded_on'],
                            ['rx_power', 'tx_power', 'onu_status', 'synced_at', 'updated_at']
                        );
                        $saved += count($rows);
                    }
                });

            $pruned = DB::connection($conn)->table('customer_rx_histories')->where('recorded_on', '<', $cutoff)->delete();
            $this->info("[{$conn}] direkam {$saved} pelanggan, dihapus {$pruned} rekaman sebelum {$cutoff}.");
        }

        return self::SUCCESS;
    }
}
