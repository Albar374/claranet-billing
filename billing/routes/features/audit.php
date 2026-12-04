<?php

use App\Http\Controllers\Features\AuditFindingController;
use Illuminate\Support\Facades\Route;

/*
| AUDIT & ANTI-KECURANGAN (admin). Di-require dari routes/web.php.
| Permission audit-findings.index (menu.access dari prefix nama route): lihat, detail, ekspor CSV.
| audit-findings.update / .settings.update butuh audit-findings.index.edit (CheckMenuAccess); pindai dicek di controller.
*/
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('audit-kecurangan')->name('audit-findings.')->controller(AuditFindingController::class)->group(function () {
        Route::get('/',            'index')->name('index');
        Route::get('/ekspor',      'export')->name('export');
        Route::get('/ekspor-excel', 'exportExcel')->name('export-excel')->middleware('throttle:20,1');
        Route::post('/pindai',     'scan')->name('scan')->middleware('throttle:6,1');
        Route::put('/pengaturan',  'updateSettings')->name('settings.update');
        Route::get('/{finding}',   'show')->name('show')->whereNumber('finding');
        Route::put('/{finding}',   'update')->name('update')->whereNumber('finding');
    });
});
