<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Unduhan APK aplikasi Android staf (MySkynet/ClaraNET — portal teknisi, absensi, HR).
 * File dibangun dari android-staff/ (`./gradlew publishApk` / `publishClaraApk`).
 * Nama file per brand = staff_app_slug() (default "myskynet"); dicari berurutan di
 * storage/app/private/staff-app/ (volume persisten, untuk APK brand lain yang di-upload
 * manual), storage/app/staff-app/, lalu public/downloads/ (APK bawaan repo).
 * Masing-masing {slug}.apk beserta {slug}.json (versi + sha256) untuk auto-update.
 */
class StaffAppController extends Controller
{
    /** Folder kandidat (urut prioritas). */
    public static function dirs(): array
    {
        return [
            storage_path('app/private/staff-app'),
            storage_path('app/staff-app'),
            public_path('downloads'),
        ];
    }

    /** Path APK aktif untuk brand server ini, atau null bila belum ada. */
    public static function apkPath(): ?string
    {
        $slug = staff_app_slug();
        foreach (self::dirs() as $dir) {
            if (is_file($dir . '/' . $slug . '.apk')) {
                return $dir . '/' . $slug . '.apk';
            }
        }
        return null;
    }

    /** Path info JSON yang berpasangan dengan APK aktif (folder yang sama). */
    public static function infoPath(): ?string
    {
        $apk = self::apkPath();
        return $apk ? substr($apk, 0, -4) . '.json' : null;
    }

    public static function available(): bool
    {
        return self::apkPath() !== null;
    }

    public function download()
    {
        $apk = self::apkPath();
        abort_unless($apk !== null, 404, 'Aplikasi staf belum tersedia.');

        return response()->download($apk, staff_app_name() . '.apk', [
            'Content-Type'  => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-cache',
        ]);
    }

    /**
     * Versi APK terbaru untuk pengecekan update di aplikasi. Path unduhan relatif,
     * karena aplikasi bisa memakai alamat server yang berbeda dengan APP_URL (mis. IP LAN).
     */
    public function version()
    {
        $apk  = self::apkPath();
        $json = self::infoPath();
        $info = $json && is_file($json)
            ? json_decode((string) file_get_contents($json), true)
            : null;
        abort_unless($apk !== null && is_array($info) && isset($info['version_code']), 404, 'Aplikasi staf belum tersedia.');

        return response()->json([
            'version_code'     => (int) $info['version_code'],
            'version_name'     => (string) ($info['version_name'] ?? ''),
            'min_version_code' => (int) ($info['min_version_code'] ?? 0),
            'notes'            => (string) ($info['notes'] ?? ''),
            'sha256'           => (string) ($info['sha256'] ?? ''),
            'size'             => filesize($apk),
            'download_path'    => '/aplikasi-staf/download',
        ])->header('Cache-Control', 'no-cache');
    }

    /**
     * Masuk web dari aplikasi MySkynet (tiket sekali-pakai dari POST /api/staff/web-session).
     * Sesi web ditandai `in_app` -> layout menyembunyikan sidebar/header (navigasi milik aplikasi).
     */
    public function sso(Request $request, string $token)
    {
        $data = strlen($token) === 64 ? Cache::pull(StaffApiController::SSO_CACHE . $token) : null;
        $user = $data ? User::find($data['user_id'] ?? 0) : null;
        if (!$user || !$user->is_active) {
            return redirect('/login')->withErrors(['login' => 'Sesi aplikasi kedaluwarsa. Buka ulang menu dari aplikasi.']);
        }

        $web = Auth::guard('web');
        if ($web->check() && $web->id() !== $user->id) {
            $web->logout();
            $request->session()->invalidate();
        }
        $web->login($user);
        $request->session()->regenerate();
        $request->session()->put('in_app', true);
        $request->session()->forget('url.intended');

        $home = $user->isPortalOnly() ? $user->portalRedirectPath() : '/';

        return redirect($data['path'] ?? $home);
    }
}
