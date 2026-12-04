<?php

namespace App\Console\Commands;

use App\Support\Features\Backup\BackupAuto;
use Illuminate\Console\Command;

/**
 * BACKUP OTOMATIS: terapkan retensi (N harian + N mingguan + N bulanan per perusahaan), hapus salinan offsite
 * lama (bila backup_offsite_prune), bersihkan riwayat gagal lama & file sementara. Juga dijalankan otomatis
 * di akhir backup:run. Dijadwalkan harian (gate backup_auto_enabled).
 */
class BackupPrune extends Command
{
    protected $signature = 'backup:prune';
    protected $description = 'Backup Otomatis: terapkan retensi backup lama (lokal + offsite)';

    public function handle(): int
    {
        if (!BackupAuto::ready()) {
            $this->warn('Tabel backup_runs belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $n = BackupAuto::prune(fn ($m) => $this->line($m));
        $this->info("Retensi selesai: {$n} backup dihapus.");
        return self::SUCCESS;
    }
}
