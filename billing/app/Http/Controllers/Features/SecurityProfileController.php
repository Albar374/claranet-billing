<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Security\LoginAudit;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\Sessions;
use App\Support\Features\Security\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/**
 * Profil → Keamanan Akun (semua user login): aktif/nonaktif 2FA, kode pemulihan baru,
 * daftar sesi aktif, keluar dari perangkat lain. Tanpa permission menu (milik akun sendiri).
 */
class SecurityProfileController extends Controller
{
    public const SETUP_SECRET = 'security.profile_setup_secret';

    private function back()
    {
        return redirect()->to(route('profile') . '#keamanan-akun');
    }

    private function fail(string $msg)
    {
        return $this->back()->withErrors(['security' => $msg], 'security');
    }

    private function guardEnabled()
    {
        if (!Security::twoFactorEnabled()) return $this->fail('Verifikasi 2 langkah belum diaktifkan oleh admin.');
        return null;
    }

    // ── TOTP ────────────────────────────────────────────────────────────────

    public function totpStart(Request $request)
    {
        if ($r = $this->guardEnabled()) return $r;
        $request->session()->put(self::SETUP_SECRET, Crypt::encryptString(TwoFactor::newTotpSecret()));
        return $this->back();
    }

    public function totpConfirm(Request $request)
    {
        if ($r = $this->guardEnabled()) return $r;
        $request->validate(['sec_code' => 'required|string|max:10']);
        $secret = self::setupSecret($request);
        if (!$secret) return $this->fail('Sesi pengaturan berakhir. Klik "Atur aplikasi authenticator" lagi.');

        $codes = TwoFactor::confirmTotp($request->user(), $secret, (string) $request->input('sec_code'));
        if ($codes === null) return $this->fail('Kode salah. Pastikan jam di HP sudah otomatis lalu coba lagi.');

        $request->session()->forget(self::SETUP_SECRET);
        LoginAudit::record('2fa_success', $request->user()->id, $request->user()->email, 'web', $request, 'Aktifkan 2FA (aplikasi authenticator)');
        return $this->back()->with('security_recovery_codes', $codes)
            ->with('success', 'Verifikasi 2 langkah (aplikasi authenticator) aktif. Simpan kode pemulihan Anda.');
    }

    public function cancelSetup(Request $request)
    {
        $request->session()->forget(self::SETUP_SECRET);
        return $this->back();
    }

    // ── WhatsApp ────────────────────────────────────────────────────────────

    public function waSend(Request $request)
    {
        $purpose = $request->input('purpose') === 'action' ? 'action' : 'enroll';
        if ($purpose === 'enroll' && ($r = $this->guardEnabled())) return $r;
        if ($purpose === 'action' && !TwoFactor::hasTwoFactor($request->user())) return $this->fail('2FA tidak aktif.');
        [$ok, $msg] = TwoFactor::sendOtp($request->user(), $purpose);
        return $ok ? $this->back()->with('success', $msg) : $this->fail($msg);
    }

    public function waConfirm(Request $request)
    {
        if ($r = $this->guardEnabled()) return $r;
        $request->validate(['sec_code' => 'required|string|max:10']);
        if (!Security::waOtpAllowed()) return $this->fail('OTP WhatsApp tidak tersedia.');
        if (!TwoFactor::verifyOtp($request->user(), 'enroll', (string) $request->input('sec_code'))) {
            return $this->fail('Kode WhatsApp salah atau kedaluwarsa.');
        }
        $codes = TwoFactor::enableWa($request->user());
        $request->session()->forget(self::SETUP_SECRET);
        LoginAudit::record('2fa_success', $request->user()->id, $request->user()->email, 'web', $request, 'Aktifkan 2FA (WhatsApp)');
        return $this->back()->with('security_recovery_codes', $codes)
            ->with('success', 'Verifikasi 2 langkah via WhatsApp aktif. Simpan kode pemulihan Anda.');
    }

    // ── Nonaktif & kode pemulihan (wajib password + kode) ───────────────────

    private function checkPasswordAndCode(Request $request): ?string
    {
        $request->validate(['sec_password' => 'required|string', 'sec_code' => 'required|string|max:32']);
        $user = $request->user();
        if (!Hash::check((string) $request->input('sec_password'), $user->password)) return 'Password saat ini salah.';
        if (!TwoFactor::verifyForAction($user, (string) $request->input('sec_code'))) return 'Kode verifikasi salah.';
        return null;
    }

    public function disable(Request $request)
    {
        $user = $request->user();
        if (!TwoFactor::hasTwoFactor($user)) return $this->back();
        if (TwoFactor::requiredFor($user)) {
            return $this->fail('Role Anda wajib memakai verifikasi 2 langkah — tidak bisa dinonaktifkan. Anda bisa mengganti metode.');
        }
        if ($err = $this->checkPasswordAndCode($request)) return $this->fail($err);
        TwoFactor::disable($user);
        return $this->back()->with('success', 'Verifikasi 2 langkah dinonaktifkan.');
    }

    public function recovery(Request $request)
    {
        if ($err = $this->checkPasswordAndCode($request)) return $this->fail($err);
        $codes = TwoFactor::regenerateRecoveryCodes($request->user());
        if ($codes === null) return $this->fail('2FA tidak aktif.');
        return $this->back()->with('security_recovery_codes', $codes)
            ->with('success', 'Kode pemulihan baru dibuat. Kode lama tidak berlaku lagi.');
    }

    public function forgetDevices(Request $request)
    {
        TwoFactor::forgetDevices($request->user());
        return $this->back()->with('success', 'Semua perangkat tepercaya dihapus — login berikutnya wajib kode 2FA.');
    }

    // ── Sesi ────────────────────────────────────────────────────────────────

    public function logoutOthers(Request $request)
    {
        $request->validate(['sec_password' => 'required|string']);
        $user = $request->user();
        if (!Hash::check((string) $request->input('sec_password'), $user->password)) {
            return $this->fail('Password saat ini salah.');
        }
        Sessions::logoutOtherDevices($user, $request, (string) $request->input('sec_password'), $request->boolean('include_app'));
        return $this->back()->with('success', 'Semua perangkat lain telah dikeluarkan.'
            . ($request->boolean('include_app') ? ' Aplikasi staf juga perlu login ulang.' : ''));
    }

    public function destroySession(Request $request)
    {
        $request->validate(['ref' => 'required|string|size:64']);
        $ok = Sessions::destroyByRef($request->user(), (string) $request->input('ref'), $request->session()->getId());
        return $ok ? $this->back()->with('success', 'Sesi diakhiri.') : $this->fail('Sesi tidak ditemukan.');
    }

    public static function setupSecret(Request $request): ?string
    {
        $enc = $request->session()->get(self::SETUP_SECRET);
        if (!is_string($enc)) return null;
        try {
            return Crypt::decryptString($enc);
        } catch (\Throwable) {
            return null;
        }
    }
}
