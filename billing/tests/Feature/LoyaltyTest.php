<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\Invoice;
use App\Models\PromoReferral;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Services\InvoiceService;
use App\Support\Features\Boost;
use App\Support\Features\BoostNetwork;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyRedemption;
use App\Support\Features\Loyalty\LoyaltyReward;
use App\Support\Features\Promo;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Poin Loyalitas: poin tepat waktu + bayar otomatis lewat InvoiceService::pay (idempoten, bawaan tetap),
 * pembatalan pembayaran menarik poin, tukar saldo / Speed Boost (gagal → poin kembali) / potongan tagihan,
 * poin kurang (API 422 "Poin kurang X"), hangus FIFO, masa berlangganan & referal (loyalty:process),
 * bentuk API C2 & app-config, saklar fitur mati.
 */
class LoyaltyTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private LoyaltyFakeBoostNetwork $net;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $perCompany = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_11_22_100000_create_speed_boost_tables.php'),
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_29_130000_create_loyalty_tables.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($perCompany as $f) {
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
                }
                DB::setDefaultConnection($original);
            }
            $promo = $app->databasePath('migrations/2026_11_20_220000_create_promo_tables.php');
            try { if (is_file($promo)) (require $promo)->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Loyalty::ready(self::CONN) || !Wallet::ready(self::CONN)) {
            $this->markTestSkipped('Migration Poin Loyalitas / Saldo belum dijalankan.');
        }
        Http::preventStrayRequests();
        CustomerNotifier::flushCache();
        Promo::resetReady();
        $this->net = new LoyaltyFakeBoostNetwork();
        $this->instance(BoostNetwork::class, $this->net);
        foreach ([
            'loyalty_enabled' => '1', 'loyalty_points_ontime' => '10', 'loyalty_points_autopay' => '5',
            'loyalty_points_referral' => '50', 'loyalty_points_tenure' => '25', 'loyalty_tenure_every_months' => '12',
            'loyalty_expiry_months' => '12', 'loyalty_include_reseller' => '0', 'loyalty_notify_wa' => '0',
            'points_per_amount' => '10000', 'wallet_enabled' => '1', 'boost_enabled' => '1', 'boost_allow_reseller' => '0',
            'customer_notif_enabled' => '1', 'whatsapp_enabled' => '0', 'whatsapp_send_invoice' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        Setting::set('loyalty_enabled_at', '');
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function package(): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Poin Tes ' . uniqid(), 'speed_download' => 10240, 'speed_upload' => 10240,
            'price' => 150000, 'mikrotik_profile' => 'PAKET-10M', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs = []): Customer
    {
        $id = $this->insertCustomer(self::CONN, array_merge([
            'package_id' => $this->package(), 'service_status' => 'aktif',
            'pppoe_username' => 'tespoin' . random_int(100000, 999999), 'pppoe_password' => 'rahasia',
        ], $attrs));
        return Customer::on(self::CONN)->findOrFail($id);
    }

    private function invoice(Customer $c, array $attrs = []): Invoice
    {
        $id = $this->insertInvoice(self::CONN, $c->id, array_merge([
            'invoice_number' => 'INV-POIN-' . random_int(100000, 999999), 'is_manual' => 0,
            'due_date' => now()->addDays(3)->toDateString(),
        ], $attrs));
        return Invoice::on(self::CONN)->findOrFail($id);
    }

    private function balance(Customer $c): int
    {
        return (int) DB::connection(self::CONN)->table('customers')->where('id', $c->id)->value('total_points');
    }

    private function rows(Customer $c, string $source): int
    {
        return DB::connection(self::CONN)->table('customer_points')->where('customer_id', $c->id)->where('source', $source)->count();
    }

    private function notifCount(Customer $c, string $type): int
    {
        if (!Schema::connection(self::CONN)->hasTable('customer_notifications')) return -1;
        return DB::connection(self::CONN)->table('customer_notifications')->where('customer_id', $c->id)->where('type', $type)->count();
    }

    private function reward(array $attrs = []): LoyaltyReward
    {
        return LoyaltyReward::on(self::CONN)->create(array_merge([
            'name' => 'Saldo Rp 10.000', 'type' => 'saldo', 'points' => 100, 'value' => 10000, 'is_active' => true, 'sort' => 0,
        ], $attrs));
    }

    private function speedBoost(): SpeedBoost
    {
        return SpeedBoost::on(self::CONN)->create([
            'name' => 'Boost 50M 1 Hari', 'rate_limit_up' => '50M', 'rate_limit_down' => '50M',
            'duration_hours' => 24, 'price' => 15000, 'is_active' => true, 'sort_order' => 0,
        ]);
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    // ── Perolehan dari pembayaran ────────────────────────────────────────────

    public function test_bayar_tepat_waktu_memberi_poin_sekali_dan_notifikasi(): void
    {
        $c = $this->customer();
        $inv = $this->invoice($c);

        app(InvoiceService::class)->pay($inv, 150000, 'cash');

        // 15 poin bawaan (150.000 / 10.000) + 10 tepat waktu.
        $this->assertSame(25, $this->balance($c));
        $this->assertSame(1, $this->rows($c, 'ontime'));
        $legacy = DB::connection(self::CONN)->table('customer_points')->where('customer_id', $c->id)->where('source', 'payment')->first();
        $this->assertNotNull($legacy->expires_at, 'poin bawaan ikut diberi masa berlaku');
        $this->assertSame(15, (int) $legacy->remaining);
        $n = $this->notifCount($c, 'poin_earned');
        if ($n >= 0) $this->assertSame(1, $n);

        // Idempoten: hook dipanggil ulang tidak menambah poin.
        Loyalty::awardForInvoice(self::CONN, $inv->id);
        $this->assertSame(25, $this->balance($c));
        $this->assertSame(1, $this->rows($c, 'ontime'));
    }

    public function test_bayar_terlambat_tanpa_poin_tepat_waktu(): void
    {
        $c = $this->customer();
        $inv = $this->invoice($c, ['due_date' => now()->subDays(2)->toDateString(), 'status' => 'overdue']);

        app(InvoiceService::class)->pay($inv, 150000, 'cash');

        $this->assertSame(15, $this->balance($c));
        $this->assertSame(0, $this->rows($c, 'ontime'));
    }

    public function test_bayar_otomatis_dari_saldo_memberi_bonus(): void
    {
        $c = $this->customer();
        Wallet::credit($c, 200000, 'topup', 'Saldo tes');
        Wallet::setAutoPay($c, true);
        $inv = $this->invoice($c);

        $this->assertNotNull(Wallet::payInvoice($inv, false));

        $this->assertSame(15 + 10 + 5, $this->balance($c));
        $this->assertSame(1, $this->rows($c, 'autopay'));
    }

    public function test_batal_pembayaran_menarik_poin_dan_bisa_didapat_lagi(): void
    {
        $c = $this->customer();
        $inv = $this->invoice($c);
        $svc = app(InvoiceService::class);
        $svc->pay($inv, 150000, 'cash');
        $this->assertSame(25, $this->balance($c));

        $res = $svc->cancelPayment(Invoice::on(self::CONN)->find($inv->id), 'salah input');
        $this->assertSame(25, $res['points_reversed']);
        $this->assertSame(0, $this->balance($c));
        $this->assertSame(1, $this->rows($c, 'reversal'));

        $svc->pay(Invoice::on(self::CONN)->find($inv->id), 150000, 'cash');
        $this->assertSame(25, $this->balance($c));
    }

    public function test_fitur_mati_hanya_poin_bawaan(): void
    {
        Setting::set('loyalty_enabled', '0');
        $c = $this->customer();
        app(InvoiceService::class)->pay($this->invoice($c), 150000, 'cash');

        $this->assertSame(15, $this->balance($c));
        $this->assertSame(0, $this->rows($c, 'ontime'));
        $this->assertNull(DB::connection(self::CONN)->table('customer_points')->where('customer_id', $c->id)->value('expires_at'));
    }

    public function test_pelanggan_mitra_tidak_ikut_kecuali_diizinkan(): void
    {
        $c = new Customer();
        $c->exists = true;
        $c->setAttribute('reseller_id', 7);
        $this->assertFalse(Loyalty::eligible($c));
        Setting::set('loyalty_include_reseller', '1');
        $this->assertTrue(Loyalty::eligible($c));
    }

    // ── Penukaran ────────────────────────────────────────────────────────────

    public function test_tukar_saldo(): void
    {
        $c = $this->customer();
        Loyalty::award($c, 150, 'adjustment', 'Modal tes', 'tes:1');
        $r = $this->reward();

        $res = Loyalty::redeem($c, $r->id, 'portal');

        $this->assertSame(50, $res['balance']);
        $this->assertSame('done', $res['redemption']->status);
        $this->assertEqualsWithDelta(10000, Wallet::balance($c), 0.01);
        $this->assertSame(1, $this->rows($c, 'redeem'));
    }

    public function test_tukar_poin_kurang_ditolak_tanpa_mutasi(): void
    {
        $c = $this->customer();
        Loyalty::award($c, 30, 'adjustment', 'Modal tes', 'tes:1');
        $r = $this->reward();

        try {
            Loyalty::redeem($c, $r->id, 'portal');
            $this->fail('Seharusnya ditolak.');
        } catch (\App\Support\Features\Loyalty\LoyaltyException $e) {
            $this->assertSame('Poin kurang 70', $e->getMessage());
            $this->assertSame(70, $e->shortfall);
        }
        $this->assertSame(30, $this->balance($c));
        $this->assertSame(0, LoyaltyRedemption::on(self::CONN)->where('customer_id', $c->id)->count());
    }

    public function test_tukar_voucher_boost_dan_gagal_poin_kembali(): void
    {
        if (!Boost::ready(self::CONN)) $this->markTestSkipped('Migration Speed Boost belum dijalankan.');
        $c = $this->customer();
        Loyalty::award($c, 500, 'adjustment', 'Modal tes', 'tes:1');
        $sb = $this->speedBoost();
        $r = $this->reward(['name' => 'Voucher Boost', 'type' => 'boost', 'points' => 200, 'value' => 0, 'speed_boost_id' => $sb->id]);

        $this->net->applyOk = false;
        try {
            Loyalty::redeem($c, $r->id, 'app');
            $this->fail('Seharusnya gagal.');
        } catch (\App\Support\Features\Loyalty\LoyaltyException $e) {
            $this->assertStringContainsString('dikembalikan', $e->getMessage());
        }
        $this->assertSame(500, $this->balance($c));
        $this->assertSame('failed', LoyaltyRedemption::on(self::CONN)->where('customer_id', $c->id)->value('status'));

        $this->net->applyOk = true;
        $res = Loyalty::redeem($c, $r->id, 'app');
        $this->assertSame(300, $res['balance']);
        $cb = CustomerBoost::on(self::CONN)->where('customer_id', $c->id)->where('status', 'active')->first();
        $this->assertNotNull($cb);
        $this->assertEquals(0, (float) $cb->price);
        $this->assertSame(0.0, Wallet::balance($c));
    }

    public function test_tukar_potongan_tagihan(): void
    {
        if (!Promo::ready()) $this->markTestSkipped('Migration Promo belum dijalankan.');
        $c = $this->customer();
        $inv = $this->invoice($c);
        Loyalty::award($c, 300, 'adjustment', 'Modal tes', 'tes:1');
        $r = $this->reward(['name' => 'Potongan Rp 20.000', 'type' => 'invoice_discount', 'points' => 250, 'value' => 20000]);

        $res = Loyalty::redeem($c, $r->id, 'portal');

        $this->assertSame(50, $res['balance']);
        $this->assertEqualsWithDelta(130000, (float) Invoice::on(self::CONN)->find($inv->id)->total_amount, 0.01);
    }

    // ── Hangus & FIFO ────────────────────────────────────────────────────────

    public function test_penukaran_memakai_poin_tercepat_hangus_dan_sisanya_hangus(): void
    {
        $c = $this->customer();
        $soon = Loyalty::award($c, 30, 'adjustment', 'Lama', 'tes:lama');
        $late = Loyalty::award($c, 30, 'adjustment', 'Baru', 'tes:baru');
        $db = DB::connection(self::CONN)->table('customer_points');
        $db->where('id', $soon)->update(['expires_at' => now()->addDays(2)]);
        $db->where('id', $late)->update(['expires_at' => now()->addMonths(6)]);

        Loyalty::spend($c, 40, 'redeem', 'Tes FIFO', 'tes:spend');
        $this->assertSame(0, (int) DB::connection(self::CONN)->table('customer_points')->where('id', $soon)->value('remaining'));
        $this->assertSame(20, (int) DB::connection(self::CONN)->table('customer_points')->where('id', $late)->value('remaining'));

        $exp = Loyalty::expiring($c);
        $this->assertSame(20, $exp['points']);

        // Sisa 20 poin lewat masa berlaku → hangus sekali.
        DB::connection(self::CONN)->table('customer_points')->where('id', $late)->update(['expires_at' => now()->subMinute()]);
        Artisan::call('loyalty:process');
        Artisan::call('loyalty:process');
        $this->assertSame(0, $this->balance($c));
        $this->assertSame(1, $this->rows($c, 'expire'));
    }

    // ── Masa berlangganan & referal ─────────────────────────────────────────

    public function test_poin_masa_berlangganan_sekali_per_tonggak(): void
    {
        $c = $this->customer(['join_date' => today()->subMonthsNoOverflow(12)->toDateString()]);
        $old = $this->customer(['join_date' => today()->subMonthsNoOverflow(12)->subDays(60)->toDateString()]);

        Artisan::call('loyalty:process');
        Artisan::call('loyalty:process');

        $this->assertSame(25, $this->balance($c));
        $this->assertSame(1, $this->rows($c, 'tenure'));
        $this->assertSame(0, $this->balance($old), 'tonggak lama tidak diberikan mundur');
    }

    public function test_poin_referal_berhasil(): void
    {
        if (!Promo::ready()) $this->markTestSkipped('Migration Promo belum dijalankan.');
        $referrer = $this->customer();
        $referee = $this->customer();
        PromoReferral::create([
            'conn' => self::CONN, 'referrer_customer_id' => $referrer->id, 'referee_customer_id' => $referee->id,
            'code' => 'REFTES', 'status' => 'rewarded', 'rewarded_at' => now(),
        ]);

        Artisan::call('loyalty:process');
        Artisan::call('loyalty:process');

        $this->assertSame(50, $this->balance($referrer));
        $this->assertSame(1, $this->rows($referrer, 'referral'));
    }

    // ── API C2 ───────────────────────────────────────────────────────────────

    public function test_api_bentuk_respons_dan_tukar(): void
    {
        $c = $this->customer();
        Loyalty::award($c, 120, 'adjustment', 'Bonus tes', 'tes:1');
        $r = $this->reward();

        $this->getJson('/api/pelanggan/poin', $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('balance', 120)
            ->assertJsonStructure(['expiring' => ['points', 'at'], 'history' => [['date', 'points', 'description']], 'rewards' => [['id', 'name', 'points', 'type', 'value', 'description']], 'rules'])
            ->assertJsonFragment(['id' => $r->id, 'name' => 'Saldo Rp 10.000', 'points' => 100, 'type' => 'saldo', 'value' => 10000])
            ->assertJsonFragment(['Bayar tepat waktu +10 poin']);

        $this->postJson('/api/pelanggan/poin/tukar', ['reward_id' => $r->id], $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('balance', 20)
            ->assertJsonStructure(['success', 'message', 'balance']);

        $this->postJson('/api/pelanggan/poin/tukar', ['reward_id' => $r->id], $this->api($c))->assertStatus(422)
            ->assertExactJson(['success' => false, 'message' => 'Poin kurang 80']);

        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.loyalty', true);
    }

    public function test_api_wajib_token(): void
    {
        $this->getJson('/api/pelanggan/poin')->assertUnauthorized();
        $this->postJson('/api/pelanggan/poin/tukar', ['reward_id' => 1])->assertUnauthorized();
    }

    public function test_api_fitur_mati(): void
    {
        $c = $this->customer();
        $r = $this->reward();
        Setting::set('loyalty_enabled', '0');

        $this->getJson('/api/pelanggan/poin', $this->api($c))->assertOk()->assertExactJson(['success' => true, 'enabled' => false]);
        $this->postJson('/api/pelanggan/poin/tukar', ['reward_id' => $r->id], $this->api($c))->assertNotFound()
            ->assertJsonPath('success', false);
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.loyalty', false);
    }
}

/** Jaringan Speed Boost tiruan (tanpa RADIUS/MikroTik). */
class LoyaltyFakeBoostNetwork extends BoostNetwork
{
    public bool $applyOk = true;

    public function supportReason(Customer $c, SpeedBoost $b): ?string
    {
        return null;
    }

    public function apply(Customer $c, SpeedBoost $b): array
    {
        return $this->applyOk ? self::ok('radius', 'PAKET-BOOST' . $b->id, 'diterapkan') : self::fail('radius', 'NAS tidak terjangkau');
    }

    public function revert(Customer $c, CustomerBoost $cb): array
    {
        return self::ok((string) $cb->network_mode, $cb->network_target, 'dikembalikan');
    }
}
