<?php

use App\Http\Controllers\Features\IpamController;
use Illuminate\Support\Facades\Route;

// IPAM — pemakaian IP Pool, daftar IP statis, deteksi konflik (baca-saja, menu MIKROTIK).
// Permission ipam.index (menu.access dari prefix nama route); pengaturan dicek .edit di controller.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('ipam', [IpamController::class, 'index'])->name('ipam.index');
    Route::get('ipam/ekspor', [IpamController::class, 'export'])->middleware('throttle:20,1')->name('ipam.export');
    Route::get('ipam/pool/{pool}', [IpamController::class, 'pool'])->whereNumber('pool')->name('ipam.pool');
    Route::put('ipam/pengaturan', [IpamController::class, 'updateSettings'])->name('ipam.settings.update');
});
