<?php

use App\Http\Controllers\Features\TrafficDashboardController;
use Illuminate\Support\Facades\Route;

// MONITORING TRAFIK UPLINK — dashboard baca-saja (menu MONITORING). Permission traffic.index (menu.access dari
// prefix nama route; tanpa varian Edit). Pengaturan & registrasi interface ada di routes/features/traffic.php (traffic-setup.*).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('trafik-uplink')->name('traffic.')->controller(TrafficDashboardController::class)->group(function () {
        Route::get('/',                    'index')->name('index');
        Route::get('/ekspor',              'export')->name('export')->middleware('throttle:20,1');
        Route::get('/interface/{interface}', 'show')->name('show')->whereNumber('interface');
        Route::get('/pop/{pop}',           'pop')->name('pop')->whereNumber('pop');
    });
});
