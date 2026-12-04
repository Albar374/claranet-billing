<?php

use App\Http\Controllers\Features\DeviceRetrievalAdminController;
use App\Http\Controllers\Features\DeviceRetrievalExportController;
use App\Http\Controllers\Features\DeviceRetrievalTaskController;
use Illuminate\Support\Facades\Route;

/*
| PENARIKAN PERANGKAT PELANGGAN BERHENTI — di-require dari routes/web.php (top-level).
| Admin: middleware grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
|   Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): semua device-retrieval.* → device-retrieval.index.
|   Route berakhiran store/update wajib device-retrieval.index.edit (dicek ulang di controller).
| Teknisi: middleware portal teknisi existing ['auth', 'portal:teknisi', 'no.cache'] — hanya tugas miliknya.
| Aksi catat hasil teknisi juga dipanggil modul aplikasi staf (app/AppModules/DeviceRetrieval) lewat WebProxy.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])
    ->prefix('penarikan-perangkat')->name('device-retrieval.')->controller(DeviceRetrievalAdminController::class)->group(function () {
        Route::get('/',                              'index')->name('index');
        Route::get('/laporan',                       'report')->name('report');
        Route::post('/pengaturan',                   'updateSettings')->name('settings.update');
        Route::post('/pelanggan/{customer}/buat',    'store')->name('tasks.store')->whereNumber('customer');
        Route::get('/tugas/{ticket}',                'show')->name('tasks.show')->whereNumber('ticket');
        Route::post('/tugas/{ticket}/teknisi',       'assign')->name('tasks.update')->whereNumber('ticket');
        Route::post('/tugas/{ticket}/siapkan',       'prepare')->name('tasks.prepare.store')->whereNumber('ticket');
        Route::post('/tugas/{ticket}/perangkat',     'addItem')->name('items.store')->whereNumber('ticket');
        Route::post('/perangkat/{item}/hasil',       'recordItem')->name('items.update')->whereNumber('item')->middleware('throttle:60,1');
        Route::post('/perangkat/{item}/ditagih',     'charge')->name('items.charge.update')->whereNumber('item');
    });

// Ekspor Excel (izin device-retrieval.index via menu.access; nama *.export → GuardNominalExport untuk akun bersensor nominal).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->get('/penarikan-perangkat/ekspor', DeviceRetrievalExportController::class)->name('device-retrieval.export');

Route::middleware(['auth', 'portal:teknisi', 'no.cache'])
    ->prefix('teknisi/penarikan-perangkat')->name('teknisi.device-retrieval.')->controller(DeviceRetrievalTaskController::class)->group(function () {
        Route::get('/',                        'index')->name('index');
        Route::get('/{ticket}',                'show')->name('show')->whereNumber('ticket');
        Route::post('/perangkat/{item}/hasil', 'recordItem')->name('items.update')->whereNumber('item')->middleware('throttle:60,1');
    });
