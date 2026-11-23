<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\RadiusService;
use App\Support\Features\NetworkStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Status Live Peta Jaringan: kontrak JSON route network-map.status, status online dari RADIUS
 * (tiruan via container), agregat & suspect ODP, isolir/tagihan/tiket, insiden aktif,
 * saklar netmap_live_enabled, dan tanpa sumber status → source "none" tanpa error.
 * MikroTik dinonaktifkan di dalam transaksi supaya tes tidak konek ke jaringan.
 */
class NetworkStatusTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Setting::set('netmap_live_enabled', '1');
        Setting::set('netmap_suspect_min_offline', '3');
        Setting::set('netmap_suspect_ratio', '0.5');
        DB::connection(self::CONN)->table('mikrotik_devices')->update(['is_active' => 0]);
        NetworkStatus::forget();
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r  = Role::on(self::CONN)->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Admin Peta', 'email' => 'netmap_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    /** RADIUS tiruan: null = nonaktif/tak tersedia, array = daftar username online. */
    private function fakeRadius(?array $online): void
    {
        $this->instance(RadiusService::class, new NetworkStatusFakeRadius($online));
    }

    private function odp(string $name, float $lat = -7.1, float $lng = 110.1): int
    {
        return DB::connection(self::CONN)->table('odps')->insertGetId([
            'name' => $name . ' ' . uniqid(), 'latitude' => $lat, 'longitude' => $lng,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function cust(int $odp, ?string $user, array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, array_merge([
            'odp_id' => $odp, 'pppoe_username' => $user, 'connection_type' => 'pppoe',
            'latitude' => -7.1, 'longitude' => 110.1,
        ], $attrs));
    }

    public function test_route_mengembalikan_kontrak_lengkap_dan_odp_suspect(): void
    {
        $p = 'nm' . substr(uniqid(), -6) . '_';
        $odpA = $this->odp('ODP Gangguan');
        $odpB = $this->odp('ODP Normal');

        // ODP A: 1 online, 3 offline → offline 3 >= 3 & rasio 0.75 >= 0.5 → suspect
        $a1 = $this->cust($odpA, $p . 'a1');
        $a2 = $this->cust($odpA, $p . 'a2', ['service_status' => 'isolir']);
        $a3 = $this->cust($odpA, $p . 'a3');
        $a4 = $this->cust($odpA, $p . 'a4');
        // ODP B: 2 online, 1 offline → bukan suspect; + 1 pelanggan statis (unknown)
        $b1 = $this->cust($odpB, $p . 'b1');
        $b2 = $this->cust($odpB, $p . 'b2');
        $b3 = $this->cust($odpB, $p . 'b3');
        $bs = $this->cust($odpB, null, ['connection_type' => 'static', 'ip_address' => '10.9.9.9']);
        // Tanpa koordinat: tidak masuk "customers", tapi tetap dihitung di agregat ODP.
        $nc = $this->cust($odpB, $p . 'nc', ['latitude' => null, 'longitude' => null]);
        // Nonaktif: diabaikan sama sekali.
        $off = $this->cust($odpA, $p . 'off', ['status' => 'inactive']);

        $this->insertInvoice(self::CONN, $a3, ['status' => 'unpaid']);
        $this->insertInvoice(self::CONN, $a3, ['status' => 'overdue', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'invoice_date' => '2026-10-01', 'due_date' => '2026-10-10']);
        $this->insertInvoice(self::CONN, $b1, ['status' => 'paid', 'paid_amount' => 150000]);
        DB::connection(self::CONN)->table('tickets')->insert([
            ['ticket_number' => 'TKT-NM-' . random_int(100000, 999999), 'type' => 'gangguan', 'customer_id' => $a4,
             'title' => 'LOS', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()],
            ['ticket_number' => 'TKT-NM-' . random_int(100000, 999999), 'type' => 'gangguan', 'customer_id' => $b2,
             'title' => 'Selesai', 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $incidentId = null;
        if (Schema::connection(self::CONN)->hasTable('incidents')) {
            $incidentId = DB::connection(self::CONN)->table('incidents')->insertGetId([
                'title' => 'Kabel putus tes', 'severity' => 'major', 'status' => 'investigating',
                'is_global' => 0, 'is_public' => 1, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::connection(self::CONN)->table('incident_areas')->insert([
                'incident_id' => $incidentId, 'area_type' => 'odp', 'area_id' => $odpA, 'area_name' => 'ODP Gangguan',
            ]);
        }

        $this->fakeRadius([$p . 'a1', strtoupper($p . 'b1'), $p . 'b2', $p . 'nc', $p . 'off']);
        $this->actingAs($this->admin());

        $res = $this->getJson(route('network-map.status', ['fresh' => 1]))->assertOk()
            ->assertJsonStructure([
                'enabled', 'generated_at', 'source',
                'summary' => ['total', 'online', 'offline', 'unknown', 'isolir', 'unpaid', 'open_tickets', 'suspect_odps', 'incidents'],
                'customers', 'odps', 'incidents', 'thresholds' => ['min_offline', 'ratio'],
            ])
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('source', 'radius')
            ->assertJsonPath('thresholds.min_offline', 3);
        $json = $res->json();

        $c = $json['customers'];
        $this->assertSame(['online' => true, 'isolir' => false, 'unpaid' => 0, 'ticket' => false], $c[(string) $a1]);
        $this->assertSame(['online' => false, 'isolir' => true, 'unpaid' => 0, 'ticket' => false], $c[(string) $a2]);
        $this->assertSame(2, $c[(string) $a3]['unpaid']);
        $this->assertTrue($c[(string) $a4]['ticket']);
        $this->assertTrue($c[(string) $b1]['online'], 'cocok tanpa peka huruf besar/kecil');
        $this->assertFalse($c[(string) $b2]['ticket'], 'tiket closed bukan tiket terbuka');
        $this->assertFalse($c[(string) $b3]['online']);
        $this->assertNull($c[(string) $bs]['online'], 'pelanggan statis = unknown');
        $this->assertArrayNotHasKey((string) $nc, $c);
        $this->assertArrayNotHasKey((string) $off, $c);

        $this->assertSame(['total' => 4, 'online' => 1, 'offline' => 3, 'suspect' => true], $json['odps'][(string) $odpA]);
        $this->assertSame(['total' => 5, 'online' => 3, 'offline' => 1, 'suspect' => false], $json['odps'][(string) $odpB]);
        $this->assertGreaterThanOrEqual(1, $json['summary']['suspect_odps']);
        $sm = $json['summary'];
        $this->assertSame($sm['total'], $sm['online'] + $sm['offline'] + $sm['unknown'] + $sm['isolir'],
            'isolir kategori terpisah dari online/offline/unknown');
        $this->assertGreaterThanOrEqual(1, $sm['isolir']);

        if ($incidentId) {
            $inc = collect($json['incidents'])->firstWhere('id', $incidentId);
            $this->assertNotNull($inc);
            $this->assertSame('investigating', $inc['status']);
            $this->assertSame('major', $inc['severity']);
            $this->assertSame(['ODP ODP Gangguan'], $inc['areas']);
            $this->assertEqualsWithDelta(-7.1, $inc['lat'], 0.0001);
            $this->assertEqualsWithDelta(110.1, $inc['lng'], 0.0001);
            $this->assertNotEmpty($inc['started_at']);
        }

        $s = NetworkStatus::summary();
        $this->assertIsArray($s);
        $this->assertSame(['online', 'offline', 'unknown', 'suspect_odps'], array_keys($s));
    }

    public function test_ambang_suspect_mengikuti_setting(): void
    {
        $this->assertTrue(NetworkStatus::isSuspect(1, 3));
        $this->assertFalse(NetworkStatus::isSuspect(1, 2), 'offline < min_offline');
        $this->assertFalse(NetworkStatus::isSuspect(4, 3), 'rasio 3/7 < 0.5');
        $this->assertFalse(NetworkStatus::isSuspect(0, 0));

        Setting::set('netmap_suspect_min_offline', '2');
        Setting::set('netmap_suspect_ratio', '0.4');
        $this->assertSame(['min_offline' => 2, 'ratio' => 0.4], NetworkStatus::thresholds());
        $this->assertTrue(NetworkStatus::isSuspect(3, 2));
    }

    public function test_setting_mati_mengembalikan_enabled_false(): void
    {
        Setting::set('netmap_live_enabled', '0');
        $this->fakeRadius([]);
        $this->actingAs($this->admin());

        $this->getJson(route('network-map.status'))->assertOk()->assertExactJson(['enabled' => false]);
        $this->assertNull(NetworkStatus::summary());
    }

    public function test_tanpa_sumber_status_source_none_tanpa_error(): void
    {
        $odp = $this->odp('ODP Tanpa Sumber');
        $c1  = $this->cust($odp, 'nm_none_' . uniqid());
        $this->fakeRadius(null); // RADIUS nonaktif, MikroTik semua nonaktif (setUp)
        $this->actingAs($this->admin());

        $json = $this->getJson(route('network-map.status', ['fresh' => 1]))->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('source', 'none')
            ->json();

        $this->assertNull($json['customers'][(string) $c1]['online']);
        $this->assertSame(0, $json['summary']['online']);
        $this->assertSame(0, $json['summary']['offline']);
        $this->assertSame(['total' => 1, 'online' => 0, 'offline' => 0, 'suspect' => false], $json['odps'][(string) $odp]);
        $this->assertNull(NetworkStatus::summary());
    }

    public function test_hasil_di_cache_kecuali_fresh(): void
    {
        $odp = $this->odp('ODP Cache');
        $u   = 'nm_cache_' . uniqid();
        $c1  = $this->cust($odp, $u);

        $this->fakeRadius([]);
        $this->assertFalse(NetworkStatus::snapshot(true)['customers']->{(string) $c1}['online']);

        $this->fakeRadius([$u]);
        $this->assertFalse(NetworkStatus::snapshot()['customers']->{(string) $c1}['online'], 'masih dari cache');
        $this->assertTrue(NetworkStatus::snapshot(true)['customers']->{(string) $c1}['online']);
    }
}

/** RADIUS tiruan untuk status massal: tanpa koneksi DB radius. */
class NetworkStatusFakeRadius extends RadiusService
{
    public function __construct(private ?array $online) {}

    public function enabled(): bool { return $this->online !== null; }

    public function activeUsernames(): ?array { return $this->online; }
}
