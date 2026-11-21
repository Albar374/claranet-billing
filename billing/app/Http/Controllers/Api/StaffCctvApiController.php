<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Cctv\CctvClient;
use App\Services\Cctv\CctvSso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * API aplikasi MySkynet: sesi CCTV (SSO). Aplikasi memanggil mesin CCTV langsung ke
 * `base_url` (proxy nginx /cctv-engine) memakai token mesin yang dicetak di sini.
 * Kontrak: docs/cctv-contract.md §7.
 */
class StaffCctvApiController extends Controller
{
    /** Permission menu CCTV — punya salah satu = boleh membuka CCTV di aplikasi. */
    public const PERMISSIONS = [
        'cctv.dashboard', 'cctv.live.index', 'cctv.playback.index', 'cctv.events.index',
        'cctv.cameras.index', 'cctv.access.index', 'cctv.settings.index',
    ];

    public function session(Request $request)
    {
        $user = $request->user();
        abort_unless(self::allowed($user), 403, 'Akun Anda tidak memiliki akses CCTV.');

        $ttl   = (int) config('cctv.token_ttl', 43200);
        $token = CctvSso::token($user, $ttl);
        $role  = CctvSso::role($user);

        $host   = rtrim($request->getSchemeAndHttpHost(), '/');
        $rtc    = \App\Http\Controllers\CctvController::rtcPath();

        return response()->json([
            'enabled'  => (bool) config('cctv.enabled', true),
            'online'   => self::online(),
            'base_url' => $host . '/' . trim((string) config('cctv.public_path', '/cctv-engine'), '/'),
            // Live view WebRTC (go2rtc): POST {rtc_url}/api/webrtc?src=..&token=.. (null = mati).
            'rtc_url'  => $rtc !== null ? $host . '/' . trim($rtc, '/') : null,
            'token'    => $token,
            'exp'      => now()->addSeconds($ttl)->timestamp,
            'role'     => $role,
            'can'      => [
                'edit_cameras' => in_array($role, ['admin', 'teknisi'], true),
                'ptz'          => in_array($role, ['admin', 'teknisi'], true),
                'playback'     => StaffApiController::canMenu($user, 'cctv.playback.index'),
            ],
        ]);
    }

    /** Fitur CCTV aktif & user punya salah satu permission CCTV. */
    public static function allowed(User $user): bool
    {
        if (!config('cctv.enabled', true) || !class_exists(CctvSso::class)) {
            return false;
        }
        foreach (self::PERMISSIONS as $p) {
            if (StaffApiController::canMenu($user, $p)) {
                return true;
            }
        }

        return false;
    }

    /** Cek kesehatan mesin (cepat, di-cache 30 detik). Gagal/timeout = offline, bukan error. */
    private static function online(): bool
    {
        return Cache::remember('cctv:app:online', 30, function () {
            try {
                // health() tidak pernah melempar; hasilnya {enabled, configured, online, message, data}.
                return (bool) (app(CctvClient::class)->health()['online'] ?? false);
            } catch (\Throwable) {
                return false;
            }
        });
    }
}
