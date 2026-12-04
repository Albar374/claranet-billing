<?php

use App\Http\Controllers\Features\FixedAssetController;
use Illuminate\Support\Facades\Route;

/*
| ASET TETAP & PENYUSUTAN — di-require dari routes/web.php (top-level).
| Admin: middleware disalin dari grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
| Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): fixed-assets.index = lihat, laporan, ekspor.
| Route *.create/*.store/*.edit/*.update/*.destroy butuh fixed-assets.index.edit; dispose & run dicek ulang di controller.
| Ekspor Excel: nama route berakhiran .export (GuardNominalExport) + throttle:20,1.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('aset-tetap')->name('fixed-assets.')->controller(FixedAssetController::class)->group(function () {
        Route::get('/',                          'index')->name('index');
        Route::get('/ekspor',                    'export')->name('export')->middleware('throttle:20,1');
        Route::get('/laporan',                   'reports')->name('reports');
        Route::get('/laporan/penyusutan/ekspor', 'exportMonthly')->name('reports.depreciation.export')->middleware('throttle:20,1');
        Route::get('/laporan/lokasi/ekspor',     'exportLocation')->name('reports.location.export')->middleware('throttle:20,1');
        Route::post('/penyusutan',               'run')->name('run');
        Route::post('/pengaturan',               'updateSettings')->name('settings.update');

        Route::get('/buat',                      'create')->name('create');
        Route::post('/',                         'store')->name('store');
        Route::get('/{asset}',                   'show')->name('show')->whereNumber('asset');
        Route::get('/{asset}/jadwal/ekspor',     'exportSchedule')->name('schedule.export')->whereNumber('asset')->middleware('throttle:20,1');
        Route::get('/{asset}/edit',              'edit')->name('edit')->whereNumber('asset');
        Route::put('/{asset}',                   'update')->name('update')->whereNumber('asset');
        Route::delete('/{asset}',                'destroy')->name('destroy')->whereNumber('asset');
        Route::post('/{asset}/pelepasan',        'dispose')->name('dispose')->whereNumber('asset');
    });
});
