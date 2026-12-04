<?php

use App\Http\Controllers\Features\FupAdminController;
use App\Http\Controllers\Features\FupPortalController;
use App\Http\Controllers\Features\LayananExportController;
use Illuminate\Support\Facades\Route;

/*
| FUP & NIGHT BOOST (admin + portal pelanggan). Di-require dari routes/web.php.
| Middleware disalin dari group existing:
|   - Portal pelanggan : ['customer.auth', 'portal.session', 'no.cache'] prefix pelanggan, name pelanggan.
|   - Admin            : ['auth', 'app.licensed', 'menu.access', 'no.cache']
| Permission admin: fup.index (lihat) — route *.store / *.update / *.destroy / *.edit butuh fup.index.edit.
*/

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/kuota',                   [FupPortalController::class, 'index'])->name('fup');
    Route::post('/kuota/tambah/{id}/beli', [FupPortalController::class, 'buy'])->name('fup.buy')->whereNumber('id')->middleware('throttle:10,1');
});

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('fup')->name('fup.')->controller(FupAdminController::class)->group(function () {
        Route::get('/',                                  'index')->name('index');
        Route::post('/pengaturan',                       'updateSettings')->name('settings.update');

        Route::get('/aturan/{package}/edit',             'editRule')->name('rules.edit')->whereNumber('package');
        Route::put('/aturan/{package}',                  'updateRule')->name('rules.update')->whereNumber('package');
        Route::delete('/aturan/{package}',               'destroyRule')->name('rules.destroy')->whereNumber('package');

        Route::post('/produk',                           'storeTopup')->name('topups.store');
        Route::get('/produk/{topup}/edit',               'editTopup')->name('topups.edit')->whereNumber('topup');
        Route::put('/produk/{topup}',                    'updateTopup')->name('topups.update')->whereNumber('topup');
        Route::delete('/produk/{topup}',                 'destroyTopup')->name('topups.destroy')->whereNumber('topup');

        Route::post('/pelanggan/{customer}/kuota',       'grant')->name('customers.grant.store')->whereNumber('customer');
        Route::delete('/pelanggan/{customer}/pemakaian', 'resetUsage')->name('customers.usage.destroy')->whereNumber('customer');
        Route::post('/pelanggan/{customer}/evaluasi',    'sync')->name('customers.sync.update')->whereNumber('customer');
    });
});

// Ekspor Excel (permission lihat fup.index via menu.access; sensor nominal → GuardNominalExport).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->controller(LayananExportController::class)->group(function () {
        Route::get('fup/ekspor/pemakaian',       'fupUsages')->name('fup.export');
        Route::get('fup/ekspor/tambahan-kuota',  'fupTopups')->name('fup.export-topups');
    });
