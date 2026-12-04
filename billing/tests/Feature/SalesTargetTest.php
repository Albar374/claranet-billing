<?php

namespace Tests\Feature;

use App\AppModules\Registry;
use App\AppModules\SalesTarget\TargetSayaModule;
use App\Imports\SalesTargetImport;
use App\Models\Sales;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\SalesTarget\SalesPerformance;
use App\Support\Features\SalesTarget\SalesTarget;
use App\Support\Features\SalesTarget\SalesTargetException;
use App\Support\WebMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * TARGET SALES & PAPAN PERINGKAT: atribusi pelanggan baru ke sales (sales_id user → master Sales, nama user, sales_name),
 * pengecualian status batal / pelanggan reseller / di luar bulan, MRC dari harga paket, funnel lead + konversi, capaian %,
 * peringkat, filter area + capaian per area, simpan/salin target (idempoten), import target, halaman admin + izin edit,
 * ekspor, portal sales "Target Saya", modul aplikasi staf, saklar fitur.
 *
 * Periode uji jauh di depan (2031-05) agar data lain tidak ikut terhitung.
 */
class SalesTargetTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PERIOD = '2031-05';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            $file = $app->databasePath('migrations/2026_12_06_120000_create_sales_targets_table.php');
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        SalesPerformance::flush();
        if (!SalesPerformance::ready(self::CONN)) $this->markTestSkipped('Migration Target Sales belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Setting::set('sales_target_enabled', '1');
        Registry::flush();
    }

    protected function tearDown(): void
    {
        SalesPerformance::flush();
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator', array $perms = [], ?string $portal = null): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($portal !== null) DB::connection(self::CONN)->table('roles')->where('id', $r->id)->update(['portal' => $portal]);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'User Target ' . substr(uniqid(), -6), 'email' => 'target_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function sales(string $name, ?int $userId = null, bool $active = true): Sales
    {
        return Sales::create(['name' => $name, 'user_id' => $userId, 'is_active' => $active]);
    }

    private function package(float $price): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Target ' . uniqid(), 'speed_download' => 10240, 'speed_upload' => 10240,
            'price' => $price, 'mikrotik_profile' => 'PAKET-10M', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function zone(string $name): int
    {
        return DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => $name . ' ' . substr(uniqid(), -5), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs): int
    {
        return $this->insertCustomer(self::CONN, array_merge(['join_date' => self::PERIOD . '-10', 'status' => 'active'], $attrs));
    }

    private function lead(array $attrs): int
    {
        return DB::connection('mysql')->table('sales_leads')->insertGetId(array_merge([
            'name' => 'Lead Tes', 'whatsapp' => '08' . random_int(1000000000, 9999999999), 'status' => 'baru',
            'created_at' => self::PERIOD . '-03 10:00:00', 'updated_at' => self::PERIOD . '-03 10:00:00',
        ], $attrs));
    }

    /** Dua sales (Andi: akun user; Budi: hanya nama) + pelanggan & lead periode uji. */
    private function scenario(): array
    {
        $uAndi = $this->user('Sales Uji Andi', [], 'sales');
        $andi = $this->sales('Andi Target ' . substr(uniqid(), -5), $uAndi->id);
        $budi = $this->sales('Budi Target ' . substr(uniqid(), -5));
        $zoneN = $this->zone('Area Utara');
        $zoneS = $this->zone('Area Selatan');
        $p150 = $this->package(150000);
        $p300 = $this->package(300000);

        // Andi: 2 lewat sales_id (1 aktif, 1 off_sementara) + 1 lewat sales_name; 1 bulan lain
        // & 1 reseller TIDAK dihitung.
        $this->customer(['sales_id' => $uAndi->id, 'package_id' => $p150, 'zone_id' => $zoneN]);
        $this->customer(['sales_id' => $uAndi->id, 'package_id' => $p300, 'zone_id' => $zoneS, 'status' => 'off_sementara']);
        $this->customer(['sales_name' => mb_strtoupper($andi->name), 'package_id' => $p150, 'zone_id' => $zoneN]);
        $this->customer(['sales_id' => $uAndi->id, 'package_id' => $p300, 'zone_id' => $zoneN, 'join_date' => '2031-04-28']);
        $resellerId = DB::connection(self::CONN)->table('resellers')->value('id');
        if ($resellerId) $this->customer(['sales_id' => $uAndi->id, 'package_id' => $p300, 'zone_id' => $zoneN, 'reseller_id' => $resellerId]);
        // Budi: 1 lewat sales_name. Tanpa sales: 1 (masuk capaian area, bukan sales).
        $this->customer(['sales_name' => $budi->name, 'package_id' => $p300, 'zone_id' => $zoneS]);
        $this->customer(['package_id' => $p150, 'zone_id' => $zoneS]);

        // Lead Andi: 4 (baru, dihubungi, konversi, batal) + 1 bulan lain; Budi: 1 tertarik (sales_name).
        foreach (['baru', 'dihubungi', 'konversi', 'batal'] as $st) $this->lead(['status' => $st, 'created_by' => $uAndi->id]);
        $this->lead(['status' => 'baru', 'created_by' => $uAndi->id, 'created_at' => '2031-06-01 08:00:00']);
        $this->lead(['status' => 'tertarik', 'sales_name' => $budi->name]);

        return compact('uAndi', 'andi', 'budi', 'zoneN', 'zoneS');
    }

    private function row(array $board, int $salesId): array
    {
        $r = collect($board['rows'])->firstWhere('sales_id', $salesId);
        $this->assertNotNull($r, "Sales #{$salesId} tidak ada di papan peringkat.");
        return $r;
    }

    // ── Perhitungan ──────────────────────────────────────────────────────────

    public function test_atribusi_pelanggan_mrc_funnel_capaian_dan_peringkat(): void
    {
        $sc = $this->scenario();
        SalesPerformance::saveTarget(['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['andi']->id,
            'target_customers' => 6, 'target_mrc' => 1200000, 'target_leads' => 4]);
        SalesPerformance::saveTarget(['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['budi']->id, 'target_customers' => 1]);

        $board = SalesPerformance::leaderboard(self::PERIOD, null, 'capaian', self::CONN);
        $andi = $this->row($board, $sc['andi']->id);
        $this->assertSame(3, $andi['customers']);
        $this->assertSame(2, $andi['active']);
        $this->assertEqualsWithDelta(600000, $andi['mrc'], 0.01);
        $this->assertEqualsWithDelta(50.0, $andi['pct_customers'], 0.01);
        $this->assertEqualsWithDelta(50.0, $andi['pct_mrc'], 0.01);
        $this->assertSame(['leads' => 4, 'followed' => 2, 'requests' => 1, 'cancelled' => 1, 'closed' => 3, 'conversion' => 75.0], $andi['funnel']);
        $this->assertEqualsWithDelta(100.0, $andi['pct_leads'], 0.01);
        $this->assertEqualsWithDelta(66.7, $andi['score'], 0.01);

        $budi = $this->row($board, $sc['budi']->id);
        $this->assertSame(1, $budi['customers']);
        $this->assertEqualsWithDelta(300000, $budi['mrc'], 0.01);
        $this->assertEqualsWithDelta(100.0, $budi['score'], 0.01);
        $this->assertSame(1, $budi['funnel']['followed']);

        $this->assertLessThan($andi['rank'], $budi['rank']);     // capaian 100% di atas 66,7%
        $byCount = SalesPerformance::leaderboard(self::PERIOD, null, 'pelanggan', self::CONN);
        $this->assertLessThan($this->row($byCount, $sc['budi']->id)['rank'], $this->row($byCount, $sc['andi']->id)['rank']);

        $this->assertSame(1, $board['unattributed']['customers']);
        $this->assertEqualsWithDelta(150000, $board['unattributed']['mrc'], 0.01);
    }

    public function test_filter_area_dan_capaian_per_area(): void
    {
        $sc = $this->scenario();
        SalesPerformance::saveTarget(['period' => self::PERIOD, 'scope' => 'area', 'zone_id' => $sc['zoneS'], 'target_customers' => 6]);

        $north = SalesPerformance::leaderboard(self::PERIOD, $sc['zoneN'], 'capaian', self::CONN);
        $this->assertSame(2, $this->row($north, $sc['andi']->id)['customers']);
        $this->assertSame(0, $this->row($north, $sc['budi']->id)['customers']);
        $this->assertSame(4, $this->row($north, $sc['andi']->id)['funnel']['leads']); // lead tidak berarea

        $areas = collect(SalesPerformance::areaBoard(self::PERIOD, self::CONN))->keyBy('zone_id');
        $this->assertSame(2, $areas[$sc['zoneN']]['customers']);
        $this->assertSame(3, $areas[$sc['zoneS']]['customers']);                    // 1 Andi + 1 Budi + 1 tanpa sales
        $this->assertEqualsWithDelta(750000, $areas[$sc['zoneS']]['mrc'], 0.01);
        $this->assertEqualsWithDelta(50.0, $areas[$sc['zoneS']]['pct_customers'], 0.01);
    }

    public function test_detail_sales_dan_tren(): void
    {
        $sc = $this->scenario();
        $d = SalesPerformance::salesDetail($sc['andi'], self::PERIOD, self::CONN);
        $this->assertCount(3, $d['customers']);
        $this->assertCount(6, $d['trend']);
        $this->assertSame(self::PERIOD, end($d['trend'])['period']);
        $this->assertSame(1, $d['trend'][4]['customers']);   // 2031-04
        $this->assertSame(3, $d['trend'][5]['customers']);
        $this->assertSame($sc['andi']->id, SalesPerformance::salesForUser($sc['uAndi'])->id);
    }

    public function test_simpan_target_idempoten_validasi_dan_salin(): void
    {
        $sc = $this->scenario();
        $a = SalesPerformance::saveTarget(['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['andi']->id, 'target_customers' => 5]);
        $b = SalesPerformance::saveTarget(['period' => '2031-5', 'scope' => 'sales', 'sales_id' => $sc['andi']->id, 'target_customers' => 8, 'target_mrc' => 900000]);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(8, $b->fresh()->target_customers);
        $this->assertSame(1, SalesTarget::where('period', self::PERIOD)->where('scope_key', 'sales:' . $sc['andi']->id)->count());

        foreach ([
            ['period' => 'bukan', 'scope' => 'sales', 'sales_id' => $sc['andi']->id, 'target_customers' => 1],
            ['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => 99999999, 'target_customers' => 1],
            ['period' => self::PERIOD, 'scope' => 'area', 'zone_id' => 99999999, 'target_customers' => 1],
            ['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['budi']->id],
        ] as $bad) {
            try {
                SalesPerformance::saveTarget($bad);
                $this->fail('Target tidak valid seharusnya ditolak: ' . json_encode($bad));
            } catch (SalesTargetException) {
                $this->addToAssertionCount(1);
            }
        }

        SalesPerformance::saveTarget(['period' => self::PERIOD, 'scope' => 'area', 'zone_id' => $sc['zoneN'], 'target_customers' => 3]);
        SalesPerformance::saveTarget(['period' => '2031-06', 'scope' => 'area', 'zone_id' => $sc['zoneN'], 'target_customers' => 9]);
        $this->assertSame(1, SalesPerformance::copyTargets(self::PERIOD, '2031-06'));
        $this->assertSame(0, SalesPerformance::copyTargets(self::PERIOD, '2031-06'));
        $this->assertSame(9, SalesTarget::where('period', '2031-06')->where('scope', 'area')->value('target_customers')); // tidak ditimpa
        $this->assertSame(8, SalesTarget::where('period', '2031-06')->where('scope', 'sales')->value('target_customers'));
    }

    public function test_import_target(): void
    {
        $sc = $this->scenario();
        $areaName = DB::connection(self::CONN)->table('zones')->where('id', $sc['zoneS'])->value('name');
        $imp = new SalesTargetImport();
        $imp->collection(collect([
            collect(['periode' => self::PERIOD, 'jenis' => 'sales', 'sales' => mb_strtolower($sc['andi']->name), 'target_pelanggan' => 7, 'target_mrc' => '1.050.000', 'target_lead' => 20]),
            collect(['periode' => '05/2031', 'jenis' => 'area', 'area' => $areaName, 'target_pelanggan' => 4]),
            collect(['periode' => self::PERIOD, 'jenis' => 'sales', 'sales' => 'Tidak Ada Orangnya', 'target_pelanggan' => 1]),
            collect(['periode' => '', 'sales' => $sc['budi']->name, 'target_pelanggan' => 1]),
        ]));
        $this->assertSame(2, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $t = SalesTarget::where('period', self::PERIOD)->where('scope_key', 'sales:' . $sc['andi']->id)->firstOrFail();
        $this->assertSame(7, $t->target_customers);
        $this->assertEqualsWithDelta(1050000, $t->target_mrc, 0.01);
        $this->assertSame(20, $t->target_leads);

        $again = new SalesTargetImport();
        $again->collection(collect([collect(['periode' => self::PERIOD, 'sales' => $sc['andi']->name, 'target_pelanggan' => 9])]));
        $this->assertSame(1, $again->updated);
        $this->assertSame(9, $t->fresh()->target_customers);
    }

    // ── Halaman admin ────────────────────────────────────────────────────────

    public function test_halaman_admin_izin_edit_dan_ekspor(): void
    {
        $sc = $this->scenario();
        $q = ['period' => self::PERIOD];

        $viewer = $this->user('Staf Lihat Target Uji', ['sales-targets.index']);
        $this->actingAs($viewer);
        $this->get(route('sales-targets.index', $q))->assertOk()->assertSee($sc['andi']->name)->assertSee('Papan Peringkat');
        $this->get(route('sales-targets.show', ['sales' => $sc['andi']->id] + $q))->assertOk()->assertSee('Funnel Lead');
        $this->post(route('sales-targets.targets.store'), ['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['andi']->id, 'target_customers' => 3])
            ->assertSessionHas('error');
        $this->assertFalse(SalesTarget::where('scope_key', 'sales:' . $sc['andi']->id)->exists());
        $res = $this->get(route('sales-targets.export', $q));
        $res->assertOk();
        $this->assertStringContainsString('target-sales-' . self::PERIOD, (string) $res->headers->get('content-disposition'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Tanpa Izin Target Uji'));
        $this->get(route('sales-targets.index'))->assertRedirect(route('dashboard'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user());
        $this->post(route('sales-targets.targets.store'), ['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['andi']->id,
            'target_customers' => 3, 'target_mrc' => 450000])->assertRedirect()->assertSessionHas('success');
        $t = SalesTarget::where('scope_key', 'sales:' . $sc['andi']->id)->where('period', self::PERIOD)->firstOrFail();
        $this->assertSame(3, $t->target_customers);
        $this->post(route('sales-targets.targets.store'), ['period' => self::PERIOD, 'scope' => 'area'])->assertSessionHasErrors('zone_id');
        $this->post(route('sales-targets.copy.store'), ['from' => self::PERIOD, 'to' => '2031-06'])->assertSessionHas('success');
        $this->assertTrue(SalesTarget::where('period', '2031-06')->where('scope_key', 'sales:' . $sc['andi']->id)->exists());
        $this->delete(route('sales-targets.targets.destroy', $t->id))->assertRedirect();
        $this->assertFalse(SalesTarget::whereKey($t->id)->exists());

        $this->post(route('sales-targets.settings.update'), [])->assertRedirect();
        $this->assertSame('0', (string) Setting::get('sales_target_enabled'));
    }

    // ── Portal sales & aplikasi staf ─────────────────────────────────────────

    public function test_portal_target_saya_modul_aplikasi_dan_saklar(): void
    {
        $sc = $this->scenario();
        $target = SalesPerformance::saveTarget(['period' => self::PERIOD, 'scope' => 'sales', 'sales_id' => $sc['andi']->id, 'target_customers' => 3]);
        $u = $sc['uAndi'];

        $this->actingAs($u);
        $this->get(route('salesportal.targets', ['period' => self::PERIOD]))->assertOk()->assertSee($sc['andi']->name)->assertSee('Funnel Lead');
        $routes = collect(WebMenu::staffPortal($u, 'sales'))->flatMap(fn ($i) => isset($i['children']) ? $i['children'] : [$i])->pluck('route');
        $this->assertContains('salesportal.targets', $routes->all());

        $this->assertSame(TargetSayaModule::class, Registry::map()['sales-target-saya'] ?? null);
        $m = Registry::get('sales-target-saya');
        $m->bind($u, Request::create('/api/staff/m/sales-target-saya', 'GET'));
        $this->assertTrue($m->canView($u));
        $this->assertFalse($m->canWrite($u));
        $rows = $m->query($u, Request::create('/'))->get();
        $this->assertSame([$target->id], $rows->pluck('id')->all());
        $row = $m->row($rows->first());
        $this->assertStringContainsString('Pelanggan 3/3', $row['subtitle']);
        $this->assertSame('success', $row['badge']['tone']);
        $this->assertNotEmpty($m->detail($rows->first())['sections']);
        $this->assertCount(4, $m->listSummary(SalesTarget::query(), $u));

        // Sales lain tidak melihat target Andi.
        $other = $this->user('Sales Uji Lain', [], 'sales');
        $this->assertSame([], $m->query($other, Request::create('/'))->pluck('id')->all());
        // Bukan portal sales → tidak boleh.
        $this->assertFalse($m->canView($this->user('Staf Admin Biasa Uji', ['sales-targets.index'])));

        Setting::set('sales_target_enabled', '0');
        $this->assertFalse($m->canView($u));
        $routes = collect(WebMenu::staffPortal($u, 'sales'))->flatMap(fn ($i) => isset($i['children']) ? $i['children'] : [$i])->pluck('route');
        $this->assertNotContains('salesportal.targets', $routes->all());
        $this->app['auth']->forgetGuards();
        $this->actingAs($u);
        $this->get(route('salesportal.targets'))->assertOk()->assertSee('belum diaktifkan');
    }
}
