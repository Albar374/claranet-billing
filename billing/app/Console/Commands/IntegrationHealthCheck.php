<?php

namespace App\Console\Commands;

use App\Support\Features\IntegrationHealth\IntegrationHealth;
use Illuminate\Console\Command;

/**
 * KESEHATAN INTEGRASI: periksa payment gateway, WhatsApp, RADIUS, MikroTik, OLT, GenieACS → simpan riwayat
 * (integration_health_checks) + notifikasi staf saat status berubah ok↔fail. Dijadwalkan harian
 * (routes/console.php, jam health_daily_time). Master: setting health_enabled (default 0).
 */
class IntegrationHealthCheck extends Command
{
    protected $signature = 'integration:health {--dry-run : Hanya tampilkan hasil tanpa menyimpan / mengirim notifikasi}';
    protected $description = 'Pemeriksaan kesehatan integrasi (payment gateway, WA, RADIUS, MikroTik, OLT, GenieACS)';

    public function handle(): int
    {
        if (!IntegrationHealth::enabled()) {
            $this->warn('Kesehatan Integrasi nonaktif (setting health_enabled).');
            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            IntegrationHealth::checkAll(fn ($m) => $this->line($m));
            return self::SUCCESS;
        }
        if (!IntegrationHealth::ready()) {
            $this->warn('Tabel integration_health_checks belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $r = IntegrationHealth::run('schedule', fn ($m) => $this->line($m));
        $fail = count(array_filter($r['results'], fn ($x) => $x['status'] === 'fail'));
        $this->info(sprintf('Diperiksa %d · gagal %d · berubah status %d · notifikasi %d',
            count($r['results']), $fail, count($r['changed']), $r['notified']));
        return self::SUCCESS;
    }
}
