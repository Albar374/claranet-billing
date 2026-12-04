<?php

use App\Http\Controllers\Features\ContractAdminController;
use App\Http\Controllers\Features\ContractPublicController;
use Illuminate\Support\Facades\Route;

// KONTRAK DIGITAL — tanda tangan pelanggan (publik, via token) + admin.
// Token publik = 40 karakter alfanumerik → tidak bentrok dengan /kontrak/template & /kontrak/{id}.

$contractToken = '[A-Za-z0-9]{40}';

// ── Publik: halaman tanda tangan (juga dibuka teknisi di HP saat pemasangan) ──
Route::get('kontrak/{token}', [ContractPublicController::class, 'show'])
    ->where('token', $contractToken)->middleware('throttle:60,1')->name('contract.sign');
Route::post('kontrak/{token}', [ContractPublicController::class, 'sign'])
    ->where('token', $contractToken)->middleware('throttle:10,1')->name('contract.sign.submit');
Route::get('kontrak/{token}/pdf', [ContractPublicController::class, 'pdf'])
    ->where('token', $contractToken)->middleware('throttle:30,1')->name('contract.pdf');

// ── Admin (middleware disalin dari grup admin existing) ──
// Permission: contracts.index (daftar; *.store/*.update/*.destroy butuh contracts.index.edit via menu.access),
// contracts.templates (template). Aksi tulis dicek lagi di controller (contracts.manage / *.edit).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('kontrak')->name('contracts.')->controller(ContractAdminController::class)->group(function () {
        Route::get('/',                           'index')->name('index');
        Route::get('/cari-pelanggan',             'search')->name('search');
        Route::get('/ekspor',                     'export')->name('export')->middleware('throttle:20,1');
        Route::post('/',                          'store')->name('store');
        Route::post('/pengaturan',                'updateSettings')->name('settings.update');
        Route::post('/{contract}/kirim-ulang',    'resend')->name('resend')->whereNumber('contract');
        Route::post('/{contract}/batalkan',       'void')->name('void')->whereNumber('contract');
        Route::get('/{contract}/pdf',             'pdf')->name('pdf')->whereNumber('contract');
        Route::get('/{contract}/tanda-tangan',    'signature')->name('signature')->whereNumber('contract');

        Route::prefix('template')->name('templates.')->group(function () {
            Route::get('/',                       'templates')->name('index');
            Route::get('/buat',                   'templateCreate')->name('create');
            Route::post('/',                      'templateStore')->name('store');
            Route::post('/pratinjau',             'templatePreviewDraft')->name('preview-draft');
            Route::get('/{template}/edit',        'templateEdit')->name('edit')->whereNumber('template');
            Route::put('/{template}',             'templateUpdate')->name('update')->whereNumber('template');
            Route::delete('/{template}',          'templateDestroy')->name('destroy')->whereNumber('template');
            Route::post('/{template}/default',    'templateDefault')->name('default')->whereNumber('template');
            Route::get('/{template}/preview',     'templatePreview')->name('preview')->whereNumber('template');
        });
    });
});
