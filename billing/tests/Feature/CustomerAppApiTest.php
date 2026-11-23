<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Support\Features\Promo;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * API aplikasi pelanggan tambahan (CustomerAppApiController): app-config, saldo, kontrak,
 * gangguan, promo, survei. Fokus: wajib token, data terbatas ke pemilik token, saklar fitur,
 * dan aksi tulis lewat token Bearer asli (menangkap bug throttle:N,M → 500 pada Customer).
 */
class CustomerAppApiTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = array_merge(
                glob($app->databasePath('migrations/2026_11_20_230000_create_customer_surveys_table.php')) ?: [],
                glob($app->databasePath('migrations/2026_11_20_240000_create_incident_tables.php')) ?: [],
                glob($app->databasePath('migrations/2026_11_20_260000_create_wallet_tables.php')) ?: [],
                glob($app->databasePath('migrations/2026_11_23_100000_create_contract_tables.php')) ?: [],
            );
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    try { (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
                }
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_11_20_220000_create_promo_tables.php'))->up(); } catch (\Throwable) {}
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('wallet_enabled', '1');
        Setting::set('contract_enabled', '1');
        Setting::set('csat_enabled', '1');
        Setting::set('nps_enabled', '1');
    }

    private function customer(array $attrs = []): Customer
    {
        return Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', $attrs));
    }

    /** Header token Bearer asli (lewat api.company + auth:sanctum + limiter, bukan Sanctum::actingAs). */
    private function api(Customer $c): array
    {
        // Guard Sanctum menyimpan user dari request sebelumnya dalam satu tes; lupakan agar
        // token pelanggan berikutnya benar-benar dipakai (di produksi tiap request proses baru).
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    private function need(string ...$tables): void
    {
        foreach ($tables as $t) {
            if (!Schema::connection('mysql')->hasTable($t)) $this->markTestSkipped("Tabel {$t} belum ada di DB tes.");
        }
    }

    // ── Auth ─────────────────────────────────────────────────────────────────

    public function test_semua_endpoint_wajib_token(): void
    {
        foreach (['app-config', 'saldo', 'kontrak', 'gangguan', 'promo', 'csat/pending'] as $path) {
            $this->getJson("/api/pelanggan/{$path}")->assertUnauthorized();
        }
        $this->postJson('/api/pelanggan/csat/1', ['rating' => 5])->assertUnauthorized();
        $this->postJson('/api/pelanggan/saldo/topup', ['amount' => 50000])->assertUnauthorized();
        $this->postJson('/api/pelanggan/saldo/bayar/1')->assertUnauthorized();
    }

    // ── App config ───────────────────────────────────────────────────────────

    public function test_app_config_bentuk_respons(): void
    {
        $c = $this->customer(['genieacs_device_id' => 'DEV-UJI-1']);
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('features.device_remote', true)
            ->assertJsonPath('company.code', 'a')
            ->assertJsonStructure([
                'success',
                'features' => ['boost', 'upgrade', 'downgrade', 'cuti', 'wallet', 'wallet_topup', 'contract',
                    'promo', 'csat', 'incidents', 'device_remote', 'online_payment'],
                'payment_gateways',
                'signup_url',
                'status_page_url',
                'company' => ['code', 'name', 'logo_url', 'cs_whatsapp', 'cs_phone'],
            ]);

        Setting::set('wallet_enabled', '0');
        $this->getJson('/api/pelanggan/app-config', $this->api($this->customer()))->assertOk()
            ->assertJsonPath('features.wallet', false)
            ->assertJsonPath('features.wallet_topup', false)
            ->assertJsonPath('features.device_remote', false);
    }

    // ── Saldo ────────────────────────────────────────────────────────────────

    public function test_saldo_mati_enabled_false_dan_tulis_404(): void
    {
        Setting::set('wallet_enabled', '0');
        $c = $this->customer();
        $h = $this->api($c);
        $this->getJson('/api/pelanggan/saldo', $h)->assertOk()
            ->assertJson(['success' => true, 'enabled' => false, 'transactions' => [], 'topup' => null]);
        $this->postJson('/api/pelanggan/saldo/topup', ['amount' => 50000], $h)->assertNotFound()->assertJsonPath('enabled', false);
    }

    public function test_saldo_hanya_mutasi_milik_sendiri(): void
    {
        if (!Wallet::ready('mysql')) $this->markTestSkipped('Tabel saldo belum ada.');
        $me = $this->customer();
        $other = $this->customer(['name' => 'Orang Lain']);
        Wallet::credit($me, 20000, 'topup', 'topup saya');
        Wallet::debit($me, 5000, 'payment', 'bayar saya');
        Wallet::credit($other, 99000, 'topup', 'topup orang lain');

        $res = $this->getJson('/api/pelanggan/saldo', $this->api($me))->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('transactions.0.type', 'payment')
            ->assertJsonPath('transactions.0.direction', 'out')
            ->assertJsonPath('transactions.0.label', 'Bayar Tagihan')
            ->assertJsonPath('transactions.1.direction', 'in')
            ->assertJsonStructure(['topup' => ['online', 'min', 'max', 'presets', 'methods', 'instructions', 'pending']]);
        $this->assertEqualsWithDelta(15000, $res->json('balance'), 0.01);
        $this->assertEqualsWithDelta(5000, $res->json('transactions.0.amount'), 0.01);
        $this->assertStringNotContainsString('orang lain', $res->getContent());
    }

    public function test_saldo_bayar_invoice_orang_lain_404(): void
    {
        if (!Wallet::ready('mysql')) $this->markTestSkipped('Tabel saldo belum ada.');
        $me = $this->customer();
        $other = $this->customer();
        $inv = $this->insertInvoice('mysql', $other->id, []);
        Wallet::credit($me, 500000, 'topup', 'uji');

        $this->postJson("/api/pelanggan/saldo/bayar/{$inv}", [], $this->api($me))->assertNotFound()->assertJsonPath('success', false);
        $this->assertEqualsWithDelta(500000, Wallet::balance($me), 0.01);
    }

    // ── Kontrak ──────────────────────────────────────────────────────────────

    private function insertContract(Customer $c, string $status): string
    {
        $token = Str::random(40);
        DB::connection('mysql')->table('customer_contracts')->insert([
            'customer_id' => $c->id, 'number' => 'KTR/UJI/' . random_int(100000, 999999), 'token' => $token,
            'status' => $status, 'signer_name' => $status === 'signed' ? 'Penanda Uji' : null,
            'signed_at' => $status === 'signed' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $token;
    }

    public function test_kontrak_sign_url_dan_pdf_url_sesuai_status(): void
    {
        $this->need('customer_contracts');
        $c = $this->customer();
        $h = $this->api($c);
        $this->getJson('/api/pelanggan/kontrak', $h)->assertOk()->assertJson(['success' => true, 'enabled' => true, 'contract' => null]);

        $sentToken = $this->insertContract($c, 'sent');
        $this->getJson('/api/pelanggan/kontrak', $h)->assertOk()
            ->assertJsonPath('contract.status', 'sent')
            ->assertJsonPath('contract.status_label', 'Menunggu Tanda Tangan')
            ->assertJsonPath('contract.sign_url', route('contract.sign', ['token' => $sentToken]))
            ->assertJsonPath('contract.pdf_url', null);

        DB::connection('mysql')->table('customer_contracts')->where('token', $sentToken)->update(['status' => 'void']);
        $signedToken = $this->insertContract($c, 'signed');
        $this->getJson('/api/pelanggan/kontrak', $h)->assertOk()
            ->assertJsonPath('contract.status', 'signed')
            ->assertJsonPath('contract.sign_url', null)
            ->assertJsonPath('contract.pdf_url', route('contract.pdf', ['token' => $signedToken]));

        // Pelanggan lain tidak melihat kontrak ini.
        $this->getJson('/api/pelanggan/kontrak', $this->api($this->customer()))->assertOk()->assertJsonPath('contract', null);
    }

    // ── Gangguan ─────────────────────────────────────────────────────────────

    private function incident(array $attrs): int
    {
        return DB::connection('mysql')->table('incidents')->insertGetId(array_merge([
            'title' => 'Insiden Uji', 'severity' => 'major', 'status' => 'investigating',
            'is_global' => false, 'is_public' => false, 'started_at' => now()->subHour(),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    public function test_gangguan_terbatas_ke_pelanggan(): void
    {
        $this->need('incidents', 'incident_customers', 'incident_areas', 'incident_updates');
        $me = $this->customer();
        $other = $this->customer();

        $mine    = $this->incident(['title' => 'Uji Kena Saya']);
        $secret  = $this->incident(['title' => 'Uji Rahasia Orang Lain']);
        $global  = $this->incident(['title' => 'Uji Global', 'is_global' => true, 'severity' => 'maintenance']);
        $public  = $this->incident(['title' => 'Uji Publik Area Lain', 'is_public' => true]);
        $done    = $this->incident(['title' => 'Uji Sudah Selesai', 'is_global' => true, 'status' => 'resolved', 'resolved_at' => now()]);
        DB::connection('mysql')->table('incident_customers')->insert([
            ['incident_id' => $mine, 'customer_id' => $me->id],
            ['incident_id' => $secret, 'customer_id' => $other->id],
        ]);
        DB::connection('mysql')->table('incident_updates')->insert([
            'incident_id' => $mine, 'status' => 'investigating', 'message' => 'Tim sedang menuju lokasi.',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $res = $this->getJson('/api/pelanggan/gangguan', $this->api($me))->assertOk()->assertJsonPath('success', true);
        $items = collect($res->json('items'))->keyBy('id');

        $this->assertTrue($items[$mine]['affects_me']);
        $this->assertSame('Tim sedang menuju lokasi.', $items[$mine]['message']);
        $this->assertTrue($items[$global]['affects_me']);
        $this->assertSame('maintenance', $items[$global]['severity']);
        $this->assertFalse($items[$public]['affects_me']);
        $this->assertFalse($items->has($secret));
        $this->assertFalse($items->has($done));
        $this->assertStringNotContainsString('Rahasia', $res->getContent());
    }

    // ── Promo ────────────────────────────────────────────────────────────────

    public function test_promo_mati_enabled_false(): void
    {
        Setting::set('promo_referral_enabled', '0');
        $this->getJson('/api/pelanggan/promo', $this->api($this->customer()))->assertOk()
            ->assertExactJson(['success' => true, 'enabled' => false]);
    }

    public function test_promo_menampilkan_kode_referal(): void
    {
        Promo::resetReady();
        if (!Promo::ready()) $this->markTestSkipped('Tabel promo belum ada.');
        Setting::set('promo_referral_enabled', '1');
        $c = $this->customer(['name' => 'Budi Uji']);
        $res = $this->getJson('/api/pelanggan/promo', $this->api($c))->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('summary.total', 0)
            ->assertJsonStructure(['code', 'share_url', 'share_text', 'reward' => ['type', 'label'], 'referee_benefit', 'pending_credit', 'referrals']);
        $this->assertStringContainsString($res->json('code'), $res->json('share_text'));
    }

    // ── Survei ───────────────────────────────────────────────────────────────

    private function survey(Customer $c, array $attrs = []): int
    {
        return DB::connection('mysql')->table('customer_surveys')->insertGetId(array_merge([
            'kind' => 'csat', 'token' => Str::lower(Str::random(40)), 'customer_id' => $c->id,
            'ticket_type' => 'gangguan', 'name' => $c->name, 'expires_at' => now()->addDays(7),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    public function test_csat_pending_dan_jawab_dengan_token_asli(): void
    {
        $this->need('customer_surveys');
        $me = $this->customer();
        $other = $this->customer();
        $mine    = $this->survey($me);
        $expired = $this->survey($me, ['expires_at' => now()->subDay()]);
        $theirs  = $this->survey($other);
        $h = $this->api($me);

        $ids = collect($this->getJson('/api/pelanggan/csat/pending', $h)->assertOk()
            ->assertJsonPath('enabled', true)->json('items'))->pluck('id')->all();
        $this->assertSame([$mine], $ids);

        // Token Bearer asli + limiter bernama: tidak boleh 500.
        $this->postJson("/api/pelanggan/csat/{$mine}", ['rating' => 4, 'aspect_speed' => 5, 'comment' => 'Mantap'], $h)
            ->assertOk()->assertJsonPath('success', true);
        $row = DB::connection('mysql')->table('customer_surveys')->find($mine);
        $this->assertSame(4, (int) $row->rating);
        $this->assertNotNull($row->responded_at);

        $this->postJson("/api/pelanggan/csat/{$mine}", ['rating' => 1], $h)->assertStatus(422);
        $this->postJson("/api/pelanggan/csat/{$expired}", ['rating' => 5], $h)->assertStatus(422);
        $this->postJson("/api/pelanggan/csat/{$theirs}", ['rating' => 5], $h)->assertNotFound();
        $this->postJson("/api/pelanggan/csat/{$mine}", [], $h)->assertStatus(422); // validasi (sudah dijawab tetap 422)
        $this->assertNull(DB::connection('mysql')->table('customer_surveys')->find($theirs)->responded_at);
        $this->assertSame([], $this->getJson('/api/pelanggan/csat/pending', $h)->assertOk()->json('items'));
    }

    public function test_csat_mati_enabled_false_dan_tulis_404(): void
    {
        $this->need('customer_surveys');
        Setting::set('csat_enabled', '0');
        Setting::set('nps_enabled', '0');
        $c = $this->customer();
        $id = $this->survey($c);
        $h = $this->api($c);
        $this->getJson('/api/pelanggan/csat/pending', $h)->assertOk()->assertJson(['enabled' => false, 'items' => []]);
        $this->postJson("/api/pelanggan/csat/{$id}", ['rating' => 5], $h)->assertNotFound()->assertJsonPath('enabled', false);
    }
}
