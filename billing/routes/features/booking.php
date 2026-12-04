<?php

use App\Http\Controllers\Features\BookingAdminController;
use App\Http\Controllers\Features\BookingAdminTechnicianController;
use App\Http\Controllers\Features\BookingExportController;
use Illuminate\Support\Facades\Route;

/*
| BOOKING JADWAL PEMASANGAN — admin + portal teknisi. Di-require dari routes/web.php.
| Halaman publik pelanggan (/jadwal-pasang/{token}, booking.public.*) ada di routes/features/booking_public.php.
| Admin: middleware grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
|   Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): semua booking.* → booking.index.
|   Route berakhiran store/update/destroy wajib booking.index.edit (dicek ulang di controller).
| Teknisi: middleware portal teknisi existing ['auth', 'portal:teknisi', 'no.cache'] — hanya booking miliknya.
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])
    ->prefix('jadwal-pemasangan')->name('booking.')->controller(BookingAdminController::class)->group(function () {
        Route::get('/',                              'index')->name('index');
        Route::post('/pengaturan',                   'updateSettings')->name('settings.update');

        Route::get('/slot',                          'slots')->name('slots');
        Route::post('/slot',                         'storeSlot')->name('slots.store');
        Route::put('/slot/{slot}',                   'updateSlot')->name('slots.update')->whereNumber('slot');
        Route::delete('/slot/{slot}',                'destroySlot')->name('slots.destroy')->whereNumber('slot');
        Route::post('/tanggal-tutup',                'storeClosed')->name('closed.store');
        Route::delete('/tanggal-tutup/{closed}',     'destroyClosed')->name('closed.destroy')->whereNumber('closed');

        Route::post('/request/{installationRequest}', 'reserve')->name('reserve.store')->whereNumber('installationRequest');

        Route::get('/{booking}',                     'show')->name('show')->whereNumber('booking');
        Route::post('/{booking}/teknisi',            'assign')->name('assign.update')->whereNumber('booking');
        Route::post('/{booking}/ubah-jadwal',        'reschedule')->name('reschedule.update')->whereNumber('booking');
        Route::post('/{booking}/batal',              'cancel')->name('cancel.update')->whereNumber('booking');
        Route::post('/{booking}/selesai',            'done')->name('done.update')->whereNumber('booking');
        Route::post('/{booking}/tidak-hadir',        'noShow')->name('no-show.update')->whereNumber('booking');
    });

// Ekspor Excel jadwal (izin booking.index; nama *.export → GuardNominalExport untuk akun bersensor nominal).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'throttle:20,1'])
    ->get('jadwal-pemasangan/ekspor', BookingExportController::class)->name('booking.export');

Route::middleware(['auth', 'portal:teknisi', 'no.cache'])
    ->prefix('teknisi/jadwal-pasang')->name('teknisi.booking.')->controller(BookingAdminTechnicianController::class)->group(function () {
        Route::get('/',                  'index')->name('index');
        Route::post('/{booking}/selesai', 'done')->name('done')->whereNumber('booking')->middleware('throttle:30,1');
    });
