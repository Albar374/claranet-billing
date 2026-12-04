<?php

namespace App\Support\Features\Security;

use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout as LockoutEvent;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Riwayat login (login_events) dari event auth Laravel (guard web) + hook aplikasi staf,
 * penghitung kunci akun (Failed), dan peringatan login dari perangkat / jaringan baru.
 * Semua listener dibungkus try/catch — kegagalan fitur ini TIDAK boleh menggagalkan login.
 * Tidak pernah menyimpan password / kode OTP; yang dicatat hanya identitas login, IP, user agent.
 */
final class LoginAudit
{
    private const IMPERSONATION_KEY = 'developer.impersonation.impersonator_id';

    /** Dipanggil sekali dari AppServiceProvider::boot(). */
    public static function registerListeners(): void
    {
        Event::listen(Login::class, [self::class, 'onLogin']);
        Event::listen(Failed::class, [self::class, 'onFailed']);
        Event::listen(Logout::class, [self::class, 'onLogout']);
        Event::listen(LockoutEvent::class, [self::class, 'onLockout']);
    }

    private static function isWebGuard(?string $guard): bool
    {
        return $guard === null || $guard === 'web';
    }

    private static function impersonating(): bool
    {
        try {
            $route = (string) (request()->route()?->getName() ?? '');
            return str_starts_with($route, 'developer.impersonation') || $route === 'users.impersonate'
                || (request()->hasSession() && request()->session()->has(self::IMPERSONATION_KEY));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function onLogin(Login $e): void
    {
        try {
            if (!self::isWebGuard($e->guard) || !$e->user instanceof User) return;
            // Login ulang lewat cookie "ingat saya" = lanjutan sesi, bukan login baru.
            $guard = Auth::guard($e->guard ?: 'web');
            if (method_exists($guard, 'viaRemember') && $guard->viaRemember()) return;
            if (self::impersonating()) return;

            $user = $e->user;
            if (Security::lockoutEnabled()) Lockout::reset($user);

            $request = request();
            $device = self::deviceLabel((string) $request->userAgent());
            if (Security::alertEnabled()) self::maybeAlert($user, $request, 'web', $device);
            self::record('success', $user->getKey(), $user->email ?: $user->username, 'web', $request, null, $device);

            // Masa tenggang wajib 2FA → ingatkan (toast di layout admin).
            if ($deadline = TwoFactor::graceDeadlineFor($user)) {
                if ($request->hasSession()) {
                    $request->session()->flash('warning', 'Akun Anda wajib mengaktifkan verifikasi 2 langkah (2FA) sebelum '
                        . $deadline->translatedFormat('d M Y H:i') . '. Aktifkan di menu Profil → Keamanan Akun.');
                }
            }
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit login: ' . $ex->getMessage());
        }
    }

    public static function onFailed(Failed $e): void
    {
        try {
            if (!self::isWebGuard($e->guard)) return;
            $request = request();
            $login = (string) ($e->credentials['email'] ?? $e->credentials['username'] ?? $request->input('login', ''));
            $user = $e->user instanceof User ? $e->user : null;
            self::record('failed', $user?->getKey(), $login, 'web', $request, $user ? 'Password salah' : 'Akun tidak ditemukan / nonaktif');
            Lockout::registerFailure($user, $request, 'web');
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit failed: ' . $ex->getMessage());
        }
    }

    public static function onLogout(Logout $e): void
    {
        try {
            if (!self::isWebGuard($e->guard) || !$e->user instanceof User || self::impersonating()) return;
            self::record('logout', $e->user->getKey(), $e->user->email ?: $e->user->username, 'web', request());
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit logout: ' . $ex->getMessage());
        }
    }

    public static function onLockout(LockoutEvent $e): void
    {
        try {
            $r = $e->request;
            self::record('locked', null, (string) $r->input('login', $r->input('email', '')), 'web', $r, 'Pembatasan percobaan (throttle)');
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit lockout: ' . $ex->getMessage());
        }
    }

    /**
     * Hook login aplikasi staf (StaffApiController::login) — hanya mencatat, perilaku login tidak berubah.
     */
    public static function recordStaffApp(?User $user, bool $success, Request $request, string $login): void
    {
        try {
            if (!Security::historyEnabled()) return;
            $device = trim((string) $request->input('device', ''));
            $device = $device !== '' ? Str::limit('Aplikasi Staf · ' . $device, 120, '') : self::deviceLabel((string) $request->userAgent());
            if ($success && $user) {
                if (Security::alertEnabled()) self::maybeAlert($user, $request, 'staff-app', $device);
                self::record('success', $user->getKey(), $login, 'staff-app', $request, null, $device);
            } else {
                self::record('failed', $user?->getKey(), $login, 'staff-app', $request,
                    $user ? 'Password salah / akun nonaktif' : 'Akun tidak ditemukan', $device);
            }
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit staff-app: ' . $ex->getMessage());
        }
    }

    /** Tulis satu baris riwayat (no-op bila riwayat login mati). */
    public static function record(string $event, ?int $userId, ?string $login, string $channel = 'web', ?Request $request = null, ?string $note = null, ?string $device = null): void
    {
        if (!Security::historyEnabled()) return;
        try {
            $ua = $request ? (string) $request->userAgent() : '';
            LoginEvent::create([
                'user_id'    => $userId,
                'login'      => $login !== null ? Str::limit($login, 191, '') : null,
                'event'      => $event,
                'channel'    => $channel,
                'ip'         => $request?->ip(),
                'user_agent' => $ua !== '' ? Str::limit($ua, 255, '') : null,
                'device'     => $device ?? ($ua !== '' ? self::deviceLabel($ua) : null),
                'note'       => $note !== null ? Str::limit($note, 191, '') : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit record: ' . $ex->getMessage());
        }
    }

    /** Label ringkas user agent: "Chrome · Windows", "Safari · iPhone", "Aplikasi Android". */
    public static function deviceLabel(string $ua): string
    {
        if ($ua === '') return 'Tidak diketahui';
        $browser = match (true) {
            (bool) preg_match('/Edg(e|A|iOS)?\//i', $ua)      => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua)           => 'Opera',
            (bool) preg_match('/SamsungBrowser/i', $ua)        => 'Samsung Internet',
            (bool) preg_match('/Firefox|FxiOS/i', $ua)         => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $ua)          => 'Chrome',
            (bool) preg_match('/Safari/i', $ua)                => 'Safari',
            (bool) preg_match('/okhttp|Dalvik/i', $ua)         => 'Aplikasi Android',
            (bool) preg_match('/curl|wget|python|Go-http|PostmanRuntime|Symfony/i', $ua) => 'Skrip/API',
            default                                            => 'Browser lain',
        };
        $os = match (true) {
            (bool) preg_match('/iPhone/i', $ua)        => 'iPhone',
            (bool) preg_match('/iPad/i', $ua)          => 'iPad',
            (bool) preg_match('/Android/i', $ua)       => 'Android',
            (bool) preg_match('/Windows/i', $ua)       => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/CrOS/i', $ua)          => 'ChromeOS',
            (bool) preg_match('/Linux/i', $ua)         => 'Linux',
            default                                    => '',
        };
        if ($browser === 'Aplikasi Android') return $browser;
        return $os !== '' ? "{$browser} · {$os}" : $browser;
    }

    /** Awalan jaringan IP (IPv4 /24, IPv6 /64) — IP dinamis dalam satu jaringan tidak dianggap baru. */
    public static function networkPrefix(?string $ip): string
    {
        $ip = (string) $ip;
        if (str_contains($ip, ':')) {
            return implode(':', array_slice(explode(':', $ip), 0, 4)) . ':';
        }
        $p = explode('.', $ip);
        return count($p) === 4 ? "{$p[0]}.{$p[1]}.{$p[2]}." : $ip;
    }

    /**
     * Peringatan login dari perangkat / jaringan baru (dipanggil SEBELUM baris login ini dicatat).
     * Login pertama user (belum ada riwayat sukses) tidak memicu peringatan — itu baseline.
     * Mengembalikan true bila peringatan dibuat.
     */
    public static function maybeAlert(User $user, Request $request, string $channel, string $device): bool
    {
        try {
            $base = LoginEvent::where('user_id', $user->getKey())->where('event', 'success');
            if (!(clone $base)->exists()) return false;
            $knownDevice = (clone $base)->where('device', $device)->exists();
            $prefix = self::networkPrefix($request->ip());
            $knownNet = $prefix !== '' && (clone $base)->where('ip', 'like', addcslashes($prefix, '%_\\') . '%')->exists();
            if ($knownDevice && $knownNet) return false;

            $what = !$knownDevice ? 'perangkat baru' : 'jaringan/IP baru';
            $when = now()->format('d/m/Y H:i');
            $via = $channel === 'staff-app' ? 'aplikasi staf' : 'web';
            $body = "Akun Anda baru saja login lewat {$via} dari {$what}: {$device}, IP {$request->ip()} ({$when}). "
                . 'Bukan Anda? Segera ganti password dan keluarkan sesi lain di Profil → Keamanan Akun.';

            $conn = (!CompanyContext::singleCompany() && (int) $user->company_id === CompanyContext::COMPANY_B)
                ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
            try {
                StaffNotification::on($conn)->create([
                    'user_id' => $user->getKey(), 'type' => 'security_login',
                    'title' => 'Login dari ' . $what, 'body' => $body, 'url' => route('profile') . '#keamanan-akun',
                ]);
            } catch (\Throwable $ex) {
                Log::warning('LoginAudit alert notif: ' . $ex->getMessage());
            }

            // Akun admin → kabari owner lewat WA (opsional).
            if (Security::isAdminUser($user) && OwnerReport::waReady()) {
                $raw = Security::raw('security_login_alert_wa_numbers');
                if (trim($raw) === '') $raw = (string) setting('owner_report_wa_numbers', '');
                $msg = "*Peringatan login admin*\n{$user->name} (" . ($user->email ?: $user->username) . ") login lewat {$via} dari {$what}.\n"
                    . "Perangkat: {$device}\nIP: {$request->ip()}\nWaktu: {$when}";
                foreach (array_slice(OwnerReport::parseNumbers($raw), 0, 5) as $n) {
                    try {
                        app(WhatsappService::class)->send($n, $msg);
                    } catch (\Throwable) {
                        // gateway gagal — abaikan, login tetap jalan
                    }
                }
            }
            return true;
        } catch (\Throwable $ex) {
            Log::warning('LoginAudit alert: ' . $ex->getMessage());
            return false;
        }
    }

    /** Hapus riwayat login lebih tua dari N hari. */
    public static function prune(?int $days = null): int
    {
        if (!Security::ready()) return 0;
        $days = $days ?? Security::retentionDays();
        $total = 0;
        do {
            $n = LoginEvent::where('created_at', '<', now()->subDays(max(1, $days)))->limit(5000)->delete();
            $total += $n;
        } while ($n >= 5000);
        return $total;
    }
}
