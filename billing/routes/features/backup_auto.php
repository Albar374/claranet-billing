<?php

use App\Http\Controllers\Features\BackupAutoController;
use Illuminate\Support\Facades\Route;

// BACKUP OTOMATIS & OFFSITE — jadwal, retensi, enkripsi, target S3/SFTP, riwayat, unduh, uji restore (SISTEM).
// Permission backup-auto.index (menu.access dari nama route; aksi tulis dicek .edit di controller / menu.access);
// backup-auto.download = permission TERPISAH (nama *.download → GuardNominalExport menolak user bersensor nominal).
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->prefix('backup-otomatis')->name('backup-auto.')
    ->controller(BackupAutoController::class)->group(function () {
        Route::get('/',                     'index')->name('index');
        Route::put('/pengaturan',           'updateSettings')->name('settings.update');
        Route::post('/jalankan',            'run')->name('run')->middleware('throttle:6,1');
        Route::post('/tes-target',          'testTarget')->name('test-target')->middleware('throttle:10,1');
        Route::get('/{run}/unduh',          'download')->name('download')->whereNumber('run')->middleware('throttle:20,1');
        Route::post('/{run}/uji-restore',   'restoreTest')->name('restore-test')->whereNumber('run')->middleware('throttle:6,1');
        Route::delete('/{run}',             'destroy')->name('destroy')->whereNumber('run');
    });
