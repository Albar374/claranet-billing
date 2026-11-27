<?php

use App\Http\Controllers\Features\LowStockController;
use Illuminate\Support\Facades\Route;

/*
| STOK MENIPIS + DRAFT PEMBELIAN (menu Inventaris). Permission inventory.low-stock (+ .edit untuk tulis).
| URL di bawah /inventaris (bukan /inventory) agar tidak tertangkap wildcard Route::resource('inventory').
*/
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('inventaris/stok-menipis',                      [LowStockController::class, 'index'])->name('inventory.low-stock');
    Route::post('inventaris/stok-menipis/draft',               [LowStockController::class, 'storeDraft'])->name('inventory.low-stock.drafts.store');
    Route::get('inventaris/stok-menipis/draft/{draft}',        [LowStockController::class, 'showDraft'])->whereNumber('draft')->name('inventory.low-stock.drafts.show');
    Route::put('inventaris/stok-menipis/draft/{draft}',        [LowStockController::class, 'updateDraft'])->whereNumber('draft')->name('inventory.low-stock.drafts.update');
    Route::put('inventaris/stok-menipis/pengaturan',           [LowStockController::class, 'updateSettings'])->name('inventory.low-stock.settings.update');
});
