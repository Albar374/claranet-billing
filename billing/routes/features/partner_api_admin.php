<?php

use App\Http\Controllers\Features\PartnerApiAdminController;
use Illuminate\Support\Facades\Route;

/*
| WEBHOOK & API KEY MITRA — halaman admin "Integrasi Mitra" + dokumentasi publik. Di-require dari routes/web.php.
|   - Admin  : ['auth', 'app.licensed', 'menu.access', 'no.cache']; permission partner-api.index (lihat);
|              route berakhiran store/update/destroy wajib partner-api.index.edit (dicek ulang di controller).
|   - Publik : /api-mitra/dokumentasi (404 bila partner_api_enabled = 0) — tanpa data rahasia.
*/

Route::get('/api-mitra/dokumentasi', [PartnerApiAdminController::class, 'publicDocs'])
    ->name('partner-docs.public')->middleware('throttle:60,1');

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])
    ->prefix('integrasi-mitra')->name('partner-api.')->controller(PartnerApiAdminController::class)->group(function () {
        Route::get('/',                                  'index')->name('index');
        Route::get('/dokumentasi',                       'docs')->name('docs');
        Route::post('/pengaturan',                       'updateSettings')->name('settings.update');

        Route::post('/kunci',                            'storeKey')->name('keys.store');
        Route::put('/kunci/{key}',                       'updateKey')->name('keys.update')->whereNumber('key');
        Route::post('/kunci/{key}/putar',                'rotateKey')->name('keys.rotate.update')->whereNumber('key');
        Route::delete('/kunci/{key}',                    'destroyKey')->name('keys.destroy')->whereNumber('key');

        Route::post('/webhook',                          'storeWebhook')->name('webhooks.store');
        Route::put('/webhook/{webhook}',                 'updateWebhook')->name('webhooks.update')->whereNumber('webhook');
        Route::post('/webhook/{webhook}/secret',         'rotateSecret')->name('webhooks.secret.update')->whereNumber('webhook');
        Route::post('/webhook/{webhook}/tes',            'testWebhook')->name('webhooks.test.store')->whereNumber('webhook')->middleware('throttle:10,1');
        Route::delete('/webhook/{webhook}',              'destroyWebhook')->name('webhooks.destroy')->whereNumber('webhook');

        Route::get('/pengiriman/{delivery}',             'delivery')->name('deliveries.show')->whereNumber('delivery');
        Route::post('/pengiriman/{delivery}/ulang',      'retryDelivery')->name('deliveries.retry.update')->whereNumber('delivery')->middleware('throttle:20,1');
    });
