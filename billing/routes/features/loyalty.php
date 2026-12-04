<?php

use App\Http\Controllers\Features\LoyaltyAdminController;
use App\Http\Controllers\Features\LoyaltyPortalController;
use App\Http\Controllers\Features\LayananExportController;
use Illuminate\Support\Facades\Route;

/*
| POIN LOYALITAS (admin + portal pelanggan). Di-require dari routes/web.php.
| Middleware disalin dari group existing:
|   - Portal pelanggan : ['customer.auth', 'portal.session', 'no.cache'] prefix pelanggan, name pelanggan.
|   - Admin            : ['auth', 'app.licensed', 'menu.access', 'no.cache']
| Permission admin: loyalty.index (lihat) — route *.store / *.update / *.destroy / *.edit butuh loyalty.index.edit
| (dicek ulang di controller). Portal 404 bila loyalty_enabled mati (guard di controller).
*/

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/poin-loyalitas',             [LoyaltyPortalController::class, 'index'])->name('loyalty');
    Route::post('/poin-loyalitas/{id}/tukar', [LoyaltyPortalController::class, 'redeem'])->name('loyalty.redeem')->whereNumber('id');
});

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('poin-loyalitas')->name('loyalty.')->controller(LoyaltyAdminController::class)->group(function () {
        Route::get('/',                        'index')->name('index');
        Route::get('/cari-pelanggan',          'search')->name('search');
        Route::post('/pengaturan',             'updateSettings')->name('settings.update');
        Route::post('/koreksi',                'adjust')->name('adjust.store');

        Route::post('/hadiah',                 'store')->name('rewards.store');
        Route::get('/hadiah/{reward}/edit',    'edit')->name('rewards.edit')->whereNumber('reward');
        Route::put('/hadiah/{reward}',         'update')->name('rewards.update')->whereNumber('reward');
        Route::delete('/hadiah/{reward}',      'destroy')->name('rewards.destroy')->whereNumber('reward');
    });
});

// Ekspor Excel (permission lihat loyalty.index via menu.access; sensor nominal → GuardNominalExport).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->controller(LayananExportController::class)->group(function () {
        Route::get('poin-loyalitas/ekspor/ledger',    'loyaltyLedger')->name('loyalty.export');
        Route::get('poin-loyalitas/ekspor/saldo',     'loyaltyBalances')->name('loyalty.export-saldo');
        Route::get('poin-loyalitas/ekspor/penukaran', 'loyaltyRedemptions')->name('loyalty.export-penukaran');
    });
