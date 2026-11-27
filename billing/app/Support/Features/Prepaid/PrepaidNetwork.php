<?php

namespace App\Support\Features\Prepaid;

use App\Models\Customer;
use App\Services\InvoiceService;
use Illuminate\Support\Facades\Log;

/**
 * PAKET PRABAYAR — penerapan isolir / buka isolir ke jaringan. Memakai JALUR YANG SAMA dengan isolir
 * tagihan (InvoiceService::applyMikrotikIsolate / applyMikrotikUnisolate: PPPoE profil ISOLIR,
 * static address-list ISOLIR, RADIUS group ISOLIR + putus sesi) tanpa mengubah InvoiceService.
 *
 * Kolom customers.service_status diubah oleh Prepaid (compare-and-swap) SEBELUM method ini dipanggil;
 * kelas ini hanya mendorong ke MikroTik/RADIUS. Di-resolve lewat container supaya tes bisa menggantinya.
 * Koneksi DB default sudah disamakan dengan koneksi pelanggan oleh pemanggil.
 */
class PrepaidNetwork
{
    public function isolate(Customer $c): void
    {
        $this->callInvoiceService('applyMikrotikIsolate', $c);
    }

    public function unisolate(Customer $c): void
    {
        $this->callInvoiceService('applyMikrotikUnisolate', $c);
    }

    /** Panggil method private InvoiceService (silent-fail di dalamnya) tanpa mengubah service. */
    private function callInvoiceService(string $method, Customer $c): void
    {
        $svc = app(InvoiceService::class);
        if (!method_exists($svc, $method)) {
            Log::error("[Prepaid] InvoiceService::{$method} tidak ditemukan — jaringan tidak diubah (cust={$c->id}).");
            return;
        }
        $c->loadMissing(['package', 'mikrotikDevice']);
        try {
            \Closure::bind(fn () => $this->{$method}($c), $svc, InvoiceService::class)();
        } catch (\Throwable $e) {
            Log::warning("[Prepaid] {$method} cust={$c->id}: " . $e->getMessage());
        }
    }
}
