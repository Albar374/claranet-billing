<?php

namespace App\Http\Controllers;

use App\Services\Cctv\CctvClient;
use App\Services\Cctv\CctvException;
use App\Services\Cctv\CctvSso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Halaman CCTV (UI Blade) — data diambil browser langsung ke mesin via /cctv-engine/api (token SSO).
 * Gerbang menu oleh CheckMenuAccess (permission = nama route); cctv.token dicek manual.
 */
class CctvController extends Controller
{
    /** Status koneksi mesin (cache 15 detik agar tiap halaman tak menunggu mesin). */
    public static function engineStatus(bool $fresh = false): array
    {
        if ($fresh) Cache::forget('cctv.engine.health');

        return Cache::remember('cctv.engine.health', 15, fn () => app(CctvClient::class)->health());
    }

    /** Prefix proxy go2rtc untuk browser (mis. "/cctv-rtc"), null bila WebRTC dimatikan. */
    public static function rtcPath(): ?string
    {
        if (!config('cctv.enabled', true) || !config('cctv.rtc_enabled', true)) {
            return null;
        }
        $path = trim((string) config('cctv.rtc_path', '/cctv-rtc'), '/');

        return $path === '' ? null : '/' . $path;
    }

    /**
     * Status WebRTC (go2rtc) dari mesin: GET /api/rtc/status → {enabled, online, version, streams}.
     * Tidak pernah melempar; endpoint tidak ada (404) / mesin mati = "tidak aktif". Cache 15 detik.
     * @return array{enabled:bool, active:bool, online:bool, version:?string, streams:?int, message:?string}
     */
    public static function rtcStatus(bool $fresh = false): array
    {
        if ($fresh) Cache::forget('cctv.rtc.status');

        return Cache::remember('cctv.rtc.status', 15, function () {
            $out = ['enabled' => static::rtcPath() !== null, 'active' => false, 'online' => false, 'version' => null, 'streams' => null, 'message' => null];
            if (!$out['enabled']) {
                $out['message'] = 'Dinonaktifkan di billing (CCTV_RTC_ENABLED=false).';
                return $out;
            }
            if (!CctvSso::enabled() || !CctvSso::configured()) {
                $out['message'] = 'Server CCTV belum dikonfigurasi.';
                return $out;
            }
            if (!(static::engineStatus()['online'] ?? false)) {
                $out['message'] = 'Server CCTV tidak terhubung.';
                return $out;
            }
            try {
                $data = app(CctvClient::class)->withTimeout(2.5)->get('/rtc/status');
            } catch (CctvException $e) {
                $out['message'] = $e->getCode() === 404
                    ? 'Tidak aktif (mesin CCTV belum mendukung WebRTC).'
                    : 'Tidak aktif: ' . $e->getMessage();
                return $out;
            } catch (\Throwable $e) {
                $out['message'] = 'Tidak aktif.';
                return $out;
            }
            if (!is_array($data)) {
                $out['message'] = 'Tidak aktif (jawaban mesin tidak dikenal).';
                return $out;
            }
            $out['active']  = (bool) ($data['enabled'] ?? false);
            $out['online']  = $out['active'] && (bool) ($data['online'] ?? false);
            $out['version'] = isset($data['version']) && is_scalar($data['version']) && $data['version'] !== '' ? (string) $data['version'] : null;
            $streams = $data['streams'] ?? null;
            $out['streams'] = is_numeric($streams) ? (int) $streams : (is_array($streams) ? count($streams) : null);
            if (!$out['active']) {
                $out['message'] = 'Tidak aktif (GO2RTC_URL mesin kosong).';
            } elseif (!$out['online']) {
                $out['message'] = 'go2rtc tidak menjawab.';
            }

            return $out;
        });
    }

    /** Data dasar untuk semua halaman CCTV (dipakai cctv._bootstrap). */
    protected function pageData(Request $request, array $extra = []): array
    {
        return array_merge(['cctvStatus' => static::engineStatus()], $extra);
    }

    public function dashboard(Request $request)
    {
        return view('cctv.dashboard', $this->pageData($request, ['rtcStatus' => static::rtcStatus()]));
    }

    public function live(Request $request)
    {
        return view('cctv.live', $this->pageData($request));
    }

    public function cameras(Request $request)
    {
        return view('cctv.cameras', $this->pageData($request));
    }

    public function playback(Request $request)
    {
        return view('cctv.playback', $this->pageData($request));
    }

    public function events(Request $request)
    {
        return view('cctv.events', $this->pageData($request));
    }

    public function settings(Request $request)
    {
        return view('cctv.settings', $this->pageData($request, [
            'rtcStatus'  => static::rtcStatus(),
            'cctvConfig' => [
                'internal_url' => config('cctv.internal_url'),
                'public_path'  => config('cctv.public_path'),
                'token_ttl'    => (int) config('cctv.token_ttl'),
                'secret_set'   => CctvSso::configured(),
                'enabled'      => CctvSso::enabled(),
                'rtc_path'     => static::rtcPath(),
            ],
        ]));
    }

    /** Token SSO baru untuk user login (dipakai CctvApi.refreshToken). */
    public function token(Request $request)
    {
        $user = $request->user();
        if (!$user || !CctvSso::hasAccess($user)) {
            return response()->json(['message' => 'Akses CCTV ditolak.'], 403);
        }
        if (!CctvSso::enabled()) {
            return response()->json(['message' => 'Fitur CCTV dinonaktifkan.'], 503);
        }
        if (!CctvSso::configured()) {
            return response()->json(['message' => 'CCTV_SSO_SECRET belum diatur.'], 503);
        }

        $token = CctvSso::token($user);

        return response()->json([
            'token' => $token,
            'exp'   => CctvSso::expiresAt($token),
            'role'  => CctvSso::role($user),
            'can'   => CctvSso::capabilities($user),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Simpan pengaturan mesin (POST /api/events/settings di mesin) — hanya role CCTV admin.
     * Body: { settings: {...ServerSettings} }. CheckMenuAccess sudah mewajibkan cctv.settings.index.edit.
     */
    public function settingsUpdate(Request $request)
    {
        $user = $request->user();
        if (CctvSso::role($user) !== 'admin') {
            return response()->json(['message' => 'Hanya admin CCTV yang boleh menyimpan pengaturan.'], 403);
        }

        $data = $request->validate(['settings' => 'required|array']);

        try {
            $result = app(CctvClient::class)->withTimeout(15)->post('/events/settings', $data['settings']);
        } catch (CctvException $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 502;
            return response()->json(['message' => $e->getMessage()], $code);
        }

        \App\Services\ActivityLogger::log('cctv', 'settings.update', 'Mengubah pengaturan server CCTV');

        return response()->json(['ok' => true, 'message' => 'Pengaturan CCTV disimpan.', 'settings' => $result]);
    }
}
