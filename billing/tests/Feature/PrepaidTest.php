<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PrepaidPeriod;
use App\Models\PrepaidProduct;
use App\Models\Setting;
use App\Models\WalletTransaction;
use App\Services\InvoiceService;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Prepaid\Prepaid;
use App\Support\Features\Prepaid\PrepaidNetwork;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Paket Prabayar: beli dari saldo + sambung masa aktif + buka isolir (FakePrepaidNetwork), saldo kurang
 * (API 422 "Saldo kurang Rp X" + shortfall), prepaid:expire mengisolir sekali + notifikasi, pengingat H-1,
 * pengecualian invoice bulanan, bentuk API C3 & app-config, saklar fitur mati.
 */
class PrepaidTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private FakePrepaidNetwork $net;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_28_140000_create_prepaid_tables.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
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
        if (!Prepaid::ready(self::CONN) || !Wallet::ready(self::CONN)) {
            $this->markTestSkipped('Migration Paket Prabayar / Saldo belum dijalankan.');
        }
        Http::preventStrayRequests();
        CustomerNotifier::flushCache();
        $this->net = new FakePrepaidNetwork();
        $this->instance(PrepaidNetwork::class, $this->net);
        Setting::set('prepaid_enabled', '1');
        Setting::set('wallet_enabled', '1');
        Setting::set('customer_notif_enabled', '1');
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function package(int $downKbps = 20480, float $price = 150000): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Prabayar Tes ' . uniqid(), 'speed_download' => $downKbps, 'speed_upload' => $downKbps,
            'price' => $price, 'mikrotik_profile' => 'PAKET-20M', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs = [], float $saldo = 0): Customer
    {
        $id = $this->insertCustomer(self::CONN, array_merge([
            'package_id' => $this->package(), 'billing_type' => 'prepaid', 'service_status' => 'aktif',
        ], $attrs));
        $c = Customer::on(self::CONN)->findOrFail($id);
        if ($saldo > 0) Wallet::credit($c, $saldo, 'topup', 'Saldo tes');
        return $c;
    }

    private function product(array $attrs = []): PrepaidProduct
    {
        return PrepaidProduct::on(self::CONN)->create(array_merge([
            'name' => 'Prabayar 30 Hari', 'package_id' => null, 'days' => 30, 'price' => 50000, 'is_active' => true, 'sort' => 0,
        ], $attrs));
    }

    private function period(Customer $c, array $attrs = []): PrepaidPeriod
    {
        return PrepaidPeriod::on(self::CONN)->create(array_merge([
            'customer_id' => $c->id, 'product_name' => 'Prabayar Tes', 'days' => 1, 'price' => 0,
            'started_at' => now()->subDay(), 'expires_at' => now()->subMinute(), 'status' => 'active', 'source' => 'admin',
        ], $attrs));
    }

    private function notifCount(Customer $c, string $type): int
    {
        if (!Schema::connection(self::CONN)->hasTable('customer_notifications')) return -1;
        return DB::connection(self::CONN)->table('customer_notifications')->where('customer_id', $c->id)->where('type', $type)->count();
    }

    private function serviceStatus(Customer $c): ?string
    {
        return DB::connection(self::CONN)->table('customers')->where('id', $c->id)->value('service_status');
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    // ── Beli ─────────────────────────────────────────────────────────────────

    public function test_beli_memotong_saldo_menyambung_masa_aktif_dan_membuka_isolir(): void
    {
        $c = $this->customer(['service_status' => 'isolir'], 120000);
        $p = $this->product();

        $first = Prepaid::purchase($c, $p, 'portal');

        $this->assertSame('active', $first->status);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $first->expires_at->timestamp, 5);
        $this->assertEqualsWithDelta(70000, Wallet::balance($c), 0.01);
        $tx = WalletTransaction::on(self::CONN)->find($first->wallet_transaction_id);
        $this->assertSame('prepaid', $tx->type);
        $this->assertEqualsWithDelta(-50000, (float) $tx->amount, 0.01);
        $this->assertSame('aktif', $this->serviceStatus($c));
        $this->assertSame([$c->id], $this->net->unisolated);

        // Beli lagi saat masih aktif → disambung dari expiry sebelumnya; tidak buka isolir lagi.
        $second = Prepaid::purchase($c->fresh(), $p, 'app');
        $this->assertSame($first->expires_at->timestamp, $second->started_at->timestamp);
        $this->assertEqualsWithDelta(now()->addDays(60)->timestamp, $second->expires_at->timestamp, 5);
        $this->assertEqualsWithDelta(20000, Wallet::balance($c), 0.01);
        $this->assertCount(1, $this->net->unisolated);

        $sum = Prepaid::activeSummary($c);
        $this->assertSame(60, $sum['days_left']);
        $this->assertSame('20 Mbps', $sum['speed']);
        $this->assertGreaterThanOrEqual(1, $this->notifCount($c, 'prepaid_activated'));
    }

    public function test_saldo_kurang_ditolak_tanpa_mutasi(): void
    {
        $c = $this->customer([], 20000);
        try {
            Prepaid::purchase($c, $this->product(), 'portal');
            $this->fail('Seharusnya ditolak.');
        } catch (\App\Support\Features\Prepaid\PrepaidException $e) {
            $this->assertSame('Saldo kurang Rp 30.000', $e->getMessage());
            $this->assertSame(30000, $e->shortfall);
        }
        $this->assertEqualsWithDelta(20000, Wallet::balance($c), 0.01);
        $this->assertSame(0, PrepaidPeriod::on(self::CONN)->where('customer_id', $c->id)->count());
    }

    public function test_postpaid_tidak_bisa_beli(): void
    {
        $c = $this->customer(['billing_type' => 'postpaid'], 100000);
        $this->assertStringContainsString('bukan pelanggan prabayar', (string) Prepaid::canBuy($c, $this->product()));
    }

    // ── Scheduler ────────────────────────────────────────────────────────────

    public function test_expire_mengisolir_sekali_dan_notifikasi(): void
    {
        $c = $this->customer();
        $this->period($c);

        Artisan::call('prepaid:expire');
        Artisan::call('prepaid:expire');

        $this->assertSame('isolir', $this->serviceStatus($c));
        $this->assertSame([$c->id], $this->net->isolated);
        $this->assertSame('expired', PrepaidPeriod::on(self::CONN)->where('customer_id', $c->id)->value('status'));
        $n = $this->notifCount($c, 'prepaid_expired');
        if ($n >= 0) $this->assertSame(1, $n);

        // Reaktivasi tagihan TIDAK membuka isolir pelanggan prabayar tanpa masa aktif.
        $fresh = Customer::on(self::CONN)->find($c->id);
        $this->assertSame('blocked_prepaid', app(InvoiceService::class)->reactivateIfCleared($fresh));
        $this->assertSame('isolir', $this->serviceStatus($c));
    }

    public function test_expire_tidak_mengisolir_bila_ada_masa_aktif_lanjutan(): void
    {
        $c = $this->customer();
        $this->period($c);
        $this->period($c, ['started_at' => now()->subMinute(), 'expires_at' => now()->addDays(5)]);

        Artisan::call('prepaid:expire');

        $this->assertSame('aktif', $this->serviceStatus($c));
        $this->assertSame([], $this->net->isolated);
    }

    public function test_pengingat_h1_sekali(): void
    {
        $c = $this->customer();
        $this->period($c, ['started_at' => now()->subDays(6), 'expires_at' => now()->addHours(12)]);

        Artisan::call('prepaid:expire');
        Artisan::call('prepaid:expire');

        $this->assertNotNull(PrepaidPeriod::on(self::CONN)->where('customer_id', $c->id)->value('reminded_at'));
        $n = $this->notifCount($c, 'prepaid_expiring');
        if ($n >= 0) $this->assertSame(1, $n);
        $this->assertSame('aktif', $this->serviceStatus($c));
    }

    // ── Invoice bulanan ──────────────────────────────────────────────────────

    public function test_pelanggan_prabayar_tidak_dibuatkan_invoice_bulanan(): void
    {
        $svc = app(InvoiceService::class);
        $pre  = $this->customer();
        $post = $this->customer(['billing_type' => 'postpaid']);

        $this->assertSame(0, $svc->generateCurrentMonthFor($pre, false));
        $this->assertSame(1, $svc->generateCurrentMonthFor($post, false));
        $this->assertSame(0, DB::connection(self::CONN)->table('invoices')->where('customer_id', $pre->id)->count());

        // Fitur mati → prabayar ditagih seperti biasa.
        Setting::set('prepaid_enabled', '0');
        $this->assertSame(1, $svc->generateCurrentMonthFor($pre, false));
    }

    public function test_tunggakan_lama_tidak_mengisolir_selama_masa_aktif(): void
    {
        $c = $this->customer();
        $this->period($c, ['started_at' => now()->subDay(), 'expires_at' => now()->addDays(10)]);
        $this->insertInvoice(self::CONN, $c->id, [
            'invoice_number' => 'INV-PRE-' . random_int(100000, 999999), 'status' => 'overdue', 'is_new_customer' => false,
            'period_start' => now()->subMonths(2)->startOfMonth()->toDateString(), 'period_end' => now()->subMonths(2)->endOfMonth()->toDateString(),
            'invoice_date' => now()->subMonths(2)->startOfMonth()->toDateString(), 'due_date' => now()->subDays(40)->toDateString(),
        ]);

        $this->assertTrue(Prepaid::shieldsFromArrears($c));
        app(InvoiceService::class)->markOverdue();
        $this->assertSame('aktif', $this->serviceStatus($c));

        // Pascabayar, prabayar tanpa masa aktif, atau fitur mati → tidak dilindungi.
        $this->assertFalse(Prepaid::shieldsFromArrears($this->customer(['billing_type' => 'postpaid'])));
        $this->assertFalse(Prepaid::shieldsFromArrears($this->customer()));
        Setting::set('prepaid_enabled', '0');
        $this->assertFalse(Prepaid::shieldsFromArrears(Customer::on(self::CONN)->find($c->id)));

        $out = Prepaid::outstandingInvoices($c);
        $this->assertSame(1, $out['count']);
        $this->assertEquals(150000.0, $out['amount']);
    }

    // ── API C3 ───────────────────────────────────────────────────────────────

    public function test_api_bentuk_respons_dan_beli(): void
    {
        $c = $this->customer([], 100000);
        $p = $this->product();

        $this->getJson('/api/pelanggan/prabayar', $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('is_prepaid', true)
            ->assertJsonPath('active', null)
            ->assertJsonPath('balance', 100000)
            ->assertJsonStructure(['products' => [['id', 'name', 'speed', 'days', 'price']]])
            ->assertJsonFragment(['id' => $p->id, 'name' => 'Prabayar 30 Hari', 'speed' => '20 Mbps', 'days' => 30, 'price' => 50000]);

        $this->postJson('/api/pelanggan/prabayar/beli', ['product_id' => $p->id], $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'message', 'active' => ['product_name', 'speed', 'started_at', 'expires_at', 'days_left']])
            ->assertJsonPath('active.days_left', 30);

        $this->getJson('/api/pelanggan/prabayar', $this->api($c))->assertOk()
            ->assertJsonPath('balance', 50000)
            ->assertJsonPath('active.product_name', 'Prabayar 30 Hari');

        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.prepaid', true);
    }

    public function test_api_saldo_kurang_422(): void
    {
        $c = $this->customer([], 25000);
        $p = $this->product(['price' => 50000]);

        $this->postJson('/api/pelanggan/prabayar/beli', ['product_id' => $p->id], $this->api($c))->assertStatus(422)
            ->assertExactJson(['success' => false, 'message' => 'Saldo kurang Rp 25.000', 'shortfall' => 25000]);
    }

    public function test_api_wajib_token(): void
    {
        $this->getJson('/api/pelanggan/prabayar')->assertUnauthorized();
        $this->postJson('/api/pelanggan/prabayar/beli', ['product_id' => 1])->assertUnauthorized();
    }

    // ── Saklar mati ──────────────────────────────────────────────────────────

    public function test_fitur_mati(): void
    {
        $c = $this->customer(['service_status' => 'isolir'], 100000);
        $p = $this->product();
        $this->period($c);
        Setting::set('prepaid_enabled', '0');

        $this->getJson('/api/pelanggan/prabayar', $this->api($c))->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('is_prepaid', false)
            ->assertJsonPath('active', null)
            ->assertJsonPath('products', []);
        $this->postJson('/api/pelanggan/prabayar/beli', ['product_id' => $p->id], $this->api($c))->assertNotFound()
            ->assertJsonPath('success', false);
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.prepaid', false);

        Artisan::call('prepaid:expire');
        $this->assertSame([], $this->net->isolated);
        $this->assertSame('active', PrepaidPeriod::on(self::CONN)->where('customer_id', $c->id)->value('status'));
        $this->assertFalse(Prepaid::blocksReactivation(Customer::on(self::CONN)->find($c->id)));
        $this->assertEqualsWithDelta(100000, Wallet::balance($c), 0.01);
    }
}

/** Jaringan tiruan: mencatat id pelanggan yang diisolir / dibuka isolirnya (tanpa MikroTik/RADIUS). */
class FakePrepaidNetwork extends PrepaidNetwork
{
    public array $isolated = [];
    public array $unisolated = [];

    public function isolate(Customer $c): void
    {
        $this->isolated[] = $c->id;
    }

    public function unisolate(Customer $c): void
    {
        $this->unisolated[] = $c->id;
    }
}
