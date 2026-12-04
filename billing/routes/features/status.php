<?php

use App\Http\Controllers\IncidentController;
use App\Http\Controllers\StatusPageController;
use Illuminate\Support\Facades\Route;

/*
| Fitur STATUS — Status Page & Insiden Gangguan Massal.
| Di-require dari routes/web.php (setelah route publik landing, sebelum grup admin, atau di akhir file).
*/

// ── Publik: status page ─────────────────────────────────────────────────
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/status', [StatusPageController::class, 'index'])->name('status.public');
    Route::get('/status/insiden/{incident}', [StatusPageController::class, 'show'])->whereNumber('incident')->name('status.incident');
});

// ── Admin: insiden (permission incidents.index / incidents.index.edit) ──
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('insiden')->name('incidents.')->controller(IncidentController::class)->group(function () {
        Route::get('/',                         'index')->name('index');
        Route::get('buat',                      'create')->name('create');
        Route::post('/',                        'store')->name('store');
        Route::get('pratinjau-area',            'preview')->name('preview');
        Route::get('kompensasi',                'credits')->name('credits');
        // Ekspor Excel (permission incidents.index via menu.access; diblokir GuardNominalExport untuk user bersensor)
        Route::get('ekspor',                    'export')->middleware('throttle:20,1')->name('export');
        Route::get('kompensasi/ekspor',         'exportCredits')->middleware('throttle:20,1')->name('credits.export');
        Route::get('{incident}/ekspor-terdampak', 'exportAffected')->whereNumber('incident')->middleware('throttle:20,1')->name('export-terdampak');
        Route::delete('kompensasi/{creditNote}', 'cancelCredit')->whereNumber('creditNote')->name('credits.destroy');
        Route::get('{incident}',                'show')->whereNumber('incident')->name('show');
        Route::get('{incident}/edit',           'edit')->whereNumber('incident')->name('edit');
        Route::put('{incident}',                'update')->whereNumber('incident')->name('update');
        Route::delete('{incident}',             'destroy')->whereNumber('incident')->name('destroy');
        Route::post('{incident}/update',        'storeUpdate')->whereNumber('incident')->name('updates.store');
        Route::post('{incident}/hitung-ulang',  'resync')->whereNumber('incident')->name('resync.update');
        Route::post('{incident}/tiket',         'linkTicket')->whereNumber('incident')->name('tickets.store');
        Route::delete('{incident}/tiket/{ticket}', 'unlinkTicket')->whereNumber('incident')->whereNumber('ticket')->name('tickets.destroy');
        Route::post('{incident}/kompensasi',    'compensate')->whereNumber('incident')->name('compensation.store');
    });
});
