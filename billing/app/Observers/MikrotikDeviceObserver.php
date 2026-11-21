<?php

namespace App\Observers;

use App\Models\MikrotikDevice;
use App\Services\IsolirSyncService;
use Illuminate\Support\Facades\Log;

class MikrotikDeviceObserver
{
    /**
     * Saat MikroTik baru di-create dan aktif → otomatis push profile + IP Pool
     * bernama "ISOLIR" supaya device baru langsung siap menerima skema isolir.
     */
    public function created(MikrotikDevice $device): void
    {
        if (!$device->is_active) return;
        try {
            $result = app(IsolirSyncService::class)->syncToDevice($device);
            Log::info("ISOLIR auto-sync ke MikroTik baru {$device->name}: " . json_encode($result));
        } catch (\Throwable $e) {
            Log::warning("ISOLIR auto-sync gagal untuk MikroTik baru {$device->name}: " . $e->getMessage());
        }
    }

    /**
     * Saat MikroTik di-update dan baru diaktifkan (toggle dari is_active=false ke true)
     * → push ISOLIR ke device tsb.
     */
    public function updated(MikrotikDevice $device): void
    {
        // Hanya saat is_active berubah ke true
        if ($device->wasChanged('is_active') && $device->is_active) {
            try {
                $result = app(IsolirSyncService::class)->syncToDevice($device);
                Log::info("ISOLIR auto-sync ke MikroTik {$device->name} (re-aktif): " . json_encode($result));
            } catch (\Throwable $e) {
                Log::warning("ISOLIR auto-sync gagal saat re-aktif {$device->name}: " . $e->getMessage());
            }
        }
    }
}
