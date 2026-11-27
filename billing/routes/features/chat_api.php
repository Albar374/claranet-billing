<?php

use App\Http\Controllers\Api\CustomerChatApiController;
use Illuminate\Support\Facades\Route;

// ── Chat CS aplikasi pelanggan (AppChat: asisten MyAssistant / AI billing + CS Online). ──
// Di-require dari routes/api.php (prefix /api otomatis). Limiter bernama `pelanggan-chat`
// (AppServiceProvider) — JANGAN `throttle:N,M` (Customer bukan Authenticatable).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum', 'throttle:pelanggan-chat'])
    ->group(function () {
        $c = CustomerChatApiController::class;

        Route::get('/chat',      [$c, 'index']);
        Route::post('/chat',     [$c, 'send']);
        Route::post('/chat/cs',  [$c, 'requestCs']);
    });
