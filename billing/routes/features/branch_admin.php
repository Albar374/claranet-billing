<?php

use App\Http\Controllers\Features\BranchAdminController;
use App\Http\Controllers\Features\BranchSwitchController;
use Illuminate\Support\Facades\Route;

/*
| MULTI CABANG — admin /cabang (master cabang + profil, penugasan user, pemetaan zona/regional,
| sinkron pelanggan, pengaturan) + pemilih cabang aktif di header. Di-require dari routes/web.php.
| Permission: branches.index (lihat) — aksi tulis (*.store / *.update / *.destroy) butuh
| branches.index.edit (menu.access) + dicek ulang di controller (user terbatas cabang = baca-saja).
| Pemilih cabang aktif (branch.switch) TANPA menu.access: semua staf admin yang melihat
| pemilihnya boleh memakainya; validasi id cabang dilakukan di controller (BranchAccess::options()).
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('cabang')->name('branches.')->controller(BranchAdminController::class)->group(function () {
        Route::get('/',                          'index')->name('index');
        Route::post('/',                         'store')->name('store');
        Route::put('/{branch}',                  'update')->name('update')->whereNumber('branch');
        Route::delete('/{branch}',               'destroy')->name('destroy')->whereNumber('branch');
        Route::post('/{branch}/pengguna',        'updateUsers')->name('users.update')->whereNumber('branch');
        Route::post('/pemetaan/zona',            'updateZones')->name('zones.update');
        Route::post('/pemetaan/regional',        'updateRegionals')->name('regionals.update');
        Route::post('/sinkron',                  'sync')->name('sync.store');
        Route::post('/pengaturan',               'updateSettings')->name('settings.update');
        Route::post('/user/{user}/cabang',       'updateUserBranches')->name('user-branches.update')->whereNumber('user');
    });
});

Route::middleware(['auth', 'app.licensed', 'no.cache'])->group(function () {
    Route::post('cabang-aktif', [BranchSwitchController::class, 'switch'])->name('branch.switch');
});
