<?php

use App\Http\Controllers\Features\BankMutationApiController;
use Illuminate\Support\Facades\Route;

// ── MUTASI BANK: instruksi transfer kode unik (API aplikasi pelanggan, kontrak C3). Di-require dari routes/api.php. ──
// Path mengikuti endpoint invoice existing (/invoices/{id}/...). Limiter bernama `pelanggan-app-read`
// (Customer bukan Authenticatable → JANGAN throttle:N,M).
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::get('/invoices/{id}/transfer', [BankMutationApiController::class, 'show'])
            ->whereNumber('id')->middleware('throttle:pelanggan-app-read');
    });
