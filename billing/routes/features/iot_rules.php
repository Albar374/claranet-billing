<?php

use App\Http\Controllers\Features\IotAlertController;
use App\Http\Controllers\Features\IotRuleController;
use Illuminate\Support\Facades\Route;

/*
| MODUL PERANGKAT IoT — Aturan & Peringatan. Di-require dari routes/web.php.
| Permission: iot.rules.* / iot.alerts.* → iot.index (resolver menu.access); create/store/edit/update/destroy
| wajib iot.index.edit (menu.access), toggle/pengaturan/tandai/selesai dicek ulang di controller.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->prefix('iot')->group(function () {
    Route::prefix('aturan')->name('iot.rules.')->controller(IotRuleController::class)->group(function () {
        Route::get('/',                   'index')->name('index');
        Route::get('/baru',               'create')->name('create');
        Route::post('/',                  'store')->name('store');
        Route::post('/pengaturan',        'updateSettings')->name('settings.update');
        Route::get('/{rule}/ubah',        'edit')->name('edit')->whereNumber('rule');
        Route::put('/{rule}',             'update')->name('update')->whereNumber('rule');
        Route::post('/{rule}/toggle',     'toggle')->name('toggle')->whereNumber('rule');
        Route::delete('/{rule}',          'destroy')->name('destroy')->whereNumber('rule');
    });

    Route::prefix('peringatan')->name('iot.alerts.')->controller(IotAlertController::class)->group(function () {
        Route::get('/',                   'index')->name('index');
        Route::get('/ekspor',             'export')->name('export')->middleware('throttle:20,1');
        Route::post('/{alert}/tangani',   'acknowledge')->name('acknowledge')->whereNumber('alert');
        Route::post('/{alert}/selesai',   'resolve')->name('resolve')->whereNumber('alert');
    });
});
