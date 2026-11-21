<?php

namespace App\Console\Commands;

use App\Services\RadiusService;
use Illuminate\Console\Command;

/**
 * Bersihkan ghost session di radacct: baris terbuka ganda per-username (Accounting-Stop
 * hilang) → tutup semua kecuali yang terbaru. Opsi --stale=N juga menutup baris open
 * yang interim-update-nya basi > N menit.
 *
 * Pakai: php artisan radius:close-ghosts [--stale=30]
 */
class RadiusCloseGhostSessions extends Command
{
    protected $signature = 'radius:close-ghosts {--stale=0 : tutup juga baris open yg tak update > N menit}';
    protected $description = 'Tutup ghost/duplicate session di radacct (user tampak online dobel)';

    public function handle(): int
    {
        $radius = app(RadiusService::class);
        if (!$radius->enabled()) { $this->error('RADIUS tidak aktif.'); return self::FAILURE; }
        $stale = (int) $this->option('stale');
        $r = $radius->closeGhostSessions($stale);
        $this->info("Ghost session ditutup: {$r['duplicates']} duplikat" . ($stale > 0 ? ", {$r['stale']} basi (>{$stale} mnt)" : '') . '.');
        return self::SUCCESS;
    }
}
