<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Services\IntegrasiGateway;
use App\Support\Features\AppChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Pengaturan "Chat Aplikasi & MyAssistant" (di bawah CS Online).
 * Permission lihat = cs-online.index (route cs-online.app-chat.* → menu.access),
 * aksi tulis (simpan / tes koneksi) = Administrator/Developer atau cs-online.index.edit.
 *
 * Setting (kontrak K2): cs_app_chat_enabled, cs_app_ai_engine, myassistant_base_url,
 * myassistant_api_key (terenkripsi, Setting::setSecret — tidak pernah dikirim ke HTML),
 * cs_app_greeting, cs_app_assistant_name.
 */
class AppChatSettingController extends Controller
{
    private const GROUP = 'cs';
    private const ENGINES = ['myassistant', 'billing', 'off'];

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'cs-online.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengubah pengaturan Chat Aplikasi.');
    }

    private static function apiKeySaved(): bool
    {
        try {
            return trim((string) Setting::getSecret('myassistant_api_key', '')) !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function engine(): string
    {
        if (class_exists(AppChat::class)) {
            try {
                return (string) AppChat::engine();
            } catch (\Throwable $e) {
            }
        }
        $e = strtolower(trim((string) setting('cs_app_ai_engine', '')));
        if (in_array($e, self::ENGINES, true)) return $e;
        return (trim((string) setting('myassistant_base_url', '')) !== '' && self::apiKeySaved()) ? 'myassistant' : 'billing';
    }

    public function index()
    {
        $integrasiKeySet = false;
        try {
            $integrasiKeySet = trim((string) Setting::getSecret(IntegrasiGateway::KEY_SETTING, '')) !== '';
        } catch (\Throwable $e) {
        }

        $ready = class_exists(AppChat::class);
        if ($ready) {
            try {
                $ready = AppChat::ready();
            } catch (\Throwable $e) {
                $ready = false;
            }
        }

        return view('features.app-chat.settings', [
            'enabled'         => (string) setting('cs_app_chat_enabled', '1') !== '0',
            'engine'          => self::engine(),
            'baseUrl'         => (string) setting('myassistant_base_url', ''),
            'apiKeySaved'     => self::apiKeySaved(),
            'greeting'        => (string) setting('cs_app_greeting', ''),
            'assistantName'   => (string) setting('cs_app_assistant_name', ''),
            'integrasiKeySet' => $integrasiKeySet,
            'billingUrl'      => rtrim(url('/'), '/'),
            'ready'           => $ready,
            'canManage'       => $this->canManage(),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'cs_app_chat_enabled'   => 'nullable|boolean',
            'cs_app_ai_engine'      => 'required|in:' . implode(',', self::ENGINES),
            'myassistant_base_url'  => 'nullable|url:http,https|max:255',
            'myassistant_api_key'   => 'nullable|string|max:255',
            'clear_api_key'         => 'nullable|boolean',
            'cs_app_greeting'       => 'nullable|string|max:1000',
            'cs_app_assistant_name' => 'nullable|string|max:60',
        ], [
            'myassistant_base_url.url' => 'URL MyAssistant tidak valid (contoh: https://asisten.domain.com).',
            'cs_app_ai_engine.in'      => 'Pilihan mesin AI tidak dikenal.',
        ]);

        $baseUrl = rtrim(trim((string) ($data['myassistant_base_url'] ?? '')), '/');
        $newKey  = trim((string) ($data['myassistant_api_key'] ?? ''));

        if ($data['cs_app_ai_engine'] === 'myassistant') {
            $keyAvailable = $newKey !== '' || (self::apiKeySaved() && !$request->boolean('clear_api_key'));
            if ($baseUrl === '' || !$keyAvailable) {
                return back()->withInput($request->except('myassistant_api_key'))
                    ->withErrors(['cs_app_ai_engine' => 'Mesin MyAssistant butuh URL dan API key MyAssistant.']);
            }
        }

        Setting::set('cs_app_chat_enabled', $request->boolean('cs_app_chat_enabled') ? '1' : '0', 'Chat Aplikasi — Aktif', 'text', self::GROUP);
        Setting::set('cs_app_ai_engine', $data['cs_app_ai_engine'], 'Chat Aplikasi — Mesin AI', 'text', self::GROUP);
        Setting::set('myassistant_base_url', $baseUrl, 'MyAssistant — URL', 'text', self::GROUP);
        Setting::set('cs_app_greeting', trim((string) ($data['cs_app_greeting'] ?? '')), 'Chat Aplikasi — Sapaan awal', 'text', self::GROUP);
        Setting::set('cs_app_assistant_name', trim((string) ($data['cs_app_assistant_name'] ?? '')), 'Chat Aplikasi — Nama asisten', 'text', self::GROUP);

        // API key rahasia: kosong = tidak diubah; centang "hapus" = kosongkan.
        if ($newKey !== '') {
            Setting::setSecret('myassistant_api_key', $newKey, 'MyAssistant — API key', self::GROUP);
        } elseif ($request->boolean('clear_api_key')) {
            Setting::setSecret('myassistant_api_key', '', 'MyAssistant — API key', self::GROUP);
        }

        return redirect()->route('cs-online.app-chat.settings')->with('success', 'Pengaturan Chat Aplikasi & MyAssistant disimpan.');
    }

    /** Tes koneksi ke MyAssistant memakai pengaturan TERSIMPAN (GET {base}/api/v1/status). */
    public function test()
    {
        $this->authorizeManage();

        if (class_exists(AppChat::class)) {
            try {
                $r = AppChat::testConnection();
            } catch (\Throwable $e) {
                $r = ['ok' => false, 'message' => 'Tes koneksi gagal: ' . mb_substr($e->getMessage(), 0, 150)];
            }
        } else {
            $r = $this->fallbackTest();
        }

        $ok  = (bool) ($r['ok'] ?? false);
        $msg = (string) ($r['message'] ?? ($ok ? 'Terhubung.' : 'Gagal.'));
        return redirect()->route('cs-online.app-chat.settings')
            ->with($ok ? 'success' : 'error', ($ok ? 'Tes koneksi berhasil: ' : 'Tes koneksi gagal: ') . $msg);
    }

    /** @return array{ok:bool,message:string} */
    private function fallbackTest(): array
    {
        $base = rtrim(trim((string) setting('myassistant_base_url', '')), '/');
        $key  = trim((string) Setting::getSecret('myassistant_api_key', ''));
        if ($base === '') return ['ok' => false, 'message' => 'URL MyAssistant belum diisi.'];
        if ($key === '')  return ['ok' => false, 'message' => 'API key MyAssistant belum diisi.'];
        try {
            $resp = Http::withHeaders(['X-API-Key' => $key])->acceptJson()->timeout(8)->get($base . '/api/v1/status');
            if ($resp->successful()) return ['ok' => true, 'message' => 'Terhubung ke MyAssistant.'];
            return ['ok' => false, 'message' => 'MyAssistant membalas HTTP ' . $resp->status() . '.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Tidak dapat terhubung.'];
        }
    }
}
