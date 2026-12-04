<?php

use App\Http\Controllers\Features\CustomerGroupController;
use Illuminate\Support\Facades\Route;

// AKUN INDUK (corporate / multi-lokasi) — satu PIC, banyak layanan, tagihan gabungan.

// ── Publik: rincian tagihan gabungan (link bertanda tangan 30 hari di pesan WA PIC). ?c = perusahaan.
Route::get('tagihan-gabungan/{group}', [CustomerGroupController::class, 'publicStatement'])
    ->whereNumber('group')->middleware(['signed', 'throttle:30,1'])->name('customer-groups.public');

// ── Admin. Permission customer-groups.index (menu.access); aksi tulis dicek di controller (customer-groups.index.edit).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('akun-induk')->name('customer-groups.')->controller(CustomerGroupController::class)->group(function () {
        Route::get('/',                               'index')->name('index');
        Route::post('/',                              'store')->name('store');
        Route::post('/pengaturan',                    'settings')->name('settings');
        Route::get('/cari-pelanggan',                 'searchCustomers')->name('search-customers');
        // Ekspor Excel (permission customer-groups.index; diblokir GuardNominalExport bila nominal disensor).
        Route::get('/ekspor',                         'export')->name('export')->middleware('throttle:20,1');
        Route::get('/{group}/ekspor-tagihan',         'exportStatement')->name('export-statement')->whereNumber('group')->middleware('throttle:20,1');
        Route::get('/{group}',                        'show')->name('show')->whereNumber('group');
        Route::put('/{group}',                        'update')->name('update')->whereNumber('group');
        Route::delete('/{group}',                     'destroy')->name('destroy')->whereNumber('group');
        Route::post('/{group}/anggota',               'storeMembers')->name('members.store')->whereNumber('group');
        Route::delete('/{group}/anggota/{customer}',  'destroyMember')->name('members.destroy')->whereNumber(['group', 'customer']);
        Route::get('/{group}/cetak',                  'print')->name('print')->whereNumber('group');
        Route::post('/{group}/kirim',                 'send')->name('send')->whereNumber('group');
        Route::post('/{group}/bayar',                 'pay')->name('pay')->whereNumber('group');
    });
});
