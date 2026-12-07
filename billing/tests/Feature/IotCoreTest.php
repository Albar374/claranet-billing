<?php

namespace Tests\Feature;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Models\Setting;
use App\Services\CompanyContext;
use App\Support\Features\Iot\Drivers\IotDriver;
use App\Support\Features\Iot\Drivers\WebhookDriver;
use App\Support\Features\Iot\Events\IotDeviceStatusChanged;
use App\Support\Features\Iot\Events\IotReadingIngested;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotDriverRegistry;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MODUL PERANGKAT IoT (core): registry (skip kelas hilang + register), ingest (bacaan mentah, last_values, transisi
 * online/offline + event Laravel), offline-check, perintah + poll ulang + log, poll akun + backoff, sinkron perangkat
 * (upsert tanpa hapus), rahasia terenkripsi, series mentah/per jam + rollup/retensi, webhook publik (A & B), saklar mati.
 */
class IotCoreTest extends IntegrasiTestCase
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
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Iot::ready(self::CONN)) $this->markTestSkipped('Tabel iot_* belum ada.');
        Setting::set('iot_enabled', '1');
        Setting::set('iot_offline_minutes', '5');
        Setting::set('iot_raw_days', '14');
        FakeIotDriver::reset();
        IotDriverRegistry::register(FakeIotDriver::class);
        Event::fake([IotReadingIngested::class, IotDeviceStatusChanged::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        IotDriverRegistry::reset();
        FakeIotDriver::reset();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function account(string $driver = 'fake', string $conn = self::CONN): IotAccount
    {
        $id = DB::connection($conn)->table('iot_accounts')->insertGetId([
            'driver' => $driver, 'name' => 'Akun Uji ' . uniqid(), 'config' => json_encode(['region' => 'sg']),
            'is_active' => 1, 'fail_count' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return IotAccount::on($conn)->findOrFail($id);
    }

    private function device(IotAccount $a, array $attrs = [], string $conn = self::CONN): IotDevice
    {
        $id = DB::connection($conn)->table('iot_devices')->insertGetId(array_merge([
            'account_id' => $a->id, 'external_id' => 'ext-' . uniqid(), 'name' => 'Perangkat Uji', 'type' => 'relay',
            'capabilities' => json_encode(['power_on', 'switch']), 'is_active' => 1, 'online' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        return IotDevice::on($conn)->findOrFail($id);
    }

    private function readings(int $deviceId, string $conn = self::CONN): Collection
    {
        return DB::connection($conn)->table('iot_readings')->where('device_id', $deviceId)->orderBy('id')->get();
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_registry_melewati_kelas_hilang_dan_menerima_register(): void
    {
        $all = IotDriverRegistry::all();
        $this->assertSame(WebhookDriver::class, $all['webhook'] ?? null);
        $this->assertSame(FakeIotDriver::class, $all['fake'] ?? null);
        foreach ($all as $class) $this->assertTrue(class_exists($class));
        $this->assertInstanceOf(FakeIotDriver::class, IotDriverRegistry::make($this->account()));

        $this->expectException(\InvalidArgumentException::class);
        IotDriverRegistry::make($this->account('tidak_ada'));
    }

    public function test_ingest_menyimpan_bacaan_dan_transisi_online(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $d = $this->device($this->account());

        Iot::ingest($d, ['temperature' => 31.5, 'mains' => true, 'door_open' => 'open', 'Bad Key' => 5, 'teks' => 'abc'], true);

        $rows = $this->readings($d->id);
        $this->assertCount(3, $rows);
        $this->assertEqualsCanonicalizing(['temperature', 'mains', 'door_open'], $rows->pluck('metric')->all());
        $d->refresh();
        $this->assertTrue($d->online);
        $this->assertSame(31.5, $d->value('temperature'));
        $this->assertSame(1.0, $d->value('door_open'));
        $this->assertSame('2026-12-08 10:00:00', $d->last_seen_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_events')->where('device_id', $d->id)->where('type', 'online')->count());

        Event::assertDispatched(IotReadingIngested::class, fn ($e) => $e->device->id === $d->id
            && $e->values['temperature'] === 31.5 && $e->previousValues === []);
        Event::assertDispatched(IotDeviceStatusChanged::class, fn ($e) => $e->device->id === $d->id && $e->online === true);

        // Nilai berikutnya: last_values digabung, previousValues = sebelumnya, tanpa event online baru.
        Iot::ingest($d, ['temperature' => 33], true);
        $d->refresh();
        $this->assertSame(33.0, $d->value('temperature'));
        $this->assertSame(1.0, $d->value('mains'));
        Event::assertDispatched(IotReadingIngested::class, fn ($e) => ($e->previousValues['temperature'] ?? null) == 31.5);
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_events')->where('device_id', $d->id)->where('type', 'online')->count());
    }

    public function test_offline_check_menandai_offline_sekali(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $a = $this->account();
        $old = $this->device($a, ['online' => 1, 'last_seen_at' => '2026-12-08 09:50:00']);
        $fresh = $this->device($a, ['online' => 1, 'last_seen_at' => '2026-12-08 09:58:00']);

        $this->assertGreaterThanOrEqual(1, Iot::offlineCheck());
        $this->assertFalse($old->refresh()->online);
        $this->assertTrue($fresh->refresh()->online);
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_events')->where('device_id', $old->id)->where('type', 'offline')->count());
        Event::assertDispatched(IotDeviceStatusChanged::class, fn ($e) => $e->device->id === $old->id && $e->online === false);

        // Sudah offline → tidak ada event ganda.
        Iot::offlineCheck();
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_events')->where('device_id', $old->id)->where('type', 'offline')->count());

        // Lewat artisan (saklar mati → no-op).
        Setting::set('iot_enabled', '0');
        $this->assertSame(0, Artisan::call('iot:offline-check'));
    }

    public function test_perintah_dicatat_dan_poll_ulang(): void
    {
        $a = $this->account();
        $d = $this->device($a, ['external_id' => 'relay-1']);
        FakeIotDriver::$pollResult = ['relay-1' => ['online' => true, 'values' => ['power_on' => 1]]];

        $r = Iot::command($d, 'on');
        $this->assertTrue($r['ok']);
        $this->assertSame([['relay-1', 'on']], FakeIotDriver::$commands);
        $cmd = DB::connection(self::CONN)->table('iot_commands')->where('device_id', $d->id)->first();
        $this->assertSame('ok', $cmd->status);
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_events')->where('device_id', $d->id)->where('type', 'command')->count());
        $this->assertSame(1.0, $d->refresh()->value('power_on'));    // poll ulang

        // Aksi tidak dikenal → gagal tanpa memanggil driver, tetap dicatat.
        $bad = Iot::command($d, 'meledak');
        $this->assertFalse($bad['ok']);
        $this->assertCount(1, FakeIotDriver::$commands);
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_commands')->where('device_id', $d->id)->where('status', 'failed')->count());

        // Driver melempar → ditangkap.
        FakeIotDriver::$throwOnCommand = true;
        $this->assertFalse(Iot::command($d, 'off')['ok']);
    }

    public function test_poll_akun_dan_backoff(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $a = $this->account();
        $d1 = $this->device($a, ['external_id' => 'p-1']);
        $d2 = $this->device($a, ['external_id' => 'p-2']);
        FakeIotDriver::$pollResult = [
            'p-1' => ['online' => true, 'values' => ['voltage' => 221.4, 'power' => 80]],
            'p-2' => ['online' => false, 'values' => ['voltage' => 1]],
        ];

        $r = Iot::pollAccount($a);
        $this->assertSame('ok', $r['status']);
        $this->assertSame(221.4, $d1->refresh()->value('voltage'));
        $this->assertTrue($d1->online);
        $this->assertFalse($d2->refresh()->online);
        $this->assertCount(0, $this->readings($d2->id));        // offline → nilai diabaikan

        // Error → backoff.
        FakeIotDriver::$pollError = 'Token kedaluwarsa';
        $r = Iot::pollAccount($a);
        $this->assertSame('failed', $r['status']);
        $a->refresh();
        $this->assertSame(1, $a->fail_count);
        $this->assertSame('Token kedaluwarsa', $a->last_error);
        $this->assertFalse(Iot::pollDue($a));
        Carbon::setTestNow('2026-12-08 10:02:00');
        $this->assertTrue(Iot::pollDue($a));

        // Pulih → reset.
        FakeIotDriver::$pollError = null;
        $this->assertSame('ok', Iot::pollAccount($a)['status']);
        $a->refresh();
        $this->assertSame(0, $a->fail_count);
        $this->assertNull($a->last_error);

        // Driver push dilewati.
        $this->assertSame('skipped', Iot::pollAccount($this->account('webhook'))['status']);

        // Artisan berjalan tanpa error.
        $this->assertSame(0, Artisan::call('iot:poll', ['--account' => $a->id]));
    }

    public function test_sinkron_perangkat_upsert_tanpa_hapus(): void
    {
        $a = $this->account();
        $manual = $this->device($a, ['external_id' => 'manual-1']);
        FakeIotDriver::$discover = [
            ['external_id' => 's-1', 'name' => 'Plug POP A', 'type' => 'plug', 'capabilities' => ['power_on', 'switch', 'power']],
            ['external_id' => 's-2', 'name' => 'Sensor', 'type' => 'tipe_aneh', 'capabilities' => ['temperature']],
        ];
        $r = Iot::syncDevices($a);
        $this->assertTrue($r['ok']);
        $this->assertSame(2, $r['created']);
        $this->assertSame('generic', IotDevice::on(self::CONN)->where('account_id', $a->id)->where('external_id', 's-2')->value('type'));

        // Admin mengganti nama + menambah pengaturan; sinkron ulang mempertahankannya dan menambah capability baru.
        $s1 = IotDevice::on(self::CONN)->where('account_id', $a->id)->where('external_id', 's-1')->first();
        $s1->forceFill(['name' => 'Nama Admin', 'capabilities' => ['power_on', 'switch', 'power', 'energy_divisor' => 1000]])->save();
        FakeIotDriver::$discover[0]['capabilities'][] = 'energy_kwh';
        $r = Iot::syncDevices($a);
        $this->assertSame(0, $r['created']);
        $this->assertSame(1, $r['updated']);
        $s1->refresh();
        $this->assertSame('Nama Admin', $s1->name);
        $this->assertSame(1000, $s1->capabilitySetting('energy_divisor'));
        $this->assertContains('energy_kwh', $s1->capabilityList());
        $this->assertNotNull(IotDevice::on(self::CONN)->find($manual->id));
        $this->assertNotNull($a->refresh()->last_sync_at);
    }

    public function test_rahasia_terenkripsi(): void
    {
        $a = $this->account();
        Iot::setSecrets($a, ['client_secret' => 'RAHASIA-123', 'password' => 'pw']);
        $raw = DB::connection(self::CONN)->table('iot_accounts')->where('id', $a->id)->value('secret');
        $this->assertStringNotContainsString('RAHASIA-123', (string) $raw);
        $a->refresh();
        $this->assertSame('RAHASIA-123', Iot::secret($a, 'client_secret'));
        $this->assertArrayNotHasKey('secret', $a->toArray());

        Iot::setSecrets($a, ['client_secret' => '', 'password' => null]);   // '' = tetap, null = hapus
        $a->refresh();
        $this->assertSame('RAHASIA-123', Iot::secret($a, 'client_secret'));
        $this->assertFalse(Iot::hasSecret($a, 'password'));
    }

    public function test_series_rollup_dan_retensi(): void
    {
        Carbon::setTestNow('2026-12-08 12:30:00');
        $d = $this->device($this->account(), ['type' => 'sensor_th']);
        Iot::ingest($d, ['temperature' => 30], true, Carbon::parse('2026-12-08 09:10:00'));
        Iot::ingest($d, ['temperature' => 34], true, Carbon::parse('2026-12-08 09:40:00'));
        Iot::ingest($d, ['temperature' => 28], true, Carbon::parse('2026-12-08 10:05:00'));
        Iot::ingest($d, ['temperature' => 40], true, Carbon::parse('2026-11-01 10:05:00'));  // > 14 hari

        $raw = Iot::series($d->id, 'temperature', Carbon::parse('2026-12-08 00:00:00'), now());
        $this->assertSame([30.0, 34.0, 28.0], array_column($raw, 'v'));

        $r = Iot::rollup();
        $this->assertGreaterThanOrEqual(1, $r['devices']);
        $h = DB::connection(self::CONN)->table('iot_readings_hourly')->where('device_id', $d->id)->where('hour', '2026-12-08 09:00:00')->first();
        $this->assertEquals(32.0, $h->avg);
        $this->assertEquals(30.0, $h->min);
        $this->assertEquals(34.0, $h->max);
        $this->assertEquals(34.0, $h->last);
        $this->assertSame(2, (int) $h->samples);

        // Rollup ulang idempoten.
        Iot::rollup();
        $this->assertSame(1, DB::connection(self::CONN)->table('iot_readings_hourly')->where('device_id', $d->id)->where('hour', '2026-12-08 09:00:00')->count());

        $hourly = Iot::series($d->id, 'temperature', Carbon::parse('2026-12-05 00:00:00'), now());
        $this->assertSame([32.0, 28.0], array_column($hourly, 'v'));

        $p = Iot::prune();
        $this->assertGreaterThanOrEqual(1, $p['raw']);
        $this->assertSame(3, $this->readings($d->id)->count());
    }

    public function test_webhook_publik(): void
    {
        $a = $this->account('webhook');
        $d = $this->device($a, ['type' => 'sensor_th', 'capabilities' => json_encode(['temperature', 'humidity'])]);
        $token = Iot::ensureHookToken($d);
        $this->assertSame(40, strlen($token));
        $this->assertStringEndsWith('/api/iot/hook/' . $token, Iot::hookUrl($d));

        $this->postJson('/api/iot/hook/' . $token, ['values' => ['temperature' => 29.5, 'humidity' => '71']])
            ->assertOk()->assertJson(['ok' => true, 'accepted' => 2]);
        $d->refresh();
        $this->assertTrue($d->online);
        $this->assertSame(71.0, $d->value('humidity'));

        // Datar + GET query (Shelly actions).
        $this->postJson('/api/iot/hook/' . $token, ['temperature' => 30])->assertOk();
        $this->get('/api/iot/hook/' . $token . '?door_open=1')->assertOk();
        $this->assertSame(1.0, $d->refresh()->value('door_open'));

        $this->postJson('/api/iot/hook/' . $token, ['teks' => 'abc'])->assertStatus(422);
        $this->postJson('/api/iot/hook/' . str_repeat('x', 40), ['temperature' => 1])->assertNotFound();

        Setting::set('iot_enabled', '0');
        $this->postJson('/api/iot/hook/' . $token, ['temperature' => 1])->assertStatus(503);
    }

    public function test_webhook_perusahaan_b(): void
    {
        if (CompanyContext::singleCompany() || !Iot::ready('mysql_b')) $this->markTestSkipped('Mode satu perusahaan.');
        $a = $this->account('webhook', 'mysql_b');
        $token = IotDevice::newHookToken();
        $d = $this->device($a, ['hook_token' => $token], 'mysql_b');

        $this->postJson('/api/iot/hook/' . $token, ['mains' => 0])->assertOk();
        $this->assertCount(1, $this->readings($d->id, 'mysql_b'));
        $this->assertSame(0.0, IotDevice::on('mysql_b')->find($d->id)->value('mains'));
        $this->assertSame('mysql', DB::getDefaultConnection());
    }
}

/** Driver palsu untuk tes (kunci 'fake'). */
class FakeIotDriver implements IotDriver
{
    public static array $pollResult = [];
    public static ?string $pollError = null;
    public static array $discover = [];
    public static array $commands = [];
    public static bool $throwOnCommand = false;

    public function __construct(protected IotAccount $account) {}

    public static function reset(): void
    {
        self::$pollResult = [];
        self::$pollError = null;
        self::$discover = [];
        self::$commands = [];
        self::$throwOnCommand = false;
    }

    public static function key(): string { return 'fake'; }
    public static function label(): string { return 'Palsu'; }
    public static function configFields(): array
    {
        return [['key' => 'region', 'label' => 'Region', 'type' => 'text', 'secret' => false, 'required' => false]];
    }

    public function testConnection(): array { return ['ok' => true, 'message' => 'ok']; }

    public function discover(): array { return self::$discover; }

    public function poll(Collection $devices): array
    {
        if (self::$pollError) {
            $this->account->last_error = self::$pollError;
            return [];
        }
        return array_intersect_key(self::$pollResult, array_flip($devices->pluck('external_id')->all()));
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        if (self::$throwOnCommand) throw new \RuntimeException('putus');
        self::$commands[] = [$device->external_id, $action];
        return ['ok' => true, 'message' => 'Terkirim'];
    }

    public function supportsPolling(): bool { return true; }
}
