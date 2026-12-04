<?php

use App\Http\Controllers\Features\CollectorAdminController;
use App\Http\Controllers\Features\CollectorTaskController;
use Illuminate\Support\Facades\Route;

/*
| KOLEKTOR LAPANGAN — di-require dari routes/web.php (top-level).
| Middleware disalin dari grup admin existing: ['auth', 'app.licensed', 'menu.access', 'no.cache'].
| Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen):
|   - collector.index : admin/kasir (rekap, penugasan, setoran). Route *.store/*.update/*.destroy butuh collector.index.edit
|                       (dicek ulang di controller).
|   - collector.tasks : kolektor "Tagih Lapangan". collector.tasks.*.store butuh collector.tasks.edit.
| Aksi tulis kolektor juga dipanggil modul aplikasi staf (app/AppModules/Kolektor) lewat WebProxy.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    // Kolektor
    Route::prefix('tagih')->controller(CollectorTaskController::class)->group(function () {
        Route::get('/',                    'index')->name('collector.tasks');
        Route::get('/setoran',             'deposits')->name('collector.tasks.deposits');
        Route::post('/setoran',            'storeDeposit')->name('collector.tasks.deposit.store')->middleware('throttle:20,1');
        Route::post('/{invoice}/bayar',    'pay')->name('collector.tasks.pay.store')->whereNumber('invoice')->middleware('throttle:60,1');
        Route::post('/{invoice}/kunjungan','visit')->name('collector.tasks.visit.store')->whereNumber('invoice')->middleware('throttle:60,1');
    });

    // Admin / kasir
    Route::prefix('kolektor')->name('collector.')->controller(CollectorAdminController::class)->group(function () {
        Route::get('/',                          'index')->name('index');
        Route::get('/cari-pelanggan',            'search')->name('search');
        // Ekspor Excel (nama *.export* → GuardNominalExport; izin collector.index)
        Route::get('/ekspor',                    'export')->name('export')->middleware('throttle:20,1');
        Route::get('/ekspor-kunjungan',          'exportVisits')->name('export-visits')->middleware('throttle:20,1');
        Route::get('/setoran/ekspor',            'exportDeposits')->name('deposits.export')->middleware('throttle:20,1');
        Route::post('/pengaturan',               'updateSettings')->name('settings.update');
        Route::post('/penugasan',                'storeAssignment')->name('assignments.store');
        Route::delete('/penugasan/{assignment}', 'destroyAssignment')->name('assignments.destroy')->whereNumber('assignment');

        Route::get('/setoran',                   'deposits')->name('deposits');
        Route::get('/setoran/{deposit}',         'showDeposit')->name('deposits.show')->whereNumber('deposit');
        Route::put('/setoran/{deposit}',         'approveDeposit')->name('deposits.update')->whereNumber('deposit');
        Route::put('/setoran/{deposit}/tolak',   'rejectDeposit')->name('deposits.reject.update')->whereNumber('deposit');
    });
});
