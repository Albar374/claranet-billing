<?php

use App\Http\Controllers\Features\IntegrationHealthController;
use Illuminate\Support\Facades\Route;

// KESEHATAN INTEGRASI — status & riwayat pemeriksaan payment gateway, WA, RADIUS, MikroTik, OLT, GenieACS (MONITORING).
// Permission integration-health.index (menu.access dari prefix nama route); periksa & pengaturan dicek .edit di controller.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('kesehatan-integrasi', [IntegrationHealthController::class, 'index'])->name('integration-health.index');
    Route::get('kesehatan-integrasi/ekspor', [IntegrationHealthController::class, 'export'])->middleware('throttle:20,1')->name('integration-health.export');
    Route::post('kesehatan-integrasi/periksa', [IntegrationHealthController::class, 'run'])->middleware('throttle:6,1')->name('integration-health.run');
    Route::put('kesehatan-integrasi/pengaturan', [IntegrationHealthController::class, 'updateSettings'])->name('integration-health.settings.update');
});
