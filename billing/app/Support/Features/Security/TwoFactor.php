<?php

namespace App\Support\Features\Security;

use App\Models\User;
use App\Models\WhatsappLog;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * 2FA per user: TOTP (aplikasi authenticator) atau OTP WhatsApp, kode pemulihan sekali pakai,
 * dan "ingat perangkat ini" (cookie terenkripsi Laravel, token disimpan sebagai hash).
 *
 * Aturan keamanan:
 *  - secret TOTP disimpan terenkripsi (cast encrypted), tidak pernah ditulis ke log;
 *  - OTP WA & kode pemulihan disimpan sebagai HMAC-SHA256 (kunci APP_KEY), dibandingkan dengan hash_equals;
 *  - OTP WA: 6 digit, berlaku 5 menit, maks 5 percobaan, kirim maks 1×/60 detik & 5×/jam per user;
 *    isi pesan di whatsapp_logs disensor setelah terkirim.
 */
final class TwoFactor
{
    public const OTP_TTL = 300;
    public const OTP_MAX_ATTEMPTS = 5;
    public const OTP_COOLDOWN = 60;
    public const OTP_MAX_PER_HOUR = 5;
    public const RECOVERY_COUNT = 8;
    public const COOKIE = 'sec_trusted_device';

    // ── Status ──────────────────────────────────────────────────────────────

    public static function state(User|int $user): ?UserSecurity
    {
        if (!Security::ready()) return null;
        $id = $user instanceof User ? $user->getKey() : $user;
        return UserSecurity::where('user_id', $id)->first();
    }

    public static function stateOrNew(User $user): UserSecurity
    {
        return UserSecurity::firstOrNew(['user_id' => $user->getKey()]);
    }

    /** User ini punya 2FA terkonfirmasi (terlepas dari saklar master). */
    public static function hasTwoFactor(User $user): bool
    {
        return (bool) self::state($user)?->hasTwoFactor();
    }

    /** Tantangan 2FA berlaku untuk user ini (master aktif + user sudah enrol). */
    public static function activeFor(User $user): bool
    {
        return Security::twoFactorEnabled() && self::hasTwoFactor($user);
    }

    /** User memegang role yang wajib 2FA. */
    public static function requiredFor(User $user): bool
    {
        if (!Security::twoFactorEnabled()) return false;
        $required = Security::requiredRoles();
        if ($required === []) return false;
        try {
            $names = $user->roles->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();
        } catch (\Throwable) {
            return false;
        }
        return array_intersect($required, $names) !== [];
    }

    /** Wajib 2FA, belum enrol, dan masa tenggang sudah lewat → harus enrol sebelum login selesai. */
    public static function mustEnrollNow(User $user): bool
    {
        if (!self::requiredFor($user) || self::hasTwoFactor($user)) return false;
        $ends = Security::graceEndsAt();
        return $ends !== null && $ends->isPast();
    }

    /** Wajib 2FA, belum enrol, masih dalam masa tenggang → batas waktunya (untuk peringatan). */
    public static function graceDeadlineFor(User $user): ?\Illuminate\Support\Carbon
    {
        if (!self::requiredFor($user) || self::hasTwoFactor($user)) return null;
        $ends = Security::graceEndsAt();
        return ($ends && $ends->isFuture()) ? $ends : null;
    }

    // ── Enrol / nonaktif ────────────────────────────────────────────────────

    public static function newTotpSecret(): string
    {
        return Totp::generateSecret();
    }

    public static function issuer(): string
    {
        $name = trim((string) (setting('company_name', '') ?: config('app.name', 'Billing')));
        return $name !== '' ? Str::limit($name, 40, '') : 'Billing';
    }

    public static function otpauthUrl(User $user, string $secret): string
    {
        return Totp::otpauthUrl($secret, (string) ($user->email ?: $user->username ?: ('user' . $user->id)), self::issuer());
    }

