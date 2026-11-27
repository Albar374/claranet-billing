<?php

use App\Http\Controllers\Api\CustomerAutopayApiController;
use Illuminate\Support\Facades\Route;

// ── API aplikasi pelanggan: Bayar Otomatis (auto-debit saldo). Di-require dari routes/api.php. ──
// Limiter bernama (Customer bukan Authenticatable → JANGAN throttle:N,M): baca `pelanggan-app-read`,
// tulis `pelanggan-app-write` (AppServiceProvider).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/saldo/auto-bayar',  [CustomerAutopayApiController::class, 'show'])->middleware('throttle:pelanggan-app-read');
        Route::post('/saldo/auto-bayar', [CustomerAutopayApiController::class, 'update'])->middleware('throttle:pelanggan-app-write');
    });
