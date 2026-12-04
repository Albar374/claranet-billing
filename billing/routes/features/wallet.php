<?php

use App\Http\Controllers\Features\WalletAdminController;
use App\Http\Controllers\Features\WalletPortalController;
use Illuminate\Support\Facades\Route;

/*
| Fitur SALDO / Deposit Pelanggan.
| Di-require dari routes/web.php (top-level, di luar group lain).
| Middleware disalin persis dari group existing:
|   - Portal pelanggan : ['customer.auth', 'portal.session', 'no.cache'] prefix pelanggan, name pelanggan.
|   - Admin            : ['auth', 'app.licensed', 'menu.access', 'no.cache']
| Permission admin: saldo.index (lihat) — route *.store / *.update butuh saldo.index.edit.
| Callback gateway top up: TIDAK ada route baru — memakai webhook DOKU existing (lihat INTEGRATE).
*/

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/saldo',                 [WalletPortalController::class, 'index'])->name('saldo.index');
    Route::post('/saldo/topup',          [WalletPortalController::class, 'topup'])->name('saldo.topup')->middleware('throttle:10,1');
    Route::post('/saldo/auto-bayar',     [WalletPortalController::class, 'autopay'])->name('saldo.autopay');
    Route::post('/saldo/bayar/{invoice}', [WalletPortalController::class, 'payInvoice'])->name('saldo.pay')->middleware('throttle:10,1');
});

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('saldo')->name('saldo.')->controller(WalletAdminController::class)->group(function () {
        Route::get('/',                                  'index')->name('index');
        Route::get('/cari-pelanggan',                    'search')->name('search');
        // Ekspor Excel (nama *.export* → GuardNominalExport; izin saldo.index)
        Route::get('/ekspor',                            'export')->name('export')->middleware('throttle:20,1');
        Route::get('/ekspor-bayar-otomatis',             'exportAutopay')->name('export-autopay')->middleware('throttle:20,1');
        Route::get('/mutasi',                           'mutasi')->name('mutasi');
        Route::get('/laporan',                           'laporan')->name('laporan');
        Route::post('/pengaturan',                       'updateSettings')->name('settings.update');
        Route::post('/topup-online/{topup}/cek',         'syncTopup')->name('topup.update');
        Route::get('/pelanggan/{customer}',              'show')->name('show');
        Route::post('/pelanggan/{customer}',             'store')->name('store');
        Route::post('/pelanggan/{customer}/auto-bayar',  'toggleAutopay')->name('autopay.update');
        Route::post('/pelanggan/{customer}/bayar/{invoice}', 'payInvoice')->name('invoice.update');
    });
});
