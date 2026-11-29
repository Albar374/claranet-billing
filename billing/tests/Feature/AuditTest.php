<?php

namespace Tests\Feature;

use App\AppModules\Analitik\AuditFindingModule;
use App\AppModules\Registry;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Services\InvoiceService;
use App\Services\WhatsappService;
use App\Support\Features\Audit\Audit;
use App\Support\Features\Audit\AuditFinding;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * AUDIT & ANTI-KECURANGAN: diskon invoice besar (dari system_logs), batal pembayaran lewat
 * InvoiceService::cancelPayment & hapus invoice (observer asli), lonjakan tunai per user (diperbarui, tidak
 * dobel), setoran kolektor kurang, referensi gateway ganda, pelanggan aktif tanpa invoice (prabayar/ber-invoice
 * dikecualikan), paket diturunkan tanpa pengajuan, idempotensi pindai ulang, halaman admin + tinjau + CSV + izin,
 * modul aplikasi staf, ringkasan WA harian sekali, saklar fitur mati.
 */
class AuditTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_29_110000_create_collector_tables.php'),
                $app->databasePath('migrations/2026_11_28_140000_create_prepaid_tables.php'),
                $app->databasePath('migrations/2026_11_30_100000_create_audit_findings_table.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Audit::flushCache();
        if (!Audit::ready(self::CONN)) $this->markTestSkipped('Migration audit_findings belum dijalankan.');
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        foreach (Audit::DEFAULTS as $k => $v) Setting::set($k, $v);
        foreach ([
            'audit_enabled' => '1', 'audit_notify_staff' => '0', 'audit_wa_numbers' => '',
            'audit_work_start' => '00:00', 'audit_work_end' => '23:59', 'whatsapp_enabled' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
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
            'name' => 'Kasir ' . substr(uniqid(), -5), 'email' => 'aud_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function package(float $price = 150000): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Audit ' . uniqid(), 'speed_download' => 10240, 'speed_upload' => 10240,
            'price' => $price, 'mikrotik_profile' => 'PAKET-10M', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs = []): int
    {
        return $this->insertCustomer(self::CONN, $attrs + ['package_id' => $this->package(), 'join_date' => now()->subYear()->toDateString()]);
    }

    private function invoice(int $customerId, array $attrs = []): int
    {
        return $this->insertInvoice(self::CONN, $customerId, $attrs + ['subtotal' => 150000]);
    }

    private function payment(int $invoiceId, int $customerId, array $attrs = []): int
    {
        return DB::connection(self::CONN)->table('payments')->insertGetId($attrs + [
            'payment_number' => 'PAY-AUD-' . random_int(10000000, 99999999),
            'invoice_id' => $invoiceId, 'customer_id' => $customerId, 'amount' => 150000, 'method' => 'cash',
            'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(string $class, int $id, string $action, ?array $old, ?array $new, ?User $u = null): void
    {
        SystemLog::on(self::CONN)->create([
            'type' => 'model_changed', 'action' => $action, 'level' => 'info',
            'subject_type' => $class, 'subject_id' => $id,
            'user_id' => $u?->id, 'user_name' => $u?->name,
            'old_values' => $old, 'new_values' => $new, 'created_at' => now(),
        ]);
    }

    private function findings(string $rule, ?int $subjectId = null)
    {
        return AuditFinding::on(self::CONN)->where('rule_key', $rule)
            ->when($subjectId !== null, fn ($q) => $q->where('subject_id', $subjectId))->get();
    }

    // ── (a) Diskon ───────────────────────────────────────────────────────────

    public function test_diskon_invoice_besar_tercatat_sekali(): void
    {
        $u = $this->user();
        $c = $this->customer();
        $inv = $this->invoice($c, ['discount_amount' => 100000, 'total_amount' => 50000]);
        $small = $this->invoice($this->customer(), ['discount_amount' => 5000, 'total_amount' => 145000]);
        $this->log(Invoice::class, $inv, 'updated', ['discount_amount' => '0.00'], ['discount_amount' => '100000.00'], $u);
        $this->log(Invoice::class, $small, 'updated', ['discount_amount' => '0.00'], ['discount_amount' => '5000.00'], $u);

        $r = Audit::scan();
        $this->assertTrue($r['enabled']);
        $this->assertSame([], $r['errors']);

        $f = $this->findings('discount_invoice', $inv);
        $this->assertCount(1, $f);
        $this->assertEqualsWithDelta(100000, (float) $f[0]->amount, 0.01);
        $this->assertSame($u->id, (int) $f[0]->actor_user_id);
        $this->assertSame('high', $f[0]->severity); // 66,7% ≥ 2 × 30%
        $this->assertSame('open', $f[0]->status);
        $this->assertCount(0, $this->findings('discount_invoice', $small));

        // Pindai ulang → tidak dobel.
        Audit::scan();
        $this->assertCount(1, $this->findings('discount_invoice', $inv));
    }

    public function test_diskon_profil_pelanggan_besar(): void
    {
        $u = $this->user();
        $c = $this->customer(['discount_type' => 'percentage', 'discount_value' => 50]);
        $this->log(Customer::class, $c, 'updated', ['discount_value' => null], ['discount_type' => 'percentage', 'discount_value' => '50.00'], $u);

        Audit::scan();
        $f = $this->findings('discount_customer', $c);
        $this->assertCount(1, $f);
        $this->assertEqualsWithDelta(75000, (float) $f[0]->amount, 0.01);
        $this->assertSame($c, (int) $f[0]->customer_id);
    }

    // ── (b) Batal / hapus ────────────────────────────────────────────────────

    public function test_batal_pembayaran_lewat_cancel_payment_tercatat_dengan_pelaku(): void
    {
        $admin = $this->user();
        $c = $this->customer();
        $invId = $this->invoice($c, ['status' => 'paid', 'paid_amount' => 150000, 'paid_at' => now(),
            'due_date' => now()->addDays(10)->toDateString()]);
        $this->payment($invId, $c, ['received_by' => $admin->id]);
        $this->actingAs($admin);

        app(InvoiceService::class)->cancelPayment(Invoice::on(self::CONN)->findOrFail($invId), 'salah input');
        Audit::scan();

        $f = $this->findings('payment_cancelled', $invId);
        $this->assertCount(1, $f);
        $this->assertSame('high', $f[0]->severity);
        $this->assertEqualsWithDelta(150000, (float) $f[0]->amount, 0.01);
        $this->assertSame($admin->id, (int) $f[0]->actor_user_id);
        $this->assertStringContainsString('salah input', (string) ($f[0]->details['keterangan'] ?? ''));
    }

    public function test_hapus_invoice_oleh_user(): void
    {
        $admin = $this->user();
        $invId = $this->invoice($this->customer(), ['total_amount' => 200000]);
        $this->actingAs($admin);
        Invoice::on(self::CONN)->findOrFail($invId)->delete();

        Audit::scan();
        $f = $this->findings('invoice_deleted', $invId);
        $this->assertCount(1, $f);
        $this->assertSame('medium', $f[0]->severity);
        $this->assertEqualsWithDelta(200000, (float) $f[0]->amount, 0.01);
        $this->assertNull($f[0]->subjectUrl()); // subjek sudah tidak ada → tanpa tautan
    }

    // ── (c) Tunai ────────────────────────────────────────────────────────────

    public function test_lonjakan_tunai_per_user_diperbarui_tanpa_dobel(): void
    {
        Setting::set('audit_cash_min_amount', '500000');
        Setting::set('audit_cash_multiplier', '3');
        $kasir = $this->user();
        $c = $this->customer();
        $inv = $this->invoice($c);
        foreach (range(1, 5) as $d) {
            $at = now()->subDays($d)->setTime(10, 0);
            $this->payment($inv, $c, ['received_by' => $kasir->id, 'amount' => 100000, 'created_at' => $at, 'paid_at' => $at]);
        }
        $this->payment($inv, $c, ['received_by' => $kasir->id, 'amount' => 300000]);
        $this->payment($inv, $c, ['received_by' => $kasir->id, 'amount' => 300000]);

        Audit::scan();
        $f = $this->findings('cash_spike', $kasir->id);
        $this->assertCount(1, $f);
        $this->assertEqualsWithDelta(600000, (float) $f[0]->amount, 0.01);

        $this->payment($inv, $c, ['received_by' => $kasir->id, 'amount' => 200000]);
        Audit::scan();
        $f = $this->findings('cash_spike', $kasir->id);
        $this->assertCount(1, $f);
        $this->assertEqualsWithDelta(800000, (float) $f[0]->amount, 0.01);
    }

    // ── (d) Setoran kolektor ─────────────────────────────────────────────────

    public function test_setoran_kolektor_kurang(): void
    {
        if (!Schema::connection(self::CONN)->hasTable('collector_deposits')) $this->markTestSkipped('Tabel kolektor belum ada.');
        $kol = $this->user();
        $id = DB::connection(self::CONN)->table('collector_deposits')->insertGetId([
            'number' => 'STR-AUD-1', 'user_id' => $kol->id, 'deposit_date' => now()->toDateString(), 'collections_count' => 3,
            'expected_amount' => 450000, 'declared_amount' => 450000, 'received_amount' => 400000, 'variance' => -50000,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Audit::scan();
        $f = $this->findings('collector_shortfall', $id);
        $this->assertCount(1, $f);
        $this->assertSame('high', $f[0]->severity);
        $this->assertEqualsWithDelta(50000, (float) $f[0]->amount, 0.01);
        $this->assertSame($kol->id, (int) $f[0]->actor_user_id);
    }

    // ── (e) Pelanggan tanpa invoice ──────────────────────────────────────────

    public function test_pelanggan_aktif_tanpa_invoice_bulan_ini(): void
    {
        Carbon::setTestNow(now()->startOfMonth()->addDays(14)->setTime(9, 0));
        $missing = $this->customer();
        $billed = $this->customer();
        $this->invoice($billed);
        $free = $this->customer(['package_id' => $this->package(0)]);
        $off = $this->customer(['status' => 'inactive']);
        $prepaid = Schema::connection(self::CONN)->hasColumn('customers', 'billing_type')
            ? $this->customer(['billing_type' => 'prepaid']) : null;

        Audit::scan();
        $this->assertCount(1, $this->findings('missing_invoice', $missing));
        foreach (array_filter([$billed, $free, $off, $prepaid]) as $id) {
            $this->assertCount(0, $this->findings('missing_invoice', $id), "pelanggan #{$id} seharusnya dikecualikan");
        }

        // Sebelum tanggal cek → aturan tidak berjalan.
        Carbon::setTestNow(now()->startOfMonth()->addDays(2));
        $late = $this->customer();
        Audit::scan();
        $this->assertCount(0, $this->findings('missing_invoice', $late));
    }

    // ── (f) Paket ────────────────────────────────────────────────────────────

    public function test_paket_diturunkan_tanpa_pengajuan(): void
    {
        $u = $this->user();
        $mahal = $this->package(300000);
        $murah = $this->package(100000);
        $a = $this->customer(['package_id' => $murah]);
        $b = $this->customer(['package_id' => $murah]);
        $this->log(Customer::class, $a, 'updated', ['package_id' => $mahal], ['package_id' => $murah], $u);
        $this->log(Customer::class, $b, 'updated', ['package_id' => $mahal], ['package_id' => $murah], $u);
        if (Schema::connection(self::CONN)->hasTable('package_change_requests')) {
            DB::connection(self::CONN)->table('package_change_requests')->insert([
                'customer_id' => $b, 'from_package_id' => $mahal, 'to_package_id' => $murah, 'direction' => 'downgrade',
                'old_price' => 300000, 'new_price' => 100000, 'status' => 'applied', 'source' => 'portal',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Audit::scan();
        $f = $this->findings('package_downgrade', $a);
        $this->assertCount(1, $f);
        $this->assertEqualsWithDelta(200000, (float) $f[0]->amount, 0.01);
        if (Schema::connection(self::CONN)->hasTable('package_change_requests')) {
            $this->assertCount(0, $this->findings('package_downgrade', $b));
        }

        $this->log(Package::class, $mahal, 'updated', ['price' => '300000.00'], ['price' => '250000.00'], $u);
        Audit::scan();
        $this->assertCount(1, $this->findings('package_price_down', $mahal));
    }

    // ── (g) Referensi ganda ──────────────────────────────────────────────────

    public function test_referensi_gateway_ganda(): void
    {
        $c = $this->customer();
        $i1 = $this->invoice($c);
        $i2 = $this->invoice($c, ['period_start' => now()->subMonth()->startOfMonth()->toDateString(), 'period_end' => now()->subMonth()->endOfMonth()->toDateString()]);
        $ref = 'TXN-AUD-' . uniqid();
        $p1 = $this->payment($i1, $c, ['method' => 'doku', 'gateway_transaction_id' => $ref]);
        $this->payment($i2, $c, ['method' => 'doku', 'gateway_transaction_id' => $ref]);

        Audit::scan();
        Audit::scan();
        $f = $this->findings('duplicate_reference', $p1);
        $this->assertCount(1, $f);
        $this->assertSame('high', $f[0]->severity);
        $this->assertEqualsWithDelta(150000, (float) $f[0]->amount, 0.01);
    }

    // ── Halaman admin, izin, modul aplikasi ──────────────────────────────────

    public function test_halaman_admin_tinjau_ekspor_dan_izin(): void
    {
        $admin = $this->user();
        $f = Audit::record([
            'rule_key' => 'invoice_cancelled', 'severity' => 'high', 'dedup_key' => 'tes|' . uniqid(),
            'title' => 'Invoice INV-UJI dibatalkan oleh Kasir Uji', 'amount' => 150000, 'actor_name' => 'Kasir Uji',
        ]);
        $this->assertNotNull($f);

        $this->actingAs($admin);
        $this->get(route('audit-findings.index'))->assertOk()->assertSee('Invoice INV-UJI dibatalkan oleh Kasir Uji');
        $this->get(route('audit-findings.show', $f->id))->assertOk()->assertSee('Kasir Uji');
        $csv = $this->get(route('audit-findings.export', ['status' => 'all']));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('INV-UJI', $csv->streamedContent());

        $this->put(route('audit-findings.update', $f->id), ['status' => 'ditindaklanjuti'])->assertSessionHas('error');
        $this->put(route('audit-findings.update', $f->id), ['status' => 'ok', 'review_note' => 'Sudah dikonfirmasi owner'])->assertSessionHas('success');
        $f->refresh();
        $this->assertSame('ok', $f->status);
        $this->assertSame($admin->id, (int) $f->reviewed_by);
        $this->assertNotNull($f->reviewed_at);

        $this->put(route('audit-findings.settings.update'), [
            'audit_enabled' => '1', 'audit_rule_discount' => '1', 'audit_wa_numbers' => '081234567890',
            'audit_wa_digest_time' => '07:30', 'audit_work_start' => '08:00', 'audit_work_end' => '20:00',
            'audit_lookback_hours' => 24, 'audit_discount_percent' => 40, 'audit_discount_amount' => 200000,
            'audit_cancel_min_amount' => 0, 'audit_cash_multiplier' => 4, 'audit_cash_min_amount' => 1000000,
            'audit_deposit_tolerance' => 1000, 'audit_deposit_max_days' => 2, 'audit_missing_invoice_day' => 10,
            'audit_duplicate_days' => 90,
        ])->assertSessionHas('success');
        $s = Audit::settings();
        $this->assertSame(40.0, (float) $s['audit_discount_percent']);
        $this->assertSame('07:30', $s['audit_wa_digest_time']);
        $this->assertFalse($s['audit_rule_cash']); // checkbox tidak dikirim = mati

        // Staf tanpa izin → ditolak; izin lihat saja → tidak bisa meninjau.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Tanpa Izin Audit'));
        $this->get(route('audit-findings.index'))->assertRedirect(route('dashboard'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Uji Lihat Audit', ['audit-findings.index']));
        $this->get(route('audit-findings.index'))->assertOk();
        $this->put(route('audit-findings.update', $f->id), ['status' => 'open']);
        $this->assertSame('ok', $f->fresh()->status);
    }

    public function test_modul_aplikasi_staf(): void
    {
        $u = $this->user();
        $f = Audit::record([
            'rule_key' => 'cash_spike', 'severity' => 'medium', 'dedup_key' => 'tes|' . uniqid(),
            'title' => 'Tunai Kasir Uji hari ini Rp 900.000', 'amount' => 900000, 'actor_name' => 'Kasir Uji',
            'details' => ['tunai_hari_ini' => 'Rp 900.000'],
        ]);

        $this->assertSame(AuditFindingModule::class, Registry::map()['audit-findings'] ?? null);
        $m = new AuditFindingModule();
        $req = Request::create('/api/staff/m/audit-findings', 'GET');
        $m->bind($u, $req);
        $this->assertTrue($m->canView($u));
        $this->assertSame('audit-findings.index', $m->permission());
        $row = $m->row($m->query($u, $req)->findOrFail($f->id));
        $this->assertSame('Tunai Kasir Uji hari ini Rp 900.000', $row['title']);
        $this->assertIsArray($m->detailFields());
        $this->assertIsArray($m->filters());
        $this->assertSame('audit-findings.update', $m->action('wajar')?->routeName());
        $this->assertSame('ok', $m->action('wajar')->buildInput($f, [])['status']);
        $this->assertSame('ditindaklanjuti', $m->action('tindak')->buildInput($f, ['review_note' => 'x'])['status']);
    }

    // ── Ringkasan WA, saklar ─────────────────────────────────────────────────

    public function test_ringkasan_wa_harian_sekali(): void
    {
        $wa = new FakeAuditWhatsapp();
        $this->instance(WhatsappService::class, $wa);
        Setting::set('whatsapp_enabled', '1');
        WhatsappGateway::query()->update(['is_default' => false]);
        WhatsappGateway::create([
            'name' => 'Fonnte Uji Audit', 'provider' => 'fonnte', 'api_url' => 'https://wa-audit.example.test/send',
            'api_key' => 'tes', 'is_active' => true, 'is_default' => true,
        ]);
        Setting::set('audit_wa_numbers', '081234567890, 081298765432');
        Setting::set('audit_wa_digest_time', '00:00');
        Cache::forget('audit-digest:' . self::CONN . ':' . now()->toDateString());

        Audit::record(['rule_key' => 'payment_cancelled', 'severity' => 'high', 'dedup_key' => 'tes|' . uniqid(),
            'title' => 'Pembayaran INV-WA dibatalkan', 'amount' => 150000]);

        $r = Audit::sendDigest();
        $this->assertSame(2, $r['sent']);
        $this->assertCount(2, $wa->sent);
        $this->assertStringContainsString('Ringkasan Audit', $wa->sent[0]['message']);
        $this->assertStringContainsString('Pembayaran INV-WA dibatalkan', $wa->sent[0]['message']);
        $this->assertSame(0, AuditFinding::on(self::CONN)->where('status', 'open')->whereNull('digested_at')->count());

        // Kedua kali di hari yang sama → tidak dikirim lagi.
        Audit::record(['rule_key' => 'payment_cancelled', 'severity' => 'high', 'dedup_key' => 'tes|' . uniqid(), 'title' => 'Lagi']);
        $again = Audit::sendDigest();
        $this->assertSame(0, $again['sent']);
        $this->assertCount(2, $wa->sent);
    }

    public function test_fitur_mati(): void
    {
        Setting::set('audit_enabled', '0');
        $u = $this->user();
        $inv = $this->invoice($this->customer(), ['discount_amount' => 150000, 'total_amount' => 0]);
        $this->log(Invoice::class, $inv, 'updated', ['discount_amount' => '0.00'], ['discount_amount' => '150000.00'], $u);

        $r = Audit::scan();
        $this->assertFalse($r['enabled']);
        $this->assertSame(0, Artisan::call('audit:scan'));
        $this->assertCount(0, $this->findings('discount_invoice', $inv));
        $this->assertSame('nonaktif', Audit::sendDigest(true)['skipped']);

        $this->actingAs($u);
        $this->get(route('audit-findings.index'))->assertOk()->assertSee('nonaktif');
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeAuditWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message];
        return true;
    }
}
