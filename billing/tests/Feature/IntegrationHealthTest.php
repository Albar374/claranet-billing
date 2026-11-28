<?php

namespace Tests\Feature;

use App\Models\MikrotikDevice;
use App\Models\OltDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\MikrotikService;
use App\Services\OltService;
use App\Services\RadiusService;
use App\Support\Features\IntegrationHealth\IntegrationHealth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KESEHATAN INTEGRASI: hasil ok/fail/skip disimpan sebagai riwayat, pemeriksaan tidak pernah melempar,
 * notifikasi staf HANYA saat status berubah ok↔fail, halaman & izin, command terjadwal.
 */
class IntegrationHealthTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_29_140000_create_network_ops_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_11_29_140100_add_network_ops_permissions.php'))->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!IntegrationHealth::ready()) $this->markTestSkipped('Tabel integration_health_checks belum ada.');
        foreach ([
            'health_enabled' => '1', 'doku_enabled' => '0', 'midtrans_enabled' => '0', 'xendit_enabled' => '0',
            'whatsapp_enabled' => '0', 'genieacs_host' => '', 'health_max_devices' => '200',
        ] as $k => $v) Setting::set($k, $v);
        // Perangkat lain di DB tes tidak ikut diperiksa (hanya perangkat buatan tes yang aktif).
        foreach (['mysql', 'mysql_b'] as $conn) {
            try { DB::connection($conn)->table('mikrotik_devices')->update(['is_active' => 0]); } catch (\Throwable) {}
            try { DB::connection($conn)->table('olt_devices')->update(['is_active' => 0]); } catch (\Throwable) {}
        }
        $this->radius(['ok' => true, 'message' => 'Koneksi berhasil.', 'latency_ms' => 4]);
        $this->instance(MikrotikService::class, new HealthFakeMikrotik(true));
        $this->instance(OltService::class, new HealthFakeOlt(true));
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function radius(array|\Throwable|null $test): HealthFakeRadius
    {
        $f = new HealthFakeRadius($test);
        $this->instance(RadiusService::class, $f);
        return $f;
    }

    private function mikrotik(string $name = 'MT Uji'): MikrotikDevice
    {
        $id = DB::connection(self::CONN)->table('mikrotik_devices')->insertGetId([
            'name' => $name . ' ' . substr(uniqid(), -5), 'host' => '192.0.2.10', 'port' => 8728,
            'username' => 'api', 'password' => 'x', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return MikrotikDevice::on(self::CONN)->findOrFail($id);
    }

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'ih_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function notifCount(int $userId): int
    {
        return DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $userId)->where('type', IntegrationHealth::STAFF_NOTIF_TYPE)->count();
    }

    private function pick(array $results, string $key): ?array
    {
        return collect($results)->firstWhere('key', $key);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_hasil_ok_fail_skip_dan_tidak_pernah_melempar(): void
    {
        $mt = $this->mikrotik();
        $this->instance(MikrotikService::class, new HealthFakeMikrotik(false, 'host tidak merespon (timeout)'));
        $this->radius(new \RuntimeException('server meledak'));
        Setting::set('doku_enabled', '1');
        Setting::set('doku_client_id', '');
        Setting::set('doku_secret_key', '');
        Setting::set('doku_client_id_b', '');
        Setting::set('doku_secret_key_b', '');

        $res = IntegrationHealth::checkAll();

        $r = $this->pick($res, 'radius');
        $this->assertSame('fail', $r['status']);
        $this->assertStringContainsString('server meledak', $r['message']);

        $m = $this->pick($res, "mikrotik:a:{$mt->id}");
        $this->assertSame('fail', $m['status']);
        $this->assertStringContainsString('timeout', $m['message']);

        $this->assertSame('fail', $this->pick($res, 'payment:doku:a')['status']);
        $this->assertSame('skip', $this->pick($res, 'whatsapp')['status']);
        $this->assertSame('skip', $this->pick($res, 'genieacs')['status']);

        // Konfigurasi DOKU dilengkapi → ok; RADIUS nonaktif → skip.
        Setting::set('doku_client_id', 'CID');
        Setting::set('doku_secret_key', 'SK');
        $this->radius(null);
        $res = IntegrationHealth::checkAll();
        $this->assertSame('ok', $this->pick($res, 'payment:doku:a')['status']);
        $this->assertSame('skip', $this->pick($res, 'radius')['status']);

        // Tidak ada gateway aktif → satu baris skip.
        Setting::set('doku_enabled', '0');
        $this->assertSame('skip', $this->pick(IntegrationHealth::checkAll(), 'payment')['status']);
    }

    public function test_notifikasi_hanya_saat_status_berubah(): void
    {
        $admin = $this->user('Administrator');
        $mt = $this->mikrotik('MT Notif');
        $key = "mikrotik:a:{$mt->id}";

        // Pertama kali normal → tidak ada notifikasi.
        IntegrationHealth::run('manual');
        $this->assertSame(0, $this->notifCount($admin->id));

        // ok → fail: satu notifikasi.
        $this->instance(MikrotikService::class, new HealthFakeMikrotik(false, 'login ditolak'));
        $r = IntegrationHealth::run('manual');
        $this->assertSame([$key], array_column($r['changed'], 'key'));
        $this->assertSame(1, $this->notifCount($admin->id));
        $n = DB::connection(self::CONN)->table('staff_notifications')->where('user_id', $admin->id)->orderByDesc('id')->first();
        $this->assertStringContainsString('bermasalah', $n->title);
        $this->assertStringContainsString('login ditolak', $n->body);

        // Masih gagal → tidak dikirim ulang.
        IntegrationHealth::run('schedule');
        $this->assertSame(1, $this->notifCount($admin->id));

        // fail → ok: notifikasi pulih.
        $this->instance(MikrotikService::class, new HealthFakeMikrotik(true));
        IntegrationHealth::run('schedule');
        $this->assertSame(2, $this->notifCount($admin->id));
        $n = DB::connection(self::CONN)->table('staff_notifications')->where('user_id', $admin->id)->orderByDesc('id')->first();
        $this->assertStringContainsString('pulih', $n->title);

        // Riwayat tersimpan: 4 baris, 2 ditandai berubah.
        $hist = IntegrationHealth::history($key);
        $this->assertCount(4, $hist);
        $this->assertSame(['ok', 'fail', 'fail', 'ok'], array_map(fn ($h) => $h->status, $hist)); // terbaru dulu
        $this->assertSame([1, 0, 1, 0], array_map(fn ($h) => (int) $h->changed, $hist));

        // Skip tidak memicu perubahan: RADIUS nonaktif lalu aktif kembali normal → tanpa notifikasi.
        $this->radius(null);
        IntegrationHealth::run('schedule');
        $this->radius(['ok' => true, 'message' => 'Koneksi berhasil.']);
        IntegrationHealth::run('schedule');
        $this->assertSame(2, $this->notifCount($admin->id));
    }

    public function test_pemeriksaan_pertama_gagal_dianggap_berubah_dan_olt(): void
    {
        $admin = $this->user('Administrator');
        $oltId = DB::connection(self::CONN)->table('olt_devices')->insertGetId([
            'name' => 'OLT Uji ' . substr(uniqid(), -5), 'host' => '192.0.2.20', 'brand' => 'ZTE', 'connection_type' => 'telnet',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->instance(OltService::class, new HealthFakeOlt(false));

        $r = IntegrationHealth::run('schedule');
        $olt = $this->pick($r['results'], "olt:a:{$oltId}");
        $this->assertSame('fail', $olt['status']);
        $this->assertStringContainsString('telnet ditolak', $olt['message']);
        $this->assertContains("olt:a:{$oltId}", array_column($r['changed'], 'key'));
        $this->assertSame(1, $this->notifCount($admin->id));
    }

    public function test_halaman_izin_dan_command(): void
    {
        $mt = $this->mikrotik('MT Halaman');

        // Command terjadwal menyimpan riwayat.
        Artisan::call('integration:health');
        $this->assertTrue(DB::connection(self::CONN)->table('integration_health_checks')
            ->where('check_key', "mikrotik:a:{$mt->id}")->where('source', 'schedule')->exists());

        $this->actingAs($this->user('Administrator'));
        $this->get(route('integration-health.index'))->assertOk()->assertSee($mt->name);
        $this->get(route('integration-health.index', ['key' => "mikrotik:a:{$mt->id}"]))->assertOk()->assertSee('Riwayat');
        $this->post(route('integration-health.run'))->assertRedirect();
        $this->assertSame(2, DB::connection(self::CONN)->table('integration_health_checks')->where('check_key', "mikrotik:a:{$mt->id}")->count());

        // Pengaturan: matikan → command & periksa manual tidak berjalan.
        $this->put(route('integration-health.settings.update'), [
            'health_daily_time' => '05:30', 'health_retention_days' => 14, 'health_max_devices' => 10,
        ])->assertRedirect();
        $this->assertSame('0', (string) Setting::get('health_enabled'));
        $this->assertSame('05:30', (string) Setting::get('health_daily_time'));
        Artisan::call('integration:health');
        $this->post(route('integration-health.run'))->assertRedirect();
        $this->assertSame(2, DB::connection(self::CONN)->table('integration_health_checks')->where('check_key', "mikrotik:a:{$mt->id}")->count());
        $this->get(route('integration-health.index'))->assertOk()->assertSee('nonaktif');

        // Tanpa izin → ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin Integrasi'));
        $this->get(route('integration-health.index'))->assertRedirect(route('dashboard'));
    }
}

/** RADIUS tiruan: null = nonaktif; Throwable = test() melempar; array = hasil test(). */
class HealthFakeRadius extends RadiusService
{
    public function __construct(private array|\Throwable|null $result) {}

    public function enabled(): bool { return $this->result !== null; }

    public function test(): array
    {
        if ($this->result instanceof \Throwable) throw $this->result;
        return $this->result ?? ['ok' => false, 'message' => 'nonaktif'];
    }
}

/** MikroTik tiruan: hasil connect() diprogram, tanpa jaringan. */
class HealthFakeMikrotik extends MikrotikService
{
    public function __construct(private bool $ok, private string $error = 'koneksi gagal') {}

    public function connect(MikrotikDevice $device): bool
    {
        $this->lastError = $this->ok ? null : $this->error;
        return $this->ok;
    }

    public function disconnect(): void {}
}

/** OLT tiruan: hasil connect() diprogram, tanpa jaringan. */
class HealthFakeOlt extends OltService
{
    public function __construct(private bool $ok) {}

    public function connect(OltDevice $device): bool { return $this->ok; }

    public function disconnect(): void {}

    public function getLastError(): string { return $this->ok ? '' : 'login telnet ditolak'; }
}
