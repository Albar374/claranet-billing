<?php
use App\Http\Controllers\Api\CustomerPortalApiController;
use App\Http\Controllers\Api\TeknisiApiController;
use Illuminate\Support\Facades\Route;

// ── Public routes (no token) ────────────────────────────────────────────────
Route::prefix('pelanggan')->group(function () {
    Route::post('/request-otp', [CustomerPortalApiController::class, 'requestOtp']);
    Route::post('/verify-otp',  [CustomerPortalApiController::class, 'verifyOtp']);
    Route::post('/login',       [CustomerPortalApiController::class, 'loginDirect']);

    // Public: slides & announcements (no auth needed)
    Route::get('/slides',        [CustomerPortalApiController::class, 'slides']);
    Route::get('/announcements', [CustomerPortalApiController::class, 'announcements']);

    // Public: app version check (no auth needed)
    Route::get('/app-version',   [CustomerPortalApiController::class, 'appVersion']);
});

// ── Protected routes (token required) ─────────────────────────────────────
// PENTING: `api.company` WAJIB jalan sebelum `auth:sanctum` agar default DB
// sudah ter-switch ke perusahaan customer (mysql / mysql_b) saat Sanctum
// lookup token + load model Customer.
Route::prefix('pelanggan')
    ->middleware(['api.company', 'auth:sanctum'])
    ->group(function () {
        Route::post('/logout',              [CustomerPortalApiController::class, 'logout']);
        Route::get('/dashboard',            [CustomerPortalApiController::class, 'dashboard']);
        Route::get('/profile',              [CustomerPortalApiController::class, 'profile']);
        Route::get('/usage',                [CustomerPortalApiController::class, 'usage']);

        // FCM Token
        Route::post('/fcm-token',           [CustomerPortalApiController::class, 'registerFcmToken']);

        // Notifications
        Route::get('/notifications',                    [CustomerPortalApiController::class, 'notifications']);
        Route::post('/notifications/{id}/read',         [CustomerPortalApiController::class, 'markNotificationRead']);
        Route::post('/notifications/read-all',          [CustomerPortalApiController::class, 'markAllNotificationsRead']);

        // Invoices
        Route::get('/invoices',             [CustomerPortalApiController::class, 'invoices']);
        Route::get('/invoices/{id}',        [CustomerPortalApiController::class, 'invoiceDetail']);
        Route::post('/invoices/{id}/pay',   [CustomerPortalApiController::class, 'initiatePayment']);
        Route::post('/invoices/{id}/qris-status',    [CustomerPortalApiController::class, 'queryQris']);
        Route::get('/invoices/{id}/payment-status', [CustomerPortalApiController::class, 'checkPaymentStatus']);
        Route::post('/invoices/{id}/doku-sync',     [CustomerPortalApiController::class, 'syncDokuStatus']);

        // Tickets
        Route::get('/tickets',              [CustomerPortalApiController::class, 'tickets']);
        Route::post('/tickets',             [CustomerPortalApiController::class, 'storeTicket']);
        Route::get('/tickets/{id}',         [CustomerPortalApiController::class, 'ticketDetail']);
        Route::post('/tickets/{id}/progress', [CustomerPortalApiController::class, 'addProgress']);

        // Device
        Route::get('/device',               [CustomerPortalApiController::class, 'device']);
        Route::put('/device/wifi',          [CustomerPortalApiController::class, 'updateWifi']);
        Route::post('/device/reboot',       [CustomerPortalApiController::class, 'rebootDevice']);

        // Multi-akun & password
        Route::post('/switch-account',      [CustomerPortalApiController::class, 'switchAccount']);
        Route::post('/change-password',     [CustomerPortalApiController::class, 'changePassword']);

        // Misc
        Route::get('/complaint-types',      [CustomerPortalApiController::class, 'complaintTypes']);
        Route::get('/contact',              [CustomerPortalApiController::class, 'contact']);
    });

// ── Portal Teknisi (Pandawa Access) ────────────────────────────────────────
Route::prefix('teknisi')->group(function () {
    Route::post('/login', [TeknisiApiController::class, 'login']);
});

