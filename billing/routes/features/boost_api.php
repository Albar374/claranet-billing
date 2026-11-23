<?php

use App\Http\Controllers\Api\CustomerBoostApiController;
use Illuminate\Support\Facades\Route;

// ── SPEED BOOST (API aplikasi pelanggan): di-require dari routes/api.php (prefix /api otomatis). ──
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/boosts',              [CustomerBoostApiController::class, 'index']);
        Route::get('/boosts/history',      [CustomerBoostApiController::class, 'history']);
        Route::post('/boosts/{id}/buy',    [CustomerBoostApiController::class, 'buy'])->whereNumber('id')->middleware('throttle:pelanggan-boost-buy');
    });
