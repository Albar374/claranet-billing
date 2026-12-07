<?php

use App\Http\Controllers\Features\IotAccountController;
use App\Http\Controllers\Features\IotDashboardController;
use App\Http\Controllers\Features\IotDeviceController;
use Illuminate\Support\Facades\Route;

/*
| MODUL PERANGKAT IoT — halaman admin /iot (dasbor, akun integrasi, perangkat, grafik, perintah, pengaturan).
| Di-require dari routes/web.php. Permission (menu.access dari prefix nama route):
|   - iot.index       : semua route iot.* (lihat)
|   - iot.index.edit  : route berakhiran store/update/destroy/edit (+ dicek ulang di controller utk tes/sinkron)
|   - iot.control     : iot.control.* (kirim perintah ON/OFF/Reboot)
| Aturan & Peringatan (routes/features/iot_rules.php) dan Energi (iot_energy.php) di file masing-masing.
*/
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->prefix('iot')->name('iot.')->group(function () {
    Route::get('/', [IotDashboardController::class, 'index'])->name('index');
    Route::get('/pengaturan', [IotDashboardController::class, 'settings'])->name('settings');
    Route::put('/pengaturan', [IotDashboardController::class, 'updateSettings'])->name('settings.update');

    Route::prefix('akun')->name('accounts.')->controller(IotAccountController::class)->group(function () {
        Route::get('/',                    'index')->name('index');
        Route::get('/buat',                'create')->name('create');
        Route::post('/',                   'store')->name('store');
        Route::get('/{account}/edit',      'edit')->name('edit')->whereNumber('account');
        Route::put('/{account}',           'update')->name('update')->whereNumber('account');
        Route::delete('/{account}',        'destroy')->name('destroy')->whereNumber('account');
        Route::post('/{account}/tes',      'test')->name('test')->whereNumber('account')->middleware('throttle:20,1');
        Route::post('/{account}/sinkron',  'sync')->name('sync')->whereNumber('account')->middleware('throttle:10,1');
    });

    Route::prefix('perangkat')->name('devices.')->controller(IotDeviceController::class)->group(function () {
        Route::get('/',                     'index')->name('index');
        Route::get('/buat',                 'create')->name('create');
        Route::post('/',                    'store')->name('store');
        Route::get('/{device}',             'show')->name('show')->whereNumber('device');
        Route::get('/{device}/grafik',      'series')->name('series')->whereNumber('device');
        Route::get('/{device}/edit',        'edit')->name('edit')->whereNumber('device');
        Route::put('/{device}',             'update')->name('update')->whereNumber('device');
        Route::delete('/{device}',          'destroy')->name('destroy')->whereNumber('device');
        Route::put('/{device}/token',       'regenerateToken')->name('token.update')->whereNumber('device');
    });

    // Kirim perintah (permission iot.control)
    Route::post('/perangkat/{device}/perintah', [IotDeviceController::class, 'command'])
        ->name('control.command')->whereNumber('device')->middleware('throttle:30,1');
});