Route::prefix('teknisi')
    ->middleware(['auth:sanctum', 'staff.user'])
    ->group(function () {
        Route::post('/logout',                        [TeknisiApiController::class, 'logout']);
        Route::get('/dashboard',                      [TeknisiApiController::class, 'dashboard']);
        Route::get('/profile',                        [TeknisiApiController::class, 'profile']);
        Route::post('/profile/avatar',                [TeknisiApiController::class, 'updateAvatar']);

        // Tickets
        Route::get('/tickets',                        [TeknisiApiController::class, 'tickets']);
        Route::get('/tickets/{ticket}',               [TeknisiApiController::class, 'ticketDetail']);
        Route::post('/tickets/{ticket}/progress',     [TeknisiApiController::class, 'addProgress']);
        Route::post('/tickets/{ticket}/photos',       [TeknisiApiController::class, 'uploadPhotos']);
        Route::post('/tickets/{ticket}/close',        [TeknisiApiController::class, 'closeTicket']);

        // Inventory
        Route::get('/my-items',                       [TeknisiApiController::class, 'myItems']);
        Route::get('/available-items',                [TeknisiApiController::class, 'availableItems']);

        // Requests
        Route::get('/requests',                       [TeknisiApiController::class, 'requests']);
        Route::post('/requests',                      [TeknisiApiController::class, 'storeRequest']);
    });

// ── Integrasi mesin-ke-mesin (MyAsistant, bot CS WhatsApp) ─────────────────
// Prefix grup api → /api/integrasi/*. Tanpa user login: autentikasi lewat header
// X-Service-Key (EnsureServiceKey). Alat hanya untuk pelanggan pengirim (X-Pengirim).
// `throttle:integrasi` sengaja SEBELUM `service.key` agar tebakan kunci ikut dibatasi.
// Dokumentasi: docs/integrasi-myasistant.md
Route::prefix('integrasi')
    ->middleware(['throttle:integrasi', 'service.key'])
    ->controller(\App\Http\Controllers\Api\IntegrasiController::class)
    ->group(function () {
        Route::get('/ping',            'ping')->name('integrasi.ping');
        Route::get('/tools',           'tools')->name('integrasi.tools');
        Route::get('/areas',           'areas')->name('integrasi.areas');
        Route::post('/tools/execute',  'execute')->name('integrasi.tools.execute');
        Route::post('/pelanggan/cari', 'cariPelanggan')->name('integrasi.pelanggan.cari');
        Route::post('/pelanggan/verifikasi',   'verifikasi')->name('integrasi.pelanggan.verifikasi');
        Route::delete('/pelanggan/verifikasi', 'hapusVerifikasi')->name('integrasi.pelanggan.verifikasi.hapus');
    });
// Balasan MyAssistant untuk chat aplikasi pelanggan (AppChat). Perusahaan dari X-Company.
Route::prefix('integrasi')
    ->middleware(['throttle:integrasi', 'service.key'])
    ->group(function () {
        Route::post('/chat/balas', [\App\Http\Controllers\Api\IntegrasiChatController::class, 'balas'])->name('integrasi.chat.balas');
    });

