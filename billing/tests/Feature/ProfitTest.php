<?php

namespace Tests\Feature;

use App\AppModules\Profit\ProfitPage;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * LABA PER POP/AREA: pemetaan pelanggan POP → router → OLT → ODC → ODP (+ pelanggan langsung di OLT), dimensi ODC &
 * zona, pendapatan tanpa/dengan PPN, item biaya (tetap + alokasi %, kategori Transaksi Kas, Biaya Rutin, Hutang Vendor,
 * masa berlaku), bagi hasil investor (disetujui vs draft), biaya teknisi per porsi tiket, laba/margin/ARPU, peringkat,
 * tren, halaman admin + izin edit, ekspor CSV, halaman native aplikasi staf + saklar fitur.
 *
 * Periode uji jauh di depan (2031-03) agar data dev yang tersalin ke DB uji tidak ikut terhitung di POP uji.
 */
class ProfitTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PERIOD = '2031-03';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            foreach (['2026_11_30_120000_create_investor_tables.php', '2026_12_01_120000_create_profit_tables.php'] as $f) {
                $file = $app->databasePath('migrations/' . $f);
                foreach (['mysql', 'mysql_b'] as $conn) {
                    DB::setDefaultConnection($conn);
                    try { (require $file)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                    DB::setDefaultConnection($original);
                }
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Profit::ready(self::CONN)) $this->markTestSkipped('Migration Laba per POP/Area belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach (['profit_enabled' => '1', 'profit_exclude_tax' => '1', 'profit_tech_cost' => '0', 'profit_investor_draft' => '0'] as $k => $v) {
            Setting::set($k, $v);
        }
        Profit::flush();
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Profit::flush();
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator', array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf Laba ' . substr(uniqid(), -5), 'email' => 'laba_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    /** POP → router → OLT → ODC → ODP. */
    private function popChain(string $name): array
    {
        $db = DB::connection(self::CONN);
        $ts = ['created_at' => now(), 'updated_at' => now()];
        $sfx = ' ' . substr(uniqid(), -5);
        $pop = $db->table('pops')->insertGetId(['name' => $name . $sfx] + $ts);
        $router = $db->table('network_routers')->insertGetId(['name' => 'Router ' . $name . $sfx, 'pop_id' => $pop] + $ts);
        $olt = $db->table('olt_devices')->insertGetId(['name' => 'OLT ' . $name . $sfx, 'host' => '192.0.2.' . random_int(2, 250), 'router_id' => $router] + $ts);
        $odc = $db->table('odcs')->insertGetId(['name' => 'ODC ' . $name . $sfx, 'olt_device_id' => $olt] + $ts);
        $odp = $db->table('odps')->insertGetId(['name' => 'ODP ' . $name . $sfx, 'odc_id' => $odc] + $ts);
        return ['pop' => $pop, 'router' => $router, 'olt' => $olt, 'odc' => $odc, 'odp' => $odp, 'name' => $name . $sfx];
    }

