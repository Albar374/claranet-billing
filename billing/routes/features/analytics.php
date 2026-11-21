<?php

use App\Http\Controllers\Features\BusinessAnalyticsController;
use Illuminate\Support\Facades\Route;

// ── Analitik Bisnis (prediksi churn + proyeksi pendapatan) ────────────────
// Permission analytics.index (read-only); analytics.export ikut analytics.index lewat menu.access
// dan diblokir GuardNominalExport untuk user bersensor nominal.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('analitik-bisnis', [BusinessAnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('analitik-bisnis/export', [BusinessAnalyticsController::class, 'export'])->name('analytics.export');
});
