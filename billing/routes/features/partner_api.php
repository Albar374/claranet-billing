<?php

use App\Http\Controllers\Features\PartnerApiController;
use App\Support\Features\PartnerApi\PartnerApiMiddleware;
use Illuminate\Support\Facades\Route;

/*
| WEBHOOK & API KEY MITRA — REST API mitra v1. Di-require dari routes/api.php (prefix /api).
| Autentikasi: Authorization: Bearer <kunci> (PartnerApiMiddleware — bukan auth:sanctum). Rate limit per kunci di
| middleware. Scope dicek di controller. Saklar partner_api_enabled (default 0) → 503.
*/

Route::prefix('partner/v1')->name('partner-api.v1.')->middleware([PartnerApiMiddleware::class])
    ->controller(PartnerApiController::class)->group(function () {
        Route::get('/customers',          'customers')->name('customers');
        Route::get('/customers/{id}',     'customer')->name('customers.show')->whereNumber('id');
        Route::get('/invoices',           'invoices')->name('invoices');
        Route::get('/invoices/{id}',      'invoice')->name('invoices.show')->whereNumber('id');
        Route::get('/payments',           'payments')->name('payments');
        Route::get('/payments/{id}',      'payment')->name('payments.show')->whereNumber('id');
        Route::get('/tickets',            'tickets')->name('tickets');
        Route::get('/tickets/{id}',       'ticket')->name('tickets.show')->whereNumber('id');
        Route::post('/tickets',           'storeTicket')->name('tickets.store');
    });
