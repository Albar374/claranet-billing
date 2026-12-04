<?php

use App\Http\Controllers\Features\ApprovalAdminController;
use App\Http\Controllers\Features\ApprovalMineController;
use Illuminate\Support\Facades\Route;

/*
| PERSETUJUAN BERJENJANG (admin). Di-require dari routes/web.php.
| approvals.*      : permission approvals.index (kotak masuk, riwayat, detail). Setujui / tolak / pengaturan butuh
|                    approvals.index.edit (dicek di controller; settings.update juga oleh CheckMenuAccess).
| approval-mine.*  : "Permintaan Saya" — tanpa permission menu (semua staf admin), data dibatasi pembuatnya.
*/
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('persetujuan')->name('approvals.')->controller(ApprovalAdminController::class)->group(function () {
        Route::get('/',                    'index')->name('index');
        Route::get('/ekspor',              'export')->name('export')->middleware('throttle:20,1');
        Route::post('/pengaturan',         'updateSettings')->name('settings.update');
        Route::get('/{approval}',          'show')->name('show')->whereNumber('approval');
        Route::post('/{approval}/setujui', 'approve')->name('approve')->whereNumber('approval')->middleware('throttle:30,1');
        Route::post('/{approval}/tolak',   'reject')->name('reject')->whereNumber('approval')->middleware('throttle:30,1');
    });

    Route::prefix('persetujuan-saya')->name('approval-mine.')->controller(ApprovalMineController::class)->group(function () {
        Route::get('/',                  'index')->name('index');
        Route::get('/{approval}',        'show')->name('show')->whereNumber('approval');
        Route::post('/{approval}/batal', 'cancel')->name('cancel')->whereNumber('approval');
    });
});
