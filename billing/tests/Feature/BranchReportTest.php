<?php

namespace Tests\Feature;

use App\AppModules\BranchReport\BranchSummaryPage;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Branch\BranchReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * LAPORAN PER CABANG: agregasi per cabang (aktif, baru, berhenti, MRC, tagihan terbit, terbayar, collection rate,
 * tunggakan, tiket gangguan + rata-rata selesai, baris "Tanpa cabang"), tren, drill-down per area + tunggakan teratas,
 * cakupan user terbatas (BranchAccess), sensor nominal, saklar fitur, ekspor, modul aplikasi staf.
 */
class BranchReportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $ready = false;

    /** Tabel cabang + permission dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$ready) {
            $files = [
                $app->databasePath('migrations/2026_12_07_100000_create_branches_tables.php'),
                $app->databasePath('migrations/2026_12_07_100100_add_branch_id_columns.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) {}
                }
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_12_07_130000_add_branch_report_permissions.php'))->up(); } catch (\Throwable) {}
            self::$ready = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::connection(self::CONN)->hasTable('branches')
            || !Schema::connection(self::CONN)->hasColumn('customers', 'branch_id')) {
            $this->markTestSkipped('Migration Multi Cabang belum dijalankan.');
        }
        Setting::set('branch_enabled', '1');
        Setting::set('branch_unassigned_sees_all', '1');
        BranchReport::flush();
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName, array $perms = [], bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'brrep_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'hide_nominal' => $hideNominal ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function assign(User $u, int $branch): void
    {
        DB::connection(self::CONN)->table('branch_user')->insert([
            'branch_id' => $branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function package(float $price): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Cabang ' . uniqid(), 'speed_download' => 10240, 'speed_upload' => 10240,
            'price' => $price, 'mikrotik_profile' => 'PAKET-10M', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ticket(int $cid, string $type, string $status, ?int $doneAfterHours = null): void
    {
        $at = now()->startOfMonth()->addMinutes(10);
        DB::connection(self::CONN)->table('tickets')->insert([
            'ticket_number' => 'TBR-' . random_int(100000, 999999), 'type' => $type, 'customer_id' => $cid,
            'title' => 'Uji laporan cabang', 'priority' => 'medium', 'status' => $status,
            'resolved_at' => $doneAfterHours !== null ? $at->copy()->addHours($doneAfterHours) : null,
            'closed_at' => $doneAfterHours !== null ? $at->copy()->addHours($doneAfterHours) : null,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * Cabang Alfa (zona Alfa): c1 aktif baru (lunas), c2 aktif lama (tagihan bulan ini belum jatuh tempo + tunggakan
     * bulan lalu 150rb), c3 berhenti bulan ini. Cabang Beta: c4 aktif baru. Tanpa cabang: c5 aktif.
     */
    private function scenario(): array
    {
        $db = DB::connection(self::CONN);
        $sfx = substr(uniqid(), -6);
        $mk = fn (string $name) => $db->table('branches')->insertGetId(['code' => 'BR' . $sfx . substr(md5($name), 0, 4), 'name' => $name . ' ' . $sfx,
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $alfa = $mk('Cabang Alfa');
        $beta = $mk('Cabang Beta');
        $zone = $db->table('zones')->insertGetId(['name' => 'Zona Alfa ' . $sfx, 'is_active' => 1, 'branch_id' => $alfa,
            'created_at' => now(), 'updated_at' => now()]);
        $p100 = $this->package(100000);
        $p200 = $this->package(200000);
        $old = now()->subYear()->toDateString();

        $c1 = $this->insertCustomer(self::CONN, ['name' => 'Pelanggan Alfa Satu', 'branch_id' => $alfa, 'zone_id' => $zone, 'package_id' => $p100]);
        $c2 = $this->insertCustomer(self::CONN, ['name' => 'Penunggak Alfa Dua', 'branch_id' => $alfa, 'zone_id' => $zone, 'package_id' => $p200, 'join_date' => $old]);
        $c3 = $this->insertCustomer(self::CONN, ['name' => 'Berhenti Alfa Tiga', 'branch_id' => $alfa, 'zone_id' => $zone, 'package_id' => $p100,
            'join_date' => $old, 'status' => 'inactive']);
        $c4 = $this->insertCustomer(self::CONN, ['name' => 'Pelanggan Beta Empat', 'branch_id' => $beta, 'package_id' => $p100]);
        $c5 = $this->insertCustomer(self::CONN, ['name' => 'Pelanggan Tanpa Cabang', 'package_id' => $p100]);

        $this->insertInvoice(self::CONN, $c1, ['invoice_number' => 'INV-BR-' . uniqid(), 'total_amount' => 100000, 'paid_amount' => 100000, 'status' => 'paid']);
        $this->insertInvoice(self::CONN, $c2, ['invoice_number' => 'INV-BR-' . uniqid(), 'total_amount' => 200000, 'paid_amount' => 0, 'status' => 'unpaid',
            'due_date' => now()->addDays(5)->toDateString()]);
        $last = now()->subMonthNoOverflow()->startOfMonth();
        $this->insertInvoice(self::CONN, $c2, ['invoice_number' => 'INV-BR-' . uniqid(), 'total_amount' => 150000, 'paid_amount' => 0, 'status' => 'overdue',
            'period_start' => $last->toDateString(), 'period_end' => $last->copy()->endOfMonth()->toDateString(),
            'invoice_date' => $last->toDateString(), 'due_date' => now()->subDays(5)->toDateString()]);
        $this->insertInvoice(self::CONN, $c4, ['invoice_number' => 'INV-BR-' . uniqid(), 'total_amount' => 100000, 'paid_amount' => 50000, 'status' => 'partial',
            'due_date' => now()->addDays(5)->toDateString()]);

        $this->ticket($c1, 'gangguan', 'closed', 4);
        $this->ticket($c2, 'gangguan', 'open');
        $this->ticket($c1, 'pemasangan', 'closed', 1); // bukan gangguan

        return compact('alfa', 'beta', 'zone', 'sfx', 'c1', 'c2', 'c3', 'c4', 'c5');
    }

    private function f(array $extra = []): array
    {
        return BranchReport::filters(array_merge(['mode' => 'month', 'period' => now()->format('Y-m')], $extra));
    }

    private static function row(array $rows, int $key): ?array
    {
        foreach ($rows as $r) if ($r['key'] === $key) return $r;
        return null;
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_agregasi_per_cabang_dan_tanpa_cabang(): void
    {
        $sc = $this->scenario();
        $data = BranchReport::build($this->f(), null);

        $a = self::row($data['rows'], $sc['alfa']);
        $this->assertNotNull($a);
        $this->assertSame([2, 1, 1], [$a['active'], $a['new'], $a['stopped']]);
        $this->assertEqualsWithDelta(300000, $a['mrc'], 0.01);
        $this->assertSame(2, $a['issued_count']);
        $this->assertEqualsWithDelta(300000, $a['issued_amount'], 0.01);
        $this->assertEqualsWithDelta(100000, $a['paid_amount'], 0.01);
        $this->assertSame(33.3, $a['collection_rate']);
        $this->assertEqualsWithDelta(150000, $a['arrears'], 0.01);
        $this->assertSame(1, $a['arrears_customers']);
        $this->assertSame(50.0, $a['arrears_pct']);
        $this->assertSame(2, $a['tickets']);
        $this->assertSame(4.0, $a['avg_resolve_hours']);

        $b = self::row($data['rows'], $sc['beta']);
        $this->assertSame([1, 1], [$b['active'], $b['new']]);
        $this->assertEqualsWithDelta(50000, $b['paid_amount'], 0.01);
        $this->assertSame(50.0, $b['collection_rate']);

        $none = self::row($data['rows'], BranchReport::NO_BRANCH);
        $this->assertNotNull($none);
        $this->assertSame(BranchReport::NO_BRANCH_LABEL, $none['name']);
        $this->assertGreaterThanOrEqual(1, $none['active']);
        $this->assertSame(BranchReport::NO_BRANCH, end($data['rows'])['key']); // "Tanpa cabang" paling bawah

        // Drill-down per area.
        $zones = BranchReport::build($this->f(['branch' => $sc['alfa']]), null, 'zone');
        $this->assertCount(1, $zones['rows']);
        $this->assertSame($sc['zone'], $zones['rows'][0]['key']);
        $this->assertSame(2, $zones['rows'][0]['active']);

        $top = BranchReport::topUnpaid($this->f(['branch' => $sc['alfa']]), null);
        $this->assertSame(['Penunggak Alfa Dua'], array_column($top, 'name'));
        $this->assertEqualsWithDelta(150000, $top[0]['amount'], 0.01);

        // Tren 12 bulan: bulan terakhir = periode.
        $trend = BranchReport::trend($this->f(), null);
        $this->assertCount(BranchReport::TREND_MONTHS, $trend['months']);
        $this->assertSame(now()->format('Y-m'), end($trend['months']));
        $s = collect($trend['series'])->firstWhere('key', $sc['alfa']);
        $this->assertEqualsWithDelta(300000, end($s['issued']), 0.01);
        $this->assertSame(1, end($s['new']));
        $this->assertSame(2, end($s['tickets']));
        $this->assertEqualsWithDelta(150000, $s['issued'][BranchReport::TREND_MONTHS - 2], 0.01);
    }

    public function test_filter_rentang_tanggal(): void
    {
        $f = BranchReport::filters(['mode' => 'range', 'from' => '2026-03-10', 'to' => '2026-01-05']);
        $this->assertSame(['range', '2026-01-05', '2026-03-10'], [$f['mode'], $f['from'], $f['to']]);
        $long = BranchReport::filters(['mode' => 'range', 'from' => '2020-01-01', 'to' => '2026-01-01']);
        $this->assertSame('2026-01-01', $long['to']);
        $this->assertLessThanOrEqual(BranchReport::MAX_RANGE_DAYS, (int) round(\Carbon\Carbon::parse($long['from'])->diffInDays($long['to'])));
        $m = BranchReport::filters(['period' => 'salah']);
        $this->assertSame([now()->format('Y-m'), now()->startOfMonth()->toDateString()], [$m['period'], $m['from']]);
    }

    public function test_user_terbatas_hanya_melihat_cabangnya(): void
    {
        $sc = $this->scenario();
        $u = $this->user('Kepala Cabang Laporan Uji', [BranchReport::PERMISSION]);
        $this->assign($u, $sc['alfa']);

        $this->assertSame([$sc['alfa']], BranchReport::scopeIds($u));
        $data = BranchReport::build($this->f(), BranchReport::scopeIds($u));
        $this->assertSame([$sc['alfa']], array_column($data['rows'], 'key'));

        $this->actingAs($u);
        $this->get(route('branch-reports.index'))->assertOk()
            ->assertSee('Cabang Alfa ' . $sc['sfx'])
            ->assertDontSee('Cabang Beta ' . $sc['sfx'])
            ->assertDontSee(BranchReport::NO_BRANCH_LABEL);
        $this->get(route('branch-reports.index', ['branch' => $sc['beta']]))->assertNotFound();
        $this->get(route('branch-reports.index', ['branch' => 0]))->assertNotFound();

        // Drill-down cabang sendiri: tanpa akses menu Pelanggan → nama penunggak tidak tampil.
        $this->get(route('branch-reports.index', ['branch' => $sc['alfa']]))->assertOk()
            ->assertSee('Zona Alfa ' . $sc['sfx'])
            ->assertDontSee('Penunggak Alfa Dua');
    }

    public function test_admin_halaman_drilldown_dan_ekspor(): void
    {
        $sc = $this->scenario();
        $this->actingAs($this->user('Administrator'));

        $this->get(route('branch-reports.index'))->assertOk()
            ->assertSee('Laporan per Cabang')
            ->assertSee('Cabang Alfa ' . $sc['sfx'])->assertSee('Cabang Beta ' . $sc['sfx'])
            ->assertSee(BranchReport::NO_BRANCH_LABEL)
            ->assertSee('Rp 300.000');
        $this->get(route('branch-reports.index', ['branch' => $sc['alfa']]))->assertOk()
            ->assertSee('Zona Alfa ' . $sc['sfx'])->assertSee('Penunggak Alfa Dua');
        $this->get(route('branch-reports.index', ['mode' => 'range', 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk();

        $res = $this->get(route('branch-reports.export', ['branch' => $sc['alfa']]));
        $res->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $this->actingAs($this->user('Staf Uji Tanpa Izin Laporan Cabang'));
        $this->get(route('branch-reports.index'))->assertRedirect(route('dashboard'));
    }

    public function test_sensor_nominal(): void
    {
        $sc = $this->scenario();
        $this->actingAs($this->user('Staf Laporan Cabang Sensor Uji', [BranchReport::PERMISSION], true));
        $res = $this->get(route('branch-reports.index'))->assertOk();
        $res->assertSee('Cabang Alfa ' . $sc['sfx'])->assertSee('Rp ••••')->assertDontSee('Rp 300.000');
        $this->assertStringNotContainsString('"issued":[', $res->getContent()); // seri uang tren tidak dikirim
        $this->assertStringContainsString('"collection":[', $res->getContent());
        $this->get(route('branch-reports.export'))->assertRedirect();
    }

    public function test_fitur_mati(): void
    {
        $this->scenario();
        Setting::set('branch_enabled', '0');
        $u = $this->user('Administrator');
        $this->actingAs($u);
        $this->get(route('branch-reports.index'))->assertOk()->assertSee('belum aktif')->assertDontSee('Penunggak Alfa Dua');
        $this->get(route('branch-reports.export'))->assertNotFound();
        $this->assertFalse((new BranchSummaryPage())->canView($u));
    }

    public function test_modul_aplikasi_staf_baca_saja(): void
    {
        $sc = $this->scenario();
        $u = $this->user('Administrator');
        $this->assertSame(BranchSummaryPage::class, Registry::map()['ringkasan-cabang'] ?? null);

        $m = Registry::get('ringkasan-cabang');
        $req = Request::create('/api/staff/m/ringkasan-cabang/page', 'GET', ['f' => ['period' => now()->format('Y-m')]]);
        $m->bind($u, $req);
        $this->assertTrue($m->canView($u));
        $this->assertFalse($m->canWrite($u));
        $this->assertSame(BranchReport::PERMISSION, $m->permission());
        $blocks = $m->blocks($u, $req);
        $this->assertNotNull(collect($blocks)->firstWhere('type', 'stats'));
        $this->assertNotNull(collect($blocks)->firstWhere('type', 'chart'));
        $table = collect($blocks)->firstWhere('type', 'table');
        $this->assertContains('Cabang Alfa ' . $sc['sfx'], array_column($table['rows'], 'nama'));

        $req = Request::create('/api/staff/m/ringkasan-cabang/page', 'GET', ['f' => ['period' => now()->format('Y-m'), 'branch' => (string) $sc['alfa']]]);
        $m->bind($u, $req);
        $blocks = $m->blocks($u, $req);
        $list = collect($blocks)->firstWhere('title', 'Tunggakan Terbesar');
        $this->assertSame(['Penunggak Alfa Dua'], array_column($list['items'], 'title'));

        // User terbatas tidak bisa membuka cabang lain lewat f[branch].
        $r = $this->user('Kepala Cabang App Uji', [BranchReport::PERMISSION]);
        $this->assign($r, $sc['alfa']);
        $req = Request::create('/api/staff/m/ringkasan-cabang/page', 'GET', ['f' => ['branch' => (string) $sc['beta']]]);
        $m->bind($r, $req);
        $this->assertSame('text', $m->blocks($r, $req)[0]['type']);
    }
}
