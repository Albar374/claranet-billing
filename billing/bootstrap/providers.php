<?php

use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    App\Providers\FeatureCsatServiceProvider::class,
    App\Providers\FeatureWalletServiceProvider::class,
    App\Providers\FeatureIncidentServiceProvider::class,
    App\Providers\FeaturePromoServiceProvider::class,
    App\Providers\FeatureContractServiceProvider::class,
    App\Providers\FeatureRetentionServiceProvider::class, // RETENSI: kredit sisa masa aktif saat pelanggan berhenti
];
