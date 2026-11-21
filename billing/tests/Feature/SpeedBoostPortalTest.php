<?php

namespace Tests\Feature;

use App\AppModules\Boost\BoostCustomerModule;
use App\AppModules\Registry;
use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Support\Features\BoostNetwork;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * SPEED BOOST sisi pelanggan: halaman portal (pelanggan.boost / pelanggan.boost.buy), API aplikasi
 * (/api/pelanggan/boosts*) dan registrasi modul native staf. Jaringan diganti tiruan (BoostNetwork)
 * — tidak ada koneksi MikroTik/RADIUS nyata. Data di dalam transaksi (IntegrasiTestCase → rollback).
 */
class SpeedBoostPortalTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    /** Tabel boost & saldo dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = array_merge(
                glob($app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php')) ?: [],
                glob($app->databasePath('migrations/2026_11_22_100000_*.php')) ?: [],
            );
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                try {
                    DB::setDefaultConnection($conn);
                    foreach ($files as $f) (require $f)->up();
                } catch (\Throwable) {
                    // biarkan; tes yang butuh tabel akan di-skip
                } finally {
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
        $this->withoutVite();
        if (!Schema::connection('mysql')->hasTable('customer_boosts') || !Wallet::ready('mysql')) {
            $this->markTestSkipped('Tabel speed boost / saldo belum ada di DB tes.');
        }
        Setting::set('boost_enabled', '1');
        Setting::set('wallet_enabled', '1');
        $this->fakeNetwork(true);
    }

    /** Jaringan tiruan: semua pelanggan didukung; apply berhasil/gagal sesuai $ok. */
    private function fakeNetwork(bool $ok): void
    {
        $this->instance(BoostNetwork::class, new class($ok) extends BoostNetwork {
            public function __construct(private bool $ok) {}
            public function supportReason(\App\Models\Customer $c, SpeedBoost $b): ?string { return null; }
            public function apply(\App\Models\Customer $c, SpeedBoost $b): array
            {
                return $this->ok ? BoostNetwork::ok('radius', 'boost-uji', 'ok') : BoostNetwork::fail('radius', 'router tidak menjawab');
            }
            public function revert(\App\Models\Customer $c, CustomerBoost $cb): array { return BoostNetwork::ok('radius', null, 'ok'); }
        });
    }

    private function customer(): Customer
    {
        $id = $this->insertCustomer('mysql', ['pppoe_username' => 'uji-boost-' . random_int(1000, 9999), 'service_status' => 'active']);
        return Customer::on('mysql')->findOrFail($id);
    }

    private function product(array $attrs = []): SpeedBoost
    {
        return SpeedBoost::on('mysql')->create(array_merge([
            'name' => 'Boost Uji 50M', 'rate_limit_up' => '50M', 'rate_limit_down' => '50M',
            'duration_hours' => 24, 'price' => 10000, 'is_active' => true, 'sort_order' => 1,
        ], $attrs));
    }

    private function portal(Customer $c): static
    {
        return $this->withSession(['customer_portal_id' => $c->id, 'customer_portal_company' => 1, 'customer_portal_name' => $c->name]);
    }

    private function api(Customer $c): array
    {
        return ['Authorization' => 'Bearer ' . $c->createToken('uji')->plainTextToken, 'Accept' => 'application/json'];
    }

    // ── Saklar mati ──────────────────────────────────────────────────────────

    public function test_fitur_mati_portal_404_dan_api_enabled_false(): void
    {
        Setting::set('boost_enabled', '0');
        $c = $this->customer();
        $p = $this->product();

        $this->portal($c)->get(route('pelanggan.boost'))->assertNotFound();
        $this->portal($c)->post(route('pelanggan.boost.buy', $p->id))->assertNotFound();
        $this->portal($c)->get(route('pelanggan.dashboard'))->assertDontSee(route('pelanggan.boost'), false);

        $h = $this->api($c);
        $this->getJson('/api/pelanggan/boosts', $h)->assertOk()
            ->assertJson(['success' => true, 'enabled' => false, 'active' => null, 'products' => []]);
        $this->postJson("/api/pelanggan/boosts/{$p->id}/buy", [], $h)->assertNotFound()->assertJson(['success' => false]);
        $this->assertSame(0, CustomerBoost::on('mysql')->where('customer_id', $c->id)->count());
    }

    // ── Portal web ───────────────────────────────────────────────────────────

    public function test_portal_menampilkan_produk_dan_saldo_kurang(): void
    {
        $c = $this->customer();
        $this->product(['name' => 'Boost Kilat Uji']);

        $this->portal($c)->get(route('pelanggan.boost'))->assertOk()
            ->assertSee('Boost Kilat Uji')
            ->assertSee('50 Mbps')
            ->assertSee('1 hari')
            ->assertSee('Saldo tidak cukup');

        $this->portal($c)->get(route('pelanggan.dashboard'))->assertOk()->assertSee(route('pelanggan.boost'), false);
    }

    public function test_portal_beli_memotong_saldo_dan_menampilkan_boost_aktif(): void
    {
        $c = $this->customer();
        $p = $this->product();
        Wallet::credit($c, 25000, 'topup', 'uji');

        $this->portal($c)->post(route('pelanggan.boost.buy', $p->id))
            ->assertRedirect(route('pelanggan.boost'))->assertSessionHas('success');

        $cb = CustomerBoost::on('mysql')->where('customer_id', $c->id)->firstOrFail();
        $this->assertSame('active', $cb->status);
        $this->assertSame('portal', $cb->source);
        $this->assertEqualsWithDelta(15000, Wallet::balance($c), 0.01);

        $this->portal($c)->get(route('pelanggan.boost'))->assertOk()
            ->assertSee('Boost sedang aktif')
            ->assertSee('Masih ada boost aktif.');
    }

    // ── API aplikasi ─────────────────────────────────────────────────────────

    public function test_api_daftar_beli_dan_riwayat(): void
    {
        $c = $this->customer();
        $p = $this->product();
        $h = $this->api($c);

        $list = $this->getJson('/api/pelanggan/boosts', $h)->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('active', null)
            ->assertJsonPath('products.0.speed_label', '50 Mbps')
            ->assertJsonPath('products.0.duration_label', '1 hari')
            ->assertJsonPath('products.0.can_buy', false);
        $this->assertEquals($p->id, $list->json('products.0.id'));

        Wallet::credit($c, 10000, 'topup', 'uji');

        $buy = $this->postJson("/api/pelanggan/boosts/{$p->id}/buy", [], $h)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('boost.status', 'active')
            ->assertJsonPath('boost.source', 'app');
        $this->assertEquals(0, $buy->json('balance'));

        $res = $this->getJson('/api/pelanggan/boosts', $h)->assertOk()
            ->assertJsonPath('products.0.can_buy', false);
        $this->assertEquals($p->id, $res->json('active.speed_boost_id'));
        $this->assertGreaterThan(0, $res->json('active.remaining_seconds'));

        // Beli lagi saat masih aktif → ditolak, saldo tidak berubah.
        Wallet::credit($c, 10000, 'topup', 'uji');
        $this->postJson("/api/pelanggan/boosts/{$p->id}/buy", [], $h)->assertStatus(422)->assertJsonPath('success', false);
        $this->assertEqualsWithDelta(10000, Wallet::balance($c), 0.01);

        $this->getJson('/api/pelanggan/boosts/history', $h)->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'active');
    }

    public function test_api_penerapan_gagal_saldo_dikembalikan(): void
    {
        $this->fakeNetwork(false);
        $c = $this->customer();
        $p = $this->product();
        Wallet::credit($c, 10000, 'topup', 'uji');

        $this->postJson("/api/pelanggan/boosts/{$p->id}/buy", [], $this->api($c))->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('boost.status', 'failed');

        $this->assertEqualsWithDelta(10000, Wallet::balance($c), 0.01);
        // Detail teknis tidak dibocorkan ke pelanggan.
        $this->assertStringNotContainsString('router', (string) $this->postJson("/api/pelanggan/boosts/{$p->id}/buy", [], $this->api($c))->json('message'));
    }

    public function test_api_produk_nonaktif_tidak_bisa_dibeli(): void
    {
        $c = $this->customer();
        $p = $this->product(['is_active' => false]);
        Wallet::credit($c, 50000, 'topup', 'uji');

        $this->postJson("/api/pelanggan/boosts/{$p->id}/buy", [], $this->api($c))->assertNotFound();
        $this->assertSame(0, CustomerBoost::on('mysql')->where('customer_id', $c->id)->count());
    }

    // ── Modul native staf ────────────────────────────────────────────────────

    public function test_modul_native_terdaftar_dengan_dua_tab(): void
    {
        Registry::flush();
        $this->assertInstanceOf(BoostCustomerModule::class, Registry::get('speed-boost'));
        $this->assertSame('boosts.index', Registry::get('speed-boost')->permission());
        $this->assertSame(['speed-boost', 'speed-boost-produk'], array_column(Registry::siblings('speed-boost'), 'key'));
    }
}
