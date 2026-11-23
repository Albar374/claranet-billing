<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\InstallationRequest;
use App\Models\Invoice;
use App\Support\Features\Promo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

/**
 * Fitur PROMO (Kode Promo & Referral) — memasang hook model TANPA mengubah model bersama:
 *  - InstallationRequest::created → simpan kode promo/referal dari form (field promo_code / referral_code).
 *  - Customer::created            → cocokkan pendaftaran ber-kode (no. WA) → terapkan kupon / referral.
 *  - Invoice::created             → potong kredit promo tertunda (ditunda sampai request selesai).
 *  - Invoice::updated (→ paid)    → reward pengajak saat invoice pertama yang diajak lunas.
 * Semua hook dibungkus try/catch: kegagalan promo tidak boleh menggagalkan alur inti.
 */
class FeaturePromoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        InstallationRequest::created(function (InstallationRequest $ir) {
            try {
                $promo = request()->input('promo_code');
                $ref   = request()->input('referral_code');
                if (!$promo && !$ref) return;
                if (!Promo::ready()) return;
                $source = request()->routeIs('salesportal.*') ? 'sales' : (request()->routeIs('installation-request.*', 'signup.*') ? 'landing' : 'admin');
                Promo::recordSignup($ir, is_string($promo) ? $promo : null, is_string($ref) ? $ref : null, $source);
            } catch (\Throwable $e) {
                Log::warning('[promo] recordSignup gagal: ' . $e->getMessage());
            }
        });

        Customer::created(function (Customer $c) {
            try {
                Promo::onCustomerCreated($c);
            } catch (\Throwable $e) {
                Log::warning('[promo] onCustomerCreated gagal: ' . $e->getMessage());
            }
        });

        Invoice::created(function (Invoice $inv) {
            try {
                if (in_array($inv->status, ['unpaid', 'overdue', 'partial'], true)) Promo::deferInvoice($inv);
            } catch (\Throwable $e) {
                Log::warning('[promo] deferInvoice gagal: ' . $e->getMessage());
            }
        });

        Invoice::updated(function (Invoice $inv) {
            if (!$inv->wasChanged('status') || $inv->status !== 'paid') return;
            try {
                $conn = $inv->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
                \Illuminate\Support\Facades\DB::connection($conn)->afterCommit(function () use ($inv) {
                    try {
                        Promo::onInvoicePaid($inv);
                    } catch (\Throwable $e) {
                        Log::warning('[promo] onInvoicePaid gagal: ' . $e->getMessage());
                    }
                });
            } catch (\Throwable $e) {
                Log::warning('[promo] onInvoicePaid hook gagal: ' . $e->getMessage());
            }
        });
    }
}
