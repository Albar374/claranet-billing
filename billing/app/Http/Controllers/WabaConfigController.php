<?php

namespace App\Http\Controllers;

use App\Services\WabaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WabaConfigController extends Controller
{
    public function index()
    {
        $cfg = [
            'enabled'                 => (bool) setting('waba_enabled', false),
            'phone_number_id'         => (string) setting('waba_phone_number_id', ''),
            'business_account_id'     => (string) setting('waba_business_account_id', ''),
            'access_token_set'        => setting('waba_access_token', '') !== '',
            'app_secret_set'          => setting('waba_app_secret', '') !== '',
            'verify_token'            => (string) setting('waba_verify_token', ''),
            'api_version'             => (string) setting('waba_api_version', 'v18.0'),
            'webhook_url'             => route('webhook.waba'),
            'webhook_url_health'      => route('webhook.waba.health'),
            'last_received_at'        => Cache::get('waba_webhook_last_received'),
        ];

        return view('whatsapp.config', compact('cfg'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled'             => 'nullable|boolean',
            'phone_number_id'     => 'nullable|string|max:64',
            'business_account_id' => 'nullable|string|max:64',
            'access_token'        => 'nullable|string|max:4000',
            'app_secret'          => 'nullable|string|max:255',
            'api_version'         => 'nullable|string|max:8',
        ]);

        $enabled = (bool) ($data['enabled'] ?? false);

        // Generate verify_token kalau belum ada (sekali set, jangan random terus ganti)
        $verifyToken = setting('waba_verify_token', '');
        if ($verifyToken === '') {
            $verifyToken = WabaService::generateVerifyToken();
            $this->saveSetting('waba_verify_token', $verifyToken);
        }

        $this->saveSetting('waba_enabled',             $enabled ? '1' : '0');
        $this->saveSetting('waba_phone_number_id',     $data['phone_number_id'] ?? '');
        $this->saveSetting('waba_business_account_id', $data['business_account_id'] ?? '');
        $this->saveSetting('waba_api_version',         $data['api_version'] ?? 'v18.0');

        // Access token & app secret hanya update kalau diisi (kosong = jangan timpa)
        if (!empty($data['access_token'])) {
            $this->saveSetting('waba_access_token', $data['access_token']);
        }
        if (!empty($data['app_secret'])) {
            $this->saveSetting('waba_app_secret', $data['app_secret']);
        }

        return back()->with('success', 'Konfigurasi WhatsApp Business disimpan.');
    }

    /**
     * Test kirim pesan ke nomor admin sebagai uji koneksi.
     */
    public function test(Request $request, WabaService $waba)
    {
        $data = $request->validate([
            'to'      => 'required|string|min:5|max:32',
            'message' => 'required|string|max:1000',
        ]);

        try {
            $resp = $waba->sendText($data['to'], $data['message']);
            return response()->json([
                'success'      => true,
                'message'      => 'Pesan test terkirim.',
                'wa_message_id' => $resp['messages'][0]['id'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function saveSetting(string $key, string $value): void
    {
        DB::connection('mysql')->table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value]
        );
    }
}
