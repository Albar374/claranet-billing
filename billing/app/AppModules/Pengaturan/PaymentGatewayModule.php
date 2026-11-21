<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;
use App\Models\Setting;

/**
 * Pengaturan → Integrasi → Payment Gateway (PaymentGatewayController). Web menyimpan setiap
 * key yang DIKIRIM (key yang tidak dikirim tidak disentuh), jadi field rahasia yang dikosongkan
 * cukup tidak dikirim = tetap. Tes SNAP DOKU tetap di web.
 */
class PaymentGatewayModule extends SettingsPage
{
    private const MODES = ['sandbox' => 'Sandbox (Testing)', 'production' => 'Production (Live)'];

    /** Default sama dengan value="{{ $settings[..]->value ?? default }}" di payment-gateway/index.blade.php. */
    private const DEFAULTS = [
        'midtrans_enabled' => '0', 'midtrans_mode' => 'sandbox', 'xendit_enabled' => '0', 'doku_enabled' => '0', 'doku_mode' => 'sandbox',
        'doku_payment_expiry_minutes' => '60', 'doku_sync_interval_minutes' => '5', 'doku_sync_limit_per_cycle' => '200',
        'doku_sync_throttle_ms' => '150', 'doku_sync_recovery_days' => '7', 'doku_prevent_double_link' => '1', 'doku_mode_b' => '',
    ];

    public function key(): string { return 'payment-gateway'; }
    public function menuRoutes(): array { return ['payment-gateway.index']; }
    public function title(): string { return 'Payment Gateway'; }
    public function icon(): string { return 'fa-credit-card'; }

    protected function saveRoute(): string { return 'payment-gateway.update'; }

    protected function secretFields(): array
    {
        return ['midtrans_server_key', 'xendit_secret_key', 'xendit_webhook_token', 'doku_secret_key', 'doku_secret_key_b', 'fcm_service_account_json'];
    }

    protected function pageFields(): array
    {
        $keep = 'Kosongkan = tetap';
        return [
            Field::make('midtrans_enabled', 'Midtrans Aktif')->type('toggle'),
            Field::make('midtrans_mode', 'Mode Midtrans')->type('select')->options(self::MODES),
            Field::make('midtrans_server_key', 'Server Key Midtrans')->type('password')->help($keep),
            Field::make('midtrans_client_key', 'Client Key Midtrans'),
            Field::make('xendit_enabled', 'Xendit Aktif')->type('toggle'),
            Field::make('xendit_secret_key', 'Secret Key Xendit')->type('password')->help($keep),
            Field::make('xendit_webhook_token', 'Webhook Token Xendit')->type('password')->help($keep),
            Field::make('doku_enabled', 'DOKU Aktif')->type('toggle'),
            Field::make('doku_mode', 'Mode DOKU')->type('select')->options(self::MODES),
            Field::make('doku_client_id', 'Client ID DOKU'),
            Field::make('doku_secret_key', 'Secret Key DOKU')->type('password')->help($keep),
            Field::make('doku_merchant_id', 'Merchant ID DOKU (QRIS)'),
            Field::make('doku_terminal_id', 'Terminal ID DOKU (QRIS)'),
            Field::make('doku_payment_expiry_minutes', 'Masa Berlaku Link (menit)')->type('number')->min(5)->max(10080),
            Field::make('doku_sync_interval_minutes', 'Interval Polling (menit)')->type('number')->min(1)->max(60),
            Field::make('doku_sync_limit_per_cycle', 'Max Invoice / Cycle')->type('number')->min(50)->max(1000),
            Field::make('doku_sync_throttle_ms', 'Throttle Antar Call (ms)')->type('number')->min(50)->max(2000),
            Field::make('doku_sync_recovery_days', 'Window Recovery (hari)')->type('number')->min(1)->max(30),
            Field::make('doku_prevent_double_link', 'Cegah double payment (validasi link lama)')->type('toggle'),
            Field::make('doku_mode_b', 'Mode DOKU (Perusahaan B)')->type('select')->options(['' => '— Ikuti Perusahaan A —'] + self::MODES),
            Field::make('doku_client_id_b', 'Client ID DOKU (Perusahaan B)'),
            Field::make('doku_secret_key_b', 'Secret Key DOKU (Perusahaan B)')->type('password')->help($keep),
            Field::make('doku_merchant_id_b', 'Merchant ID DOKU B (QRIS)'),
            Field::make('doku_terminal_id_b', 'Terminal ID DOKU B (QRIS)'),
            Field::make('fcm_service_account_json', 'FCM Service Account JSON')->type('textarea')->help($keep),
        ];
    }

    /** Sama dengan PaymentGatewayController::index (Setting::getGroup('payment_gateway')). */
    protected function current(): array
    {
        $s = Setting::getGroup('payment_gateway');
        $out = [];
        foreach ($this->pageFields() as $f) {
            $out[$f->key()] = $s[$f->key()]->value ?? (self::DEFAULTS[$f->key()] ?? null);
        }
        return $out;
    }

    protected function summary(): ?string
    {
        $c = $this->values();
        $on = array_keys(array_filter(['Midtrans' => $c['midtrans_enabled'], 'Xendit' => $c['xendit_enabled'], 'DOKU' => $c['doku_enabled']], fn ($v) => (string) $v === '1'));
        return $on ? 'Aktif: ' . implode(', ', $on) : 'Belum ada gateway aktif';
    }
}
