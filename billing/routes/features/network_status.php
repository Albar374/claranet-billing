<?php

use App\Http\Controllers\Features\NetworkStatusController;
use Illuminate\Support\Facades\Route;

// STATUS LIVE PETA JARINGAN — status online/offline massal + ODP suspect + insiden aktif.
// Middleware disalin dari grup admin yang membungkus route network-map.* di routes/web.php;
// permission diturunkan menu.access dari prefix nama route "network-map" (= menu Peta Jaringan).
// ?fresh=1 memaksa hitung ulang (bisa konek ke MikroTik) → dibatasi throttle.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:60,1'])->group(function () {
    Route::get('network-map/status', [NetworkStatusController::class, 'status'])->name('network-map.status');
});
