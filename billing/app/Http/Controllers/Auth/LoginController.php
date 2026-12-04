<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\LicenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class LoginController extends Controller
{
    use \App\Http\Controllers\Concerns\VerifiesTurnstile;

    public function showLoginForm()
    {
        $turnstileEnabled = $this->isTurnstileEnabled();
        $turnstileSiteKey = $turnstileEnabled ? $this->turnstileSiteKey() : '';

        if (!$turnstileEnabled) {
            $this->generateCaptcha();
        }

        $licenseStatus = app(LicenseService::class)->status();
        return view('auth.login', compact('licenseStatus', 'turnstileEnabled', 'turnstileSiteKey'));
    }

    public function login(Request $request)
    {
        $turnstileEnabled = $this->isTurnstileEnabled();

        if ($turnstileEnabled) {
            $request->validate([
                'login'                    => 'required|string',
                'password'                 => 'required|string',
                'cf-turnstile-response'    => 'required|string',
            ], [
                'cf-turnstile-response.required' => 'Verifikasi Turnstile wajib diselesaikan.',
            ]);

            if (!$this->verifyTurnstile($request->input('cf-turnstile-response'), $request->ip())) {
                return back()
                    ->withErrors(['login' => 'Verifikasi Turnstile gagal. Silakan coba lagi.'])
                    ->withInput($request->except('password'));
            }
        } else {
            $request->validate([
                'login'    => 'required|string',
                'password' => 'required|string',
                'captcha'  => 'required|integer',
            ], [
                'captcha.required' => 'Jawaban verifikasi wajib diisi.',
                'captcha.integer'  => 'Jawaban verifikasi harus berupa angka.',
            ]);

            if ((int) $request->captcha !== (int) session('captcha_answer')) {
                $this->generateCaptcha();
                return back()
                    ->withErrors(['captcha' => 'Jawaban verifikasi salah.'])
                    ->withInput($request->except('password', 'captcha'));
            }
        }

        // Rate limiting: maks 5 percobaan per 2 menit per IP + username
        $rateLimitKey = 'login_' . sha1($request->ip() . '|' . strtolower((string) $request->input('login')));
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            if (!$turnstileEnabled) $this->generateCaptcha();
            return back()
                ->withErrors(['login' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik."])
                ->withInput($request->except('password', 'captcha'));
        }

        $login     = $request->input('login');
        $field     = str_contains($login, '@') ? 'email' : 'username';
        $loginData = [$field => $login, 'password' => $request->input('password'), 'is_active' => true];

        // KEAMANAN LOGIN (opsional; null = alur lama): akun terkunci → tolak, 2FA → verifikasi dulu
        // sebelum sesi login dibuat. Lihat App\Support\Features\Security\LoginFlow.
        if ($securityStep = \App\Support\Features\Security\LoginFlow::beforeAttempt($request, $field, (string) $login, $loginData)) {
            if (!$turnstileEnabled) $this->generateCaptcha();
            return $securityStep;
        }

        if (Auth::attempt($loginData, $request->boolean('remember'))) {
            RateLimiter::clear($rateLimitKey);
            $request->session()->regenerate();
            $user = Auth::user();
            $user->update(['last_login' => now(), 'last_login_ip' => $request->ip()]);
            \App\Services\ActivityLogger::logLogin($user);

            // Redirect berdasarkan role. Teknisi/Gudang/Reseller murni (tanpa role admin) masuk portal masing-masing.
            // Force-load roles agar tidak terkena cache spatie (record baru dibuat).
            $user->load('roles');
            $target = route('dashboard');

            if ($user->isPortalOnly()) {
                // Untuk portal-only user, paksa ke portal — abaikan url.intended yang mungkin ke /admin
                $request->session()->forget('url.intended');
                return redirect($user->portalRedirectPath());
            }

            // Bersihkan url.intended kalau menunjuk ke endpoint AJAX/JSON.
            // Skenario: session expire saat notif bell auto-polling /staff-notif-api,
            // middleware Authenticate menyimpan URL itu, lalu login → user dilempar
            // ke JSON endpoint, bukan dashboard.
            $intended = $request->session()->get('url.intended');
            if ($intended && $this->isNonNavigableUrl($intended)) {
                $request->session()->forget('url.intended');
            }

            return redirect()->intended($target);
        }

        RateLimiter::hit($rateLimitKey, 120); // decay 2 menit
        if (!$turnstileEnabled) $this->generateCaptcha();
        return back()
            ->withErrors(['login' => 'Username/email atau password salah.'])
            ->withInput($request->except('password', 'captcha'));
    }

    public function logout(Request $request)
    {
        \App\Services\ActivityLogger::logLogout(Auth::user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login')->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => '0',
        ]);
    }

    private function generateCaptcha(): void
    {
        $a = rand(1, 20);
        $b = rand(1, 20);
        session(['captcha_a' => $a, 'captcha_b' => $b, 'captcha_answer' => $a + $b]);
    }

    /**
     * Cek apakah URL itu termasuk endpoint AJAX/JSON yang tidak masuk akal jadi
     * landing page setelah login. Dipakai untuk membuang `url.intended` palsu
     * yang ter-set oleh fetch JS (notif bell, pppoe-traffic polling, dll.) saat
     * session expire.
     */
    public static function isNonNavigableUrl(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $patterns = [
            '#^/?api/#i',                  // /api/anything
            '#-api(/|$)#i',                // /staff-notif-api, /xxx-api/yyy
            '#/(qr-image|qr|local-status|local-logout)$#i', // WhatsApp polling
            '#/(pppoe-traffic|pppoe-session|remote-modem|ping)$#i', // Customer monitor polling
            '#/(wa-progress|wa-clear-progress|wa-status)$#i', // WA bulk progress polling
            '#/(traffic|status|live-status)$#i',
            '#\.json$#i',
            '#/csrf-token$#i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $path)) return true;
        }
        return false;
    }
}
