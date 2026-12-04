<?php

use App\Http\Controllers\Features\SalesTargetController;
use App\Http\Controllers\Features\SalesTargetPortalController;
use Illuminate\Support\Facades\Route;

/*
| TARGET SALES & PAPAN PERINGKAT (admin + portal sales). Di-require dari routes/web.php.
| Middleware disalin dari group existing:
|   - Admin        : ['auth', 'app.licensed', 'menu.access', 'no.cache']
|   - Portal sales : ['auth', 'portal:sales', 'no.cache'] prefix sales-portal, name salesportal.
| Permission admin: sales-targets.index (lihat) — route *.store / *.destroy butuh sales-targets.index.edit.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('target-sales')->name('sales-targets.')->controller(SalesTargetController::class)->group(function () {
        Route::get('/',                  'index')->name('index');
        Route::get('/sales/{sales}',     'show')->name('show')->whereNumber('sales');
        // Ekspor Excel (nama *.export* → GuardNominalExport; izin sales-targets.index)
        Route::get('/ekspor',            'export')->name('export')->middleware('throttle:20,1');
        Route::get('/ekspor-area',       'exportArea')->name('export-area')->middleware('throttle:20,1');
        Route::post('/pengaturan',       'updateSettings')->name('settings.update');
        Route::post('/target',           'store')->name('targets.store');
        Route::post('/target/salin',     'copy')->name('copy.store');
        Route::delete('/target/{target}', 'destroy')->name('targets.destroy')->whereNumber('target');
    });
});

Route::middleware(['auth', 'portal:sales', 'no.cache'])->prefix('sales-portal')->name('salesportal.')->group(function () {
    Route::get('/target-saya', [SalesTargetPortalController::class, 'index'])->name('targets');
});
