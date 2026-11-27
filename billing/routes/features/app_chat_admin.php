<?php

use App\Http\Controllers\Features\AppChatSettingController;
use Illuminate\Support\Facades\Route;

// CHAT APLIKASI & MYASSISTANT — pengaturan di bawah CS Online.
// Nama route cs-online.app-chat.* → menu.access memetakan ke permission cs-online.index
// (lihat); aksi tulis dicek di controller (Administrator/Developer atau cs-online.index.edit).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->group(function () {
    Route::prefix('cs-online/chat-aplikasi')->name('cs-online.app-chat.')->controller(AppChatSettingController::class)->group(function () {
        Route::get('/',             'index')->name('settings');
        Route::post('/',            'update')->name('update');
        Route::post('/tes-koneksi', 'test')->name('test');
    });
});
