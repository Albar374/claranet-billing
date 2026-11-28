<?php

use App\Http\Controllers\Api\CustomerLoyaltyApiController;
use Illuminate\Support\Facades\Route;

// ── POIN LOYALITAS (API aplikasi pelanggan, kontrak C2). Di-require dari routes/api.php. ──
// Limiter bernama (Customer bukan Authenticatable → JANGAN throttle:N,M): baca `pelanggan-app-read`,
// tulis `pelanggan-app-write` (AppServiceProvider).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/poin',        [CustomerLoyaltyApiController::class, 'show'])->middleware('throttle:pelanggan-app-read');
        Route::post('/poin/tukar', [CustomerLoyaltyApiController::class, 'redeem'])->middleware('throttle:pelanggan-app-write');
    });
