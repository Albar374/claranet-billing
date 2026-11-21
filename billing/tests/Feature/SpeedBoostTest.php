<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Models\WalletTransaction;
use App\Support\Features\Boost;
use App\Support\Features\BoostNetwork;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Speed Boost: aturan beli, debit saldo, refund saat gagal diterapkan, revert ke PAKET SAAT INI
 * tanpa membuka isolir, retry/paksa saat revert gagal, pemberian gratis oleh admin.
 *
 * Jaringan (RADIUS/MikroTik) diganti FakeBoostNetwork — tidak ada koneksi ke router/RADIUS.
 * Semua tulisan DB di dalam transaksi (DatabaseTransactions via IntegrasiTestCase → di-rollback).
 */
class SpeedBoostTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private FakeBoostNetwork $net;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Boost::ready(self::CONN) || !Wallet::ready(self::CONN)) {
            $this->markTestSkipped('Migration Speed Boost / Saldo belum dijalankan.');
        }
        Http::preventStrayRequests();
        $this->net = new FakeBoostNetwork();
        $this->instance(BoostNetwork::class, $this->net);
        Setting::set('boost_enabled', '1');
        Setting::set('boost_allow_reseller', '0');
    }

    private function package(int $downKbps = 10240, string $profile = 'PAKET-10M'): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket Tes ' . uniqid(), 'speed_download' => $downKbps, 'speed_upload' => $downKbps,
            'price' => 150000, 'mikrotik_profile' => $profile, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attrs = [], float $saldo = 0): Customer
    {
        $id = $this->insertCustomer(self::CONN, array_merge([
            'package_id' => $this->package(), 'pppoe_username' => 'tesboost' . random_int(1000, 9999),
            'pppoe_password' => 'rahasia', 'service_status' => 'aktif',
        ], $attrs));
        $c = Customer::on(self::CONN)->findOrFail($id);
        if ($saldo > 0) Wallet::credit($c, $saldo, 'topup', 'Saldo tes');
        return $c;
    }

    private function boost(array $attrs = []): SpeedBoost
    {
        return SpeedBoost::on(self::CONN)->create(array_merge([
            'name' => 'Boost 50M 1 Hari', 'rate_limit_up' => '50M', 'rate_limit_down' => '50M',
            'duration_hours' => 24, 'price' => 15000, 'is_active' => true, 'sort_order' => 0,
        ], $attrs));
    }

    public function test_aturan_beli(): void
    {
        $b = $this->boost();

        Setting::set('boost_enabled', '0');
        $this->assertStringContainsString('tidak aktif', (string) Boost::canBuy($this->customer([], 50000), $b));
        Setting::set('boost_enabled', '1');

        $this->assertStringContainsString('Saldo tidak cukup', (string) Boost::canBuy($this->customer(), $b));
        $this->assertStringContainsString('diisolir', (string) Boost::canBuy($this->customer(['service_status' => 'isolir'], 50000), $b));
        $this->assertStringContainsString('aktif', (string) Boost::canBuy($this->customer(['status' => 'inactive'], 50000), $b));
        $this->assertStringContainsString('tidak tersedia', (string) Boost::canBuy($this->customer([], 50000), $this->boost(['is_active' => false])));
        $this->assertNull(Boost::canBuy($this->customer([], 50000), $b));
    }

    public function test_beli_memotong_saldo_dan_menerapkan_jaringan(): void
    {
        $c = $this->customer([], 50000);
        $b = $this->boost();

        $cb = Boost::purchase($c, $b, 'portal');

        $this->assertSame('active', $cb->status);
        $this->assertSame('radius', $cb->network_mode);
        $this->assertSame('PAKET-BOOST' . $b->id, $cb->network_target);
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $cb->ends_at->timestamp, 5);
        $this->assertEqualsWithDelta(35000, Wallet::balance($c), 0.01);
        $tx = WalletTransaction::on(self::CONN)->find($cb->wallet_transaction_id);
        $this->assertSame('boost', $tx->type);
        $this->assertEqualsWithDelta(-15000, (float) $tx->amount, 0.01);
        $this->assertCount(1, $this->net->applied);
        $this->assertSame($cb->id, Boost::active($c)?->id);

        // Boost kedua ditolak selama masih aktif.
        $this->assertStringContainsString('Masih ada Speed Boost', (string) Boost::canBuy($c, $b));
        $this->expectException(\RuntimeException::class);
        Boost::purchase($c, $b, 'app');
    }

    public function test_gagal_diterapkan_saldo_dikembalikan(): void
    {
        $c = $this->customer([], 20000);
        $this->net->applyOk = false;

        $cb = Boost::purchase($c, $this->boost(), 'app');

        $this->assertSame('failed', $cb->status);
        $this->assertStringContainsString('NAS tidak terjangkau', (string) $cb->error);
        $this->assertEqualsWithDelta(20000, Wallet::balance($c), 0.01);
        $this->assertTrue(WalletTransaction::on(self::CONN)->where('customer_id', $c->id)->where('type', 'refund')->exists());
        $this->assertNull(Boost::active($c));
        $this->assertNull(Boost::canBuy($c, $this->boost())); // boleh coba lagi
    }

    public function test_expire_memakai_paket_terbaru_dan_tidak_membuka_isolir(): void
    {
        $c = $this->customer([], 50000);
        $cb = Boost::purchase($c, $this->boost(), 'portal');

        // Selama boost: paket diubah & pelanggan diisolir (tulis mentah, tanpa observer).
        $newPkg = $this->package(20480, 'PAKET-20M');
        DB::connection(self::CONN)->table('customers')->where('id', $c->id)
            ->update(['package_id' => $newPkg, 'service_status' => 'isolir']);
        CustomerBoost::on(self::CONN)->whereKey($cb->id)->update(['ends_at' => now()->subMinute()]);

        $r = Boost::expireDue();

        $this->assertGreaterThanOrEqual(1, $r['reverted']);
        $this->assertSame('expired', $cb->fresh()->status);
        $this->assertNotNull($cb->fresh()->reverted_at);
        $last = end($this->net->reverted);
        $this->assertSame($newPkg, (int) $last['package_id']);      // revert melihat paket BARU
        $this->assertSame('isolir', $last['service_status']);       // dan status isolir terkini
        $this->assertSame('isolir', DB::connection(self::CONN)->table('customers')->where('id', $c->id)->value('service_status'));
    }

    public function test_revert_gagal_tetap_aktif_lalu_bisa_dipaksa(): void
    {
        $c = $this->customer([], 50000);
        $cb = Boost::purchase($c, $this->boost(), 'portal');
        CustomerBoost::on(self::CONN)->whereKey($cb->id)->update(['ends_at' => now()->subMinute()]);
        $this->net->revertOk = false;

        $r = Boost::expireDue();
        $this->assertGreaterThanOrEqual(1, $r['failed']);
        $this->assertSame('active', $cb->fresh()->status);
        $this->assertStringContainsString('Revert gagal', (string) $cb->fresh()->error);

        Boost::revert($cb->fresh(), 'cancelled', true);
        $this->assertSame('cancelled', $cb->fresh()->status);
        $this->assertStringContainsString('periksa manual', (string) $cb->fresh()->error);
    }

    public function test_admin_beri_gratis_tanpa_saldo(): void
    {
        $c = $this->customer();
        $b = $this->boost(['price' => 25000]);

        $this->assertNotNull(Boost::canBuy($c, $b));           // harga normal: saldo kurang
        $this->assertNull(Boost::canBuy($c, $b, 0.0));         // gratis: boleh

        $cb = Boost::purchase($c, $b, 'admin', null, 0.0);
        $this->assertSame('active', $cb->status);
        $this->assertSame('admin', $cb->source);
        $this->assertNull($cb->wallet_transaction_id);
        $this->assertEqualsWithDelta(0, (float) $cb->price, 0.01);
    }

    public function test_produk_lebih_lambat_dari_paket_disembunyikan(): void
    {
        $c = $this->customer(['package_id' => $this->package(102400)]); // paket 100 Mbps
        $slow = $this->boost(['rate_limit_up' => '50M', 'rate_limit_down' => '50M']);
        $fast = $this->boost(['rate_limit_up' => '200M', 'rate_limit_down' => '200M']);

        $ids = Boost::products($c)->pluck('id')->all();
        $this->assertContains($fast->id, $ids);
        $this->assertNotContains($slow->id, $ids);
    }

    public function test_helper_jaringan(): void
    {
        $this->assertSame(51200, Boost::kbps('50M'));
        $this->assertSame(512, Boost::kbps('512k'));
        $this->assertSame('PAKET-10M-BOOST7', BoostNetwork::radiusGroupName('PAKET-10M', 7));
        $this->assertLessThanOrEqual(64, strlen(BoostNetwork::radiusGroupName(str_repeat('x', 80), 7)));

        $c = new Customer(['status' => 'active', 'service_status' => 'aktif']);
        $this->assertFalse(BoostNetwork::isIsolir($c));
        $c->service_status = 'isolir';
        $this->assertTrue(BoostNetwork::isIsolir($c));
        $c->service_status = 'aktif';
        $c->status = 'inactive';
        $this->assertTrue(BoostNetwork::isIsolir($c));
    }
}

/** Jaringan tiruan: mencatat apply/revert, hasil bisa diatur per tes. */
class FakeBoostNetwork extends BoostNetwork
{
    public bool $applyOk = true;
    public bool $revertOk = true;
    public array $applied = [];
    public array $reverted = [];

    public function supportReason(Customer $c, SpeedBoost $b): ?string
    {
        return null;
    }

    public function apply(Customer $c, SpeedBoost $b): array
    {
        $this->applied[] = [$c->id, $b->id];
        return $this->applyOk
            ? self::ok('radius', 'PAKET-BOOST' . $b->id, 'diterapkan')
            : self::fail('radius', 'NAS tidak terjangkau');
    }

    public function revert(Customer $c, CustomerBoost $cb): array
    {
        $this->reverted[] = ['customer' => $c->id, 'package_id' => $c->package_id, 'service_status' => $c->service_status, 'target' => $cb->network_target];
        return $this->revertOk
            ? self::ok((string) $cb->network_mode, $cb->network_target, 'dikembalikan')
            : self::fail((string) $cb->network_mode, 'timeout');
    }
}
