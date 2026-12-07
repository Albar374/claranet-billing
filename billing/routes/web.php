<?php
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\MikrotikController;
use App\Http\Controllers\OltController;
use App\Http\Controllers\WhatsappController;
use App\Http\Controllers\PppoeProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\OdcController;
use App\Http\Controllers\OdpController;
use App\Http\Controllers\NetworkMapController;
use App\Http\Controllers\PopController;
use App\Http\Controllers\NetworkRouterController;
use App\Http\Controllers\GenieacsController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryCategoryController;
use App\Http\Controllers\InventoryUnitController;
use App\Http\Controllers\VlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\ProspectCustomerController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\ComplaintTypeController;
use App\Http\Controllers\IpPoolController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\CustomerPortalDeviceController;
use App\Http\Controllers\InstallationRequestController;
use App\Http\Controllers\TeknisiPortalController;
use App\Http\Controllers\GudangPortalController;
use App\Http\Controllers\CustomerDismantleController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\TeknisiInfraController;
use App\Http\Controllers\InfraUpdateRequestController;
use Illuminate\Support\Facades\Route;

// Secure file (KTP, dokumen identitas) — auth required, served from private disk
Route::get('/secure-file/{path}', [\App\Http\Controllers\SecureFileController::class, 'show'])
    ->where('path', '.*')
    ->name('secure.file');

// Storage fallback — serves files from storage/app/public when symlink is not available
Route::get('/storage-file/{path}', function (string $path) {
    $base     = realpath(storage_path('app/public'));
    $fullPath = realpath(storage_path('app/public/' . $path));

    // Tolak path traversal: hasil realpath() harus tetap di dalam folder public
    if (!$base || !$fullPath || !str_starts_with($fullPath, $base . DIRECTORY_SEPARATOR)) {
        abort(404);
    }
    if (!is_file($fullPath)) abort(404);

    return response()->file($fullPath);
})->where('path', '.*')->name('storage.file');

// ── Landing Page ─────────────────────────────────────────────────────────
Route::get('/', [CustomerPortalController::class, 'landing'])->name('landing');
// Unduh APK aplikasi Android staf (teknisi, absensi, HR) — publik, dipakai tombol di /login & landing.
Route::get('/aplikasi-staf/download', [\App\Http\Controllers\StaffAppController::class, 'download'])->name('staff-app.download');
// ── Aplikasi Pelanggan (publik) — info + unduh APK pelanggan; dipakai landing page perusahaan.
Route::get('/aplikasi', [\App\Http\Controllers\CustomerAppController::class, 'show'])->name('customer-app.download');
Route::get('/aplikasi/unduh', [\App\Http\Controllers\CustomerAppController::class, 'download'])->name('customer-app.unduh');
// Masuk web dari aplikasi MySkynet (tiket sekali-pakai) - dibuka di WebView aplikasi.
Route::get('/app/sso/{token}', [\App\Http\Controllers\StaffAppController::class, 'sso'])->middleware('throttle:30,1')->name('staff-app.sso');
Route::post('/installation-request', [InstallationRequestController::class, 'store'])->name('installation-request.store');
Route::get('/captcha-math', [InstallationRequestController::class, 'captchaMath'])->name('captcha-math');

// Sharelink — halaman public berisi tombol-tombol custom (linktree-style)
Route::get('/links', [\App\Http\Controllers\ShareLinkPublicController::class, 'show'])->name('sharelink.public');

// Public sales form — link shareable per teknisi (no auth)
Route::get('/r/sales/{token}',  [TeknisiPortalController::class, 'publicSalesForm'])->name('public.sales.form');
Route::post('/r/sales/{token}', [TeknisiPortalController::class, 'publicSalesStore'])->name('public.sales.store');

// Resolve Google Maps URL → koordinat (versi public — dipakai form public sales).
// Tidak ada data sensitif, hanya parsing/follow redirect URL.
Route::get('/util/resolve-gmaps-public', function (\Illuminate\Http\Request $request) {
    $url = trim($request->query('url', ''));
    if (!$url) return response()->json(['error' => 'URL kosong'], 422);
    $isGmaps = str_contains($url, 'goo.gl') || str_contains($url, 'maps.app')
            || str_contains($url, 'google.com/maps') || str_contains($url, 'maps.google.com');
    if (!$isGmaps) return response()->json(['error' => 'Bukan URL Google Maps yang valid'], 422);

    // URUTAN PENTING: pin lokasi asli (!3d!4d / q= / ll=) didahulukan; `@lat,lng`
    // = pusat viewport (bukan pin) jadi fallback agar posisi tidak bergeser.
    $patterns = [
        '/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/',              // pin lokasi asli (paling presisi)
        '/[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/',             // ?q=lat,lng
        '/[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/',            // ?ll=lat,lng
        '/\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/',      // /maps/search/lat,+lng
        '/@(-?\d+\.\d+),(-?\d+\.\d+)/',                  // @lat,lng = pusat viewport (fallback)
        '/(-?\d{1,3}\.\d{4,}),\+?(-?\d{1,3}\.\d{4,})/',  // koordinat telanjang (fallback terakhir)
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $url, $m)) return response()->json(['lat' => (float)$m[1], 'lng' => (float)$m[2]]);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 10, CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'Mozilla/5.0 Chrome/120',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $body = curl_exec($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    foreach ($patterns as $p) {
        if (preg_match($p, $finalUrl, $m)) return response()->json(['lat' => (float)$m[1], 'lng' => (float)$m[2]]);
    }
    if ($body) foreach ($patterns as $p) {
        if (preg_match($p, $body, $m)) return response()->json(['lat' => (float)$m[1], 'lng' => (float)$m[2]]);
    }
    return response()->json(['error' => 'Koordinat tidak ditemukan dalam link tersebut.'], 404);
})->name('public.util.resolve-gmaps');

// ── Login (semua role: admin/teknisi/gudang) ─────────────────────────────
// Rate limit: maks 10 percobaan/menit per IP+username untuk antisipasi brute force.
// LoginController juga punya rate limiter internal (5/2 menit) sebagai layer kedua.
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->middleware(['guest', 'throttle:10,1']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// ── Portal Pelanggan ─────────────────────────────────────────────────────
// Rate limit ketat untuk OTP request (5/menit) — mencegah spam SMS/WA.
Route::get('/pelanggan-login', [CustomerPortalController::class, 'loginForm'])->name('pelanggan.login');
Route::post('/pelanggan-login', [CustomerPortalController::class, 'requestOtp'])->name('pelanggan.request-otp')->middleware('throttle:5,1');
Route::get('/pelanggan-verify', [CustomerPortalController::class, 'verifyForm'])->name('pelanggan.verify');
Route::post('/pelanggan-verify', [CustomerPortalController::class, 'verifyOtp'])->name('pelanggan.verify.post')->middleware('throttle:10,1');
Route::post('/pelanggan-logout', [CustomerPortalController::class, 'logout'])->name('pelanggan.logout');
Route::post('/pelanggan-login-direct', [CustomerPortalController::class, 'loginDirect'])->name('pelanggan.login-direct')->middleware('throttle:10,1');

Route::middleware(['customer.auth', 'portal.session', 'no.cache'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/dashboard',  [CustomerPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/tagihan',    [CustomerPortalController::class, 'invoices'])->name('invoices');
    Route::get('/tiket',            [CustomerPortalController::class, 'tickets'])->name('tickets');
    Route::get('/tiket/buat',       [CustomerPortalController::class, 'createTicket'])->name('tickets.create');
    Route::post('/tiket/buat',      [CustomerPortalController::class, 'storeTicket'])->name('tickets.store');
    Route::get('/tiket/{ticket}',   [CustomerPortalController::class, 'showTicket'])->name('tickets.show');
    Route::post('/tiket/{ticket}/progress', [CustomerPortalController::class, 'addProgress'])->name('tickets.progress');
    Route::get('/profil',           [CustomerPortalController::class, 'profile'])->name('profile');
    Route::post('/ganti-password',  [CustomerPortalController::class, 'changePassword'])->name('change-password');
    Route::post('/switch-account',  [CustomerPortalController::class, 'switchAccount'])->name('switch-account');
    Route::get('/poin',    [CustomerPortalController::class, 'points'])->name('points');
    Route::get('/usage-api',              [CustomerPortalController::class, 'usageApi'])->name('usage-api');
    Route::get('/notif-api',              [CustomerPortalController::class, 'notifApi'])->name('notif-api');
    Route::post('/notif-read/{id}',       [CustomerPortalController::class, 'notifRead'])->name('notif-read');
    Route::post('/notif-read-all',        [CustomerPortalController::class, 'notifReadAll'])->name('notif-read-all');
    Route::get('/perangkat',  [CustomerPortalDeviceController::class, 'index'])->name('device');
    Route::post('/perangkat/wifi', [CustomerPortalDeviceController::class, 'setWifi'])->name('device.set-wifi');
});

// ── Portal Reseller ──────────────────────────────────────────────────────
Route::middleware(['auth', 'portal:reseller', 'no.cache'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/',           [\App\Http\Controllers\ResellerPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/pelanggan',  [\App\Http\Controllers\ResellerPortalController::class, 'customers'])->name('customers');
    Route::get('/tagihan',         [\App\Http\Controllers\ResellerPortalController::class, 'invoices'])->name('invoices');
    Route::get('/tagihan/{invoice}',       [\App\Http\Controllers\ResellerPortalController::class, 'invoiceShow'])->name('invoices.show');
    Route::get('/tagihan/{invoice}/print', [\App\Http\Controllers\ResellerPortalController::class, 'invoicePrint'])->name('invoices.print');
    Route::get('/tagihan/{invoice}/pdf',   [\App\Http\Controllers\ResellerPortalController::class, 'invoicePdf'])->name('invoices.pdf');
    Route::get('/laporan',    [\App\Http\Controllers\ResellerPortalController::class, 'resellerReport'])->name('report');
    Route::get('/bagi-hasil', [\App\Http\Controllers\ResellerPortalController::class, 'commissionReport'])->name('commission');
    Route::get('/laporan/pelanggan',  [\App\Http\Controllers\ResellerPortalController::class, 'laporanPelanggan'])->name('laporan.pelanggan');
    Route::get('/laporan/pendapatan', [\App\Http\Controllers\ResellerPortalController::class, 'laporanPendapatan'])->name('laporan.pendapatan');
    Route::get('/laporan/invoice',    [\App\Http\Controllers\ResellerPortalController::class, 'laporanInvoice'])->name('laporan.invoice');
    Route::get('/infra/map',           [\App\Http\Controllers\ResellerPortalController::class, 'infraMap'])->name('infra.map');
    Route::get('/infra/map/data',      [\App\Http\Controllers\ResellerPortalController::class, 'infraMapData'])->name('infra.map.data');
    Route::post('/infra/map/assign',   [\App\Http\Controllers\ResellerPortalController::class, 'infraMapAssign'])->name('infra.map.assign');
    Route::post('/infra/map/position', [\App\Http\Controllers\ResellerPortalController::class, 'infraMapPosition'])->name('infra.map.position');
    Route::get('/infra/map/pppoe',     [\App\Http\Controllers\ResellerPortalController::class, 'infraMapPppoe'])->name('infra.map.pppoe');
    Route::get('/infra/odc',          [\App\Http\Controllers\ResellerPortalController::class, 'infraOdc'])->name('infra.odc');
    Route::post('/infra/odc',         [\App\Http\Controllers\ResellerPortalController::class, 'infraOdcStore'])->name('infra.odc.store');
    Route::put('/infra/odc/{odc}',    [\App\Http\Controllers\ResellerPortalController::class, 'infraOdcUpdate'])->name('infra.odc.update');
    Route::delete('/infra/odc/{odc}', [\App\Http\Controllers\ResellerPortalController::class, 'infraOdcDestroy'])->name('infra.odc.destroy');
    Route::get('/infra/odp',          [\App\Http\Controllers\ResellerPortalController::class, 'infraOdp'])->name('infra.odp');
    Route::post('/infra/odp',         [\App\Http\Controllers\ResellerPortalController::class, 'infraOdpStore'])->name('infra.odp.store');
    Route::put('/infra/odp/{odp}',    [\App\Http\Controllers\ResellerPortalController::class, 'infraOdpUpdate'])->name('infra.odp.update');
    Route::delete('/infra/odp/{odp}',   [\App\Http\Controllers\ResellerPortalController::class, 'infraOdpDestroy'])->name('infra.odp.destroy');
    Route::get('/infra/zona',            [\App\Http\Controllers\ResellerPortalController::class, 'infraZona'])->name('infra.zona');
    Route::post('/infra/zona',           [\App\Http\Controllers\ResellerPortalController::class, 'infraZonaStore'])->name('infra.zona.store');
    Route::put('/infra/zona/{zone}',     [\App\Http\Controllers\ResellerPortalController::class, 'infraZonaUpdate'])->name('infra.zona.update');
    Route::delete('/infra/zona/{zone}',  [\App\Http\Controllers\ResellerPortalController::class, 'infraZonaDestroy'])->name('infra.zona.destroy');
    Route::get('/saldo',              [\App\Http\Controllers\ResellerPortalController::class, 'saldo'])->name('saldo');
    Route::post('/saldo',             [\App\Http\Controllers\ResellerPortalController::class, 'saldoStore'])->name('saldo.store');
    Route::get('/riwayat-pencairan',  [\App\Http\Controllers\ResellerPortalController::class, 'withdrawalHistory'])->name('withdrawals');
    Route::get('/transaksi',          [\App\Http\Controllers\ResellerPortalController::class, 'transactions'])->name('transaksi');
    Route::get('/mikrotik',   [\App\Http\Controllers\ResellerPortalController::class, 'mikrotikConfig'])->name('mikrotik');
    Route::post('/mikrotik',  [\App\Http\Controllers\ResellerPortalController::class, 'mikrotikStore'])->name('mikrotik.store');
    Route::put('/mikrotik/{device}',    [\App\Http\Controllers\ResellerPortalController::class, 'mikrotikUpdate'])->name('mikrotik.update');
    Route::delete('/mikrotik/{device}', [\App\Http\Controllers\ResellerPortalController::class, 'mikrotikDestroy'])->name('mikrotik.destroy');
    Route::get('/olt',                [\App\Http\Controllers\ResellerPortalController::class, 'oltIndex'])->name('olt.index');
    Route::post('/olt',               [\App\Http\Controllers\ResellerPortalController::class, 'oltStore'])->name('olt.store');
    Route::get('/olt/{olt}',          [\App\Http\Controllers\ResellerPortalController::class, 'oltShow'])->name('olt.show');
    Route::put('/olt/{olt}',          [\App\Http\Controllers\ResellerPortalController::class, 'oltUpdate'])->name('olt.update');
    Route::delete('/olt/{olt}',       [\App\Http\Controllers\ResellerPortalController::class, 'oltDestroy'])->name('olt.destroy');
    Route::get('/payment-gateway',  [\App\Http\Controllers\ResellerPortalController::class, 'paymentGatewayConfig'])->name('payment');
    Route::post('/payment-gateway', [\App\Http\Controllers\ResellerPortalController::class, 'paymentGatewaySave'])->name('payment.save');
    Route::get('/whatsapp-gateway',  [\App\Http\Controllers\ResellerPortalController::class, 'whatsappGatewayConfig'])->name('whatsapp');
    Route::post('/whatsapp-gateway', [\App\Http\Controllers\ResellerPortalController::class, 'whatsappGatewaySave'])->name('whatsapp.save');
    Route::get('/whatsapp-gateway/local-status', [\App\Http\Controllers\ResellerPortalController::class, 'whatsappLocalStatus'])->name('whatsapp.local-status');
    Route::get('/whatsapp-gateway/qr-image',     [\App\Http\Controllers\ResellerPortalController::class, 'whatsappLocalQrImage'])->name('whatsapp.qr-image');
    Route::post('/whatsapp-gateway/local-logout', [\App\Http\Controllers\ResellerPortalController::class, 'whatsappLocalLogout'])->name('whatsapp.local-logout');
    Route::get('/whatsapp-templates',  [\App\Http\Controllers\ResellerPortalController::class, 'whatsappTemplates'])->name('whatsapp.templates');
    Route::post('/whatsapp-templates', [\App\Http\Controllers\ResellerPortalController::class, 'whatsappTemplatesSave'])->name('whatsapp.templates.save');

    // Telegram Bot milik mitra (bot sendiri dari @BotFather) — lihat App\Services\ResellerTelegram
    Route::get('/telegram-bot',                  [\App\Http\Controllers\ResellerTelegramController::class, 'config'])->name('telegram');
    Route::post('/telegram-bot',                 [\App\Http\Controllers\ResellerTelegramController::class, 'save'])->name('telegram.save');
    Route::post('/telegram-bot/tes',             [\App\Http\Controllers\ResellerTelegramController::class, 'test'])->name('telegram.test');
    Route::post('/telegram-bot/sinkron',         [\App\Http\Controllers\ResellerTelegramController::class, 'sync'])->name('telegram.sync');
    Route::get('/telegram-templates',            [\App\Http\Controllers\ResellerTelegramController::class, 'templates'])->name('telegram.templates');
    Route::post('/telegram-templates',           [\App\Http\Controllers\ResellerTelegramController::class, 'templatesSave'])->name('telegram.templates.save');
    Route::get('/telegram-tautan',               [\App\Http\Controllers\ResellerTelegramController::class, 'links'])->name('telegram.links');
    Route::post('/telegram-tautan/{link}/hapus', [\App\Http\Controllers\ResellerTelegramController::class, 'unlink'])->whereNumber('link')->name('telegram.unlink');

    // Notifikasi Grup mitra (Telegram / WhatsApp grup) — hanya tiket milik mitra sendiri
    Route::get('/notifikasi-grup',                    [\App\Http\Controllers\ResellerNotificationChannelController::class, 'index'])->name('notif-groups');
    Route::post('/notifikasi-grup',                   [\App\Http\Controllers\ResellerNotificationChannelController::class, 'store'])->name('notif-groups.store');
    Route::post('/notifikasi-grup/telegram/deteksi',  [\App\Http\Controllers\ResellerNotificationChannelController::class, 'detectTelegram'])->name('notif-groups.telegram-detect');
    Route::get('/notifikasi-grup/whatsapp/grup',      [\App\Http\Controllers\ResellerNotificationChannelController::class, 'waGroups'])->name('notif-groups.wa-groups');
    Route::put('/notifikasi-grup/{channel}',          [\App\Http\Controllers\ResellerNotificationChannelController::class, 'update'])->whereNumber('channel')->name('notif-groups.update');
    Route::delete('/notifikasi-grup/{channel}',       [\App\Http\Controllers\ResellerNotificationChannelController::class, 'destroy'])->whereNumber('channel')->name('notif-groups.destroy');
    Route::post('/notifikasi-grup/{channel}/tes',     [\App\Http\Controllers\ResellerNotificationChannelController::class, 'test'])->whereNumber('channel')->name('notif-groups.test');

    // Customer CRUD via request approval
    Route::get('/pelanggan/cek-online',      [\App\Http\Controllers\ResellerPortalController::class, 'customerCekOnline'])->name('customers.cek-online');
    Route::get('/pelanggan/import-template', [\App\Http\Controllers\ResellerPortalController::class, 'customerImportTemplate'])->name('customers.import-template');
    Route::post('/pelanggan/import',         [\App\Http\Controllers\ResellerPortalController::class, 'customerImport'])->name('customers.import');
    Route::get('/pelanggan/buat',                             [\App\Http\Controllers\ResellerPortalController::class, 'customerCreate'])->name('customers.create');
    Route::post('/pelanggan',                                 [\App\Http\Controllers\ResellerPortalController::class, 'customerStoreRequest'])->name('customers.store');
    Route::get('/pelanggan/{customer}',                       [\App\Http\Controllers\ResellerPortalController::class, 'customerShow'])->name('customers.show');
    Route::get('/pelanggan/{customer}/edit',                  [\App\Http\Controllers\ResellerPortalController::class, 'customerEdit'])->name('customers.edit');
    Route::put('/pelanggan/{customer}',                       [\App\Http\Controllers\ResellerPortalController::class, 'customerUpdateRequest'])->name('customers.update');
    Route::get('/pelanggan/{customer}/pppoe-session',         [\App\Http\Controllers\ResellerPortalController::class, 'customerPppoeSession'])->name('customers.pppoe-session');
    Route::get('/pelanggan/{customer}/pppoe-traffic',         [\App\Http\Controllers\ResellerPortalController::class, 'customerPppoeTraffic'])->name('customers.pppoe-traffic');
    Route::get('/pelanggan/{customer}/remote-modem',          [\App\Http\Controllers\ResellerPortalController::class, 'customerRemoteModem'])->name('customers.remote-modem');
    Route::get('/pelanggan/{customer}/ping',                  [\App\Http\Controllers\ResellerPortalController::class, 'customerPing'])->name('customers.ping');
    Route::post('/pelanggan/{customer}/resync',               [\App\Http\Controllers\ResellerPortalController::class, 'customerResync'])->name('customers.resync');
    Route::get('/pelanggan/{customer}/onu-power',             [\App\Http\Controllers\ResellerPortalController::class, 'customerOnuPower'])->name('customers.onu-power');
    Route::get('/pelanggan/{customer}/onu-detail',            [\App\Http\Controllers\ResellerPortalController::class, 'customerOnuDetail'])->name('customers.onu-detail');
    Route::post('/pelanggan/{customer}/onu-reboot',           [\App\Http\Controllers\ResellerPortalController::class, 'customerOnuReboot'])->name('customers.onu-reboot');
    Route::post('/pelanggan/{customer}/update-technical',     [\App\Http\Controllers\ResellerPortalController::class, 'customerUpdateTechnical'])->name('customers.update-technical');
    Route::post('/pelanggan/{customer}/field-photos',         [\App\Http\Controllers\ResellerPortalController::class, 'customerUploadFieldPhotos'])->name('customers.field-photos');
    Route::post('/pelanggan/{customer}/auto-link-tr069',      [\App\Http\Controllers\ResellerPortalController::class, 'customerAutoLinkTr069'])->name('customers.auto-link-tr069');

    // Customer actions: instant (operasional ringan)
    Route::post('/pelanggan/{customer}/suspend',              [\App\Http\Controllers\ResellerPortalController::class, 'customerSuspend'])->name('customers.suspend');
    Route::post('/pelanggan/{customer}/notify-suspension',    [\App\Http\Controllers\ResellerPortalController::class, 'customerNotifySuspension'])->name('customers.notify-suspension');
    Route::post('/pelanggan/{customer}/upload-ktp',           [\App\Http\Controllers\ResellerPortalController::class, 'customerUploadKtpPhoto'])->name('customers.upload-ktp');
    Route::post('/pelanggan/{customer}/upload-house',         [\App\Http\Controllers\ResellerPortalController::class, 'customerUploadHousePhoto'])->name('customers.upload-house');
    Route::post('/pelanggan/{customer}/activate',             [\App\Http\Controllers\ResellerPortalController::class, 'customerActivate'])->name('customers.activate');
    Route::post('/pelanggan/{customer}/set-portal-password',  [\App\Http\Controllers\ResellerPortalController::class, 'customerSetPortalPassword'])->name('customers.set-portal-password');
    // Customer actions: via request approval
    Route::post('/pelanggan/{customer}/set-temporarily-off',  [\App\Http\Controllers\ResellerPortalController::class, 'customerSetTemporarilyOff'])->name('customers.set-temporarily-off');
    Route::post('/pelanggan/{customer}/unset-temporarily-off',[\App\Http\Controllers\ResellerPortalController::class, 'customerUnsetTemporarilyOff'])->name('customers.unset-temporarily-off');
    Route::post('/pelanggan/{customer}/set-inactive',         [\App\Http\Controllers\ResellerPortalController::class, 'customerSetInactive'])->name('customers.set-inactive');
    Route::post('/pelanggan/{customer}/set-active',           [\App\Http\Controllers\ResellerPortalController::class, 'customerSetActive'])->name('customers.set-active');

    // Riwayat request reseller
    Route::get('/request-update',                             [\App\Http\Controllers\ResellerPortalController::class, 'changeRequests'])->name('requests');
    Route::put('/request-update/{changeRequest}/notes',       [\App\Http\Controllers\ResellerPortalController::class, 'changeRequestUpdateNotes'])->name('requests.notes');
    Route::delete('/request-update/{changeRequest}',          [\App\Http\Controllers\ResellerPortalController::class, 'changeRequestDestroy'])->name('requests.destroy');

    // Invoice actions
    Route::post('/tagihan/{invoice}/mark-paid',      [\App\Http\Controllers\ResellerPortalController::class, 'invoiceMarkPaid'])->name('invoices.mark-paid');
    Route::post('/tagihan/{invoice}/send-wa',         [\App\Http\Controllers\ResellerPortalController::class, 'invoiceSendWa'])->name('invoices.send-wa');
    Route::post('/tagihan/{invoice}/set-pending-due', [\App\Http\Controllers\ResellerPortalController::class, 'invoiceSetPendingDue'])->name('invoices.set-pending-due');
    Route::post('/tagihan/{invoice}/pay-doku',        [\App\Http\Controllers\ResellerPortalController::class, 'payWithDoku'])->name('invoices.pay-doku');
    Route::get('/tagihan/{invoice}/doku-callback',    [\App\Http\Controllers\ResellerPortalController::class, 'dokuCallback'])->name('invoices.doku-callback');

    // Settings
    Route::get('/pengaturan',  [\App\Http\Controllers\ResellerPortalController::class, 'settings'])->name('settings');
    Route::post('/pengaturan', [\App\Http\Controllers\ResellerPortalController::class, 'settingsSave'])->name('settings.save');

    // Paket Internet (read paket admin-assigned + reseller-owned, plus import/export)
    Route::get('/paket-internet',          [\App\Http\Controllers\ResellerPortalController::class, 'packagesIndex'])->name('packages.index');
    Route::get('/paket-internet/template', [\App\Http\Controllers\ResellerPortalController::class, 'packageTemplate'])->name('packages.template');
    Route::post('/paket-internet/import',  [\App\Http\Controllers\ResellerPortalController::class, 'packageImport'])->name('packages.import');

    // Import Data (VLAN, Zona, Jenis Gangguan) — scoped ke reseller_id
    Route::get('/import',                       [\App\Http\Controllers\ResellerPortalController::class, 'importIndex'])->name('import');
    Route::get('/import/template/{type}',       [\App\Http\Controllers\ResellerPortalController::class, 'importTemplate'])->name('import.template');
    Route::post('/import/{type}',               [\App\Http\Controllers\ResellerPortalController::class, 'importDo'])->name('import.do');

    // VLAN
    Route::post('/vlan/bulk-action',    [\App\Http\Controllers\ResellerPortalController::class, 'vlanBulkAction'])->name('vlan.bulk-action');
    Route::get('/vlan',                 [\App\Http\Controllers\ResellerPortalController::class, 'vlanIndex'])->name('vlan.index');
    Route::post('/vlan',                [\App\Http\Controllers\ResellerPortalController::class, 'vlanStore'])->name('vlan.store');
    Route::put('/vlan/{vlan}',          [\App\Http\Controllers\ResellerPortalController::class, 'vlanUpdate'])->name('vlan.update');
    Route::delete('/vlan/{vlan}',       [\App\Http\Controllers\ResellerPortalController::class, 'vlanDestroy'])->name('vlan.destroy');

    // Jenis Gangguan Reseller
    Route::get('/jenis-gangguan',                     [\App\Http\Controllers\ResellerPortalController::class, 'complaintTypeIndex'])->name('complaint-types.index');
    Route::post('/jenis-gangguan',                    [\App\Http\Controllers\ResellerPortalController::class, 'complaintTypeStore'])->name('complaint-types.store');
    Route::put('/jenis-gangguan/{complaintType}',     [\App\Http\Controllers\ResellerPortalController::class, 'complaintTypeUpdate'])->name('complaint-types.update');
    Route::delete('/jenis-gangguan/{complaintType}',  [\App\Http\Controllers\ResellerPortalController::class, 'complaintTypeDestroy'])->name('complaint-types.destroy');

    // Batalkan pencairan (hanya status pending)
    Route::delete('/saldo/{withdrawal}',           [\App\Http\Controllers\ResellerPortalController::class, 'saldoCancel'])->name('saldo.cancel');

    // Printable: surat pengajuan & kwitansi
    Route::get('/saldo/{withdrawal}/surat',        [\App\Http\Controllers\ResellerPortalController::class, 'suratPencairan'])->name('saldo.surat');
    Route::get('/saldo/{withdrawal}/surat/pdf',    [\App\Http\Controllers\ResellerPortalController::class, 'suratPencairanPdf'])->name('saldo.surat.pdf');
    Route::post('/saldo/{withdrawal}/surat/upload', [\App\Http\Controllers\ResellerPortalController::class, 'uploadSuratSigned'])->name('saldo.surat.upload');
    Route::get('/saldo/{withdrawal}/kwitansi',     [\App\Http\Controllers\ResellerPortalController::class, 'kwitansiPencairan'])->name('saldo.kwitansi');
    Route::get('/saldo/{withdrawal}/kwitansi/pdf', [\App\Http\Controllers\ResellerPortalController::class, 'kwitansiPencairanPdf'])->name('saldo.kwitansi.pdf');
    Route::post('/saldo/{withdrawal}/kwitansi/upload', [\App\Http\Controllers\ResellerPortalController::class, 'uploadKwitansiSigned'])->name('saldo.kwitansi.upload');

    // Setoran ke ISP (mode reseller "setoran": mitra menyetor bagian ISP per bulan)
    Route::get('/setoran',                    [\App\Http\Controllers\ResellerSetoranController::class, 'index'])->name('setoran');
    Route::post('/setoran',                   [\App\Http\Controllers\ResellerSetoranController::class, 'store'])->name('setoran.store');
    Route::delete('/setoran/{deposit}',       [\App\Http\Controllers\ResellerSetoranController::class, 'cancel'])->name('setoran.cancel');
    Route::get('/setoran/{deposit}/bukti',    [\App\Http\Controllers\ResellerSetoranController::class, 'proof'])->name('setoran.proof');

    // Tiket
    Route::get('/tiket',                       [\App\Http\Controllers\ResellerPortalController::class, 'tickets'])->name('tickets');
    Route::get('/tiket-pemasangan',            [\App\Http\Controllers\ResellerPortalController::class, 'ticketsInstallation'])->name('tickets.installation');
    Route::get('/tiket-gangguan',              [\App\Http\Controllers\ResellerPortalController::class, 'ticketsComplaint'])->name('tickets.complaint');
    Route::get('/tiket/{ticket}',              [\App\Http\Controllers\ResellerPortalController::class, 'showTicket'])->name('tickets.show');
    Route::get('/tiket/{ticket}/live-status',  [\App\Http\Controllers\ResellerPortalController::class, 'ticketLiveStatus'])->name('tickets.live-status');
    Route::post('/tiket/{ticket}/progress',    [\App\Http\Controllers\ResellerPortalController::class, 'addTicketProgress'])->name('tickets.progress');
    Route::post('/tiket-gangguan',             [\App\Http\Controllers\ResellerPortalController::class, 'complaintStore'])->name('tickets.complaint.store');
    Route::put('/tiket/{ticket}',              [\App\Http\Controllers\ResellerPortalController::class, 'complaintUpdate'])->name('tickets.update');
    Route::post('/tiket/{ticket}/tutup',       [\App\Http\Controllers\ResellerPortalController::class, 'complaintClose'])->name('tickets.close');

    // Kanban Teknisi Mitra (papan alur tiket gangguan & pemasangan)
    Route::get('/kanban',                  [\App\Http\Controllers\ResellerKanbanController::class, 'index'])->name('kanban');
    Route::get('/kanban/data',             [\App\Http\Controllers\ResellerKanbanController::class, 'data'])->name('kanban.data');
    Route::post('/kanban/{ticket}/pindah', [\App\Http\Controllers\ResellerKanbanController::class, 'move'])->name('kanban.move');
    Route::get('/kanban/{ticket}/kartu',   [\App\Http\Controllers\ResellerKanbanController::class, 'card'])->name('kanban.card');

    // Manajemen Teknisi
    Route::get('/teknisi',              [\App\Http\Controllers\ResellerPortalController::class, 'teknisiIndex'])->name('teknisi.index');
    Route::post('/teknisi',             [\App\Http\Controllers\ResellerPortalController::class, 'teknisiStore'])->name('teknisi.store');
    Route::put('/teknisi/{user}',       [\App\Http\Controllers\ResellerPortalController::class, 'teknisiUpdate'])->name('teknisi.update');
    Route::delete('/teknisi/{user}',    [\App\Http\Controllers\ResellerPortalController::class, 'teknisiDestroy'])->name('teknisi.destroy');

    // Calon Pelanggan (Prospects)
    Route::get('/calon-pelanggan',               [\App\Http\Controllers\ResellerPortalController::class, 'prospectIndex'])->name('prospects.index');
    Route::get('/calon-pelanggan/buat',          [\App\Http\Controllers\ResellerPortalController::class, 'prospectCreate'])->name('prospects.create');
    Route::post('/calon-pelanggan',              [\App\Http\Controllers\ResellerPortalController::class, 'prospectStore'])->name('prospects.store');
    Route::get('/calon-pelanggan/{prospect}',    [\App\Http\Controllers\ResellerPortalController::class, 'prospectShow'])->name('prospects.show');
    Route::get('/calon-pelanggan/{prospect}/edit', [\App\Http\Controllers\ResellerPortalController::class, 'prospectEdit'])->name('prospects.edit');
    Route::put('/calon-pelanggan/{prospect}',    [\App\Http\Controllers\ResellerPortalController::class, 'prospectUpdate'])->name('prospects.update');
    Route::post('/calon-pelanggan/{prospect}/setujui', [\App\Http\Controllers\ResellerPortalController::class, 'prospectApprove'])->name('prospects.approve');
    Route::delete('/calon-pelanggan/{prospect}', [\App\Http\Controllers\ResellerPortalController::class, 'prospectDestroy'])->name('prospects.destroy');

    // Antrian Pelanggan Baru
    Route::get('/antrian-pelanggan',                       [\App\Http\Controllers\ResellerPortalController::class, 'queueIndex'])->name('queue.index');
    Route::get('/antrian-pelanggan/{prospect}',            [\App\Http\Controllers\ResellerPortalController::class, 'queueShow'])->name('queue.show');
    Route::post('/antrian-pelanggan/{prospect}/tiket',     [\App\Http\Controllers\ResellerPortalController::class, 'queueStoreTicket'])->name('queue.ticket');

    // Tiket Pemasangan (Reseller-managed)
    Route::get('/tiket-pasang',                            [\App\Http\Controllers\ResellerPortalController::class, 'installationIndex'])->name('installation.index');
    Route::get('/tiket-pasang/{ticket}',                   [\App\Http\Controllers\ResellerPortalController::class, 'installationShow'])->name('installation.show');
    Route::put('/tiket-pasang/{ticket}/teknisi',           [\App\Http\Controllers\ResellerPortalController::class, 'installationUpdateTechnicians'])->name('installation.technicians');
    Route::put('/tiket-pasang/{ticket}/data-teknis',       [\App\Http\Controllers\ResellerPortalController::class, 'installationUpdateProspect'])->name('installation.technical');
    Route::post('/tiket-pasang/{ticket}/foto',             [\App\Http\Controllers\ResellerPortalController::class, 'installationUploadPhotos'])->name('installation.photos');
    Route::put('/tiket-pasang/{ticket}/aktivasi-layanan',   [\App\Http\Controllers\ResellerPortalController::class, 'installationActivateService'])->name('installation.activate-service');
    Route::post('/tiket-pasang/{ticket}/aktifkan-pelanggan', [\App\Http\Controllers\ResellerPortalController::class, 'installationConvertCustomer'])->name('installation.convert-customer');
    Route::post('/tiket-pasang/{ticket}/progress',         [\App\Http\Controllers\ResellerPortalController::class, 'installationAddProgress'])->name('installation.progress');
    Route::post('/tiket-pasang/{ticket}/tutup',            [\App\Http\Controllers\ResellerPortalController::class, 'installationClose'])->name('installation.close');
    Route::get('/tiket-pasang/{ticket}/berita-acara-pdf',  [\App\Http\Controllers\ResellerPortalController::class, 'installationBeritaAcaraPdf'])->name('installation.berita-acara-pdf');

    // Monitoring
    Route::get('/monitoring/pppoe', [\App\Http\Controllers\ResellerPortalController::class, 'monitoringPppoe'])->name('monitoring.pppoe');
    Route::get('/monitoring/invoice', [\App\Http\Controllers\ResellerPortalController::class, 'monitoringInvoice'])->name('monitoring.invoice');
    Route::get('/api/olt-used-ports',                      [\App\Http\Controllers\ResellerPortalController::class, 'installationOltPorts'])->name('installation.olt-ports');
    Route::get('/api/olt-port-onts',                       [\App\Http\Controllers\ResellerPortalController::class, 'installationOltPortOnts'])->name('installation.olt-port-onts');
    Route::get('/api/olt-unconfig',                        [\App\Http\Controllers\ResellerPortalController::class, 'installationOltUnconfig'])->name('installation.olt-unconfig');

    // Gudang
    Route::prefix('gudang')->name('gudang.')->group(function () {
        Route::get('/',                                      [\App\Http\Controllers\ResellerGudangController::class, 'dashboard'])->name('dashboard');
        Route::get('/kategori',                              [\App\Http\Controllers\ResellerGudangController::class, 'kategoriIndex'])->name('kategori.index');
        Route::post('/kategori',                             [\App\Http\Controllers\ResellerGudangController::class, 'kategoriStore'])->name('kategori.store');
        Route::put('/kategori/{category}',                   [\App\Http\Controllers\ResellerGudangController::class, 'kategoriUpdate'])->name('kategori.update');
        Route::delete('/kategori/{category}',                [\App\Http\Controllers\ResellerGudangController::class, 'kategoriDestroy'])->name('kategori.destroy');
        Route::get('/barang',                                [\App\Http\Controllers\ResellerGudangController::class, 'barangIndex'])->name('barang');
        Route::post('/barang',                               [\App\Http\Controllers\ResellerGudangController::class, 'barangStore'])->name('barang.store');
        Route::get('/barang/{item}',                         [\App\Http\Controllers\ResellerGudangController::class, 'barangDetail'])->name('barang.detail');
        Route::put('/barang/{item}',                         [\App\Http\Controllers\ResellerGudangController::class, 'barangUpdate'])->name('barang.update');
        Route::delete('/barang/{item}',                      [\App\Http\Controllers\ResellerGudangController::class, 'barangDestroy'])->name('barang.destroy');
        Route::post('/barang/{item}/adjust',                 [\App\Http\Controllers\ResellerGudangController::class, 'barangAdjust'])->name('barang.adjust');
        Route::get('/stok-teknisi',                          [\App\Http\Controllers\ResellerGudangController::class, 'stokTeknisi'])->name('stok-teknisi');
        Route::post('/teknisi/serahkan',                     [\App\Http\Controllers\ResellerGudangController::class, 'serahkanTeknisi'])->name('teknisi.serahkan');
        Route::post('/teknisi/tarik',                        [\App\Http\Controllers\ResellerGudangController::class, 'tarikDariTeknisi'])->name('teknisi.tarik');
        Route::get('/riwayat',                               [\App\Http\Controllers\ResellerGudangController::class, 'riwayat'])->name('riwayat');
    });

    // ── Paket Reseller (Paket Internet, Profile Mikrotik, IP Pool) ─────────
    Route::prefix('paket')->name('paket.')->group(function () {
        Route::get('/internet',                    [\App\Http\Controllers\ResellerPaketController::class, 'packageIndex'])->name('package.index');
        Route::post('/internet',                   [\App\Http\Controllers\ResellerPaketController::class, 'packageStore'])->name('package.store');
        Route::put('/internet/{package}',          [\App\Http\Controllers\ResellerPaketController::class, 'packageUpdate'])->name('package.update');
        Route::delete('/internet/{package}',       [\App\Http\Controllers\ResellerPaketController::class, 'packageDestroy'])->name('package.destroy');

        Route::get('/profile',                     [\App\Http\Controllers\ResellerPaketController::class, 'profileIndex'])->name('profile.index');
        Route::post('/profile',                    [\App\Http\Controllers\ResellerPaketController::class, 'profileStore'])->name('profile.store');
        Route::put('/profile/{profile}',           [\App\Http\Controllers\ResellerPaketController::class, 'profileUpdate'])->name('profile.update');
        Route::delete('/profile/{profile}',        [\App\Http\Controllers\ResellerPaketController::class, 'profileDestroy'])->name('profile.destroy');
        Route::post('/profile/sync',               [\App\Http\Controllers\ResellerPaketController::class, 'profileSync'])->name('profile.sync');

        Route::get('/ip-pool',                     [\App\Http\Controllers\ResellerPaketController::class, 'poolIndex'])->name('pool.index');
        Route::post('/ip-pool',                    [\App\Http\Controllers\ResellerPaketController::class, 'poolStore'])->name('pool.store');
        Route::put('/ip-pool/{pool}',              [\App\Http\Controllers\ResellerPaketController::class, 'poolUpdate'])->name('pool.update');
        Route::delete('/ip-pool/{pool}',           [\App\Http\Controllers\ResellerPaketController::class, 'poolDestroy'])->name('pool.destroy');
        Route::post('/ip-pool/sync',               [\App\Http\Controllers\ResellerPaketController::class, 'poolSync'])->name('pool.sync');

        Route::get('/addons',                      [\App\Http\Controllers\ResellerPaketController::class, 'addonIndex'])->name('addon.index');
        Route::post('/addons',                     [\App\Http\Controllers\ResellerPaketController::class, 'addonStore'])->name('addon.store');
        Route::put('/addons/{addon}',              [\App\Http\Controllers\ResellerPaketController::class, 'addonUpdate'])->name('addon.update');
        Route::delete('/addons/{addon}',           [\App\Http\Controllers\ResellerPaketController::class, 'addonDestroy'])->name('addon.destroy');
    });
});

