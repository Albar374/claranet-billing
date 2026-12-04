<?php

use App\Http\Controllers\Features\PackageChangeAdminController;
use App\Http\Controllers\Features\PackageChangePortalController;
use App\Http\Controllers\Features\PackageChangeResellerController;
use App\Http\Controllers\Features\LayananExportController;
use Illuminate\Support\Facades\Route;

// ── UPGRADE: Ubah Paket Mandiri (upgrade/downgrade) + Cuti Berlangganan ──────────

// Portal pelanggan (sesi OTP portal).
Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/ubah-paket',                         [PackageChangePortalController::class, 'index'])->name('paket.index');
    Route::post('/ubah-paket',                        [PackageChangePortalController::class, 'store'])->middleware('throttle:10,1')->name('paket.store');
    Route::post('/ubah-paket/{packageChange}/batal',  [PackageChangePortalController::class, 'cancel'])->whereNumber('packageChange')->name('paket.cancel');
    Route::post('/cuti-berlangganan',                 [PackageChangePortalController::class, 'holdStore'])->middleware('throttle:10,1')->name('paket.hold.store');
    Route::post('/cuti-berlangganan/{hold}/batal',    [PackageChangePortalController::class, 'holdCancel'])->whereNumber('hold')->name('paket.hold.cancel');
});

// Portal mitra: pengajuan dari pelanggan milik mitra diproses oleh mitra.
Route::middleware(['auth', 'portal:reseller', 'no.cache'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/ubah-paket',                               [PackageChangeResellerController::class, 'index'])->name('package-changes.index');
    Route::post('/ubah-paket/langsung',                     [PackageChangeResellerController::class, 'quickChange'])->name('package-changes.quick');
    Route::get('/ubah-paket/opsi/{customer}',               [PackageChangeResellerController::class, 'options'])->whereNumber('customer')->name('package-changes.options');
    Route::post('/ubah-paket/{packageChange}/setujui',      [PackageChangeResellerController::class, 'approve'])->whereNumber('packageChange')->name('package-changes.approve');
    Route::post('/ubah-paket/{packageChange}/tolak',        [PackageChangeResellerController::class, 'reject'])->whereNumber('packageChange')->name('package-changes.reject');
    Route::post('/cuti-berlangganan/{hold}/setujui',        [PackageChangeResellerController::class, 'holdApprove'])->whereNumber('hold')->name('package-changes.holds.approve');
    Route::post('/cuti-berlangganan/{hold}/tolak',          [PackageChangeResellerController::class, 'holdReject'])->whereNumber('hold')->name('package-changes.holds.reject');
    Route::post('/cuti-berlangganan/{hold}/batal',          [PackageChangeResellerController::class, 'holdCancel'])->whereNumber('hold')->name('package-changes.holds.cancel');
});

// Admin ISP (permission package-changes.index; aksi tulis butuh package-changes.index.edit — dicek di controller).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('ubah-paket',                                [PackageChangeAdminController::class, 'index'])->name('package-changes.index');
    Route::post('ubah-paket/pengaturan',                    [PackageChangeAdminController::class, 'saveSettings'])->name('package-changes.settings');
    Route::post('ubah-paket/{packageChange}/setujui',       [PackageChangeAdminController::class, 'approve'])->whereNumber('packageChange')->name('package-changes.approve');
    Route::post('ubah-paket/{packageChange}/tolak',         [PackageChangeAdminController::class, 'reject'])->whereNumber('packageChange')->name('package-changes.reject');
    Route::post('cuti-berlangganan/{hold}/setujui',         [PackageChangeAdminController::class, 'holdApprove'])->whereNumber('hold')->name('package-changes.holds.approve');
    Route::post('cuti-berlangganan/{hold}/tolak',           [PackageChangeAdminController::class, 'holdReject'])->whereNumber('hold')->name('package-changes.holds.reject');
    Route::post('cuti-berlangganan/{hold}/batal',           [PackageChangeAdminController::class, 'holdCancel'])->whereNumber('hold')->name('package-changes.holds.cancel');
});

// Ekspor Excel pengajuan ubah paket / cuti (permission lihat package-changes.index via menu.access).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->controller(LayananExportController::class)->group(function () {
        Route::get('ubah-paket/ekspor', 'packageChanges')->name('package-changes.export');
    });
