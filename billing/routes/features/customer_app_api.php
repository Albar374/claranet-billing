<?php

use App\Http\Controllers\Api\CustomerAppApiController;
use Illuminate\Support\Facades\Route;

// ── API aplikasi pelanggan: Saldo, Kontrak, Info Gangguan, Ajak Teman, Survei, App Config. ──
// Di-require dari routes/api.php (prefix /api otomatis). Dokumentasi: docs/api-aplikasi-pelanggan.md
// Aksi tulis memakai limiter bernama `pelanggan-app-write` (AppServiceProvider) — JANGAN `throttle:N,M`:
// Customer bukan Authenticatable sehingga throttle biasa 500 (getAuthIdentifier()).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        $c = CustomerAppApiController::class;

        Route::get('/app-config',              [$c, 'appConfig']);

        Route::get('/saldo',                   [$c, 'wallet']);
        Route::post('/saldo/topup',            [$c, 'walletTopup'])->middleware('throttle:pelanggan-app-write');
        Route::post('/saldo/bayar/{invoiceId}', [$c, 'walletPayInvoice'])->whereNumber('invoiceId')->middleware('throttle:pelanggan-app-write');

        Route::get('/kontrak',                 [$c, 'contract']);
        Route::get('/gangguan',                [$c, 'incidents']);
        Route::get('/promo',                   [$c, 'promo']);

        // Feed notifikasi (polling aplikasi tanpa Firebase) — limiter baca bernama `pelanggan-app-read`.
        Route::get('/notifikasi/feed',         [$c, 'notificationFeed'])->middleware('throttle:pelanggan-app-read');

        Route::get('/csat/pending',            [$c, 'csatPending']);
        Route::post('/csat/{id}',              [$c, 'csatSubmit'])->whereNumber('id')->middleware('throttle:pelanggan-app-write');
    });
