<?php

use App\Http\Controllers\Api\CustomerFupApiController;
use Illuminate\Support\Facades\Route;

// ── FUP & NIGHT BOOST (API aplikasi pelanggan, kontrak C1). Di-require dari routes/api.php. ──
// Limiter bernama (Customer bukan Authenticatable → JANGAN throttle:N,M): baca `pelanggan-app-read`,
// tulis `pelanggan-app-write` (AppServiceProvider).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/fup',        [CustomerFupApiController::class, 'show'])->middleware('throttle:pelanggan-app-read');
        Route::post('/fup/topup', [CustomerFupApiController::class, 'topup'])->middleware('throttle:pelanggan-app-write');
    });
