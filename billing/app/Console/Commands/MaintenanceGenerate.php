<?php

namespace App\Console\Commands;

use App\Support\Features\Maintenance\Maintenance;
use Illuminate\Console\Command;

class MaintenanceGenerate extends Command
{
    protected $signature = 'maintenance:generate';
    protected $description = 'Perawatan Berkala: buat tugas yang jatuh tempo (H-N), tandai tugas terlambat + notifikasi teknisi/admin (semua perusahaan)';

    public function handle(): int
    {
        if ((string) setting('maintenance_enabled', '0') !== '1') {
            $this->line('Perawatan Berkala nonaktif (setting maintenance_enabled).');
            return self::SUCCESS;
        }
        $r = Maintenance::generate(fn ($m) => $this->line($m));
        $this->info(sprintf('Tugas baru %d · terlambat %d · notifikasi %d · gagal %d', $r['created'], $r['overdue'], $r['notified'], $r['failed']));
        return self::SUCCESS;
    }
}
