<?php

namespace Tests\Feature;

use App\Http\Controllers\Features\WalletAdminController;
use App\Http\Controllers\InvoiceController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Features\Approval\ActionRegistry;
use App\Support\Features\Approval\Approval;
use App\Support\Features\Approval\ApprovalHandler;
use App\Support\Features\Approval\ApprovalRequest;
use App\Support\Features\Approval\Handlers\CustomerDiscountHandler;
use App\Support\Features\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * PERSETUJUAN BERJENJANG — gerbang di aksi yang sudah ada:
 * fitur mati → aksi langsung jalan (tanpa permintaan); hidup → permintaan dibuat & aksi TIDAK dijalankan;
 * disetujui → aksi asli diputar ulang (hapus invoice, batal invoice massal, tarik saldo, diskon pelanggan);
 * ambang di bawah nilai → langsung jalan; penyetuju (Administrator) tidak ditahan; data berubah → gagal.
 */
class ApprovalGatesTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_12_01_100000_create_approval_requests_table.php'),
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
        Approval::flushCache();
        if (!Approval::ready(self::CONN)) $this->markTestSkipped('Migration approval_requests belum dijalankan.');
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        foreach (['approval_enabled' => '1', 'approval_wa_numbers' => '', 'whatsapp_enabled' => '0', 'wallet_enabled' => '1'] as $k => $v) {
            Setting::set($k, $v);
        }
        foreach (array_keys(ActionRegistry::all()) as $k) {
            foreach (['approval_action_' . $k, 'approval_threshold_' . $k] as $sk) {
                Setting::query()->where('key', $sk)->delete();
                Cache::forget('setting.' . $sk);
            }
        }
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf ' . substr(uniqid(), -5), 'email' => 'gate_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function maker(): User
    {
        return $this->user('Staf Uji Gerbang Persetujuan');
    }

    private function admin(): User
    {
        return $this->user('Administrator');
    }

    private function as(User $u): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($u);
    }

    private function package(float $price = 150000): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Gerbang ' . uniqid(), 'speed_download' => 10240, 'speed_upload' => 10240,
            'price' => $price, 'mikrotik_profile' => 'PAKET-10M', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(float $price = 150000): Customer
    {
        $id = $this->insertCustomer(self::CONN, ['package_id' => $this->package($price)]);
        return Customer::on(self::CONN)->findOrFail($id);
    }

    private function invoice(Customer $c, array $attrs = []): Invoice
    {
        $id = $this->insertInvoice(self::CONN, $c->id, array_merge(['package_id' => $c->package_id, 'subtotal' => 150000], $attrs));
        return Invoice::on(self::CONN)->findOrFail($id);
    }

    /** Panggil method controller dengan request tiruan (sesi aktif) — tanpa middleware. */
    private function hit(callable $fn, array $input = [], string $method = 'POST')
    {
        $req = Request::create('/tes-gerbang', $method, $input);
        $req->setLaravelSession($this->app['session.store']);
        $req->setUserResolver(fn () => auth()->user());
        $this->app->instance('request', $req);
        return $fn($req);
    }

    private function pending(string $key): ?ApprovalRequest
    {
        return ApprovalRequest::on(self::CONN)->where('action_key', $key)->where('status', 'pending')->latest('id')->first();
    }

    private function invoiceExists(int $id): bool
    {
        return DB::connection(self::CONN)->table('invoices')->where('id', $id)->exists();
    }

    // ── Registry ─────────────────────────────────────────────────────────────

    public function test_registry_handler_valid(): void
    {
        $all = ActionRegistry::all();
        $this->assertNotEmpty($all);
        foreach ($all as $key => $def) {
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $key);
            $this->assertTrue(class_exists($def['handler']), "handler {$key}");
            $this->assertInstanceOf(ApprovalHandler::class, app($def['handler']));
            $this->assertContains($def['threshold'], ['percent', 'amount', null]);
            $this->assertIsBool($def['default_on']);
            $this->assertNotSame('', app($def['handler'])->label());
        }
    }

    // ── Fitur mati = perilaku lama ───────────────────────────────────────────

    public function test_fitur_mati_hapus_invoice_langsung_jalan(): void
    {
        Setting::set('approval_enabled', '0');
        $inv = $this->invoice($this->customer());
        $this->as($this->maker());

        $this->hit(fn () => app(InvoiceController::class)->destroy($inv));

        $this->assertFalse($this->invoiceExists($inv->id));
        $this->assertNull($this->pending('invoice_delete'));
    }

    public function test_aksi_dimatikan_per_kunci_langsung_jalan(): void
    {
        Setting::set('approval_action_invoice_delete', '0');
        $inv = $this->invoice($this->customer());
        $this->as($this->maker());

        $this->hit(fn () => app(InvoiceController::class)->destroy($inv));
        $this->assertFalse($this->invoiceExists($inv->id));
    }

    // ── Hapus invoice ────────────────────────────────────────────────────────

    public function test_hapus_invoice_ditahan_lalu_disetujui(): void
    {
        $inv = $this->invoice($this->customer());
        $maker = $this->maker();
        $this->as($maker);

        $res = $this->hit(fn () => app(InvoiceController::class)->destroy($inv));
        $this->assertTrue($this->invoiceExists($inv->id), 'invoice tidak boleh terhapus sebelum disetujui');
        $r = $this->pending('invoice_delete');
        $this->assertNotNull($r);
        $this->assertSame(Invoice::class, $r->subject_type);
        $this->assertSame((int) $inv->id, (int) $r->subject_id);
        $this->assertSame((int) $maker->id, (int) $r->requested_by);
        $this->assertStringContainsString('Menunggu persetujuan', (string) $res->getSession()?->get('success'));
        $this->assertNotEmpty(app(ActionRegistry::all()['invoice_delete']['handler'])->describe($r));

        $admin = $this->admin();
        $this->as($admin);
        Approval::approve($r, $admin, 'ok');

        $this->assertSame('executed', $r->fresh()->status);
        $this->assertFalse($this->invoiceExists($inv->id));
    }

    public function test_penyetuju_tidak_ditahan(): void
    {
        $inv = $this->invoice($this->customer());
        $this->as($this->admin());

        $this->hit(fn () => app(InvoiceController::class)->destroy($inv));
        $this->assertFalse($this->invoiceExists($inv->id));
        $this->assertNull($this->pending('invoice_delete'));
    }

    // ── Batal invoice massal (putar ulang bulkAction) ────────────────────────

    public function test_batal_invoice_massal_ditahan_lalu_disetujui(): void
    {
        $inv = $this->invoice($this->customer());
        $this->as($this->maker());

        $this->hit(fn (Request $req) => app(InvoiceController::class)->bulkAction($req), ['ids' => [$inv->id], 'action' => 'cancel']);
        $this->assertSame('unpaid', $inv->fresh()->status);
        $r = $this->pending('invoice_cancel');
        $this->assertNotNull($r);
        $this->assertSame('bulkAction', $r->payload['replay']['method'] ?? null);

        $admin = $this->admin();
        $this->as($admin);
        Approval::approve($r, $admin);

        $this->assertSame('executed', $r->fresh()->status);
        $this->assertSame('cancelled', $inv->fresh()->status);
    }

    // ── Tarik saldo manual ───────────────────────────────────────────────────

    public function test_tarik_saldo_ditahan_lalu_disetujui(): void
    {
        if (!Wallet::ready(self::CONN)) $this->markTestSkipped('Tabel saldo belum ada.');
        $c = $this->customer();
        Wallet::credit($c, 100000, 'topup', 'Saldo tes');
        $maker = $this->maker();
        $this->as($maker);

        $this->hit(fn (Request $req) => app(WalletAdminController::class)->store($req, $c), ['kind' => 'withdraw', 'amount' => 30000, 'note' => 'Tarik tunai']);
        $this->assertEquals(100000.0, Wallet::balance($c));
        $r = $this->pending('wallet_debit');
        $this->assertNotNull($r);
        $this->assertEquals(30000.0, (float) $r->amount);

        $admin = $this->admin();
        $this->as($admin);
        Approval::approve($r, $admin);

        $this->assertSame('executed', $r->fresh()->status);
        $this->assertEquals(70000.0, Wallet::balance($c));
        $tx = WalletTransaction::on(self::CONN)->where('customer_id', $c->id)->where('type', 'withdraw')->latest('id')->first();
        $this->assertNotNull($tx);
        $this->assertSame((int) $maker->id, (int) $tx->created_by);   // tercatat atas nama pembuat
    }

    public function test_saldo_di_bawah_ambang_langsung_jalan_dan_saldo_kurang_gagal(): void
    {
        if (!Wallet::ready(self::CONN)) $this->markTestSkipped('Tabel saldo belum ada.');
        Setting::set('approval_threshold_wallet_debit', '50000');
        $c = $this->customer();
        Wallet::credit($c, 100000, 'topup', 'Saldo tes');
        $this->as($this->maker());

        // 30.000 < ambang 50.000 → langsung jalan.
        $this->hit(fn (Request $req) => app(WalletAdminController::class)->store($req, $c), ['kind' => 'adjustment_minus', 'amount' => 30000]);
        $this->assertEquals(70000.0, Wallet::balance($c));
        $this->assertNull($this->pending('wallet_debit'));

        // 60.000 ≥ ambang → ditahan; saldo dihabiskan dulu → saat disetujui gagal (failed), saldo tidak minus.
        $this->hit(fn (Request $req) => app(WalletAdminController::class)->store($req, $c), ['kind' => 'withdraw', 'amount' => 60000]);
        $r = $this->pending('wallet_debit');
        $this->assertNotNull($r);
        Wallet::debit($c, 50000, 'adjustment', 'Habiskan saldo');

        $admin = $this->admin();
        $this->as($admin);
        Approval::approve($r, $admin);
        $this->assertSame('failed', $r->fresh()->status);
        $this->assertEquals(20000.0, Wallet::balance($c));
    }

    // ── Diskon pelanggan ─────────────────────────────────────────────────────

    public function test_diskon_pelanggan_disetujui_dan_ditolak_bila_berubah(): void
    {
        $c = $this->customer(200000);
        $maker = $this->maker();
        $this->as($maker);

        $fields = ['discount_type' => 'percentage', 'discount_value' => 25.0, 'discount_period_from' => null, 'discount_period_to' => null, 'discount_note' => 'Kompensasi'];
        $this->assertEquals(25.0, CustomerDiscountHandler::effectivePercent('percentage', 25, 200000));
        $this->assertEquals(10.0, CustomerDiscountHandler::effectivePercent('fixed', 20000, 200000));
        $this->assertTrue(ActionRegistry::needs('customer_discount', 25.0));

        $r = Approval::request('customer_discount', $c, 'Diskon pelanggan 25%', ['customer_id' => $c->id, 'fields' => $fields, 'old' => CustomerDiscountHandler::snapshot($c)], 50000);
        $admin = $this->admin();
        $this->as($admin);
        Approval::approve($r, $admin);
        $this->assertSame('executed', $r->fresh()->status);
        $fresh = $c->fresh();
        $this->assertSame('percentage', $fresh->discount_type);
        $this->assertEquals(25.0, (float) $fresh->discount_value);

        // Permintaan berbasis snapshot lama → diskon sudah berubah → gagal, diskon tidak ditimpa.
        $this->as($maker);
        $r2 = Approval::request('customer_discount', $c, 'Diskon pelanggan 50%', ['customer_id' => $c->id,
            'fields' => array_merge($fields, ['discount_value' => 50.0]), 'old' => ['discount_type' => null, 'discount_value' => null, 'discount_period_from' => null, 'discount_period_to' => null]], 100000);
        $this->as($admin);
        Approval::approve($r2, $admin);
        $this->assertSame('failed', $r2->fresh()->status);
        $this->assertEquals(25.0, (float) $c->fresh()->discount_value);
    }

    public function test_gerbang_dilewati_saat_putar_ulang(): void
    {
        $this->as($this->maker());
        $this->assertTrue(ActionRegistry::needs('invoice_delete'));
        $this->assertFalse(ActionRegistry::whileReplaying(fn () => ActionRegistry::needs('invoice_delete')));
        $this->assertTrue(ActionRegistry::needs('invoice_delete'));
    }
}
