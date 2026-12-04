<?php

use App\Http\Controllers\Features\SecurityAdminController;
use App\Http\Controllers\Features\SecurityProfileController;
use App\Http\Controllers\Features\TwoFactorChallengeController;
use Illuminate\Support\Facades\Route;

/*
| KEAMANAN LOGIN (2FA, kunci akun, riwayat login & sesi). Di-require dari routes/web.php.
|  - Verifikasi 2FA saat login : ['guest'] — user BELUM login (data "login tertunda" di sesi).
|  - Profil → Keamanan Akun   : ['auth', 'no.cache'] — milik akun sendiri, tanpa permission menu.
|  - Admin                    : ['auth', 'app.licensed', 'menu.access', 'no.cache']
|      security.index  (lihat; *.update butuh security.index.edit; aksi user dicek canEditMenu di controller)
|      security.logins (Riwayat Login + ekspor Excel *.export)
*/

Route::middleware(['guest', 'no.cache'])->prefix('login')->controller(TwoFactorChallengeController::class)->group(function () {
    Route::get('/verifikasi',                'show')->name('login.2fa');
    Route::post('/verifikasi',               'verify')->name('login.2fa.verify')->middleware('throttle:10,1');
    Route::post('/verifikasi/kirim-wa',      'sendWa')->name('login.2fa.send')->middleware('throttle:3,1');
    Route::post('/verifikasi/batal',         'cancel')->name('login.2fa.cancel');
    Route::get('/aktifkan-2fa',              'setup')->name('login.2fa.setup');
    Route::post('/aktifkan-2fa',             'setupConfirm')->name('login.2fa.setup.confirm')->middleware('throttle:10,1');
    Route::post('/aktifkan-2fa/kirim-wa',    'setupSendWa')->name('login.2fa.setup.send')->middleware('throttle:3,1');
});

Route::middleware(['auth', 'no.cache'])->prefix('profile/keamanan')->name('profile.security.')->controller(SecurityProfileController::class)->group(function () {
    Route::post('/totp/mulai',          'totpStart')->name('totp.start');
    Route::post('/totp/konfirmasi',     'totpConfirm')->name('totp.confirm')->middleware('throttle:10,1');
    Route::post('/batal',               'cancelSetup')->name('cancel');
    Route::post('/wa/kirim',            'waSend')->name('wa.send')->middleware('throttle:3,1');
    Route::post('/wa/konfirmasi',       'waConfirm')->name('wa.confirm')->middleware('throttle:10,1');
    Route::post('/nonaktif',            'disable')->name('disable')->middleware('throttle:10,1');
    Route::post('/kode-pemulihan',      'recovery')->name('recovery')->middleware('throttle:10,1');
    Route::post('/perangkat/lupakan',   'forgetDevices')->name('devices.forget');
    Route::post('/sesi-lain',           'logoutOthers')->name('logout-others')->middleware('throttle:10,1');
    Route::post('/sesi/akhiri',         'destroySession')->name('session.destroy')->middleware('throttle:30,1');
});

Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache'])->controller(SecurityAdminController::class)->group(function () {
    Route::get('/keamanan-login',                                'index')->name('security.index');
    Route::post('/keamanan-login/pengaturan',                    'updateSettings')->name('security.settings.update');
    Route::post('/keamanan-login/user/{user}/buka-kunci',        'unlock')->name('security.users.unlock')->whereNumber('user');
    Route::post('/keamanan-login/user/{user}/reset-2fa',         'resetTwoFactor')->name('security.users.reset-2fa')->whereNumber('user');
    Route::post('/keamanan-login/user/{user}/paksa-logout',      'forceLogout')->name('security.users.force-logout')->whereNumber('user');

    Route::get('/riwayat-login',                                 'logins')->name('security.logins');
    Route::get('/riwayat-login/ekspor',                          'export')->name('security.logins.export')->middleware('throttle:20,1');
});
