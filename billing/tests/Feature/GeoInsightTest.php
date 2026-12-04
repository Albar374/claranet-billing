<?php

namespace Tests\Feature;

use App\AppModules\GeoInsight\GeoInsightPage;
use App\AppModules\Registry;
use App\Models\User;
use App\Support\Features\Capacity\Capacity;
use App\Support\Features\GeoInsight\GeoInsight;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * PETA SEBARAN & HEATMAP: agregasi sel grid (pelanggan, pendapatan, tunggakan, gangguan, permintaan),
 * baris per area (penetrasi port, menunggak %, gangguan/100), privasi sel kecil, halaman & izin, ekspor, modul aplikasi staf.
 */
class GeoInsightTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $permsReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$permsReady) {
            try { (require $app->databasePath('migrations/2026_12_05_150000_add_geo_insight_permissions.php'))->up(); } catch (\Throwable) {}
            self::$permsReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Capacity::flush();
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Capacity::flush();
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName, array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'geo_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function pay(int $cid, float $amount): void
    {
        $at = now()->startOfMonth()->addHour();
        $inv = $this->insertInvoice(self::CONN, $cid, [
            'invoice_number' => 'INV-GEO-' . uniqid(), 'total_amount' => $amount, 'paid_amount' => $amount, 'status' => 'paid',
            'period_start' => now()->startOfMonth()->toDateString(),
        ]);
        DB::connection(self::CONN)->table('payments')->insert([
            'payment_number' => 'PAY-GEO-' . uniqid(), 'invoice_id' => $inv, 'customer_id' => $cid, 'amount' => $amount,
            'method' => 'cash', 'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function owe(int $cid, float $amount): void
    {
        $start = now()->subMonthNoOverflow()->startOfMonth();
        $this->insertInvoice(self::CONN, $cid, [
            'invoice_number' => 'INV-GEO-' . uniqid(), 'total_amount' => $amount, 'paid_amount' => 0, 'status' => 'overdue',
            'period_start' => $start->toDateString(), 'period_end' => $start->copy()->endOfMonth()->toDateString(),
            'invoice_date' => $start->toDateString(), 'due_date' => now()->subDays(5)->toDateString(),
        ]);
    }

    private function ticket(int $cid, string $type, int $daysAgo): void
    {
        $at = now()->subDays($daysAgo);
        DB::connection(self::CONN)->table('tickets')->insert([
            'ticket_number' => 'TGEO-' . random_int(100000, 999999), 'type' => $type, 'customer_id' => $cid,
            'title' => 'Uji peta sebaran', 'priority' => 'medium', 'status' => 'open', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * Zona uji: sel A (3 aktif + 1 off permanen), sel B (1 aktif, sendirian), ODP 8 port di zona, 1 calon pelanggan jauh.
     */
    private function scenario(): array
    {
        $db = DB::connection(self::CONN);
        $zoneName = 'Area Geo ' . substr(uniqid(), -6);
        $zone = $db->table('zones')->insertGetId(['name' => $zoneName, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $c = fn (string $name, float $lat, float $lng, string $status = 'active') => $this->insertCustomer(self::CONN, [
            'name' => $name, 'zone_id' => $zone, 'latitude' => $lat, 'longitude' => $lng, 'status' => $status,
        ]);
        $c1 = $c('Rahasia GeoInsight Satu', 8.1231, -31.4561);
        $c2 = $c('Rahasia GeoInsight Dua', 8.1232, -31.4562);
        $c3 = $c('Rahasia GeoInsight Tiga', 8.1233, -31.4561);
        $c4 = $c('Rahasia GeoInsight Off', 8.1232, -31.4561, 'inactive');
        $c5 = $c('Rahasia GeoInsight Sendiri', 8.2000, -31.4561);

        $this->pay($c1, 100000);
        $this->owe($c2, 150000);
        $this->ticket($c1, 'gangguan', 2);
        $this->ticket($c3, 'gangguan', 40);     // di luar 30 hari
        $this->ticket($c3, 'pemasangan', 1);    // bukan gangguan
        $this->pay($c5, 50000);
        $this->owe($c5, 70000);

        $db->table('odps')->insert(['name' => 'ODP Geo ' . substr(uniqid(), -5), 'zone_id' => $zone, 'capacity' => 8,
            'latitude' => 8.1240, 'longitude' => -31.4560, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $db->table('prospect_customers')->insert(['name' => 'Calon Geo', 'address' => 'Jl. Uji', 'status' => 'pending',
            'latitude' => 8.4000, 'longitude' => -31.4561, 'created_at' => now(), 'updated_at' => now()]);

        return compact('zone', 'zoneName', 'c1', 'c2', 'c3', 'c4', 'c5');
    }

    private function filters(int $zone, int $cell = 500): array
    {
        return GeoInsight::filters(['zone_id' => $zone, 'period' => now()->format('Y-m'), 'cell' => $cell]);
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_agregasi_sel_dan_area(): void
    {
        $sc = $this->scenario();
        $data = GeoInsight::build($this->filters($sc['zone']));
        $deg = $data['deg'];

        $a = $data['cells'][GeoInsight::cellKey(8.1231, -31.4561, $deg)];
        $this->assertSame([3, 3, 1, 1, 0], [$a['customers'], $a['all'], $a['arrears_customers'], $a['tickets'], $a['demand']]);
        $this->assertEqualsWithDelta(100000, $a['revenue'], 0.01);
        $this->assertEqualsWithDelta(150000, $a['arrears'], 0.01);

        $b = $data['cells'][GeoInsight::cellKey(8.2000, -31.4561, $deg)];
        $this->assertSame([1, 1], [$b['customers'], $b['all']]);
        $this->assertEqualsWithDelta(50000, $b['revenue'], 0.01);

        $this->assertGreaterThanOrEqual(1, $data['cells'][GeoInsight::cellKey(8.4000, -31.4561, $deg)]['demand'] ?? 0);

        $row = collect($data['areas'])->firstWhere('zone_id', $sc['zone']);
        $this->assertSame($sc['zoneName'], $row['name']);
        $this->assertSame([4, 4, 5], [$row['customers'], $row['customers_total'], $row['with_coords']]);
        $this->assertEqualsWithDelta(150000, $row['revenue'], 0.01);
        $this->assertEqualsWithDelta(220000, $row['arrears'], 0.01);
        $this->assertSame(2, $row['arrears_customers']);
        $this->assertSame(50.0, $row['arrears_pct']);
        $this->assertSame(1, $row['tickets']);
        $this->assertSame(25.0, $row['tickets_per_100']);
        $this->assertSame([1, 8], [$row['odps'], $row['ports']]);
        $this->assertSame(50.0, $row['penetration_pct']);
        $this->assertCount(1, $data['odps']);

        // Kotak lebih besar → kedua titik pelanggan bisa jadi satu sel; total tetap sama.
        $big = GeoInsight::build($this->filters($sc['zone'], 5000));
        $this->assertSame(4, array_sum(array_column($big['cells'], 'customers')));
    }

    public function test_privasi_sel_kecil_dan_sensor_nominal(): void
    {
        $sc = $this->scenario();
        $data = GeoInsight::build($this->filters($sc['zone']));
        $find = fn (array $cells, float $lat) => collect($cells)->first(
            fn ($c) => $c['bounds'][0][0] <= $lat && $c['bounds'][1][0] > $lat && $c['customers'] > 0);

        $public = GeoInsight::presentCells($data['cells'], $data['deg'], false, false);
        $lone = $find($public, 8.2000);
        $this->assertNull($lone['revenue']);
        $this->assertNull($lone['arrears']);
        $this->assertNull($lone['arrears_customers']);
        $this->assertTrue($lone['masked']);
        $group = $find($public, 8.1231);
        $this->assertEqualsWithDelta(100000, $group['revenue'], 0.01);
        $this->assertFalse($group['masked']);

        // Titik sel = tengah kotak, bukan koordinat pelanggan; tanpa field identitas.
        $this->assertNotEquals(8.2, $lone['lat']);
        foreach ($public as $c) {
            $this->assertSame([], array_intersect(array_keys($c), ['name', 'id', 'customer_id', 'phone', 'whatsapp']));
        }

        $full = $find(GeoInsight::presentCells($data['cells'], $data['deg'], true, false), 8.2000);
        $this->assertEqualsWithDelta(50000, $full['revenue'], 0.01);
        $this->assertSame(1, $full['arrears_customers']);

        $hidden = $find(GeoInsight::presentCells($data['cells'], $data['deg'], true, true), 8.1231);
        $this->assertNull($hidden['revenue']);
        $this->assertNull($hidden['arrears']);
        $this->assertSame(3, $hidden['customers']);
    }

    public function test_halaman_izin_titik_pelanggan_dan_ekspor(): void
    {
        $sc = $this->scenario();
        $q = ['zone_id' => $sc['zone'], 'period' => now()->format('Y-m')];

        $this->actingAs($this->user('Administrator'));
        $this->get(route('geo-insight.index', $q))->assertOk()
            ->assertSee('Peta Sebaran')->assertSee($sc['zoneName'])
            ->assertDontSee('Rahasia GeoInsight');
        $json = $this->getJson(route('geo-insight.customers', $q))->assertOk()->json();
        $this->assertContains('Rahasia GeoInsight Satu', array_column($json['points'], 'name'));
        $this->assertNotContains('Rahasia GeoInsight Off', array_column($json['points'], 'name'));

        $res = $this->get(route('geo-insight.export', $q));
        $res->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $res->headers->get('Content-Disposition'));

        // Hanya izin Peta Sebaran: halaman boleh, titik pelanggan individual ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Peta Sebaran Uji', [GeoInsight::PERMISSION]));
        $this->get(route('geo-insight.index', $q))->assertOk()->assertDontSee('Rahasia GeoInsight');
        $this->getJson(route('geo-insight.customers', $q))->assertForbidden();

        // Tanpa izin → ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin Peta Sebaran'));
        $this->get(route('geo-insight.index'))->assertRedirect(route('dashboard'));
    }

    public function test_modul_aplikasi_staf_baca_saja(): void
    {
        $sc = $this->scenario();
        $u = $this->user('Administrator');

        $this->assertSame(GeoInsightPage::class, Registry::map()['peta-sebaran'] ?? null);
        $m = Registry::get('peta-sebaran');
        $req = Request::create('/api/staff/m/peta-sebaran/page', 'GET', ['f' => ['zone_id' => (string) $sc['zone'], 'layer' => 'customers']]);
        $m->bind($u, $req);
        $this->assertTrue($m->canView($u));
        $this->assertFalse($m->canWrite($u));
        $this->assertSame(GeoInsight::PERMISSION, $m->permission());

        $blocks = $m->blocks($u, $req);
        $map = collect($blocks)->firstWhere('type', 'map');
        $this->assertCount(2, $map['markers']);
        foreach ($map['markers'] as $mk) {
            $this->assertStringNotContainsString('Rahasia', $mk['title'] . ' ' . ($mk['subtitle'] ?? ''));
        }
        $table = collect($blocks)->firstWhere('type', 'table');
        $this->assertContains($sc['zoneName'], array_column($table['rows'], 'area'));

        $this->assertFalse($m->canView($this->user('Staf Tanpa Izin Peta App')));
    }
}
