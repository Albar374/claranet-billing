<?php

use App\Http\Controllers\Features\GeoInsightController;
use Illuminate\Support\Facades\Route;

// PETA SEBARAN & HEATMAP — baca-saja (menu INFRASTRUKTUR). Permission geo-insight.index (menu.access dari prefix nama route).
// geo-insight.customers (marker pelanggan individual) dicek ulang customers.index di controller.
// geo-insight.export diblokir GuardNominalExport untuk user bersensor nominal.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('peta-sebaran', [GeoInsightController::class, 'index'])->name('geo-insight.index');
    Route::get('peta-sebaran/pelanggan', [GeoInsightController::class, 'customers'])->middleware('throttle:30,1')->name('geo-insight.customers');
    Route::get('peta-sebaran/ekspor', [GeoInsightController::class, 'export'])->middleware('throttle:20,1')->name('geo-insight.export');
});
