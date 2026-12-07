<?php

use App\Http\Controllers\Features\IotHookController;
use Illuminate\Support\Facades\Route;

// ── MODUL PERANGKAT IoT: webhook publik per perangkat (token = iot_devices.hook_token). Di-require dari routes/api.php. ──
// Tanpa auth (token di URL), throttle per IP 120/menit. Perusahaan ditentukan dari DB tempat token ditemukan.
// GET diterima untuk perangkat yang hanya bisa memanggil URL (mis. Shelly actions: ?door_open=1).
Route::match(['get', 'post'], '/iot/hook/{token}', IotHookController::class)
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:120,1')
    ->name('api.iot.hook');
