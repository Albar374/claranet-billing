<?php

use App\Http\Controllers\Api\CustomerQualityApiController;
use Illuminate\Support\Facades\Route;

// ── API aplikasi pelanggan: Kualitas Koneksi (kontrak C1). Di-require dari routes/api.php. ──
// Limiter bernama `pelanggan-app-read` (Customer bukan Authenticatable → JANGAN throttle:N,M).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/kualitas', [CustomerQualityApiController::class, 'show'])->middleware('throttle:pelanggan-app-read');
    });
