<?php

namespace Tests\Feature;

use App\AppModules\Kolektor\CollectorDepositModule;
use App\AppModules\Kolektor\CollectorReviewModule;
use App\AppModules\Kolektor\CollectorTaskModule;
use App\AppModules\Registry;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorAssignment;
use App\Support\Features\Collector\CollectorDeposit;
use App\Support\Features\Collector\CollectorException;
use App\Support\Features\Collector\CollectorVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * KOLEKTOR LAPANGAN: cakupan penugasan (area vs pelanggan langsung), bayar tunai lewat InvoiceService::pay
 * (cash + catatan kolektor), aturan bayar sebagian, kunjungan janji bayar, setoran + selisih, tolak setoran,
 * larangan meninjau setoran sendiri, kwitansi WA, halaman web + izin, modul aplikasi staf, saklar fitur mati.
 */
class CollectorTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_29_110000_create_collector_tables.php');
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
        if (!Collector::ready(self::CONN)) $this->markTestSkipped('Migration Kolektor Lapangan belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach ([
            'collector_enabled' => '1', 'collector_allow_partial' => '0', 'collector_only_due' => '0', 'collector_wa_receipt' => '1',
            'whatsapp_enabled' => '0', 'whatsapp_send_invoice' => '0',
        ] as $k => $v) {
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
            'name' => 'Kolektor ' . substr(uniqid(), -5), 'email' => 'kol_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function zone(string $name = 'Area Uji'): int
    {
        return DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => $name . ' ' . substr(uniqid(), -4), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(?int $zoneId, array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, array_merge([
            'name' => 'Pelanggan Kolektor ' . substr(uniqid(), -4), 'zone_id' => $zoneId, 'service_status' => 'aktif',
            'whatsapp' => '081234567890',
        ], $attrs));
    }

    private function invoice(int $customerId, float $total = 150000, array $attrs = []): Invoice
    {
        $id = $this->insertInvoice(self::CONN, $customerId, array_merge(['total_amount' => $total], $attrs));
        return Invoice::on(self::CONN)->findOrFail($id);
    }

    private function assign(User $u, ?int $zoneId = null, ?int $customerId = null): void
    {
        CollectorAssignment::create(['user_id' => $u->id, 'zone_id' => $zoneId, 'customer_id' => $customerId]);
    }

    private function taskIds(User $u): array
    {
        return Collector::tasks((int) $u->id)->get()->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    // ── Cakupan ──────────────────────────────────────────────────────────────

    public function test_cakupan_area_dan_penugasan_langsung(): void
    {
        $z = $this->zone();
        $a = $this->user();
        $b = $this->user();
        $c1 = $this->customer($z);
        $c2 = $this->customer($z);
        $c3 = $this->customer(null);
        $i1 = $this->invoice($c1);
        $i2 = $this->invoice($c2);
        $i3 = $this->invoice($c3);
        $paid = $this->invoice($c1, 100000, ['status' => 'paid', 'paid_amount' => 100000, 'period_start' => now()->subMonth()->startOfMonth()->toDateString()]);

        $this->assign($a, $z);
        $this->assign($b, null, $c2);   // c2 ditugaskan langsung ke B → keluar dari area A
        $this->assign($b, null, $c3);

        $this->assertEqualsCanonicalizing([$i1->id], $this->taskIds($a));
        $this->assertEqualsCanonicalizing([$i2->id, $i3->id], $this->taskIds($b));
        $this->assertNotContains($paid->id, $this->taskIds($a));

        $this->assertTrue(Collector::isAssigned($a->id, $i1->customer));
        $this->assertFalse(Collector::isAssigned($a->id, $i2->customer));
        $this->assertTrue(Collector::isAssigned($b->id, $i2->customer));
        $this->assertFalse(Collector::isAssigned($a->id, $i3->customer));

        // Kolom bantu urut/tampil
        $row = Collector::tasks($a->id)->first();
        $this->assertStringStartsWith('Area Uji', (string) $row->zone_name);
        $this->assertSame('Jl. Tes No. 1', (string) $row->customer_address);
    }

    // ── Bayar ────────────────────────────────────────────────────────────────

    public function test_bayar_tunai_lewat_invoice_service_dan_tercatat_kunjungan(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $this->assign($u, $z);
        $inv = $this->invoice($this->customer($z), 150000);
        $this->actingAs($u);

        $visit = Collector::recordPayment($u, $inv, 150000, 'bayar di rumah');

        $inv->refresh();
        $this->assertSame('paid', $inv->status);
        $p = Payment::on(self::CONN)->findOrFail($visit->payment_id);
        $this->assertSame('cash', $p->method);
        $this->assertStringContainsString('Kolektor: ' . $u->name, (string) $p->notes);
        $this->assertSame($u->id, (int) $p->received_by);
        $this->assertFalse((bool) $p->is_titip);
        $this->assertSame('paid', $visit->outcome);
        $this->assertEqualsWithDelta(150000, (float) $visit->amount, 0.01);
        $this->assertSame([1, 150000.0], Collector::heldCash($u->id));

        // Sudah lunas → tidak bisa dibayar lagi; tidak lagi muncul di daftar.
        $this->assertNotContains($inv->id, $this->taskIds($u));
        $this->expectException(CollectorException::class);
        Collector::recordPayment($u, $inv, 1000);
    }

    public function test_bayar_sebagian_hanya_bila_diizinkan_dan_tidak_boleh_lebih(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $this->assign($u, $z);
        $inv = $this->invoice($this->customer($z), 200000);
        $this->actingAs($u);

        try {
            Collector::recordPayment($u, $inv, 50000);
            $this->fail('Bayar sebagian seharusnya ditolak.');
        } catch (CollectorException $e) {
            $this->assertStringContainsString('sebagian', $e->getMessage());
        }
        try {
            Collector::recordPayment($u, $inv, 250000);
            $this->fail('Bayar melebihi sisa seharusnya ditolak.');
        } catch (CollectorException $e) {
            $this->assertStringContainsString('melebihi', $e->getMessage());
        }
        $this->assertSame(0, Payment::on(self::CONN)->where('invoice_id', $inv->id)->count());

        Setting::set('collector_allow_partial', '1');
        Collector::recordPayment($u, $inv, 50000);
        $inv->refresh();
        $this->assertSame('partial', $inv->status);
        $this->assertEqualsWithDelta(150000, Collector::remaining($inv), 0.01);
        $this->assertContains($inv->id, $this->taskIds($u));
    }

    public function test_pelanggan_bukan_tugasnya_dan_fitur_mati_ditolak(): void
    {
        $z = $this->zone();
        $a = $this->user();
        $other = $this->user();
        $this->assign($a, $z);
        $inv = $this->invoice($this->customer($z));

        // Lewat route web: kolektor lain → error, tanpa pembayaran.
        $this->actingAs($other);
        $this->post(route('collector.tasks.pay.store', $inv->id), ['amount' => 150000])->assertSessionHas('error');
        $this->assertSame(0, Payment::on(self::CONN)->where('invoice_id', $inv->id)->count());

        Setting::set('collector_enabled', '0');
        $this->assertFalse(Collector::enabled());
        try {
            Collector::recordPayment($a, $inv, 150000);
            $this->fail('Fitur mati seharusnya menolak.');
        } catch (CollectorException) {
            $this->assertSame(0, Payment::on(self::CONN)->where('invoice_id', $inv->id)->count());
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($a);
        $this->get(route('collector.tasks'))->assertRedirect(route('dashboard'));
        $this->assertFalse((new CollectorTaskModule())->canView($a));
    }

    // ── Kunjungan ────────────────────────────────────────────────────────────

    public function test_kunjungan_janji_bayar_dan_tidak_bertemu(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $this->assign($u, $z);
        $inv = $this->invoice($this->customer($z));

        try {
            Collector::recordVisit($u, $inv, 'promise', null);
            $this->fail('Janji bayar tanpa tanggal seharusnya ditolak.');
        } catch (CollectorException) {
        }
        Collector::recordVisit($u, $inv, 'not_met', null, 'rumah kosong');
        $v = Collector::recordVisit($u, $inv, 'promise', now()->addDays(3)->toDateString(), 'gajian');
        $this->assertSame(now()->addDays(3)->toDateString(), $v->promise_date->toDateString());

        $row = Collector::tasks($u->id)->whereKey($inv->id)->first();
        $this->assertSame('promise', $row->last_outcome);
        $this->assertSame(now()->addDays(3)->toDateString(), substr((string) $row->last_promise_date, 0, 10));
        // Kunjungan tanpa bayar tidak menambah tunai kolektor & invoice tetap belum lunas.
        $this->assertSame([0, 0.0], Collector::heldCash($u->id));
        $this->assertSame('unpaid', $inv->fresh()->status);
    }

    // ── Setoran ──────────────────────────────────────────────────────────────

    public function test_setoran_diterima_dengan_selisih(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $kasir = $this->user();
        $this->assign($u, $z);
        $this->actingAs($u);
        Collector::recordPayment($u, $this->invoice($this->customer($z), 150000), 150000);
        Collector::recordPayment($u, $this->invoice($this->customer($z), 150000), 150000);

        $d = Collector::submitDeposit($u, 290000, 'kurang kembalian');
        $this->assertSame('pending', $d->status);
        $this->assertSame(2, $d->collections_count);
        $this->assertEqualsWithDelta(300000, (float) $d->expected_amount, 0.01);
        $this->assertEqualsWithDelta(-10000, $d->declaredVariance(), 0.01);
        $this->assertStringStartsWith('STK-', (string) $d->fresh()->number);
        $this->assertSame([0, 0.0], Collector::heldCash($u->id));
        $this->assertSame(2, CollectorVisit::where('deposit_id', $d->id)->count());

        // Tidak ada tunai lagi → setoran berikutnya ditolak.
        try {
            Collector::submitDeposit($u, 0);
            $this->fail('Setoran kosong seharusnya ditolak.');
        } catch (CollectorException) {
        }

        $ok = Collector::approveDeposit($d, 295000, $kasir, 'dihitung ulang');
        $this->assertSame('approved', $ok->status);
        $this->assertEqualsWithDelta(-5000, (float) $ok->variance, 0.01);
        $this->assertSame($kasir->id, (int) $ok->reviewed_by);

        // Sudah diproses → tidak bisa diterima / ditolak lagi.
        $this->expectException(CollectorException::class);
        Collector::rejectDeposit($ok, $kasir, 'telat');
    }

    public function test_tolak_setoran_mengembalikan_tunai_ke_kolektor(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $kasir = $this->user();
        $this->assign($u, $z);
        $this->actingAs($u);
        Collector::recordPayment($u, $this->invoice($this->customer($z), 120000), 120000);
        $d = Collector::submitDeposit($u, 120000);

        try {
            Collector::rejectDeposit($d, $kasir, '');
            $this->fail('Tolak tanpa alasan seharusnya ditolak.');
        } catch (CollectorException) {
        }
        $r = Collector::rejectDeposit($d, $kasir, 'uang belum diserahkan');
        $this->assertSame('rejected', $r->status);
        $this->assertSame(0, CollectorVisit::where('deposit_id', $d->id)->count());
        $this->assertSame([1, 120000.0], Collector::heldCash($u->id));

        $again = Collector::submitDeposit($u, 120000);
        $this->assertNotSame($d->id, $again->id);
        $this->assertSame(1, $again->collections_count);
    }

    public function test_staf_biasa_tidak_boleh_menerima_setoran_sendiri(): void
    {
        $z = $this->zone();
        $u = $this->user('Kasir Kolektor Uji', ['collector.tasks', 'collector.tasks.edit', 'collector.index', 'collector.index.edit']);
        $this->assign($u, $z);
        $this->actingAs($u);
        Collector::recordPayment($u, $this->invoice($this->customer($z), 100000), 100000);
        $d = Collector::submitDeposit($u, 100000);

        $this->expectException(CollectorException::class);
        Collector::approveDeposit($d, 100000, $u);
    }

    public function test_kwitansi_wa_dikirim_sekali_bila_konfirmasi_umum_mati(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $this->assign($u, $z);
        $this->actingAs($u);
        $wa = new FakeCollectorWhatsapp();
        $this->instance(WhatsappService::class, $wa);
        Setting::set('whatsapp_enabled', '1');

        Collector::recordPayment($u, $this->invoice($this->customer($z)), 150000);
        $this->assertSame(1, $wa->confirmations);

        Setting::set('collector_wa_receipt', '0');
        Collector::recordPayment($u, $this->invoice($this->customer($z)), 150000);
        $this->assertSame(1, $wa->confirmations);
    }

    // ── Web & izin ───────────────────────────────────────────────────────────

    public function test_halaman_web_dan_izin(): void
    {
        $z = $this->zone();
        $kolektor = $this->user('Kolektor Uji', ['collector.tasks', 'collector.tasks.edit']);
        $this->assign($kolektor, $z);
        $cid = $this->customer($z, ['name' => 'Budi Ditagih']);
        $inv = $this->invoice($cid);

        $this->actingAs($kolektor);
        $this->get(route('collector.tasks'))->assertOk()->assertSee('Budi Ditagih');
        $this->post(route('collector.tasks.visit.store', $inv->id), ['outcome' => 'not_met', 'note' => 'tutup'])->assertSessionHas('success');
        $this->post(route('collector.tasks.pay.store', $inv->id), ['amount' => 150000])->assertSessionHas('success');
        $this->assertSame('paid', $inv->fresh()->status);
        $this->get(route('collector.tasks.deposits'))->assertOk();
        $this->post(route('collector.tasks.deposit.store'), ['declared_amount' => 150000])->assertSessionHas('success');
        $d = CollectorDeposit::where('user_id', $kolektor->id)->firstOrFail();

        // Kolektor tidak punya akses halaman admin.
        $this->get(route('collector.index'))->assertRedirect(route('dashboard'));

        $this->app['auth']->forgetGuards();
        $admin = $this->user();
        $this->actingAs($admin);
        $this->get(route('collector.index'))->assertOk()->assertSee($kolektor->name);
        $this->get(route('collector.deposits'))->assertOk()->assertSee((string) $d->number);
        $this->get(route('collector.deposits.show', $d->id))->assertOk()->assertSee('Budi Ditagih');
        $this->put(route('collector.deposits.update', $d->id), ['received_amount' => 150000])->assertSessionHas('success');
        $this->assertSame('approved', $d->fresh()->status);

        $this->post(route('collector.assignments.store'), ['user_id' => $kolektor->id, 'customer_id' => $this->customer(null)])->assertSessionHas('success');
        $this->assertSame(2, CollectorAssignment::where('user_id', $kolektor->id)->count());

        // Staf tanpa izin → ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin Kolektor'));
        $this->get(route('collector.tasks'))->assertRedirect(route('dashboard'));
        $this->get(route('collector.index'))->assertRedirect(route('dashboard'));
    }

    // ── Modul aplikasi staf ──────────────────────────────────────────────────

    public function test_modul_aplikasi_staf(): void
    {
        $z = $this->zone();
        $u = $this->user();
        $other = $this->user();
        $this->assign($u, $z);
        $mine = $this->invoice($this->customer($z, ['name' => 'Siti Tagihan']));
        $this->assign($other, null, $c = $this->customer(null));
        $notMine = $this->invoice($c);

        $map = Registry::map();
        $this->assertSame(CollectorTaskModule::class, $map['tagih-lapangan'] ?? null);
        $this->assertSame(CollectorDepositModule::class, $map['setoran-kolektor'] ?? null);
        $this->assertSame(CollectorReviewModule::class, $map['kolektor-setoran'] ?? null);
        $this->assertSame(['tagih-lapangan', 'setoran-kolektor'], array_column(Registry::siblings('tagih-lapangan'), 'key'));

        $m = Registry::get('tagih-lapangan');
        $req = Request::create('/api/staff/m/tagih-lapangan', 'GET');
        $m->bind($u, $req);
        $this->assertTrue($m->canView($u));
        $this->assertSame('collector.tasks', $m->permission());
        $rows = $m->query($u, $req)->get();
        $this->assertSame([$mine->id], $rows->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertNotContains($notMine->id, $rows->pluck('id')->all());
        $row = $m->row($rows->first());
        $this->assertSame('Siti Tagihan', $row['title']);
        $this->assertIsArray($m->detailFields());
        $this->assertIsArray($m->filters());
        $bayar = $m->action('bayar');
        $this->assertNotNull($bayar);
        $this->assertSame('collector.tasks.pay.store', $bayar->routeName());
        // Nominal readonly saat bayar sebagian tidak diizinkan → selalu sisa tagihan.
        $this->assertEqualsWithDelta(150000, (float) $bayar->buildInput($rows->first(), ['amount' => 1])['amount'], 0.01);
        $this->assertSame(['latitude' => -6.2, 'longitude' => 106.8], CollectorTaskModule::locationInput('-6.2,106.8'));

        foreach ([new CollectorDepositModule(), new CollectorReviewModule()] as $mod) {
            $mod->bind($u, $req);
            $this->assertIsArray($mod->detailFields());
            $this->assertIsArray($mod->filters());
            $this->assertIsArray($mod->actions());
        }

        Setting::set('collector_enabled', '0');
        $this->assertFalse((new CollectorTaskModule())->canView($u));
        $this->assertFalse((new CollectorDepositModule())->canView($u));
        $this->assertTrue((new CollectorReviewModule())->canView($u)); // kasir tetap bisa menuntaskan setoran
    }
}

/** WhatsappService tiruan: hitung konfirmasi pembayaran, tanpa HTTP. */
class FakeCollectorWhatsapp extends WhatsappService
{
    public int $confirmations = 0;

    public function sendPaymentConfirmation(Invoice $invoice, ?Payment $payment = null): bool
    {
        $this->confirmations++;
        return true;
    }

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        return true;
    }
}
