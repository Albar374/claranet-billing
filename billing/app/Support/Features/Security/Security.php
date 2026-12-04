<?php

namespace App\Support\Features\Security;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * KEAMANAN LOGIN ADMIN — pengaturan & saklar.
 *
 *  Bagian A: 2FA opsional per user (TOTP aplikasi authenticator / OTP WhatsApp) + kode pemulihan,
 *            wajib untuk role tertentu (dengan masa tenggang), kunci akun setelah N password salah.
 *  Bagian B: riwayat login (login_events), sesi aktif & paksa logout, peringatan login perangkat baru.
 *
 * Semua setting berawalan security_ (grup "security"), semuanya MATI secara default:
 *  - security_2fa_enabled = 0        → tidak ada tantangan 2FA sama sekali (login persis seperti sebelumnya)
 *  - security_lockout_attempts = 0   → tidak ada kunci akun
 *  - security_login_history_enabled = 0 → tidak mencatat login_events
 *  - security_login_alert = 0        → tidak ada peringatan perangkat baru
 * 2FA hanya berlaku untuk login WEB pada rilis ini — login token aplikasi staf (StaffApiController) tidak berubah.
 */
final class Security
{
    public const GROUP = 'security';
    public const MENU = 'security.index';

    public const DEFAULTS = [
        'security_2fa_enabled'            => '0',
        'security_2fa_required_roles'     => '',
        'security_2fa_grace_days'         => '7',
        'security_2fa_required_since'     => '',
        'security_2fa_wa_enabled'         => '1',
        'security_2fa_remember_days'      => '30',
        'security_lockout_attempts'       => '0',
        'security_lockout_minutes'        => '15',
        'security_login_history_enabled'  => '0',
        'security_login_alert'            => '0',
        'security_login_alert_wa_numbers' => '',
        'security_login_retention_days'   => '180',
    ];

    public const LABELS = [
        'security_2fa_enabled'            => 'Keamanan: 2FA aktif (master)',
        'security_2fa_required_roles'     => 'Keamanan: role wajib 2FA (pisah koma)',
        'security_2fa_grace_days'         => 'Keamanan: masa tenggang wajib 2FA (hari)',
        'security_2fa_required_since'     => 'Keamanan: wajib 2FA berlaku sejak',
        'security_2fa_wa_enabled'         => 'Keamanan: izinkan OTP WhatsApp',
        'security_2fa_remember_days'      => 'Keamanan: ingat perangkat (hari, 0 = mati)',
        'security_lockout_attempts'       => 'Keamanan: kunci akun setelah N password salah (0 = mati)',
        'security_lockout_minutes'        => 'Keamanan: lama kunci akun (menit)',
        'security_login_history_enabled'  => 'Keamanan: catat riwayat login',
        'security_login_alert'            => 'Keamanan: peringatan login perangkat/IP baru',
        'security_login_alert_wa_numbers' => 'Keamanan: nomor WA owner untuk peringatan login admin',
        'security_login_retention_days'   => 'Keamanan: simpan riwayat login (hari)',
    ];

    private static ?bool $ready = null;

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    public static function raw(string $key): string
    {
        try {
            return (string) Setting::get($key, self::DEFAULTS[$key] ?? '');
        } catch (\Throwable) {
            return (string) (self::DEFAULTS[$key] ?? '');
        }
    }