    private function customer(array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, array_merge(['name' => 'Pelanggan Laba ' . substr(uniqid(), -4)], $attrs));
    }

    private function paid(int $customerId, float $total, string $paidAt, array $invoice = []): int
    {
        $start = \Carbon\Carbon::parse($paidAt)->startOfMonth();
        $inv = $this->insertInvoice(self::CONN, $customerId, array_merge([
            'invoice_number' => 'INV-LB-' . uniqid(), 'total_amount' => $total, 'paid_amount' => $total, 'status' => 'paid',
            'period_start' => $start->toDateString(), 'period_end' => $start->copy()->endOfMonth()->toDateString(),
            'invoice_date' => $start->toDateString(), 'due_date' => $start->copy()->addDays(9)->toDateString(),
        ], $invoice));
        DB::connection(self::CONN)->table('payments')->insert([
            'payment_number' => 'PAY-LB-' . uniqid(), 'invoice_id' => $inv, 'customer_id' => $customerId,
            'amount' => $total, 'method' => 'cash', 'paid_at' => $paidAt, 'created_at' => $paidAt, 'updated_at' => $paidAt,
        ]);
        return $inv;
    }

    /**
     * POP A: a1 (ODP, PPN inklusif 11%, 111.000), a2 (langsung di OLT, 50.000), a3 (inactive, tanpa bayar).
     * POP B: b1 (50.000). a1 juga bayar bulan berikutnya (luar periode).
     */
    private function scenario(): array
    {
        $A = $this->popChain('POP Laba A');
        $B = $this->popChain('POP Laba B');
        $a1 = $this->customer(['odp_id' => $A['odp'], 'name' => 'Andi ODP', 'tax_enabled' => 1]);
        $a2 = $this->customer(['olt_device_id' => $A['olt'], 'name' => 'Ani OLT']);
        $a3 = $this->customer(['odp_id' => $A['odp'], 'status' => 'inactive', 'name' => 'Agus Isolir']);
        $b1 = $this->customer(['odp_id' => $B['odp'], 'name' => 'Budi B']);
        $this->paid($a1, 111000, '2031-03-10 10:00:00', ['tax_percent' => 11, 'tax_amount' => 0]);
        $this->paid($a2, 50000, '2031-03-12 10:00:00');
        $this->paid($b1, 50000, '2031-03-15 10:00:00');
        $this->paid($a1, 111000, '2031-04-02 10:00:00', ['tax_percent' => 11, 'tax_amount' => 0]);
        return compact('A', 'B', 'a1', 'a2', 'a3', 'b1');
    }

    private function item(int $popId, array $attrs = []): ProfitCostItem
    {
        return ProfitCostItem::create(array_merge([
            'scope_type' => 'pop', 'scope_id' => $popId, 'scope_name' => 'POP uji', 'category' => 'bandwidth', 'name' => 'Biaya ' . substr(uniqid(), -4),
            'source' => 'fixed', 'amount' => 0, 'allocation_percent' => 100, 'is_active' => true,
        ], $attrs));
    }

    // ── Pendapatan & pemetaan ────────────────────────────────────────────────

    public function test_pendapatan_per_pop_odc_zona_tanpa_dan_dengan_ppn(): void
    {
        $sc = $this->scenario();

        $rep = Profit::report('pop', self::PERIOD, true);
        $a = $rep['rows'][$sc['A']['pop']];
        $this->assertEqualsWithDelta(150000, $a['revenue'], 0.01);   // 100.000 (tanpa PPN) + 50.000
        $this->assertSame(2, $a['customers']);                         // a3 inactive tidak dihitung aktif
        $this->assertSame(2, $a['paying']);
        $this->assertEqualsWithDelta(75000, $a['arpu'], 0.01);
        $this->assertEqualsWithDelta(150000, $a['profit'], 0.01);
        $this->assertEqualsWithDelta(100.0, $a['margin'], 0.01);
        $this->assertEqualsWithDelta(50000, $rep['rows'][$sc['B']['pop']]['revenue'], 0.01);

        Profit::flush();
        $this->assertEqualsWithDelta(161000, Profit::report('pop', self::PERIOD, false)['rows'][$sc['A']['pop']]['revenue'], 0.01);

        // ODC: hanya pelanggan lewat ODP (a2 langsung di OLT tidak masuk ODC).
        $odc = Profit::report('odc', self::PERIOD, true)['rows'][$sc['A']['odc']];
        $this->assertEqualsWithDelta(100000, $odc['revenue'], 0.01);

        // Zona: customers.zone_id.
        $zone = DB::connection(self::CONN)->table('zones')->insertGetId(['name' => 'Area Laba ' . substr(uniqid(), -4), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::connection(self::CONN)->table('customers')->whereIn('id', [$sc['a1'], $sc['b1']])->update(['zone_id' => $zone]);
        Profit::flush();
        $this->assertEqualsWithDelta(150000, Profit::report('zone', self::PERIOD, true)['rows'][$zone]['revenue'], 0.01);

        // Tren 6 bulan berakhir di periode; peringkat POP A di atas POP B.
        $trend = Profit::trend('pop', self::PERIOD, true, 6, $sc['A']['pop']);
        $this->assertCount(6, $trend);
        $this->assertSame(self::PERIOD, $trend[5]['period']);
        $this->assertEqualsWithDelta(150000, $trend[5]['revenue'], 0.01);
        $this->assertEqualsWithDelta(0, $trend[4]['revenue'], 0.01);
        $rank = Profit::ranking(Profit::report('pop', self::PERIOD, true), 1000);
        $ids = array_column($rank['best'], 'id');
        $this->assertLessThan(array_search($sc['B']['pop'], $ids, true), array_search($sc['A']['pop'], $ids, true));
    }

    // ── Biaya ────────────────────────────────────────────────────────────────

    public function test_item_biaya_tetap_alokasi_masa_berlaku_dan_sumber_finance(): void
    {
        $sc = $this->scenario();
        $pop = $sc['A']['pop'];
        $this->item($pop, ['category' => 'bandwidth', 'amount' => 300000, 'allocation_percent' => 50]);         // 150.000
        $this->item($pop, ['category' => 'sewa', 'amount' => 999999, 'start_period' => '2031-04']);             // belum berlaku
        $this->item($pop, ['category' => 'lainnya', 'amount' => 999999, 'is_active' => false]);                 // nonaktif

        $db = DB::connection(self::CONN);
        $expectListrik = 0.0;
        $expectLain = 0.0;
        if (Schema::connection(self::CONN)->hasTable('finance_transactions') && Schema::connection(self::CONN)->hasTable('finance_recurrings')) {
            $acc = $db->table('finance_accounts')->insertGetId(['name' => 'Kas Laba Uji', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $cat = $db->table('finance_categories')->insertGetId(['name' => 'Listrik POP Uji', 'type' => 'expense', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            foreach ([['2031-03-05', 80000], ['2031-04-05', 70000]] as [$d, $amt]) {
                $db->table('finance_transactions')->insert(['trx_number' => 'TRX-LB-' . uniqid(), 'type' => 'expense', 'account_id' => $acc,
                    'category_id' => $cat, 'amount' => $amt, 'trx_date' => $d, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->item($pop, ['category' => 'listrik', 'source' => 'finance_category', 'source_id' => $cat]);  // 80.000
            $expectListrik = 80000;

            $rec = $db->table('finance_recurrings')->insertGetId(['type' => 'expense', 'account_id' => $acc, 'amount' => 120000,
                'description' => 'Sewa rutin uji', 'day_of_month' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->item($pop, ['category' => 'lainnya', 'source' => 'finance_recurring', 'source_id' => $rec]); // belum tercatat → 120.000
            $expectLain = 120000;
        }

        $rep = Profit::report('pop', self::PERIOD, true);
        $a = $rep['rows'][$pop];
        $this->assertEqualsWithDelta(150000, $a['costs']['bandwidth'], 0.01);
        $this->assertEqualsWithDelta(0, $a['costs']['sewa'], 0.01);
        $this->assertEqualsWithDelta($expectListrik, $a['costs']['listrik'], 0.01);
        $this->assertEqualsWithDelta($expectLain, $a['costs']['lainnya'], 0.01);
        $this->assertEqualsWithDelta(150000 + $expectListrik + $expectLain, $a['cost_total'], 0.01);
        $this->assertEqualsWithDelta(150000 - $a['cost_total'], $a['profit'], 0.01);
        $this->assertEqualsWithDelta(round($a['profit'] / 150000 * 100, 1), $a['margin'], 0.01);
        $this->assertCount($expectListrik > 0 ? 5 : 3, $rep['items'][$pop]);

        if ($expectLain > 0) {
            // Biaya Rutin yang sudah tercatat bulan itu → nominal transaksi sebenarnya.
            $recItem = ProfitCostItem::where('scope_id', $pop)->where('source', 'finance_recurring')->first();
            $db->table('finance_transactions')->insert(['trx_number' => 'TRX-LB-' . uniqid(), 'type' => 'expense',
                'account_id' => $db->table('finance_accounts')->where('name', 'Kas Laba Uji')->value('id'), 'amount' => 125000,
                'trx_date' => '2031-03-01', 'reference' => 'RUTIN-' . $recItem->source_id . '-203103', 'created_at' => now(), 'updated_at' => now()]);
            $this->assertEqualsWithDelta(125000, Profit::itemAmount($recItem, self::PERIOD), 0.01);
        }

        if (Schema::connection(self::CONN)->hasTable('finance_bills')) {
            $supplier = 'ISP Upstream Uji ' . substr(uniqid(), -4);
            foreach ([['unpaid', 70000], ['void', 50000]] as [$st, $amt]) {
                $db->table('finance_bills')->insert(['bill_number' => 'BILL-LB-' . uniqid(), 'supplier_name' => $supplier, 'amount' => $amt,
                    'bill_date' => '2031-03-03', 'due_date' => '2031-03-20', 'status' => $st, 'created_at' => now(), 'updated_at' => now()]);
            }
            $bill = $this->item($pop, ['source' => 'finance_bill', 'source_text' => $supplier]);
            $this->assertEqualsWithDelta(70000, Profit::itemAmount($bill, self::PERIOD), 0.01);
            $this->assertEqualsWithDelta(0, Profit::itemAmount($bill, '2031-04'), 0.01);
        }
    }

    public function test_bagi_hasil_investor_hanya_laporan_disetujui_kecuali_opsi_draft(): void
    {
        if (!InvestorService::ready(self::CONN)) $this->markTestSkipped('Tabel investor belum ada.');
        $sc = $this->scenario();
        $pop = $sc['A']['pop'];
        $inv = Investor::create(['name' => 'Investor Laba', 'is_active' => true]);
        $k = InvestorContract::create([
            'investor_id' => $inv->id, 'name' => 'Kontrak POP Laba', 'capital_amount' => 0, 'start_date' => '2031-01-01',
            'share_percent' => 40, 'basis' => 'paid', 'exclude_tax' => true, 'monthly_cost' => 10000, 'stop_at_payback' => false, 'status' => 'active',
        ]);
        InvestorService::syncScopes($k, InvestorService::resolveScopes(['pop' => [$pop]]));
        $s = InvestorService::generate($k->fresh(), self::PERIOD);
        $this->assertEqualsWithDelta(50000, (float) $s->net_amount, 0.01);         // 150.000 × 40% − 10.000

        $this->assertEqualsWithDelta(0, Profit::report('pop', self::PERIOD, true)['rows'][$pop]['costs']['investor'], 0.01);

        Setting::set('profit_investor_draft', '1');
        Profit::flush();
        $this->assertEqualsWithDelta(50000, Profit::report('pop', self::PERIOD, true)['rows'][$pop]['costs']['investor'], 0.01);

        Setting::set('profit_investor_draft', '0');
        InvestorService::approve($s, null);
        Profit::flush();
        $a = Profit::report('pop', self::PERIOD, true)['rows'][$pop];
        $this->assertEqualsWithDelta(50000, $a['costs']['investor'], 0.01);
        $this->assertEqualsWithDelta(100000, $a['profit'], 0.01);
        $this->assertEqualsWithDelta(0, Profit::report('pop', self::PERIOD, true)['rows'][$sc['B']['pop']]['costs']['investor'], 0.01);
    }

    public function test_biaya_teknisi_dibagi_menurut_tiket(): void
    {
        $sc = $this->scenario();
        $db = DB::connection(self::CONN);
        foreach ([$sc['a1'], $sc['a1'], $sc['a2'], $sc['b1']] as $i => $cid) {
            $db->table('tickets')->insert([
                'ticket_number' => 'TLB-' . random_int(100000, 999999) . $i, 'type' => 'gangguan', 'customer_id' => $cid,
                'title' => 'Gangguan uji laba', 'priority' => 'medium', 'status' => 'closed',
                'created_at' => '2031-03-0' . ($i + 1) . ' 09:00:00', 'updated_at' => '2031-03-0' . ($i + 1) . ' 09:00:00',
            ]);
        }

        $this->assertEqualsWithDelta(0, Profit::report('pop', self::PERIOD, true)['rows'][$sc['A']['pop']]['costs']['teknisi'], 0.01);

        Setting::set('profit_tech_cost', '100000');
        Profit::flush();
        $rep = Profit::report('pop', self::PERIOD, true);
        $this->assertEqualsWithDelta(75000, $rep['rows'][$sc['A']['pop']]['costs']['teknisi'], 0.01);
        $this->assertEqualsWithDelta(25000, $rep['rows'][$sc['B']['pop']]['costs']['teknisi'], 0.01);
        $this->assertEqualsWithDelta(100000, $rep['totals']['costs']['teknisi'], 0.01);
    }

    // ── Halaman admin ────────────────────────────────────────────────────────

    public function test_halaman_admin_izin_item_biaya_rincian_dan_ekspor(): void
    {
        $sc = $this->scenario();
        $pop = $sc['A']['pop'];
        $q = ['dimension' => 'pop', 'period' => self::PERIOD, 'ex_tax' => 1];

        $viewer = $this->user('Staf Lihat Laba Uji', ['profit.index']);
        $this->actingAs($viewer);
        $this->get(route('profit.index', $q))->assertOk()->assertSee($sc['A']['name']);
        $this->get(route('profit.show', ['dimension' => 'pop', 'entity' => $pop] + $q))->assertOk()->assertSee('Andi ODP');
        $this->post(route('profit.items.store'), ['scope_type' => 'pop', 'scope_id' => $pop, 'category' => 'listrik', 'name' => 'Tidak Boleh',
            'source' => 'fixed', 'amount' => 1000, 'allocation_percent' => 100])->assertSessionHas('error');
        $this->assertFalse(ProfitCostItem::where('name', 'Tidak Boleh')->exists());

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Tanpa Izin Laba Uji'));
        $this->get(route('profit.index'))->assertRedirect(route('dashboard'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user());
        $this->post(route('profit.items.store'), ['scope_type' => 'pop', 'scope_id' => $pop, 'category' => 'listrik', 'name' => 'PLN POP Uji',
            'source' => 'fixed', 'amount' => 40000, 'allocation_percent' => 100, 'is_active' => 1])->assertRedirect();
        $item = ProfitCostItem::where('name', 'PLN POP Uji')->firstOrFail();
        $this->assertSame($pop, $item->scope_id);
        $this->post(route('profit.items.store'), ['scope_type' => 'pop', 'scope_id' => 99999999, 'category' => 'listrik', 'name' => 'Salah',
            'source' => 'fixed', 'amount' => 1, 'allocation_percent' => 100])->assertSessionHasErrors('scope_id');
        $this->post(route('profit.items.store'), ['scope_type' => 'pop', 'scope_id' => $pop, 'category' => 'listrik', 'name' => 'Salah',
            'source' => 'finance_bill', 'allocation_percent' => 100])->assertSessionHasErrors('source_text');

        $this->get(route('profit.show', ['dimension' => 'pop', 'entity' => $pop] + $q))->assertOk()->assertSee('PLN POP Uji');
        $this->put(route('profit.items.update', $item->id), ['scope_type' => 'pop', 'scope_id' => $pop, 'category' => 'listrik', 'name' => 'PLN POP Uji',
            'source' => 'fixed', 'amount' => 60000, 'allocation_percent' => 50, 'is_active' => 1])->assertRedirect();
        $this->assertEqualsWithDelta(30000, Profit::itemAmount($item->fresh(), self::PERIOD), 0.01);

        $res = $this->get(route('profit.export', $q));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString($sc['A']['name'], $csv);
        $this->assertStringContainsString('Total', $csv);

        $this->post(route('profit.settings.update'), ['profit_tech_cost' => 250000, 'profit_exclude_tax' => 1])->assertSessionHas('success');
        $this->assertSame('0', (string) setting('profit_enabled'));
        $this->assertEqualsWithDelta(250000, Profit::techCost(), 0.01);

        $this->delete(route('profit.items.destroy', $item->id))->assertSessionHas('success');
        $this->assertFalse(ProfitCostItem::whereKey($item->id)->exists());
    }

    // ── Aplikasi staf ────────────────────────────────────────────────────────

    public function test_halaman_native_aplikasi_staf_baca_saja_dan_saklar(): void
    {
        $sc = $this->scenario();
        $u = $this->user();

        $this->assertSame(ProfitPage::class, Registry::map()['laba-pop'] ?? null);
        $m = Registry::get('laba-pop');
        $req = Request::create('/api/staff/m/laba-pop/page', 'GET', ['f' => ['dimension' => 'pop', 'period' => self::PERIOD]]);
        $m->bind($u, $req);
        $this->assertTrue($m->canView($u));
        $this->assertFalse($m->canWrite($u));
        $this->assertSame('profit.index', $m->permission());

        $blocks = $m->blocks($u, $req);
        $types = array_column($blocks, 'type');
        $this->assertContains('stats', $types);
        $this->assertContains('chart', $types);
        $table = collect($blocks)->firstWhere('type', 'table');
        $this->assertContains($sc['A']['name'], array_column($table['rows'], 'nama'));

        $req2 = Request::create('/api/staff/m/laba-pop/page', 'GET', ['f' => ['dimension' => 'pop', 'period' => self::PERIOD, 'entity' => (string) $sc['A']['pop']]]);
        $m->bind($u, $req2);
        $drill = $m->blocks($u, $req2);
        $this->assertStringContainsString($sc['A']['name'], $drill[0]['title']);
        $list = collect($drill)->firstWhere('type', 'list');
        $this->assertContains('Andi ODP', array_column($list['items'], 'title'));

        $this->assertFalse($m->canView($this->user('Staf Tanpa Izin Laba App')));

        Setting::set('profit_enabled', '0');
        $this->assertFalse($m->canView($u));
    }
}
