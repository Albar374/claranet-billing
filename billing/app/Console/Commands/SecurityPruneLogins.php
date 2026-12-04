<?php

namespace App\Console\Commands;

use App\Support\Features\Security\LoginAudit;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\TrustedDevice;
use Illuminate\Console\Command;

/**
 * KEAMANAN LOGIN — hapus riwayat login lebih tua dari security_login_retention_days (default 180)
 * dan perangkat tepercaya 2FA yang sudah kedaluwarsa. Tabel di koneksi mysql (sama dengan User).
 */
class SecurityPruneLogins extends Command
{
    protected $signature = 'security:prune-logins {--days= : Override jumlah hari (default setting security_login_retention_days)}';
    protected $description = 'Hapus riwayat login lama & perangkat tepercaya 2FA yang kedaluwarsa';

    public function handle(): int
    {
        if (!Security::ready()) {
            $this->info('Tabel Keamanan Login belum ada — lewati.');
            return self::SUCCESS;
        }
        $days = $this->option('days') !== null ? max(1, (int) $this->option('days')) : Security::retentionDays();
        $n = LoginAudit::prune($days);
        $d = TrustedDevice::where('expires_at', '<', now())->delete();
        $this->info("Riwayat login > {$days} hari dihapus: {$n}. Perangkat tepercaya kedaluwarsa dihapus: {$d}.");
        return self::SUCCESS;
    }
}
