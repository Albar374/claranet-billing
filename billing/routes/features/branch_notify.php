<?php

use App\Http\Controllers\Features\BranchNotifyController;
use Illuminate\Support\Facades\Route;

/*
| MULTI CABANG — Operasional per Cabang (section di halaman /cabang). Di-require dari routes/web.php.
| Middleware disalin dari group admin existing: ['auth', 'app.licensed', 'menu.access', 'no.cache'].
| Permission: branches.notify.* → branches.index (resolver menu.access); tulis wajib branches.index.edit
| (dicek ulang di controller).
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('cabang-notifikasi')->name('branches.notify.')->controller(BranchNotifyController::class)->group(function () {
        Route::post('/pengaturan',          'updateSettings')->name('settings.update');
        Route::post('/',                    'store')->name('store');
        Route::put('/{target}',             'update')->name('update')->whereNumber('target');
        Route::post('/{target}/toggle',     'toggle')->name('toggle')->whereNumber('target');
        Route::post('/{target}/tes',        'test')->name('test')->whereNumber('target')->middleware('throttle:10,1');
        Route::delete('/{target}',          'destroy')->name('destroy')->whereNumber('target');
    });
});
