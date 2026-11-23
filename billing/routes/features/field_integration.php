<?php

use App\Http\Controllers\Features\FieldContractController;
use App\Http\Controllers\TeknisiPortalController;
use Illuminate\Support\Facades\Route;

/*
| INTEGRASI LAPANGAN — Kontrak Digital di portal teknisi + aksi modul native aplikasi staf.
| Di-require dari routes/web.php (top-level, setelah features/contract.php).
| Semua aksi aman bila fitur kontrak belum terpasang: controller membalas 404.
*/

// Portal teknisi — middleware disalin dari grup teknisi di web.php.
Route::middleware(['auth', 'portal:teknisi', 'no.cache'])->prefix('teknisi')->name('teknisi.')->group(function () {
    Route::post('/tiket/{ticket}/kontrak/buka',  [TeknisiPortalController::class, 'contractOpen'])->name('tickets.contract.open');
    Route::post('/tiket/{ticket}/kontrak/kirim', [TeknisiPortalController::class, 'contractSend'])->name('tickets.contract.send');
});

// Admin (aplikasi staf native / web) — middleware grup admin existing.
// Izin via menu.access: installation-tickets.contract.* → installation-tickets.index (tulis dicek di controller).
// Modul Kontrak (aplikasi) memakai route admin fitur kontrak: contracts.resend / contracts.pdf.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::post('installation-tickets/{ticket}/kontrak/buka',  [FieldContractController::class, 'ticketOpen'])->name('installation-tickets.contract.open');
    Route::post('installation-tickets/{ticket}/kontrak/kirim', [FieldContractController::class, 'ticketSend'])->name('installation-tickets.contract.send');
});
