<?php

/*
 | Fitur PROMO — Kode Promo & Referral.
 | Di-require dari routes/web.php (lihat laporan INTEGRATE). Middleware disalin persis dari grup
 | yang setara di routes/web.php.
 */

use App\Http\Controllers\PromoController;
use App\Http\Controllers\PromoPortalController;
use App\Http\Controllers\Features\LayananExportController;
use Illuminate\Support\Facades\Route;

// ── Publik: cek kode promo / referal dari form pendaftaran (landing & portal sales) ──
Route::get('/promo/cek', [PromoPortalController::class, 'check'])
    ->middleware('throttle:30,1')->name('promo.public.check');

// ── Portal Pelanggan: Ajak Teman (kode referal + share WA) ──
Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/ajak-teman', [PromoPortalController::class, 'referral'])->name('referral');
});

// ── Admin (permission promo.index; aksi tulis butuh promo.index.edit) ──
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('promo')->name('promo.')->controller(PromoController::class)->group(function () {
        Route::get('/',                          'index')->name('index');
        Route::get('/buat',                      'create')->name('create');
        Route::post('/',                         'store')->name('store');
        Route::get('/{coupon}/edit',             'edit')->name('edit')->whereNumber('coupon');
        Route::put('/{coupon}',                  'update')->name('update')->whereNumber('coupon');
        Route::delete('/{coupon}',               'destroy')->name('destroy')->whereNumber('coupon');

        Route::post('/terapkan',                 'applyStore')->name('apply.store');

        Route::get('/pemakaian',                 'usages')->name('usages');
        Route::delete('/pemakaian/{redemption}', 'redemptionDestroy')->name('redemptions.destroy')->whereNumber('redemption');
        Route::put('/pendaftaran/{signup}',      'signupUpdate')->name('signups.update')->whereNumber('signup');
        Route::delete('/pendaftaran/{signup}',   'signupDestroy')->name('signups.destroy')->whereNumber('signup');

        Route::get('/referral',                  'referrals')->name('referrals');
        Route::put('/referral/pengaturan',       'settingsUpdate')->name('settings.update');
    });
});

// Ekspor Excel pemakaian promo (permission lihat promo.index via menu.access).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->controller(LayananExportController::class)->group(function () {
        Route::get('promo/pemakaian/ekspor', 'promoUsages')->name('promo.usages.export');
    });
