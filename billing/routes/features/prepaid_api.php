<?php

use App\Http\Controllers\Api\CustomerPrepaidApiController;
use Illuminate\Support\Facades\Route;

// ── PAKET PRABAYAR (API aplikasi pelanggan, kontrak C3). Di-require dari routes/api.php. ──
// Limiter bernama (Customer bukan Authenticatable → JANGAN throttle:N,M): baca `pelanggan-app-read`,
// tulis `pelanggan-app-write` (AppServiceProvider).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/prabayar',       [CustomerPrepaidApiController::class, 'show'])->middleware('throttle:pelanggan-app-read');
        Route::post('/prabayar/beli', [CustomerPrepaidApiController::class, 'buy'])->middleware('throttle:pelanggan-app-write');
    });
