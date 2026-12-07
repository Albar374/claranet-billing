<?php

namespace Tests\Feature;

use App\AppModules\Iot\IotDeviceModule;
use App\AppModules\Registry;
use App\Http\Controllers\RoleController;
use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Iot\Drivers\IotDriver;
use App\Support\Features\Iot\Events\IotDeviceStatusChanged;
use App\Support\Features\Iot\Events\IotReadingIngested;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotAdminView;
use App\Support\Features\Iot\IotDriverRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MODUL PERANGKAT IoT — halaman admin /iot: dasbor, akun (form dinamis + rahasia tersamar + tes + sinkron),
 * perangkat (filter, ubah lokasi, token webhook, detail + grafik), perintah (izin iot.control, fitur mati),
 * pengaturan, izin lihat/edit, menu & role, modul aplikasi staf.
 */
class IotAdminTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $app->databasePath('migrations/2026_12_08_100000_create_iot_tables.php'))->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_12_08_130000_add_iot_permissions.php'))->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!IotAdminView::ready(self::CONN)) $this->markTestSkipped('Tabel iot_* belum ada.');
        Setting::set('iot_enabled', '1');
        IotAdminFakeDriver::reset();
        IotDriverRegistry::register(IotAdminFakeDriver::class);
        Event::fake([IotReadingIngested::class, IotDeviceStatusChanged::class]);
        Registry::flush();
    }

    protected function tearDown(): void
    {
        IotDriverRegistry::reset();
        IotAdminFakeDriver::reset();
        Registry::flush();
        parent::tearDown();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function user(string $roleName, array $permissions = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($permissions as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'iot_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function account(array $attrs = []): IotAccount
    {
        $id = DB::connection(self::CONN)->table('iot_accounts')->insertGetId(array_merge([
            'driver' => 'fakeadmin', 'name' => 'Akun Admin Uji ' . uniqid(), 'config' => json_encode(['host' => 'h.local']),
            'is_active' => 1, 'fail_count' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        return IotAccount::on(self::CONN)->findOrFail($id);
    }

    private function device(IotAccount $a, array $attrs = []): IotDevice
    {
        $id = DB::connection(self::CONN)->table('iot_devices')->insertGetId(array_merge([
            'account_id' => $a->id, 'external_id' => 'ext-' . uniqid(), 'name' => 'Perangkat Admin ' . uniqid(), 'type' => 'relay',
            'capabilities' => json_encode(['power_on', 'switch', 'temperature']), 'is_active' => 1, 'online' => 1,
            'last_seen_at' => now(), 'last_values' => json_encode(['power_on' => 1, 'temperature' => 31.5, 'mains' => 0]),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        return IotDevice::on(self::CONN)->findOrFail($id);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_permission_menu_dan_role(): void
    {
        $this->assertContains('iot.index', RoleController::allPermissionNames());
        $this->assertContains('iot.control', RoleController::allPermissionNames());
        $this->assertContains('iot.index.edit', RoleController::allEditPermissionNames());
        $this->assertNotContains('iot.control.edit', RoleController::allEditPermissionNames());
        $this->assertTrue(Permission::on(self::CONN)->where('name', 'iot.control')->exists());

        $admin = $this->user('Administrator');
        $section = collect(\App\Support\WebMenu::admin($admin))->firstWhere('section', 'IOT');
        $this->assertNotNull($section);
        $this->assertContains('iot.index', collect($section['items'])->pluck('route')->all());
    }

    public function test_dasbor_dan_daftar_perangkat(): void
    {
        $a = $this->account();
        $popId = DB::connection(self::CONN)->table('pops')->insertGetId(['name' => 'POP IoT Uji ' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $d1 = $this->device($a, ['location_type' => 'pop', 'location_id' => $popId]);
        $d2 = $this->device($a, ['online' => 0, 'type' => 'sensor_th', 'last_values' => json_encode(['temperature' => 25])]);

        $this->actingAs($this->user('Administrator'));
        $this->get(route('iot.index'))->assertOk()
            ->assertSee($d1->name)->assertSee($d2->name)->assertSee('PLN PADAM')->assertSee('POP IoT Uji');
        $this->get(route('iot.index', ['lokasi' => 'pop']))->assertOk()->assertSee($d1->name)->assertDontSee($d2->name);

        $this->get(route('iot.devices.index'))->assertOk()->assertSee($d1->name)->assertSee($d2->name);
        $this->get(route('iot.devices.index', ['status' => 'offline']))->assertOk()->assertDontSee($d1->name)->assertSee($d2->name);
        $this->get(route('iot.devices.index', ['tipe' => 'sensor_th']))->assertOk()->assertSee($d2->name)->assertDontSee($d1->name);
    }

    public function test_akun_form_dinamis_rahasia_tersamar_tes_dan_sinkron(): void
    {
        $this->actingAs($this->user('Administrator'));
        $this->get(route('iot.accounts.create', ['driver' => 'fakeadmin']))->assertOk()
            ->assertSee('fields[fakeadmin][host]', false)->assertSee('fields[fakeadmin][api_secret]', false);

        $this->post(route('iot.accounts.store'), ['driver' => 'fakeadmin', 'name' => 'Akun Baru', 'is_active' => '1',
            'fields' => ['fakeadmin' => ['host' => 'cloud.local', 'api_secret' => 'RAHASIA-123']]])
            ->assertRedirect(route('iot.accounts.index'));
        $acc = IotAccount::on(self::CONN)->where('name', 'Akun Baru')->firstOrFail();
        $this->assertSame('cloud.local', $acc->config['host']);
        $this->assertSame('RAHASIA-123', Iot::secret($acc, 'api_secret'));
        $this->assertStringNotContainsString('RAHASIA-123', (string) DB::connection(self::CONN)->table('iot_accounts')->where('id', $acc->id)->value('secret'));

        // Rahasia tidak pernah tampil kembali; kosong = dipertahankan.
        $this->get(route('iot.accounts.edit', $acc->id))->assertOk()->assertDontSee('RAHASIA-123')->assertSee('ganti');
        $this->put(route('iot.accounts.update', $acc->id), ['name' => 'Akun Baru 2', 'is_active' => '1',
            'fields' => ['fakeadmin' => ['host' => 'cloud2.local', 'api_secret' => '']]])->assertRedirect();
        $acc->refresh();
        $this->assertSame('cloud2.local', $acc->config['host']);
        $this->assertSame('RAHASIA-123', Iot::secret($acc, 'api_secret'));

        // Field wajib kosong → error validasi.
        $this->post(route('iot.accounts.store'), ['driver' => 'fakeadmin', 'name' => 'Tanpa Host', 'fields' => ['fakeadmin' => ['host' => '']]])
            ->assertSessionHasErrors('fields.fakeadmin.host');

        $this->post(route('iot.accounts.test', $acc->id))->assertSessionHas('success');
        $this->post(route('iot.accounts.sync', $acc->id))->assertSessionHas('success');
        $this->assertSame(2, IotDevice::on(self::CONN)->where('account_id', $acc->id)->count());

        // Akun berperangkat tidak bisa dihapus.
        $this->delete(route('iot.accounts.destroy', $acc->id))->assertSessionHas('error');
        $this->assertTrue(IotAccount::on(self::CONN)->whereKey($acc->id)->exists());
    }

    public function test_ubah_perangkat_lokasi_token_detail_dan_hapus(): void
    {
        $a = $this->account();
        $d = $this->device($a);
        $odc = DB::connection(self::CONN)->table('odcs')->insertGetId(['name' => 'ODC IoT ' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::connection(self::CONN)->table('iot_readings')->insert([
            ['device_id' => $d->id, 'metric' => 'temperature', 'value' => 30, 'recorded_at' => now()->subHour()],
            ['device_id' => $d->id, 'metric' => 'temperature', 'value' => 31, 'recorded_at' => now()->subMinutes(5)],
        ]);

        $this->actingAs($this->user('Administrator'));
        $this->put(route('iot.devices.update', $d->id), [
            'name' => 'Relay ODC', 'type' => 'relay', 'location_type' => 'odc', 'location_id' => ['odc' => $odc, 'pop' => ''],
            'capabilities' => '{"0":"power_on","1":"switch","energy_divisor":1000}', 'is_active' => '1',
        ])->assertRedirect(route('iot.devices.show', $d->id));
        $d->refresh();
        $this->assertSame('odc', $d->location_type);
        $this->assertSame($odc, $d->location_id);
        $this->assertSame(1000, $d->capabilitySetting('energy_divisor'));
        $this->assertTrue($d->controllable());

        // JSON rusak ditolak.
        $this->put(route('iot.devices.update', $d->id), ['name' => 'X', 'type' => 'relay', 'capabilities' => '{rusak', 'is_active' => '1'])
            ->assertSessionHasErrors('capabilities');

        $this->get(route('iot.devices.show', ['device' => $d->id, 'range' => '24h']))->assertOk()
            ->assertSee('Relay ODC')->assertSee('iotChart_temperature')->assertSee('Nyalakan');
        $json = $this->getJson(route('iot.devices.series', ['device' => $d->id, 'metric' => 'temperature', 'range' => '24h']))->assertOk()->json();
        $this->assertCount(2, $json['points']);

        $this->assertNull($d->hook_token);
        $this->put(route('iot.devices.token.update', $d->id))->assertSessionHas('success');
        $d->refresh();
        $this->assertNotEmpty($d->hook_token);
        $this->get(route('iot.devices.edit', $d->id))->assertOk()->assertSee('/api/iot/hook/' . $d->hook_token);

        $this->delete(route('iot.devices.destroy', $d->id))->assertRedirect(route('iot.devices.index'));
        $this->assertFalse(IotDevice::on(self::CONN)->whereKey($d->id)->exists());
        $this->assertSame(0, DB::connection(self::CONN)->table('iot_readings')->where('device_id', $d->id)->count());
    }

    public function test_tambah_perangkat_manual(): void
    {
        $a = $this->account();
        $this->actingAs($this->user('Administrator'));
        $this->get(route('iot.devices.create'))->assertOk();
        $this->post(route('iot.devices.store'), ['account_id' => $a->id, 'name' => 'Sensor Webhook', 'type' => 'sensor_th', 'is_active' => '1'])
            ->assertRedirect();
        $d = IotDevice::on(self::CONN)->where('name', 'Sensor Webhook')->firstOrFail();
        $this->assertStringStartsWith('manual-', $d->external_id);
        $this->assertNotEmpty($d->hook_token);
    }

    public function test_perintah_butuh_iot_control_dan_fitur_aktif(): void
    {
        $a = $this->account();
        $d = $this->device($a);

        // Hanya lihat: perintah ditolak (menu.access → dashboard), tombol tidak tampil.
        $viewer = $this->user('Staf IoT Lihat ' . uniqid(), ['iot.index']);
        $this->actingAs($viewer);
        $this->get(route('iot.devices.show', $d->id))->assertOk()->assertDontSee('Nyalakan');
        $this->post(route('iot.control.command', $d->id), ['action' => 'on'])->assertRedirect(route('dashboard'));
        $this->assertSame([], IotAdminFakeDriver::$commands);
        // Lihat saja tidak boleh menulis.
        $this->put(route('iot.devices.update', $d->id), ['name' => 'Ganti', 'type' => 'relay', 'is_active' => '1'])->assertSessionHas('error');
        $this->assertNotSame('Ganti', $d->fresh()->name);

        $operator = $this->user('Operator IoT ' . uniqid(), ['iot.index', 'iot.control']);
        $this->actingAs($operator);
        $this->from(route('iot.devices.show', $d->id))->post(route('iot.control.command', $d->id), ['action' => 'off'])
            ->assertSessionHas('success');
        $this->assertSame(['off'], IotAdminFakeDriver::$commands);
        $this->assertSame('ok', DB::connection(self::CONN)->table('iot_commands')->where('device_id', $d->id)->value('status'));

        $this->postJson(route('iot.control.command', $d->id), ['action' => 'hapus'])->assertStatus(422);

        // Perangkat tanpa switch tidak bisa dikendalikan.
        $sensor = $this->device($a, ['capabilities' => json_encode(['temperature'])]);
        $this->postJson(route('iot.control.command', $sensor->id), ['action' => 'on'])->assertStatus(422);

        // Fitur mati → perintah ditolak.
        Setting::set('iot_enabled', '0');
        $this->postJson(route('iot.control.command', $d->id), ['action' => 'on'])->assertStatus(422)
            ->assertJson(['ok' => false]);
        $this->assertSame(['off'], IotAdminFakeDriver::$commands);
    }

    public function test_tanpa_izin_dan_pengaturan(): void
    {
        $this->actingAs($this->user('Staf Tanpa IoT ' . uniqid()));
        $this->get(route('iot.index'))->assertRedirect(route('dashboard'));

        $this->actingAs($this->user('Administrator'));
        $this->get(route('iot.settings'))->assertOk()->assertSee('Aktifkan modul Perangkat IoT');
        $this->put(route('iot.settings.update'), ['iot_offline_minutes' => 9, 'iot_raw_days' => 20])->assertRedirect(route('iot.settings'));
        $this->assertFalse(Iot::enabled());
        $this->assertSame(9, Iot::offlineMinutes());
        $this->assertSame(20, Iot::rawDays());
        $this->get(route('iot.index'))->assertOk()->assertSee('sedang');

        $this->put(route('iot.settings.update'), ['iot_enabled' => '1', 'iot_offline_minutes' => 5, 'iot_raw_days' => 14]);
        $this->assertTrue(Iot::enabled());
    }

    public function test_modul_aplikasi_staf(): void
    {
        $a = $this->account();
        $d = $this->device($a);
        $admin = $this->user('Administrator');
        $this->actingAs($admin);

        $this->assertSame(IotDeviceModule::class, Registry::map()['iot-devices'] ?? null);
        $m = (new IotDeviceModule())->bind($admin, Request::create('/'));
        $this->assertTrue($m->canView($admin));
        $this->assertFalse($m->canWrite($admin));

        $row = $m->row($d);
        $this->assertSame($d->name, $row['title']);
        $this->assertSame('success', $row['badge']['tone']);

        $detail = $m->detail($d);
        $this->assertSame('Nilai Terkini', $detail['sections'][0]['title']);

        $on = $m->action('on');
        $this->assertNotNull($on);
        $this->assertTrue($on->isVisible($d, $admin));
        $this->assertSame(['action' => 'on'], $on->buildInput($d, []));
        $viewer = $this->user('Staf IoT App ' . uniqid(), ['iot.index']);
        $this->assertFalse($on->isVisible($d, $viewer));

        Setting::set('iot_enabled', '0');
        $this->assertFalse((new IotDeviceModule())->canView($admin));
    }
}

/** Driver palsu untuk halaman admin (kunci 'fakeadmin'): 1 field biasa wajib + 1 rahasia. */
class IotAdminFakeDriver implements IotDriver
{
    public static array $commands = [];

    public static function reset(): void { self::$commands = []; }

    public function __construct(private IotAccount $account) {}

    public static function key(): string { return 'fakeadmin'; }
    public static function label(): string { return 'Driver Uji Admin'; }

    public static function configFields(): array
    {
        return [
            ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'secret' => false, 'required' => true],
            ['key' => 'api_secret', 'label' => 'API Secret', 'type' => 'password', 'secret' => true, 'required' => true],
        ];
    }

    public function testConnection(): array { return ['ok' => true, 'message' => 'OK uji']; }

    public function discover(): array
    {
        return [
            ['external_id' => 'fa-1', 'name' => 'Relay Uji', 'type' => 'relay', 'capabilities' => ['power_on', 'switch']],
            ['external_id' => 'fa-2', 'name' => 'Suhu Uji', 'type' => 'sensor_th', 'capabilities' => ['temperature']],
        ];
    }

    public function poll(Collection $devices): array { return []; }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        self::$commands[] = $action;
        return ['ok' => true, 'message' => 'Terkirim'];
    }

    public function supportsPolling(): bool { return false; }
}
