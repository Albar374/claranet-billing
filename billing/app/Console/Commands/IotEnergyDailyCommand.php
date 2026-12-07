<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Iot\Energy\Energy;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * MODUL PERANGKAT IoT — ENERGI: hitung kWh & biaya listrik harian per perangkat (iot_energy_daily), semua DB
 * perusahaan (A & B). Default: kemarin + kemarin lusa (data webhook yang terlambat ikut terhitung). Idempoten.
 * Setelah itu bulan yang tersentuh diposting ke Laba per POP bila iot_energy_post_profit = 1.
 *   --date=YYYY-MM-DD           satu hari
 *   --from=YYYY-MM-DD [--to=]   backfill rentang (maks 400 hari; to default kemarin)
 *   --post=YYYY-MM              hanya posting bulan tsb ke Laba per POP (tanpa hitung)
 */
class IotEnergyDailyCommand extends Command
{
    protected $signature = 'iot:energy-daily
        {--date= : Satu tanggal YYYY-MM-DD}
        {--from= : Backfill mulai tanggal YYYY-MM-DD}
        {--to= : Backfill sampai tanggal YYYY-MM-DD (default kemarin)}
        {--post= : Hanya posting bulan YYYY-MM ke Laba per POP}
        {--force : Jalankan walau saklar iot_enabled mati}';

    protected $description = 'Hitung energi (kWh) & biaya listrik harian perangkat IoT + posting ke Laba per POP — multi-DB, idempoten';

    public function handle(): int
    {
        try {
            [$from, $to] = $this->range();
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $postOnly = trim((string) $this->option('post'));
        if ($postOnly !== '' && !preg_match('/^\d{4}-\d{2}$/', $postOnly)) {
            $this->error('Format --post harus YYYY-MM.');
            return self::FAILURE;
        }

        $original = DB::getDefaultConnection();
        try {
            foreach (app(CompanyContext::class)->allConnections() as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) continue;
                    DB::connection($conn)->getPdo();
                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);
                    Energy::flush();

                    if (!Energy::ready($conn)) {
                        $this->warn("[{$conn}] Tabel energi IoT belum ada — dilewati.");
                        continue;
                    }
                    if (!$this->option('force') && !Energy::enabled()) {
                        $this->warn("[{$conn}] Modul IoT nonaktif (setting iot_enabled).");
                        continue;
                    }

                    $periods = [];
                    if ($postOnly === '') {
                        $r = Energy::computeRange($from, $to, fn ($m) => $this->line("[{$conn}] {$m}"));
                        $periods = $r['periods'];
                        $this->info("[{$conn}] {$from->toDateString()} s.d. {$to->toDateString()}: {$r['days']} hari · {$r['saved']} baris · "
                            . Energy::kwh($r['kwh']) . ' · ' . Energy::rp($r['cost']));
                    } else {
                        $periods = [$postOnly];
                    }

                    if ($postOnly !== '' || Energy::postProfitEnabled()) {
                        foreach ($periods as $p) {
                            $res = Energy::postToProfit($p);
                            $res['ok'] ? $this->info("[{$conn}] Laba per POP — {$res['message']}") : $this->warn("[{$conn}] Laba per POP — {$res['message']}");
                        }
                    }
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
            Energy::flush();
        }

        return self::SUCCESS;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(): array
    {
        $parse = function (?string $v, string $opt): ?Carbon {
            $v = trim((string) $v);
            if ($v === '') return null;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new \InvalidArgumentException("Format --{$opt} harus YYYY-MM-DD.");
            try {
                return Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
            } catch (\Throwable) {
                throw new \InvalidArgumentException("Tanggal --{$opt} tidak valid.");
            }
        };
        $yesterday = now()->subDay()->startOfDay();
        if ($d = $parse($this->option('date'), 'date')) return [$d, $d->copy()];
        if ($f = $parse($this->option('from'), 'from')) return [$f, $parse($this->option('to'), 'to') ?? $yesterday];
        return [$yesterday->copy()->subDay(), $yesterday];
    }
}
