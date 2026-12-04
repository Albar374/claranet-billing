<?php

namespace App\Support\Features\Security;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sesi web aktif (SESSION_DRIVER=database → tabel sessions di koneksi sesi) & paksa logout.
 *
 * Paksa logout (admin) / keluar dari perangkat lain (user):
 *  - hapus baris sessions milik user (driver database);
 *  - ganti remember_token (UPDATE langsung, tanpa observer — token tidak masuk log audit);
 *  - opsional cabut token Sanctum aplikasi staf (personal_access_tokens) & perangkat tepercaya 2FA.
 */
final class Sessions
{
    public static function usesDatabase(): bool
    {
        return config('session.driver') === 'database';
    }

    private static function sessionConnection(): string
    {
        return (string) (config('session.connection') ?: 'mysql');
    }

    private static function table()
    {
        return DB::connection(self::sessionConnection())->table((string) config('session.table', 'sessions'));
    }

    /** Daftar sesi aktif user (terbaru dulu). id sesi TIDAK dikirim ke view — hanya ref hash. */
    public static function listFor(User $user, ?string $currentId = null): array
    {
        if (!self::usesDatabase()) return [];
        try {
            $lifetime = (int) config('session.lifetime', 120);
            $rows = self::table()->where('user_id', $user->getKey())
                ->where('last_activity', '>=', now()->subMinutes(max(1, $lifetime))->getTimestamp())
                ->orderByDesc('last_activity')->limit(50)
                ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
        } catch (\Throwable) {
            return [];
        }
        return $rows->map(fn ($r) => [
            'ref'           => self::ref((string) $r->id),
            'ip'            => $r->ip_address,
            'device'        => LoginAudit::deviceLabel((string) $r->user_agent),
            'last_activity' => Carbon::createFromTimestamp((int) $r->last_activity),
            'current'       => $currentId !== null && hash_equals((string) $r->id, $currentId),
        ])->all();
    }

    public static function ref(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    /** Akhiri satu sesi lain milik user berdasarkan ref. */
    public static function destroyByRef(User $user, string $ref, ?string $currentId): bool
    {
        if (!self::usesDatabase()) return false;
        try {
            foreach (self::table()->where('user_id', $user->getKey())->pluck('id') as $id) {
                $id = (string) $id;
                if ($currentId !== null && hash_equals($id, $currentId)) continue;
                if (hash_equals(self::ref($id), $ref)) {
                    self::table()->where('id', $id)->delete();
                    return true;
                }
            }
        } catch (\Throwable) {
        }
        return false;
    }

    /** Hapus semua sesi DB user kecuali $exceptId. */
    public static function deleteSessions(User $user, ?string $exceptId = null): int
    {
        if (!self::usesDatabase()) return 0;
        try {
            $q = self::table()->where('user_id', $user->getKey());
            if ($exceptId) $q->where('id', '!=', $exceptId);
            return $q->delete();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Ganti remember_token di DB (tanpa event model). Mengembalikan token baru. */
    public static function rotateRememberToken(User $user): string
    {
        $token = Str::random(60);
        DB::connection($user->getConnectionName() ?: 'mysql')->table($user->getTable())
            ->where($user->getKeyName(), $user->getKey())
            ->update(['remember_token' => $token]);
        $user->setRememberToken($token);
        $user->syncOriginalAttribute('remember_token');
        return $token;
    }

    public static function revokeAppTokens(User $user): int
    {
        try {
            return method_exists($user, 'tokens') ? (int) $user->tokens()->delete() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Keluar dari semua perangkat lain (user sendiri). Password WAJIB sudah diverifikasi pemanggil.
     */
    public static function logoutOtherDevices(User $user, Request $request, string $password, bool $includeApp = false): void
    {
        $guard = Auth::guard('web');
        $hadRecaller = method_exists($guard, 'getRecallerName') && $request->cookies->has($guard->getRecallerName());

        $token = self::rotateRememberToken($user);
        if (self::usesDatabase()) {
            self::deleteSessions($user, $request->session()->getId());
        } else {
            // Driver non-database: tidak bisa menghapus sesi lain secara langsung — pakai mekanisme Laravel
            // (efektif bila middleware AuthenticateSession dipasang).
            try {
                $guard->logoutOtherDevices($password);
            } catch (\Throwable) {
            }
        }
        // Pertahankan "ingat saya" di perangkat INI dengan token baru (format recaller Laravel: id|token|hash).
        if ($hadRecaller && method_exists($guard, 'getRecallerName')) {
            Cookie::queue(Cookie::make($guard->getRecallerName(), $user->getKey() . '|' . $token . '|' . $user->getAuthPassword(), 576000));
        }
        TwoFactor::forgetDevices($user);
        if ($includeApp) self::revokeAppTokens($user);
        LoginAudit::record('logout', $user->getKey(), $user->email ?: $user->username, 'web', $request, 'Keluar dari semua perangkat lain');
    }

    /** Paksa logout user lain (admin): semua sesi web, remember-me, token aplikasi staf & perangkat tepercaya. */
    public static function forceLogout(User $user, ?User $actor = null, ?Request $request = null): void
    {
        self::rotateRememberToken($user);
        self::deleteSessions($user);
        self::revokeAppTokens($user);
        TwoFactor::forgetDevices($user);
        LoginAudit::record('logout', $user->getKey(), $user->email ?: $user->username, 'web', $request,
            'Paksa logout oleh ' . ($actor?->name ?? 'sistem'));
    }
}
