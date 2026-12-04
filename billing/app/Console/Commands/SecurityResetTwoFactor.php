<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Features\Security\Lockout;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\TwoFactor;
use Illuminate\Console\Command;

/**
 * KEAMANAN LOGIN — jalan darurat bila admin/Developer kehilangan HP authenticator atau akunnya terkunci:
 *   php artisan security:reset-2fa admin@domain.com            → matikan 2FA + hapus perangkat tepercaya + buka kunci
 *   php artisan security:reset-2fa admin --unlock              → hanya buka kunci akun (2FA tetap)
 * Argumen boleh email atau username. Tidak pernah menampilkan secret / kode.
 */
class SecurityResetTwoFactor extends Command
{
    protected $signature = 'security:reset-2fa {email : Email atau username akun} {--unlock : Hanya buka kunci akun, 2FA tidak diubah}';
    protected $description = 'Reset 2FA (dan buka kunci) akun admin — jalan darurat bila terkunci';

    public function handle(): int
    {
        if (!Security::ready()) {
            $this->error('Tabel Keamanan Login belum dimigrasi (php artisan migrate).');
            return self::FAILURE;
        }
        $login = trim((string) $this->argument('email'));
        $user = User::where('email', $login)->orWhere('username', $login)->first();
        if (!$user) {
            $this->error("User '{$login}' tidak ditemukan.");
            return self::FAILURE;
        }

        if ($this->option('unlock')) {
            Lockout::unlock($user);
            $this->info("Kunci akun {$user->name} ({$user->email}) dibuka.");
            return self::SUCCESS;
        }

        TwoFactor::adminReset($user);
        $this->info("2FA {$user->name} ({$user->email}) direset & kunci akun dibuka. Login cukup dengan password, lalu aktifkan 2FA lagi di Profil.");
        return self::SUCCESS;
    }
}
