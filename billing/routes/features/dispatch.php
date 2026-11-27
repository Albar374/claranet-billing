<?php

use App\Http\Controllers\Features\DispatchController;
use Illuminate\Support\Facades\Route;

/*
| SMART DISPATCH — status perjalanan teknisi (portal teknisi) + pengaturan (admin).
| Di-require dari routes/web.php. Saran teknisi tampil di detail tiket admin; penugasan memakai
| route penugasan existing (tickets.update / installation-tickets.technicians).
*/

// Portal teknisi — middleware disalin dari grup teknisi di web.php.
Route::middleware(['auth', 'portal:teknisi', 'no.cache'])->prefix('teknisi')->name('teknisi.')->group(function () {
    Route::post('/tiket/{ticket}/berangkat', [DispatchController::class, 'onTheWay'])->name('tickets.otw');
    Route::post('/tiket/{ticket}/tiba',      [DispatchController::class, 'arrived'])->name('tickets.arrived');
});

// Admin — izin via menu.access: tickets.dispatch-settings.update → tickets.index (+ .edit).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::put('tickets/dispatch/pengaturan', [DispatchController::class, 'updateSettings'])->name('tickets.dispatch-settings.update');
});
