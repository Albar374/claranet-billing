<?php

use App\Http\Controllers\Features\SlaAdminController;
use App\Http\Controllers\Features\SlaExportController;
use Illuminate\Support\Facades\Route;

/*
| SLA TIKET & ESKALASI — di-require dari routes/web.php (top-level).
| Admin: middleware grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
|   Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): semua sla.* → sla.index.
|   Route berakhiran create/store/edit/update/destroy wajib sla.index.edit (dicek ulang di controller).
| Ekspor: nama sla.report.export → GuardNominalExport berlaku seperti ekspor lain.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])
    ->prefix('sla-tiket')->name('sla.')->controller(SlaAdminController::class)->group(function () {
        Route::get('/',                         'index')->name('index');
        Route::post('/pengaturan',              'updateSettings')->name('settings.update');
        Route::post('/hitung-ulang',            'recompute')->name('recompute.store')->middleware('throttle:6,1');

        Route::get('/kebijakan',                'policies')->name('policies');
        Route::get('/kebijakan/tambah',         'createPolicy')->name('policies.create');
        Route::post('/kebijakan',               'storePolicy')->name('policies.store');
        Route::get('/kebijakan/{policy}/ubah',  'editPolicy')->name('policies.edit')->whereNumber('policy');
        Route::put('/kebijakan/{policy}',       'updatePolicy')->name('policies.update')->whereNumber('policy');
        Route::delete('/kebijakan/{policy}',    'destroyPolicy')->name('policies.destroy')->whereNumber('policy');

        Route::get('/laporan',                  'report')->name('report');
    });

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->prefix('sla-tiket')->name('sla.')->controller(SlaExportController::class)->group(function () {
        Route::get('/laporan/ekspor', 'report')->name('report.export');
    });
