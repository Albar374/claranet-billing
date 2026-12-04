<?php

use App\Http\Controllers\OnlineSignupController;
use Illuminate\Support\Facades\Route;

// PENDAFTARAN ONLINE — halaman publik /daftar + cek area + lacak status, dan saklar admin.

// ── Publik ───────────────────────────────────────────────────────────────────
Route::prefix('daftar')->name('signup.')->group(function () {
    Route::get('/', [OnlineSignupController::class, 'form'])->name('form');
    Route::post('/', [OnlineSignupController::class, 'store'])->middleware('throttle:5,1')->name('store');
    Route::post('/cek-area', [OnlineSignupController::class, 'checkArea'])->middleware('throttle:20,1')->name('check-area');
    Route::get('/cek', [OnlineSignupController::class, 'lookupForm'])->name('lookup');
    Route::post('/cek', [OnlineSignupController::class, 'lookup'])->middleware('throttle:10,1')->name('lookup.submit');
    Route::get('/status/{token}', [OnlineSignupController::class, 'status'])
        ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('status');
});

// ── Admin (izin menu "Request Pemasangan": installation-requests.index + edit) ──
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::post('installation-requests/signup-settings', [OnlineSignupController::class, 'updateSettings'])
        ->name('installation-requests.signup.update');
    // Ekspor Excel daftar request. URI 2 segmen: file ini di-require SETELAH GET installation-requests/{installationRequest}
    // di web.php, jadi 'installation-requests/ekspor' akan tertangkap route detail.
    Route::get('installation-requests/ekspor/excel', [\App\Http\Controllers\InstallationRequestController::class, 'export'])
        ->middleware('throttle:20,1')->name('installation-requests.export');
});