// ── Aplikasi Android staf (MySkynet): portal teknisi + absensi + HR ──────
// Login akun billing → token Sanctum "staff-app". Fitur teknisi memakai endpoint
// /api/teknisi/* di atas dengan token yang sama. Dokumentasi: docs/aplikasi-staf.md
Route::prefix('staff')->group(function () {
    Route::post('/login', [\App\Http\Controllers\Api\StaffApiController::class, 'login'])->middleware('throttle:20,1');
    // Cek versi APK (publik, dipakai auto-update sebelum & sesudah login).
    Route::get('/app-version', [\App\Http\Controllers\StaffAppController::class, 'version'])->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'staff.user'])->group(function () {
        $s = \App\Http\Controllers\Api\StaffApiController::class;
        $a = \App\Http\Controllers\Api\StaffAbsenApiController::class;
        $h = \App\Http\Controllers\Api\StaffHrApiController::class;

        Route::post('/logout', [$s, 'logout']);
        Route::get('/me',      [$s, 'me']);
        Route::get('/menu',    [$s, 'menu']);
        Route::post('/web-session', [$s, 'webSession'])->middleware('throttle:60,1,staff-web');
        Route::post('/password',    [$s, 'changePassword'])->middleware('throttle:10,1,staff-pwd');
        Route::post('/avatar',      [$s, 'updateAvatar'])->middleware('throttle:20,1,staff-avatar');
        Route::delete('/avatar',    [$s, 'deleteAvatar'])->middleware('throttle:20,1,staff-avatar');

        Route::prefix('absen')->group(function () use ($a) {
            Route::get('/',                      [$a, 'summary']);
            Route::post('/scan',                 [$a, 'scan'])->middleware('throttle:20,1');
            Route::post('/rekam-wajah',          [$a, 'enroll'])->middleware('throttle:10,1');
            Route::get('/riwayat',               [$a, 'history']);
            Route::get('/izin/jenis',            [$a, 'leaveTypes']);
            Route::get('/izin',                  [$a, 'leaves']);
            Route::post('/izin',                 [$a, 'leavesStore'])->middleware('throttle:20,1');
            Route::get('/izin/{leave}/lampiran', [$a, 'leavesFile']);
            Route::delete('/izin/{leave}',       [$a, 'leavesCancel']);
        });

        Route::prefix('hr')->group(function () use ($h) {
            Route::get('/',                      [$h, 'summary']);
            Route::get('/absensi',               [$h, 'records']);
            Route::get('/karyawan',              [$h, 'employees']);
            Route::get('/izin',                  [$h, 'leaves']);
            Route::post('/izin/{leave}/review',  [$h, 'leavesReview']);
            Route::get('/izin/{leave}/lampiran', [$h, 'leavesFile']);
        });

        // HRIS: koreksi absensi, reimbursement, persetujuan, notifikasi
        $x = \App\Http\Controllers\Api\StaffHrisApiController::class;
        Route::get('/koreksi',                       [$x, 'corrections']);
        Route::post('/koreksi',                      [$x, 'correctionsStore'])->middleware('throttle:20,1');
        Route::get('/koreksi/{correction}/lampiran', [$x, 'correctionsFile']);
        Route::get('/reimburse',                     [$x, 'reimbursements']);
        Route::post('/reimburse',                    [$x, 'reimbursementsStore'])->middleware('throttle:20,1');
        Route::get('/reimburse/{reimbursement}/{kind}', [$x, 'reimbursementsFile'])->whereIn('kind', ['bukti', 'bukti-transfer']);
        Route::get('/persetujuan',                   [$x, 'approvals']);
        Route::post('/persetujuan/koreksi/{correction}',     [$x, 'approveCorrection']);
        Route::post('/persetujuan/reimburse/{reimbursement}', [$x, 'approveReimbursement']);
        Route::get('/notifikasi',                    [$x, 'notifications']);
        Route::post('/notifikasi/baca-semua',        [$x, 'notificationsReadAll']);
        Route::post('/notifikasi/{id}/baca',         [$x, 'notificationsRead'])->whereNumber('id');

        // Slip gaji saya (penggajian): hanya slip periode DISETUJUI / DIBAYAR milik karyawan login.
        // Kontrak: docs/payroll-contract.md
        $g = \App\Http\Controllers\Api\StaffPayrollApiController::class;
        Route::get('/gaji',                 [$g, 'index']);
        // Bukti potong 1721-A1 — didaftarkan sebelum /gaji/{payslip} (juga dibatasi whereNumber).
        Route::get('/gaji/a1',              [$g, 'a1Index']);
        Route::get('/gaji/a1/{year}/pdf',   [$g, 'a1Pdf'])->whereNumber('year')->middleware('throttle:30,1,staff-gaji-a1-pdf');
        Route::get('/gaji/{payslip}',       [$g, 'show'])->whereNumber('payslip');
        Route::get('/gaji/{payslip}/pdf',   [$g, 'pdf'])->whereNumber('payslip')->middleware('throttle:30,1,staff-gaji-pdf');

        // Kasbon saya: daftar + ringkasan, ajukan, detail + riwayat cicilan, batalkan.
        // Kontrak: docs/hr-finance-v2-contract.md §1
        $kb = \App\Http\Controllers\Api\StaffLoanApiController::class;
        Route::get('/kasbon',               [$kb, 'index']);
        Route::post('/kasbon',              [$kb, 'store'])->middleware('throttle:10,1,staff-kasbon-store');
        Route::get('/kasbon/{loan}',        [$kb, 'show'])->whereNumber('loan');
        Route::post('/kasbon/{loan}/batal', [$kb, 'cancel'])->whereNumber('loan');

        // Data kepegawaian & saldo cuti saya. Kontrak: docs/hr-finance-v2-contract.md §6–§7
        $kp = \App\Http\Controllers\Api\StaffEmploymentApiController::class;
        Route::get('/kepegawaian',                    [$kp, 'show']);
        Route::get('/kepegawaian/dokumen/{document}', [$kp, 'document'])->whereNumber('document')->middleware('throttle:30,1,staff-kepeg-doc');
        Route::get('/cuti/saldo',                     [$kp, 'leaveBalance']);

        // CCTV (SSO): token mesin + base_url; aplikasi memanggil mesin langsung. Kontrak: docs/cctv-contract.md §7
        Route::get('/cctv/session', [\App\Http\Controllers\Api\StaffCctvApiController::class, 'session'])->middleware('throttle:30,1,staff-cctv');

        // Mesin modul native (menu billing tampil native): baca dari definisi modul,
        // tulis diteruskan ke route web asli (WebProxy). Dokumentasi: docs/app-native-engine.md
        // Throttle memakai prefix sendiri agar tidak berbagi counter dengan endpoint lain.
        $m = \App\Http\Controllers\Api\StaffModuleApiController::class;
        Route::prefix('m')->group(function () use ($m) {
            Route::middleware('throttle:120,1,staff-m')->group(function () use ($m) {
                Route::get('/',                          [$m, 'modules']);
                Route::get('/{module}/schema',           [$m, 'schema']);
                Route::get('/{module}/page',             [$m, 'page']);
                Route::get('/{module}/form',             [$m, 'form']);
                Route::get('/{module}/options/{field}',  [$m, 'options']);
                Route::get('/{module}',                  [$m, 'index']);
                Route::get('/{module}/{id}/form',        [$m, 'form']);
                Route::get('/{module}/{id}/download/{action}', [$m, 'download']);
                Route::get('/{module}/{id}',             [$m, 'show']);
            });
            Route::middleware('throttle:60,1,staff-mw')->group(function () use ($m) {
                Route::post('/{module}',                       [$m, 'store']);
                Route::put('/{module}/{id}',                   [$m, 'update']);
                Route::delete('/{module}/{id}',                [$m, 'destroy']);
                Route::post('/{module}/{id}/action/{action}',  [$m, 'action']);
            });
        });
    });
});

