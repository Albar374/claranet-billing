<?php

namespace Tests\Feature;

use App\AppModules\Investor\InvestorStatementModule;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorException;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Investor\InvestorStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * BAGI HASIL INVESTOR: cakupan area (zona, ODC→ODP), basis paid (tanpa PPN) & billed, potongan biaya tetap,
 * batas balik modal + kontrak selesai, idempotensi investor:statement + hitung ulang draft, alur
 * draft→approved→paid (+ Transaksi Kas), izin lihat vs setujui/bayar, link publik (hanya data investor itu,
 * tanpa data pribadi pelanggan), WA ringkasan, modul aplikasi staf, saklar fitur mati.
 */
class InvestorTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const PERIOD = '2026-10';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_30_120000_create_investor_tables.php');
            $original = DB::getDefaultConnection();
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
        if (!InvestorService::ready(self::CONN)) $this->markTestSkipped('Migration Bagi Hasil Investor belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach (['investor_enabled' => '1', 'investor_notify_staff' => '1', 'investor_wa_message' => '', 'whatsapp_enabled' => '0'] as $k => $v) {
            Setting::set($k, $v);
        }
        Registry::flush();
    }

    protected function tearDown(): void
    {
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
            'name' => 'Staf Investor ' . substr(uniqid(), -5), 'email' => 'inv_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function zone(string $name = 'Area Investor'): int
    {
        return DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => $name . ' ' . substr(uniqid(), -4), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, array_merge([
            'name' => 'Pelanggan Investor ' . substr(uniqid(), -4), 'service_status' => 'aktif', 'whatsapp' => '081299998888',
        ], $attrs));
    }

    private function invoice(int $customerId, float $total, string $periodStart, array $attrs = []): int
    {
        $start = \Carbon\Carbon::parse($periodStart);
        return $this->insertInvoice(self::CONN, $customerId, array_merge([
            'total_amount' => $total, 'period_start' => $start->toDateString(), 'period_end' => $start->copy()->endOfMonth()->toDateString(),
            'invoice_date' => $start->toDateString(), 'due_date' => $start->copy()->addDays(9)->toDateString(),
        ], $attrs));
    }

    private function payment(int $invoiceId, int $customerId, float $amount, string $paidAt): int
    {
        return DB::connection(self::CONN)->table('payments')->insertGetId([
            'payment_number' => 'PAY-INV-' . uniqid(), 'invoice_id' => $invoiceId, 'customer_id' => $customerId,
            'amount' => $amount, 'method' => 'cash', 'paid_at' => $paidAt, 'created_at' => $paidAt, 'updated_at' => $paidAt,
        ]);
    }

    private function investor(array $attrs = []): Investor
    {
        return Investor::create(array_merge(['name' => 'Investor ' . substr(uniqid(), -4), 'phone' => '081211112222', 'is_active' => true], $attrs));
    }

    private function contract(Investor $i, array $scopes, array $attrs = []): InvestorContract
    {
        $k = InvestorContract::create(array_merge([
            'investor_id' => $i->id, 'name' => 'Kontrak ' . substr(uniqid(), -4), 'capital_amount' => 10000000,
            'start_date' => '2026-01-01', 'share_percent' => 40, 'basis' => 'paid', 'exclude_tax' => true,
            'monthly_cost' => 10000, 'stop_at_payback' => false, 'status' => 'active',
        ], $attrs));
        InvestorService::syncScopes($k, InvestorService::resolveScopes($scopes));
        return $k->fresh();
    }

    /** Zona dengan 2 pelanggan berbayar di periode (satu kena PPN inklusif 11%) + 1 pelanggan zona lain. */
    private function paidScenario(): array
    {
        $z = $this->zone();
        $other = $this->zone('Area Lain');
        $taxed = $this->customer(['zone_id' => $z, 'name' => 'Budi Pajak', 'tax_enabled' => 1]);
        $plain = $this->customer(['zone_id' => $z, 'name' => 'Siti Biasa']);
        $outside = $this->customer(['zone_id' => $other, 'name' => 'Luar Cakupan']);

        $i1 = $this->invoice($taxed, 111000, '2026-10-01', ['tax_percent' => 11, 'tax_amount' => 0, 'status' => 'paid', 'paid_amount' => 111000]);
        $this->payment($i1, $taxed, 111000, '2026-10-15 10:00:00');
        $i2 = $this->invoice($plain, 50000, '2026-10-01', ['status' => 'paid', 'paid_amount' => 50000]);
        $this->payment($i2, $plain, 50000, '2026-10-20 09:00:00');
        $i3 = $this->invoice($plain, 50000, '2026-11-01');
        $this->payment($i3, $plain, 50000, '2026-11-02 09:00:00');          // luar periode
        $i4 = $this->invoice($outside, 80000, '2026-10-01');
        $this->payment($i4, $outside, 80000, '2026-10-10 09:00:00');      // luar cakupan

        return ['zone' => $z, 'taxed' => $taxed, 'plain' => $plain, 'outside' => $outside];
    }

    // ── Perhitungan ──────────────────────────────────────────────────────────

    public function test_basis_paid_tanpa_ppn_potongan_dan_cakupan_zona(): void
    {
        $sc = $this->paidScenario();
        $k = $this->contract($this->investor(), ['zone' => [$sc['zone']]]);

        $s = InvestorService::generate($k, self::PERIOD);

        $this->assertSame('draft', $s->status);
        $this->assertSame(2, $s->customers_count);
        $this->assertSame(2, $s->items_count);
        $this->assertEqualsWithDelta(161000, (float) $s->gross_amount, 0.01);
        $this->assertEqualsWithDelta(11000, (float) $s->tax_amount, 0.01);
        $this->assertEqualsWithDelta(150000, (float) $s->base_amount, 0.01);
        $this->assertEqualsWithDelta(60000, (float) $s->share_amount, 0.01);
        $this->assertEqualsWithDelta(10000, (float) $s->cost_amount, 0.01);
        $this->assertEqualsWithDelta(50000, (float) $s->net_amount, 0.01);
        $names = $s->lines()->pluck('customer_name')->all();
        $this->assertContains('Budi Pajak', $names);
        $this->assertNotContains('Luar Cakupan', $names);

        // Tanpa opsi "tanpa PPN": dasar = nominal penuh.
        $k->update(['exclude_tax' => false]);
        $s = InvestorService::generate($k->fresh(), self::PERIOD, null, true);
        $this->assertEqualsWithDelta(161000, (float) $s->base_amount, 0.01);
        $this->assertEqualsWithDelta(0, (float) $s->tax_amount, 0.01);
    }

    public function test_basis_billed_dan_cakupan_odc_ke_odp(): void
    {
        $odc = DB::connection(self::CONN)->table('odcs')->insertGetId(['name' => 'ODC Uji', 'created_at' => now(), 'updated_at' => now()]);
        $odp = DB::connection(self::CONN)->table('odps')->insertGetId(['name' => 'ODP Uji 1', 'odc_id' => $odc, 'created_at' => now(), 'updated_at' => now()]);
        $c = $this->customer(['odp_id' => $odp, 'name' => 'Pelanggan ODP']);
        $this->invoice($c, 200000, '2026-10-01');                                      // belum dibayar tetap dihitung (billed)
        $this->invoice($c, 200000, '2026-09-01', ['status' => 'paid']);               // periode lain
        $cancel = $this->customer(['odp_id' => $odp]);
        $this->invoice($cancel, 150000, '2026-10-01', ['status' => 'cancelled']);     // dibatalkan → tidak dihitung

        $k = $this->contract($this->investor(), ['odc' => [$odc]], ['basis' => 'billed', 'share_percent' => 25, 'monthly_cost' => 0]);
        $s = InvestorService::generate($k, self::PERIOD);

        $this->assertSame(1, $s->items_count);
        $this->assertEqualsWithDelta(200000, (float) $s->base_amount, 0.01);
        $this->assertEqualsWithDelta(50000, (float) $s->net_amount, 0.01);
        $this->assertSame('ODP Uji 1', $s->lines()->value('area_name'));
    }

    public function test_batas_balik_modal_dan_kontrak_selesai(): void
    {
        $sc = $this->paidScenario();
        $k = $this->contract($this->investor(), ['zone' => [$sc['zone']]], ['capital_amount' => 30000, 'stop_at_payback' => true]);

        $s = InvestorService::generate($k, self::PERIOD);
        $this->assertTrue($s->capped);
        $this->assertEqualsWithDelta(30000, (float) $s->net_amount, 0.01);

        $admin = $this->user();
        InvestorService::approve($s, $admin->id);
        InvestorService::markPaid($s->fresh(), ['paid_at' => '2026-11-05', 'payout_method' => 'transfer'], null, $admin->id);

        $this->assertSame('completed', $k->fresh()->status);
        $this->assertSame(100.0, InvestorService::payback($k->fresh())['percent']);
        $this->assertFalse(InvestorService::isEligible($k->fresh(), '2026-11'));
    }

    // ── Idempotensi & alur status ────────────────────────────────────────────

    public function test_command_idempoten_hitung_ulang_draft_dan_kunci_setelah_disetujui(): void
    {
        $sc = $this->paidScenario();
        $admin = $this->user();
        $k = $this->contract($this->investor(), ['zone' => [$sc['zone']]]);
        $this->contract($this->investor(), ['zone' => [$sc['zone']]], ['status' => 'paused']);   // dijeda → tidak dibuat
        $this->contract($this->investor(), ['zone' => [$sc['zone']]], ['start_date' => '2026-12-01']); // belum mulai

        Artisan::call('investor:statement', ['--period' => self::PERIOD]);
        Artisan::call('investor:statement', ['--period' => self::PERIOD]);

        $this->assertSame(1, InvestorStatement::where('period', self::PERIOD)->count());
        $s = InvestorStatement::where('contract_id', $k->id)->firstOrFail();
        $this->assertSame(2, $s->lines()->count());
        $this->assertTrue(StaffNotification::where('user_id', $admin->id)->where('type', 'investor_statement')->exists());

        // Pembayaran baru masuk → hitung ulang draft mengikuti.
        $inv = $this->invoice($sc['plain'], 20000, '2026-10-05', ['period_start' => '2026-10-05']);
        $this->payment($inv, $sc['plain'], 20000, '2026-10-25 08:00:00');
        $s = InvestorService::generate($k, self::PERIOD, $admin->id, true);
        $this->assertSame(3, $s->lines()->count());
        $this->assertEqualsWithDelta(170000, (float) $s->base_amount, 0.01);

        InvestorService::approve($s, $admin->id);
        try {
            InvestorService::generate($k, self::PERIOD, $admin->id, true);
            $this->fail('Laporan disetujui tidak boleh dihitung ulang.');
        } catch (InvestorException $e) {
            $this->assertStringContainsString('tidak bisa dihitung ulang', $e->getMessage());
        }
        InvestorService::revert($s->fresh());
        $this->assertSame('draft', $s->fresh()->status);

        // Saklar mati → command tidak membuat laporan.
        Setting::set('investor_enabled', '0');
        Artisan::call('investor:statement', ['--period' => '2026-09']);
        $this->assertSame(0, InvestorStatement::where('period', '2026-09')->count());
    }

    // ── Web & izin ───────────────────────────────────────────────────────────

    public function test_halaman_admin_izin_setujui_bayar_dan_transaksi_kas(): void
    {
        $sc = $this->paidScenario();
        $investor = $this->investor(['name' => 'Pak Investor Uji']);
        $k = $this->contract($investor, ['zone' => [$sc['zone']]], ['name' => 'Kontrak Blok Uji']);
        $s = InvestorService::generate($k, self::PERIOD);

        // Staf hanya lihat: bisa membuka, tidak bisa setujui / kelola.
        $viewer = $this->user('Staf Lihat Investor Uji', ['investor.index']);
        $this->actingAs($viewer);
        $this->get(route('investor.index'))->assertOk()->assertSee('Kontrak Blok Uji');
        $this->get(route('investor.statements.show', $s->id))->assertOk()->assertSee('Budi Pajak');
        $this->post(route('investor.payout.approve', $s->id))->assertRedirect(route('dashboard'));
        $this->assertSame('draft', $s->fresh()->status);
        $this->post(route('investor.investors.store'), ['name' => 'Tidak Boleh'])->assertSessionHas('error');
        $this->assertFalse(Investor::where('name', 'Tidak Boleh')->exists());

        // Staf tanpa izin sama sekali.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Tanpa Izin Investor Uji'));
        $this->get(route('investor.index'))->assertRedirect(route('dashboard'));

        // Administrator: setujui → bayar + catat Transaksi Kas.
        $this->app['auth']->forgetGuards();
        $admin = $this->user();
        $this->actingAs($admin);
        $this->post(route('investor.payout.approve', $s->id))->assertSessionHas('success');
        $this->assertSame('approved', $s->fresh()->status);

        $payload = ['paid_at' => '2026-11-05', 'payout_method' => 'transfer', 'payout_reference' => 'TRF-001'];
        $accountId = null;
        if (Schema::connection(self::CONN)->hasTable('finance_accounts') && Schema::connection(self::CONN)->hasTable('finance_transactions')) {
            $accountId = DB::connection(self::CONN)->table('finance_accounts')->insertGetId([
                'name' => 'Kas Uji Investor', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $payload['finance_account_id'] = $accountId;
        }
        $this->post(route('investor.payout.pay', $s->id), $payload)->assertSessionHas('success');
        $s = $s->fresh();
        $this->assertSame('paid', $s->status);
        $this->assertSame('TRF-001', $s->payout_reference);
        if ($accountId) {
            $trx = DB::connection(self::CONN)->table('finance_transactions')->where('id', $s->finance_transaction_id)->first();
            $this->assertNotNull($trx);
            $this->assertSame('expense', $trx->type);
            $this->assertEqualsWithDelta(50000, (float) $trx->amount, 0.01);
            $this->assertSame($s->number, $trx->reference);
        }

        // Kelola: buat investor + kontrak lewat form.
        $this->post(route('investor.investors.store'), ['name' => 'Investor Form Uji', 'phone' => '0812', 'is_active' => 1])->assertRedirect();
        $new = Investor::where('name', 'Investor Form Uji')->firstOrFail();
        $this->post(route('investor.contracts.store'), [
            'investor_id' => $new->id, 'name' => 'Kontrak Form Uji', 'capital_amount' => 5000000, 'start_date' => '2026-10-01',
            'share_percent' => 30, 'basis' => 'paid', 'status' => 'active', 'exclude_tax' => 1, 'scopes' => ['zone' => [$sc['zone']]],
        ])->assertRedirect();
        $nk = InvestorContract::where('name', 'Kontrak Form Uji')->firstOrFail();
        $this->assertSame(1, $nk->areas()->count());
        $this->get(route('investor.contracts.show', $nk->id))->assertOk()->assertSee('Siti Biasa');
        $this->post(route('investor.contracts.store'), [
            'investor_id' => $new->id, 'name' => 'Tanpa Cakupan', 'capital_amount' => 1, 'start_date' => '2026-10-01',
            'share_percent' => 30, 'basis' => 'paid', 'status' => 'active',
        ])->assertSessionHasErrors('scopes');
    }

    // ── Link publik ──────────────────────────────────────────────────────────

    public function test_link_publik_hanya_laporan_investor_itu_tanpa_data_pribadi(): void
    {
        $sc = $this->paidScenario();
        $admin = $this->user();
        $mine = $this->investor(['name' => 'Investor Pemilik Link']);
        $other = $this->investor(['name' => 'Investor Lain Rahasia']);
        $k1 = $this->contract($mine, ['zone' => [$sc['zone']]], ['name' => 'Kontrak Milik Saya']);
        $k2 = $this->contract($other, ['zone' => [$sc['zone']]], ['name' => 'Kontrak Orang Lain']);
        $s1 = InvestorService::generate($k1, self::PERIOD);
        $s2 = InvestorService::generate($k2, self::PERIOD);
        InvestorService::approve($s2, $admin->id);
        $draft = InvestorService::generate($k1, '2026-09');

        $token = InvestorService::shareToken($mine);
        // Link belum diaktifkan → 404.
        $this->get(route('investor.share', $token))->assertNotFound();
        $mine->forceFill(['share_enabled' => true])->save();

        // Draft belum tampil.
        $this->get(route('investor.share', $token))->assertOk()->assertSee('Belum ada laporan')->assertDontSee('Kontrak Orang Lain');

        InvestorService::approve($s1, $admin->id);
        $res = $this->get(route('investor.share', $token));
        $res->assertOk()->assertSee('Kontrak Milik Saya')->assertSee('Budi Pajak')
            ->assertDontSee('Investor Lain Rahasia')->assertDontSee('Kontrak Orang Lain')
            ->assertDontSee('081299998888')->assertDontSee('Jl. Tes No. 1');
        $this->get(route('investor.share', $token) . '?laporan=' . $s2->id)->assertOk()->assertDontSee('Kontrak Orang Lain');

        // PDF laporan investor lain / draft → 404.
        $this->get(route('investor.share.pdf', ['token' => $token, 'statement' => $s2->id]))->assertNotFound();
        $this->get(route('investor.share.pdf', ['token' => $token, 'statement' => $draft->id]))->assertNotFound();

        // Token dibuat ulang → token lama tidak berlaku; fitur mati → 404.
        $newToken = InvestorService::shareToken($mine->fresh(), true);
        $this->get(route('investor.share', $token))->assertNotFound();
        $this->get(route('investor.share', $newToken))->assertOk();
        Setting::set('investor_enabled', '0');
        $this->get(route('investor.share', $newToken))->assertNotFound();
    }

    public function test_wa_ringkasan_hanya_setelah_disetujui(): void
    {
        $sc = $this->paidScenario();
        $wa = new FakeInvestorWhatsapp();
        $this->instance(WhatsappService::class, $wa);
        Setting::set('whatsapp_enabled', '1');
        $i = $this->investor(['name' => 'Investor WA', 'phone' => '081277776666']);
        $s = InvestorService::generate($this->contract($i, ['zone' => [$sc['zone']]], ['name' => 'Kontrak WA']), self::PERIOD);

        try {
            InvestorService::sendWa($s);
            $this->fail('Draft tidak boleh dikirim.');
        } catch (InvestorException) {
            $this->assertSame([], $wa->sent);
        }

        InvestorService::approve($s, $this->user()->id);
        $this->assertTrue(InvestorService::sendWa($s->fresh()));
        $this->assertSame('6281277776666', $wa->sent[0]['phone']);
        $this->assertStringContainsString('Kontrak WA', $wa->sent[0]['message']);
        $this->assertStringContainsString('Rp 50.000', $wa->sent[0]['message']);
        $this->assertNotNull($s->fresh()->wa_sent_at);
    }

    // ── Modul aplikasi staf ──────────────────────────────────────────────────

    public function test_modul_aplikasi_staf_baca_saja(): void
    {
        $sc = $this->paidScenario();
        $s = InvestorService::generate($this->contract($this->investor(['name' => 'Investor App']), ['zone' => [$sc['zone']]]), self::PERIOD);
        $u = $this->user();

        $this->assertSame(InvestorStatementModule::class, Registry::map()['bagi-hasil-investor'] ?? null);
        $m = Registry::get('bagi-hasil-investor');
        $req = Request::create('/api/staff/m/bagi-hasil-investor', 'GET');
        $m->bind($u, $req);
        $this->assertTrue($m->canView($u));
        $this->assertFalse($m->canWrite($u));
        $this->assertSame('investor.index', $m->permission());
        $rows = $m->query($u, $req)->get();
        $this->assertContains($s->id, $rows->pluck('id')->map(fn ($v) => (int) $v)->all());
        $row = $m->row($rows->firstWhere('id', $s->id));
        $this->assertStringStartsWith('Investor App', $row['title']);
        $detail = $m->detail($rows->firstWhere('id', $s->id));
        $this->assertNotEmpty($detail['sections'][0]['fields'] ?? []);
        $this->assertIsArray($m->filters());
        $this->assertIsArray($m->listSummary($m->query($u, $req), $u));

        $viewer = $this->user('Staf Tanpa Izin Investor App');
        $this->assertFalse($m->canView($viewer));
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeInvestorWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message, 'type' => $notificationType];
        return true;
    }
}
