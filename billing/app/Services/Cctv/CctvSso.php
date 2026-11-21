<?php

namespace App\Services\Cctv;

use App\Models\User;
use App\Services\DeveloperRoleContextService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SSO billing → mesin CCTV. Format token PERSIS mesin (backend/src/core/auth.js):
 *   body = base64url(JSON payload), sig = base64url(HMAC_SHA256(body, AUTH_SECRET)), token = body.sig
 * Payload SSO membawa "sso":"billing" + exp; mesin tidak mencari user di users.json.
 */
class CctvSso
{
    /** Permission menu CCTV (read). Punya salah satu = boleh memakai CCTV. */
    public const PERMISSIONS = [
        'cctv.dashboard',
        'cctv.live.index',
        'cctv.cameras.index',
        'cctv.playback.index',
        'cctv.events.index',
        'cctv.access.index',
        'cctv.settings.index',
    ];

    public static function enabled(): bool
    {
        return (bool) config('cctv.enabled', true);
    }

    public static function configured(): bool
    {
        return trim((string) config('cctv.sso_secret')) !== '';
    }

    /** Developer (tanpa acting-as) & Administrator selalu boleh; lainnya cek permission Spatie. */
    public static function can(User $user, string $permission): bool
    {
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($user) || $user->hasRole('Administrator')) {
            return true;
        }
        try {
            return $ctx->canAccessPermission($user, $permission);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Punya minimal satu permission CCTV. */
    public static function hasAccess(User $user): bool
    {
        foreach (self::PERMISSIONS as $p) {
            if (self::can($user, $p)) return true;
        }
        return false;
    }

    /** Pemetaan role billing → role mesin: admin | teknisi | guest. */
    public static function role(User $user): string
    {
        if (self::can($user, 'cctv.settings.index.edit')) return 'admin';
        if (self::can($user, 'cctv.cameras.index.edit')) return 'teknisi';
        return 'guest';
    }

    /** Kemampuan UI (dipakai window.CCTV.can & API aplikasi). */
    public static function capabilities(User $user): array
    {
        $role = self::role($user);
        return [
            'edit_cameras' => in_array($role, ['admin', 'teknisi'], true),
            'settings'     => $role === 'admin',
            'access'       => self::can($user, 'cctv.access.index.edit'),
            'ptz'          => in_array($role, ['admin', 'teknisi'], true),
        ];
    }

    /** Grup kamera yang boleh dilihat. Kosong = semua grup. Admin selalu semua. */
    public static function allowedGroups(User $user): array
    {
        if (self::role($user) === 'admin') return [];
        try {
            if (!Schema::hasTable('cctv_user_groups')) return [];
            return DB::table('cctv_user_groups')
                ->where('user_id', $user->id)
                ->orderBy('group_id')
                ->pluck('group_id')
                ->map(fn ($g) => (string) $g)
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Token SSO untuk user login (default 12 jam). */
    public static function token(User $user, ?int $ttl = null): string
    {
        $ttl = $ttl ?? (int) config('cctv.token_ttl', 43200);
        $now = time();

        return self::sign([
            'jti'           => (string) Str::uuid(),
            'sub'           => 'billing-' . $user->id,
            'username'      => (string) ($user->username ?: ($user->email ?: ('user' . $user->id))),
            'name'          => (string) ($user->name ?: $user->username),
            'role'          => self::role($user),
            'allowedGroups' => array_values(self::allowedGroups($user)),
            'iat'           => $now,
            'exp'           => $now + max(60, $ttl),
            'sso'           => 'billing',
        ]);
    }

    /** Token sistem (admin, 5 menit) untuk panggilan server-side billing → mesin. */
    public static function systemToken(): string
    {
        $now = time();

        return self::sign([
            'jti'           => (string) Str::uuid(),
            'sub'           => 'billing-system',
            'username'      => 'billing-system',
            'name'          => 'Billing System',
            'role'          => 'admin',
            'allowedGroups' => [],
            'iat'           => $now,
            'exp'           => $now + 300,
            'sso'           => 'billing',
        ]);
    }

    /** exp (unix detik) dari token tanpa verifikasi — untuk info klien. */
    public static function expiresAt(string $token): ?int
    {
        $body = explode('.', $token)[0] ?? '';
        $data = json_decode(self::b64urlDecode($body), true);
        return is_array($data) && isset($data['exp']) ? (int) $data['exp'] : null;
    }

    public static function sign(array $payload): string
    {
        $secret = (string) config('cctv.sso_secret');
        if (trim($secret) === '') {
            throw new RuntimeException('CCTV_SSO_SECRET belum diatur.');
        }
        $body = self::b64url(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $sig  = self::b64url(hash_hmac('sha256', $body, $secret, true));

        return $body . '.' . $sig;
    }

    public static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $s): string
    {
        $pad = strlen($s) % 4;
        if ($pad) $s .= str_repeat('=', 4 - $pad);
        return (string) base64_decode(strtr($s, '-_', '+/'));
    }
}
