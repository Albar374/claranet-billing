<?php

namespace Tests\Feature;

use App\AppModules\Registry;
use App\AppModules\Trafik\UplinkTrafficModule;
use App\Http\Controllers\Features\TrafficDashboardController as TD;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Traffic\UplinkInterface;
use App\Support\Features\Traffic\UplinkTraffic;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MONITORING TRAFIK UPLINK — dashboard: saran upgrade, halaman overview/interface/POP, ekspor,
 * fitur mati, izin, partial Laba per POP, modul aplikasi staf. Data disemai langsung ke tabel CONTRACT T.
 */
class TrafficDashboardTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            DB::setDefaultConnection(self::CONN);
            try { (require $app->databasePath('migrations/2026_12_05_110000_create_uplink_traffic_tables.php'))->up(); } catch (\Throwable) {}
            DB::setDefaultConnection($original);
            foreach (['2026_12_05_110100_add_traffic_setup_permissions.php', '2026_12_05_140000_add_traffic_dashboard_permissions.php'] as $f) {
                try { (require $app->databasePath('migrations/' . $f))->up(); } catch (\Throwable) {}
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!UplinkTraffic::ready()) $this->markTestSkipped('Tabel uplink_* belum ada.');
        Setting::set('traffic_enabled', '1');
        Setting::set('traffic_warn_percent', '80');
        Setting::set('traffic_critical_percent', '95');
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'trf_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    /** POP + router + interface uplink. */
    private function uplink(string $label, ?int $capacity, ?int $popId = null): array
    {
        $db = DB::connection(self::CONN);
        $ts = ['created_at' => now(), 'updated_at' => now()];
        $sfx = ' ' . substr(uniqid(), -5);
        $popId ??= $db->table('pops')->insertGetId(['name' => 'POP Trafik' . $sfx] + $ts);
        $router = $db->table('network_routers')->insertGetId(['name' => 'Router Trafik' . $sfx, 'pop_id' => $popId] + $ts);
        $iface = $db->table('uplink_interfaces')->insertGetId([
            'router_id' => $router, 'interface_name' => 'ether1', 'label' => $label . $sfx, 'pop_id' => $popId,
            'capacity_mbps' => $capacity, 'direction_hint' => 'wan', 'is_active' => 1,
        ] + $ts);
        return ['pop' => $popId, 'router' => $router, 'iface' => $iface, 'label' => $label . $sfx];
    }

    /** Sampel per menit selama $minutes terakhir dengan laju tetap (Mbps). */
    private function samples(int $iface, int $minutes, float $rxMbps, float $txMbps): void
    {
        $rows = [];
        for ($i = $minutes; $i >= 1; $i--) {
            $rows[] = [
                'interface_id' => $iface, 'sampled_at' => now()->subMinutes($i),
                'rx_bps' => (int) ($rxMbps * 1e6), 'tx_bps' => (int) ($txMbps * 1e6),
                'rx_bytes_total' => 0, 'tx_bytes_total' => 0,
            ];
        }
        DB::connection(self::CONN)->table('uplink_traffic_samples')->insert($rows);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_saran_upgrade(): void
    {
        $this->assertNull(TD::advice(['capacity_mbps' => null, 'p95_mbps' => 50.0, 'status' => 'unknown']));

        $ok = TD::advice(['capacity_mbps' => 1000, 'p95_mbps' => 200.0, 'utilization_p95_pct' => 20.0,
            'trend_mbps_per_month' => 5.0, 'days_to_full' => 3000, 'status' => 'ok']);
        $this->assertFalse($ok['needed']);
        $this->assertNull($ok['recommended_mbps']);

        // p95 85 + tren 5/bulan × 6 = 115 → butuh ≥ 164,3 Mbps (target 70%) → langkah standar 200.
        $warn = TD::advice(['capacity_mbps' => 100, 'p95_mbps' => 85.0, 'utilization_p95_pct' => 85.0,
            'trend_mbps_per_month' => 5.0, 'days_to_full' => 90, 'status' => 'warn']);
        $this->assertTrue($warn['needed']);
        $this->assertSame(200, $warn['recommended_mbps']);
        $this->assertEqualsWithDelta(115.0, $warn['projected_mbps'], 0.01);
        $this->assertCount(3, $warn['reasons']);

        // Hanya perkiraan penuh dekat (utilisasi rendah) tetap memicu saran, dan selalu > kapasitas sekarang.
        $soon = TD::advice(['capacity_mbps' => 100, 'p95_mbps' => 40.0, 'utilization_p95_pct' => 40.0,
            'trend_mbps_per_month' => 0.0, 'days_to_full' => 100, 'status' => 'ok']);
        $this->assertTrue($soon['needed']);
        $this->assertGreaterThan(100, $soon['recommended_mbps']);

        $this->assertSame('1,25 Gbps', TD::mbps(1250));
        $this->assertSame('85,0 Mbps', TD::mbps(85));
    }

    public function test_halaman_ekspor_dan_partial_laba(): void
    {
        $a = $this->uplink('Uplink Padat', 100);
        $b = $this->uplink('Uplink Lega', 1000, $a['pop']);
        $c = $this->uplink('Uplink Tanpa Kapasitas', null);
        $this->samples($a['iface'], 60, 90, 10);   // p95 90 Mbps / 100 → 90% → Waspada
        $this->samples($b['iface'], 60, 100, 20);  // 10% → Normal

        $this->actingAs($this->user('Administrator'));
        $this->get(route('traffic.index'))->assertOk()
            ->assertSee($a['label'])->assertSee($b['label'])->assertSee($c['label'])
            ->assertSee('Saran Upgrade')->assertSee('Waspada')
            ->assertSee('150,0 Mbps'); // 90 / 0,7 = 128,6 → langkah 150
        $this->get(route('traffic.index', ['status' => 'ok']))->assertOk()->assertSee($b['label'])->assertDontSee($c['label']);
        $this->get(route('traffic.index', ['pop' => $a['pop']]))->assertOk()->assertSee($a['label'])->assertDontSee($c['label']);

        foreach (array_keys(TD::RANGES) as $range) {
            $this->get(route('traffic.show', ['interface' => $a['iface'], 'range' => $range]))->assertOk()
                ->assertSee($a['label'])->assertSee('trafficChart');
        }
        $this->get(route('traffic.show', ['interface' => 999999999]))->assertNotFound();

        $this->get(route('traffic.pop', ['pop' => $a['pop']]))->assertOk()
            ->assertSee($a['label'])->assertSee($b['label'])->assertSee('trafficPopChart');

        $res = $this->get(route('traffic.export'));
        $res->assertOk();
        $this->assertStringContainsString('trafik-uplink-', (string) $res->headers->get('content-disposition'));

        // Partial di detail Laba per POP.
        $html = view('features.traffic.dashboard._profit-pop', ['popId' => $a['pop']])->render();
        $this->assertStringContainsString('Trafik Uplink POP', $html);
        $this->assertStringContainsString($a['label'], $html);

        // Modul aplikasi staf.
        $this->assertSame(UplinkTrafficModule::class, Registry::map()['trafik-uplink'] ?? null);
        $module = new UplinkTrafficModule();
        $row = $module->row(UplinkInterface::query()->findOrFail($a['iface']));
        $this->assertSame('warning', $row['badge']['tone']);
        $this->assertStringContainsString('Waspada', $row['badge']['label']);
        $this->assertFalse($module->canWrite(auth()->user()));
    }

    public function test_fitur_mati_dan_izin(): void
    {
        $a = $this->uplink('Uplink Mati', 100);
        $this->samples($a['iface'], 10, 50, 5);

        // Tanpa izin → ditolak.
        $this->actingAs($this->user('Staf Uji Tanpa Izin Trafik'));
        $this->get(route('traffic.index'))->assertRedirect(route('dashboard'));
        $this->assertSame('', trim(view('features.traffic.dashboard._profit-pop', ['popId' => $a['pop']])->render()));

        // Fitur mati → halaman info, detail dialihkan, partial & modul tersembunyi.
        $this->app['auth']->forgetGuards();
        $admin = $this->user('Administrator');
        $this->actingAs($admin);
        Setting::set('traffic_enabled', '0');
        $this->get(route('traffic.index'))->assertOk()->assertSee('sedang nonaktif')->assertDontSee($a['label']);
        $this->get(route('traffic.show', $a['iface']))->assertRedirect(route('traffic.index'));
        $this->get(route('traffic.pop', $a['pop']))->assertRedirect(route('traffic.index'));
        $this->assertSame('', trim(view('features.traffic.dashboard._profit-pop', ['popId' => $a['pop']])->render()));
        $this->assertFalse((new UplinkTrafficModule())->canView($admin));
    }
}
