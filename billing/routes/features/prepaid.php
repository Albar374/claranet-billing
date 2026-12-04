<?php

use App\Http\Controllers\Features\PrepaidAdminController;
use App\Http\Controllers\Features\PrepaidPortalController;
use Illuminate\Support\Facades\Route;

/*
| PAKET PRABAYAR (admin + portal pelanggan). Di-require dari routes/web.php.
| Middleware disalin dari group existing:
|   - Portal pelanggan : ['customer.auth', 'portal.session', 'no.cache'] prefix pelanggan, name pelanggan.
|   - Admin            : ['auth', 'app.licensed', 'menu.access', 'no.cache']
| Permission admin: prepaid.index (lihat) — route *.store / *.update / *.destroy / *.edit butuh prepaid.index.edit.
*/

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/prabayar',            [PrepaidPortalController::class, 'index'])->name('prepaid');
    Route::post('/prabayar/{id}/beli', [PrepaidPortalController::class, 'buy'])->name('prepaid.buy')->whereNumber('id')->middleware('throttle:10,1');
});

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('prabayar')->name('prepaid.')->controller(PrepaidAdminController::class)->group(function () {
        Route::get('/',                         'index')->name('index');
        Route::get('/cari-pelanggan',           'search')->name('search');
        // Ekspor Excel (nama *.export* → GuardNominalExport; izin prepaid.index)
        Route::get('/ekspor',                   'export')->name('export')->middleware('throttle:20,1');
        Route::get('/ekspor-riwayat',           'exportHistory')->name('export-history')->middleware('throttle:20,1');
        Route::post('/pengaturan',             'updateSettings')->name('settings.update');
        Route::post('/tipe-tagihan',            'billingType')->name('billing-type.update');
        Route::post('/masa-aktif',              'grant')->name('grant.store');

        Route::post('/produk',                  'store')->name('products.store');
        Route::get('/produk/{product}/edit',    'edit')->name('products.edit')->whereNumber('product');
        Route::put('/produk/{product}',         'update')->name('products.update')->whereNumber('product');
        Route::delete('/produk/{product}',      'destroy')->name('products.destroy')->whereNumber('product');
    });
});
