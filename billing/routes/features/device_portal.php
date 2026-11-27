<?php

use App\Http\Controllers\Features\DevicePortalController;
use Illuminate\Support\Facades\Route;

/*
| PERANGKAT (portal pelanggan): tombol "Segarkan" — minta ONT melapor ulang daftar perangkat tersambung
| (GenieACS refreshObject Hosts). Di-require dari routes/web.php. Middleware = group portal pelanggan existing;
| dibatasi juga per pelanggan di controller (1x per 2 menit).
*/

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::post('/perangkat/segarkan', [DevicePortalController::class, 'refresh'])->name('device.refresh')->middleware('throttle:10,1');
});
