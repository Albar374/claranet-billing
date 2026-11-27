<?php

namespace App\Providers;

use App\Models\Customer;
use App\Observers\TerminationCreditObserver;
use Illuminate\Support\ServiceProvider;

/** Fitur RETENSI: kredit sisa masa aktif saat pelanggan berhenti (observer status → inactive). */
class FeatureRetentionServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Customer::observe(TerminationCreditObserver::class);
    }
}
