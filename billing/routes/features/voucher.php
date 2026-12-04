<?php

use App\Http\Controllers\ResellerVoucherController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\Features\LayananExportController;
use Illuminate\Support\Facades\Route;

/*
| Fitur VOUCHER — Voucher Hotspot MikroTik.
| Di-require dari routes/web.php (top-level, setelah grup-grup yang ada).
| Middleware disalin persis dari grup admin & grup portal reseller di routes/web.php.
*/

// ── Admin (permission: vouchers.index [+ .edit], vouchers.report) ──────────
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])
    ->prefix('voucher-hotspot')->name('vouchers.')->controller(VoucherController::class)->group(function () {
        Route::get('/',                         'index')->name('index');
        Route::get('/kode',                     'codes')->name('codes');
        Route::post('/sync',                    'sync')->name('sync');
        Route::get('/cetak',                    'print')->name('print');
        Route::get('/laporan',                  'report')->name('report');

        Route::get('/profil',                   'profiles')->name('profiles.index');
        Route::post('/profil',                  'profileStore')->name('profiles.store');
        Route::put('/profil/{profile}',         'profileUpdate')->name('profiles.update');
        Route::delete('/profil/{profile}',      'profileDestroy')->name('profiles.destroy');
        Route::get('/router/{device}/profil',   'routerProfiles')->name('profiles.router');

        Route::post('/batch',                   'batchStore')->name('batches.store');
        Route::get('/batch/{batch}',            'batchShow')->name('batches.show');
        Route::delete('/batch/{batch}',         'batchDestroy')->name('batches.destroy');
        Route::post('/batch/{batch}/kirim',     'batchPush')->name('batches.push');
        Route::post('/batch/{batch}/sync',      'batchSync')->name('batches.sync');

        Route::get('/penjualan',                'sales')->name('sales.index');
        Route::post('/penjualan',               'saleStore')->name('sales.store');
        Route::post('/penjualan/{sale}/lunas',  'salePay')->name('sales.pay');
    });

// ── Portal Mitra (reseller) ────────────────────────────────────────────────
Route::middleware(['auth', 'portal:reseller', 'no.cache'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/voucher',        [ResellerVoucherController::class, 'index'])->name('vouchers');
    Route::post('/voucher/beli',  [ResellerVoucherController::class, 'buy'])->name('vouchers.buy');
    Route::get('/voucher/cetak',  [ResellerVoucherController::class, 'print'])->name('vouchers.print');
});

// Ekspor Excel (permission lihat vouchers.index via menu.access).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->controller(LayananExportController::class)->group(function () {
        Route::get('voucher-hotspot/kode/ekspor',      'voucherCodes')->name('vouchers.codes.export');
        Route::get('voucher-hotspot/penjualan/ekspor', 'voucherSales')->name('vouchers.sales.export');
    });
