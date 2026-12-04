<?php

namespace App\Support\Features\Security;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Perekat LoginController ↔ 2FA / kunci akun.
 *
 * beforeAttempt() dipanggil LoginController SEBELUM Auth::attempt():
 *  - akun terkunci (fitur kunci aktif) → tolak tanpa memeriksa password;
 *  - 2FA aktif & password benar & user ber-2FA (perangkat belum tepercaya) / wajib enrol → JANGAN login;
 *    simpan "login tertunda" di sesi (user id + remember) lalu arahkan ke halaman verifikasi.
 * Mengembalikan null = lanjutkan alur login lama apa adanya (selalu null saat semua fitur mati).
 */
final class LoginFlow
{
    public const PENDING = 'security.pending_login';
    public const PENDING_TTL = 600; // 10 menit untuk menyelesaikan verifikasi
    public const MAX_CODE_ATTEMPTS = 5;

    public static function beforeAttempt(Request $request, string $field, string $login, array $credentials): ?RedirectResponse
    {
        $lockOn = Security::lockoutEnabled();
        $tfaOn = Security::twoFactorEnabled();
        if (!$lockOn && !$tfaOn) return null;

        try {
            if ($lockOn) {
                $candidate = User::where($field, $login)->first();
                if ($lock = Lockout::activeLock($candidate)) {
                    LoginAudit::record('locked', $candidate->getKey(), $login, 'web', $request, 'Percobaan login saat akun terkunci');
                    return back()
                        ->withErrors(['login' => 'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi dalam '
                            . Lockout::minutesLeft($lock) . ' menit atau hubungi admin.'])
                        ->withInput($request->except('password', 'captcha'));
                }
            }

            if (!$tfaOn) return null;

            $guard = Auth::guard('web');
            if (!$guard->validate($credentials)) return null; // password salah → alur lama (event Failed, rate limit)
            $user = method_exists($guard, 'getLastAttempted') ? $guard->getLastAttempted() : null;
            if (!$user instanceof User) return null;

            $mode = null;
            if (TwoFactor::hasTwoFactor($user)) {
                if (!TwoFactor::isTrustedDevice($user, $request)) $mode = 'challenge';
            } elseif (TwoFactor::mustEnrollNow($user)) {
                $mode = 'enroll';
            }
            if ($mode === null) return null;

            $request->session()->regenerate();
            $request->session()->put(self::PENDING, [
                'uid'      => $user->getKey(),
                'remember' => $request->boolean('remember'),
                'mode'     => $mode,
                'at'       => time(),
                'tries'    => 0,
            ]);
            return redirect()->route($mode === 'enroll' ? 'login.2fa.setup' : 'login.2fa');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('LoginFlow: ' . $e->getMessage());
            return null;
        }
    }

    /** Login tertunda yang masih berlaku: [array data, User] atau null. */
    public static function pending(Request $request): ?array
    {
        $p = $request->session()->get(self::PENDING);
        if (!is_array($p) || empty($p['uid'])) return null;
        if ((time() - (int) ($p['at'] ?? 0)) > self::PENDING_TTL) {
            $request->session()->forget(self::PENDING);
            return null;
        }
        $user = User::where('id', $p['uid'])->where('is_active', true)->first();
        if (!$user) {
            $request->session()->forget(self::PENDING);
            return null;
        }
        return [$p, $user];
    }

    /** Catat satu kode salah; true bila batas percobaan habis (login tertunda dibatalkan). */
    public static function registerWrongCode(Request $request, User $user): bool
    {
        $p = (array) $request->session()->get(self::PENDING, []);
        $p['tries'] = (int) ($p['tries'] ?? 0) + 1;
        LoginAudit::record('2fa_failed', $user->getKey(), $user->email ?: $user->username, 'web', $request, "Kode salah ({$p['tries']}×)");
        Lockout::registerFailure($user, $request, 'web');
        if ($p['tries'] >= self::MAX_CODE_ATTEMPTS) {
            $request->session()->forget(self::PENDING);
            return true;
        }
        $request->session()->put(self::PENDING, $p);
        return false;
    }

    public static function cancel(Request $request): void
    {
        $request->session()->forget(self::PENDING);
    }

    /** Selesaikan login setelah 2FA lolos — sama seperti cabang sukses LoginController::login(). */
    public static function complete(Request $request, User $user, bool $remember, string $note): RedirectResponse
    {
        $request->session()->forget(self::PENDING);
        Auth::guard('web')->login($user, $remember); // event Login → riwayat + reset penghitung kunci
        $request->session()->regenerate();
        LoginAudit::record('2fa_success', $user->getKey(), $user->email ?: $user->username, 'web', $request, $note);

        $user->update(['last_login' => now(), 'last_login_ip' => $request->ip()]);
        \App\Services\ActivityLogger::logLogin($user);

        $user->load('roles');
        if ($user->isPortalOnly()) {
            $request->session()->forget('url.intended');
            return redirect($user->portalRedirectPath());
        }
        $intended = $request->session()->get('url.intended');
        if ($intended && LoginController::isNonNavigableUrl($intended)) {
            $request->session()->forget('url.intended');
        }
        return redirect()->intended(route('dashboard'));
    }
}
