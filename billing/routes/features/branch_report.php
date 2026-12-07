<?php

use App\Http\Controllers\Features\BranchReportController;
use Illuminate\Support\Facades\Route;

// LAPORAN PER CABANG — baca-saja (menu LAPORAN). Permission branch-reports.index (menu.access dari prefix nama route).
// ?branch=<id> = drill-down per area + tunggakan teratas. branch-reports.export diblokir GuardNominalExport untuk user bersensor nominal.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('laporan-cabang', [BranchReportController::class, 'index'])->name('branch-reports.index');
    Route::get('laporan-cabang/ekspor', [BranchReportController::class, 'export'])->middleware('throttle:20,1')->name('branch-reports.export');
});
