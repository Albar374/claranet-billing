<?php
namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\DokuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $settings = Setting::getGroup('payment_gateway');
        return view('payment-gateway.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $labels = [
            'doku_enabled'             => 'DOKU Aktif',
            'doku_mode'                => 'Mode DOKU',
            'doku_client_id'           => 'Client ID DOKU',
            'doku_secret_key'          => 'Secret Key DOKU',
            'doku_merchant_id'         => 'Merchant ID DOKU (QRIS)',
            'doku_terminal_id'         => 'Terminal ID DOKU (QRIS)',
            'doku_mode_b'              => 'Mode DOKU (Perusahaan B)',
            'doku_client_id_b'         => 'Client ID DOKU (Perusahaan B)',
            'doku_secret_key_b'        => 'Secret Key DOKU (Perusahaan B)',
            'doku_merchant_id_b'       => 'Merchant ID DOKU B (QRIS)',
            'doku_terminal_id_b'       => 'Terminal ID DOKU B (QRIS)',
            'doku_payment_expiry_minutes' => 'Masa berlaku link pembayaran DOKU (menit)',
            'doku_sync_interval_minutes' => 'Interval auto-sync status DOKU (menit)',
            'doku_sync_limit_per_cycle'  => 'Max invoice per cycle scan',
            'doku_sync_throttle_ms'      => 'Delay antar call DOKU API (ms)',
            'doku_sync_recovery_days'    => 'Window scan recovery (hari)',
            'doku_prevent_double_link'   => 'Cegah double payment (validasi link lama sebelum buat retry)',
            'midtrans_enabled'         => 'Midtrans Aktif',
            'midtrans_mode'            => 'Mode Midtrans',
            'midtrans_server_key'      => 'Server Key Midtrans',
            'midtrans_client_key'      => 'Client Key Midtrans',
            'xendit_enabled'           => 'Xendit Aktif',
            'xendit_secret_key'        => 'Secret Key Xendit',
            'xendit_webhook_token'     => 'Webhook Token Xendit',
            'fcm_service_account_json' => 'FCM Service Account JSON',
        ];

        foreach ($request->except(['_token']) as $key => $value) {
            $val   = is_array($value) ? implode(',', $value) : $value;
            $label = $labels[$key] ?? $key;
            $type  = $key === 'fcm_service_account_json' ? 'textarea' : 'text';

            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $val, 'label' => $label, 'type' => $type, 'group' => 'payment_gateway']
            );
            Cache::forget("setting.$key");
        }

        return back()->with('success', 'Pengaturan payment gateway berhasil disimpan.');
    }

    public function testSnap()
    {
        $results = [];
        $doku    = app(DokuService::class);

        // Step 1: Token
        try {
            $token = $doku->getSnapB2bToken();
            $results['token'] = ['ok' => true, 'value' => substr($token, 0, 30) . '...'];
        } catch (\Throwable $e) {
            $results['token'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        // Step 2: Jika token ok, coba generate QRIS dummy
        if ($results['token']['ok'] ?? false) {
            $merchantId = setting('doku_merchant_id', '');
            $terminalId = setting('doku_terminal_id', 'A01');
            $results['config'] = [
                'merchant_id' => $merchantId ?: '(kosong)',
                'terminal_id' => $terminalId,
                'mode'        => setting('doku_mode', 'sandbox'),
                'client_id'   => substr(setting('doku_client_id', ''), 0, 8) . '...',
            ];
        }

        // Tampilkan log 50 baris terakhir
        $logPath = storage_path('logs/laravel.log');
        $logLines = [];
        if (file_exists($logPath)) {
            $lines = file($logPath);
            $snap  = array_filter($lines, fn($l) => str_contains($l, 'DokuSnap'));
            $logLines = array_slice(array_values($snap), -30);
        }

        return response()->json([
            'results'   => $results,
            'snap_logs' => $logLines,
        ], 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
