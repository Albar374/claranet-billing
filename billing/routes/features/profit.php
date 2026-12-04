<?php

use App\Http\Controllers\Features\ProfitController;
use Illuminate\Support\Facades\Route;

/*
| LABA PER POP / AREA — di-require dari routes/web.php (top-level).
| Admin: middleware disalin dari grup admin existing ['auth', 'app.licensed', 'menu.access', 'no.cache'].
| Permission (nama route = permission, diselesaikan CheckMenuAccess per segmen): profit.index = lihat, detail, ekspor CSV.
| Route *.create/*.store/*.edit/*.update/*.destroy butuh profit.index.edit (dicek ulang di controller).
*/

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('laba-pop')->name('profit.')->controller(ProfitController::class)->group(function () {
        Route::get('/',                            'index')->name('index');
        Route::get('/ekspor',                      'export')->name('export')->middleware('throttle:20,1');
        Route::get('/ekspor-excel',                'exportExcel')->name('export-excel')->middleware('throttle:20,1');
        Route::get('/detail/{dimension}/{entity}', 'show')->name('show')
            ->where('dimension', 'pop|odc|zone|regional')->whereNumber('entity');
        Route::post('/pengaturan',                 'updateSettings')->name('settings.update');

        Route::get('/biaya/buat',                  'itemCreate')->name('items.create');
        Route::post('/biaya',                      'itemStore')->name('items.store');
        Route::get('/biaya/{item}/edit',           'itemEdit')->name('items.edit')->whereNumber('item');
        Route::put('/biaya/{item}',                'itemUpdate')->name('items.update')->whereNumber('item');
        Route::delete('/biaya/{item}',             'itemDestroy')->name('items.destroy')->whereNumber('item');
    });
});
