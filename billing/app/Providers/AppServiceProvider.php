<?php

namespace App\Providers;

use App\Http\Controllers\RoleController;
use App\Models\ComplaintType;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryUnit;
use App\Models\ItemRequest;
use App\Models\ItemRequestItem;
use App\Models\MikrotikDevice;
use App\Models\NotificationChannel;
use App\Models\NotificationRoleSetting;
use App\Models\RepairType;
use App\Models\User;
use App\Models\UserItemHolding;
use App\Models\WhatsappGateway;
use App\Models\WhatsappTemplate;
use App\Observers\InventoryMirrorObserver;
use App\Observers\MikrotikDeviceObserver;
use App\Observers\UserObserver;
use App\Services\DeveloperRoleContextService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Singleton — satu instance per request untuk menyimpan konteks perusahaan aktif
        $this->app->singleton(\App\Services\CompanyContext::class);
    }

    public function boot(): void
    {
        // Rate limit halaman isolir publik: kunci khusus route ini per IP (tidak berbagi kuota
        // dgn route lain). Longgar karena pelanggan terisolir sering keluar lewat 1 IP NAT/CGNAT
        // ISP yang sama; tetap cukup untuk memperlambat enumerasi ID pelanggan.
        \Illuminate\Support\Facades\RateLimiter::for('isolir-page', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by('isolir-page|' . $request->ip());
        });

        // Beli SPEED BOOST lewat API pelanggan (auth:sanctum, tokenable = Customer). Customer BUKAN
        // Authenticatable, jadi `throttle:10,1` biasa gagal (ThrottleRequests memanggil
        // $user->getAuthIdentifier()). Limiter bernama dengan kunci eksplisit menghindari itu.
        \Illuminate\Support\Facades\RateLimiter::for('pelanggan-boost-buy', function (\Illuminate\Http\Request $request) {
            $u = $request->user();
            $who = $u instanceof \Illuminate\Database\Eloquent\Model
                ? ($u->getConnectionName() ?? 'default') . ':' . $u->getKey()
                : 'ip:' . $request->ip();
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('pelanggan-boost-buy|' . $who);
        });

        // Aksi tulis API aplikasi pelanggan (saldo top up/bayar, jawab survei) — alasan sama dengan
        // limiter boost di atas: kunci eksplisit koneksi:id pelanggan, bukan getAuthIdentifier().
        \Illuminate\Support\Facades\RateLimiter::for('pelanggan-app-write', function (\Illuminate\Http\Request $request) {
            $u = $request->user();
            $who = $u instanceof \Illuminate\Database\Eloquent\Model
                ? ($u->getConnectionName() ?? 'default') . ':' . $u->getKey()
                : 'ip:' . $request->ip();
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('pelanggan-app-write|' . $who);
        });
        // Baca berkala API aplikasi pelanggan (feed notifikasi polling) — kunci sama: koneksi:id pelanggan.
        \Illuminate\Support\Facades\RateLimiter::for('pelanggan-app-read', function (\Illuminate\Http\Request $request) {
            $u = $request->user();
            $who = $u instanceof \Illuminate\Database\Eloquent\Model
                ? ($u->getConnectionName() ?? 'default') . ':' . $u->getKey()
                : 'ip:' . $request->ip();
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('pelanggan-app-read|' . $who);
        });
        // Chat CS aplikasi pelanggan: kirim (POST) 20/menit, polling (GET, tiap 4 dtk) 60/menit — per pelanggan.
        \Illuminate\Support\Facades\RateLimiter::for('pelanggan-chat', function (\Illuminate\Http\Request $request) {
            $u = $request->user();
            $who = $u instanceof \Illuminate\Database\Eloquent\Model
                ? ($u->getConnectionName() ?? 'default') . ':' . $u->getKey()
                : 'ip:' . $request->ip();
            $read = $request->isMethod('GET');
            return \Illuminate\Cache\RateLimiting\Limit::perMinute($read ? 60 : 20)->by('pelanggan-chat|' . ($read ? 'r' : 'w') . '|' . $who);
        });

        // Gerbang integrasi mesin (MyAsistant) — dipasang SEBELUM EnsureServiceKey.
        // Kunci valid → satu kuota untuk seluruh bot (per kunci, bukan per IP).
        // Tanpa kunci valid → kuota kecil per IP DAN kuota global; IP bisa dipalsukan
        // lewat X-Forwarded-For (TRUSTED_PROXIES='*'), jadi kuota global yang membatasi
        // penyerang — dan tidak mengganggu kuota bot yang berkunci.
        \Illuminate\Support\Facades\RateLimiter::for('integrasi', function (\Illuminate\Http\Request $request) {
            $tooMany = fn ($req, array $headers) => response()->json([
                'ok'      => false,
                'message' => 'Terlalu banyak permintaan. Coba lagi dalam ' . ($headers['Retry-After'] ?? 60) . ' detik.',
            ], 429, $headers);

            if (\App\Services\IntegrasiGateway::keyMatches($request->header('X-Service-Key'))) {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(\App\Services\IntegrasiGateway::rateLimit())
                    ->by('integrasi|kunci')->response($tooMany);
            }
            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute(20)->by('integrasi|anon|' . $request->ip())->response($tooMany),
                \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by('integrasi|anon')->response($tooMany),
            ];
        });

        // Developer bypasses ALL Gate/permission checks across the entire app
        Gate::before(function ($user, $ability) {
            $developerRoleContext = app(DeveloperRoleContextService::class);

            if ($developerRoleContext->canUseDeveloperBypass($user)) {
                return true;
            }

            if (
                $developerRoleContext->isActingAsRole($user)
                && in_array($ability, RoleController::allManagedPermissionNames(), true)
            ) {
                return $developerRoleContext->canAccessPermission($user, $ability);
            }
        });

        // Directive Blade @canedit('customers.index') ... @endcanedit — sembunyikan tombol
        // aksi tulis (tambah/edit/hapus) utk role yang hanya punya akses "Lihat".
        \Illuminate\Support\Facades\Blade::if('canedit', function (string $route) {
            $user = auth()->user();
            return $user && $user->canEditMenu($route);
        });

        // KEAMANAN LOGIN: listener event auth (Login/Failed/Logout/Lockout) → riwayat login, kunci akun,
        // peringatan perangkat baru. Semua no-op bila fitur mati; dibungkus try/catch di dalamnya.
        \App\Support\Features\Security\LoginAudit::registerListeners();

        // Auto-migrate: runs pending migrations automatically after upload to hosting.
        // Uses a hash of migration filenames as a lock — only triggers when new
        // migration files are present, not on every request.
        if (!app()->runningInConsole()) {
            $this->autoMigrate();
        }

        // Observer: push ISOLIR profile + pool ke MikroTik baru saat dibuat / di-aktifkan.
        MikrotikDevice::observe(MikrotikDeviceObserver::class);

        // Observer: sesuaikan comment /ppp/secret saat customer_id/nama/zona berubah.
        \App\Models\Customer::observe(\App\Observers\CustomerObserver::class);
        \App\Models\Customer::observe(\App\Support\Features\DeviceRetrieval\DeviceRetrievalObserver::class); // PENARIKAN PERANGKAT (no-op bila device_retrieval_enabled = 0)
        \App\Support\Features\Branch\BranchCustomerObserver::register(); // MULTI CABANG: isi branch_id dari zona/regional (no-op bila branch_enabled = 0)
        \App\Support\Features\Branch\BranchNotify::register(); // MULTI CABANG: notifikasi WA per cabang (tiket/pembayaran/pelanggan baru; no-op bila branch_notify_enabled = 0)
        \App\Support\Features\Iot\Rules\IotRules::register(); // MODUL PERANGKAT IoT — ATURAN & PERINGATAN: listener ingest/status (no-op bila iot_enabled = 0)

        \App\Models\Ticket::observe(\App\Support\Features\Sla\SlaTicketObserver::class); // SLA TIKET (no-op bila sla_enabled = 0)
        \App\Support\Features\PartnerApi\PartnerEventObserver::register(); // WEBHOOK MITRA: Customer/Invoice/Ticket → antrian webhook (no-op bila partner_api_enabled = 0)

        // Observer: sinkronisasi shared staff ke DB B saat dibuat / diperbarui / dihapus.
        // (Dilewati pada mode satu perusahaan — tidak ada DB B.)
        if (!\App\Services\CompanyContext::singleCompany()) {
            User::observe(UserObserver::class);
        }

        // Observer audit log (system_logs) — auto-catat CRUD model penting.
        // Daftar model yang di-audit sengaja dibatasi ke entitas bisnis utama
        // supaya tabel system_logs tidak meledak oleh noise.
        $auditable = [
            \App\Models\Customer::class,
            \App\Models\Invoice::class,
            \App\Models\Payment::class,
            \App\Models\Package::class,
            \App\Models\Ticket::class,
            \App\Models\Reseller::class,
            \App\Models\WithdrawalRequest::class,
            \App\Models\Setting::class,
            \App\Models\ShareLink::class,
        ];
        foreach ($auditable as $cls) {
            if (class_exists($cls)) $cls::observe(\App\Observers\AuditableObserver::class);
        }
        // User di-attach observer audit terpisah (sudah punya UserObserver lain di atas)
        \App\Models\User::observe(\App\Observers\AuditableObserver::class);

        // Override PersonalAccessToken Sanctum untuk dual-DB support.
        // Tanpa ini, token customer Perusahaan B (tersimpan di mysql_b) tidak akan
        // ketemu kalau default connection masih mysql saat request masuk.
        \Laravel\Sanctum\Sanctum::usePersonalAccessTokenModel(\App\Models\PersonalAccessToken::class);

        // ====================================================================
        // Observer MIRROR A→B — HANYA aktif pada mode dual-DB.
        // Pada mode satu perusahaan (skynet-billing) tidak ada DB B, jadi semua
        // mirror di bawah ini DILEWATI agar tidak menulis balik / merusak baris
        // sumber (mis. OdpMirror meng-NULL-kan FK, SharedConfig me-re-id).
        // ====================================================================
        if (!\App\Services\CompanyContext::singleCompany()) {
        // Observer: mirror semua model inventory (data barang & gudang) ke DB B.
        // Model-model di bawah ini sudah di-pin ke koneksi `mysql`; observer ini
        // memastikan setiap save/delete juga ter-replay ke `mysql_b`.
        InventoryCategory::observe(InventoryMirrorObserver::class);
        InventoryUnit::observe(InventoryMirrorObserver::class);
        InventoryItem::observe(InventoryMirrorObserver::class);
        InventoryTransaction::observe(InventoryMirrorObserver::class);
        ItemRequest::observe(InventoryMirrorObserver::class);
        ItemRequestItem::observe(InventoryMirrorObserver::class);
        UserItemHolding::observe(InventoryMirrorObserver::class);

        // Observer mirror (pakai class generik yang sama) untuk model SHARED lain
        // yang direferensikan FK dari kedua DB atau perlu config konsisten:
        //   - complaint_types & repair_types: FK dari tickets di DB B
        //   - WA gateway/template & notification channel/role: config notifikasi
        ComplaintType::observe(InventoryMirrorObserver::class);
        RepairType::observe(InventoryMirrorObserver::class);
        WhatsappGateway::observe(InventoryMirrorObserver::class);
        WhatsappTemplate::observe(InventoryMirrorObserver::class);
        NotificationChannel::observe(InventoryMirrorObserver::class);
        NotificationRoleSetting::observe(InventoryMirrorObserver::class);
        \App\Models\BroadcastTemplate::observe(InventoryMirrorObserver::class);

        // Infrastruktur peta jaringan SHARED A & B (pinned ke mysql). ODP di-mirror
        // ke DB B (kolom FK per-perusahaan di-NULL-kan) agar FK customers.odp_id dll
        // di B tetap valid. Odc/Pop/Router/FiberLink/JointBox cukup pinned (tidak
        // direferensikan FK dari tabel per-perusahaan).
        \App\Models\Odp::observe(\App\Observers\OdpMirrorObserver::class);

        // Konfigurasi jaringan SHARED (admin, reseller_id NULL) disinkron DUA-ARAH
        // A↔B dengan id identik: OLT, MikroTik, PPPoE Profile, Paket, Regional, IP Pool.
        // Ubah di A → ikut berubah di B & sebaliknya. Baris milik reseller tetap
        // per-DB (FK reseller per-perusahaan). Lihat SharedConfigMirrorObserver.
        // Backfill/samakan data lama: `php artisan app:sync-shared-config`.
        foreach ([
            \App\Models\OltDevice::class,
            \App\Models\MikrotikDevice::class,
            \App\Models\PppoeProfile::class,
            \App\Models\Package::class,
            \App\Models\Regional::class,
            \App\Models\IpPool::class,
            \App\Models\Zone::class,
        ] as $sharedModel) {
            $sharedModel::observe(\App\Observers\SharedConfigMirrorObserver::class);
        }
        } // end if (!singleCompany) — observer mirror A→B

        // DUAL-WRITE LIVE IP Pool → RADIUS (radippool), sumber sama dgn push MikroTik,
        // supaya pool RADIUS & MikroTik identik tanpa menunggu tombol Migrasi.
        \App\Models\IpPool::observe(\App\Observers\IpPoolRadiusObserver::class);

        // Penggajian: perubahan absensi / izin / koreksi / jadwal / profil gaji → hitung ulang
        // slip DRAFT periode terkait (setelah commit, try/catch — tidak pernah menggagalkan absen).
        foreach ([
            \App\Models\HrAttendanceRecord::class,
            \App\Models\HrLeaveRequest::class,
            \App\Models\HrAttendanceCorrection::class,
            \App\Models\HrSalaryProfile::class,
            \App\Models\HrSalaryComponent::class,
            \App\Models\HrShiftSchedule::class,
            \App\Models\HrShiftPattern::class,
        ] as $payrollModel) {
            $payrollModel::observe(\App\Observers\PayrollSyncObserver::class);
        }

        // Akuntansi: Transaksi Kas / Akun Kas & Bank → jurnal double-entry otomatis
        // (setelah commit, try/catch — tidak pernah menggagalkan transaksi kas).
        \App\Models\FinanceTransaction::observe(\App\Observers\AccountingObserver::class);
        \App\Models\FinanceAccount::observe(\App\Observers\AccountingObserver::class);

        // Data HR: riwayat jabatan / departemen / status kerja / gaji karyawan (try/catch di observer).
        \App\Models\HrEmployee::observe(\App\Observers\EmployeeHistoryObserver::class);
        \App\Models\HrSalaryProfile::observe(\App\Observers\EmployeeHistoryObserver::class);
    }

    private function ensureStorageLink(): void
    {
        $link   = public_path('storage');
        $target = storage_path('app/public');

        if (!file_exists($link)) {
            try {
                // Try symlink first (VPS / most hosting)
                symlink($target, $link);
            } catch (\Throwable $e) {
                // Fallback: copy files for hosting that disallows symlinks
            }
        }
    }

    private function autoMigrate(): void
    {
        try {
            $files = glob(database_path('migrations/*.php'));
            $hash  = md5(implode(',', $files));
            $lock  = storage_path('app/.migrated_' . $hash);

            if (file_exists($lock)) return;

            // Concurrency guard — pakai flock supaya 2 request paralel saat startup
            // tidak race-condition men-trigger migrate bersamaan (yang bisa
            // mengakibatkan duplicate migration entry / dirty schema).
            $guardPath = storage_path('app/.migrate-running.lock');
            $fp = @fopen($guardPath, 'c');
            if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
                // Request lain sudah pegang lock — biarkan dia yang migrate.
                if ($fp) fclose($fp);
                return;
            }

            try {
                // Cek ulang setelah dapat lock (request lain mungkin sudah selesai)
                if (file_exists($lock)) return;

                // Remove stale lock files from previous deployments
                foreach (glob(storage_path('app/.migrated_*')) as $old) {
                    @unlink($old);
                }

                // Migrate ke SEMUA koneksi yang terdaftar di CompanyContext
                // (mysql + mysql_b). Update dari GitHub yang membawa migration
                // baru harus jalan di kedua DB supaya skema tetap selaras.
                $connections = app(\App\Services\CompanyContext::class)->allConnections();
                foreach ($connections as $conn) {
                    $this->migrateConnection($conn);
                }

                // Seed hanya jika instalasi baru — cek selalu di koneksi 'mysql'
                // (canonical settings). Tanpa explicit connection, request yang
                // datang dari admin B (default=mysql_b) akan salah cek di sana.
                if (\DB::connection(\App\Services\CompanyContext::CONNECTION_A)->table('settings')->count() === 0) {
                    Artisan::call('db:seed', ['--force' => true, '--database' => \App\Services\CompanyContext::CONNECTION_A]);
                }

                $this->ensureStorageLink();

                @file_put_contents($lock, now());
            } finally {
                flock($fp, LOCK_UN);
                fclose($fp);
                // File kunci TIDAK dihapus: dipakai bersama `flock` di entrypoint/update.sh.
                // Menghapusnya membuat proses berikutnya mengunci file (inode) lain -> balapan.
            }
        } catch (\Throwable $e) {
            \Log::warning('autoMigrate skipped: ' . $e->getMessage());
        }
    }

    /**
     * Jalankan `migrate` untuk satu koneksi spesifik.
     * Dibungkus try-catch supaya kalau DB B belum dikonfigurasi atau unreachable,
     * DB A tetap ter-migrate dengan baik.
     */
    private function migrateConnection(string $connection): void
    {
        try {
            // Skip kalau koneksi tidak terdaftar di config (mis. single-company setup)
            if (!config("database.connections.{$connection}")) {
                return;
            }

            // Cek bisa konek dulu — kalau host mati, jangan throw, langsung skip.
            \DB::connection($connection)->getPdo();

            Artisan::call('migrate', [
                '--database' => $connection,
                '--force'    => true,
            ]);
        } catch (\Throwable $e) {
            \Log::warning("Auto-migrate skipped for connection [{$connection}]: " . $e->getMessage());
        }
    }
}
