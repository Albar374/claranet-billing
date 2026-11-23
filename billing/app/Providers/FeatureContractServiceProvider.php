<?php

namespace App\Providers;

use App\Models\Customer;
use App\Support\Features\Contract;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

/**
 * Fitur KONTRAK DIGITAL — hook model TANPA mengubah model bersama:
 *  - Customer::created → (contract_enabled + contract_auto_send) buat kontrak dari template default
 *    & kirim link tanda tangan via WA. Dijalankan afterCommit dan dibungkus try/catch:
 *    kegagalan kontrak TIDAK boleh menggagalkan pembuatan pelanggan.
 */
class FeatureContractServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Customer::created(function (Customer $c) {
            try {
                Contract::onCustomerCreated($c);
            } catch (\Throwable $e) {
                Log::warning('[contract] onCustomerCreated gagal: ' . $e->getMessage());
            }
        });
    }
}
