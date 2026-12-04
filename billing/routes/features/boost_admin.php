<?php

use App\Http\Controllers\Features\BoostAdminController;
use App\Http\Controllers\Features\LayananExportController;
use Illuminate\Support\Facades\Route;

/*
| Fitur SPEED BOOST — halaman admin. Di-require dari routes/web.php (top-level).
| Middleware disalin dari grup admin existing: ['auth', 'app.licensed', 'menu.access', 'no.cache'].
| Permission: boosts.index (lihat; route *.store/*.update/*.destroy juga butuh boosts.index.edit via
| menu.access) — semua aksi tulis dicek lagi di controller: boosts.manage.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('boosts')->name('boosts.')->controller(BoostAdminController::class)->group(function () {
        Route::get('/',                          'index')->name('index');
        Route::get('/cari-pelanggan',            'search')->name('search');
        Route::post('/berikan',                  'grant')->name('grant.store');
        Route::post('/pengaturan',               'updateSettings')->name('settings.update');
        Route::post('/{customerBoost}/hentikan', 'stop')->name('stop.update')->whereNumber('customerBoost');

        Route::get('/produk',                    'products')->name('products.index');
        Route::get('/produk/buat',               'create')->name('products.create');
        Route::post('/produk',                   'store')->name('products.store');
        Route::get('/produk/{boost}/edit',       'edit')->name('products.edit')->whereNumber('boost');
        Route::put('/produk/{boost}',            'update')->name('products.update')->whereNumber('boost');
        Route::delete('/produk/{boost}',         'destroy')->name('products.destroy')->whereNumber('boost');
    });
});

// Ekspor Excel riwayat boost (permission lihat boosts.index via menu.access).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->controller(LayananExportController::class)->group(function () {
        Route::get('boosts/ekspor', 'boosts')->name('boosts.export');
    });
