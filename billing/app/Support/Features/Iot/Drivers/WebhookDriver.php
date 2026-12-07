<?php

namespace App\Support\Features\Iot\Drivers;

use App\Models\IotAccount;
use App\Models\IotDevice;
use Illuminate\Support\Collection;

/**
 * MODUL PERANGKAT IoT — driver "HTTP Webhook (generik)". Perangkat/gateway apa pun (ESP, Node-RED, Shelly actions,
 * skrip) MENGIRIM data ke POST /api/iot/hook/{token} — token unik per perangkat (iot_devices.hook_token).
 * Body: {"values": {"temperature": 31.5, "mains": 1}, "online": true} atau datar {"temperature": 31.5}.
 * Tanpa polling & tanpa perintah keluar. Perangkat ditambahkan manual (external_id bebas, mis. kode lokasi).
 */
class WebhookDriver implements IotDriver
{
    public function __construct(protected IotAccount $account) {}

    public static function key(): string { return 'webhook'; }

    public static function label(): string { return 'HTTP Webhook (generik)'; }

    public static function configFields(): array
    {
        return [];
    }

    public function testConnection(): array
    {
        return [
            'ok'      => true,
            'message' => 'Webhook tidak memerlukan koneksi keluar. Kirim data ke URL webhook masing-masing perangkat (lihat halaman perangkat).',
        ];
    }

    public function discover(): array
    {
        return []; // perangkat webhook ditambahkan manual
    }

    public function poll(Collection $devices): array
    {
        return [];
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        return ['ok' => false, 'message' => 'Perangkat webhook tidak mendukung perintah (hanya menerima data).'];
    }

    public function supportsPolling(): bool
    {
        return false;
    }
}