require __DIR__.'/features/upgrade_api.php';
require __DIR__.'/features/boost_api.php'; // SPEED BOOST: API aplikasi pelanggan
require __DIR__.'/features/customer_app_api.php'; // Saldo, kontrak, gangguan, promo, survei, app-config (aplikasi pelanggan)
require __DIR__.'/features/prepaid_api.php'; // PAKET PRABAYAR: GET prabayar, POST prabayar/beli (C3)
require __DIR__.'/features/quality_api.php'; // KUALITAS KONEKSI: GET /api/pelanggan/kualitas (C1)
require __DIR__.'/features/chat_api.php'; // Chat CS aplikasi pelanggan (AppChat)
require __DIR__.'/features/autopay_api.php'; // Bayar Otomatis (auto-debit saldo) aplikasi pelanggan
require __DIR__.'/features/bank_mutation_api.php'; // MUTASI BANK: GET /api/pelanggan/invoices/{id}/transfer (C3)
require __DIR__.'/features/loyalty_api.php'; // POIN LOYALITAS: GET poin, POST poin/tukar (C2)
require __DIR__.'/features/fup_api.php'; // FUP & NIGHT BOOST: GET fup, POST fup/topup (C1)
require __DIR__.'/features/partner_api.php'; // WEBHOOK & API KEY MITRA: REST /api/partner/v1/* (Bearer kunci mitra)
require __DIR__.'/features/iot_api.php'; // PERANGKAT IoT: webhook publik /api/iot/hook/{token}
