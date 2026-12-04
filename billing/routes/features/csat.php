<?php

use App\Http\Controllers\CsatController;
use App\Http\Controllers\CsatPublicController;
use Illuminate\Support\Facades\Route;

// ── Survei Kepuasan (CSAT + NPS) ─────────────────────────────────────────

// Publik: halaman survei mobile via token unik (tanpa login).
Route::get('/survei/{token}', [CsatPublicController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('survey.public.show');
Route::post('/survei/{token}', [CsatPublicController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:10,1')->name('survey.public.submit');

// Admin: dashboard survei (permission csat.index; .edit = pengaturan & tiket tindak lanjut).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::get('survei-kepuasan', [CsatController::class, 'index'])->name('csat.index');
    Route::get('survei-kepuasan/ekspor', [CsatController::class, 'export'])->middleware('throttle:20,1')->name('csat.export');
    Route::post('survei-kepuasan/{survey}/tindak-lanjut', [CsatController::class, 'followup'])->whereNumber('survey')->name('csat.followup');
    Route::put('survei-kepuasan/pengaturan', [CsatController::class, 'updateSettings'])->name('csat.settings.update');
});
