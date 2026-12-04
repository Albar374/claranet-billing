<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Security\LoginFlow;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\Totp;
use App\Support\Features\Security\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Halaman verifikasi 2FA saat login web (user BELUM login — data di sesi "login tertunda"):
 *  - challenge : masukkan kode authenticator / OTP WA / kode pemulihan;
 *  - setup     : role wajib 2FA & masa tenggang habis → enrol dulu sebelum login selesai.
 * Maks 5 kode salah per login tertunda (lalu harus login ulang); tiap kode salah juga dihitung
 * ke kunci akun bila fitur kunci aktif.
 */
class TwoFactorChallengeController extends Controller
{
    private const ENROLL_SECRET = 'security.login_enroll_secret';

    private function pendingOrBack(Request $request, string $mode): ?array
    {
        if (!Security::twoFactorEnabled()) {
            LoginFlow::cancel($request);
            return null;
        }
        $p = LoginFlow::pending($request);
        if (!$p || ($p[0]['mode'] ?? '') !== $mode) return null;
        // Akun terkunci di tengah verifikasi (kode salah berulang) → batalkan login tertunda.
        if (\App\Support\Features\Security\Lockout::activeLock($p[1])) {
            LoginFlow::cancel($request);
            return null;
        }
        return $p;
    }

    private function expired()
    {
        return redirect()->route('login')->withErrors(['login' => 'Sesi verifikasi berakhir. Silakan login kembali.']);
    }

    public function show(Request $request)
    {
        if (!$p = $this->pendingOrBack($request, 'challenge')) return $this->expired();
        [, $user] = $p;
        $state = TwoFactor::state($user);
        return view('features.security.challenge', [
            'mode'        => 'challenge',
            'method'      => $state?->two_factor_method,
            'canWa'       => Security::waOtpAllowed() && TwoFactor::phoneFor($user) !== null,
            'maskedPhone' => TwoFactor::maskPhone(TwoFactor::phoneFor($user)),
            'rememberDays'=> Security::rememberDays(),
            'userName'    => $user->name,
        ]);
    }

    public function verify(Request $request)
    {
        if (!$p = $this->pendingOrBack($request, 'challenge')) return $this->expired();
        [$pending, $user] = $p;
        $request->validate(['code' => 'required|string|max:32']);

        $used = TwoFactor::verifyChallenge($user, (string) $request->input('code'));
        if ($used === null) {
            if (LoginFlow::registerWrongCode($request, $user)) {
                return redirect()->route('login')->withErrors(['login' => 'Terlalu banyak kode salah. Silakan login ulang.']);
            }
            return back()->withErrors(['code' => 'Kode verifikasi salah atau sudah kedaluwarsa.']);
        }

        if ($request->boolean('remember_device')) TwoFactor::rememberDevice($user, $request);
        $note = ['totp' => 'Kode aplikasi authenticator', 'wa' => 'OTP WhatsApp', 'recovery' => 'Kode pemulihan'][$used];
        $resp = LoginFlow::complete($request, $user, (bool) ($pending['remember'] ?? false), $note);
        if ($used === 'recovery') {
            $left = TwoFactor::state($user)?->recoveryCodesLeft() ?? 0;
            $resp->with('warning', "Anda masuk memakai kode pemulihan. Sisa kode: {$left}. Buat kode baru di Profil → Keamanan Akun bila hampir habis.");
        }
        return $resp;
    }

    public function sendWa(Request $request)
    {
        if (!$p = $this->pendingOrBack($request, 'challenge')) return $this->expired();
        [, $user] = $p;
        [$ok, $msg] = TwoFactor::sendOtp($user, 'login');
        return back()->with($ok ? 'info' : 'otp_error', $msg);
    }

    public function cancel(Request $request)
    {
        LoginFlow::cancel($request);
        $request->session()->forget(self::ENROLL_SECRET);
        return redirect()->route('login');
    }

    // ── Enrol wajib saat login ──────────────────────────────────────────────

    public function setup(Request $request)
    {
        if (!$p = $this->pendingOrBack($request, 'enroll')) return $this->expired();
        [, $user] = $p;
        $secret = $this->enrollSecret($request);
        $url = TwoFactor::otpauthUrl($user, $secret);
        return view('features.security.challenge', [
            'mode'        => 'enroll',
            'secret'      => $secret,
            'otpauthUrl'  => $url,
            'qr'          => Totp::qrDataUri($url),
            'canWa'       => Security::waOtpAllowed() && TwoFactor::phoneFor($user) !== null,
            'maskedPhone' => TwoFactor::maskPhone(TwoFactor::phoneFor($user)),
            'userName'    => $user->name,
        ]);
    }

    public function setupConfirm(Request $request)
    {
        if (!$p = $this->pendingOrBack($request, 'enroll')) return $this->expired();
        [$pending, $user] = $p;
        $data = $request->validate(['method' => 'required|in:totp,wa', 'code' => 'required|string|max:10']);

        $codes = null;
        if ($data['method'] === 'totp') {
            $codes = TwoFactor::confirmTotp($user, $this->enrollSecret($request), $data['code']);
        } elseif (Security::waOtpAllowed() && TwoFactor::verifyOtp($user, 'enroll', $data['code'])) {
            $codes = TwoFactor::enableWa($user);
        }
        if ($codes === null) {
            if (LoginFlow::registerWrongCode($request, $user)) {
                return redirect()->route('login')->withErrors(['login' => 'Terlalu banyak kode salah. Silakan login ulang.']);
            }
            return back()->withErrors(['code' => 'Kode verifikasi salah. Periksa jam di HP Anda lalu coba lagi.']);
        }

        $request->session()->forget(self::ENROLL_SECRET);
        LoginFlow::complete($request, $user, (bool) ($pending['remember'] ?? false), 'Enrol 2FA wajib (' . $data['method'] . ')');
        return redirect()->to(route('profile') . '#keamanan-akun')
            ->with('security_recovery_codes', $codes)
            ->with('success', 'Verifikasi 2 langkah aktif. Simpan kode pemulihan Anda sekarang.');
    }

    public function setupSendWa(Request $request)
    {
        if (!$p = $this->pendingOrBack($request, 'enroll')) return $this->expired();
        [, $user] = $p;
        [$ok, $msg] = TwoFactor::sendOtp($user, 'enroll');
        return back()->with($ok ? 'info' : 'otp_error', $msg);
    }

    /** Secret TOTP calon (disimpan terenkripsi di sesi sampai dikonfirmasi). */
    private function enrollSecret(Request $request): string
    {
        $enc = $request->session()->get(self::ENROLL_SECRET);
        if (is_string($enc)) {
            try {
                return Crypt::decryptString($enc);
            } catch (\Throwable) {
            }
        }
        $secret = TwoFactor::newTotpSecret();
        $request->session()->put(self::ENROLL_SECRET, Crypt::encryptString($secret));
        return $secret;
    }
}
