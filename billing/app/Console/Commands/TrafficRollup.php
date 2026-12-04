<?php

namespace App\Console\Commands;

use App\Support\Features\Traffic\TrafficCollector;
use App\Support\Features\Traffic\UplinkTraffic;
use Illuminate\Console\Command;

/**
 * MONITORING TRAFIK UPLINK: rollup sampel per menit → per jam (avg/max/p95, idempoten) lalu hapus sampel mentah
 * > traffic_raw_days (default 7) dan rollup > traffic_hourly_days (default 400). Tiap jam.
 * Tetap berjalan walau traffic_enabled mati supaya retensi tetap terjaga (tabel kosong = no-op).
 */
class TrafficRollup extends Command
{
    protected $signature = 'traffic:rollup {--no-prune : Lewati penghapusan data lama}';
    protected $description = 'Rollup trafik uplink per jam + retensi data lama';

    public function handle(): int
    {
        if (!UplinkTraffic::ready()) {
            $this->warn('Tabel uplink_interfaces belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $r = TrafficCollector::rollup(fn ($m) => $this->line($m));
        $msg = sprintf('Rollup: %d interface · %d jam', $r['interfaces'], $r['hours']);
        if (!$this->option('no-prune')) {
            $p = TrafficCollector::prune();
            $msg .= sprintf(' · hapus sampel %d · hapus rollup %d', $p['raw'], $p['hourly']);
        }
        $this->info($msg);
        return self::SUCCESS;
    }
}
