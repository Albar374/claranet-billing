<?php

use App\Http\Controllers\Features\PoleAdminController;
use App\Http\Controllers\Features\PoleExportController;
use App\Http\Controllers\Features\PoleLeaseController;
use App\Http\Controllers\Features\PolePermitController;
use App\Http\Controllers\Features\PoleTeknisiController;
use Illuminate\Support\Facades\Route;

/*
| SEWA TIANG & IZIN JARINGAN — di-require dari routes/web.php (top-level).
| Admin: middleware grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
|   Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): semua poles.* → poles.index.
|   Route berakhiran create/store/edit/update/destroy wajib poles.index.edit (dicek ulang di controller).
|   Berkas private (foto tiang, bukti bayar, dokumen izin) hanya lewat poles.files.show (butuh poles.index).
| Teknisi: middleware portal teknisi existing ['auth', 'portal:teknisi', 'no.cache'] — tambah / perbarui tiang.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->prefix('tiang-izin')->name('poles.')->group(function () {
    Route::controller(PoleAdminController::class)->group(function () {
        Route::get('/',                         'index')->name('index');
        Route::post('/pengaturan',              'updateSettings')->name('settings.update');

        Route::get('/tiang',                    'poles')->name('poles');
        Route::get('/tiang/tambah',             'createPole')->name('poles.create');
        Route::post('/tiang',                   'storePole')->name('poles.store');
        Route::get('/tiang/impor/templat',      'importTemplate')->name('import.template');
        Route::post('/tiang/impor',             'importStore')->name('import.store')->middleware('throttle:10,1');
        Route::get('/tiang/{pole}',             'showPole')->name('poles.show')->whereNumber('pole');
        Route::put('/tiang/{pole}',             'updatePole')->name('poles.update')->whereNumber('pole');
        Route::delete('/tiang/{pole}',          'destroyPole')->name('poles.destroy')->whereNumber('pole');
        Route::get('/peta',                     'map')->name('map');

        Route::get('/berkas/{kind}/{id}',       'file')->name('files.show')->where('kind', 'tiang|bukti|dokumen')->whereNumber('id');
    });

    Route::controller(PoleLeaseController::class)->group(function () {
        Route::get('/sewa',                     'index')->name('leases');
        Route::get('/sewa/tambah',              'create')->name('leases.create');
        Route::post('/sewa',                    'store')->name('leases.store');
        Route::get('/sewa/{lease}',             'show')->name('leases.show')->whereNumber('lease');
        Route::get('/sewa/{lease}/ubah',        'edit')->name('leases.edit')->whereNumber('lease');
        Route::put('/sewa/{lease}',             'update')->name('leases.update')->whereNumber('lease');
        Route::delete('/sewa/{lease}',          'destroy')->name('leases.destroy')->whereNumber('lease');
        Route::post('/sewa/{lease}/bayar',      'storePayment')->name('payments.store')->whereNumber('lease');
        Route::delete('/pembayaran/{payment}',  'destroyPayment')->name('payments.destroy')->whereNumber('payment');
    });

    Route::controller(PolePermitController::class)->group(function () {
        Route::get('/izin',                     'index')->name('permits');
        Route::get('/izin/tambah',              'create')->name('permits.create');
        Route::post('/izin',                    'store')->name('permits.store');
        Route::get('/izin/{permit}/ubah',       'edit')->name('permits.edit')->whereNumber('permit');
        Route::put('/izin/{permit}',            'update')->name('permits.update')->whereNumber('permit');
        Route::delete('/izin/{permit}',         'destroy')->name('permits.destroy')->whereNumber('permit');
    });

    // Ekspor Excel (poles.index; nama *.export → GuardNominalExport memblokir akun bersensor nominal).
    Route::controller(PoleExportController::class)->middleware('throttle:20,1')->group(function () {
        Route::get('/tiang/ekspor',             'poles')->name('poles.export');
        Route::get('/sewa/ekspor',              'leases')->name('leases.export');
        Route::get('/izin/ekspor',              'permits')->name('permits.export');
    });
});

Route::middleware(['auth', 'portal:teknisi', 'no.cache'])
    ->prefix('teknisi/tiang')->name('teknisi.poles.')->controller(PoleTeknisiController::class)->group(function () {
        Route::get('/',              'index')->name('index');
        Route::post('/',             'store')->name('store')->middleware('throttle:30,1');
        Route::get('/{pole}',        'edit')->name('edit')->whereNumber('pole');
        Route::put('/{pole}',        'update')->name('update')->whereNumber('pole')->middleware('throttle:60,1');
        Route::get('/{pole}/foto',   'photo')->name('photo')->whereNumber('pole');
    });
