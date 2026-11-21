<?php

use App\Http\Controllers\Features\BoostPortalController;
use Illuminate\Support\Facades\Route;

/*
| Fitur SPEED BOOST — portal pelanggan (Agent B). Di-require dari routes/web.php.
| Middleware disalin persis dari group portal pelanggan existing. Halaman 404 bila boost_enabled
| mati / tabel belum ada (guard di controller). Route admin boosts.* ada di file fitur admin.
*/

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/speed-boost',            [BoostPortalController::class, 'index'])->name('boost');
    Route::post('/speed-boost/{id}/beli', [BoostPortalController::class, 'buy'])->name('boost.buy')->whereNumber('id')->middleware('throttle:10,1');
});
