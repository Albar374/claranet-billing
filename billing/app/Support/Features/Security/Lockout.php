<?php

namespace App\Support\Features\Security;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Kunci akun: N password salah (security_lockout_attempts, 0 = mati) → akun dikunci M menit
 * (security_lockout_minutes). Penghitung direset saat login berhasil; kegagalan yang lebih tua dari
 * M menit tidak dihitung berturut-turut. Admin bisa membuka kunci (halaman Keamanan Login) dan
 * `php artisan security:reset-2fa {email} --unlock` tersedia sebagai jalan darurat.
 * Saat fitur mati, kunci yang tersisa diabaikan (tidak ada efek apa pun).
 */
final class Lockout
{
    /** Status kunci aktif untuk user (null = tidak terkunci / fitur mati). */
    public static function activeLock(?User $user): ?UserSecurity
    {
        if (!$user || !Security::lockoutEnabled()) return null;
        $s = TwoFactor::state($user);
        return ($s && $s->isLocked()) ? $s : null;
    }

    public static function minutesLeft(UserSecurity $s): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($s->locked_until, false) / 60));
    }

    /**
     * Catat satu kegagalan (password / kode 2FA salah). Mengembalikan true bila akun BARU SAJA dikunci.
     */
    public static function registerFailure(?User $user, ?Request $request = null, string $channel = 'web'): bool
    {
        if (!$user || !Security::lockoutEnabled()) return false;
        $s = TwoFactor::stateOrNew($user);
        if ($s->isLocked()) return false;

        $window = Security::lockoutMinutes();
        $streak = ($s->last_failed_at && $s->last_failed_at->gt(now()->subMinutes($window))) ? (int) $s->failed_logins : 0;
        $streak++;
        $s->last_failed_at = now();

        if ($streak >= Security::lockoutAttempts()) {
            $s->failed_logins = 0;
            $s->locked_until = now()->addMinutes($window);
            $s->save();
            LoginAudit::record('locked', $user->getKey(), $user->email ?: $user->username, $channel, $request,
                "Terkunci {$window} menit setelah {$streak}× gagal");
            return true;
        }
        $s->failed_logins = $streak;
        $s->save();
        return false;
    }

    /** Login berhasil → reset penghitung (hanya query bila memang ada yang perlu direset). */
    public static function reset(User $user): void
    {
        if (!Security::ready()) return;
        UserSecurity::where('user_id', $user->getKey())
            ->where(fn ($q) => $q->where('failed_logins', '>', 0)->orWhereNotNull('locked_until'))
            ->update(['failed_logins' => 0, 'locked_until' => null, 'updated_at' => now()]);
    }

    public static function unlock(User $user): void
    {
        self::reset($user);
    }
}
