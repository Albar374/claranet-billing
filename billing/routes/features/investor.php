<?php

use App\Http\Controllers\Features\InvestorAdminController;
use App\Http\Controllers\Features\InvestorPublicController;
use Illuminate\Support\Facades\Route;

/*
| BAGI HASIL INVESTOR — di-require dari routes/web.php (top-level).
| Publik (tanpa login, token 40 karakter milik investor, hanya bila link berbagi aktif):
|   laporan-investor/{token}                     → investor.share
|   laporan-investor/{token}/{statement}/pdf     → investor.share.pdf
| Admin: middleware disalin dari grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
| Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen):
|   - investor.index  : lihat. Route *.create/*.store/*.edit/*.update/*.destroy butuh investor.index.edit
|                       (dicek ulang di controller).
|   - investor.payout : investor.payout.* (setujui / batalkan persetujuan / tandai dibayar) — terpisah dari lihat.
*/

$investorToken = '[A-Za-z0-9]{40}';

Route::get('laporan-investor/{token}', [InvestorPublicController::class, 'show'])
    ->where('token', $investorToken)->middleware('throttle:60,1')->name('investor.share');
Route::get('laporan-investor/{token}/{statement}/pdf', [InvestorPublicController::class, 'pdf'])
    ->where('token', $investorToken)->whereNumber('statement')->middleware('throttle:30,1')->name('investor.share.pdf');

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('bagi-hasil-investor')->name('investor.')->controller(InvestorAdminController::class)->group(function () {
        Route::get('/',                                 'index')->name('index');
        Route::post('/pengaturan',                      'updateSettings')->name('settings.update');
        Route::get('/laporan/ekspor',                   'statementsExport')->name('statements.export')->middleware('throttle:20,1');

        // Investor
        Route::get('/investor/buat',                    'investorCreate')->name('investors.create');
        Route::post('/investor',                        'investorStore')->name('investors.store');
        Route::get('/investor/{investor}/edit',         'investorEdit')->name('investors.edit')->whereNumber('investor');
        Route::put('/investor/{investor}',              'investorUpdate')->name('investors.update')->whereNumber('investor');
        Route::delete('/investor/{investor}',           'investorDestroy')->name('investors.destroy')->whereNumber('investor');
        Route::put('/investor/{investor}/link',         'shareLink')->name('investors.share.update')->whereNumber('investor');

        // Kontrak
        Route::get('/kontrak/buat',                     'contractCreate')->name('contracts.create');
        Route::post('/kontrak',                         'contractStore')->name('contracts.store');
        Route::get('/kontrak/{contract}',               'contractShow')->name('contracts.show')->whereNumber('contract');
        Route::get('/kontrak/{contract}/edit',          'contractEdit')->name('contracts.edit')->whereNumber('contract');
        Route::put('/kontrak/{contract}',               'contractUpdate')->name('contracts.update')->whereNumber('contract');
        Route::delete('/kontrak/{contract}',            'contractDestroy')->name('contracts.destroy')->whereNumber('contract');

        // Laporan
        Route::post('/laporan/buat',                    'generate')->name('statements.generate.store')->middleware('throttle:10,1');
        Route::get('/laporan/{statement}',              'statementShow')->name('statements.show')->whereNumber('statement');
        Route::put('/laporan/{statement}/hitung-ulang', 'regenerate')->name('statements.regenerate.update')->whereNumber('statement');
        Route::get('/laporan/{statement}/pdf',          'statementPdf')->name('statements.pdf')->whereNumber('statement');
        Route::get('/laporan/{statement}/ekspor',       'statementLinesExport')->name('statements.lines.export')->whereNumber('statement')->middleware('throttle:20,1');
        Route::get('/laporan/{statement}/bukti',        'statementProof')->name('statements.proof')->whereNumber('statement');
        Route::post('/laporan/{statement}/kirim-wa',    'sendWa')->name('statements.wa.store')->whereNumber('statement')->middleware('throttle:20,1');

        // Setujui & bayar (permission investor.payout)
        Route::post('/laporan/{statement}/setujui',     'approve')->name('payout.approve')->whereNumber('statement');
        Route::post('/laporan/{statement}/batal-setuju','revert')->name('payout.revert')->whereNumber('statement');
        Route::post('/laporan/{statement}/bayar',       'pay')->name('payout.pay')->whereNumber('statement');
    });
});
