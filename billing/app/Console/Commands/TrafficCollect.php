<?php

namespace App\Console\Commands;

use App\Support\Features\Traffic\TrafficCollector;
use App\Support\Features\Traffic\UplinkTraffic;
use Illuminate\Console\Command;

/**
 * MONITORING TRAFIK UPLINK: baca counter byte interface uplink terdaftar dari MikroTik (RouterOS API, hanya baca)
 * → sampel bps per menit + peringatan ambang. Tiap router dibatasi traffic_router_timeout, satu putaran dibatasi
 * traffic_run_budget. Interface dipakai bersama A & B (tabel di mysql); kredensial MikroTik dibaca dari koneksi
 * perusahaan masing-masing (device_connection). Master: traffic_enabled (default 0).
 */
class TrafficCollect extends Command
{
    protected $signature = 'traffic:collect {--force : Jalankan walau traffic_enabled mati (uji manual)}';
    protected $description = 'Kumpulkan sampel trafik interface uplink dari MikroTik (tiap menit)';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        if (!$force && !UplinkTraffic::enabled()) {
            $this->warn('Monitoring trafik uplink nonaktif (setting traffic_enabled).');
            return self::SUCCESS;
        }
        if (!UplinkTraffic::ready()) {
            $this->warn('Tabel uplink_interfaces belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $r = TrafficCollector::collect(fn ($m) => $this->line($m), $force);
        $this->info(sprintf('Router %d · interface %d · sampel %d · baseline %d · gagal %d · tak ditemukan %d · ditunda %d · peringatan %d',
            $r['routers'], $r['interfaces'], $r['samples'], $r['baseline'], $r['unreachable'], $r['missing'], $r['skipped_budget'], $r['alerts']));
        return self::SUCCESS;
    }
}
