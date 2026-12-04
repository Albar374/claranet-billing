<?php

use App\Http\Controllers\Features\QualityController;
use Illuminate\Support\Facades\Route;

// KUALITAS KONEKSI — peringatan flapping/offline lama + pelanggan skor terburuk (menu MONITORING).
// Permission quality.index (menu.access dari prefix nama route); aksi tulis dicek .edit di controller.
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('kualitas-koneksi', [QualityController::class, 'index'])->name('quality.index');
    Route::get('kualitas-koneksi/ekspor', [QualityController::class, 'export'])->middleware('throttle:20,1')->name('quality.export');
    Route::get('kualitas-koneksi/ekspor-skor', [QualityController::class, 'exportScores'])->middleware('throttle:20,1')->name('quality.export-skor');
    Route::post('kualitas-koneksi/{alert}/tiket', [QualityController::class, 'ticket'])->whereNumber('alert')->name('quality.ticket');
    Route::post('kualitas-koneksi/{alert}/abaikan', [QualityController::class, 'dismiss'])->whereNumber('alert')->name('quality.dismiss');
    Route::post('kualitas-koneksi/pindai', [QualityController::class, 'scan'])->middleware('throttle:6,1')->name('quality.scan');
    Route::put('kualitas-koneksi/pengaturan', [QualityController::class, 'updateSettings'])->name('quality.settings.update');
});