    /** Tabel fitur sudah dimigrasi (di koneksi mysql, tempat User berada)? */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::connection('mysql')->hasTable('user_security')
                    && Schema::connection('mysql')->hasTable('login_events')
                    && Schema::connection('mysql')->hasTable('security_trusted_devices');
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$ready;
    }

    public static function flushCache(): void
    {
        self::$ready = null;
    }

    public static function twoFactorEnabled(): bool
    {
        return self::raw('security_2fa_enabled') === '1' && self::ready();
    }

    public static function lockoutAttempts(): int
    {
        return max(0, min(100, (int) self::raw('security_lockout_attempts')));
    }

    public static function lockoutMinutes(): int
    {
        return max(1, min(1440, (int) self::raw('security_lockout_minutes') ?: 15));
    }

    public static function lockoutEnabled(): bool
    {
        return self::lockoutAttempts() > 0 && self::ready();
    }

    public static function historyEnabled(): bool
    {
        return self::raw('security_login_history_enabled') === '1' && self::ready();
    }

    /** Peringatan perangkat baru butuh riwayat login sebagai pembanding. */
    public static function alertEnabled(): bool
    {
        return self::raw('security_login_alert') === '1' && self::historyEnabled();
    }

    public static function rememberDays(): int
    {
        return max(0, min(90, (int) self::raw('security_2fa_remember_days')));
    }

    public static function retentionDays(): int
    {
        return max(7, min(3650, (int) self::raw('security_login_retention_days') ?: 180));
    }

    public static function graceDays(): int
    {
        return max(0, min(90, (int) self::raw('security_2fa_grace_days')));
    }

    /** OTP via WhatsApp boleh dipakai: diizinkan di pengaturan & gateway WA siap. */
    public static function waOtpAllowed(): bool
    {
        return self::raw('security_2fa_wa_enabled') === '1' && \App\Support\Features\OwnerReport::waReady();
    }

    /** Nama role wajib 2FA (lowercase). */
    public static function requiredRoles(): array
    {
        $out = [];
        foreach (preg_split('/[,;\r\n]+/', self::raw('security_2fa_required_roles')) ?: [] as $r) {
            $r = mb_strtolower(trim($r));
            if ($r !== '') $out[$r] = $r;
        }
        return array_values($out);
    }

    /** Batas akhir masa tenggang wajib 2FA (null = belum berlaku / belum ditentukan). */
    public static function graceEndsAt(): ?Carbon
    {
        $since = trim(self::raw('security_2fa_required_since'));
        if ($since === '') return null;
        try {
            return Carbon::parse($since)->addDays(self::graceDays());
        } catch (\Throwable) {
            return null;
        }
    }

    public static function isAdminUser(User $user): bool
    {
        try {
            return $user->isDeveloper() || $user->hasRole(User::ADMIN_ROLES);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Pengaturan bertipe untuk halaman admin. */
    public static function settings(): array
    {
        return [
            'security_2fa_enabled'            => self::raw('security_2fa_enabled') === '1',
            'security_2fa_required_roles'     => self::raw('security_2fa_required_roles'),
            'security_2fa_grace_days'         => self::graceDays(),
            'security_2fa_required_since'     => self::raw('security_2fa_required_since'),
            'security_2fa_wa_enabled'         => self::raw('security_2fa_wa_enabled') === '1',
            'security_2fa_remember_days'      => self::rememberDays(),
            'security_lockout_attempts'       => self::lockoutAttempts(),
            'security_lockout_minutes'        => self::lockoutMinutes(),
            'security_login_history_enabled'  => self::raw('security_login_history_enabled') === '1',
            'security_login_alert'            => self::raw('security_login_alert') === '1',
            'security_login_alert_wa_numbers' => self::raw('security_login_alert_wa_numbers'),
            'security_login_retention_days'   => self::retentionDays(),
        ];
    }

    public static function saveSettings(array $data): void
    {
        $set = fn (string $k, string $v, string $type = 'text') => Setting::set($k, $v, self::LABELS[$k], $type, self::GROUP);

        foreach (['security_2fa_enabled', 'security_2fa_wa_enabled', 'security_login_history_enabled', 'security_login_alert'] as $k) {
            $set($k, !empty($data[$k]) ? '1' : '0', 'boolean');
        }
        $nums = [
            'security_2fa_grace_days' => [0, 90], 'security_2fa_remember_days' => [0, 90],
            'security_lockout_attempts' => [0, 100], 'security_lockout_minutes' => [1, 1440],
            'security_login_retention_days' => [7, 3650],
        ];
        foreach ($nums as $k => [$min, $max]) {
            if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') {
                $set($k, (string) max($min, min($max, (int) $data[$k])), 'number');
            }
        }

        $oldRoles = self::requiredRoles();
        $roles = collect(preg_split('/[,;\r\n]+/', (string) ($data['security_2fa_required_roles'] ?? '')) ?: [])
            ->map(fn ($r) => trim((string) $r))->filter()->unique()->implode(', ');
        $set('security_2fa_required_roles', $roles);
        // Masa tenggang dihitung sejak daftar role wajib berubah (atau pertama kali diisi).
        $newRoles = self::requiredRoles();
        sort($oldRoles);
        sort($newRoles);
        if ($newRoles === []) {
            $set('security_2fa_required_since', '');
        } elseif ($newRoles !== $oldRoles || self::raw('security_2fa_required_since') === '') {
            $set('security_2fa_required_since', now()->toDateTimeString());
        }

        if (array_key_exists('security_login_alert_wa_numbers', $data)) {
            $set('security_login_alert_wa_numbers', trim((string) $data['security_login_alert_wa_numbers']));
        }
    }
}
