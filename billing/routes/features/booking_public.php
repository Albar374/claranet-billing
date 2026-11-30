<?php

use App\Http\Controllers\Features\BookingPublicAdminController;
use App\Http\Controllers\Features\BookingPublicController;
use Illuminate\Support\Facades\Route;

// BOOKING JADWAL PEMASANGAN — sisi pelanggan (tanpa login): slot di /daftar, pilih jadwal dari halaman
// status, self-service lihat/ubah/batal /jadwal-pasang/{token}. Semua 404 bila booking_enabled mati.

// ── Publik ───────────────────────────────────────────────────────────────────
Route::prefix('jadwal-pasang')->name('booking.public.')->group(function () {
    Route::get('/slot', [BookingPublicController::class, 'slots'])->middleware('throttle:30,1')->name('slots');

    Route::get('/pilih/{track}', [BookingPublicController::class, 'pickForm'])
        ->where('track', '[A-Za-z0-9]{20,64}')->middleware('throttle:30,1')->name('pick');
    Route::post('/pilih/{track}', [BookingPublicController::class, 'pick'])
        ->where('track', '[A-Za-z0-9]{20,64}')->middleware('throttle:6,1')->name('pick.submit');

    Route::get('/{token}', [BookingPublicController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('show');
    Route::post('/{token}/ubah', [BookingPublicController::class, 'reschedule'])
        ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:6,1')->name('reschedule');
    Route::post('/{token}/batal', [BookingPublicController::class, 'cancel'])
        ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:6,1')->name('cancel');
});

// ── Admin: template WA calon pelanggan (izin menu booking.index; simpan butuh booking.index.edit) ──
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('jadwal-pemasangan/pesan-wa', [BookingPublicAdminController::class, 'edit'])->name('booking.wa-templates');
    Route::put('jadwal-pemasangan/pesan-wa', [BookingPublicAdminController::class, 'update'])->name('booking.wa-templates.update');
});
