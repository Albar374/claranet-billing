<?php

use App\Http\Controllers\Features\ChurnController;
use App\Http\Controllers\Features\TerminationCreditController;
use Illuminate\Support\Facades\Route;

// ── RETENSI: Pelanggan Berisiko (churn alert) + Kredit Berhenti Langganan ─────────
// Permission churn.index / termination-credits.index (lihat); aksi tulis butuh *.index.edit (dicek juga di controller).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('pelanggan-berisiko', [ChurnController::class, 'index'])->name('churn.index');
    Route::get('pelanggan-berisiko/ekspor', [ChurnController::class, 'export'])->middleware('throttle:20,1')->name('churn.export');
    Route::post('pelanggan-berisiko/hitung-ulang', [ChurnController::class, 'recompute'])->name('churn.recompute');
    Route::put('pelanggan-berisiko/pengaturan', [ChurnController::class, 'updateSettings'])->name('churn.settings.update');
    Route::post('pelanggan-berisiko/{customer}/tindak-lanjut', [ChurnController::class, 'followup'])->whereNumber('customer')->name('churn.followup');
    Route::post('pelanggan-berisiko/{customer}/whatsapp', [ChurnController::class, 'whatsapp'])->whereNumber('customer')->name('churn.whatsapp');
    Route::post('pelanggan-berisiko/{customer}/tiket', [ChurnController::class, 'ticket'])->whereNumber('customer')->name('churn.ticket');

    Route::get('kredit-berhenti', [TerminationCreditController::class, 'index'])->name('termination-credits.index');
    Route::get('kredit-berhenti/ekspor', [TerminationCreditController::class, 'export'])->middleware('throttle:20,1')->name('termination-credits.export');
    Route::put('kredit-berhenti/pengaturan', [TerminationCreditController::class, 'updateSettings'])->name('termination-credits.settings.update');
    Route::put('kredit-berhenti/{credit}', [TerminationCreditController::class, 'update'])->whereNumber('credit')->name('termination-credits.update');
});
