<?php

namespace App\Console\Commands;

use App\Support\Features\Capacity\Capacity;
use Illuminate\Console\Command;

/**
 * KAPASITAS JARINGAN: notifikasi staf bila ODP/ODC naik level (aman → hampir penuh → penuh).
 * Dijadwalkan harian (routes/console.php). Master: capacity_enabled + capacity_notify_enabled (default 0).
 */
class CapacityCheck extends Command
{
    protected $signature = 'capacity:check {--dry-run : Hanya hitung tanpa menyimpan / mengirim notifikasi}';
    protected $description = 'Peringatan kapasitas port ODP/ODC hampir penuh / penuh ke staf (hanya saat level naik)';

    public function handle(): int
    {
        $s = Capacity::settings();
        if (!$s['capacity_enabled'] || !$s['capacity_notify_enabled']) {
            $this->warn('Notifikasi Kapasitas Jaringan nonaktif (setting capacity_enabled / capacity_notify_enabled).');
            return self::SUCCESS;
        }
        if (!Capacity::ready()) {
            $this->warn('Tabel capacity_alert_marks belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');
        $r = Capacity::runAlerts($dry);
        $this->info(sprintf('%sNaik level %d · kembali aman %d · notifikasi staf %d',
            $dry ? '[DRY-RUN] ' : '', $r['raised'], $r['cleared'], $r['users']));
        return self::SUCCESS;
    }
}
