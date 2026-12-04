<?php

use App\Http\Controllers\Features\OwnerReportController;
use Illuminate\Support\Facades\Route;

// LAPORAN OWNER OTOMATIS — ringkasan mingguan/bulanan → PDF → WA/email owner.

// ── Publik: link unduh bertanda tangan (berlaku 14 hari, dikirim via WA). ?c = id perusahaan (ikut ditandatangani).
Route::get('laporan-owner/file/{report}', [OwnerReportController::class, 'file'])
    ->whereNumber('report')->middleware(['signed', 'throttle:30,1'])->name('owner-report.file');

// ── Admin. Permission owner-report.index (menu.access); aksi tulis dicek di controller (owner-report.index.edit).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('laporan-owner')->name('owner-report.')->controller(OwnerReportController::class)->group(function () {
        Route::get('/',                 'index')->name('index');
        Route::post('/pengaturan',      'updateSettings')->name('settings');
        Route::post('/buat',            'generate')->name('generate');
        Route::get('/pratinjau',        'preview')->name('preview');
        Route::get('/ekspor',           'export')->name('export')->middleware('throttle:20,1');
        Route::get('/{report}/unduh',   'download')->name('download')->whereNumber('report');
    });
});
