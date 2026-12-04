<?php

use App\Http\Controllers\Features\CapacityController;
use Illuminate\Support\Facades\Route;

// KAPASITAS JARINGAN — keterisian port ODP/ODC + permintaan belum tercover (menu INFRASTRUKTUR).
// Permission capacity.index (menu.access dari prefix nama route); pengaturan dicek .edit di controller.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('kapasitas-jaringan', [CapacityController::class, 'index'])->name('capacity.index');
    Route::get('kapasitas-jaringan/ekspor', [CapacityController::class, 'export'])->middleware('throttle:20,1')->name('capacity.export');
    Route::put('kapasitas-jaringan/pengaturan', [CapacityController::class, 'updateSettings'])->name('capacity.settings.update');
});
