<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan AI Assistant (backend 9Router). Konfigurasi disimpan di tabel settings
 * (group 'ai') sehingga bisa diubah dari UI tanpa edit .env.
 *
 * Resolusi nilai efektif: setting DB → fallback config/.env (lihat ::config()).
 */
class AiSettingController extends Controller
{
    /** Nilai efektif konfigurasi AI: DB setting diutamakan, fallback ke config/.env. */
    public static function config(): array
    {
        $default = (string) (setting('ai_model') ?: config('services.ai_assistant.model'));

        // Daftar model yang BOLEH dipilih user di chat. Disimpan sebagai daftar
        // dipisah newline/koma. Selalu sertakan default supaya tidak ada state
        // pincang (default tak ada di daftar).
        $raw    = (string) setting('ai_models', '');
        $models = collect(preg_split('/[\r\n,]+/', $raw))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->values();
        if ($default !== '' && !$models->contains($default)) {
            $models->prepend($default);
        }

        return [
            'base_url' => rtrim((string) (setting('ai_base_url') ?: config('services.ai_assistant.base_url')), '/'),
            'api_key'  => (string) (setting('ai_api_key') ?: config('services.ai_assistant.api_key')),
            'model'    => $default,
            'models'   => $models->values()->all(),
            'timeout'  => (int) (setting('ai_timeout') ?: config('services.ai_assistant.timeout', 120)),
            'enabled'  => (string) (setting('ai_enabled', '1')) === '1',
        ];
    }

    public function index()
    {
        $cfg = self::config();
        return view('ai-settings.index', [
            'baseUrl'    => $cfg['base_url'],
            'model'      => $cfg['model'],
            'models'     => $cfg['models'],
            'modelsRaw'  => implode("\n", array_diff($cfg['models'], [$cfg['model']])),
            'timeout'    => $cfg['timeout'],
            'enabled'    => $cfg['enabled'],
            'hasApiKey'  => $cfg['api_key'] !== '',
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'ai_base_url' => 'required|string|max:255',
            'ai_model'    => 'required|string|max:100',
            'ai_models'   => 'nullable|string|max:5000',
            'ai_timeout'  => 'nullable|integer|min:10|max:600',
            'ai_api_key'  => 'nullable|string|max:255',
            'ai_enabled'  => 'nullable|boolean',
        ]);

        // Bersihkan daftar model: 1 per baris/koma, dedupe, exclude default (auto-include).
        $list = collect(preg_split('/[\r\n,]+/', (string) ($data['ai_models'] ?? '')))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->reject(fn ($v) => $v === trim($data['ai_model']))
            ->values()
            ->implode("\n");

        Setting::set('ai_base_url', rtrim(trim($data['ai_base_url']), '/'), 'AI Base URL (9Router)', 'text', 'ai');
        Setting::set('ai_model',    trim($data['ai_model']),                'AI Default Model',      'text', 'ai');
        Setting::set('ai_models',   $list,                                  'AI Model Lain (opsi pilihan user)', 'text', 'ai');
        Setting::set('ai_timeout',  (int) ($data['ai_timeout'] ?? 120),     'AI Timeout (detik)',    'text', 'ai');
        Setting::set('ai_enabled',  $request->boolean('ai_enabled') ? '1' : '0', 'AI Assistant Aktif', 'text', 'ai');

        // API key hanya di-update kalau diisi (kosong = pertahankan yang lama).
        if (!empty($data['ai_api_key'])) {
            Setting::set('ai_api_key', trim($data['ai_api_key']), 'AI API Key (9Router)', 'text', 'ai');
        }

        return back()->with('success', 'Pengaturan AI Assistant berhasil disimpan.');
    }

    /** Uji koneksi ke 9Router: GET /v1/models. Mengembalikan JSON status + daftar model. */
    public function test(Request $request)
    {
        // Pakai nilai dari form bila ada (belum disimpan), selain itu nilai tersimpan.
        $baseUrl = rtrim((string) ($request->input('ai_base_url') ?: self::config()['base_url']), '/');
        $apiKey  = (string) ($request->input('ai_api_key') ?: self::config()['api_key']);

        $ch = curl_init($baseUrl . '/models');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($body === false || $code === 0) {
            return response()->json([
                'ok'      => false,
                'message' => '9Router tidak dapat dihubungi: ' . ($err ?: 'koneksi gagal')
                    . '. Cek Base URL & pastikan 9Router berjalan + bisa diakses dari server.',
            ]);
        }
        if ($code >= 400) {
            return response()->json([
                'ok'      => false,
                'message' => "9Router menjawab HTTP {$code}. Cek API Key. " . substr((string) $body, 0, 150),
            ]);
        }

        $json   = json_decode((string) $body, true);
        $models = collect($json['data'] ?? [])->pluck('id')->filter()->take(50)->values()->all();

        return response()->json([
            'ok'      => true,
            'message' => 'Terhubung ke 9Router. ' . count($models) . ' model tersedia.',
            'models'  => $models,
        ]);
    }
}
