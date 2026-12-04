<?php

use App\Http\Controllers\Features\MaintenanceAdminController;
use App\Http\Controllers\Features\MaintenanceExportController;
use App\Http\Controllers\Features\MaintenanceTaskController;
use Illuminate\Support\Facades\Route;

/*
| PERAWATAN BERKALA ASET — di-require dari routes/web.php (top-level).
| Admin: middleware grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
|   Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): semua maintenance.* → maintenance.index.
|   Route berakhiran create/store/edit/update/destroy wajib maintenance.index.edit (dicek ulang di controller).
| Teknisi: middleware portal teknisi existing ['auth', 'portal:teknisi', 'no.cache'] — hanya tugas miliknya.
| Aksi isi checklist / selesaikan juga dipanggil modul aplikasi staf (app/AppModules/Operasional) lewat WebProxy.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])
    ->prefix('perawatan-berkala')->name('maintenance.')->controller(MaintenanceAdminController::class)->group(function () {
        Route::get('/',                          'index')->name('index');
        Route::post('/pengaturan',               'updateSettings')->name('settings.update');

        Route::get('/rencana',                   'plans')->name('plans');
        Route::get('/rencana/tambah',            'createPlan')->name('plans.create');
        Route::post('/rencana',                  'storePlan')->name('plans.store');
        Route::get('/rencana/{plan}/ubah',       'editPlan')->name('plans.edit')->whereNumber('plan');
        Route::put('/rencana/{plan}',            'updatePlan')->name('plans.update')->whereNumber('plan');
        Route::delete('/rencana/{plan}',         'destroyPlan')->name('plans.destroy')->whereNumber('plan');
        Route::post('/rencana/{plan}/buat-tugas','generatePlanTask')->name('plans.generate.store')->whereNumber('plan');

        Route::get('/tugas',                     'tasks')->name('tasks');
        Route::get('/tugas/{task}',              'showTask')->name('tasks.show')->whereNumber('task');
        Route::put('/tugas/{task}',              'updateTask')->name('tasks.update')->whereNumber('task');
        Route::post('/tugas/{task}/selesai',     'completeTask')->name('tasks.complete.update')->whereNumber('task');
        Route::post('/tugas/{task}/batal',       'cancelTask')->name('tasks.cancel.update')->whereNumber('task');
        Route::post('/checklist/{item}',         'fillItem')->name('items.update')->whereNumber('item')->middleware('throttle:60,1');

        Route::get('/riwayat',                   'history')->name('history');
    });

// Ekspor Excel (izin maintenance.index via menu.access; nama *.export* → GuardNominalExport untuk akun bersensor nominal).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->prefix('perawatan-berkala')->name('maintenance.')->controller(MaintenanceExportController::class)->group(function () {
        Route::get('/tugas/ekspor',     'tasks')->name('tasks.export');
        Route::get('/kepatuhan/ekspor', 'compliance')->name('export-compliance');
        Route::get('/riwayat/ekspor',   'history')->name('history.export');
    });

Route::middleware(['auth', 'portal:teknisi', 'no.cache'])
    ->prefix('teknisi/perawatan')->name('teknisi.maintenance.')->controller(MaintenanceTaskController::class)->group(function () {
        Route::get('/',                    'index')->name('index');
        Route::get('/{task}',              'show')->name('show')->whereNumber('task');
        Route::post('/checklist/{item}',   'fillItem')->name('items.update')->whereNumber('item')->middleware('throttle:60,1');
        Route::post('/{task}/selesai',     'complete')->name('complete')->whereNumber('task')->middleware('throttle:30,1');
    });
