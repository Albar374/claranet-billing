<?php

namespace App\Console\Commands;

use App\Support\Features\Backup\BackupAuto;
use Illuminate\Console\Command;

/**
 * BACKUP OTOMATIS: backup database semua perusahaan + offsite + retensi + notifikasi gagal.
 * Dijadwalkan tiap 5 menit (routes/console.php, gate backup_auto_enabled); command sendiri memeriksa
 * apakah slot jadwal (backup_auto_frequency/time/weekday) sudah jatuh tempo. --now = jalankan segera
 * (abaikan jadwal & saklar; untuk admin server).
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--now : Jalankan sekarang tanpa menunggu jadwal (juga saat fitur nonaktif)}';
    protected $description = 'Backup Otomatis: dump database semua perusahaan (gzip/enkripsi) + salinan offsite + retensi';

    public function handle(): int
    {
        if (!BackupAuto::ready()) {
            $this->warn('Tabel backup_runs belum ada. Jalankan php artisan migrate.');
            return self::SUCCESS;
        }
        $now = (bool) $this->option('now');
        if (!$now) {
            if (!BackupAuto::enabled()) {
                $this->warn('Backup Otomatis nonaktif (setting backup_auto_enabled).');
                return self::SUCCESS;
            }
            if (!BackupAuto::isDue()) {
                $this->line('Belum jadwal backup. Berikutnya: ' . BackupAuto::nextSlot()->format('Y-m-d H:i') . ' WIB');
                return self::SUCCESS;
            }
        }
        $r = BackupAuto::runAll($now ? 'manual' : 'schedule', null, fn ($m) => $this->line($m));
        if ($r['locked']) {
            $this->warn('Backup lain sedang berjalan.');
            return self::SUCCESS;
        }
        $fail = count(array_filter($r['runs'], fn ($x) => !$x || $x->status !== 'success'));
        $this->info(sprintf('Selesai: %d koneksi, %d gagal.', count($r['runs']), $fail));
        return $fail ? self::FAILURE : self::SUCCESS;
    }
}