    /**
     * Konfirmasi enrol TOTP dengan kode dari aplikasi. Mengembalikan kode pemulihan (teks biasa,
     * ditampilkan SEKALI) atau null bila kode salah.
     */
    public static function confirmTotp(User $user, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code);
        if ($step === null) return null;
        [$plain, $hashes] = self::generateRecoveryCodes();
        $s = self::stateOrNew($user);
        $s->fill([
            'two_factor_method'         => 'totp',
            'two_factor_secret'         => $secret,
            'two_factor_confirmed_at'   => now(),
            'two_factor_recovery_codes' => $hashes,
            'totp_last_step'            => $step,
        ])->save();
        self::forgetDevices($user);
        return $plain;
    }

    /** Aktifkan 2FA metode WhatsApp (dipanggil setelah OTP enrol terverifikasi). */
    public static function enableWa(User $user): array
    {
        [$plain, $hashes] = self::generateRecoveryCodes();
        $s = self::stateOrNew($user);
        $s->fill([
            'two_factor_method'         => 'wa',
            'two_factor_secret'         => null,
            'two_factor_confirmed_at'   => now(),
            'two_factor_recovery_codes' => $hashes,
            'totp_last_step'            => null,
        ])->save();
        self::forgetDevices($user);
        return $plain;
    }

    public static function disable(User $user): void
    {
        $s = self::state($user);
        if ($s) {
            $s->fill([
                'two_factor_method' => null, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null, 'totp_last_step' => null,
            ])->save();
        }
        self::forgetDevices($user);
    }

    public static function regenerateRecoveryCodes(User $user): ?array
    {
        $s = self::state($user);
        if (!$s || !$s->hasTwoFactor()) return null;
        [$plain, $hashes] = self::generateRecoveryCodes();
        $s->two_factor_recovery_codes = $hashes;
        $s->save();
        return $plain;
    }

    // ── Verifikasi ──────────────────────────────────────────────────────────

    /**
     * Verifikasi kode tantangan login. Mengembalikan 'totp' | 'wa' | 'recovery' bila benar, null bila salah.
     * Input berformat kode pemulihan (xxxxx-xxxxx) dicek ke daftar kode pemulihan.
     */
    public static function verifyChallenge(User $user, string $input): ?string
    {
        $s = self::state($user);
        if (!$s || !$s->hasTwoFactor()) return null;
        $input = trim($input);

        if (self::looksLikeRecoveryCode($input)) {
            return self::useRecoveryCode($s, $input) ? 'recovery' : null;
        }

        if ($s->two_factor_method === 'totp' && self::verifyTotpFor($s, $input)) {
            return 'totp';
        }
        // OTP WA: metode utama 'wa', atau cadangan bila user TOTP meminta kode lewat WA.
        if (self::verifyOtp($user, 'login', $input)) {
            return 'wa';
        }
        return null;
    }

    /** Verifikasi kode TOTP milik user (dengan pencegahan pemakaian ulang langkah yang sama). */
    public static function verifyTotpFor(UserSecurity $s, string $code): bool
    {
        $secret = (string) ($s->two_factor_secret ?? '');
        if ($secret === '') return false;
        $step = Totp::verify($secret, $code, $s->totp_last_step);
        if ($step === null) return false;
        $s->totp_last_step = $step;
        $s->save();
        return true;
    }

    /** Verifikasi kode untuk aksi sensitif (nonaktifkan 2FA, kode pemulihan baru): TOTP / OTP WA / kode pemulihan. */
    public static function verifyForAction(User $user, string $input): bool
    {
        $s = self::state($user);
        if (!$s || !$s->hasTwoFactor()) return false;
        $input = trim($input);
        if (self::looksLikeRecoveryCode($input)) return self::useRecoveryCode($s, $input);
        if ($s->two_factor_method === 'totp' && self::verifyTotpFor($s, $input)) return true;
        return self::verifyOtp($user, 'action', $input);
    }

    public static function looksLikeRecoveryCode(string $input): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{5}-?[A-Za-z0-9]{5}$/', $input) && !ctype_digit($input);
    }

    // ── Kode pemulihan ──────────────────────────────────────────────────────

    /** @return array{0: string[], 1: string[]} [kode teks biasa, hash] */
    public static function generateRecoveryCodes(): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789'; // tanpa karakter ambigu (0/o, 1/l/i)
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_COUNT; $i++) {
            $c = '';
            for ($j = 0; $j < 10; $j++) $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            $plain[] = substr($c, 0, 5) . '-' . substr($c, 5);
        }
        return [$plain, array_map([self::class, 'hashCode'], $plain)];
    }

    public static function hashCode(string $code): string
    {
        $norm = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        return hash_hmac('sha256', $norm, (string) config('app.key'));
    }

    /** Pakai satu kode pemulihan (sekali pakai). Semua hash dibandingkan constant-time. */
    public static function useRecoveryCode(UserSecurity $s, string $code): bool
    {
        $hashes = is_array($s->two_factor_recovery_codes) ? $s->two_factor_recovery_codes : [];
        $needle = self::hashCode($code);
        $hit = null;
        foreach ($hashes as $i => $h) {
            if (hash_equals((string) $h, $needle) && $hit === null) $hit = $i;
        }
        if ($hit === null) return false;
        unset($hashes[$hit]);
        $s->two_factor_recovery_codes = array_values($hashes);
        $s->save();
        return true;
    }

    // ── OTP WhatsApp ────────────────────────────────────────────────────────

    public static function phoneFor(User $user): ?string
    {
        $nums = OwnerReport::parseNumbers((string) ($user->phone ?? ''));
        return $nums[0] ?? null;
    }

    public static function maskPhone(?string $phone): string
    {
        if (!$phone) return '-';
        $len = strlen($phone);
        return $len <= 6 ? str_repeat('•', $len) : substr($phone, 0, 4) . str_repeat('•', $len - 7) . substr($phone, -3);
    }

    private static function otpKey(User $user, string $purpose): string
    {
        return 'security:otp:' . $purpose . ':' . $user->getKey();
    }

    /**
     * Kirim OTP 6 digit lewat WhatsApp. $purpose: login | enroll | action.
     * @return array{0: bool, 1: string} [berhasil, pesan untuk user]
     */
    public static function sendOtp(User $user, string $purpose): array
    {
        if (!Security::waOtpAllowed()) return [false, 'OTP WhatsApp tidak tersedia (gateway WhatsApp belum siap / dinonaktifkan).'];
        $phone = self::phoneFor($user);
        if (!$phone) return [false, 'Nomor HP akun Anda belum diisi / tidak valid. Isi nomor HP di Profil atau hubungi admin.'];

        $cool = 'security:otp-cool:' . $user->getKey();
        $hour = 'security:otp-hour:' . $user->getKey();
        if (Cache::has($cool)) return [false, 'Kode baru saja dikirim. Tunggu 1 menit sebelum meminta lagi.'];
        $sent = (int) Cache::get($hour, 0);
        if ($sent >= self::OTP_MAX_PER_HOUR) return [false, 'Batas pengiriman kode tercapai. Coba lagi nanti.'];

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::otpKey($user, $purpose), ['h' => self::hashCode($code), 'n' => 0], self::OTP_TTL);
        Cache::put($cool, 1, self::OTP_COOLDOWN);
        Cache::put($hour, $sent + 1, 3600);

        $msg = "Kode verifikasi " . self::issuer() . ": *{$code}*\n"
            . "Berlaku 5 menit. JANGAN berikan kode ini kepada siapa pun, termasuk yang mengaku petugas.\n"
            . "Bukan Anda yang meminta? Segera ganti password akun Anda.";
        $ok = false;
        try {
            $ok = app(WhatsappService::class)->send($phone, $msg);
        } catch (\Throwable) {
            $ok = false;
        }
        self::redactLog($phone, $msg, $code);
        if (!$ok) {
            Cache::forget(self::otpKey($user, $purpose));
            return [false, 'Gagal mengirim kode WhatsApp. Coba lagi atau gunakan aplikasi authenticator / kode pemulihan.'];
        }
        return [true, 'Kode verifikasi dikirim ke WhatsApp ' . self::maskPhone($phone) . '.'];
    }

    /** OTP tidak boleh tersimpan utuh di whatsapp_logs. */
    private static function redactLog(string $phone, string $msg, string $code): void
    {
        try {
            WhatsappLog::where('phone', $phone)->where('message', $msg)
                ->update(['message' => str_replace($code, '******', $msg)]);
        } catch (\Throwable) {
            // tabel log tidak tersedia — abaikan
        }
    }

    /** Verifikasi OTP WA: maks 5 percobaan, sekali pakai, constant-time. */
    public static function verifyOtp(User $user, string $purpose, string $code): bool
    {
        $key = self::otpKey($user, $purpose);
        $rec = Cache::get($key);
        if (!is_array($rec)) return false;
        $code = preg_replace('/\D/', '', $code) ?? '';
        $n = (int) ($rec['n'] ?? 0) + 1;
        if ($n > self::OTP_MAX_ATTEMPTS) {
            Cache::forget($key);
            return false;
        }
        if (strlen($code) === 6 && hash_equals((string) ($rec['h'] ?? ''), self::hashCode($code))) {
            Cache::forget($key);
            return true;
        }
        if ($n >= self::OTP_MAX_ATTEMPTS) {
            Cache::forget($key);
        } else {
            Cache::put($key, ['h' => $rec['h'] ?? '', 'n' => $n], self::OTP_TTL);
        }
        return false;
    }

    // ── Perangkat tepercaya ─────────────────────────────────────────────────

    public static function rememberDevice(User $user, Request $request): void
    {
        $days = Security::rememberDays();
        if ($days <= 0) return;
        $token = Str::random(64);
        TrustedDevice::create([
            'user_id'      => $user->getKey(),
            'token_hash'   => hash('sha256', $token),
            'label'        => LoginAudit::deviceLabel((string) $request->userAgent()),
            'ip'           => $request->ip(),
            'last_used_at' => now(),
            'expires_at'   => now()->addDays($days),
        ]);
        Cookie::queue(Cookie::make(self::COOKIE, $user->getKey() . '|' . $token, $days * 1440, null, null, null, true, false, 'lax'));
    }

    public static function isTrustedDevice(User $user, Request $request): bool
    {
        if (Security::rememberDays() <= 0) return false;
        $raw = (string) $request->cookie(self::COOKIE, '');
        if ($raw === '' || !str_contains($raw, '|')) return false;
        [$uid, $token] = explode('|', $raw, 2);
        if ((int) $uid !== (int) $user->getKey() || strlen($token) < 32) return false;
        $dev = TrustedDevice::where('user_id', $user->getKey())
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();
        if (!$dev) return false;
        $dev->forceFill(['last_used_at' => now(), 'ip' => $request->ip()])->save();
        return true;
    }

    public static function forgetDevices(User $user): void
    {
        if (!Security::ready()) return;
        TrustedDevice::where('user_id', $user->getKey())->delete();
    }

    /** Reset penuh oleh admin / artisan: matikan 2FA, hapus perangkat tepercaya, buka kunci akun. */
    public static function adminReset(User $user): void
    {
        self::disable($user);
        Lockout::unlock($user);
    }
}
