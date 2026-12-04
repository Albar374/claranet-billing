<?php

use App\Http\Controllers\Features\BankMutationAdminController;
use App\Http\Controllers\Features\BankMutationWebhookController;
use Illuminate\Support\Facades\Route;

/*
| MUTASI BANK OTOMATIS (admin + webhook). Di-require dari routes/web.php.
|   - Webhook publik : POST /webhook/mutasi-bank (CSRF dikecualikan oleh 'webhook/*'; auth = HMAC signature).
|   - Admin          : ['auth', 'app.licensed', 'menu.access', 'no.cache']
| Permission admin: bank-mutations.index (lihat) — route *.store / *.update butuh bank-mutations.index.edit.
*/

Route::post('/webhook/mutasi-bank', [BankMutationWebhookController::class, 'handle'])
    ->name('webhook.bank-mutation')->middleware('throttle:120,1');

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('mutasi-bank')->name('bank-mutations.')->controller(BankMutationAdminController::class)->group(function () {
        Route::get('/',                             'index')->name('index');
        Route::get('/cari-invoice',                 'invoices')->name('invoices');
        // Ekspor Excel (nama *.export* → diblokir GuardNominalExport untuk user bersensor nominal; izin = bank-mutations.index)
        Route::get('/ekspor',                       'export')->name('export')->middleware('throttle:20,1');
        Route::get('/ekspor-log',                   'exportLog')->name('export-log')->middleware('throttle:20,1');
        Route::get('/template-impor',               'template')->name('template')->middleware('throttle:20,1');
        Route::post('/pengaturan',                  'updateSettings')->name('settings.update');
        Route::post('/impor',                       'import')->name('import.store');
        Route::post('/manual',                      'storeManual')->name('manual.store');
        Route::get('/{mutation}',                   'show')->name('show')->whereNumber('mutation');
        Route::post('/{mutation}/cocokkan',         'match')->name('match.update')->whereNumber('mutation');
        Route::post('/{mutation}/abaikan',          'ignore')->name('ignore.update')->whereNumber('mutation');
        Route::post('/{mutation}/cocokkan-ulang',   'rematch')->name('rematch.update')->whereNumber('mutation');
    });
});
