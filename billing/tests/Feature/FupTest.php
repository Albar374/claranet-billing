<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Support\Features\Boost;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\FupException;
use App\Support\Features\Fup\FupNetwork;
use App\Support\Features\Fup\FupUsageSource;
use App\Support\Features\Fup\Models\CustomerFupState;
use App\Support\Features\Fup\Models\FupRule;
use App\Support\Features\Fup\Models\FupTopup;
use App\Support\Features\Fup\Models\FupUsage;
use App\Support\Features\Wallet;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * FUP & Night Boost: meteran delta radacct (FakeFupUsageSource), throttle saat kuota habis + idempoten,
 * top-up dari saldo melepas throttle, notifikasi 80% / habis sekali, jendela malam (kecepatan + tidak dihitung),
 * Speed Boost menang, isolir / ganti paket / saklar mati → dikembalikan (FakeFupNetwork), API C1 + app-config.
 */
class FupTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    private FakeFupNetwork $net;
    private FakeFupUsageSource $src;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php'),
                $app->databasePath('migrations/2026_11_22_100000_create_speed_boost_tables.php'),
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_29_120000_create_fup_tables.php'),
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
        if (!Fup::ready(self::CONN) || !Wallet::ready(self::CONN)) {
            $this->markTestSkipped('Migration FUP / Saldo belum dijalankan.');
        }
        Http::preventStrayRequests();
        CustomerNotifier::flushCache();
        $this->net = new FakeFupNetwork();
        $this->src = new FakeFupUsageSource();
        $this->instance(FupNetwork::class, $this->net);
        $this->instance(FupUsageSource::class, $this->src);
        Setting::set('fup_enabled', '1');
        Setting::set('wallet_enabled', '1');
        Setting::set('customer_notif_enabled', '1');
        Setting::set('fup_warning_percent', '80');
        Carbon::setTestNow(Carbon::parse('2026-11-15 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function package(): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => 'Paket FUP Tes ' . uniqid(), 'speed_download' => 20480, 'speed_upload' => 20480,
            'price' => 150000, 'mikrotik_profile' => 'PAKET-20M', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function rule(int $pkg, array $attrs = []): FupRule
    {
        return FupRule::on(self::CONN)->create(array_merge([
            'package_id' => $pkg, 'is_active' => true, 'quota_gb' => 10,
            'throttle_rate_up' => '2M', 'throttle_rate_down' => '5M',
            'night_enabled' => false, 'night_for_throttled' => true,
        ], $attrs));
    }

    private function customer(int $pkg, array $attrs = [], float $saldo = 0): Customer
    {
        $id = $this->insertCustomer(self::CONN, array_merge([
            'package_id' => $pkg, 'service_status' => 'aktif', 'billing_date' => 1,
            'pppoe_username' => 'fup' . random_int(100000, 999999),
        ], $attrs));
        $c = Customer::on(self::CONN)->findOrFail($id);
        if ($saldo > 0) Wallet::credit($c, $saldo, 'topup', 'Saldo tes');
        return $c;
    }

    private function topup(array $attrs = []): FupTopup
    {
        return FupTopup::on(self::CONN)->create(array_merge([
            'name' => 'Tambah 5 GB', 'package_id' => null, 'gb' => 5, 'price' => 20000, 'days' => 0, 'is_active' => true, 'sort' => 0,
        ], $attrs));
    }

    private function gb(float $gb): int
    {
        return (int) round($gb * Fup::GB);
    }

    /** Sesi radacct tiruan: total bytes sesi $id untuk pelanggan $c. */
    private function radSession(Customer $c, string $id, float $gb, ?string $startedAt = null): void
    {
        $this->src->rows[mb_strtolower($c->pppoe_username)] = [[
            'id' => $id, 'bytes' => $this->gb($gb), 'started_at' => $startedAt ?? now()->subHour()->format('Y-m-d H:i:s'),
        ]];
    }

    private function state(Customer $c): ?CustomerFupState
    {
        return CustomerFupState::on(self::CONN)->where('customer_id', $c->id)->first();
    }

    private function usageRow(Customer $c): ?FupUsage
    {
        return FupUsage::on(self::CONN)->where('customer_id', $c->id)->first();
    }

    private function notifCount(Customer $c, string $type): int
    {
        if (!Schema::connection(self::CONN)->hasTable('customer_notifications')) return -1;
        return DB::connection(self::CONN)->table('customer_notifications')->where('customer_id', $c->id)->where('type', $type)->count();
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    private function applied(Customer $c): array
    {
        return array_values(array_filter($this->net->applied, fn ($a) => $a[0] === $c->id));
    }

    private function reverted(Customer $c): array
    {
        return array_values(array_filter($this->net->reverted, fn ($a) => $a[0] === $c->id));
    }

    // ── Meteran & throttle ──────────────────────────────────────────────────

    public function test_kuota_habis_throttle_sekali_dan_idempoten(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg);
        // Sesi dimulai di periode berjalan → sampel pertama dihitung penuh.
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');

        Artisan::call('fup:run');

        $this->assertSame($this->gb(11), $this->usageRow($c)->counted_bytes);
        $this->assertSame([[$c->id, 'throttle', '2M/5M']], $this->applied($c));
        $st = $this->state($c);
        $this->assertSame('throttle', $st->applied);
        $this->assertSame('radius', $st->network_mode);
        $this->assertSame((int) $pkg, (int) $st->applied_package_id);

        // Putaran berikutnya tanpa trafik baru → tidak ada perubahan jaringan / notifikasi ulang.
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');
        $this->assertCount(1, $this->applied($c));
        $this->assertSame($this->gb(11), $this->usageRow($c)->counted_bytes);
        $n = $this->notifCount($c, 'fup_throttled');
        if ($n >= 0) $this->assertSame(1, $n);
        if ($n >= 0) $this->assertSame(0, $this->notifCount($c, 'fup_warning'));

        // Diganti proses lain (mis. sinkron admin) → dipasang ulang.
        $this->net->still = false;
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');
        $this->assertCount(2, $this->applied($c));
    }

    public function test_delta_counter_dan_sesi_baru(): void
    {
        $pkg = $this->package();
        $this->rule($pkg, ['quota_gb' => 100]);
        $c = $this->customer($pkg);
        // Sesi lama (sebelum periode) → baseline, tidak dihitung.
        $this->radSession($c, 'old', 30, '2026-10-20 08:00:00');
        Artisan::call('fup:run');
        $this->assertSame(0, (int) ($this->usageRow($c)?->counted_bytes ?? 0));

        Carbon::setTestNow(now()->addMinutes(5));
        $this->radSession($c, 'old', 32, '2026-10-20 08:00:00');
        Artisan::call('fup:run');
        $this->assertSame($this->gb(2), $this->usageRow($c)->counted_bytes);

        // Konek ulang: sesi baru dihitung penuh.
        Carbon::setTestNow(now()->addMinutes(5));
        $this->radSession($c, 'new', 1);
        Artisan::call('fup:run');
        $this->assertSame($this->gb(3), $this->usageRow($c)->counted_bytes);

        // Sumber gagal → kursor & pemakaian utuh.
        $this->src->down = true;
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');
        $this->assertSame($this->gb(3), $this->usageRow($c)->counted_bytes);
        $this->assertSame([], $this->applied($c));
    }

    public function test_peringatan_80_persen_sekali(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg);
        $this->radSession($c, 'r1', 8.5, '2026-11-15 08:00:00');

        Artisan::call('fup:run');
        Carbon::setTestNow(now()->addMinutes(5));
        $this->radSession($c, 'r1', 8.7, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        $this->assertNotNull($this->usageRow($c)->warned_at);
        $n = $this->notifCount($c, 'fup_warning');
        if ($n >= 0) $this->assertSame(1, $n);
        $this->assertSame([], $this->applied($c));
    }

    public function test_topup_dari_saldo_melepas_throttle(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg, [], 50000);
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');
        Artisan::call('fup:run');
        $this->assertSame('throttle', $this->state($c)->applied);

        $row = Fup::purchase($c, $this->topup(), 'portal');

        $this->assertEqualsWithDelta(5.0, (float) $row->gb, 0.001);
        $this->assertSame('2026-12-01 00:00:00', $row->expires_at->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(30000, Wallet::balance($c), 0.01);
        $this->assertEqualsWithDelta(5.0, Fup::extraGb($c), 0.001);
        $this->assertCount(1, $this->reverted($c));
        $this->assertNull($this->state($c)->applied);
        $this->assertNull($this->usageRow($c)->throttled_at);
        $n = $this->notifCount($c, 'fup_topup');
        if ($n >= 0) $this->assertSame(1, $n);

        // Periode tagihan berikutnya: pemakaian & tambahan kuota mulai dari nol.
        Carbon::setTestNow(Carbon::parse('2026-12-01 00:10:00'));
        $this->assertSame(0.0, Fup::extraGb($c));
        $this->assertNull(Fup::usage($c));
    }

    public function test_saldo_kurang_ditolak_tanpa_mutasi(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg, [], 5000);
        try {
            Fup::purchase($c, $this->topup(), 'portal');
            $this->fail('Seharusnya ditolak.');
        } catch (FupException $e) {
            $this->assertSame('Saldo kurang Rp 15.000', $e->getMessage());
            $this->assertSame(15000, $e->shortfall);
        }
        $this->assertEqualsWithDelta(5000, Wallet::balance($c), 0.01);
        $this->assertSame(0.0, Fup::extraGb($c));
    }

    // ── Night Boost ──────────────────────────────────────────────────────────

    public function test_jendela_malam_kecepatan_dan_tidak_dihitung(): void
    {
        $pkg = $this->package();
        $this->rule($pkg, ['night_enabled' => true, 'night_start' => '23:00', 'night_end' => '06:00',
            'night_rate_up' => '40M', 'night_rate_down' => '40M', 'night_uncounted' => true]);
        $c = $this->customer($pkg);

        Carbon::setTestNow(Carbon::parse('2026-11-15 22:50:00'));
        $this->radSession($c, 'r1', 1, '2026-11-15 20:00:00');
        Artisan::call('fup:run');
        $this->assertSame([], $this->applied($c));

        Carbon::setTestNow(Carbon::parse('2026-11-15 23:30:00'));
        $this->radSession($c, 'r1', 3, '2026-11-15 20:00:00');
        Artisan::call('fup:run'); // selang 40 menit > GAP → dihitung biasa (konservatif)
        Carbon::setTestNow(Carbon::parse('2026-11-15 23:35:00'));
        $this->radSession($c, 'r1', 7, '2026-11-15 20:00:00');
        Artisan::call('fup:run');

        $u = $this->usageRow($c);
        $this->assertSame($this->gb(3), $u->counted_bytes);
        $this->assertSame($this->gb(4), $u->night_bytes);
        $this->assertSame([[$c->id, 'night', '40M/40M']], $this->applied($c));
        $this->assertSame('night', $this->state($c)->applied);

        $s = Fup::status($c);
        $this->assertTrue($s['night']['active_now']);
        $this->assertTrue($s['night']['uncounted']);
        $this->assertSame('40 Mbps', $s['night']['speed']);

        Carbon::setTestNow(Carbon::parse('2026-11-16 06:05:00'));
        Artisan::call('fup:run');
        $this->assertCount(1, $this->reverted($c));
        $this->assertNull($this->state($c)->applied);
    }

    public function test_malam_lalu_kembali_ke_throttle(): void
    {
        $pkg = $this->package();
        $this->rule($pkg, ['night_enabled' => true, 'night_start' => '23:00', 'night_end' => '06:00',
            'night_rate_up' => '40M', 'night_rate_down' => '40M']);
        $c = $this->customer($pkg);
        $this->radSession($c, 'r1', 12, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        Carbon::setTestNow(Carbon::parse('2026-11-15 23:10:00'));
        Artisan::call('fup:run');
        Carbon::setTestNow(Carbon::parse('2026-11-16 06:10:00'));
        Artisan::call('fup:run');

        $this->assertSame(['throttle', 'night', 'throttle'], array_map(fn ($a) => $a[1], $this->applied($c)));
        $this->assertSame([], $this->reverted($c)); // ganti langsung tanpa kembali ke paket
    }

    // ── Keamanan: boost, isolir, ganti paket, saklar ─────────────────────────

    public function test_speed_boost_menang(): void
    {
        if (!Boost::ready(self::CONN)) $this->markTestSkipped('Tabel Speed Boost belum ada.');
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg);
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');
        Artisan::call('fup:run');
        $this->assertSame('throttle', $this->state($c)->applied);

        $boostId = DB::connection(self::CONN)->table('speed_boosts')->insertGetId([
            'name' => 'Boost Tes', 'rate_limit_up' => '50M', 'rate_limit_down' => '50M', 'duration_hours' => 3,
            'price' => 0, 'is_active' => 1, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection(self::CONN)->table('customer_boosts')->insert([
            'customer_id' => $c->id, 'speed_boost_id' => $boostId, 'status' => 'active', 'starts_at' => now(),
            'ends_at' => now()->addHours(3), 'price' => 0, 'source' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');
        $this->assertNull($this->state($c)->applied);
        $this->assertSame([], $this->reverted($c)); // jaringan milik boost, tidak disentuh
        $this->assertCount(1, $this->applied($c));

        // Boost selesai → FUP dievaluasi ulang dan dipasang lagi.
        DB::connection(self::CONN)->table('customer_boosts')->where('customer_id', $c->id)->update(['status' => 'expired']);
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');
        $this->assertCount(2, $this->applied($c));
        $this->assertSame('throttle', $this->state($c)->applied);
    }

    public function test_isolir_dikembalikan_dan_tidak_dipasang(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg);
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        DB::connection(self::CONN)->table('customers')->where('id', $c->id)->update(['service_status' => 'isolir']);
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');

        $this->assertCount(1, $this->reverted($c));
        $this->assertTrue($this->net->revertedWhileIsolir);
        $this->assertCount(1, $this->applied($c));
        $this->assertNull($this->state($c)->applied);
    }

    public function test_ganti_paket_melepas_group_lama(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg);
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        $other = $this->package(); // tanpa aturan FUP
        DB::connection(self::CONN)->table('customers')->where('id', $c->id)->update(['package_id' => $other]);
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('fup:run');

        $this->assertCount(1, $this->reverted($c));
        $this->assertNull($this->state($c)->applied);
    }

    public function test_saklar_mati_mengembalikan_yang_terpasang(): void
    {
        $pkg = $this->package();
        $this->rule($pkg);
        $c = $this->customer($pkg);
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        Setting::set('fup_enabled', '0');
        Carbon::setTestNow(now()->addMinutes(5));
        $this->radSession($c, 'r1', 20, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        $this->assertCount(1, $this->reverted($c));
        $this->assertNull($this->state($c)->applied);
        $this->assertSame($this->gb(11), $this->usageRow($c)->counted_bytes); // tidak disampel saat mati
    }

    // ── API C1 ───────────────────────────────────────────────────────────────

    public function test_api_bentuk_respons_dan_topup(): void
    {
        $pkg = $this->package();
        $this->rule($pkg, ['night_enabled' => true, 'night_start' => '23:00', 'night_end' => '06:00',
            'night_rate_up' => '40M', 'night_rate_down' => '40M', 'night_uncounted' => true]);
        $c = $this->customer($pkg, [], 30000);
        $t = $this->topup();
        $this->radSession($c, 'r1', 11, '2026-11-15 08:00:00');
        Artisan::call('fup:run');

        $this->getJson('/api/pelanggan/fup', $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('has_fup', true)
            ->assertJsonPath('period.start', '2026-11-01T00:00:00+07:00')
            ->assertJsonPath('quota_gb', fn ($v) => (float) $v === 10.0)
            ->assertJsonPath('used_gb', fn ($v) => (float) $v === 11.0)
            ->assertJsonPath('extra_gb', fn ($v) => (float) $v === 0.0)
            ->assertJsonPath('throttled', true)
            ->assertJsonPath('normal_speed', '20 Mbps')
            ->assertJsonPath('throttle_speed', '5 Mbps')
            ->assertJsonPath('night.start', '23:00')
            ->assertJsonPath('night.speed', '40 Mbps')
            ->assertJsonPath('night.active_now', false)
            ->assertJsonStructure(['period' => ['start', 'end'], 'topups' => [['id', 'name', 'gb', 'price', 'days']]])
            ->assertJsonFragment(['id' => $t->id, 'name' => 'Tambah 5 GB', 'price' => 20000, 'days' => 0]);

        $this->postJson('/api/pelanggan/fup/topup', ['topup_id' => $t->id], $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('fup.success', true)
            ->assertJsonPath('fup.extra_gb', fn ($v) => (float) $v === 5.0)
            ->assertJsonPath('fup.throttled', false);

        $this->postJson('/api/pelanggan/fup/topup', ['topup_id' => $t->id], $this->api($c))->assertStatus(422)
            ->assertExactJson(['success' => false, 'message' => 'Saldo kurang Rp 10.000', 'shortfall' => 10000]);

        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.fup', true);
    }

    public function test_api_fitur_mati_dan_paket_tanpa_fup(): void
    {
        $pkg = $this->package();
        $c = $this->customer($pkg, [], 30000);

        $this->getJson('/api/pelanggan/fup', $this->api($c))->assertOk()
            ->assertJsonPath('enabled', true)->assertJsonPath('has_fup', false)->assertJsonPath('topups', []);
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.fup', false);

        Setting::set('fup_enabled', '0');
        $this->getJson('/api/pelanggan/fup', $this->api($c))->assertOk()->assertExactJson(['success' => true, 'enabled' => false]);
        $this->postJson('/api/pelanggan/fup/topup', ['topup_id' => 1], $this->api($c))->assertNotFound()->assertJsonPath('success', false);
    }

    public function test_api_wajib_token(): void
    {
        $this->getJson('/api/pelanggan/fup')->assertUnauthorized();
        $this->postJson('/api/pelanggan/fup/topup', ['topup_id' => 1])->assertUnauthorized();
    }

    public function test_periode_mengikuti_tanggal_tagihan(): void
    {
        $c = new Customer(['billing_date' => 20]);
        [$s, $e] = Fup::period($c, Carbon::parse('2026-11-15 10:00:00'));
        $this->assertSame('2026-10-20', $s->toDateString());
        $this->assertSame('2026-11-20', $e->toDateString());
        [$s] = Fup::period($c, Carbon::parse('2026-11-20 00:00:00'));
        $this->assertSame('2026-11-20', $s->toDateString());
    }
}

/** Jaringan tiruan: mencatat apply/revert (tanpa MikroTik/RADIUS). */
class FakeFupNetwork extends FupNetwork
{
    public array $applied = [];
    public array $reverted = [];
    public bool $still = true;
    public bool $revertedWhileIsolir = false;

    public function mode(Customer $c): string
    {
        return 'radius';
    }

    public function apply(Customer $c, string $kind, string $rate): array
    {
        $this->applied[] = [$c->id, $kind, $rate];
        return self::ok('radius', 'PAKET-20M' . self::suffix($kind, (int) $c->package_id), 'ok');
    }

    public function revert(Customer $c, string $mode, ?string $target): array
    {
        $this->reverted[] = [$c->id, $mode, $target];
        if (\App\Support\Features\BoostNetwork::isIsolir($c)) $this->revertedWhileIsolir = true;
        return self::ok($mode, $target, 'ok');
    }

    public function stillApplied(Customer $c, string $mode, ?string $target): ?bool
    {
        return $this->still;
    }
}

/** Sumber radacct tiruan: rows[username] = [[id, bytes, started_at]]. */
class FakeFupUsageSource implements FupUsageSource
{
    public array $rows = [];
    public bool $down = false;

    public function available(): bool
    {
        return true;
    }

    public function sessions(array $usernames, CarbonInterface $since): ?array
    {
        if ($this->down) return null;
        $out = [];
        foreach ($usernames as $u) {
            $k = mb_strtolower((string) $u);
            if (isset($this->rows[$k])) $out[$k] = $this->rows[$k];
        }
        return $out;
    }
}