// ── Portal Teknisi ───────────────────────────────────────────────────────
Route::middleware(['auth', 'portal:teknisi', 'no.cache'])->prefix('teknisi')->name('teknisi.')->group(function () {
    Route::get('/',                    [TeknisiPortalController::class, 'dashboard'])->name('dashboard');
    // ── Portal Vendor (teknisi yang ditandai Vendor) ──
    Route::get('/vendor/pelanggan',    [\App\Http\Controllers\VendorPortalController::class, 'customers'])->name('vendor.customers');
    Route::get('/vendor/pelanggan/{id}', [\App\Http\Controllers\VendorPortalController::class, 'customerShow'])->name('vendor.customer.show');
    Route::get('/vendor/laporan',      [\App\Http\Controllers\VendorPortalController::class, 'report'])->name('vendor.report');
    Route::get('/vendor/keuangan',     [\App\Http\Controllers\VendorPortalController::class, 'finance'])->name('vendor.finance');
    Route::post('/vendor/pencairan',   [\App\Http\Controllers\VendorPortalController::class, 'withdrawStore'])->name('vendor.withdraw');
    Route::delete('/vendor/pencairan/{withdrawal}', [\App\Http\Controllers\VendorPortalController::class, 'withdrawCancel'])->name('vendor.withdraw.cancel');
    Route::get('/tiket',                        [TeknisiPortalController::class, 'tickets'])->name('tickets.index');
    Route::get('/tiket-pemasangan',             [TeknisiPortalController::class, 'installationTickets'])->name('tickets.installation');
    Route::get('/tiket-pemasangan-selesai',     [TeknisiPortalController::class, 'installationTicketsDone'])->name('tickets.installation.done');
    Route::get('/tiket-gangguan',               [TeknisiPortalController::class, 'complaintTickets'])->name('tickets.complaint');
    Route::get('/tiket-gangguan-selesai',       [TeknisiPortalController::class, 'complaintTicketsDone'])->name('tickets.complaint.done');
    Route::get('/tiket-survei',                  [TeknisiPortalController::class, 'surveyTickets'])->name('tickets.survey');
    Route::get('/tiket-survei/{ticket}',         [TeknisiPortalController::class, 'showSurveyTicket'])->name('tickets.survey.show');
    Route::post('/tiket-survei/{ticket}/hasil',  [TeknisiPortalController::class, 'uploadSurveyResult'])->name('tickets.survey.result');
    Route::get('/tiket/{ticket}',      [TeknisiPortalController::class, 'showTicket'])->name('tickets.show');
    // Papan Tugas (kanban teknisi)
    Route::get('/papan',                  [\App\Http\Controllers\TeknisiKanbanController::class, 'index'])->name('kanban');
    Route::get('/papan/data',             [\App\Http\Controllers\TeknisiKanbanController::class, 'data'])->name('kanban.data');
    Route::post('/papan/{ticket}/pindah', [\App\Http\Controllers\TeknisiKanbanController::class, 'move'])->name('kanban.move');
    Route::post('/tiket/{ticket}/barang',       [TeknisiPortalController::class, 'submitTicketItems'])->name('tickets.items');
    Route::delete('/tiket/{ticket}/barang/{transaction}', [TeknisiPortalController::class, 'deleteTicketItem'])->name('tickets.items.delete');
    // Barang terpasang MANUAL (tiket gangguan): nama bebas + jenis gudang + SN (ONT) + qty
    Route::post('/tiket/{ticket}/barang-manual', [TeknisiPortalController::class, 'submitManualItems'])->name('tickets.manual-items');
    Route::delete('/tiket/{ticket}/barang-manual/{manualItem}', [TeknisiPortalController::class, 'deleteManualItem'])->name('tickets.manual-items.delete');
    Route::post('/tiket/{ticket}/foto-lapangan',[TeknisiPortalController::class, 'uploadFieldPhotos'])->name('tickets.field-photos');
    Route::post('/tiket/{ticket}/redaman',       [TeknisiPortalController::class, 'saveTicketRx'])->name('tickets.rx');
    Route::post('/tiket/{ticket}/foto-pelanggan',[TeknisiPortalController::class, 'updateCustomerPhotos'])->name('tickets.customer-photos');
    Route::get('/tiket/{ticket}/pppoe-status',  [TeknisiPortalController::class, 'ticketPppoeStatus'])->name('tickets.pppoe-status');
    Route::post('/tiket/{ticket}/repair-type',  [TeknisiPortalController::class, 'setRepairType'])->name('tickets.repair-type');
    Route::post('/tiket/{ticket}/ganti-perangkat', [TeknisiPortalController::class, 'submitDeviceSwap'])->name('tickets.device-swap');
    Route::post('/tiket/{ticket}/selesai',         [TeknisiPortalController::class, 'closeTicket'])->name('tickets.close');
    Route::post('/tiket/{ticket}/mulai',           [TeknisiPortalController::class, 'startTicket'])->name('tickets.start');
    Route::post('/tiket/{ticket}/progress',        [TeknisiPortalController::class, 'addProgress'])->name('tickets.progress');
    Route::get('/laporan/riwayat-barang',          [TeknisiPortalController::class, 'itemHistory'])->name('reports.item-history');
    Route::get('/sales/request-pelanggan',              [TeknisiPortalController::class, 'salesRequests'])->name('sales.requests.index');
    Route::get('/sales/request-pelanggan/buat',         [TeknisiPortalController::class, 'salesRequestCreate'])->name('sales.requests.create');
    Route::post('/sales/request-pelanggan',             [TeknisiPortalController::class, 'salesRequestStore'])->name('sales.requests.store');
    Route::get('/sales/request-pelanggan/{request}',    [TeknisiPortalController::class, 'salesRequestShow'])->name('sales.requests.show');
    Route::get('/sales/pelanggan',                      [TeknisiPortalController::class, 'salesCustomers'])->name('sales.customers.index');
    Route::get('/stok-saya',           [TeknisiPortalController::class, 'myItems'])->name('my-items');
    Route::get('/stok-saya/{item}',    [TeknisiPortalController::class, 'myItemDetail'])->name('my-items.detail');
    Route::get('/stok-saya/{item}/held-sns', [TeknisiPortalController::class, 'availableHeldSns'])->name('my-items.held-sns');
    Route::post('/stok-saya/{item}/serahkan', [TeknisiPortalController::class, 'submitToGudang'])->name('my-items.submit');
    Route::get('/penyerahan',                 [TeknisiPortalController::class, 'submissions'])->name('submissions');
    Route::get('/permintaan',          [TeknisiPortalController::class, 'requests'])->name('requests.index');
    Route::get('/permintaan/buat',     [TeknisiPortalController::class, 'createRequest'])->name('requests.create');
    Route::post('/permintaan',         [TeknisiPortalController::class, 'storeRequest'])->name('requests.store');
    Route::delete('/permintaan/{itemRequest}', [TeknisiPortalController::class, 'cancelRequest'])->name('requests.cancel');
    Route::get('/tiket-project',                    [TeknisiPortalController::class, 'projectTickets'])->name('project-tickets.index');
    Route::get('/tiket-project/{projectTicket}',    [TeknisiPortalController::class, 'projectTicketShow'])->name('project-tickets.show')->where('projectTicket', '[0-9]+');
    Route::post('/tiket-project/{projectTicket}/barang', [TeknisiPortalController::class, 'projectSubmitItems'])->name('project-tickets.items');
    Route::post('/tiket-project/{projectTicket}/selesai', [TeknisiPortalController::class, 'projectComplete'])->name('project-tickets.complete');
    Route::delete('/tiket-project/{projectTicket}/barang/{transaction}', [TeknisiPortalController::class, 'projectDeleteItem'])->name('project-tickets.items.delete');
    Route::post('/tiket-project/{projectTicket}/foto', [TeknisiPortalController::class, 'projectUploadPhotos'])->name('project-tickets.photos');
    Route::delete('/tiket-project/{projectTicket}/foto/{slot}', [TeknisiPortalController::class, 'projectDeletePhoto'])->name('project-tickets.photos.delete');
    Route::get('/serahkan/{item}',     [TeknisiPortalController::class, 'transferToCustomerForm'])->name('transfer-customer.form');
    Route::post('/serahkan/{item}',    [TeknisiPortalController::class, 'transferToCustomer'])->name('transfer-customer.store');
    Route::get('/tiket-dismantle',                                [TeknisiPortalController::class, 'dismantleTickets'])->name('tickets.dismantle');
    Route::get('/tiket-dismantle/laporan',                        [TeknisiPortalController::class, 'dismantleReport'])->name('tickets.dismantle.report');
    Route::post('/tiket-dismantle/{ticket}/ambil',                [TeknisiPortalController::class, 'pickupDismantleTicket'])->name('tickets.dismantle.pickup');
    Route::post('/tiket-dismantle/{ticket}/stok',                 [TeknisiPortalController::class, 'dismantleStok'])->name('tickets.dismantle.stok');
    Route::post('/tiket-dismantle/{ticket}/kembalikan',           [TeknisiPortalController::class, 'dismantleReturn'])->name('tickets.dismantle.return');
    Route::post('/tiket-dismantle/{ticket}/selesai',              [TeknisiPortalController::class, 'completeDismantleTicket'])->name('tickets.dismantle.complete');

    // Tiket Relokasi (teknisi)
    Route::get('/tiket-relokasi',                                 [TeknisiPortalController::class, 'relocationTickets'])->name('tickets.relocation');
    Route::get('/tiket-relokasi/{ticket}',                        [TeknisiPortalController::class, 'showRelocationTicket'])->name('tickets.relocation.show');
    Route::patch('/tiket-relokasi/{ticket}/selesai',              [TeknisiPortalController::class, 'completeRelocationTicket'])->name('tickets.relocation.complete');
    Route::patch('/tiket-relokasi/{ticket}/aktivasi',             [TeknisiPortalController::class, 'activateRelocationTicket'])->name('tickets.relocation.activate');
    Route::post('/tiket-relokasi/{ticket}/foto-lapangan',        [TeknisiPortalController::class, 'uploadFieldPhotosRelocation'])->name('tickets.relocation.field-photos');
    Route::delete('/tiket-relokasi/{ticket}/foto-lapangan',      [TeknisiPortalController::class, 'deleteFieldPhotoRelocation'])->name('tickets.relocation.field-photos.delete');
    Route::post('/tiket-relokasi/{ticket}/provision-olt',        [TeknisiPortalController::class, 'provisionOltRelocation'])->name('tickets.relocation.provision-olt');
    Route::post('/tiket-relokasi/{ticket}/provision-mikrotik',   [TeknisiPortalController::class, 'provisionMikrotikRelocation'])->name('tickets.relocation.provision-mikrotik');

    // Infrastruktur
    Route::get('/infrastruktur/odp',                        [TeknisiInfraController::class, 'odpIndex'])->name('infra.odp');
    Route::get('/infrastruktur/odc',                        [TeknisiInfraController::class, 'odcIndex'])->name('infra.odc');
    Route::get('/infrastruktur/odp/request/buat',           [TeknisiInfraController::class, 'odpRequestCreate'])->name('infra.odp.request.create');
    Route::get('/infrastruktur/odp/{odp}/request/edit',     [TeknisiInfraController::class, 'odpRequestEdit'])->name('infra.odp.request.edit');
    Route::get('/infrastruktur/odc/request/buat',           [TeknisiInfraController::class, 'odcRequestCreate'])->name('infra.odc.request.create');
    Route::get('/infrastruktur/odc/{odc}/request/edit',     [TeknisiInfraController::class, 'odcRequestEdit'])->name('infra.odc.request.edit');
    Route::post('/infrastruktur/request',                   [TeknisiInfraController::class, 'storeRequest'])->name('infra.request.store');

    // Set ODP pada tiket pemasangan
    Route::post('/tiket/{ticket}/set-odp',                  [TeknisiPortalController::class, 'setOdp'])->name('tickets.set-odp');
    Route::get('/tiket/{ticket}/odp-terdekat',              [TeknisiPortalController::class, 'nearestOdp'])->name('tickets.nearest-odp');
});

