<?php

namespace App\Support\Features\DeviceRetrieval;

use App\Models\Customer;
use Illuminate\Support\Facades\Log;

/**
 * PENARIKAN PERANGKAT: status pelanggan berubah menjadi 'inactive' (berhenti / off permanen) → buat tugas tarik
 * perangkat (tiket dismantle + daftar perangkat), bila device_retrieval_enabled=1 dan device_retrieval_auto_create=1.
 * Tidak pernah menggagalkan penyimpanan pelanggan (pembuatan tugas berjalan di transaksi/savepoint sendiri).
 */
class DeviceRetrievalObserver
{
    public function updated(Customer $customer): void
    {
        try {
            if (!$customer->wasChanged('status') || $customer->status !== 'inactive') return;
            $conn = DeviceRetrieval::connOf($customer);
            if (!DeviceRetrieval::enabled($conn) || !DeviceRetrieval::autoCreate()) return;
            $user = auth()->user();
            DeviceRetrieval::createTask($customer, $user instanceof \App\Models\User ? $user : null, 'auto');
        } catch (\Throwable $e) {
            Log::warning('[DeviceRetrieval] gagal membuat tugas tarik cust=' . $customer->id . ': ' . $e->getMessage());
        }
    }
}
