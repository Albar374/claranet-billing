<?php

use App\Http\Controllers\Features\TrafficSetupController;
use Illuminate\Support\Facades\Route;

// MONITORING TRAFIK UPLINK — setup: pengaturan + pendaftaran interface uplink (menu MONITORING).
// Permission traffic-setup.index (menu.access dari prefix nama route); aksi tulis dicek .edit di controller.
// Dasbor trafik (grafik/ringkasan) ada di routes/features/traffic_dashboard.php.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('trafik-uplink-setup', [TrafficSetupController::class, 'index'])->name('traffic-setup.index');
    Route::get('trafik-uplink-setup/baca-interface', [TrafficSetupController::class, 'discover'])
        ->middleware('throttle:30,1')->name('traffic-setup.discover');
    Route::post('trafik-uplink-setup', [TrafficSetupController::class, 'store'])->name('traffic-setup.store');
    Route::get('trafik-uplink-setup/{uplink}/ubah', [TrafficSetupController::class, 'edit'])->whereNumber('uplink')->name('traffic-setup.edit');
    Route::put('trafik-uplink-setup/{uplink}', [TrafficSetupController::class, 'update'])->whereNumber('uplink')->name('traffic-setup.update');
    Route::delete('trafik-uplink-setup/{uplink}', [TrafficSetupController::class, 'destroy'])->whereNumber('uplink')->name('traffic-setup.destroy');
    Route::post('trafik-uplink-setup/{uplink}/uji', [TrafficSetupController::class, 'test'])->whereNumber('uplink')
        ->middleware('throttle:20,1')->name('traffic-setup.test');
    Route::put('trafik-uplink-setup/pengaturan', [TrafficSetupController::class, 'updateSettings'])->name('traffic-setup.settings.update');
});
