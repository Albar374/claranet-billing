<?php

use App\Http\Controllers\Features\IotEnergyController;
use Illuminate\Support\Facades\Route;

/*
| MODUL PERANGKAT IoT — ENERGI & BIAYA LISTRIK PER POP (/iot/energi). Di-require dari routes/web.php (top-level).
| Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): iot.energy.* → iot.index (lihat & ekspor).
| Route *.store/*.update/*.destroy butuh iot.index.edit (dicek ulang di controller). Ekspor diblokir GuardNominalExport
| untuk user bersensor nominal.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('iot/energi')->name('iot.energy.')->controller(IotEnergyController::class)->group(function () {
        Route::get('/',                         'index')->name('index');
        Route::get('/ekspor',                   'export')->name('export')->middleware('throttle:20,1');
        Route::post('/pengaturan',              'updateSettings')->name('settings.update');
        Route::post('/tarif',                   'tariffStore')->name('tariffs.store');
        Route::delete('/tarif/{tariff}',        'tariffDestroy')->name('tariffs.destroy')->whereNumber('tariff');
        Route::post('/perangkat/{device}',      'deviceUpdate')->name('devices.update')->whereNumber('device');
        Route::post('/hitung-ulang',            'recalculate')->name('recalculate.store');
        Route::post('/posting-laba',            'post')->name('posting.store');
    });
});
