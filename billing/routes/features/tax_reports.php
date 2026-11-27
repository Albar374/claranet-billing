<?php

use App\Http\Controllers\Features\TaxReportController;
use Illuminate\Support\Facades\Route;

// LAPORAN PAJAK & REGULASI — PPN keluaran, ekspor CSV e-Faktur, rekap BHP Telekomunikasi & USO.
// Permission tax-reports.index (menu.access); ubah tarif dicek di controller (tax-reports.index.edit).
// NPWP/NITKU pelanggan disimpan dari form edit pelanggan → customers.tax-id.update (customers.index.edit).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('laporan-pajak')->name('tax-reports.')->controller(TaxReportController::class)->group(function () {
        Route::get('/',                'index')->name('index');
        Route::post('/pengaturan',     'updateSettings')->name('settings');
        Route::get('/efaktur.csv',     'exportEfaktur')->name('export-efaktur');
        Route::get('/coretax.xml',     'exportCoretax')->name('export-coretax');
        Route::get('/bhp-uso',         'exportBhpUso')->name('export-bhp');
    });
    Route::post('customers/{customer}/npwp', [TaxReportController::class, 'updateCustomerTaxId'])
        ->name('customers.tax-id.update');
});
