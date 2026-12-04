<?php

namespace Tests\Feature;

use App\Models\MikrotikDevice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Traffic\RouterOsClient;
use App\Support\Features\Traffic\TrafficCollector;
use App\Support\Features\Traffic\UplinkInterface;
use App\Support\Features\Traffic\UplinkTraffic;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MONITORING TRAFIK UPLINK (collector & setup): bps dari selisih counter (baseline, wrap 32-bit, reset),
 * router tak terjangkau dilewati, fitur mati = no-op, peringatan ambang dedup per hari, rollup/retensi,
 * API CONTRACT T (series/summary/interfaces), halaman setup & izin.
 */
class TrafficCollectTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private static bool $tablesReady = false;

    private TrafficFakeClient $client;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $app->databasePath('migrations/2026_12_05_110000_create_uplink_traffic_tables.php'))->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_12_05_110100_add_traffic_setup_permissions.php'))->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!UplinkTraffic::ready()) $this->markTestSkipped('Tabel uplink_* belum ada.');
        foreach ([
            'traffic_enabled' => '1', 'traffic_alert_enabled' => '1', 'traffic_warn_percent' => '80',
            'traffic_critical_percent' => '95', 'traffic_alert_minutes' => '3', 'traffic_wa_numbers' => '',
            'traffic_raw_days' => '7', 'traffic_hourly_days' => '400', 'traffic_router_timeout' => '5', 'traffic_run_budget' => '45',
        ] as $k => $v) Setting::set($k, $v);
        $this->client = new TrafficFakeClient();
        $this->instance(RouterOsClient::class, $this->client);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function device(string $host = '192.0.2.10'): MikrotikDevice
    {
        $id = DB::connection(self::CONN)->table('mikrotik_devices')->insertGetId([
            'name' => 'MT Trafik ' . substr(uniqid(), -5), 'host' => $host, 'port' => 8728,
            'username' => 'api', 'password' => 'x', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return MikrotikDevice::on(self::CONN)->findOrFail($id);
    }

    private function router(): int
    {
        $db = DB::connection(self::CONN);
        $ts = ['created_at' => now(), 'updated_at' => now()];
        $pop = $db->table('pops')->insertGetId(['name' => 'POP Uji ' . substr(uniqid(), -5)] + $ts);
        return $db->table('network_routers')->insertGetId(['name' => 'Router Uji ' . substr(uniqid(), -5), 'pop_id' => $pop] + $ts);
    }

    private function uplink(MikrotikDevice $d, string $name = 'ether1', ?int $capacity = 100): UplinkInterface
    {
        $router = $this->router();
        return UplinkInterface::query()->create([
            'router_id' => $router, 'mikrotik_device_id' => $d->id, 'device_connection' => self::CONN,
            'interface_name' => $name, 'label' => 'Uplink ' . $name, 'pop_id' => DB::connection(self::CONN)->table('network_routers')->where('id', $router)->value('pop_id'),
            'capacity_mbps' => $capacity, 'direction_hint' => 'wan', 'is_active' => true,
        ]);
    }

    private function samples(int $ifaceId): \Illuminate\Support\Collection
    {
        return DB::connection(self::CONN)->table('uplink_traffic_samples')->where('interface_id', $ifaceId)->orderBy('sampled_at')->get();
    }

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'tr_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function notifCount(int $userId): int
    {
        return DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $userId)->where('type', TrafficCollector::STAFF_NOTIF_TYPE)->count();
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_delta_wrap_reset_dan_rates(): void
    {
        $this->assertSame(500, TrafficCollector::delta(1000, 1500));
        // Wrap 32-bit: 4294967000 → 704 = 296 + 704 = 1000.
        $this->assertSame(1000, TrafficCollector::delta(4294967000, 704));
        // Reset (reboot / clear counters) pada counter 64-bit besar → null.
        $this->assertNull(TrafficCollector::delta(90_000_000_000, 1234));
        // Counter kecil turun → reset, bukan wrap.
        $this->assertNull(TrafficCollector::delta(100_000, 50));

        $t0 = Carbon::parse('2026-12-05 10:00:00');
        $this->assertNull(TrafficCollector::rates(null, null, null, 100, 100, $t0));                       // baseline pertama
        $this->assertNull(TrafficCollector::rates(0, 0, $t0, 100, 100, $t0->copy()->addSeconds(2)));         // jeda terlalu pendek
        $this->assertNull(TrafficCollector::rates(0, 0, $t0, 100, 100, $t0->copy()->addMinutes(20)));        // jeda terlalu panjang
        $r = TrafficCollector::rates(1_000, 2_000, $t0, 1_000 + 75_000_000, 2_000 + 7_500_000, $t0->copy()->addMinute());
        $this->assertSame(['rx_bps' => 10_000_000, 'tx_bps' => 1_000_000], $r);
    }

    public function test_collect_baseline_lalu_sampel_dan_counter_reset(): void
    {
        $d = $this->device();
        $u = $this->uplink($d);
        $t0 = Carbon::parse('2026-12-05 10:00:00');

        Carbon::setTestNow($t0);
        $this->client->counters = ['ether1' => ['rx' => 1_000_000, 'tx' => 500_000]];
        Artisan::call('traffic:collect');
        $this->assertCount(0, $this->samples($u->id));
        $u->refresh();
        $this->assertSame(1_000_000, $u->last_rx_bytes);
        $this->assertNull($u->last_error);

        // +60 dtk: RX +75 MB (10 Mbps), TX +7,5 MB (1 Mbps).
        Carbon::setTestNow($t0->copy()->addMinute());
        $this->client->counters = ['ether1' => ['rx' => 76_000_000, 'tx' => 8_000_000]];
        Artisan::call('traffic:collect');
        $s = $this->samples($u->id);
        $this->assertCount(1, $s);
        $this->assertSame(10_000_000, (int) $s[0]->rx_bps);
        $this->assertSame(1_000_000, (int) $s[0]->tx_bps);
        $this->assertSame(76_000_000, (int) $s[0]->rx_bytes_total);

        // Router reboot → counter kembali kecil: hanya baseline baru, tanpa sampel liar.
        Carbon::setTestNow($t0->copy()->addMinutes(2));
        $this->client->counters = ['ether1' => ['rx' => 10, 'tx' => 10]];
        Artisan::call('traffic:collect');
        $this->assertCount(1, $this->samples($u->id));
        $this->assertSame(10, $u->refresh()->last_rx_bytes);

        // Interface hilang dari router → last_error, tanpa sampel.
        Carbon::setTestNow($t0->copy()->addMinutes(3));
        $this->client->counters = [];
        Artisan::call('traffic:collect');
        $this->assertCount(1, $this->samples($u->id));
        $this->assertStringContainsString('ether1', (string) $u->refresh()->last_error);
    }

    public function test_router_tak_terjangkau_dilewati_router_lain_tetap_jalan(): void
    {
        $down = $this->device('192.0.2.66');
        $up = $this->device('192.0.2.20');
        $uDown = $this->uplink($down, 'ether1');
        $uUp = $this->uplink($up, 'sfp1');
        $this->client->unreachableHosts = ['192.0.2.66'];
        $this->client->counters = ['ether1' => ['rx' => 1, 'tx' => 1], 'sfp1' => ['rx' => 1000, 'tx' => 1000]];

        $r = TrafficCollector::collect();
        $this->assertSame(1, $r['unreachable']);
        $this->assertSame(1, $r['baseline']);
        $this->assertStringContainsString('tidak merespon', (string) $uDown->refresh()->last_error);
        $this->assertNull($uDown->last_rx_bytes);
        $this->assertSame(1000, $uUp->refresh()->last_rx_bytes);
        $this->assertNull($uUp->last_error);
        // Satu koneksi per router (bukan per interface).
        $this->assertSame(2, $this->client->connects);
    }

    public function test_fitur_mati_tidak_mengambil_data(): void
    {
        $u = $this->uplink($this->device());
        Setting::set('traffic_enabled', '0');
        $this->client->counters = ['ether1' => ['rx' => 5, 'tx' => 5]];
        Artisan::call('traffic:collect');
        $this->assertSame(0, $this->client->connects);
        $this->assertNull($u->refresh()->last_rx_bytes);
        $this->assertFalse(UplinkTraffic::enabled());

        // Uji manual (force) tetap bisa dari halaman setup.
        TrafficCollector::collect(null, true, [$u->id]);
        $this->assertSame(5, $u->refresh()->last_rx_bytes);
    }

    public function test_peringatan_ambang_dedup_per_hari(): void
    {
        $admin = $this->user('Administrator');
        $u = $this->uplink($this->device(), 'ether1', 10); // 10 Mbps
        $now = Carbon::parse('2026-12-05 20:00:00');
        Carbon::setTestNow($now);
        $ins = function (float $mbps) use ($u, $now) {
            $rows = [];
            for ($i = 2; $i >= 0; $i--) {
                $rows[] = ['interface_id' => $u->id, 'sampled_at' => $now->copy()->subMinutes($i), 'rx_bps' => (int) ($mbps * 1e6),
                    'tx_bps' => 100_000, 'rx_bytes_total' => 0, 'tx_bytes_total' => 0];
            }
            DB::connection(self::CONN)->table('uplink_traffic_samples')->insert($rows);
        };

        $ins(8.5); // 85% → warn
        $this->assertTrue(TrafficCollector::checkAlert($u->refresh(), $now));
        $this->assertSame(1, $this->notifCount($admin->id));
        $this->assertSame('warn', $u->refresh()->last_alert_level);
        // Level sama, hari sama → tidak dikirim ulang.
        $this->assertFalse(TrafficCollector::checkAlert($u, $now));
        $this->assertSame(1, $this->notifCount($admin->id));

        // Naik ke kritis (rata-rata 3 menit ≥ 95%) → dikirim sekali.
        DB::connection(self::CONN)->table('uplink_traffic_samples')->where('interface_id', $u->id)->update(['rx_bps' => 9_800_000]);
        $this->assertTrue(TrafficCollector::checkAlert($u->refresh(), $now));
        $this->assertSame(2, $this->notifCount($admin->id));
        $this->assertFalse(TrafficCollector::checkAlert($u->refresh(), $now));

        // Hari berikutnya → boleh lagi.
        $next = $now->copy()->addDay();
        DB::connection(self::CONN)->table('uplink_traffic_samples')->where('interface_id', $u->id)->update(['sampled_at' => $next->copy()->subMinute()]);
        $this->assertTrue(TrafficCollector::checkAlert($u->refresh(), $next));
        $this->assertSame(3, $this->notifCount($admin->id));

        // Peringatan dimatikan / tanpa kapasitas → tidak ada.
        Setting::set('traffic_alert_enabled', '0');
        $this->assertFalse(TrafficCollector::checkAlert($u->refresh(), $next->copy()->addDay()));
    }

    public function test_rollup_retensi_dan_contract_t(): void
    {
        $u = $this->uplink($this->device(), 'ether1', 100);
        $now = Carbon::parse('2026-12-05 12:30:00');
        Carbon::setTestNow($now);
        $db = DB::connection(self::CONN);

        // Jam 10:00 — 20 sampel: 19 × 10 Mbps + 1 × 90 Mbps; jam 11:00 — 20 × 20 Mbps; jam berjalan 12:xx — 5 × 30 Mbps.
        $rows = [];
        for ($i = 0; $i < 20; $i++) {
            $rows[] = ['interface_id' => $u->id, 'sampled_at' => Carbon::parse('2026-12-05 10:00:00')->addMinutes($i * 3),
                'rx_bps' => $i === 7 ? 90_000_000 : 10_000_000, 'tx_bps' => 1_000_000, 'rx_bytes_total' => 0, 'tx_bytes_total' => 0];
            $rows[] = ['interface_id' => $u->id, 'sampled_at' => Carbon::parse('2026-12-05 11:00:00')->addMinutes($i * 3),
                'rx_bps' => 20_000_000, 'tx_bps' => 2_000_000, 'rx_bytes_total' => 0, 'tx_bytes_total' => 0];
        }
        for ($i = 0; $i < 5; $i++) {
            $rows[] = ['interface_id' => $u->id, 'sampled_at' => Carbon::parse('2026-12-05 12:00:00')->addMinutes($i * 5),
                'rx_bps' => 30_000_000, 'tx_bps' => 3_000_000, 'rx_bytes_total' => 0, 'tx_bytes_total' => 0];
        }
        // Sampel kedaluwarsa (> 7 hari) → dihapus oleh retensi.
        $rows[] = ['interface_id' => $u->id, 'sampled_at' => $now->copy()->subDays(9), 'rx_bps' => 1, 'tx_bps' => 1, 'rx_bytes_total' => 0, 'tx_bytes_total' => 0];
        $db->table('uplink_traffic_samples')->insert($rows);
        // Rollup kedaluwarsa (> 400 hari).
        $db->table('uplink_traffic_hourly')->insert(['interface_id' => $u->id, 'hour' => $now->copy()->subDays(401)->startOfHour(), 'samples' => 1]);

        Artisan::call('traffic:rollup');
        $h = $db->table('uplink_traffic_hourly')->where('interface_id', $u->id)->orderBy('hour')->get();
        $this->assertCount(2, $h); // 10:00 & 11:00 (jam berjalan belum di-rollup; yang lama terhapus)
        $this->assertSame('2026-12-05 10:00:00', Carbon::parse($h[0]->hour)->format('Y-m-d H:i:s'));
        $this->assertSame(14_000_000, (int) $h[0]->avg_rx_bps);   // (19×10 + 90) / 20
        $this->assertSame(90_000_000, (int) $h[0]->max_rx_bps);
        $this->assertSame(10_000_000, (int) $h[0]->p95_rx_bps);   // nearest-rank p95 dari 20 nilai = nilai ke-19
        $this->assertSame(20, (int) $h[0]->samples);
        $this->assertSame(0, $db->table('uplink_traffic_samples')->where('interface_id', $u->id)->where('sampled_at', '<', $now->copy()->subDays(7))->count());

        // Idempoten.
        Artisan::call('traffic:rollup');
        $this->assertSame(2, $db->table('uplink_traffic_hourly')->where('interface_id', $u->id)->count());

        // series raw (≤ 48 jam) & hourly (jam berjalan dihitung dari sampel mentah).
        $raw = UplinkTraffic::series($u->id, $now->copy()->subHours(3), $now);
        $this->assertCount(45, $raw);
        $this->assertSame(['t', 'rx_bps', 'tx_bps'], array_keys($raw[0]));
        $hourly = UplinkTraffic::series($u->id, $now->copy()->subDays(3), $now);
        $this->assertCount(3, $hourly);
        $this->assertSame(30_000_000, $hourly[2]['rx_bps']);
        $this->assertCount(3, UplinkTraffic::series($u->id, $now->copy()->subHours(3), $now, 'hourly'));

        $s = UplinkTraffic::summary($u->id, 30);
        $this->assertSame(['capacity_mbps', 'peak_mbps', 'p95_mbps', 'avg_mbps', 'utilization_p95_pct', 'trend_mbps_per_month', 'days_to_full', 'status'], array_keys($s));
        $this->assertSame(100, $s['capacity_mbps']);
        $this->assertEqualsWithDelta(90.0, $s['peak_mbps'], 0.01);
        $this->assertEqualsWithDelta(30.0, $s['p95_mbps'], 0.01);
        $this->assertEqualsWithDelta(30.0, $s['utilization_p95_pct'], 0.01);
        $this->assertSame('ok', $s['status']);
        $this->assertNull($s['days_to_full']);   // < 3 hari data → tanpa tren

        // Tanpa kapasitas → unknown; interface tak ada → unknown.
        $u->forceFill(['capacity_mbps' => null])->save();
        $this->assertSame('unknown', UplinkTraffic::summary($u->id)['status']);
        $this->assertSame('unknown', UplinkTraffic::summary(999999999)['status']);

        // interfaces(): aktif saja, router & pop dimuat, filter POP.
        $list = UplinkTraffic::interfaces($u->pop_id);
        $this->assertSame([$u->id], $list->pluck('id')->all());
        $this->assertTrue($list->first()->relationLoaded('router'));
        $this->assertTrue($list->first()->relationLoaded('pop'));
        $u->forceFill(['is_active' => false])->save();
        $this->assertCount(0, UplinkTraffic::interfaces($u->pop_id));
    }

    public function test_tren_dan_hari_sampai_penuh(): void
    {
        $u = $this->uplink($this->device(), 'ether1', 100);
        $now = Carbon::parse('2026-12-20 12:00:00');
        Carbon::setTestNow($now);
        // 10 hari, p95 harian naik 2 Mbps/hari dari 40 → 58 Mbps.
        $rows = [];
        for ($d = 9; $d >= 0; $d--) {
            $v = (40 + (9 - $d) * 2) * 1_000_000;
            $rows[] = ['interface_id' => $u->id, 'hour' => $now->copy()->subDays($d)->setTime(10, 0), 'avg_rx_bps' => $v, 'avg_tx_bps' => 0,
                'max_rx_bps' => $v, 'max_tx_bps' => 0, 'p95_rx_bps' => $v, 'p95_tx_bps' => 0, 'samples' => 60];
        }
        DB::connection(self::CONN)->table('uplink_traffic_hourly')->insert($rows);
        $s = UplinkTraffic::summary($u->id, 30);
        $this->assertEqualsWithDelta(60.0, $s['trend_mbps_per_month'], 0.01);
        $this->assertNotNull($s['days_to_full']);
        $this->assertGreaterThan(0, $s['days_to_full']);
        $this->assertLessThan(30, $s['days_to_full']);
    }

    public function test_halaman_setup_dan_izin(): void
    {
        $d = $this->device();
        $router = $this->router();
        $this->client->ifaces = [
            ['name' => 'ether1', 'type' => 'ether', 'running' => true, 'disabled' => false, 'comment' => 'ISP A', 'rx_bytes' => 1, 'tx_bytes' => 1],
            ['name' => 'sfp1', 'type' => 'ether', 'running' => false, 'disabled' => false, 'comment' => '', 'rx_bytes' => 0, 'tx_bytes' => 0],
        ];
        $this->actingAs($this->user('Administrator'));

        $this->get(route('traffic-setup.index'))->assertOk()->assertSee('Setup Trafik Uplink');
        $this->getJson(route('traffic-setup.discover', ['device' => 'mysql:' . $d->id]))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('interfaces.0.name', 'ether1');
        $this->getJson(route('traffic-setup.discover', ['device' => 'mysql:999999999']))->assertStatus(422);

        $this->post(route('traffic-setup.store'), [
            'device' => 'mysql:' . $d->id, 'router_id' => $router, 'interface_name' => 'ether1', 'label' => 'Uplink Uji',
            'capacity_mbps' => 500, 'direction_hint' => 'wan', 'is_active' => 1,
        ])->assertRedirect(route('traffic-setup.index'));
        $u = UplinkInterface::query()->where('mikrotik_device_id', $d->id)->where('interface_name', 'ether1')->firstOrFail();
        $this->assertSame(500, $u->capacity_mbps);
        $this->assertSame(self::CONN, $u->device_connection);
        // POP otomatis mengikuti router peta.
        $this->assertSame((int) DB::connection(self::CONN)->table('network_routers')->where('id', $router)->value('pop_id'), $u->pop_id);

        // Duplikat ditolak.
        $this->post(route('traffic-setup.store'), [
            'device' => 'mysql:' . $d->id, 'router_id' => $router, 'interface_name' => 'ether1', 'direction_hint' => 'wan',
        ])->assertSessionHas('error');
        $this->assertSame(1, UplinkInterface::query()->where('mikrotik_device_id', $d->id)->count());

        $this->get(route('traffic-setup.edit', $u->id))->assertOk()->assertSee('Uplink Uji');
        $this->put(route('traffic-setup.update', $u->id), [
            'device' => 'mysql:' . $d->id, 'router_id' => $router, 'interface_name' => 'sfp1', 'label' => 'Uplink Baru',
            'capacity_mbps' => 1000, 'direction_hint' => 'wan', 'warn_percent' => 70, 'is_active' => 1,
        ])->assertRedirect(route('traffic-setup.index'));
        $u->refresh();
        $this->assertSame('sfp1', $u->interface_name);
        $this->assertSame(70, $u->effectiveWarnPercent());

        $this->client->counters = ['sfp1' => ['rx' => 123, 'tx' => 456]];
        $this->post(route('traffic-setup.test', $u->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(123, $u->refresh()->last_rx_bytes);

        $this->put(route('traffic-setup.settings.update'), [
            'traffic_enabled' => '0', 'traffic_alert_enabled' => '1', 'traffic_warn_percent' => 75, 'traffic_critical_percent' => 90,
            'traffic_alert_minutes' => 5, 'traffic_wa_numbers' => '', 'traffic_raw_days' => 5, 'traffic_hourly_days' => 365,
            'traffic_router_timeout' => 4, 'traffic_run_budget' => 40,
        ])->assertRedirect();
        $this->assertFalse(UplinkTraffic::enabled());
        $this->assertSame(75, UplinkTraffic::warnPercent());
        $this->assertSame(5, UplinkTraffic::rawDays());

        $this->delete(route('traffic-setup.destroy', $u->id))->assertRedirect(route('traffic-setup.index'));
        $this->assertNull(UplinkInterface::query()->find($u->id));

        $this->actingAs($this->user('Staf Uji Tanpa Izin Trafik'));
        $this->get(route('traffic-setup.index'))->assertRedirect(route('dashboard'));
    }
}

/** RouterOS palsu: counter & daftar interface ditentukan tes; host tertentu bisa dibuat tak terjangkau. */
class TrafficFakeClient extends RouterOsClient
{
    public array $counters = [];
    public array $ifaces = [];
    public array $unreachableHosts = [];
    public int $connects = 0;
    private bool $open = false;

    public function connect(MikrotikDevice $device, int $timeoutSeconds = 5): bool
    {
        $this->connects++;
        $this->lastError = null;
        if (in_array($device->host, $this->unreachableHosts, true)) {
            $this->lastError = "tidak merespon dalam {$timeoutSeconds} dtk ({$device->host}:8728)";
            $this->open = false;
            return false;
        }
        $this->open = true;
        return true;
    }

    public function disconnect(): void
    {
        $this->open = false;
    }

    public function interfaces(): array
    {
        return $this->open ? $this->ifaces : [];
    }

    public function counters(array $names): array
    {
        if (!$this->open) return [];
        return array_intersect_key($this->counters, array_flip($names));
    }
}