// ── Portal Gudang ────────────────────────────────────────────────────────
Route::middleware(['auth', 'portal:gudang', 'no.cache'])->prefix('gudang')->name('gudang.')->group(function () {
    Route::get('/',                      [GudangPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/barang-rusak',                  [GudangPortalController::class, 'damaged'])->name('damaged');
    Route::get('/barang-dicek',                  [GudangPortalController::class, 'checks'])->name('checks');
    Route::post('/transaksi/{transaction}/kembalikan', [GudangPortalController::class, 'returnToStock'])->name('transactions.return');
    Route::post('/transaksi/{transaction}/rusak',      [GudangPortalController::class, 'markDamaged'])->name('transactions.damaged');
    Route::post('/transaksi/{transaction}/cek',        [GudangPortalController::class, 'markCheck'])->name('transactions.check');
    Route::get('/menunggu-persetujuan',                     [GudangPortalController::class, 'pendingReports'])->name('reports.pending');
    Route::post('/menunggu-persetujuan/{transaction}/approve', [GudangPortalController::class, 'approveReport'])->name('reports.approve');
    Route::post('/menunggu-persetujuan/{transaction}/reject',  [GudangPortalController::class, 'rejectReport'])->name('reports.reject');
    Route::get('/kategori',                      [GudangPortalController::class, 'categories'])->name('categories');
    Route::post('/kategori',                     [GudangPortalController::class, 'storeCategory'])->name('categories.store');
    Route::put('/kategori/{category}',           [GudangPortalController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/kategori/{category}',        [GudangPortalController::class, 'destroyCategory'])->name('categories.destroy');
    Route::get('/stok-opname',           [GudangPortalController::class, 'opname'])->name('opname');
    Route::post('/stok-opname',          [GudangPortalController::class, 'opnameStore'])->name('opname.store');
    Route::get('/stok-opname/riwayat',   [GudangPortalController::class, 'opnameHistory'])->name('opname.history');
    Route::get('/stok-opname/{opname}',  [GudangPortalController::class, 'opnameShow'])->name('opname.show');
    Route::get('/barang',                [GudangPortalController::class, 'items'])->name('items');
    Route::get('/barang/export',         [GudangPortalController::class, 'itemsExport'])->name('items.export');
    Route::get('/barang/template',       [GudangPortalController::class, 'itemsTemplate'])->name('items.template');
    Route::post('/barang/import',        [GudangPortalController::class, 'itemsImport'])->name('items.import');
    Route::post('/barang/bulk-destroy',  [GudangPortalController::class, 'bulkItemDestroy'])->name('items.bulk-destroy');
    Route::get('/barang/buat',           [GudangPortalController::class, 'itemCreate'])->name('items.create');
    Route::get('/barang/{item}/detail',  [GudangPortalController::class, 'itemDetail'])->name('items.detail');
    Route::get('/stok-teknisi/{teknisi}/{item}', [GudangPortalController::class, 'holdingDetail'])->name('holdings.detail');
    Route::post('/barang',               [GudangPortalController::class, 'itemStore'])->name('items.store');
    Route::get('/barang/{item}/edit',    [GudangPortalController::class, 'itemEdit'])->name('items.edit');
    Route::put('/barang/{item}',         [GudangPortalController::class, 'itemUpdate'])->name('items.update');
    Route::delete('/barang/{item}',      [GudangPortalController::class, 'itemDestroy'])->name('items.destroy');
    Route::post('/barang/{item}/adjust', [GudangPortalController::class, 'adjustStock'])->name('items.adjust');
    Route::get('/permintaan',            [GudangPortalController::class, 'requests'])->name('requests.index');
    Route::get('/permintaan/{itemRequest}', [GudangPortalController::class, 'showRequest'])->name('requests.show');
    Route::post('/permintaan/{itemRequest}/approve', [GudangPortalController::class, 'approveRequest'])->name('requests.approve');
    Route::post('/permintaan/{itemRequest}/reject',  [GudangPortalController::class, 'rejectRequest'])->name('requests.reject');
    Route::get('/barang/{item}/available-sns', [GudangPortalController::class, 'availableSns'])->name('items.available-sns');
    Route::get('/stok-teknisi',          [GudangPortalController::class, 'holdings'])->name('holdings');
    Route::post('/stok-teknisi/serahkan', [GudangPortalController::class, 'handOverToTeknisi'])->name('holdings.handover');
    Route::get('/stok-teknisi/{teknisi}', [GudangPortalController::class, 'teknisiItems'])->name('holdings.teknisi');
    Route::get('/riwayat-perpindahan',   [GudangPortalController::class, 'movements'])->name('movements');
    // Laporan Barang (read-only)
    Route::get('/laporan/rekap',            [GudangPortalController::class, 'reportSummary'])->name('reports.summary');
    Route::get('/laporan/nilai-aset',       [GudangPortalController::class, 'reportAsset'])->name('reports.asset');
    Route::get('/laporan/barang-masuk',     [GudangPortalController::class, 'reportIn'])->name('reports.in');
    Route::get('/laporan/barang-keluar',    [GudangPortalController::class, 'reportOut'])->name('reports.out');
    Route::get('/laporan/barang-rusak',     [GudangPortalController::class, 'reportDamaged'])->name('reports.damaged');
    Route::get('/laporan/barang-dicek',     [GudangPortalController::class, 'reportCheck'])->name('reports.check');
    Route::get('/laporan/barang-teknisi',   [GudangPortalController::class, 'reportTeknisi'])->name('reports.teknisi');
    Route::get('/laporan/barang-pelanggan', [GudangPortalController::class, 'reportCustomer'])->name('reports.customer');
    Route::get('/dismantle',                                [GudangPortalController::class, 'dismantle'])->name('dismantle');
    Route::post('/dismantle-ticket/{ticket}/resolve',       [GudangPortalController::class, 'resolveDismantleAction'])->name('dismantle.ticket.resolve');
});

// ── Portal Sales ─────────────────────────────────────────────────────────
Route::middleware(['auth', 'portal:sales', 'no.cache'])->prefix('sales-portal')->name('salesportal.')->group(function () {
    Route::get('/',                [\App\Http\Controllers\SalesPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/pelanggan',       [\App\Http\Controllers\SalesPortalController::class, 'customers'])->name('customers.index');
    Route::get('/laporan',         [\App\Http\Controllers\SalesPortalController::class, 'report'])->name('report');
    Route::get('/riwayat-request', [\App\Http\Controllers\SalesPortalController::class, 'requests'])->name('requests.index');
    Route::get('/request-pemasangan',        [\App\Http\Controllers\SalesPortalController::class, 'installRequests'])->name('install-requests.index');
    Route::get('/request-pemasangan/tambah', [\App\Http\Controllers\SalesPortalController::class, 'installRequestCreate'])->name('install-requests.create');
    Route::post('/request-pemasangan',       [\App\Http\Controllers\SalesPortalController::class, 'installRequestStore'])->name('install-requests.store');
    Route::get('/request-pemasangan/{installationRequest}/detail', [\App\Http\Controllers\SalesPortalController::class, 'installRequestShow'])->name('install-requests.show');
    Route::get('/request-pemasangan/{installationRequest}/edit', [\App\Http\Controllers\SalesPortalController::class, 'installRequestEdit'])->name('install-requests.edit');
    Route::put('/request-pemasangan/{installationRequest}',      [\App\Http\Controllers\SalesPortalController::class, 'installRequestUpdate'])->name('install-requests.update');
    Route::delete('/request-pemasangan/{installationRequest}',   [\App\Http\Controllers\SalesPortalController::class, 'installRequestDestroy'])->name('install-requests.destroy');
    Route::post('/request-pemasangan/bulk-destroy',              [\App\Http\Controllers\SalesPortalController::class, 'installRequestBulkDestroy'])->name('install-requests.bulk-destroy');

    // Cek Coverage (ODP & pelanggan terdekat)
    Route::get('/cek-coverage',       [\App\Http\Controllers\SalesPortalController::class, 'coverage'])->name('coverage');
    Route::get('/cek-coverage/cek',   [\App\Http\Controllers\SalesPortalController::class, 'coverageCheck'])->middleware('throttle:60,1')->name('coverage.check');

    // Lead Management
    Route::get('/lead',                       [\App\Http\Controllers\SalesPortalController::class, 'leads'])->name('leads.index');
    Route::get('/lead/tambah',                [\App\Http\Controllers\SalesPortalController::class, 'leadCreate'])->name('leads.create');
    Route::get('/lead/{lead}',                [\App\Http\Controllers\SalesPortalController::class, 'leadShow'])->name('leads.show');
    Route::post('/lead',                      [\App\Http\Controllers\SalesPortalController::class, 'leadStore'])->name('leads.store');
    Route::get('/lead/{lead}/edit',           [\App\Http\Controllers\SalesPortalController::class, 'leadEdit'])->name('leads.edit');
    Route::put('/lead/{lead}',                [\App\Http\Controllers\SalesPortalController::class, 'leadUpdate'])->name('leads.update');
    Route::delete('/lead/{lead}',             [\App\Http\Controllers\SalesPortalController::class, 'leadDestroy'])->name('leads.destroy');
    Route::post('/lead/bulk-destroy',         [\App\Http\Controllers\SalesPortalController::class, 'leadBulkDestroy'])->name('leads.bulk-destroy');
    Route::get('/lead/{lead}/konversi',       [\App\Http\Controllers\SalesPortalController::class, 'leadConvert'])->name('leads.convert');
    Route::post('/lead/{lead}/progres',       [\App\Http\Controllers\SalesPortalController::class, 'leadProgressStore'])->name('leads.progress');
});

// Staff Notification API + shared utilities (auth only, no menu.access needed)
Route::middleware(['auth', 'no.cache'])->group(function () {
    Route::get('/staff-notif-api',         [\App\Http\Controllers\StaffNotificationController::class, 'api'])->name('staff.notif-api');
    Route::post('/staff-notif-read/{id}',  [\App\Http\Controllers\StaffNotificationController::class, 'read'])->name('staff.notif-read');
    Route::post('/staff-notif-read-all',   [\App\Http\Controllers\StaffNotificationController::class, 'readAll'])->name('staff.notif-read-all');

    // Halaman Riwayat Notifikasi (untuk semua role)
    Route::get('/notifikasi',              [\App\Http\Controllers\StaffNotificationController::class, 'history'])->name('notifications.index');
    Route::get('/notifikasi/{id}/buka',    [\App\Http\Controllers\StaffNotificationController::class, 'markReadAndRedirect'])->name('notifications.open');

    // Absensi Saya — user dengan role wajib absen (Pengaturan Absensi). Tampil di
    // layout yang biasa dipakai user (admin / portal teknisi-gudang-sales).
    Route::prefix('absen')->name('absen.')->controller(\App\Http\Controllers\AbsenController::class)->group(function () {
        Route::get('/',                       'dashboard')->name('dashboard');
        Route::get('/scan',                   'scanForm')->name('scan');
        Route::post('/scan',                  'scanStore')->name('scan.store')->middleware('throttle:20,1');
        Route::get('/rekam-wajah',            'enrollForm')->name('enroll');
        Route::post('/rekam-wajah',           'enrollStore')->name('enroll.store')->middleware('throttle:10,1');
        Route::get('/riwayat',                'history')->name('history');
        Route::get('/izin',                   'leaves')->name('leaves');
        Route::post('/izin',                  'leavesStore')->name('leaves.store');
        Route::post('/izin/{leave}/lampiran', 'leavesAttachment')->name('leaves.attachment');
        Route::get('/izin/{leave}/lampiran',  'leavesFile')->name('leaves.file');
        Route::delete('/izin/{leave}',        'leavesCancel')->name('leaves.cancel');
    });

    // Slip Gaji Saya — slip milik karyawan login (status Disetujui/Dibayar), tanpa permission menu.
    Route::get('absensi/slip-saya',           [\App\Http\Controllers\PayrollController::class, 'mySlips'])->name('absensi.my-payslips');
    Route::get('absensi/slip-saya/{payslip}', [\App\Http\Controllers\PayrollController::class, 'mySlip'])->name('absensi.my-payslips.show');

    // Kepegawaian Saya — data kepegawaian, kontrak aktif, saldo cuti & dokumen milik karyawan login.
    Route::get('absen/kepegawaian',                    [\App\Http\Controllers\EmployeeDataController::class, 'mine'])->name('absen.employment');
    Route::get('absen/kepegawaian/dokumen/{document}', [\App\Http\Controllers\EmployeeDataController::class, 'mineDocument'])->name('absen.employment.document');

    // Kasbon Saya — pengajuan kasbon karyawan login (tanpa permission menu, cukup login + karyawan).
    Route::get('absensi/kasbon-saya',               [\App\Http\Controllers\HrLoanController::class, 'myLoans'])->name('absensi.my-loans');
    Route::post('absensi/kasbon-saya',              [\App\Http\Controllers\HrLoanController::class, 'myStore'])->middleware('throttle:10,1')->name('absensi.my-loans.store');
    Route::get('absensi/kasbon-saya/{loan}',        [\App\Http\Controllers\HrLoanController::class, 'myShow'])->name('absensi.my-loans.show');
    Route::post('absensi/kasbon-saya/{loan}/batal', [\App\Http\Controllers\HrLoanController::class, 'myCancel'])->name('absensi.my-loans.cancel');
    Route::get('absensi/slip-saya/bukti-potong/{year}', [\App\Http\Controllers\PayrollController::class, 'myA1'])->whereNumber('year')->name('absensi.my-payslips.a1');

    // Profil pengguna — tersedia untuk semua role (admin, teknisi, gudang, dll.)
    // Sebelumnya hanya di group admin; sekarang di sini supaya teknisi & lain bisa akses.
    Route::get('profile',             [\App\Http\Controllers\ProfileController::class, 'index'])->name('profile');
    Route::put('profile',             [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password',    [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('profile/avatar',     [\App\Http\Controllers\ProfileController::class, 'updateAvatar'])->name('profile.avatar');
    Route::delete('profile/avatar',   [\App\Http\Controllers\ProfileController::class, 'deleteAvatar'])->name('profile.avatar.delete');

    // Lock screen PIN 6 digit — tersedia untuk semua role (wajib aktif).
    Route::post('lock/set',    [\App\Http\Controllers\ProfileController::class, 'setLockPin'])->name('lock.set');
    Route::post('lock/verify', [\App\Http\Controllers\ProfileController::class, 'verifyLockPin'])
        ->middleware('throttle:20,1')->name('lock.verify');

    // Resolve Google Maps URL / short link → koordinat (diakses admin & reseller)
    Route::get('util/resolve-gmaps', function (\Illuminate\Http\Request $request) {
        $url = trim($request->query('url', ''));
        if (!$url) {
            return response()->json(['error' => 'URL tidak boleh kosong'], 422);
        }
        $isGmaps = str_contains($url, 'goo.gl')
                || str_contains($url, 'maps.app')
                || str_contains($url, 'google.com/maps')
                || str_contains($url, 'maps.google.com');
        if (!$isGmaps) {
            return response()->json(['error' => 'Bukan URL Google Maps yang valid'], 422);
        }

        // Pola koordinat Google Maps. URUTAN PENTING: pin lokasi asli (!3d!4d / q= /
        // ll=) didahulukan; `@lat,lng` = pusat viewport (bukan pin) → fallback agar
        // posisi tidak bergeser beberapa meter dari pin sebenarnya.
        $patterns = [
            '/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/',              // pin lokasi asli (paling presisi)
            '/[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/',             // ?q=lat,lng
            '/[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/',            // ?ll=lat,lng
            '/\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/',      // /maps/search/lat,+lng
            '/@(-?\d+\.\d+),(-?\d+\.\d+)/',                  // @lat,lng = pusat viewport (fallback)
            '/(-?\d{1,3}\.\d{4,}),\+?(-?\d{1,3}\.\d{4,})/',  // koordinat telanjang (fallback terakhir)
        ];

        // Coba ekstrak langsung dari URL yang diberikan
        foreach ($patterns as $p) {
            if (preg_match($p, $url, $m)) {
                return response()->json(['lat' => (float)$m[1], 'lng' => (float)$m[2]]);
            }
        }

        // Short URL: ikuti redirect dengan cURL
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 10,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $body     = curl_exec($ch);
        $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $errno    = curl_errno($ch);
        curl_close($ch);

        if ($errno) {
            return response()->json(['error' => 'Gagal mengikuti redirect link pendek'], 500);
        }

        // Cari koordinat di URL akhir
        foreach ($patterns as $p) {
            if (preg_match($p, $finalUrl, $m)) {
                return response()->json(['lat' => (float)$m[1], 'lng' => (float)$m[2]]);
            }
        }

        // Coba juga di body HTML (ada kalanya Google redirect via JS/meta)
        if ($body) {
            foreach ($patterns as $p) {
                if (preg_match($p, $body, $m)) {
                    return response()->json(['lat' => (float)$m[1], 'lng' => (float)$m[2]]);
                }
            }
        }

        return response()->json([
            'error'     => 'Koordinat tidak ditemukan. Coba buka link di browser, lalu salin URL lengkap dari address bar.',
            'final_url' => $finalUrl,
        ], 404);
    })->name('util.resolve-gmaps');

    // OLT read-only API — diakses admin & reseller
    Route::get('olt/{olt}/port-onts',     [\App\Http\Controllers\OltController::class, 'getPortOnts'])->name('olt.port-onts');
    Route::post('olt/{olt}/ont-detail',   [\App\Http\Controllers\OltController::class, 'ontDetail'])->name('olt.ont-detail');
    Route::get('olt/{olt}/unconfig-onts', [\App\Http\Controllers\OltController::class, 'getUnconfigOnts'])->name('olt.unconfig-onts');
    Route::get('olt/{olt}/free-ont-id',   [\App\Http\Controllers\OltController::class, 'freeOntId'])->name('olt.free-ont-id');

    // HSGQ AJAX — tanpa app.licensed agar tidak timeout saat license check lambat
    Route::get('olt/{olt}/hsgq-data',  [\App\Http\Controllers\OltController::class, 'hsgqData'])->name('olt.hsgq-data');
    Route::post('olt/{olt}/hsgq-sync', [\App\Http\Controllers\OltController::class, 'hsgqSync'])->name('olt.hsgq-sync');
});

// Authenticated admin routes
Route::middleware(['auth', 'app.licensed', 'menu.access', 'no.cache', 'branch.guard'])->group(function () {
    Route::get('/admin', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/admin/broadcast-isolir', [DashboardController::class, 'broadcastIsolir'])->name('dashboard.broadcast-isolir');

    // Customers
    Route::post('customers/bulk-action', [CustomerController::class, 'bulkAction'])->name('customers.bulk-action');
    Route::post('customers/bulk-edit', [CustomerController::class, 'bulkEdit'])->name('customers.bulk-edit');
    // Pindah router MikroTik massal pelanggan ISP (tulis secret di router baru, hapus di lama)
    Route::post('customers/bulk-move-router', [CustomerController::class, 'bulkMoveRouter'])->name('customers.bulk-move-router');
    // Pindah pelanggan antar perusahaan A⇄B (Administrator/Developer, gated setting)
    Route::post('customers/bulk-transfer', [CustomerController::class, 'bulkTransfer'])->name('customers.bulk-transfer');
    Route::post('customers/{customer}/transfer', [CustomerController::class, 'transfer'])->name('customers.transfer');
    Route::get('customers/active-pppoe', [CustomerController::class, 'activePppoe'])->name('customers.active-pppoe');
    Route::post('customers/sync-overdue', [CustomerController::class, 'syncOverdue'])->name('customers.sync-overdue');
    Route::post('customers/sync-isolir', [CustomerController::class, 'bulkReconnectIsolir'])->name('customers.sync-isolir');
    Route::get('customers/sync-isolir/status', [CustomerController::class, 'bulkReconnectIsolirStatus'])->name('customers.sync-isolir.status');
    Route::post('customers/sync-mikrotik', [CustomerController::class, 'syncMikrotik'])->name('customers.sync-mikrotik');
    Route::get('customers/sync-mikrotik/status', [CustomerController::class, 'syncMikrotikStatus'])->name('customers.sync-mikrotik.status');
    Route::get('api/billing-sync', [CustomerController::class, 'billingSyncStatus'])->name('api.billing-sync');
    Route::post('customers/import', [CustomerController::class, 'import'])->name('customers.import');
    Route::get('customers/import-template', [CustomerController::class, 'downloadTemplate'])->name('customers.import-template');
    // Tambah pelanggan untuk reseller (halaman terpisah dari tambah pelanggan ISP).
    // Reseller dipilih lewat ?reseller_id=N; dropdown di-scope ke reseller tsb.
    // WhatsApp Business (Meta Cloud API)
    Route::get('wa-business',           [\App\Http\Controllers\WaBusinessController::class, 'index'])->name('wa-business.index');
    Route::post('wa-business',          [\App\Http\Controllers\WaBusinessController::class, 'update'])->name('wa-business.update');
    Route::post('wa-business/test',     [\App\Http\Controllers\WaBusinessController::class, 'test'])->name('wa-business.test');
    Route::post('wa-business/send-test',[\App\Http\Controllers\WaBusinessController::class, 'sendTest'])->name('wa-business.send-test');

    // AI Assistant admin (backend: 9Router)
    Route::get('ai-assistant',       [\App\Http\Controllers\AiAssistantController::class, 'index'])->name('ai-assistant.index');
    Route::post('ai-assistant/chat', [\App\Http\Controllers\AiAssistantController::class, 'chat'])->name('ai-assistant.chat');
    Route::get('ai-assistant/sessions',            [\App\Http\Controllers\AiAssistantController::class, 'sessions'])->name('ai-assistant.sessions');
    Route::post('ai-assistant/sessions',           [\App\Http\Controllers\AiAssistantController::class, 'createSession'])->name('ai-assistant.sessions.create');
    Route::get('ai-assistant/sessions/{session}',  [\App\Http\Controllers\AiAssistantController::class, 'showSession'])->name('ai-assistant.sessions.show');
    Route::delete('ai-assistant/sessions/{session}',[\App\Http\Controllers\AiAssistantController::class, 'deleteSession'])->name('ai-assistant.sessions.delete');
    // Pengaturan AI Assistant (server/api/model)
    Route::get('ai-settings',       [\App\Http\Controllers\AiSettingController::class, 'index'])->name('ai-settings.index');
    Route::post('ai-settings',      [\App\Http\Controllers\AiSettingController::class, 'update'])->name('ai-settings.update');
    Route::post('ai-settings/test', [\App\Http\Controllers\AiSettingController::class, 'test'])->name('ai-settings.test');

    Route::get('customers_reseller/create', [CustomerController::class, 'createForReseller'])->name('customers_reseller.create');
    // Detail & edit pelanggan reseller (URL terpisah dari pelanggan ISP, submenu "Pelanggan Reseller" aktif).
    Route::get('customers_reseller/{customer}/edit', [CustomerController::class, 'edit'])->name('customers_reseller.edit');
    Route::put('customers_reseller/{customer}', [CustomerController::class, 'update'])->name('customers_reseller.update');
    Route::delete('customers_reseller/{customer}', [CustomerController::class, 'destroy'])->name('customers_reseller.destroy');
    Route::get('customers_reseller/{customer}', [CustomerController::class, 'show'])->name('customers_reseller.show');
    // Export Excel pelanggan ISP — DAFTAR SEBELUM resource agar tak ketangkap {customer}.
    Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
    Route::resource('customers', CustomerController::class);
    Route::post('customers/{customer}/suspend', [CustomerController::class, 'suspend'])->name('customers.suspend');
    Route::post('customers/{customer}/notify-suspension', [CustomerController::class, 'notifySuspension'])->name('customers.notify-suspension');
    Route::post('customers/{customer}/activate', [CustomerController::class, 'activate'])->name('customers.activate');
    Route::post('customers/{customer}/reconnect-isolir', [CustomerController::class, 'reconnectIsolir'])->name('customers.reconnect-isolir');
    Route::post('customers/{customer}/set-inactive', [CustomerController::class, 'setInactive'])->name('customers.set-inactive');
    Route::post('customers/{customer}/cancel-scheduled-inactive', [CustomerController::class, 'cancelScheduledInactive'])->name('customers.cancel-scheduled-inactive');
    Route::post('customers/{customer}/set-active', [CustomerController::class, 'setActive'])->name('customers.set-active');
    Route::post('customers/{customer}/update-technical', [CustomerController::class, 'updateTechnical'])->name('customers.update-technical');
    Route::post('customers/{customer}/push-mikrotik', [CustomerController::class, 'pushToMikrotik'])->name('customers.push-mikrotik');
    Route::post('customers/{customer}/set-portal-password', [CustomerController::class, 'setPortalPassword'])->name('customers.set-portal-password');
    Route::post('customers/{customer}/field-photos', [CustomerController::class, 'uploadFieldPhotos'])->name('customers.field-photos');
    Route::post('customers/{customer}/upload-ktp',   [CustomerController::class, 'uploadKtpPhoto'])->name('customers.upload-ktp');
    Route::post('customers/{customer}/upload-house', [CustomerController::class, 'uploadHousePhoto'])->name('customers.upload-house');
    Route::post('customers/{customer}/set-temporarily-off', [CustomerController::class, 'setTemporarilyOff'])->name('customers.set-temporarily-off');
    Route::post('customers/{customer}/unset-temporarily-off', [CustomerController::class, 'unsetTemporarilyOff'])->name('customers.unset-temporarily-off');
    Route::get('customers/{customer}/radius-session', [CustomerController::class, 'radiusSession'])->name('customers.radius-session');
    Route::post('customers/{customer}/radius-reconnect', [CustomerController::class, 'radiusReconnect'])->name('customers.radius-reconnect');
    Route::get('customers/{customer}/pppoe-session', [CustomerController::class, 'pppoeSession'])->name('customers.pppoe-session');
    Route::get('customers/{customer}/pppoe-traffic', [CustomerController::class, 'pppoeTraffic'])->name('customers.pppoe-traffic');
    Route::get('customers/{customer}/remote-modem',  [CustomerController::class, 'remoteModem'])->name('customers.remote-modem');
    Route::get('customers/{customer}/onu-detail', [CustomerController::class, 'onuDetail'])->name('customers.onu-detail');
    Route::get('customers/{customer}/onu-power',  [CustomerController::class, 'onuPower'])->name('customers.onu-power');
    Route::post('customers/{customer}/onu-reboot',    [CustomerController::class, 'onuReboot'])->name('customers.onu-reboot');
    Route::post('customers/{customer}/onu-push-acs', [CustomerController::class, 'onuPushAcs'])->name('customers.onu-push-acs');
    Route::get('customers/{customer}/ping',        [CustomerController::class, 'pingCustomer'])->name('customers.ping');
    Route::post('customers/{customer}/link-ont',  [CustomerController::class, 'linkOnt'])->name('customers.link-ont');
    Route::get('customers-map', [CustomerController::class, 'map'])->name('customers.map');

    // Pelanggan Dismantle
    Route::get('customer-dismantles',                        [CustomerDismantleController::class, 'index'])->name('customer-dismantles.index');
    Route::post('customer-dismantles/sync',                  [CustomerDismantleController::class, 'syncManual'])->name('customer-dismantles.sync');
    Route::post('customer-dismantles/{dismantle}/take',      [CustomerDismantleController::class, 'takeEquipment'])->name('customer-dismantles.take');
    Route::post('customer-dismantles/{dismantle}/cancel',    [CustomerDismantleController::class, 'cancelRequest'])->name('customer-dismantles.cancel');
    Route::delete('customer-dismantles/{dismantle}',         [CustomerDismantleController::class, 'remove'])->name('customer-dismantles.remove');
    Route::get('customer-dismantles/tiket',                  [CustomerDismantleController::class, 'dismantleTickets'])->name('customer-dismantles.tickets');
    Route::get('customer-dismantles/laporan',                [CustomerDismantleController::class, 'dismantleReport'])->name('customer-dismantles.report');
    Route::post('customer-dismantles/tiket/{ticket}/assign', [CustomerDismantleController::class, 'assignTicket'])->name('customer-dismantles.tickets.assign');
    Route::post('customer-dismantles/tiket/bulk-action',    [CustomerDismantleController::class, 'bulkTicketAction'])->name('customer-dismantles.tickets.bulk-action');

    // Calon Pelanggan & Antrian
    // Calon pelanggan RESELLER (dibuat admin, dipasang reseller) — daftar SEBELUM resource
    // supaya /prospects/create-reseller tidak ketangkap route {prospect}.
    Route::get('prospects/create-reseller',  [ProspectCustomerController::class, 'createReseller'])->name('prospects.create-reseller');
    Route::post('prospects/store-reseller',  [ProspectCustomerController::class, 'storeReseller'])->name('prospects.store-reseller');
    Route::resource('prospects', ProspectCustomerController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::delete('prospects-bulk', [ProspectCustomerController::class, 'bulkDelete'])->name('prospects.bulk-delete');
    Route::post('prospects/{prospect}/approve', [ProspectCustomerController::class, 'approve'])->name('prospects.approve');
    // Cek redaman ONU pelanggan terdekat dari koordinat calon pelanggan (JSON, read-only).
    // Nama route jatuh ke permission `prospects.index` di CheckMenuAccess → tetap tergerbang.
    Route::get('prospects/{prospect}/nearby-attenuation', [ProspectCustomerController::class, 'nearbyAttenuation'])->name('prospects.nearby-attenuation');

    // Pelanggan Pending — prospect dengan status on_hold
    Route::get('prospects-pending',                    [ProspectCustomerController::class, 'pendingIndex'])->name('prospects.pending');
    Route::post('prospects/{prospect}/set-pending',    [ProspectCustomerController::class, 'setPending'])->name('prospects.set-pending');
    Route::post('prospects/{prospect}/unset-pending',  [ProspectCustomerController::class, 'unsetPending'])->name('prospects.unset-pending');
    Route::post('installation-requests/{installationRequest}/to-pending', [\App\Http\Controllers\InstallationRequestController::class, 'toPending'])->name('installation-requests.to-pending');
    Route::post('prospects/{prospect}/ktp',     [ProspectCustomerController::class, 'uploadKtp'])->name('prospects.upload-ktp');
    Route::post('prospects/{prospect}/installation-ticket', [ProspectCustomerController::class, 'storeInstallationTicket'])->name('prospects.installation-ticket');
    Route::post('prospects/{prospect}/survey-ticket', [ProspectCustomerController::class, 'storeSurveyTicket'])->name('prospects.survey-ticket');
    Route::get('customer-queue', [ProspectCustomerController::class, 'queue'])->name('customer-queue.index');
    Route::get('customer-queue/{prospect}', [ProspectCustomerController::class, 'queueShow'])->name('customer-queue.show');
    Route::get('customer-queue/{prospect}/edit', [ProspectCustomerController::class, 'queueEdit'])->name('customer-queue.edit');
    Route::put('customer-queue/{prospect}', [ProspectCustomerController::class, 'queueUpdate'])->name('customer-queue.update');
    Route::post('customer-queue/{prospect}/activate', [ProspectCustomerController::class, 'activate'])->name('customer-queue.activate');
    Route::post('customer-queue/bulk-delete', [ProspectCustomerController::class, 'bulkDeleteQueue'])->name('customer-queue.bulk-delete');

    // Kemitraan
    Route::get('kemitraan/pelanggan/export',                [\App\Http\Controllers\KemitraanController::class, 'customersExport'])->name('kemitraan.customers.export');
    Route::get('kemitraan/pelanggan',                       [\App\Http\Controllers\KemitraanController::class, 'customers'])->name('kemitraan.customers');
    Route::get('kemitraan/pelanggan/buat/{reseller}',       [\App\Http\Controllers\KemitraanController::class, 'customerCreate'])->name('kemitraan.customer.create');
    Route::get('kemitraan/pelanggan/{customer}',            [\App\Http\Controllers\KemitraanController::class, 'customerShow'])->name('kemitraan.customer.show');
    Route::get('kemitraan/tagihan/export',        [\App\Http\Controllers\KemitraanController::class, 'invoicesExport'])->name('kemitraan.invoices.export');
    Route::get('kemitraan/tagihan',               [\App\Http\Controllers\KemitraanController::class, 'invoices'])->name('kemitraan.invoices');
    Route::get('kemitraan/tagihan/buat',            [\App\Http\Controllers\InvoiceController::class,    'create'])->name('kemitraan.invoices.create');
    Route::post('kemitraan/tagihan',               [\App\Http\Controllers\InvoiceController::class,    'store'])->name('kemitraan.invoices.store');
    Route::get('kemitraan/tagihan/{invoice}',     [\App\Http\Controllers\KemitraanController::class, 'invoiceShow'])->name('kemitraan.invoices.show');
    Route::get('kemitraan/search-customers',      [\App\Http\Controllers\InvoiceController::class,    'searchCustomers'])->name('kemitraan.search-customers');
    Route::get('kemitraan/laporan-bagi-hasil', [\App\Http\Controllers\KemitraanController::class, 'commissionReport'])->name('kemitraan.commission-report');
    Route::get('kemitraan/laporan-invoice',    [\App\Http\Controllers\KemitraanController::class, 'invoiceReport'])->name('kemitraan.invoice-report');
    Route::get('kemitraan/laporan-pendapatan', [\App\Http\Controllers\KemitraanController::class, 'revenueReport'])->name('kemitraan.revenue-report');
    Route::get('kemitraan/laporan-pelanggan-free', [\App\Http\Controllers\KemitraanController::class, 'freeCustomerReport'])->name('kemitraan.free-customer-report');
    Route::post('kemitraan/tagihan/bulk-generate', [\App\Http\Controllers\KemitraanController::class, 'bulkGenerateInvoices'])->name('kemitraan.invoices.bulk-generate');
    Route::get('kemitraan/reseller',     [\App\Http\Controllers\KemitraanController::class, 'resellers'])->name('kemitraan.resellers');
    Route::get('kemitraan/reseller/buat', [\App\Http\Controllers\KemitraanController::class, 'resellerCreate'])->name('kemitraan.reseller.create');
    Route::post('kemitraan/reseller',    [\App\Http\Controllers\KemitraanController::class, 'resellerStore'])->name('kemitraan.reseller.store');
    Route::get('kemitraan/reseller/{reseller}',       [\App\Http\Controllers\KemitraanController::class, 'resellerShow'])->name('kemitraan.reseller.show');
    Route::get('kemitraan/reseller/{reseller}/saldo', [\App\Http\Controllers\KemitraanController::class, 'resellerSaldo'])->name('kemitraan.reseller.saldo');
    Route::get('kemitraan/reseller/{reseller}/edit',  [\App\Http\Controllers\KemitraanController::class, 'resellerEdit'])->name('kemitraan.reseller.edit');
    Route::put('kemitraan/reseller/{reseller}',      [\App\Http\Controllers\KemitraanController::class, 'resellerUpdate'])->name('kemitraan.reseller.update');
    Route::delete('kemitraan/reseller/{reseller}',   [\App\Http\Controllers\KemitraanController::class, 'resellerDestroy'])->name('kemitraan.reseller.destroy');
    Route::post('kemitraan/reseller/bulk-destroy',    [\App\Http\Controllers\KemitraanController::class, 'resellerBulkDestroy'])->name('kemitraan.reseller.bulk-destroy');
    Route::post('kemitraan/reseller/{reseller}/deductions',                     [\App\Http\Controllers\KemitraanController::class, 'resellerDeductionSync'])->name('kemitraan.reseller.deductions.sync');
    Route::post('kemitraan/reseller/{reseller}/qiscus-invoice-template',        [\App\Http\Controllers\KemitraanController::class, 'resellerQiscusTemplate'])->name('kemitraan.reseller.qiscus-invoice-template');
    Route::post('kemitraan/reseller/{reseller}/withdrawal',                      [\App\Http\Controllers\KemitraanController::class, 'withdrawalStore'])->name('kemitraan.reseller.withdrawal.store');
    Route::put('kemitraan/reseller/{reseller}/withdrawal/{withdrawal}',          [\App\Http\Controllers\KemitraanController::class, 'withdrawalUpdate'])->name('kemitraan.reseller.withdrawal.update');
    Route::delete('kemitraan/reseller/{reseller}/withdrawal/{withdrawal}',       [\App\Http\Controllers\KemitraanController::class, 'withdrawalDestroy'])->name('kemitraan.reseller.withdrawal.destroy');
    Route::get('kemitraan/reseller/{reseller}/withdrawal/{withdrawal}/kwitansi',     [\App\Http\Controllers\KemitraanController::class, 'withdrawalKwitansi'])->name('kemitraan.reseller.withdrawal.kwitansi');
    Route::get('kemitraan/reseller/{reseller}/withdrawal/{withdrawal}/kwitansi/pdf', [\App\Http\Controllers\KemitraanController::class, 'withdrawalKwitansiPdf'])->name('kemitraan.reseller.withdrawal.kwitansi.pdf');
    Route::post('kemitraan/reseller/{reseller}/mode',                            [\App\Http\Controllers\KemitraanSetoranController::class, 'switchMode'])->name('kemitraan.reseller.mode');

    // Vendor (maintenance pelanggan dengan bagi hasil dari harga paket)
    Route::get('vendor',                         [\App\Http\Controllers\VendorController::class, 'index'])->name('vendor.index');
    Route::get('vendor/pelanggan',               [\App\Http\Controllers\VendorController::class, 'customers'])->name('vendor.customers');
    Route::post('vendor/pelanggan/bulk-remove',  [\App\Http\Controllers\VendorController::class, 'bulkRemoveCustomers'])->name('vendor.customers.bulk-remove');
    Route::get('vendor/laporan/bagi-hasil',      [\App\Http\Controllers\VendorController::class, 'commissionReport'])->name('vendor.report.commission');
    Route::get('vendor/laporan/pencairan',       [\App\Http\Controllers\VendorController::class, 'withdrawalReport'])->name('vendor.report.withdrawals');
    // Pencairan vendor (admin proses/approve; DAFTAR sebelum vendor/{vendor})
    Route::get('vendor/pencairan',               [\App\Http\Controllers\VendorController::class, 'withdrawals'])->name('vendor.withdrawals');
    Route::patch('vendor/pencairan/{withdrawal}',[\App\Http\Controllers\VendorController::class, 'withdrawalUpdate'])->name('vendor.withdrawals.update');
    // Detail bagi hasil per vendor + export (DAFTAR sebelum vendor/{vendor} agar tak ketangkap).
    Route::get('vendor/laporan/bagi-hasil/{vendor}/export-excel', [\App\Http\Controllers\VendorController::class, 'commissionDetailExcel'])->name('vendor.report.commission.detail.excel');
    Route::get('vendor/laporan/bagi-hasil/{vendor}/export-pdf',   [\App\Http\Controllers\VendorController::class, 'commissionDetailPdf'])->name('vendor.report.commission.detail.pdf');
    Route::get('vendor/laporan/bagi-hasil/{vendor}',              [\App\Http\Controllers\VendorController::class, 'commissionDetail'])->name('vendor.report.commission.detail');
    Route::get('vendor/pelanggan/detail/{customer}', [\App\Http\Controllers\VendorController::class, 'customerShow'])->name('vendor.customer.show');
    Route::get('vendor/buat',                     [\App\Http\Controllers\VendorController::class, 'create'])->name('vendor.create');
    Route::post('vendor',                        [\App\Http\Controllers\VendorController::class, 'store'])->name('vendor.store');
    Route::get('vendor/search-customers',        [\App\Http\Controllers\VendorController::class, 'searchCustomers'])->name('vendor.search-customers');
    Route::get('vendor/{vendor}',                [\App\Http\Controllers\VendorController::class, 'show'])->name('vendor.show')->where('vendor', '[0-9]+');
    Route::get('vendor/{vendor}/edit',           [\App\Http\Controllers\VendorController::class, 'edit'])->name('vendor.edit');
    Route::put('vendor/{vendor}',                [\App\Http\Controllers\VendorController::class, 'update'])->name('vendor.update');
    Route::delete('vendor/{vendor}',             [\App\Http\Controllers\VendorController::class, 'destroy'])->name('vendor.destroy');
    Route::post('vendor/{vendor}/pelanggan',     [\App\Http\Controllers\VendorController::class, 'attachCustomer'])->name('vendor.customer.attach');
    Route::post('vendor/{vendor}/zona',          [\App\Http\Controllers\VendorController::class, 'attachZone'])->name('vendor.zone.attach');
    Route::delete('vendor/{vendor}/pelanggan/{customer}', [\App\Http\Controllers\VendorController::class, 'detachCustomer'])->name('vendor.customer.detach');

    // Tiket Reseller
    Route::get('kemitraan/tiket-gangguan',   [\App\Http\Controllers\KemitraanController::class, 'complaintTickets'])->name('kemitraan.complaint-tickets');
    Route::get('kemitraan/tiket-pemasangan', [\App\Http\Controllers\KemitraanController::class, 'installationTickets'])->name('kemitraan.installation-tickets');
    // Kanban Teknisi Mitra (permission kemitraan.kanban; pindah kartu wajib kemitraan.kanban.edit — dicek di controller)
    Route::get('kemitraan/kanban',                  [\App\Http\Controllers\KemitraanKanbanController::class, 'index'])->name('kemitraan.kanban');
    Route::get('kemitraan/kanban/data',             [\App\Http\Controllers\KemitraanKanbanController::class, 'data'])->name('kemitraan.kanban.data');
    Route::post('kemitraan/kanban/{ticket}/pindah', [\App\Http\Controllers\KemitraanKanbanController::class, 'move'])->name('kemitraan.kanban.move');

    // Paket Reseller (admin manage paket/profile/pool milik reseller)
    Route::prefix('kemitraan/paket')->name('kemitraan.paket.')->group(function () {
        Route::get('/internet',                [\App\Http\Controllers\KemitraanPaketController::class, 'packageIndex'])->name('package.index');
        Route::post('/internet',               [\App\Http\Controllers\KemitraanPaketController::class, 'packageStore'])->name('package.store');
        Route::get('/internet/{package}',      [\App\Http\Controllers\KemitraanPaketController::class, 'packageShow'])->name('package.show')->where('package', '[0-9]+');
        Route::put('/internet/{package}',      [\App\Http\Controllers\KemitraanPaketController::class, 'packageUpdate'])->name('package.update');
        Route::delete('/internet/{package}',   [\App\Http\Controllers\KemitraanPaketController::class, 'packageDestroy'])->name('package.destroy');
        Route::post('/internet/bulk-delete',   [\App\Http\Controllers\KemitraanPaketController::class, 'packageBulkDestroy'])->name('package.bulk-delete');
        Route::get('/internet/template',       [\App\Http\Controllers\KemitraanPaketController::class, 'packageTemplate'])->name('package.template');
        Route::post('/internet/import',        [\App\Http\Controllers\KemitraanPaketController::class, 'packageImport'])->name('package.import');

        Route::get('/profile',                 [\App\Http\Controllers\KemitraanPaketController::class, 'profileIndex'])->name('profile.index');
        Route::post('/profile',                [\App\Http\Controllers\KemitraanPaketController::class, 'profileStore'])->name('profile.store');
        Route::put('/profile/{profile}',       [\App\Http\Controllers\KemitraanPaketController::class, 'profileUpdate'])->name('profile.update');
        Route::delete('/profile/{profile}',    [\App\Http\Controllers\KemitraanPaketController::class, 'profileDestroy'])->name('profile.destroy');
        Route::post('/profile/bulk-destroy',    [\App\Http\Controllers\KemitraanPaketController::class, 'profileBulkDestroy'])->name('profile.bulk-destroy');
        Route::post('/profile/sync',           [\App\Http\Controllers\KemitraanPaketController::class, 'profileSync'])->name('profile.sync');
        Route::get('/profile/template',        [\App\Http\Controllers\KemitraanPaketController::class, 'profileTemplate'])->name('profile.template');
        Route::post('/profile/import',         [\App\Http\Controllers\KemitraanPaketController::class, 'profileImport'])->name('profile.import');

        Route::get('/addons',                  [\App\Http\Controllers\KemitraanPaketController::class, 'addonIndex'])->name('addon.index');

        // Zona Reseller (admin manage zona milik reseller)
        Route::get('/zona',                    [\App\Http\Controllers\KemitraanPaketController::class, 'zoneIndex'])->name('zona.index');
        Route::post('/zona',                   [\App\Http\Controllers\KemitraanPaketController::class, 'zoneStore'])->name('zona.store');
        Route::put('/zona/{zone}',             [\App\Http\Controllers\KemitraanPaketController::class, 'zoneUpdate'])->name('zona.update');
        Route::delete('/zona/{zone}',          [\App\Http\Controllers\KemitraanPaketController::class, 'zoneDestroy'])->name('zona.destroy');
        Route::post('/zona/bulk-destroy',      [\App\Http\Controllers\KemitraanPaketController::class, 'zoneBulkDestroy'])->name('zona.bulk-destroy');

        Route::get('/ip-pool',                 [\App\Http\Controllers\KemitraanPaketController::class, 'poolIndex'])->name('pool.index');
        Route::post('/ip-pool',                [\App\Http\Controllers\KemitraanPaketController::class, 'poolStore'])->name('pool.store');
        Route::put('/ip-pool/{pool}',          [\App\Http\Controllers\KemitraanPaketController::class, 'poolUpdate'])->name('pool.update');
        Route::delete('/ip-pool/{pool}',       [\App\Http\Controllers\KemitraanPaketController::class, 'poolDestroy'])->name('pool.destroy');
        Route::post('/ip-pool/bulk-destroy',    [\App\Http\Controllers\KemitraanPaketController::class, 'poolBulkDestroy'])->name('pool.bulk-destroy');
        Route::post('/ip-pool/sync',           [\App\Http\Controllers\KemitraanPaketController::class, 'poolSync'])->name('pool.sync');
        Route::get('/ip-pool/template',        [\App\Http\Controllers\KemitraanPaketController::class, 'poolTemplate'])->name('pool.template');
        Route::post('/ip-pool/import',         [\App\Http\Controllers\KemitraanPaketController::class, 'poolImport'])->name('pool.import');

        // Approval permintaan dari reseller
        Route::get('/requests',                                [\App\Http\Controllers\KemitraanPaketController::class, 'requestIndex'])->name('request.index');
        Route::post('/requests/{paketChangeRequest}/approve',  [\App\Http\Controllers\KemitraanPaketController::class, 'requestApprove'])->name('request.approve');
        Route::post('/requests/{paketChangeRequest}/reject',   [\App\Http\Controllers\KemitraanPaketController::class, 'requestReject'])->name('request.reject');
        Route::delete('/requests/{paketChangeRequest}',        [\App\Http\Controllers\KemitraanPaketController::class, 'requestDestroy'])->name('request.destroy');
    });

    // Pencairan Dana (semua reseller)
    Route::get('kemitraan/dashboard',                                  [\App\Http\Controllers\DashboardController::class, 'kemitraanIndex'])->name('kemitraan.dashboard');
    Route::get('kemitraan/pencairan',                                  [\App\Http\Controllers\KemitraanController::class, 'pencairanIndex'])->name('kemitraan.pencairan');
    Route::get('kemitraan/pencairan/{withdrawal}/surat',               [\App\Http\Controllers\KemitraanController::class, 'pencairanSurat'])->name('kemitraan.pencairan.surat');
    Route::get('kemitraan/pencairan/{withdrawal}/surat/pdf',           [\App\Http\Controllers\KemitraanController::class, 'pencairanSuratPdf'])->name('kemitraan.pencairan.surat.pdf');
    Route::get('kemitraan/pencairan/{withdrawal}/kwitansi',            [\App\Http\Controllers\KemitraanController::class, 'pencairanKwitansi'])->name('kemitraan.pencairan.kwitansi');
    Route::get('kemitraan/pencairan/{withdrawal}/kwitansi/pdf',        [\App\Http\Controllers\KemitraanController::class, 'pencairanKwitansiPdf'])->name('kemitraan.pencairan.kwitansi.pdf');
    Route::post('kemitraan/pencairan/{withdrawal}/kwitansi/upload',    [\App\Http\Controllers\KemitraanController::class, 'uploadKwitansiAdmin'])->name('kemitraan.pencairan.kwitansi.upload');
    Route::post('kemitraan/pencairan/{withdrawal}/process',            [\App\Http\Controllers\KemitraanController::class, 'pencairanProcess'])->name('kemitraan.pencairan.process');
    Route::post('kemitraan/pencairan/{withdrawal}/approve',            [\App\Http\Controllers\KemitraanController::class, 'pencairanApprove'])->name('kemitraan.pencairan.approve');
    Route::post('kemitraan/pencairan/{withdrawal}/reject',             [\App\Http\Controllers\KemitraanController::class, 'pencairanReject'])->name('kemitraan.pencairan.reject');
    Route::delete('kemitraan/pencairan/{withdrawal}',                  [\App\Http\Controllers\KemitraanController::class, 'pencairanDestroy'])->name('kemitraan.pencairan.destroy');

    // Setoran Mitra (reseller mode "setoran" → setor bagian ISP per bulan)
    Route::get('kemitraan/setoran',                                    [\App\Http\Controllers\KemitraanSetoranController::class, 'index'])->name('kemitraan.setoran.index');
    Route::post('kemitraan/setoran',                                   [\App\Http\Controllers\KemitraanSetoranController::class, 'store'])->name('kemitraan.setoran.store');
    Route::post('kemitraan/setoran/{deposit}/approve',                 [\App\Http\Controllers\KemitraanSetoranController::class, 'approve'])->name('kemitraan.setoran.approve');
    Route::post('kemitraan/setoran/{deposit}/reject',                  [\App\Http\Controllers\KemitraanSetoranController::class, 'reject'])->name('kemitraan.setoran.reject');
    Route::get('kemitraan/setoran/{deposit}/bukti',                    [\App\Http\Controllers\KemitraanSetoranController::class, 'proof'])->name('kemitraan.setoran.proof');

    // Request Update dari Reseller
    Route::get('kemitraan/request-update',                                  [\App\Http\Controllers\KemitraanController::class, 'requestUpdateIndex'])->name('kemitraan.request-update');
    Route::get('kemitraan/request-update/{changeRequest}',                  [\App\Http\Controllers\KemitraanController::class, 'requestUpdateShow'])->name('kemitraan.request-update.show');
    Route::post('kemitraan/request-update/{changeRequest}/approve',         [\App\Http\Controllers\KemitraanController::class, 'requestUpdateApprove'])->name('kemitraan.request-update.approve');
    Route::post('kemitraan/request-update/{changeRequest}/reject',          [\App\Http\Controllers\KemitraanController::class, 'requestUpdateReject'])->name('kemitraan.request-update.reject');
    Route::put('kemitraan/request-update/{changeRequest}',                  [\App\Http\Controllers\KemitraanController::class, 'requestUpdateEdit'])->name('kemitraan.request-update.edit');
    Route::delete('kemitraan/request-update/{changeRequest}',               [\App\Http\Controllers\KemitraanController::class, 'requestUpdateDestroy'])->name('kemitraan.request-update.destroy');
    Route::post('kemitraan/request-update/bulk-destroy',                    [\App\Http\Controllers\KemitraanController::class, 'requestUpdateBulkDestroy'])->name('kemitraan.request-update.bulk-destroy');
    Route::get('kemitraan/settings-requests',                                          [\App\Http\Controllers\KemitraanController::class, 'settingsRequestIndex'])->name('kemitraan.settings-requests');
    Route::post('kemitraan/settings-requests/{settingsRequest}/approve',               [\App\Http\Controllers\KemitraanController::class, 'settingsRequestApprove'])->name('kemitraan.settings-requests.approve');
    Route::post('kemitraan/settings-requests/{settingsRequest}/reject',                [\App\Http\Controllers\KemitraanController::class, 'settingsRequestReject'])->name('kemitraan.settings-requests.reject');
    Route::get('kemitraan/import-requests',                                            [\App\Http\Controllers\KemitraanController::class, 'importRequestIndex'])->name('kemitraan.import-requests');
    Route::get('kemitraan/import-requests/{importRequest}',                            [\App\Http\Controllers\KemitraanController::class, 'importRequestShow'])->name('kemitraan.import-requests.show');
    Route::delete('kemitraan/import-requests/{importRequest}/row',                     [\App\Http\Controllers\KemitraanController::class, 'importRequestRowRemove'])->name('kemitraan.import-requests.row-remove');
    Route::post('kemitraan/import-requests/{importRequest}/approve',                   [\App\Http\Controllers\KemitraanController::class, 'importRequestApprove'])->name('kemitraan.import-requests.approve');
    Route::post('kemitraan/import-requests/{importRequest}/reject',                    [\App\Http\Controllers\KemitraanController::class, 'importRequestReject'])->name('kemitraan.import-requests.reject');
    Route::get('kemitraan/transaksi',                                [\App\Http\Controllers\KemitraanController::class, 'adminTransactions'])->name('kemitraan.transaksi');
    Route::get('kemitraan/pengaturan-bagi-hasil',                    [\App\Http\Controllers\KemitraanController::class, 'deductionIndex'])->name('kemitraan.deductions');
    Route::post('kemitraan/pengaturan-bagi-hasil',                   [\App\Http\Controllers\KemitraanController::class, 'deductionStore'])->name('kemitraan.deductions.store');
    Route::put('kemitraan/pengaturan-bagi-hasil/{deduction}',        [\App\Http\Controllers\KemitraanController::class, 'deductionUpdate'])->name('kemitraan.deductions.update');
    Route::delete('kemitraan/pengaturan-bagi-hasil/{deduction}',     [\App\Http\Controllers\KemitraanController::class, 'deductionDestroy'])->name('kemitraan.deductions.destroy');
    Route::post('kemitraan/pengaturan-bagi-hasil/pph21',             [\App\Http\Controllers\KemitraanController::class, 'savePph21'])->name('kemitraan.deductions.pph21');

    // Tiket Gangguan
    Route::post('tickets/bulk-delete', [TicketController::class, 'bulkDelete'])->name('tickets.bulk-delete');
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'troubleShow'])->name('tickets.detail')->where('ticket', '[0-9]+');
    Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::put('tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
    Route::delete('tickets/{ticket}', [TicketController::class, 'destroy'])->name('tickets.destroy');
    Route::post('tickets/{ticket}/close', [TicketController::class, 'closeTrouble'])->name('tickets.close');
    Route::post('tickets/{ticket}/reopen', [TicketController::class, 'reopenTrouble'])->name('tickets.reopen');
    Route::post('tickets/{ticket}/notify-tech', [TicketController::class, 'notifyTech'])->name('tickets.notify-tech');
    Route::post('tickets/{ticket}/notify-customer', [TicketController::class, 'notifyCustomer'])->name('tickets.notify-customer');
    Route::post('tickets/{ticket}/progress', [TicketController::class, 'addProgress'])->name('tickets.progress');

    // Tiket Project
    Route::get('project-tickets',                    [\App\Http\Controllers\ProjectTicketController::class, 'index'])->name('project-tickets.index');
    Route::get('project-tickets/buat',               [\App\Http\Controllers\ProjectTicketController::class, 'create'])->name('project-tickets.create');
    Route::post('project-tickets',                   [\App\Http\Controllers\ProjectTicketController::class, 'store'])->name('project-tickets.store');
    Route::get('project-tickets/{projectTicket}',    [\App\Http\Controllers\ProjectTicketController::class, 'show'])->name('project-tickets.show')->where('projectTicket', '[0-9]+');
    Route::get('project-tickets/{projectTicket}/edit', [\App\Http\Controllers\ProjectTicketController::class, 'edit'])->name('project-tickets.edit')->where('projectTicket', '[0-9]+');
    Route::put('project-tickets/{projectTicket}',    [\App\Http\Controllers\ProjectTicketController::class, 'update'])->name('project-tickets.update');
    Route::patch('project-tickets/{projectTicket}/status', [\App\Http\Controllers\ProjectTicketController::class, 'updateStatus'])->name('project-tickets.update-status');
    Route::post('project-tickets/{projectTicket}/close', [\App\Http\Controllers\ProjectTicketController::class, 'close'])->name('project-tickets.close');
    Route::post('project-tickets/{projectTicket}/notify-tech', [\App\Http\Controllers\ProjectTicketController::class, 'notifyTech'])->name('project-tickets.notify-tech');
    Route::delete('project-tickets/{projectTicket}', [\App\Http\Controllers\ProjectTicketController::class, 'destroy'])->name('project-tickets.destroy');

    // Request Pemasangan (dari landing page)
    Route::get('installation-requests', [InstallationRequestController::class, 'index'])->name('installation-requests.index');
    Route::post('installation-requests/bulk-destroy', [InstallationRequestController::class, 'bulkDestroy'])->name('installation-requests.bulk-destroy');
    Route::get('installation-requests/latest-notif', [InstallationRequestController::class, 'latestNotif'])->name('installation-requests.latest-notif');
    Route::get('installation-requests/{installationRequest}', [InstallationRequestController::class, 'show'])->name('installation-requests.show');
    Route::get('installation-requests/{installationRequest}/nearest-odp', [InstallationRequestController::class, 'nearestOdp'])->name('installation-requests.nearest-odp');
    Route::patch('installation-requests/{installationRequest}/status', [InstallationRequestController::class, 'updateStatus'])->name('installation-requests.update-status');
    Route::delete('installation-requests/{installationRequest}', [InstallationRequestController::class, 'destroy'])->name('installation-requests.destroy');

    // Lead Management (admin) — lihat semua lead sales + tambah lead
    Route::get('leads',                [\App\Http\Controllers\LeadController::class, 'index'])->name('leads.index');
    Route::get('leads/tambah',         [\App\Http\Controllers\LeadController::class, 'create'])->name('leads.create');
    Route::post('leads',               [\App\Http\Controllers\LeadController::class, 'store'])->name('leads.store');
    Route::get('leads/{lead}',         [\App\Http\Controllers\LeadController::class, 'show'])->name('leads.show')->where('lead', '[0-9]+');
    Route::post('leads/{lead}/progres',[\App\Http\Controllers\LeadController::class, 'progressStore'])->name('leads.progress');
    Route::get('leads/{lead}/edit',    [\App\Http\Controllers\LeadController::class, 'edit'])->name('leads.edit');
    Route::put('leads/{lead}',         [\App\Http\Controllers\LeadController::class, 'update'])->name('leads.update');
    Route::delete('leads/{lead}',      [\App\Http\Controllers\LeadController::class, 'destroy'])->name('leads.destroy');

    // Master Daftar Sales
    Route::get('sales',            [\App\Http\Controllers\SalesController::class, 'index'])->name('sales.index');
    Route::post('sales',           [\App\Http\Controllers\SalesController::class, 'store'])->name('sales.store');
    Route::post('sales/import',    [\App\Http\Controllers\SalesController::class, 'import'])->name('sales.import');
    Route::delete('sales/{sale}',  [\App\Http\Controllers\SalesController::class, 'destroy'])->name('sales.destroy')->where('sale', '[0-9]+');

    // Tiket Pemasangan
    Route::post('installation-tickets/bulk-delete', [TicketController::class, 'bulkDeleteInstallation'])->name('installation-tickets.bulk-delete');
    Route::get('installation-tickets', [TicketController::class, 'installationIndex'])->name('installation-tickets.index');
    Route::get('installation-tickets/generate-pppoe', [TicketController::class, 'generatePppoe'])->name('installation-tickets.generate-pppoe');
    Route::get('installation-tickets/{ticket}', [TicketController::class, 'installationShow'])->name('installation-tickets.show');
    Route::get('installation-tickets/{ticket}/pppoe-status', [TicketController::class, 'installationPppoeStatus'])->name('installation-tickets.pppoe-status');
    Route::put('installation-tickets/{ticket}', [TicketController::class, 'update'])->name('installation-tickets.update');
    Route::delete('installation-tickets/{ticket}', [TicketController::class, 'destroy'])->name('installation-tickets.destroy');
    Route::post('installation-tickets/{ticket}/pending', [TicketController::class, 'pendingTicket'])->name('installation-tickets.pending');
    Route::put('installation-tickets/{ticket}/activate', [TicketController::class, 'activate'])->name('installation-tickets.activate');
    Route::put('installation-tickets/{ticket}/technicians', [TicketController::class, 'updateTechnicians'])->name('installation-tickets.technicians');
    Route::post('installation-tickets/{ticket}/convert-customer', [TicketController::class, 'convertToCustomer'])->name('installation-tickets.convert-customer');
    Route::post('installation-tickets/{ticket}/close', [TicketController::class, 'closeInstallation'])->name('installation-tickets.close');
    Route::post('installation-tickets/{ticket}/reopen', [TicketController::class, 'reopenInstallation'])->name('installation-tickets.reopen');
    Route::post('installation-tickets/{ticket}/field-photos', [TicketController::class, 'uploadFieldPhotos'])->name('installation-tickets.field-photos');
    Route::put('installation-tickets/{ticket}/redaman', [TicketController::class, 'updateTicketRx'])->name('installation-tickets.rx');
    Route::put('installation-tickets/{ticket}/technical-data', [TicketController::class, 'updateTechnicalData'])->name('installation-tickets.technical-data');
    Route::post('installation-tickets/{ticket}/sync-mikrotik', [TicketController::class, 'syncTechnicalMikrotik'])->name('installation-tickets.sync-mikrotik');
    Route::post('installation-tickets/{ticket}/sync-radius', [TicketController::class, 'syncTechnicalRadius'])->name('installation-tickets.sync-radius');
    Route::put('installation-tickets/{ticket}/prospect-data', [TicketController::class, 'updateProspectData'])->name('installation-tickets.prospect-data');
    Route::post('installation-tickets/{ticket}/prospect-photos', [TicketController::class, 'uploadProspectPhotos'])->name('installation-tickets.prospect-photos');
    Route::post('installation-tickets/{ticket}/notify-tech', [TicketController::class, 'notifyTech'])->name('installation-tickets.notify-tech');
    Route::post('installation-tickets/{ticket}/notify-customer', [TicketController::class, 'notifyCustomer'])->name('installation-tickets.notify-customer');

    // Tiket Survei
    Route::post('survey-tickets/bulk-delete', [TicketController::class, 'bulkDeleteSurvey'])->name('survey-tickets.bulk-delete');
    Route::get('survey-tickets', [TicketController::class, 'surveyIndex'])->name('survey-tickets.index');
    Route::get('survey-tickets/{ticket}', [TicketController::class, 'surveyShow'])->name('survey-tickets.show');
    Route::put('survey-tickets/{ticket}/technicians', [TicketController::class, 'updateTechnicians'])->name('survey-tickets.technicians');
    Route::post('survey-tickets/{ticket}/result', [TicketController::class, 'uploadSurveyResult'])->name('survey-tickets.result');
    Route::post('survey-tickets/{ticket}/complete', [TicketController::class, 'completeSurvey'])->name('survey-tickets.complete');
    Route::post('survey-tickets/{ticket}/to-queue', [TicketController::class, 'surveyToQueue'])->name('survey-tickets.to-queue');
    Route::delete('survey-tickets/{ticket}', [TicketController::class, 'destroy'])->name('survey-tickets.destroy');

    // Tiket Relokasi
    Route::get('relocation-tickets',                                    [\App\Http\Controllers\RelocationTicketController::class, 'index'])->name('relocation-tickets.index');
    Route::get('relocation-tickets/customers/search',                   [\App\Http\Controllers\RelocationTicketController::class, 'customerSearch'])->name('relocation-tickets.customer-search');
    Route::get('relocation-tickets/olt/ports',                          [\App\Http\Controllers\RelocationTicketController::class, 'oltPorts'])->name('relocation-tickets.olt-ports');
    Route::get('relocation-tickets/create',                             [\App\Http\Controllers\RelocationTicketController::class, 'create'])->name('relocation-tickets.create');
    Route::post('relocation-tickets',                                   [\App\Http\Controllers\RelocationTicketController::class, 'store'])->name('relocation-tickets.store');
    Route::delete('relocation-tickets-bulk',                            [\App\Http\Controllers\RelocationTicketController::class, 'bulkDelete'])->name('relocation-tickets.bulk-delete');
    Route::get('relocation-tickets/{relocationTicket}',                 [\App\Http\Controllers\RelocationTicketController::class, 'show'])->name('relocation-tickets.show');
    Route::get('relocation-tickets/{relocationTicket}/edit',            [\App\Http\Controllers\RelocationTicketController::class, 'edit'])->name('relocation-tickets.edit');
    Route::patch('relocation-tickets/{relocationTicket}',               [\App\Http\Controllers\RelocationTicketController::class, 'update'])->name('relocation-tickets.update');
    Route::patch('relocation-tickets/{relocationTicket}/assign',        [\App\Http\Controllers\RelocationTicketController::class, 'assign'])->name('relocation-tickets.assign');
    Route::patch('relocation-tickets/{relocationTicket}/activate',      [\App\Http\Controllers\RelocationTicketController::class, 'activate'])->name('relocation-tickets.activate');
    Route::patch('relocation-tickets/{relocationTicket}/complete',      [\App\Http\Controllers\RelocationTicketController::class, 'complete'])->name('relocation-tickets.complete');
    Route::post('relocation-tickets/{relocationTicket}/notify-tech',    [\App\Http\Controllers\RelocationTicketController::class, 'notifyTech'])->name('relocation-tickets.notify-tech');
    Route::post('relocation-tickets/{relocationTicket}/notify-customer',[\App\Http\Controllers\RelocationTicketController::class, 'notifyCustomer'])->name('relocation-tickets.notify-customer');
    Route::patch('relocation-tickets/{relocationTicket}/cancel',        [\App\Http\Controllers\RelocationTicketController::class, 'cancel'])->name('relocation-tickets.cancel');
    Route::delete('relocation-tickets/{relocationTicket}',              [\App\Http\Controllers\RelocationTicketController::class, 'destroy'])->name('relocation-tickets.destroy');
    Route::post('relocation-tickets/{relocationTicket}/field-photos',  [\App\Http\Controllers\RelocationTicketController::class, 'uploadFieldPhotos'])->name('relocation-tickets.field-photos');
    Route::delete('relocation-tickets/{relocationTicket}/field-photos',[\App\Http\Controllers\RelocationTicketController::class, 'deleteFieldPhoto'])->name('relocation-tickets.field-photos.delete');
    Route::post('relocation-tickets/{relocationTicket}/provision-olt', [\App\Http\Controllers\RelocationTicketController::class, 'provisionOlt'])->name('relocation-tickets.provision-olt');
    Route::post('relocation-tickets/{relocationTicket}/provision-mikrotik',[\App\Http\Controllers\RelocationTicketController::class, 'provisionMikrotik'])->name('relocation-tickets.provision-mikrotik');

    // Jenis Perbaikan
    Route::get('repair-types',               [\App\Http\Controllers\RepairTypeController::class, 'index'])->name('repair-types.index');
    Route::post('repair-types',              [\App\Http\Controllers\RepairTypeController::class, 'store'])->name('repair-types.store');
    Route::put('repair-types/{repairType}',  [\App\Http\Controllers\RepairTypeController::class, 'update'])->name('repair-types.update');
    Route::delete('repair-types/{repairType}', [\App\Http\Controllers\RepairTypeController::class, 'destroy'])->name('repair-types.destroy');

    // Jenis Gangguan
    Route::get('complaint-types', [ComplaintTypeController::class, 'index'])->name('complaint-types.index');
    Route::post('complaint-types', [ComplaintTypeController::class, 'store'])->name('complaint-types.store');
    Route::put('complaint-types/{complaintType}', [ComplaintTypeController::class, 'update'])->name('complaint-types.update');
    Route::post('complaint-types/{complaintType}/toggle', [ComplaintTypeController::class, 'toggle'])->name('complaint-types.toggle');
    Route::post('complaint-types/{complaintType}/toggle-app', [ComplaintTypeController::class, 'toggleApp'])->name('complaint-types.toggle-app');
    Route::delete('complaint-types/{complaintType}', [ComplaintTypeController::class, 'destroy'])->name('complaint-types.destroy');

    // Notification Role Settings
    Route::get('notification-settings',  [\App\Http\Controllers\NotificationSettingController::class, 'index'])->name('notification-settings.index');
    Route::post('notification-settings', [\App\Http\Controllers\NotificationSettingController::class, 'update'])->name('notification-settings.update');

    // Notifikasi Grup (Telegram / WhatsApp grup) — tiket & pemberitahuan
    Route::prefix('notifikasi-grup')->name('notification-channels.')->controller(\App\Http\Controllers\NotificationChannelController::class)->group(function () {
        Route::post('telegram/deteksi',   'detectTelegram')->name('telegram-detect');
        Route::get('whatsapp/grup',       'waGroups')->name('wa-groups');
        Route::get('/',                   'index')->name('index');
        Route::post('/',                  'store')->name('store');
        Route::put('{channel}',           'update')->whereNumber('channel')->name('update');
        Route::delete('{channel}',        'destroy')->whereNumber('channel')->name('destroy');
        Route::post('{channel}/tes',      'test')->whereNumber('channel')->name('test');
        Route::post('{channel}/toggle',   'toggle')->whereNumber('channel')->name('toggle');
        Route::get('{channel}/log',       'logs')->whereNumber('channel')->name('logs');
    });

    // Packages
    Route::post('packages/bulk-action', [PackageController::class, 'bulkAction'])->name('packages.bulk-action');
    Route::get('packages/template',     [PackageController::class, 'template'])->name('packages.template');
    Route::get('packages/export',       [PackageController::class, 'export'])->name('packages.export');
    Route::post('packages/import',      [PackageController::class, 'import'])->name('packages.import');
    Route::post('packages/{package}/set-profile', [PackageController::class, 'setProfile'])->name('packages.set-profile');
    Route::resource('packages', PackageController::class);

    // Regional Paket (master wilayah untuk paket & pelanggan)
    Route::get('regionals',               [\App\Http\Controllers\RegionalController::class, 'index'])->name('regionals.index');
    Route::post('regionals',              [\App\Http\Controllers\RegionalController::class, 'store'])->name('regionals.store');
    Route::put('regionals/{regional}',    [\App\Http\Controllers\RegionalController::class, 'update'])->name('regionals.update');
    Route::delete('regionals/{regional}', [\App\Http\Controllers\RegionalController::class, 'destroy'])->name('regionals.destroy');

    // Landing Page Admin
    Route::get('landing-admin',                   [\App\Http\Controllers\LandingAdminController::class, 'index'])->name('landing-admin.index');
    Route::post('landing-admin',                  [\App\Http\Controllers\LandingAdminController::class, 'store'])->name('landing-admin.store');
    Route::put('landing-admin/{landingSlide}',    [\App\Http\Controllers\LandingAdminController::class, 'update'])->name('landing-admin.update');
    Route::delete('landing-admin/{landingSlide}', [\App\Http\Controllers\LandingAdminController::class, 'destroy'])->name('landing-admin.destroy');
    Route::post('landing-admin/reorder',          [\App\Http\Controllers\LandingAdminController::class, 'reorder'])->name('landing-admin.reorder');

    // Pengumuman (Announcements)
    Route::get('announcements',                        [\App\Http\Controllers\AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements',                       [\App\Http\Controllers\AnnouncementController::class, 'store'])->name('announcements.store');
    Route::put('announcements/{announcement}',         [\App\Http\Controllers\AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('announcements/{announcement}',      [\App\Http\Controllers\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::post('announcements/{announcement}/resend', [\App\Http\Controllers\AnnouncementController::class, 'resendPush'])->name('announcements.resend-push');
    Route::post('announcements/{announcement}/resend-wa', [\App\Http\Controllers\AnnouncementController::class, 'resendWhatsapp'])->name('announcements.resend-wa');
    // Broadcast Qiscus + kelola template broadcast (dari halaman Pengumuman)
    Route::get('announcements/search-customers',               [\App\Http\Controllers\AnnouncementController::class, 'searchCustomers'])->name('announcements.search-customers');
    Route::post('announcements/broadcast-qiscus',              [\App\Http\Controllers\AnnouncementController::class, 'broadcastQiscus'])->name('announcements.broadcast-qiscus');
    Route::post('announcements/broadcast-templates',           [\App\Http\Controllers\AnnouncementController::class, 'storeBroadcastTemplate'])->name('announcements.broadcast-templates.store');
    Route::put('announcements/broadcast-templates/{broadcastTemplate}',    [\App\Http\Controllers\AnnouncementController::class, 'updateBroadcastTemplate'])->name('announcements.broadcast-templates.update');
    Route::delete('announcements/broadcast-templates/{broadcastTemplate}', [\App\Http\Controllers\AnnouncementController::class, 'destroyBroadcastTemplate'])->name('announcements.broadcast-templates.destroy');

    // Invoice Manual
    Route::get('invoices/manual',                [\App\Http\Controllers\ManualInvoiceController::class, 'index'])->name('invoices.manual.index');
    Route::get('invoices/manual/export',         [\App\Http\Controllers\ManualInvoiceController::class, 'export'])->name('invoices.manual.export');
    Route::get('invoices/manual/create',         [\App\Http\Controllers\ManualInvoiceController::class, 'create'])->name('invoices.manual.create');
    Route::post('invoices/manual',               [\App\Http\Controllers\ManualInvoiceController::class, 'store'])->name('invoices.manual.store');
    Route::get('invoices/manual/detail/{invoice}',[\App\Http\Controllers\ManualInvoiceController::class, 'show'])->name('invoices.manual.show');
    Route::put('invoices/manual/detail/{invoice}',[\App\Http\Controllers\ManualInvoiceController::class, 'update'])->name('invoices.manual.update');
    Route::post('invoices/manual/bulk-destroy',  [\App\Http\Controllers\ManualInvoiceController::class, 'bulkDestroy'])->name('invoices.manual.bulk-destroy');
    Route::post('invoices/manual/{invoice}/set-pending-due', [\App\Http\Controllers\ManualInvoiceController::class, 'setPendingDue'])->name('invoices.manual.set-pending-due');
    Route::post('invoices/manual/{invoice}/pay-doku',        [\App\Http\Controllers\ManualInvoiceController::class, 'payWithDoku'])->name('invoices.manual.pay-doku');
    Route::get('invoices/manual/{invoice}/doku-callback',    [\App\Http\Controllers\ManualInvoiceController::class, 'dokuCallback'])->name('invoices.manual.doku-callback');
    Route::delete('invoices/manual/{invoice}',   [\App\Http\Controllers\ManualInvoiceController::class, 'destroy'])->name('invoices.manual.destroy');

    // Invoices
    Route::post('invoices/bulk-action', [InvoiceController::class, 'bulkAction'])->name('invoices.bulk-action');
    Route::get('invoices/search-customers', [InvoiceController::class, 'searchCustomers'])->name('invoices.search-customers');
    Route::get('invoices/wa-progress',  [InvoiceController::class, 'waProgress'])->name('invoices.wa-progress');
    Route::delete('invoices/wa-progress', [InvoiceController::class, 'waClearProgress'])->name('invoices.wa-progress.clear');
    Route::get('invoices/titip-bayar', [InvoiceController::class, 'titipBayar'])->name('invoices.titip-bayar');
    Route::get('invoices/titip-bayar/export', [InvoiceController::class, 'titipBayarExport'])->name('invoices.titip-bayar.export');
    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::resource('invoices', InvoiceController::class);
    Route::put('invoices/{invoice}/update-dates', [InvoiceController::class, 'updateDates'])->name('invoices.update-dates');
    Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
    Route::post('invoices/{invoice}/cancel-payment', [InvoiceController::class, 'cancelPayment'])->name('invoices.cancel-payment');
    Route::post('invoices/{invoice}/pay-doku', [InvoiceController::class, 'payWithDoku'])->name('invoices.pay-doku');
    Route::get('invoices/{invoice}/doku-callback', [InvoiceController::class, 'dokuCallback'])->name('invoices.doku-callback');
    Route::post('invoices/bulk-generate', [InvoiceController::class, 'bulkGenerate'])->name('invoices.bulk-generate');
    Route::post('invoices/resend-wa-bulk', [InvoiceController::class, 'resendWaBulk'])->name('invoices.resend-wa-bulk');
    Route::post('invoices/{invoice}/send-wa', [InvoiceController::class, 'sendWhatsapp'])->name('invoices.send-wa');
    Route::post('invoices/{invoice}/set-pending-due', [InvoiceController::class, 'setPendingDue'])->name('invoices.set-pending-due');
    Route::post('invoices/{invoice}/set-temporarily-off', [InvoiceController::class, 'setTemporarilyOff'])->name('invoices.set-temporarily-off');
    Route::post('invoices/{invoice}/unset-temporarily-off', [InvoiceController::class, 'unsetTemporarilyOff'])->name('invoices.unset-temporarily-off');

    // Payments
    Route::post('payments/bulk-action', [PaymentController::class, 'bulkAction'])->name('payments.bulk-action');
    Route::post('payments/{payment}/terima-titip', [PaymentController::class, 'terimaTitip'])->name('payments.terima-titip');
    Route::post('payments/{payment}/batalkan-titip', [PaymentController::class, 'batalkanTitip'])->name('payments.batalkan-titip');
    Route::resource('payments', PaymentController::class)->only(['index', 'show', 'destroy']);
    Route::get('payments/create/{invoice}', [PaymentController::class, 'create'])->name('payments.create');
    Route::post('payments/store/{invoice}', [PaymentController::class, 'store'])->name('payments.store');
    Route::put('payments/{payment}',         [PaymentController::class, 'update'])->name('payments.update');

    // Bank Accounts
    Route::resource('bank-accounts', \App\Http\Controllers\BankAccountController::class)->only(['index', 'store', 'update', 'destroy']);

    // Mikrotik
    Route::post('mikrotik/bulk-action', [MikrotikController::class, 'bulkAction'])->name('mikrotik.bulk-action');
    Route::get('mikrotik/pppoe-active',   [MikrotikController::class, 'pppoeActive'])->name('mikrotik.pppoe-active');
    Route::get('mikrotik/konfigurasi',    [MikrotikController::class, 'config'])->name('mikrotik.config');
    Route::get('mikrotik/template-isolir',[MikrotikController::class, 'isolirTemplate'])->name('mikrotik.isolir-template');
    Route::post('mikrotik/template-isolir',[MikrotikController::class, 'isolirTemplateSave'])->name('mikrotik.isolir-template.save');
    Route::resource('mikrotik', MikrotikController::class);
    // {mikrotik} = nama parameter controller (binding implisit); dulu {device} → model kosong, tes selalu gagal.
    Route::post('mikrotik/{mikrotik}/test', [MikrotikController::class, 'testConnection'])->name('mikrotik.test');
    Route::post('mikrotik/{mikrotik}/terminal', [MikrotikController::class, 'terminal'])->name('mikrotik.terminal');
    Route::post('mikrotik/{mikrotik}/ssh-token', [MikrotikController::class, 'sshToken'])->name('mikrotik.ssh-token');
    Route::get('mikrotik/{device}/users', [MikrotikController::class, 'users'])->name('mikrotik.users');
    Route::post('mikrotik/{device}/enable-user', [MikrotikController::class, 'enableUser'])->name('mikrotik.enable-user');
    Route::post('mikrotik/{device}/disable-user', [MikrotikController::class, 'disableUser'])->name('mikrotik.disable-user');
    Route::post('mikrotik/{device}/add-user', [MikrotikController::class, 'addUser'])->name('mikrotik.add-user');
    Route::get('mikrotik/{mikrotik}/interfaces', [MikrotikController::class, 'interfaces'])->name('mikrotik.interfaces');
    Route::get('mikrotik/{mikrotik}/traffic',    [MikrotikController::class, 'trafficPoll'])->name('mikrotik.traffic');
    Route::get('mikrotik/{mikrotik}/monitor',    [MikrotikController::class, 'monitor'])->name('mikrotik.monitor');

    // OLT
    Route::resource('olt', OltController::class);
    Route::post('olt/{olt}/test',           [OltController::class, 'testConnection'])->name('olt.test');
    Route::get('olt/{olt}/debug-ports',     [OltController::class, 'debugPorts'])->name('olt.debug-ports');
    Route::get('olt/{olt}/onts',            [OltController::class, 'getOnts'])->name('olt.onts');
    Route::get('olt/{olt}/onts-cached',     [OltController::class, 'getOntsCached'])->name('olt.onts-cached');
    Route::get('olt/{olt}/refresh',         [OltController::class, 'refreshOnts'])->name('olt.refresh');
    Route::post('olt/{olt}/raw-command',    [OltController::class, 'rawCommand'])->name('olt.raw-command');
    Route::post('olt/{olt}/register-ont',   [OltController::class, 'registerOnt'])->name('olt.register-ont');
    Route::post('olt/{olt}/unregister-ont', [OltController::class, 'unregisterOnt'])->name('olt.unregister-ont');

    // GenieACS
    Route::get('genieacs',                    [GenieacsController::class, 'index'])->name('genieacs.index');
    Route::get('genieacs/settings',           [GenieacsController::class, 'settings'])->name('genieacs.settings');
    Route::post('genieacs/settings',          [GenieacsController::class, 'saveSettings'])->name('genieacs.settings.save');
    Route::get('genieacs/test',               [GenieacsController::class, 'testConnection'])->name('genieacs.test');
    Route::get('genieacs/devices',            [GenieacsController::class, 'devices'])->name('genieacs.devices');
    Route::get('genieacs/device/{id}',        [GenieacsController::class, 'device'])->name('genieacs.device')->where('id', '.*');
    Route::post('genieacs/reboot',            [GenieacsController::class, 'reboot'])->name('genieacs.reboot');
    Route::post('genieacs/factory-reset',     [GenieacsController::class, 'factoryReset'])->name('genieacs.factory-reset');
    Route::post('genieacs/refresh',           [GenieacsController::class, 'refresh'])->name('genieacs.refresh');
    Route::delete('genieacs/device',          [GenieacsController::class, 'deleteDevice'])->name('genieacs.delete');
    Route::delete('genieacs/devices/bulk',     [GenieacsController::class, 'deleteDevicesBulk'])->name('genieacs.delete-bulk');
    Route::post('genieacs/set-param',         [GenieacsController::class, 'setParam'])->name('genieacs.setparam');
    Route::post('genieacs/set-wifi/{customer}', [GenieacsController::class, 'setWifi'])->name('genieacs.set-wifi');
    Route::get('genieacs/customer-search',  [GenieacsController::class, 'customerSearch'])->name('genieacs.customer-search');
    Route::post('genieacs/link-customer',   [GenieacsController::class, 'linkCustomer'])->name('genieacs.link-customer');
    Route::get('genieacs/customer-device/{customer}', [GenieacsController::class, 'customerDevice'])->name('genieacs.customer-device');
    Route::post('genieacs/auto-link/{customer}', [GenieacsController::class, 'autoLinkByPppoe'])->name('genieacs.auto-link');
    Route::post('genieacs/sync-pppoe',      [GenieacsController::class, 'syncAllPppoe'])->name('genieacs.sync-pppoe');

    // Monitoring (admin) — PPPoE active
    Route::get('monitoring/pppoe', [\App\Http\Controllers\MonitoringController::class, 'pppoe'])->name('monitoring.pppoe');
    Route::get('monitoring/pppoe/export', [\App\Http\Controllers\MonitoringController::class, 'exportPppoe'])->name('monitoring.pppoe.export');
    Route::get('monitoring/pppoe/check-mismatch',  [\App\Http\Controllers\MonitoringController::class, 'checkMismatch'])->name('monitoring.pppoe.check-mismatch');
    Route::post('monitoring/pppoe/isolir-mismatch', [\App\Http\Controllers\MonitoringController::class, 'isolirMismatch'])->name('monitoring.pppoe.isolir-mismatch');
    Route::get('monitoring/static-ip',         [\App\Http\Controllers\MonitoringController::class, 'staticIp'])->name('monitoring.static-ip');
    Route::post('monitoring/static-ip/remove', [\App\Http\Controllers\MonitoringController::class, 'staticIpRemove'])->name('monitoring.static-ip.remove');
    Route::post('monitoring/static-ip/isolir', [\App\Http\Controllers\MonitoringController::class, 'staticIpIsolir'])->name('monitoring.static-ip.isolir');
    Route::post('monitoring/static-ip/bulk',   [\App\Http\Controllers\MonitoringController::class, 'staticIpBulk'])->name('monitoring.static-ip.bulk');
    Route::get('monitoring/missing-invoice',                   [\App\Http\Controllers\MonitoringController::class, 'missingInvoice'])->name('monitoring.missing-invoice');
    Route::get('monitoring/invoice-double',                    [\App\Http\Controllers\MonitoringController::class, 'duplicateInvoices'])->name('monitoring.invoice-double');
    Route::post('monitoring/invoice-double/delete',            [\App\Http\Controllers\MonitoringController::class, 'duplicateInvoiceDelete'])->name('monitoring.invoice-double.delete');
    Route::post('monitoring/invoice-double/regenerate',        [\App\Http\Controllers\MonitoringController::class, 'duplicateInvoiceRegenerate'])->name('monitoring.invoice-double.regenerate');
    Route::post('monitoring/invoice-double/recheck',           [\App\Http\Controllers\MonitoringController::class, 'duplicateInvoiceRecheck'])->name('monitoring.invoice-double.recheck');
    Route::post('monitoring/invoice-double/bulk-recheck',       [\App\Http\Controllers\MonitoringController::class, 'duplicateInvoiceBulkRecheck'])->name('monitoring.invoice-double.bulk-recheck');
    Route::post('monitoring/missing-invoice/generate',         [\App\Http\Controllers\MonitoringController::class, 'missingInvoiceBulkGenerate'])->name('monitoring.missing-invoice.generate');
    Route::get('monitoring/missing-invoice/export/{format}',   [\App\Http\Controllers\MonitoringController::class, 'missingInvoiceExport'])->name('monitoring.missing-invoice.export')->where('format', 'excel|pdf');

    // ONU Monitor
    Route::get('onu',                 [\App\Http\Controllers\OnuMonitorController::class, 'index'])->name('onu.index');
    Route::get('onu-export-excel',    [\App\Http\Controllers\OnuMonitorController::class, 'exportExcel'])->name('onu.export-excel');
    Route::get('onu-export-pdf',      [\App\Http\Controllers\OnuMonitorController::class, 'exportPdf'])->name('onu.export-pdf');
    Route::post('onu/sync',           [\App\Http\Controllers\OnuMonitorController::class, 'sync'])->name('onu.sync');
    Route::get('onu/{onu}/optical',   [\App\Http\Controllers\OnuMonitorController::class, 'optical'])->name('onu.optical');
    Route::get('onu-unconfig-all',    [\App\Http\Controllers\OnuMonitorController::class, 'unconfigAll'])->name('onu.unconfig-all');
    Route::post('onu/{onu}/unregister',  [\App\Http\Controllers\OnuMonitorController::class, 'unregister'])->name('onu.unregister');
    Route::post('onu/{onu}/replace-sn',  [\App\Http\Controllers\OnuMonitorController::class, 'replaceSn'])->name('onu.replace-sn');
    Route::get('onu/{onu}/move-pon-info', [\App\Http\Controllers\OnuMonitorController::class, 'movePonInfo'])->name('onu.move-pon-info');
    Route::post('onu/{onu}/move-pon',     [\App\Http\Controllers\OnuMonitorController::class, 'movePon'])->name('onu.move-pon');
    Route::post('onu-move-pon-bulk',      [\App\Http\Controllers\OnuMonitorController::class, 'movePonBulk'])->name('onu.move-pon-bulk');
    Route::post('onu/{onu}/konfig',      [\App\Http\Controllers\OnuMonitorController::class, 'konfig'])->name('onu.konfig');
    Route::get('onu-pon-report',         [\App\Http\Controllers\OnuMonitorController::class, 'ponReport'])->name('onu.pon-report');
    Route::post('onu-check-pon',          [\App\Http\Controllers\OnuMonitorController::class, 'checkPon'])->name('onu.check-pon');
    Route::get('onu/{onu}/show-config',  [\App\Http\Controllers\OnuMonitorController::class, 'showConfig'])->name('onu.show-config');
    Route::post('onu/{onu}/save-config', [\App\Http\Controllers\OnuMonitorController::class, 'saveConfig'])->name('onu.save-config');
    Route::get('onu-free-id',            [\App\Http\Controllers\OnuMonitorController::class, 'freeOnuId'])->name('onu.free-id');
    Route::get('onu-sync-status',        [\App\Http\Controllers\OnuMonitorController::class, 'syncStatus'])->name('onu.sync-status');
    Route::get('onu-olt-ports',          [\App\Http\Controllers\OnuMonitorController::class, 'oltPorts'])->name('onu.olt-ports');
    Route::post('onu-sync-interval',     [\App\Http\Controllers\OnuMonitorController::class, 'saveSyncInterval'])->name('onu.sync-interval');
    Route::get('onu-customer-search',     [\App\Http\Controllers\OnuMonitorController::class, 'customerSearch'])->name('onu.customer-search');
    Route::post('onu/{onu}/link-customer',[\App\Http\Controllers\OnuMonitorController::class, 'linkCustomer'])->name('onu.link-customer');

    // WhatsApp — spesifik route harus sebelum resource agar tidak ditangkap show({whatsapp})
    Route::post('whatsapp/send', [WhatsappController::class, 'send'])->name('whatsapp.send');
    Route::post('whatsapp/broadcast', [WhatsappController::class, 'broadcast'])->name('whatsapp.broadcast');
    Route::get('whatsapp/logs', [WhatsappController::class, 'logs'])->name('whatsapp.logs');
    Route::get('whatsapp/logs/{log}/detail', [WhatsappController::class, 'logDetail'])->name('whatsapp.logs.detail');
    Route::get('whatsapp/templates', [WhatsappController::class, 'templates'])->name('whatsapp.templates');
    Route::post('whatsapp/templates', [WhatsappController::class, 'storeTemplate'])->name('whatsapp.templates.store');
    Route::put('whatsapp/templates/{template}', [WhatsappController::class, 'updateTemplate'])->name('whatsapp.templates.update');
    Route::delete('whatsapp/templates/{template}', [WhatsappController::class, 'destroyTemplate'])->name('whatsapp.templates.destroy');
    Route::get('whatsapp/local-status', [WhatsappController::class, 'localStatus'])->name('whatsapp.local-status');
    Route::get('whatsapp/qr-image', [WhatsappController::class, 'qrImage'])->name('whatsapp.qr-image');
    Route::post('whatsapp/local-setup', [WhatsappController::class, 'localSetup'])->name('whatsapp.local-setup');
    Route::post('whatsapp/save-settings', [WhatsappController::class, 'saveSettings'])->name('whatsapp.save-settings');
    Route::post('whatsapp/save-channels', [WhatsappController::class, 'saveChannels'])->name('whatsapp.save-channels');
    // Local WA Device Management
    Route::get('whatsapp/wa-server-detect',          [WhatsappController::class, 'waServerDetect'])->name('whatsapp.wa-server-detect');
    Route::post('whatsapp/wa-server-save',           [WhatsappController::class, 'waServerSave'])->name('whatsapp.wa-server-save');
    Route::get('whatsapp/wa-devices',                [WhatsappController::class, 'waDevices'])->name('whatsapp.wa-devices');
    Route::post('whatsapp/wa-devices',               [WhatsappController::class, 'waDeviceCreate'])->name('whatsapp.wa-devices.create');
    Route::delete('whatsapp/wa-devices/{id}',        [WhatsappController::class, 'waDeviceDelete'])->name('whatsapp.wa-devices.delete');
    Route::get('whatsapp/wa-devices/{id}/qr',        [WhatsappController::class, 'waDeviceQr'])->name('whatsapp.wa-devices.qr');
    Route::post('whatsapp/wa-devices/{id}/logout',   [WhatsappController::class, 'waDeviceLogout'])->name('whatsapp.wa-devices.logout');
    Route::post('whatsapp/wa-devices/{id}/reconnect',[WhatsappController::class, 'waDeviceReconnect'])->name('whatsapp.wa-devices.reconnect');
    Route::post('whatsapp/wa-devices/{id}/sync',     [WhatsappController::class, 'waDeviceSync'])->name('whatsapp.wa-devices.sync');
    // Mode Aman Broadcast WA (whatsapp.safe.* → permission whatsapp.index)
    Route::post('whatsapp/safe-mode/enable',   [\App\Http\Controllers\WaSafeController::class, 'enable'])->name('whatsapp.safe.enable');
    Route::post('whatsapp/safe-mode/disable',  [\App\Http\Controllers\WaSafeController::class, 'disable'])->name('whatsapp.safe.disable');
    Route::post('whatsapp/safe-mode/settings', [\App\Http\Controllers\WaSafeController::class, 'saveSettings'])->name('whatsapp.safe.settings');
    Route::get('whatsapp/safe-mode/contacts.vcf', [\App\Http\Controllers\WaSafeController::class, 'vcf'])->name('whatsapp.safe.vcf');
    Route::get('whatsapp/safe-mode/queue',     [\App\Http\Controllers\WaSafeController::class, 'queue'])->name('whatsapp.safe.queue');
    Route::get('whatsapp/safe-mode/queue/{broadcast}', [\App\Http\Controllers\WaSafeController::class, 'show'])->whereNumber('broadcast')->name('whatsapp.safe.show');
    Route::post('whatsapp/safe-mode/queue/{broadcast}/pause',  [\App\Http\Controllers\WaSafeController::class, 'pause'])->whereNumber('broadcast')->name('whatsapp.safe.pause');
    Route::post('whatsapp/safe-mode/queue/{broadcast}/resume', [\App\Http\Controllers\WaSafeController::class, 'resume'])->whereNumber('broadcast')->name('whatsapp.safe.resume');
    Route::post('whatsapp/safe-mode/queue/{broadcast}/cancel', [\App\Http\Controllers\WaSafeController::class, 'cancel'])->whereNumber('broadcast')->name('whatsapp.safe.cancel');

    /* ═══ WhatsApp Business Cloud API (Meta) — admin (legacy, kept for compat) ═══
       HARUS didaftar SEBELUM Route::resource('whatsapp') di bawah,
       supaya tidak ke-shadow oleh wildcard /whatsapp/{whatsapp}. */
    Route::prefix('whatsapp')->name('waba.')->group(function () {
        Route::get('integrasi',         [\App\Http\Controllers\WabaConfigController::class, 'index'])->name('config');
        Route::post('integrasi',        [\App\Http\Controllers\WabaConfigController::class, 'update'])->name('config.update');
        Route::post('integrasi/test',   [\App\Http\Controllers\WabaConfigController::class, 'test'])->name('config.test');
    });

    Route::resource('whatsapp', WhatsappController::class);

    /* ═══ Chat WhatsApp via Qiscus Omnichannel (primary chat inbox) ═══
       Room ID dikirim via QUERY (GET) atau BODY (POST), bukan URL segment.
       Tujuannya: hindari masalah URL encoding/decoding kalau room_id Qiscus
       punya karakter aneh (dot, slash, encoded space, dll). */
    Route::prefix('chat-whatsapp')->name('qiscus.chat.')->group(function () {
        Route::get('/',         [\App\Http\Controllers\QiscusChatController::class, 'index'])->name('index');
        Route::get('rooms',     [\App\Http\Controllers\QiscusChatController::class, 'rooms'])->name('rooms');
        Route::get('messages',  [\App\Http\Controllers\QiscusChatController::class, 'messages'])->name('messages');
        Route::post('send',     [\App\Http\Controllers\QiscusChatController::class, 'send'])->name('send');
        Route::get('diag',      [\App\Http\Controllers\QiscusChatController::class, 'diag'])->name('diag');
    });

    /* ═══ Chat WhatsApp via Gateway LOKAL (Baileys) — ticketing resolve/reopen ═══ */
    // CS Online — pengaduan pelanggan (AI + gateway lokal)
    Route::prefix('cs-online')->name('cs-online.')->group(function () {
        Route::get('/',                                    [\App\Http\Controllers\CsOnlineController::class, 'index'])->name('index');
        Route::get('conversations',                        [\App\Http\Controllers\CsOnlineController::class, 'conversations'])->name('conversations');
        Route::get('conversation/{conversation}/messages', [\App\Http\Controllers\CsOnlineController::class, 'messages'])->name('messages');
        Route::post('conversation/{conversation}/send',    [\App\Http\Controllers\CsOnlineController::class, 'send'])->name('send');
        Route::post('conversation/{conversation}/toggle-ai',[\App\Http\Controllers\CsOnlineController::class, 'toggleAi'])->name('toggle-ai');
        Route::post('conversation/{conversation}/resolve', [\App\Http\Controllers\CsOnlineController::class, 'resolve'])->name('resolve');
        Route::post('conversation/{conversation}/reopen',  [\App\Http\Controllers\CsOnlineController::class, 'reopen'])->name('reopen');
        Route::post('settings',                            [\App\Http\Controllers\CsOnlineController::class, 'updateSettings'])->name('settings');
        // Scan WhatsApp khusus CS Online (sesi gateway lokal terpisah).
        Route::get('wa/status',                            [\App\Http\Controllers\CsOnlineController::class, 'waStatus'])->name('wa.status');
        Route::post('wa/connect',                          [\App\Http\Controllers\CsOnlineController::class, 'waConnect'])->name('wa.connect');
        Route::get('wa/qr',                                [\App\Http\Controllers\CsOnlineController::class, 'waQr'])->name('wa.qr');
        Route::post('wa/logout',                           [\App\Http\Controllers\CsOnlineController::class, 'waLogout'])->name('wa.logout');
    });

    Route::prefix('chat-wa')->name('wachat.')->group(function () {
        Route::get('/',                                     [\App\Http\Controllers\WabaChatController::class, 'index'])->name('index');
        Route::get('conversations',                         [\App\Http\Controllers\WabaChatController::class, 'conversations'])->name('conversations');
        Route::get('conversation/{conversation}/messages',  [\App\Http\Controllers\WabaChatController::class, 'messages'])->name('messages');
        Route::post('conversation/{conversation}/send',     [\App\Http\Controllers\WabaChatController::class, 'send'])->name('send');
        Route::post('conversation/{conversation}/resolve',  [\App\Http\Controllers\WabaChatController::class, 'resolve'])->name('resolve');
        Route::post('conversation/{conversation}/reopen',   [\App\Http\Controllers\WabaChatController::class, 'reopen'])->name('reopen');
        Route::delete('conversation/{conversation}',        [\App\Http\Controllers\WabaChatController::class, 'destroyConversation'])->name('destroy');
        Route::delete('conversation/{conversation}/message/{message}', [\App\Http\Controllers\WabaChatController::class, 'destroyMessage'])->name('message.destroy');
    });

    // Reports
    Route::get('reports-pendapatan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/invoices', [ReportController::class, 'invoices'])->name('reports.invoices');
    Route::get('reports/customers', [ReportController::class, 'customers'])->name('reports.customers');
    Route::get('reports/free-customers', [ReportController::class, 'freeCustomers'])->name('reports.free-customers');
    Route::get('reports/pelanggan-baru', [ReportController::class, 'newActivations'])->name('reports.new-activations');
    Route::get('reports/pelanggan-baru/export-excel', [ReportController::class, 'newActivationsExportExcel'])->name('reports.new-activations.export-excel');
    Route::get('reports/pelanggan-baru/export-pdf', [ReportController::class, 'newActivationsExportPdf'])->name('reports.new-activations.export-pdf');
    Route::get('reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
    Route::get('reports/sales/detail', [ReportController::class, 'salesDetail'])->name('reports.sales.detail');
    Route::get('reports/titip-bayar', [ReportController::class, 'titipBayar'])->name('reports.titip-bayar');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('reports/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.export-pdf');
    Route::get('reports/new-customers', [ReportController::class, 'newCustomers'])->name('reports.new-customers');
    Route::get('reports/new-customers/export-csv', [ReportController::class, 'newCustomersExportCsv'])->name('reports.new-customers.export-csv');
    Route::get('reports/new-customers/export-pdf', [ReportController::class, 'newCustomersExportPdf'])->name('reports.new-customers.export-pdf');
    Route::get('reports/installation', [TicketController::class, 'reportInstallation'])->name('reports.installation');
    Route::get('reports/installation/{ticket}', [TicketController::class, 'reportInstallationShow'])->name('reports.installation.show');
    Route::get('reports/trouble', [TicketController::class, 'reportTrouble'])->name('reports.trouble');
    Route::get('reports/complaints',  [ReportController::class, 'complaints'])->name('reports.complaints');
    Route::get('reports/complaints/export-pdf', [ReportController::class, 'complaintsExportPdf'])->name('reports.complaints.export-pdf');
    Route::get('laporan-tiket', [TicketController::class, 'technicianReport'])->name('technician-report.index');

    // ── FINANCE (sistem keuangan & laporan) ───────────────────────────────
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [\App\Http\Controllers\FinanceController::class, 'index'])->name('index');

        // Akun kas & bank
        Route::get('akun',                 [\App\Http\Controllers\FinanceController::class, 'accounts'])->name('accounts.index');
        Route::post('akun',                [\App\Http\Controllers\FinanceController::class, 'accountsStore'])->name('accounts.store');
        Route::put('akun/{account}',       [\App\Http\Controllers\FinanceController::class, 'accountsUpdate'])->name('accounts.update');
        Route::delete('akun/{account}',    [\App\Http\Controllers\FinanceController::class, 'accountsDestroy'])->name('accounts.destroy');

        // Kategori
        Route::get('kategori',               [\App\Http\Controllers\FinanceController::class, 'categories'])->name('categories.index');
        Route::post('kategori',              [\App\Http\Controllers\FinanceController::class, 'categoriesStore'])->name('categories.store');
        Route::put('kategori/{category}',    [\App\Http\Controllers\FinanceController::class, 'categoriesUpdate'])->name('categories.update');
        Route::delete('kategori/{category}', [\App\Http\Controllers\FinanceController::class, 'categoriesDestroy'])->name('categories.destroy');

        // Buku transaksi (pemasukan / pengeluaran / transfer)
        Route::get('transaksi',                     [\App\Http\Controllers\FinanceController::class, 'transactions'])->name('transactions.index');
        Route::get('transaksi/tambah',              [\App\Http\Controllers\FinanceController::class, 'transactionsCreate'])->name('transactions.create');
        Route::post('transaksi',                    [\App\Http\Controllers\FinanceController::class, 'transactionsStore'])->name('transactions.store');
        Route::get('transaksi/{transaction}/edit',  [\App\Http\Controllers\FinanceController::class, 'transactionsEdit'])->name('transactions.edit');
        Route::put('transaksi/{transaction}',       [\App\Http\Controllers\FinanceController::class, 'transactionsUpdate'])->name('transactions.update');
        Route::delete('transaksi/{transaction}',    [\App\Http\Controllers\FinanceController::class, 'transactionsDestroy'])->name('transactions.destroy');

        // Hutang / tagihan vendor (accounts payable). Aksi tulis berakhiran store/update/destroy
        // agar CheckMenuAccess mewajibkan finance.bills.index.edit.
        Route::get('hutang',                              [\App\Http\Controllers\FinanceBillController::class, 'index'])->name('bills.index');
        Route::get('hutang/tambah',                       [\App\Http\Controllers\FinanceBillController::class, 'create'])->name('bills.create');
        Route::post('hutang',                             [\App\Http\Controllers\FinanceBillController::class, 'store'])->name('bills.store');
        Route::get('hutang/{bill}',                       [\App\Http\Controllers\FinanceBillController::class, 'show'])->name('bills.show');
        Route::get('hutang/{bill}/edit',                  [\App\Http\Controllers\FinanceBillController::class, 'edit'])->name('bills.edit');
        Route::put('hutang/{bill}',                       [\App\Http\Controllers\FinanceBillController::class, 'update'])->name('bills.update');
        Route::patch('hutang/{bill}/void',                [\App\Http\Controllers\FinanceBillController::class, 'voidBill'])->name('bills.void.update');
        Route::post('hutang/{bill}/bayar',                [\App\Http\Controllers\FinanceBillController::class, 'pay'])->name('bills.payments.store');
        Route::delete('hutang/{bill}/bayar/{payment}',    [\App\Http\Controllers\FinanceBillController::class, 'cancelPayment'])->name('bills.payments.destroy');

        // Laporan keuangan
        Route::get('laporan/laba-rugi',   [\App\Http\Controllers\FinanceReportController::class, 'labaRugi'])->name('reports.laba-rugi');
        Route::get('laporan/arus-kas',    [\App\Http\Controllers\FinanceReportController::class, 'arusKas'])->name('reports.arus-kas');
        Route::get('laporan/pemasukan',   [\App\Http\Controllers\FinanceReportController::class, 'pemasukan'])->name('reports.pemasukan');
        Route::get('laporan/pengeluaran', [\App\Http\Controllers\FinanceReportController::class, 'pengeluaran'])->name('reports.pengeluaran');
        // Piutang & umur piutang, posisi keuangan
        Route::get('laporan/piutang',          [\App\Http\Controllers\FinancePiutangController::class, 'piutang'])->name('reports.piutang');
        Route::get('laporan/posisi-keuangan',  [\App\Http\Controllers\FinancePiutangController::class, 'posisi'])->name('reports.posisi');

        // Anggaran (budget pengeluaran per kategori per bulan)
        Route::get('anggaran',             [\App\Http\Controllers\FinanceBudgetController::class, 'index'])->name('budgets.index');
        Route::post('anggaran',            [\App\Http\Controllers\FinanceBudgetController::class, 'store'])->name('budgets.store');
        Route::post('anggaran/salin',      [\App\Http\Controllers\FinanceBudgetController::class, 'copy'])->name('budgets.copy');
        Route::put('anggaran/{category}',  [\App\Http\Controllers\FinanceBudgetController::class, 'update'])->name('budgets.update');

        // Biaya rutin (transaksi berulang bulanan)
        Route::get('biaya-rutin',                     [\App\Http\Controllers\FinanceRecurringController::class, 'index'])->name('recurrings.index');
        Route::post('biaya-rutin',                    [\App\Http\Controllers\FinanceRecurringController::class, 'store'])->name('recurrings.store');
        Route::put('biaya-rutin/{recurring}',         [\App\Http\Controllers\FinanceRecurringController::class, 'update'])->name('recurrings.update');
        Route::delete('biaya-rutin/{recurring}',      [\App\Http\Controllers\FinanceRecurringController::class, 'destroy'])->name('recurrings.destroy');
        Route::post('biaya-rutin/{recurring}/catat',  [\App\Http\Controllers\FinanceRecurringController::class, 'generate'])->name('recurrings.generate');

        // Pembayaran gaji (periode disetujui HR → bayar dari akun kas) & laporan gaji.
        // Aksi bayar berakhiran .update agar CheckMenuAccess mewajibkan finance.payroll.index.edit.
        Route::get('penggajian',                    [\App\Http\Controllers\FinancePayrollController::class, 'index'])->name('payroll.index');
        Route::post('penggajian/{period}/bayar',    [\App\Http\Controllers\FinancePayrollController::class, 'pay'])->name('payroll.pay.update');
        Route::get('penggajian/{period}/transfer',  [\App\Http\Controllers\FinancePayrollController::class, 'transfer'])->name('payroll.transfer');
        Route::get('laporan/gaji',                  [\App\Http\Controllers\FinancePayrollController::class, 'report'])->name('reports.gaji');

        // Akuntansi double-entry (kontrak v2 §9). Aksi tulis berakhiran store/update/destroy/create
        // agar CheckMenuAccess mewajibkan finance.accounting.{accounts|journals}.index.edit.
        Route::prefix('akuntansi')->name('accounting.')->group(function () {
            $acc = \App\Http\Controllers\AccountingController::class;
            Route::get('akun',                  [$acc, 'accounts'])->name('accounts.index');
            Route::post('akun',                 [$acc, 'accountsStore'])->name('accounts.store');
            Route::put('akun/{account}',        [$acc, 'accountsUpdate'])->name('accounts.update');
            Route::delete('akun/{account}',     [$acc, 'accountsDestroy'])->name('accounts.destroy');
            Route::get('jurnal',                [$acc, 'journals'])->name('journals.index');
            Route::get('jurnal/tambah',         [$acc, 'journalsCreate'])->name('journals.create');
            Route::post('jurnal',               [$acc, 'journalsStore'])->name('journals.store');
            Route::get('jurnal/{journal}',      [$acc, 'journalsShow'])->whereNumber('journal')->name('journals.show');
            Route::post('jurnal/{journal}/batal', [$acc, 'journalsVoid'])->whereNumber('journal')->name('journals.void.update');
            Route::get('buku-besar',            [$acc, 'ledger'])->name('ledger');
            Route::get('neraca-saldo',          [$acc, 'trialBalance'])->name('trial-balance');
            Route::get('neraca',                [$acc, 'balanceSheet'])->name('balance-sheet');
            Route::get('laba-rugi',             [$acc, 'incomeStatement'])->name('income-statement');
        });

        // Kasbon karyawan: cairkan (APPROVED → ACTIVE) & pelunasan manual. Aksi berakhiran .update
        // agar CheckMenuAccess mewajibkan finance.loans.index.edit.
        Route::get('kasbon',                    [\App\Http\Controllers\FinanceLoanController::class, 'index'])->name('loans.index');
        Route::post('kasbon/{loan}/cairkan',    [\App\Http\Controllers\FinanceLoanController::class, 'disburse'])->name('loans.disburse.update');
        Route::post('kasbon/{loan}/pelunasan',  [\App\Http\Controllers\FinanceLoanController::class, 'repay'])->name('loans.repay.update');
        Route::get('laporan/pph21',                 [\App\Http\Controllers\FinancePayrollReportController::class, 'pph21'])->name('reports.pph21');
        Route::get('laporan/bpjs',                  [\App\Http\Controllers\FinancePayrollReportController::class, 'bpjs'])->name('reports.bpjs');
    });

    // ── CCTV (mesin cctv via SSO; UI Blade, API mesin di /cctv-engine/api) ──
    // cctv.token tidak sepadan dgn permission menu → dicek manual di controller (punya salah satu permission cctv).
    Route::prefix('cctv')->name('cctv.')->group(function () {
        $cc = \App\Http\Controllers\CctvController::class;
        Route::get('/',                 [$cc, 'dashboard'])->name('dashboard');
        Route::get('token',             [$cc, 'token'])->name('token');
        Route::get('live',              [$cc, 'live'])->name('live.index');
        Route::get('kamera',            [$cc, 'cameras'])->name('cameras.index');
        Route::get('playback',          [$cc, 'playback'])->name('playback.index');
        Route::get('event',             [$cc, 'events'])->name('events.index');
        Route::get('pengaturan',        [$cc, 'settings'])->name('settings.index');
        Route::put('pengaturan',        [$cc, 'settingsUpdate'])->name('settings.update');
        Route::get('akses',             [\App\Http\Controllers\CctvAccessController::class, 'index'])->name('access.index');
        Route::put('akses/{user}',      [\App\Http\Controllers\CctvAccessController::class, 'update'])->name('access.update');
    });

    // ── ABSENSI (Pandawa HR: karyawan, absensi wajah + GPS, izin, shift) ──
    Route::prefix('absensi')->name('absensi.')->group(function () {
        $c = \App\Http\Controllers\AbsensiController::class;
        $d = \App\Http\Controllers\AbsensiDataController::class;

        Route::get('/',             [$c, 'index'])->name('index');
        Route::get('live',          [$c, 'live'])->name('live');
        Route::get('riwayat',       [$c, 'records'])->name('records.index');
        Route::get('riwayat/rekap', [$c, 'recap'])->name('records.recap');
        Route::get('monitoring',    [$c, 'monitoring'])->name('monitoring');

        // Karyawan
        Route::get('karyawan',                     [$d, 'employees'])->name('employees.index');
        Route::post('karyawan/bulk',               [$d, 'employeesBulkUpdate'])->name('employees.bulk.update');
        Route::put('karyawan/{employee}',          [$d, 'employeesUpdate'])->name('employees.update');
        Route::get('karyawan/{employee}/wajah',    [$d, 'faceEdit'])->name('employees.face.edit');
        Route::post('karyawan/{employee}/wajah',   [$d, 'faceStore'])->name('employees.face.store');
        Route::put('karyawan/{employee}/wajah',    [$d, 'faceUpdate'])->name('employees.face.update');
        Route::delete('karyawan/{employee}/wajah', [$d, 'faceDestroy'])->name('employees.face.destroy');

        // Data HR: profil bertab, kontrak, dokumen, saldo cuti, offboarding (docs/hr-finance-v2-contract.md §6–§7)
        $ed = \App\Http\Controllers\EmployeeDataController::class;
        $ob = \App\Http\Controllers\OffboardingController::class;
        $lb = \App\Http\Controllers\LeaveBalanceController::class;
        Route::get('karyawan/{employee}/profil',          [$ed, 'profile'])->name('employees.profile');
        Route::put('karyawan/{employee}/profil',          [$ed, 'profileUpdate'])->name('employees.profile.update');
        Route::get('karyawan/kontrak/{contract}/file',    [$ed, 'contractFile'])->name('employees.contract-file');
        Route::get('kontrak',                             [$ed, 'contracts'])->name('contracts.index');
        Route::post('karyawan/{employee}/kontrak',        [$ed, 'contractsStore'])->name('contracts.store');
        Route::put('kontrak/{contract}',                  [$ed, 'contractsUpdate'])->name('contracts.update');
        Route::delete('kontrak/{contract}',               [$ed, 'contractsDestroy'])->name('contracts.destroy');
        Route::post('karyawan/{employee}/dokumen',        [$ed, 'documentsStore'])->name('documents.store');
        Route::delete('dokumen/{document}',               [$ed, 'documentsDestroy'])->name('documents.destroy');
        Route::get('dokumen/{document}/unduh',            [$ed, 'documentsDownload'])->name('documents.download');
        Route::get('saldo-cuti',                          [$lb, 'index'])->name('leave-balances.index');
        Route::put('saldo-cuti/{employee}',               [$lb, 'update'])->name('leave-balances.update');
        Route::get('offboarding',                         [$ob, 'index'])->name('offboarding.index');
        Route::post('karyawan/{employee}/offboarding',    [$ob, 'store'])->name('offboarding.store');
        Route::get('offboarding/{offboarding}',           [$ob, 'show'])->name('offboarding.show');
        Route::put('offboarding/{offboarding}',           [$ob, 'update'])->name('offboarding.update');
        Route::post('offboarding/{offboarding}/selesai',  [$ob, 'complete'])->name('offboarding.complete.update');
        Route::post('offboarding/{offboarding}/batal',    [$ob, 'cancel'])->name('offboarding.cancel.update');

        // Izin / cuti
        Route::get('izin',                  [$c, 'leaves'])->name('leaves.index');
        Route::patch('izin/{leave}/review', [$c, 'leavesReviewUpdate'])->name('leaves.review.update');
        Route::post('izin/bulk',            [$c, 'leavesBulkUpdate'])->name('leaves.bulk.update');
        Route::get('izin/{leave}/lampiran', [$c, 'leavesFile'])->name('leaves.file');

        // HRIS: koreksi absensi, reimbursement, departemen & jabatan
        $h = \App\Http\Controllers\AbsensiHrController::class;
        Route::get('koreksi',                    [$h, 'corrections'])->name('corrections.index');
        Route::post('koreksi',                   [$h, 'correctionsStore'])->name('corrections.store');
        Route::post('koreksi/{correction}/review', [$h, 'correctionsReview'])->name('corrections.review');
        Route::get('koreksi/{correction}/lampiran', [$h, 'correctionsFile'])->name('corrections.file');
        Route::get('reimbursement',              [$h, 'reimbursements'])->name('reimbursements.index');
        Route::post('reimbursement/acc-massal',  [$h, 'reimbursementsBulkApprove'])->name('reimbursements.bulk-approve');
        Route::post('reimbursement/{reimbursement}/setujui', [$h, 'reimbursementsApprove'])->name('reimbursements.approve');
        Route::post('reimbursement/{reimbursement}/tolak',   [$h, 'reimbursementsReject'])->name('reimbursements.reject');
        Route::post('reimbursement/{reimbursement}/transfer', [$h, 'reimbursementsTransfer'])->name('reimbursements.transfer');
        Route::get('reimbursement/{reimbursement}/{kind}', [$h, 'reimbursementsFile'])->whereIn('kind', ['bukti', 'bukti-transfer'])->name('reimbursements.file');
        Route::get('organisasi',                 [$h, 'org'])->name('org.index');
        Route::post('organisasi/departemen',     [$h, 'departmentsStore'])->name('org.departments.store');
        Route::put('organisasi/departemen/{department}',    [$h, 'departmentsUpdate'])->name('org.departments.update');
        Route::delete('organisasi/departemen/{department}', [$h, 'departmentsDestroy'])->name('org.departments.destroy');
        Route::post('organisasi/jabatan',        [$h, 'positionsStore'])->name('org.positions.store');
        Route::put('organisasi/jabatan/{position}',    [$h, 'positionsUpdate'])->name('org.positions.update');
        Route::delete('organisasi/jabatan/{position}', [$h, 'positionsDestroy'])->name('org.positions.destroy');

        // Jadwal shift permanen (pola mingguan) + pengecualian tanggal
        $j = \App\Http\Controllers\AbsensiScheduleController::class;
        Route::get('jadwal',                       [$j, 'index'])->name('schedules.index');
        Route::post('jadwal/pola',                 [$j, 'patternsUpdate'])->name('schedules.patterns.update');
        Route::delete('jadwal/pola/{employee}',    [$j, 'patternsDestroy'])->name('schedules.patterns.destroy');
        Route::post('jadwal/tanggal',              [$j, 'datesStore'])->name('schedules.dates.store');
        Route::delete('jadwal/tanggal/{schedule}', [$j, 'datesDestroy'])->name('schedules.dates.destroy');

        // Shift & lokasi kantor
        Route::get('shift',                [$d, 'shifts'])->name('shifts.index');
        Route::post('shift',               [$d, 'shiftsStore'])->name('shifts.store');
        Route::put('shift/{shift}',        [$d, 'shiftsUpdate'])->name('shifts.update');
        Route::delete('shift/{shift}',     [$d, 'shiftsDestroy'])->name('shifts.destroy');
        Route::get('lokasi',               [$d, 'locations'])->name('locations.index');
        Route::post('lokasi',              [$d, 'locationsStore'])->name('locations.store');
        Route::put('lokasi/{location}',    [$d, 'locationsUpdate'])->name('locations.update');
        Route::delete('lokasi/{location}', [$d, 'locationsDestroy'])->name('locations.destroy');

        // Notifikasi, audit, pengaturan (+ backup/restore)
        Route::get('notifikasi',          [$c, 'notifications'])->name('notifications.index');
        Route::post('notifikasi/tes',     [$c, 'notificationsTestStore'])->name('notifications.test.store');
        Route::get('audit',               [$c, 'audit'])->name('audit.index');
        Route::get('pengaturan',          [$c, 'settings'])->name('settings.index');
        Route::put('pengaturan',          [$c, 'settingsUpdate'])->name('settings.update');
        Route::get('pengaturan/backup',   [$c, 'backupEdit'])->name('settings.backup.edit');
        Route::post('pengaturan/restore', [$c, 'restoreStore'])->name('settings.restore.store');

        // Penggajian: profil gaji karyawan + periode gaji (slip dihitung dari absensi)
        $g = \App\Http\Controllers\SalaryProfileController::class;
        $p = \App\Http\Controllers\PayrollController::class;
        Route::get('gaji-karyawan',                [$g, 'index'])->name('salaries.index');
        Route::put('gaji-karyawan/{employee}',     [$g, 'update'])->name('salaries.update');
        Route::get('penggajian',                   [$p, 'index'])->name('payroll.index');
        Route::post('penggajian',                  [$p, 'store'])->name('payroll.store');
        Route::get('penggajian/bukti-potong',      [$p, 'a1'])->name('payroll.a1');
        Route::get('penggajian/slip/{payslip}',    [$p, 'payslip'])->name('payroll.payslip.show');
        Route::put('penggajian/slip/{payslip}',    [$p, 'payslipUpdate'])->name('payroll.payslip.update');
        Route::get('penggajian/{period}',          [$p, 'show'])->name('payroll.show');
        Route::post('penggajian/{period}/hitung',  [$p, 'recalculate'])->name('payroll.recalculate.update');
        Route::post('penggajian/{period}/setujui', [$p, 'approve'])->name('payroll.approve.update');
        Route::post('penggajian/{period}/buka',    [$p, 'reopen'])->name('payroll.reopen.update');

        // Kasbon karyawan (HR): setujui / tolak pengajuan. Aksi .update → absensi.loans.index.edit.
        $k = \App\Http\Controllers\HrLoanController::class;
        Route::get('kasbon',                  [$k, 'index'])->name('loans.index');
        Route::get('kasbon/{loan}',           [$k, 'show'])->name('loans.show');
        Route::post('kasbon/{loan}/setujui',  [$k, 'approve'])->name('loans.approve.update');
        Route::post('kasbon/{loan}/tolak',    [$k, 'reject'])->name('loans.reject.update');

        // Komisi sales & teknisi: aturan + daftar komisi (dihitung CommissionService, masuk slip reguler)
        $k = \App\Http\Controllers\CommissionController::class;
        Route::get('komisi',                        [$k, 'index'])->name('commissions.index');
        Route::post('komisi/aturan',                [$k, 'ruleStore'])->name('commissions.rules.store');
        Route::put('komisi/aturan/{rule}',          [$k, 'ruleUpdate'])->name('commissions.rules.update');
        Route::delete('komisi/aturan/{rule}',       [$k, 'ruleDestroy'])->name('commissions.rules.destroy');
        Route::post('komisi/sinkron',               [$k, 'sync'])->name('commissions.sync.update');
        Route::post('komisi/{commission}/batal',    [$k, 'cancel'])->whereNumber('commission')->name('commissions.cancel.update');
    });

    // Setting Android (app mobile pelanggan)
    Route::get('android', [\App\Http\Controllers\CustomerAndroidController::class, 'index'])->name('customer-android.index');

    // Settings
    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::get('settings/syarat-ketentuan', [SettingController::class, 'terms'])->name('settings.terms');
    // Log Tracking (aktivitas + lokasi per user: admin/reseller/pelanggan) — gated permission tracking.index
    Route::get('tracking',        [\App\Http\Controllers\TrackingController::class, 'index'])->name('tracking.index');
    Route::get('tracking/{log}',  [\App\Http\Controllers\TrackingController::class, 'show'])->name('tracking.show');
    Route::get('settings/schedule',  [\App\Http\Controllers\ScheduleSettingController::class, 'index'])->name('settings.schedule');
    Route::post('settings/schedule', [\App\Http\Controllers\ScheduleSettingController::class, 'update'])->name('settings.schedule.update');
    Route::get('settings/import',             [\App\Http\Controllers\ImportController::class, 'index'])->name('settings.import');
    Route::get('settings/import/template/{type}', [\App\Http\Controllers\ImportController::class, 'downloadTemplate'])->name('settings.import.template');
    Route::get('settings/import/export/{type}',   [\App\Http\Controllers\ImportController::class, 'export'])->name('settings.import.export');
    Route::post('settings/import/{type}',     [\App\Http\Controllers\ImportController::class, 'import'])->name('settings.import.do');
    Route::post('settings', [SettingController::class, 'update'])->name('settings.update');
    // Pengaturan › Integrasi › MyAsistant (bot CS WhatsApp, /api/integrasi).
    Route::prefix('integrasi-myasistant')->name('integrasi-myasistant.')
        ->controller(\App\Http\Controllers\IntegrasiSettingController::class)->group(function () {
            Route::get('/',             'index')->name('index');
            Route::put('/',             'update')->name('update');
            Route::post('/rotate',      'rotate')->name('rotate');
            Route::delete('/verifikasi', 'destroyVerification')->name('verifikasi.destroy');
        });
    // Tema per-user (disimpan di users.admin_theme) — tak memengaruhi user lain.
    Route::post('settings/theme', [SettingController::class, 'updateTheme'])->name('settings.theme');
    Route::post('settings/logo', [SettingController::class, 'uploadLogo'])->name('settings.logo.upload');
    Route::post('settings/notif-sound',   [SettingController::class, 'uploadNotifSound'])->name('settings.notif-sound.upload');
    Route::delete('settings/notif-sound', [SettingController::class, 'deleteNotifSound'])->name('settings.notif-sound.delete');
    Route::delete('settings/logo', [SettingController::class, 'deleteLogo'])->name('settings.logo.delete');
    Route::post('settings/favicon', [SettingController::class, 'uploadFavicon'])->name('settings.favicon.upload');
    Route::delete('settings/favicon', [SettingController::class, 'deleteFavicon'])->name('settings.favicon.delete');
    Route::get('settings/invoice-template',          [SettingController::class, 'invoiceTemplate'])->name('settings.invoice-template');
    Route::post('settings/invoice-template',         [SettingController::class, 'updateInvoiceTemplate'])->name('settings.invoice-template.update');
    Route::get('settings/invoice-template/preview',  [SettingController::class, 'invoiceTemplatePreview'])->name('settings.invoice-template.preview');
    Route::get('settings/invoice-template/default',  [SettingController::class, 'invoiceTemplateDefault'])->name('settings.invoice-template.default');
    Route::post('settings/invoice-signature',   [SettingController::class, 'uploadInvoiceSignature'])->name('settings.invoice-signature.upload');
    Route::delete('settings/invoice-signature', [SettingController::class, 'deleteInvoiceSignature'])->name('settings.invoice-signature.delete');
    Route::post('settings/invoice-logo',     [SettingController::class, 'uploadInvoiceLogo'])->name('settings.invoice-logo.upload');
    Route::delete('settings/invoice-logo',   [SettingController::class, 'deleteInvoiceLogo'])->name('settings.invoice-logo.delete');
    Route::post('settings/invoice-stempel',        [SettingController::class, 'uploadInvoiceStempel'])->name('settings.invoice-stempel.upload');
    Route::delete('settings/invoice-stempel',      [SettingController::class, 'deleteInvoiceStempel'])->name('settings.invoice-stempel.delete');
    Route::post('settings/invoice-stempel-lunas',  [SettingController::class, 'uploadInvoiceStempelLunas'])->name('settings.invoice-stempel-lunas.upload');
    Route::delete('settings/invoice-stempel-lunas',[SettingController::class, 'deleteInvoiceStempelLunas'])->name('settings.invoice-stempel-lunas.delete');
    Route::post('settings/app-apk',   [SettingController::class, 'uploadAppApk'])->name('settings.app-apk.upload');
    Route::delete('settings/app-apk', [SettingController::class, 'deleteAppApk'])->name('settings.app-apk.delete');
    Route::post('settings/customer-app-apk',   [SettingController::class, 'uploadCustomerAppApk'])->name('settings.customer-app-apk.upload');
    Route::delete('settings/customer-app-apk', [SettingController::class, 'deleteCustomerAppApk'])->name('settings.customer-app-apk.delete');

    // Addons
    Route::get('settings/addons',                  [\App\Http\Controllers\AddonController::class, 'index'])->name('addons.index');
    Route::post('settings/addons',                 [\App\Http\Controllers\AddonController::class, 'store'])->name('addons.store');
    Route::put('settings/addons/{addon}',          [\App\Http\Controllers\AddonController::class, 'update'])->name('addons.update');
    Route::delete('settings/addons/{addon}',       [\App\Http\Controllers\AddonController::class, 'destroy'])->name('addons.destroy');
    Route::get('payment-gateway', [PaymentGatewayController::class, 'index'])->name('payment-gateway.index');
    Route::post('payment-gateway', [PaymentGatewayController::class, 'update'])->name('payment-gateway.update');
    Route::get('payment-gateway/test-snap', [PaymentGatewayController::class, 'testSnap'])->name('payment-gateway.test-snap');

    // Qiscus Omnichannel
    Route::get('qiscus', [\App\Http\Controllers\QiscusController::class, 'index'])->name('qiscus.index');
    Route::post('qiscus/gateway', [\App\Http\Controllers\QiscusController::class, 'saveGateway'])->name('qiscus.save-gateway');
    Route::post('qiscus/templates', [\App\Http\Controllers\QiscusController::class, 'saveTemplates'])->name('qiscus.save-templates');
    Route::post('qiscus/test', [\App\Http\Controllers\QiscusController::class, 'test'])->name('qiscus.test');
    Route::get('settings/zones', [SettingController::class, 'zones'])->name('settings.zones');
    Route::get('settings/zones/create', [SettingController::class, 'createZone'])->name('settings.zones.create');
    Route::post('settings/zones', [SettingController::class, 'storeZone'])->name('settings.zones.store');
    Route::get('settings/zones/template', [SettingController::class, 'templateZone'])->name('settings.zones.template');
    Route::post('settings/zones/import', [SettingController::class, 'importZone'])->name('settings.zones.import');
    Route::post('settings/zones/bulk-action', [SettingController::class, 'bulkActionZone'])->name('settings.zones.bulk-action');
    Route::get('settings/zones/{zone}/edit', [SettingController::class, 'editZone'])->name('settings.zones.edit');
    Route::put('settings/zones/{zone}', [SettingController::class, 'updateZone'])->name('settings.zones.update');
    Route::delete('settings/zones/{zone}', [SettingController::class, 'deleteZone'])->name('settings.zones.delete');

    // Infra Update Requests
    Route::get('infra-requests',                                [InfraUpdateRequestController::class, 'index'])->name('infra-requests.index');
    Route::get('infra-requests/{infraRequest}',                 [InfraUpdateRequestController::class, 'show'])->name('infra-requests.show');
    Route::post('infra-requests/{infraRequest}/approve',        [InfraUpdateRequestController::class, 'approve'])->name('infra-requests.approve');
    Route::post('infra-requests/{infraRequest}/reject',         [InfraUpdateRequestController::class, 'reject'])->name('infra-requests.reject');
    Route::delete('infra-requests/{infraRequest}',              [InfraUpdateRequestController::class, 'destroy'])->name('infra-requests.destroy');

    // Network Map (ODC / ODP)
    Route::get('network-map',                  [NetworkMapController::class, 'index'])->name('network-map.index');
    Route::get('network-map/data',             [NetworkMapController::class, 'getData'])->name('network-map.data');
    Route::get('network-map/coverage-check',   [NetworkMapController::class, 'coverageCheck'])->name('network-map.coverage-check');
    Route::get('network-map/customer-info/{id}', [NetworkMapController::class, 'customerInfo'])->whereNumber('id')->name('network-map.customer-info');
    Route::post('network-map/assign',          [NetworkMapController::class, 'assign'])->name('network-map.assign');
    Route::post('network-map/update-position',  [NetworkMapController::class, 'updatePosition'])->name('network-map.update-position');
    Route::post('network-map/connect-topology', [NetworkMapController::class, 'connectTopology'])->name('network-map.connect-topology');
    Route::post('network-map/photo',              [NetworkMapController::class, 'uploadPhoto'])->name('network-map.photo');
    Route::post('network-map/joint-boxes',        [NetworkMapController::class, 'jointBoxStore'])->name('network-map.joint-boxes.store');
    Route::delete('network-map/joint-boxes/{id}', [NetworkMapController::class, 'jointBoxDelete'])->name('network-map.joint-boxes.delete');
    Route::post('network-map/fiber-links',        [NetworkMapController::class, 'fiberLinkStore'])->name('network-map.fiber-links.store');
    Route::patch('network-map/fiber-links/{id}',  [NetworkMapController::class, 'fiberLinkUpdate'])->name('network-map.fiber-links.update');
    Route::post('network-map/fiber-links/{id}/add-point', [NetworkMapController::class, 'fiberLinkAddPoint'])->name('network-map.fiber-links.add-point');
    Route::delete('network-map/fiber-links/{id}', [NetworkMapController::class, 'fiberLinkDelete'])->name('network-map.fiber-links.delete');
    Route::get('network-map/kml-pins',          [NetworkMapController::class, 'kmlPins'])->name('network-map.kml-pins');
    Route::post('network-map/kml-import',       [NetworkMapController::class, 'kmlImport'])->name('network-map.kml-import');
    Route::delete('network-map/kml-layer/{layer}', [NetworkMapController::class, 'kmlDeleteLayer'])->name('network-map.kml-delete-layer');
    Route::post('odcs/import', [OdcController::class, 'import'])->name('odcs.import');
    Route::post('odcs/bulk-action', [OdcController::class, 'bulkAction'])->name('odcs.bulk-action');
    Route::resource('odcs', OdcController::class)->only(['index','store','update','destroy']);
    Route::post('odps/import', [OdpController::class, 'import'])->name('odps.import');
    Route::post('odps/bulk-action', [OdpController::class, 'bulkAction'])->name('odps.bulk-action');
    Route::resource('odps', OdpController::class)->only(['index','store','update','destroy']);

    // POP & Router
    Route::resource('pops', PopController::class)->only(['index','store','update','destroy']);
    Route::resource('network-routers', NetworkRouterController::class)->only(['index','store','update','destroy']);

    // PPPoE Profiles
    Route::post('pppoe-profiles/bulk-action', [PppoeProfileController::class, 'bulkAction'])->name('pppoe-profiles.bulk-action');
    Route::get('pppoe-profiles', [PppoeProfileController::class, 'index'])->name('pppoe-profiles.index');
    Route::post('pppoe-profiles', [PppoeProfileController::class, 'store'])->name('pppoe-profiles.store');
    Route::post('pppoe-profiles/sync-all', [PppoeProfileController::class, 'syncAll'])->name('pppoe-profiles.sync-all');
    Route::get('pppoe-profiles/template', [PppoeProfileController::class, 'template'])->name('pppoe-profiles.template');
    Route::post('pppoe-profiles/import', [PppoeProfileController::class, 'import'])->name('pppoe-profiles.import');
    Route::put('pppoe-profiles/{pppoeProfile}', [PppoeProfileController::class, 'update'])->name('pppoe-profiles.update');
    Route::post('pppoe-profiles/{pppoeProfile}/toggle', [PppoeProfileController::class, 'toggle'])->name('pppoe-profiles.toggle');
    Route::delete('pppoe-profiles/{pppoeProfile}', [PppoeProfileController::class, 'destroy'])->name('pppoe-profiles.destroy');

    // IP Pools
    Route::post('ip-pools/bulk-action', [IpPoolController::class, 'bulkAction'])->name('ip-pools.bulk-action');
    Route::get('ip-pools', [IpPoolController::class, 'index'])->name('ip-pools.index');
    Route::post('ip-pools', [IpPoolController::class, 'store'])->name('ip-pools.store');
    Route::post('ip-pools/sync-all', [IpPoolController::class, 'syncAll'])->name('ip-pools.sync-all');
    Route::get('ip-pools/template', [IpPoolController::class, 'template'])->name('ip-pools.template');
    Route::post('ip-pools/import', [IpPoolController::class, 'import'])->name('ip-pools.import');
    Route::put('ip-pools/{ipPool}', [IpPoolController::class, 'update'])->name('ip-pools.update');
    Route::delete('ip-pools/{ipPool}', [IpPoolController::class, 'destroy'])->name('ip-pools.destroy');

// RADIUS (integrasi daloRADIUS / FreeRADIUS)
    Route::get('radius',              [\App\Http\Controllers\RadiusController::class, 'index'])->name('radius.index');
    Route::post('radius/config',      [\App\Http\Controllers\RadiusController::class, 'saveConfig'])->name('radius.config');
    Route::post('radius/test',        [\App\Http\Controllers\RadiusController::class, 'testConnection'])->name('radius.test');
    Route::get('radius/online',       [\App\Http\Controllers\RadiusController::class, 'online'])->name('radius.online');
    Route::post('radius/migrate',     [\App\Http\Controllers\RadiusController::class, 'migrate'])->name('radius.migrate');
    // Profile (group)
    Route::get('radius/profiles',        [\App\Http\Controllers\RadiusController::class, 'profiles'])->name('radius.profiles.index');
    Route::post('radius/profiles',       [\App\Http\Controllers\RadiusController::class, 'saveProfile'])->name('radius.profiles.save');
    Route::delete('radius/profiles',     [\App\Http\Controllers\RadiusController::class, 'deleteProfile'])->name('radius.profiles.delete');
    Route::post('radius/profiles/bulk-delete', [\App\Http\Controllers\RadiusController::class, 'bulkDeleteProfiles'])->name('radius.profiles.bulk-delete');
    // Secret / User
    Route::get('radius/users',           [\App\Http\Controllers\RadiusController::class, 'users'])->name('radius.users.index');
    Route::post('radius/users',          [\App\Http\Controllers\RadiusController::class, 'saveUser'])->name('radius.users.save');
    Route::delete('radius/users',        [\App\Http\Controllers\RadiusController::class, 'deleteUser'])->name('radius.users.delete');
    Route::post('radius/users/bulk-delete', [\App\Http\Controllers\RadiusController::class, 'bulkDeleteUsers'])->name('radius.users.bulk-delete');
    Route::post('radius/users/dedupe',   [\App\Http\Controllers\RadiusController::class, 'dedupeSecrets'])->name('radius.users.dedupe');
    Route::post('radius/users/sync',     [\App\Http\Controllers\RadiusController::class, 'syncCustomers'])->name('radius.users.sync');
    // NAS (router)
    Route::get('radius/nas',             [\App\Http\Controllers\RadiusController::class, 'nas'])->name('radius.nas.index');
    Route::post('radius/nas',            [\App\Http\Controllers\RadiusController::class, 'saveNas'])->name('radius.nas.save');
    Route::delete('radius/nas',          [\App\Http\Controllers\RadiusController::class, 'deleteNas'])->name('radius.nas.delete');
    Route::post('radius/nas/bulk-delete', [\App\Http\Controllers\RadiusController::class, 'bulkDeleteNas'])->name('radius.nas.bulk-delete');
    // IP Pool
    Route::get('radius/packages',        [\App\Http\Controllers\RadiusController::class, 'packages'])->name('radius.packages.index');
    Route::post('radius/packages',       [\App\Http\Controllers\RadiusController::class, 'savePackage'])->name('radius.packages.save');
    Route::delete('radius/packages',     [\App\Http\Controllers\RadiusController::class, 'deletePackage'])->name('radius.packages.delete');

    Route::get('radius/pools',           [\App\Http\Controllers\RadiusController::class, 'pools'])->name('radius.pools.index');
    Route::post('radius/pools',          [\App\Http\Controllers\RadiusController::class, 'savePool'])->name('radius.pools.save');
    Route::delete('radius/pools',        [\App\Http\Controllers\RadiusController::class, 'deletePool'])->name('radius.pools.delete');
    Route::post('radius/pools/bulk-delete', [\App\Http\Controllers\RadiusController::class, 'bulkDeletePools'])->name('radius.pools.bulk-delete');

// Inventory
    Route::get('inventory/search',                         [InventoryController::class, 'search'])->name('inventory.search');
    Route::get('inventory/technician-stock-json',          [InventoryController::class, 'technicianStockJson'])->name('inventory.technician-stock-json');
    Route::get('inventory/{inventory}/available-sns',      [InventoryController::class, 'availableSns'])->name('inventory.available-sns');
    Route::post('inventory/assign-to-customer',            [InventoryController::class, 'assignToCustomer'])->name('inventory.assign-to-customer');
    Route::get('inventory/customer/{customer}/items',      [InventoryController::class, 'customerItems'])->name('inventory.customer-items');
    Route::post('inventory/{inventory}/adjust-stock',      [InventoryController::class, 'adjustStock'])->name('inventory.adjust-stock');
    Route::get('inventory/damaged',                        [InventoryController::class, 'damaged'])->name('inventory.damaged');
    Route::get('inventory/checks',                         [InventoryController::class, 'checks'])->name('inventory.checks');
    Route::get('inventory/laporan',                        [InventoryController::class, 'report'])->name('inventory.report');
    Route::get('inventory/laporan/export',                 [InventoryController::class, 'reportExport'])->name('inventory.report.export');
    Route::post('inventory/transactions/{transaction}/return-to-stock', [InventoryController::class, 'returnToStock'])->name('inventory.return-to-stock');
    Route::post('inventory/transactions/{transaction}/mark-damaged',    [InventoryController::class, 'markDamaged'])->name('inventory.mark-damaged');
    Route::post('inventory/transactions/{transaction}/mark-check',      [InventoryController::class, 'markCheck'])->name('inventory.mark-check');
    Route::put('inventory/{inventory}/sn',                 [InventoryController::class, 'updateSn'])->name('inventory.sn.update');
    Route::delete('inventory/{inventory}/sn/bulk',         [InventoryController::class, 'bulkDeleteSn'])->name('inventory.sn.bulk-delete');
    Route::delete('inventory/{inventory}/sn',              [InventoryController::class, 'deleteSn'])->name('inventory.sn.delete');
    // Bulk delete + Riwayat Perpindahan — DAFTAR SEBELUM resource agar tak ketangkap wildcard {inventory}.
    Route::post('inventory/bulk-destroy',                  [InventoryController::class, 'bulkDestroy'])->name('inventory.bulk-destroy');
    Route::get('inventory/perpindahan',                   [InventoryController::class, 'movements'])->name('inventory.movements');
    // Permintaan Teknisi (ItemRequest) & Stok Teknisi (UserItemHolding) — admin view + hapus.
    Route::get('inventory/permintaan-teknisi',                      [InventoryController::class, 'technicianRequests'])->name('inventory.teknisi-requests');
    Route::post('inventory/permintaan-teknisi/bulk-delete',        [InventoryController::class, 'technicianRequestsBulkDestroy'])->name('inventory.teknisi-requests.bulk-delete');
    Route::delete('inventory/permintaan-teknisi/{itemRequest}',    [InventoryController::class, 'technicianRequestDestroy'])->name('inventory.teknisi-requests.destroy');
    Route::get('inventory/stok-teknisi',                           [InventoryController::class, 'technicianStock'])->name('inventory.teknisi-stock');
    // Penyerahan barang ke teknisi (serah terima)
    Route::get('inventory/penyerahan',                             [InventoryController::class, 'technicianHandover'])->name('inventory.teknisi-handover');
    Route::post('inventory/penyerahan',                            [InventoryController::class, 'technicianHandoverStore'])->name('inventory.teknisi-handover.store');
    Route::resource('inventory', InventoryController::class);
    Route::post('inventory-categories/bulk-action', [InventoryCategoryController::class, 'bulkAction'])->name('inventory-categories.bulk-action');
    Route::post('inventory-categories/{id}/delete', [InventoryCategoryController::class, 'destroy'])->name('inventory-categories.destroy');
    Route::resource('inventory-categories', InventoryCategoryController::class)->only(['index','store','update']);
    Route::post('inventory-units/bulk-action', [InventoryUnitController::class, 'bulkAction'])->name('inventory-units.bulk-action');
    Route::resource('inventory-units', InventoryUnitController::class)->only(['index','store','update','destroy']);

    // VLANs
    Route::post('vlans/bulk-action', [VlanController::class, 'bulkAction'])->name('vlans.bulk-action');
    Route::resource('vlans', VlanController::class)->only(['index', 'store', 'update', 'destroy']);

    // Profile route dipindah ke group "auth" global (di atas) supaya bisa diakses oleh role apapun (admin/teknisi/gudang).

    // Users
    Route::post('users/bulk-action', [UserController::class, 'bulkAction'])->name('users.bulk-action');
    Route::post('users/{user}/impersonate', [UserController::class, 'impersonate'])->name('users.impersonate');
    Route::post('developer/impersonation/leave', [UserController::class, 'leaveImpersonation'])->name('developer.impersonation.leave');
    Route::get('users/{user}/access',  [UserController::class, 'accessEdit'])->name('users.access');
    Route::put('users/{user}/access',  [UserController::class, 'accessUpdate'])->name('users.access.update');
    Route::post('users/{user}/reset-lock-pin', [UserController::class, 'resetLockPin'])->name('users.reset-lock-pin');
    Route::post('users/{user}/set-lock-pin',   [UserController::class, 'setLockPin'])->name('users.set-lock-pin');
    Route::resource('users', UserController::class);
    Route::post('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');

    // Roles
    Route::post('roles/bulk-action', [RoleController::class, 'bulkAction'])->name('roles.bulk-action');
    Route::post('developer/role-context', [RoleController::class, 'switchContext'])->name('developer.role-context.store');
    Route::delete('developer/role-context', [RoleController::class, 'clearContext'])->name('developer.role-context.destroy');

    // Switch perusahaan A/B (admin ditunjuk) — gate server-side di controller.
    Route::post('company/switch', [\App\Http\Controllers\CompanySwitchController::class, 'switch'])->name('company.switch');
    Route::resource('roles', RoleController::class)->except(['show', 'create']);

    // Sales — alias admin (tanpa prefix 'teknisi.') untuk menu AKUN > Sales.
    // Controller method shared dengan teknisi; isolasi sidebar dilakukan oleh isAdminContext() di controller.
    Route::get('sales/request-pelanggan',           [\App\Http\Controllers\TeknisiPortalController::class, 'salesRequests'])->name('sales.requests.index');
    Route::get('sales/request-pelanggan/buat',      [\App\Http\Controllers\TeknisiPortalController::class, 'salesRequestCreate'])->name('sales.requests.create');
    Route::post('sales/request-pelanggan',          [\App\Http\Controllers\TeknisiPortalController::class, 'salesRequestStore'])->name('sales.requests.store');
    Route::get('sales/request-pelanggan/{request}', [\App\Http\Controllers\TeknisiPortalController::class, 'salesRequestShow'])->name('sales.requests.show');
    Route::patch('roles/{role}/rename',     [RoleController::class, 'rename'])->name('roles.rename');
    Route::post('roles/{role}/set-portal',  [RoleController::class, 'setPortal'])->name('roles.set-portal');
    Route::post('roles/{role}/hide-nominal', [RoleController::class, 'setHideNominal'])->name('roles.hide-nominal');

    // Landing Page admin
    Route::prefix('lp')->name('lp.')->group(function () {
        Route::get('settings',                     [LandingPageController::class, 'settings'])->name('settings');
        Route::post('settings',                    [LandingPageController::class, 'saveSettings'])->name('settings.save');
        Route::get('blog',                         [LandingPageController::class, 'blogIndex'])->name('blog.index');
        Route::get('blog/create',                  [LandingPageController::class, 'blogCreate'])->name('blog.create');
        Route::post('blog',                        [LandingPageController::class, 'blogStore'])->name('blog.store');
        Route::get('blog/{blog}/edit',             [LandingPageController::class, 'blogEdit'])->name('blog.edit');
        Route::put('blog/{blog}',                  [LandingPageController::class, 'blogUpdate'])->name('blog.update');
        Route::delete('blog/{blog}',               [LandingPageController::class, 'blogDestroy'])->name('blog.destroy');
        Route::get('clients',                      [LandingPageController::class, 'clients'])->name('clients');
        Route::post('clients',                     [LandingPageController::class, 'clientStore'])->name('clients.store');
        Route::put('clients/{client}',             [LandingPageController::class, 'clientUpdate'])->name('clients.update');
        Route::delete('clients/{client}',          [LandingPageController::class, 'clientDestroy'])->name('clients.destroy');
        Route::get('testimonials',                 [LandingPageController::class, 'testimonials'])->name('testimonials');
        Route::post('testimonials',                [LandingPageController::class, 'testimonialStore'])->name('testimonials.store');
        Route::put('testimonials/{testimonial}',   [LandingPageController::class, 'testimonialUpdate'])->name('testimonials.update');
        Route::delete('testimonials/{testimonial}',[LandingPageController::class, 'testimonialDestroy'])->name('testimonials.destroy');

        // Sharelink — kumpulan tombol "linktree-style"
        Route::get('sharelink',                    [\App\Http\Controllers\ShareLinkController::class, 'index'])->name('sharelink.index');
        Route::post('sharelink',                   [\App\Http\Controllers\ShareLinkController::class, 'store'])->name('sharelink.store');
        Route::put('sharelink/{shareLink}',        [\App\Http\Controllers\ShareLinkController::class, 'update'])->name('sharelink.update');
        Route::delete('sharelink/{shareLink}',     [\App\Http\Controllers\ShareLinkController::class, 'destroy'])->name('sharelink.destroy');
        Route::post('sharelink/reorder',           [\App\Http\Controllers\ShareLinkController::class, 'reorder'])->name('sharelink.reorder');
        Route::post('sharelink/settings',          [\App\Http\Controllers\ShareLinkController::class, 'updateSettings'])->name('sharelink.settings');
    });

    // Backup & Update — hanya super-admin / Developer
    Route::middleware(['role:Developer|super-admin|superadmin'])->group(function () {
        Route::get('backup', [\App\Http\Controllers\BackupController::class, 'index'])->name('backup.index');
        Route::get('backup/download', [\App\Http\Controllers\BackupController::class, 'download'])->name('backup.download');

        Route::get('update', [UpdateController::class, 'index'])->name('update.index');
        Route::get('update/flowchart', [UpdateController::class, 'flowchart'])->name('update.flowchart');
        Route::post('update/license-code', [UpdateController::class, 'saveLicenseCode'])->name('update.license-code');
        Route::post('update/settings', [UpdateController::class, 'saveSettings'])->name('update.settings');
        Route::get('update/check', [UpdateController::class, 'check'])->name('update.check');
        Route::post('update/apply', [UpdateController::class, 'update'])->name('update.apply');
        Route::get('update/progress', [UpdateController::class, 'progress'])->name('update.progress');

        // Monitor alur sistem realtime (visualisasi jaring dinamis) — Developer only
        Route::get('monitor',        [\App\Http\Controllers\MonitorController::class, 'index'])->name('monitor.index');
        Route::get('monitor/events', [\App\Http\Controllers\MonitorController::class, 'events'])->name('monitor.events');
        Route::post('monitor/noc-push', [\App\Http\Controllers\MonitorController::class, 'saveNocPush'])->name('monitor.noc-push');
        // "Open Office" — obrolan otonom antar pekerja (AI 9Router), membumi ke event nyata.
        Route::post('monitor/office-chat', [\App\Http\Controllers\MonitorController::class, 'officeChat'])->name('monitor.office-chat');
        Route::post('monitor/office-command', [\App\Http\Controllers\MonitorController::class, 'officeCommand'])->name('monitor.office-command');
        // Laporan gangguan: pelanggan paling sering offline (dari RADIUS radacct) + stabilitas.
        Route::get('monitor/gangguan', [\App\Http\Controllers\MonitorController::class, 'gangguanReport'])->name('monitor.gangguan');

        // Audit log sistem — Developer only
        Route::get('logs',           [\App\Http\Controllers\LogController::class, 'index'])->name('logs.index');
        Route::get('logs/{log}',     [\App\Http\Controllers\LogController::class, 'show'])->name('logs.show');
        Route::post('logs/purge',    [\App\Http\Controllers\LogController::class, 'purge'])->name('logs.purge');
    });
});

// Terima koordinat GPS browser untuk Log Tracking (pelaku di-resolve dari Auth/session pelanggan).
Route::post('track/geo', [\App\Http\Controllers\TrackingController::class, 'recordGeo'])
    ->middleware('throttle:30,1')->name('track.geo');

// Halaman isolir publik (tanpa login)
// Publik (dibuka dari redirect isolir) — throttle cegah enumerasi ID pelanggan.
Route::get('isolir/{customerId?}', [\App\Http\Controllers\IsolasiController::class, 'index'])
    ->middleware('throttle:isolir-page')->name('isolasi.index');

// Public invoice (no auth required)
Route::get('inv/{token}', [\App\Http\Controllers\PublicInvoiceController::class, 'show'])->name('invoices.public');
Route::get('inv/{token}/pay', [\App\Http\Controllers\PublicInvoiceController::class, 'pay'])->name('invoices.public.pay');
Route::post('inv/{token}/pay-doku', [\App\Http\Controllers\PublicInvoiceController::class, 'payWithDoku'])->name('invoices.public.pay-doku');
Route::post('inv/{token}/pay-snap', [\App\Http\Controllers\PublicInvoiceController::class, 'paySnap'])->name('invoices.public.pay-snap');
Route::get('inv/{token}/doku-callback', [\App\Http\Controllers\PublicInvoiceController::class, 'dokuCallback'])->name('invoices.public.doku-callback');
Route::get('inv/{token}/download', [\App\Http\Controllers\PublicInvoiceController::class, 'download'])->name('invoices.public.download');

// Payment gateway webhooks (no auth)
require __DIR__.'/features/csat.php';
require __DIR__.'/features/wallet.php';
require __DIR__.'/features/upgrade.php';
require __DIR__.'/features/promo.php';
require __DIR__.'/features/boost_portal.php'; // SPEED BOOST: portal pelanggan
require __DIR__.'/features/boost_admin.php';  // SPEED BOOST: admin (produk, daftar, beri/hentikan)
require __DIR__.'/features/signup.php';       // PENDAFTARAN ONLINE: /daftar publik + lacak status + admin
require __DIR__.'/features/contract.php';     // KONTRAK DIGITAL: tanda tangan pelanggan + admin
require __DIR__.'/features/field_integration.php'; // INTEGRASI LAPANGAN: kontrak di portal teknisi + aksi modul aplikasi staf
require __DIR__.'/features/network_status.php';  // STATUS LIVE PETA JARINGAN: online/offline massal + ODP suspect + insiden
require __DIR__.'/features/quality.php';         // KUALITAS KONEKSI: peringatan flapping + skor pelanggan (MONITORING)
require __DIR__.'/features/owner_report.php';    // LAPORAN OWNER OTOMATIS: ringkasan mingguan/bulanan PDF → WA/email owner
require __DIR__.'/features/app_chat_admin.php';  // CHAT APLIKASI & MYASSISTANT: pengaturan (di bawah CS Online)
require __DIR__.'/features/customer_groups.php'; // AKUN INDUK: tagihan gabungan corporate / multi-lokasi
require __DIR__.'/features/tax_reports.php';     // LAPORAN PAJAK & REGULASI: PPN keluaran, CSV e-Faktur, BHP/USO
require __DIR__.'/features/prepaid.php';         // PAKET PRABAYAR: masa aktif dari saldo (admin + portal pelanggan)
require __DIR__.'/features/device_portal.php';   // PERANGKAT: tombol Segarkan perangkat tersambung (portal)
require __DIR__.'/features/dispatch.php';        // SMART DISPATCH: saran teknisi + status Berangkat/Tiba (portal teknisi)
require __DIR__.'/features/low_stock.php';       // STOK MENIPIS: peringatan stok minimum + draft pembelian (Inventaris)
require __DIR__.'/features/ipam.php';            // IPAM: pemakaian IP Pool, IP statis, konflik (baca-saja)
require __DIR__.'/features/capacity.php';        // KAPASITAS JARINGAN: port ODP/ODC + permintaan belum tercover
require __DIR__.'/features/integration_health.php'; // KESEHATAN INTEGRASI: cek harian payment/WA/RADIUS/MikroTik/OLT/GenieACS
require __DIR__.'/features/bank_mutation.php';   // MUTASI BANK OTOMATIS: kode unik transfer + webhook mutasi + antrian tinjau
require __DIR__.'/features/collector.php';       // KOLEKTOR LAPANGAN: tagih tunai + setoran kolektor (admin + kolektor)
require __DIR__.'/features/maintenance.php';     // PERAWATAN BERKALA ASET: rencana, tugas, checklist foto (admin + portal teknisi)
require __DIR__.'/features/audit.php';           // AUDIT & ANTI-KECURANGAN: temuan otomatis (diskon, pembatalan, tunai, setoran, invoice, paket, referensi ganda)
require __DIR__.'/features/investor.php';        // BAGI HASIL INVESTOR: kontrak area, laporan bulanan draft→setujui→bayar + link investor tanpa login
require __DIR__.'/features/profit.php';          // LABA PER POP/AREA: laba-rugi bulanan per POP/ODC/Area/Regional + item biaya + ekspor CSV
require __DIR__.'/features/loyalty.php';         // POIN LOYALITAS: aturan, hadiah, ledger (admin) + tukar poin (portal)
require __DIR__.'/features/fup.php';             // FUP & NIGHT BOOST: kuota per paket, throttle, kecepatan malam, top-up kuota (admin + portal)
require __DIR__.'/features/approval.php';        // PERSETUJUAN BERJENJANG: kotak masuk setujui/tolak, riwayat, pengaturan + Permintaan Saya
require __DIR__.'/features/booking_public.php';  // BOOKING JADWAL PEMASANGAN (pelanggan): slot di /daftar, /jadwal-pasang/{token} lihat/ubah/batal + template WA
require __DIR__.'/features/booking.php';         // BOOKING JADWAL PEMASANGAN (admin): kalender, slot mingguan, tanggal tutup + portal teknisi
require __DIR__.'/features/poles.php';           // SEWA TIANG & IZIN JARINGAN: registri tiang + peta + impor CSV, kontrak sewa + pembayaran, izin (admin + portal teknisi)
require __DIR__.'/features/traffic_dashboard.php'; // MONITORING TRAFIK UPLINK (dashboard): ringkasan uplink, grafik, per POP, saran upgrade, ekspor
require __DIR__.'/features/traffic.php';           // MONITORING TRAFIK UPLINK (setup): pengaturan + daftar interface uplink (baca interface via API MikroTik)
require __DIR__.'/features/geo_insight.php';     // PETA SEBARAN & HEATMAP: sel grid teragregasi + per area + ekspor (baca-saja)
require __DIR__.'/features/sla.php';             // SLA TIKET & ESKALASI: papan SLA, kebijakan, laporan kepatuhan + ekspor, pengaturan
require __DIR__.'/features/backup_auto.php';     // BACKUP OTOMATIS & OFFSITE: jadwal, retensi, enkripsi, S3/SFTP, riwayat, unduh, uji restore
require __DIR__.'/features/security.php';        // KEAMANAN LOGIN: verifikasi 2FA saat login, Profil → Keamanan Akun, admin Keamanan Login + Riwayat Login
require __DIR__.'/features/fixed_assets.php';    // ASET TETAP & PENYUSUTAN: register aset, jadwal penyusutan, pelepasan, laporan + ekspor, jurnal opsional
require __DIR__.'/features/partner_api_admin.php'; // WEBHOOK & API KEY MITRA: admin /integrasi-mitra (kunci, webhook, log, pengaturan) + dokumentasi publik
require __DIR__.'/features/sales_target.php';    // TARGET SALES & PAPAN PERINGKAT: target bulanan sales/area, capaian, funnel lead, ekspor (admin) + Target Saya (portal sales)
require __DIR__.'/features/device_retrieval.php'; // PENARIKAN PERANGKAT PELANGGAN BERHENTI: tugas tarik + hasil per perangkat (admin /penarikan-perangkat + portal teknisi)
require __DIR__.'/features/branch_admin.php';    // MULTI CABANG — ADMIN: /cabang (cabang + profil, pengguna, pemetaan zona/regional, sinkron, pengaturan) + pemilih cabang header
require __DIR__.'/features/branch_notify.php';   // MULTI CABANG — OPERASIONAL: tujuan notifikasi WA per cabang + pengaturan teknisi cabang (section di /cabang)
require __DIR__.'/features/branch_report.php';   // LAPORAN PER CABANG: ringkasan per cabang, tren 12 bulan, drill-down per area + ekspor (baca-saja)
require __DIR__.'/features/iot_rules.php';       // MODUL PERANGKAT IoT — ATURAN & PERINGATAN: /iot/aturan (CRUD) + /iot/peringatan (daftar, tangani, ekspor) — sebelum iot.php (rute /iot/{...})
require __DIR__.'/features/iot_energy.php';      // MODUL PERANGKAT IoT — ENERGI & BIAYA LISTRIK PER POP: /iot/energi (laporan, tren, tarif, ekspor, posting Laba) — sebelum iot.php
require __DIR__.'/features/iot.php';          // MODUL PERANGKAT IoT: dasbor, akun integrasi, perangkat, grafik, perintah, pengaturan (/iot)
Route::prefix('webhook')->group(function () {
    Route::post('midtrans', [\App\Http\Controllers\Webhook\MidtransController::class, 'handle'])->name('webhook.midtrans');
    Route::post('xendit', [\App\Http\Controllers\Webhook\XenditController::class, 'handle'])->name('webhook.xendit');
    Route::post('doku', [\App\Http\Controllers\Webhook\DokuController::class, 'handle'])->name('webhook.doku');
    Route::get('doku/health', [\App\Http\Controllers\Webhook\DokuController::class, 'health'])->name('webhook.doku.health');

    // WhatsApp Business Cloud API webhook (Meta)
    Route::get('waba',         [\App\Http\Controllers\Webhook\WabaController::class, 'verify'])->name('webhook.waba.verify');
    Route::post('waba',        [\App\Http\Controllers\Webhook\WabaController::class, 'receive'])->name('webhook.waba');
    Route::get('waba/health',  [\App\Http\Controllers\Webhook\WabaController::class, 'health'])->name('webhook.waba.health');

    // WhatsApp gateway LOKAL (Baileys) — pesan masuk. Auth via x-api-key.
    Route::post('wa-inbound',  [\App\Http\Controllers\Webhook\WaInboundController::class, 'receive'])->name('webhook.wa-inbound');
    // Konteks pelanggan utk AI CS Online. Auth x-api-key + rate-limit (cegah brute-force
    // tebak ID/nomor pelanggan). 60 request/menit per IP sudah lebih dari cukup.
    Route::get('cs/customer-context', [\App\Http\Controllers\Webhook\CsContextController::class, 'show'])
        ->middleware('throttle:60,1')->name('webhook.cs-context');
    // Info publik (paket, coverage, link daftar) utk calon pelanggan via AI CS.
    Route::get('cs/public-info', [\App\Http\Controllers\Webhook\CsContextController::class, 'publicInfo'])
        ->middleware('throttle:60,1')->name('webhook.cs-public-info');
    // Buat QRIS DOKU + QR image utk invoice pelanggan (AI kirim saat pelanggan mau bayar).
    Route::get('cs/pay-qris', [\App\Http\Controllers\Webhook\CsContextController::class, 'payQris'])
        ->middleware('throttle:30,1')->name('webhook.cs-pay-qris');
    // Aksi admin dari AI CS (whitelist: extend_due). Rate-limit ketat.
    Route::post('cs/admin-action', [\App\Http\Controllers\Webhook\CsContextController::class, 'adminAction'])
        ->middleware('throttle:30,1')->name('webhook.cs-admin-action');
    // Query data read-only utk admin via AI (customer/onu/report).
    Route::get('cs/admin-query', [\App\Http\Controllers\Webhook\CsContextController::class, 'adminQuery'])
        ->middleware('throttle:60,1')->name('webhook.cs-admin-query');

    // ── NOC Online (diagnostik koneksi; billing = eksekutor probe) ──
    Route::get('noc/diagnose', [\App\Http\Controllers\Webhook\NocController::class, 'diagnose'])
        ->middleware('throttle:60,1')->name('webhook.noc-diagnose');
    Route::get('noc/traceroute', [\App\Http\Controllers\Webhook\NocController::class, 'traceroute'])
        ->middleware('throttle:30,1')->name('webhook.noc-traceroute');
    Route::get('noc/isolir-leak', [\App\Http\Controllers\Webhook\NocController::class, 'isolirLeak'])
        ->middleware('throttle:60,1')->name('webhook.noc-isolir-leak');
    Route::post('noc/fix-isolir', [\App\Http\Controllers\Webhook\NocController::class, 'fixIsolir'])
        ->middleware('throttle:60,1')->name('webhook.noc-fix-isolir');
    Route::get('noc/network-anomalies', [\App\Http\Controllers\Webhook\NocController::class, 'networkAnomalies'])
        ->middleware('throttle:60,1')->name('webhook.noc-network-anomalies');
    Route::get('noc/inventory', [\App\Http\Controllers\Webhook\NocController::class, 'inventory'])
        ->middleware('throttle:30,1')->name('webhook.noc-inventory');
    Route::get('noc/isolir-audit', [\App\Http\Controllers\Webhook\NocController::class, 'isolirAudit'])
        ->middleware('throttle:60,1')->name('webhook.noc-isolir-audit');
    Route::post('noc/fix-reactivate', [\App\Http\Controllers\Webhook\NocController::class, 'fixReactivate'])
        ->middleware('throttle:60,1')->name('webhook.noc-fix-reactivate');
    Route::get('noc/paid-still-isolir', [\App\Http\Controllers\Webhook\NocController::class, 'paidStillIsolir'])
        ->middleware('throttle:60,1')->name('webhook.noc-paid-still-isolir');
    Route::post('noc/fix-paid-isolir', [\App\Http\Controllers\Webhook\NocController::class, 'fixPaidIsolir'])
        ->middleware('throttle:60,1')->name('webhook.noc-fix-paid-isolir');

    // Ingest event monitor dari aplikasi eksternal (CS Online, NOC Online).
    Route::post('monitor/ingest', [\App\Http\Controllers\MonitorController::class, 'ingest'])
        ->middleware('throttle:300,1')->name('webhook.monitor-ingest');
});

require __DIR__.'/features/status.php';

require __DIR__.'/features/voucher.php';
require __DIR__.'/features/analytics.php'; // ANALITIK BISNIS: churn & proyeksi pendapatan
require __DIR__.'/features/churn.php';     // RETENSI: Pelanggan Berisiko + Kredit Berhenti Langganan
