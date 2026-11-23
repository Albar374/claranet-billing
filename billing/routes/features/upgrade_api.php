<?php

use App\Http\Controllers\Api\PackageChangeApiController;
use Illuminate\Support\Facades\Route;

// ── UPGRADE (API aplikasi pelanggan): di-require dari routes/api.php (prefix /api otomatis). ──
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/ubah-paket',                 [PackageChangeApiController::class, 'index']);
        Route::post('/ubah-paket',                [PackageChangeApiController::class, 'store'])->middleware('throttle:pelanggan-app-write');
        Route::post('/ubah-paket/{id}/batal',     [PackageChangeApiController::class, 'cancel'])->whereNumber('id');
        Route::post('/cuti-berlangganan',         [PackageChangeApiController::class, 'holdStore'])->middleware('throttle:pelanggan-app-write');
        Route::post('/cuti-berlangganan/{id}/batal', [PackageChangeApiController::class, 'holdCancel'])->whereNumber('id');
    });
