<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\RadiusService;
use App\Support\Features\Ipam\Ipam;
use App\Support\Features\Ipam\IpRange;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * IPAM: parsing rentang pool, pemakaian pool (IP tetap ∪ sesi RADIUS), deteksi konflik
 * (duplikat, statis di dalam pool, dipakai sesi lain, di luar pool), halaman & izin. Baca-saja.
 */
class IpamTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_29_140100_add_network_ops_permissions.php');
            try { (require $file)->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('ipam_enabled', '1');
        Setting::set('ipam_warn_pct', '80');
        Ipam::flush();
    }

    protected function tearDown(): void
    {
        Ipam::flush();
        parent::tearDown();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function pool(string $name, string $ranges): int
    {
        return DB::connection(self::CONN)->table('ip_pools')->insertGetId([
            'name' => $name . ' ' . substr(uniqid(), -6), 'ranges' => $ranges,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function cust(?string $ip, string $type, ?string $user = null, array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, array_merge([
            'ip_address' => $ip, 'connection_type' => $type,
            'pppoe_username' => $user,
        ], $attrs));
    }

    /** @param array<string,string> $sessions username => IP */
    private function fakeRadius(?array $sessions): void
    {
        $this->instance(RadiusService::class, new IpamFakeRadius($sessions));
        Ipam::flush();
    }

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'ipam_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function conflictsFor(string $ip, ?string $type = null): array
    {
        return array_values(array_filter(Ipam::conflicts(self::CONN),
            fn ($c) => $c['ip'] === $ip && ($type === null || $c['type'] === $type)));
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_parse_rentang_pool(): void
    {
        $iv = IpRange::parse('10.9.0.1-10.9.0.10, 10.9.1.0/30, 10.9.0.5, salah, 10.9.0.20-10.9.0.19');
        $this->assertSame(12, IpRange::size($iv));                // 10 + 2 host /30 (alamat 10.9.0.5 sudah termasuk)
        $this->assertTrue(IpRange::contains($iv, IpRange::toLong('10.9.1.2')));
        $this->assertFalse(IpRange::contains($iv, IpRange::toLong('10.9.1.0')));  // network address /30
        $this->assertFalse(IpRange::contains($iv, IpRange::toLong('10.9.0.11')));
        $this->assertSame(256, IpRange::size(IpRange::parse('10.8.0.0/24')) + 2); // /24 = 254 host
        $this->assertSame(5, IpRange::overlap(IpRange::parse('10.7.0.1-10.7.0.10'), IpRange::parse('10.7.0.6-10.7.0.20')));
        $this->assertSame(0, IpRange::overlap(IpRange::parse('10.7.0.1-10.7.0.5'), IpRange::parse('10.7.0.6-10.7.0.20')));
        $this->assertNull(IpRange::toLong('300.1.1.1'));
        $this->assertSame([], IpRange::parse(''));
    }

    public function test_pemakaian_pool_dan_konflik(): void
    {
        $poolId = $this->pool('IPAMT', '172.31.250.1-172.31.250.10');
        $static = $this->cust('172.31.250.3', 'static');                          // statis di dalam pool
        $this->cust('172.31.250.4', 'pppoe', 'ipamt-u1');                          // PPPoE IP tetap (sesi sendiri)
        $outside = $this->cust('172.31.251.9', 'pppoe', 'ipamt-u9');               // di luar semua pool
        $dupA = $this->cust('172.31.252.1', 'static');
        $dupB = $this->cust('172.31.252.1', 'static');
        $off = $this->cust('172.31.252.1', 'static', null, ['status' => 'inactive']); // off → tidak dihitung
        $this->fakeRadius([
            'ipamt-u1' => '172.31.250.4',
            'ipamt-u2' => '172.31.250.5',
            'ipamt-u3' => '172.31.252.1',
            'ipamt-u4' => '172.31.253.7',
            'ipamt-u5' => '172.31.253.7',
        ]);

        $usage = collect(Ipam::poolUsage(self::CONN))->firstWhere('id', $poolId);
        $this->assertSame(10, $usage['size']);
        $this->assertSame(2, $usage['assigned']);
        $this->assertSame(2, $usage['live']);
        $this->assertSame(3, $usage['used']);   // .3, .4 (tetap & sesi), .5
        $this->assertSame(7, $usage['free']);
        $this->assertSame('ok', $usage['level']);

        // Duplikat: dua pelanggan aktif, pelanggan off tidak ikut.
        $dup = $this->conflictsFor('172.31.252.1', 'duplicate');
        $this->assertCount(1, $dup);
        $this->assertEqualsCanonicalizing([$dupA, $dupB], array_column($dup[0]['customers'], 'id'));
        $this->assertNotContains($off, array_column($dup[0]['customers'], 'id'));

        // IP tetap dipakai sesi username lain.
        $this->assertCount(2, $this->conflictsFor('172.31.252.1', 'live_taken'));
        // Sesi sendiri tidak dianggap konflik.
        $this->assertCount(0, $this->conflictsFor('172.31.250.4'));

        // Statis di dalam pool dinamis.
        $sip = $this->conflictsFor('172.31.250.3', 'static_in_pool');
        $this->assertCount(1, $sip);
        $this->assertSame($static, $sip[0]['customers'][0]['id']);

        // Satu IP dipakai dua sesi aktif.
        $this->assertCount(1, $this->conflictsFor('172.31.253.7', 'live_duplicate'));

        // Di luar pool.
        $this->assertContains($outside, array_column(Ipam::outsidePool(self::CONN), 'id'));
        $this->assertNotContains($static, array_column(Ipam::outsidePool(self::CONN), 'id'));

        // Peta alamat pool.
        $map = Ipam::poolMap($poolId, self::CONN);
        $rows = collect($map['rows'])->keyBy('ip');
        $this->assertSame('static', $rows['172.31.250.3']['status']);
        $this->assertSame('live', $rows['172.31.250.5']['status']);
        $this->assertSame('free', $rows['172.31.250.9']['status']);
        $this->assertSame(['static' => 2, 'live' => 1, 'free' => 7, 'conflict' => 0], $map['counts']);
    }

    public function test_pool_tumpang_tindih_dan_ambang(): void
    {
        $a = $this->pool('IPAMT-A', '172.30.250.1-172.30.250.4');
        $this->pool('IPAMT-B', '172.30.250.4-172.30.250.8');
        $this->fakeRadius(null);
        foreach (['172.30.250.1', '172.30.250.2', '172.30.250.3'] as $ip) $this->cust($ip, 'pppoe', 'ipamt-' . uniqid());

        $overlap = array_filter(Ipam::conflicts(self::CONN), fn ($c) => $c['type'] === 'pool_overlap' && str_contains($c['detail'], 'IPAMT-A'));
        $this->assertCount(1, $overlap);

        $usage = collect(Ipam::poolUsage(self::CONN))->firstWhere('id', $a);
        $this->assertSame(75.0, $usage['pct']);
        $this->assertSame('ok', $usage['level']);
        Setting::set('ipam_warn_pct', '70');
        Ipam::flush();
        $this->assertSame('warn', collect(Ipam::poolUsage(self::CONN))->firstWhere('id', $a)['level']);
    }

    public function test_halaman_dan_izin(): void
    {
        $poolId = $this->pool('IPAMT-Page', '172.29.250.1-172.29.250.6');
        $this->cust('172.29.250.2', 'static');
        $this->cust('172.29.251.1', 'static');
        $this->cust('172.29.251.1', 'static');
        $this->fakeRadius(['ipamt-p1' => '172.29.250.5']);

        $this->actingAs($this->user('Administrator'));
        $this->get(route('ipam.index'))->assertOk()->assertSee('IPAMT-Page');
        $this->get(route('ipam.index', ['tab' => 'conflicts']))->assertOk()->assertSee('172.29.251.1');
        $this->get(route('ipam.index', ['tab' => 'static', 'q' => '172.29.250.2']))->assertOk()->assertSee('172.29.250.2');
        $this->get(route('ipam.index', ['tab' => 'outside']))->assertOk();
        $this->get(route('ipam.pool', $poolId))->assertOk()->assertSee('172.29.250.5')->assertSee('ipamt-p1');

        // Nonaktif → banner, halaman pool 404.
        $this->put(route('ipam.settings.update'), ['ipam_warn_pct' => 85])->assertRedirect();
        $this->assertSame('0', (string) Setting::get('ipam_enabled'));
        $this->assertSame('85', (string) Setting::get('ipam_warn_pct'));
        $this->get(route('ipam.index'))->assertOk()->assertSee('nonaktif');
        $this->get(route('ipam.pool', $poolId))->assertNotFound();

        // Tanpa izin → ditolak; tidak mengubah apa pun.
        Setting::set('ipam_enabled', '1');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin IPAM'));
        $this->get(route('ipam.index'))->assertRedirect(route('dashboard'));
        $this->put(route('ipam.settings.update'), ['ipam_warn_pct' => 10]);
        $this->assertSame('85', (string) Setting::get('ipam_warn_pct'));
    }
}

/** RADIUS tiruan untuk IPAM: null = nonaktif; array = username => IP sesi aktif. */
class IpamFakeRadius extends RadiusService
{
    public function __construct(private ?array $sessions) {}

    public function enabled(): bool { return $this->sessions !== null; }

    public function onlineSessions(array $usernames = []): array
    {
        $out = [];
        foreach ($this->sessions ?? [] as $u => $ip) $out[$u] = ['address' => $ip, 'uptime' => '1j', 'caller' => null];
        return $out;
    }

    public function detectPoolMismatch(): array { return []; }
}
