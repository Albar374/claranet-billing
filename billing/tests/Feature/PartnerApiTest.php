<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Features\PartnerApi\ApiKey;
use App\Support\Features\PartnerApi\PartnerApi;
use App\Support\Features\PartnerApi\PartnerEventObserver;
use App\Support\Features\PartnerApi\UrlGuard;
use App\Support\Features\PartnerApi\Webhook;
use App\Support\Features\PartnerApi\WebhookDelivery;
use App\Support\Features\PartnerApi\Webhooks;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * WEBHOOK & API KEY MITRA: autentikasi Bearer (hash, nonaktif, kedaluwarsa, allowlist IP), scope + field nominal,
 * tanpa data rahasia, batas permintaan per kunci, isolasi perusahaan (kunci di B hanya melihat B), buat tiket,
 * log permintaan + retensi, webhook (antre via observer, tanda tangan HMAC, retry backoff → gagal, SSRF), event
 * isolir/lepas isolir, saklar mati, halaman admin (kunci tampil sekali, kirim tes), dokumentasi publik.
 */
class PartnerApiTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const HOOK_URL = 'https://93.184.216.34/hook';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_12_06_130000_create_partner_api_tables.php');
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
        PartnerApi::flush();
        UrlGuard::$resolver = null;
        if (!PartnerApi::ready(self::CONN)) $this->markTestSkipped('Migration Integrasi Mitra belum dijalankan.');
        $this->withoutVite();
        foreach ([
            'partner_api_enabled' => '1', 'partner_api_rate_limit' => '60', 'partner_api_log_days' => '30',
            'partner_webhook_max_attempts' => '3', 'partner_webhook_timeout' => '5', 'partner_webhook_allow_private' => '0',
            'partner_webhook_log_days' => '30', 'whatsapp_enabled' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        foreach (['mysql', 'mysql_b'] as $c) {
            DB::connection($c)->table('partner_webhook_deliveries')->delete();
            DB::connection($c)->table('partner_webhooks')->delete();
            DB::connection($c)->table('partner_api_logs')->delete();
            DB::connection($c)->table('partner_api_keys')->delete();
        }
        Webhooks::flushCache();
    }

    protected function tearDown(): void
    {
        UrlGuard::$resolver = null;
        Webhooks::flushCache();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function key(array $scopes, array $attrs = [], string $conn = self::CONN): array
    {
        return PartnerApi::createKey(array_merge(['name' => 'Mitra Uji', 'scopes' => $scopes], $attrs), $conn);
    }

    private function auth(string $plain): array
    {
        return ['Authorization' => 'Bearer ' . $plain, 'Accept' => 'application/json'];
    }

    private function customer(string $conn = self::CONN, array $attrs = []): Customer
    {
        return Customer::on($conn)->findOrFail($this->insertCustomer($conn, $attrs));
    }

    private function invoice(Customer $c, array $attrs = []): Invoice
    {
        $conn = $c->getConnectionName();
        $id = $this->insertInvoice($conn, $c->id, array_merge([
            'invoice_number' => 'INV-PA-' . random_int(10000000, 99999999),
            // unik per (customer_id, period_start)
            'period_start'   => now()->startOfMonth()->subMonths(random_int(0, 200))->toDateString(),
        ], $attrs));
        return Invoice::on($conn)->findOrFail($id);
    }

    private function webhook(array $events, array $attrs = [], string $conn = self::CONN): Webhook
    {
        $h = new Webhook();
        $h->setConnection($conn);
        $h->fill(array_merge(['name' => 'Hook Uji', 'url' => self::HOOK_URL, 'secret' => 'whsec_uji_rahasia', 'events' => $events, 'is_active' => true], $attrs));
        $h->save();
        Webhooks::flushCache();
        return $h;
    }

    private function deliveries(string $conn = self::CONN)
    {
        return WebhookDelivery::on($conn)->orderBy('id')->get();
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Mitra', 'email' => 'pa_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    // ── Autentikasi ──────────────────────────────────────────────────────────

    public function test_fitur_mati_api_503(): void
    {
        [, $plain] = $this->key(['customers.read']);
        Setting::set('partner_api_enabled', '0');
        $this->getJson('/api/partner/v1/customers', $this->auth($plain))->assertStatus(503);
    }

    public function test_tanpa_kunci_atau_kunci_salah_401_dan_hanya_hash_disimpan(): void
    {
        [$key, $plain] = $this->key(['customers.read']);
        $this->assertStringStartsWith('mk_', $plain);
        $this->assertSame(hash('sha256', $plain), DB::connection(self::CONN)->table('partner_api_keys')->where('id', $key->id)->value('key_hash'));
        $this->assertSame(0, DB::connection(self::CONN)->table('partner_api_keys')->where('key_hash', $plain)->count());

        $this->getJson('/api/partner/v1/customers')->assertStatus(401);
        $this->getJson('/api/partner/v1/customers', $this->auth('mk_salah_' . str_repeat('x', 30)))->assertStatus(401);
        $this->getJson('/api/partner/v1/customers', $this->auth($plain))->assertOk();
    }

    public function test_kunci_nonaktif_kedaluwarsa_dan_allowlist_ip(): void
    {
        [, $off] = $this->key(['customers.read'], ['is_active' => false]);
        $this->getJson('/api/partner/v1/customers', $this->auth($off))->assertStatus(401);

        [, $old] = $this->key(['customers.read'], ['expires_at' => now()->subDay()]);
        $this->getJson('/api/partner/v1/customers', $this->auth($old))->assertStatus(401);

        [, $ipBad] = $this->key(['customers.read'], ['ip_allowlist' => "10.9.9.9\n198.51.100.0/24"]);
        $this->getJson('/api/partner/v1/customers', $this->auth($ipBad))->assertStatus(403);

        [, $ipOk] = $this->key(['customers.read'], ['ip_allowlist' => '127.0.0.0/8']);
        $this->getJson('/api/partner/v1/customers', $this->auth($ipOk))->assertOk();
    }

    public function test_batas_permintaan_per_kunci(): void
    {
        [, $plain] = $this->key(['customers.read'], ['rate_limit' => 2]);
        $this->getJson('/api/partner/v1/customers', $this->auth($plain))->assertOk()->assertHeader('X-RateLimit-Limit', '2');
        $this->getJson('/api/partner/v1/customers', $this->auth($plain))->assertOk();
        $this->getJson('/api/partner/v1/customers', $this->auth($plain))->assertStatus(429)->assertHeader('Retry-After');

        // Kunci lain tidak terpengaruh.
        [, $other] = $this->key(['customers.read'], ['rate_limit' => 2]);
        $this->getJson('/api/partner/v1/customers', $this->auth($other))->assertOk();
    }

    // ── Data & scope ─────────────────────────────────────────────────────────

    public function test_pelanggan_tanpa_data_rahasia_dan_log_dicatat(): void
    {
        $code = 'PA' . random_int(1000000, 9999999);
        $c = $this->customer(self::CONN, [
            'customer_id' => $code, 'name' => 'Budi Mitra', 'pppoe_username' => 'budi_pa', 'pppoe_password' => 'RahasiaPPP123',
            'service_status' => 'isolir',
        ]);
        [$key, $plain] = $this->key(['customers.read']);

        $res = $this->getJson('/api/partner/v1/customers?search=' . $code, $this->auth($plain))->assertOk();
        $res->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $c->id)
            ->assertJsonPath('data.0.customer_code', $code)
            ->assertJsonPath('data.0.isolated', true);
        $this->assertStringNotContainsString('RahasiaPPP123', $res->getContent());
        $this->assertStringNotContainsString('pppoe', $res->getContent());
        $this->assertStringNotContainsString('portal_password', $res->getContent());

        $this->getJson('/api/partner/v1/customers/' . $c->id, $this->auth($plain))->assertOk()->assertJsonPath('data.name', 'Budi Mitra');
        $this->getJson('/api/partner/v1/customers/999999999', $this->auth($plain))->assertStatus(404);

        $log = DB::connection(self::CONN)->table('partner_api_logs')->where('key_id', $key->id)->orderBy('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('GET', $log->method);
        $this->assertSame('/api/partner/v1/customers', $log->path);
        $this->assertSame(200, (int) $log->status);
        $this->assertNotNull(ApiKey::on(self::CONN)->find($key->id)->last_used_at);
    }

    public function test_scope_wajib_dan_nominal_hanya_dengan_scope(): void
    {
        $c = $this->customer();
        $inv = $this->invoice($c, ['total_amount' => 175000]);

        [, $onlyCust] = $this->key(['customers.read']);
        $this->getJson('/api/partner/v1/invoices', $this->auth($onlyCust))->assertStatus(403);
        $this->getJson('/api/partner/v1/payments', $this->auth($onlyCust))->assertStatus(403);
        $this->getJson('/api/partner/v1/tickets', $this->auth($onlyCust))->assertStatus(403);

        [, $noNominal] = $this->key(['invoices.read']);
        $data = $this->getJson('/api/partner/v1/invoices/' . $inv->id, $this->auth($noNominal))->assertOk()->json('data');
        $this->assertSame($inv->invoice_number, $data['invoice_number']);
        $this->assertArrayNotHasKey('total_amount', $data);
        $this->assertArrayNotHasKey('public_token', $data);

        [, $nominal] = $this->key(['invoices.read', 'nominal.read']);
        $data = $this->getJson('/api/partner/v1/invoices/' . $inv->id, $this->auth($nominal))->assertOk()->json('data');
        $this->assertEquals(175000, $data['total_amount']);

        $list = $this->getJson('/api/partner/v1/invoices?customer_id=' . $c->id . '&per_page=5', $this->auth($nominal))->assertOk();
        $list->assertJsonPath('meta.per_page', 5)->assertJsonPath('meta.total', 1);
        $this->getJson('/api/partner/v1/invoices?per_page=500', $this->auth($nominal))->assertStatus(422);
    }

    public function test_kunci_perusahaan_b_hanya_melihat_data_b(): void
    {
        $codeA = 'PAA' . random_int(1000000, 9999999);
        $codeB = 'PAB' . random_int(1000000, 9999999);
        $this->customer('mysql', ['customer_id' => $codeA]);
        $this->customer('mysql_b', ['customer_id' => $codeB]);
        [, $plainB] = $this->key(['customers.read'], [], 'mysql_b');

        $this->getJson('/api/partner/v1/customers?search=' . $codeB, $this->auth($plainB))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/partner/v1/customers?search=' . $codeA, $this->auth($plainB))->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertSame('mysql', DB::getDefaultConnection(), 'Koneksi default dikembalikan setelah permintaan.');
        $this->assertSame(2, DB::connection('mysql_b')->table('partner_api_logs')->count());
        $this->assertSame(0, DB::connection('mysql')->table('partner_api_logs')->count());
    }

    public function test_buat_tiket_via_api(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $code = 'PAT' . random_int(1000000, 9999999);
        $c = $this->customer(self::CONN, ['customer_id' => $code]);

        [, $readOnly] = $this->key(['tickets.read']);
        $this->postJson('/api/partner/v1/tickets', ['customer_code' => $code, 'title' => 'Mati'], $this->auth($readOnly))->assertStatus(403);

        [, $plain] = $this->key(['tickets.read', 'tickets.create'], ['name' => 'CRM Uji']);
        $this->postJson('/api/partner/v1/tickets', ['customer_code' => $code], $this->auth($plain))->assertStatus(422);
        $this->postJson('/api/partner/v1/tickets', ['customer_code' => 'TIDAKADA-' . $code, 'title' => 'X'], $this->auth($plain))->assertStatus(404);

        $res = $this->postJson('/api/partner/v1/tickets', [
            'customer_code' => $code, 'title' => 'Internet mati dari mitra', 'description' => 'LOS merah', 'priority' => 'high',
        ], $this->auth($plain))->assertStatus(201);
        $t = Ticket::on(self::CONN)->findOrFail($res->json('data.id'));
        $this->assertSame((int) $c->id, (int) $t->customer_id);
        $this->assertSame('gangguan', $t->type);
        $this->assertSame('open', $t->status);
        $this->assertStringContainsString('API mitra: CRM Uji', (string) $t->description);

        $this->getJson('/api/partner/v1/tickets/' . $t->id, $this->auth($plain))->assertOk()->assertJsonPath('data.title', 'Internet mati dari mitra');
    }

    // ── Webhook ──────────────────────────────────────────────────────────────

    public function test_invoice_lunas_diantre_lalu_dikirim_dengan_tanda_tangan_hmac(): void
    {
        Http::preventStrayRequests();
        Http::fake(['93.184.216.34/*' => Http::response('ok', 200)]);
        $this->webhook(['invoice.paid']);
        $inv = $this->invoice($this->customer(), ['total_amount' => 200000]);

        $inv->update(['status' => 'paid', 'paid_amount' => 200000, 'paid_at' => now()]);
        $rows = $this->deliveries();
        $this->assertCount(1, $rows);
        $this->assertSame('invoice.paid', $rows[0]->event);
        $this->assertSame('pending', $rows[0]->status);

        // Update lain tanpa perubahan status → tidak diantre lagi.
        $inv->update(['notes' => 'catatan']);
        $this->assertCount(1, $this->deliveries());

        Artisan::call('partner:webhooks-dispatch');

        Http::assertSent(function (HttpRequest $req) use ($inv) {
            if ($req->url() !== self::HOOK_URL) return false;
            parse_str(str_replace(',', '&', $req->header('X-Partner-Signature')[0] ?? ''), $sig);
            $expected = hash_hmac('sha256', ($sig['t'] ?? '') . '.' . $req->body(), 'whsec_uji_rahasia');
            $body = json_decode($req->body(), true);
            return hash_equals($expected, (string) ($sig['v1'] ?? ''))
                && ($req->header('X-Partner-Event')[0] ?? '') === 'invoice.paid'
                && $body['event'] === 'invoice.paid'
                && $body['company'] === 'a'
                && (int) $body['data']['invoice']['id'] === (int) $inv->id
                && (float) $body['data']['invoice']['total_amount'] === 200000.0;
        });
        $d = $this->deliveries()->first();
        $this->assertSame('sent', $d->status);
        $this->assertSame(1, $d->attempts);
        $this->assertSame(200, $d->response_status);
    }

    public function test_gagal_dijadwalkan_ulang_dengan_backoff_lalu_gagal_permanen(): void
    {
        Http::preventStrayRequests();
        Http::fake(['93.184.216.34/*' => Http::response('error', 500)]);
        Setting::set('partner_webhook_max_attempts', '2');
        $this->webhook(['invoice.created']);
        $this->assertSame(1, Webhooks::emit('invoice.created', ['invoice' => ['id' => 1]], self::CONN));

        Artisan::call('partner:webhooks-dispatch');
        $d = $this->deliveries()->first();
        $this->assertSame('pending', $d->status);
        $this->assertSame(1, $d->attempts);
        $this->assertTrue($d->next_attempt_at->gt(now()->addSeconds(30)), 'Percobaan berikut ditunda (backoff).');

        // Belum jatuh tempo → tidak dikirim lagi.
        Artisan::call('partner:webhooks-dispatch');
        $this->assertSame(1, $this->deliveries()->first()->attempts);

        WebhookDelivery::on(self::CONN)->whereKey($d->id)->update(['next_attempt_at' => now()->subMinute()]);
        Artisan::call('partner:webhooks-dispatch');
        $d = $this->deliveries()->first();
        $this->assertSame('failed', $d->status);
        $this->assertSame(2, $d->attempts);
        $this->assertSame(2, (int) Webhook::on(self::CONN)->first()->failure_count);
        Http::assertSentCount(2);
    }

    public function test_ssrf_url_privat_diblokir_kecuali_diizinkan(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->webhook(['invoice.created'], ['url' => 'http://127.0.0.1/hook']);
        $this->webhook(['invoice.created'], ['url' => 'http://192.168.10.5:8080/x', 'name' => 'Hook LAN']);
        Webhooks::emit('invoice.created', ['invoice' => ['id' => 1]], self::CONN);

        Artisan::call('partner:webhooks-dispatch');
        foreach ($this->deliveries() as $d) {
            $this->assertSame('failed', $d->status);
            $this->assertStringContainsString('SSRF', (string) $d->error);
        }
        Http::assertNothingSent();

        $this->assertFalse(UrlGuard::isPublicIp('10.0.0.1'));
        $this->assertFalse(UrlGuard::isPublicIp('100.64.3.4'));
        $this->assertFalse(UrlGuard::isPublicIp('169.254.169.254'));
        $this->assertFalse(UrlGuard::isPublicIp('::1'));
        $this->assertFalse(UrlGuard::isPublicIp('::ffff:127.0.0.1'));
        $this->assertTrue(UrlGuard::isPublicIp('93.184.216.34'));
        $this->assertNotNull(UrlGuard::formatError('ftp://contoh.id/x'));
        $this->assertNotNull(UrlGuard::formatError('https://user:pass@contoh.id/x'));

        // Nama host yang di-resolve ke IP privat juga diblokir.
        UrlGuard::$resolver = fn (string $host) => ['10.1.2.3'];
        $this->assertFalse(UrlGuard::check('https://internal.contoh.id/hook')['ok']);
        UrlGuard::$resolver = fn (string $host) => ['93.184.216.34'];
        $this->assertTrue(UrlGuard::check('https://mitra.contoh.id/hook')['ok']);

        Setting::set('partner_webhook_allow_private', '1');
        $this->assertTrue(UrlGuard::check('http://192.168.10.5:8080/x')['ok']);
    }

    public function test_event_isolir_dan_lepas_isolir_pelanggan(): void
    {
        $this->webhook(['customer.isolated', 'customer.reactivated']);
        $c = $this->customer(self::CONN, ['service_status' => 'aktif']);

        $c->update(['service_status' => 'isolir']);
        $c->update(['notes' => 'tidak memicu event']);
        $c->update(['service_status' => 'aktif']);

        $events = $this->deliveries()->pluck('event')->all();
        $this->assertSame(['customer.isolated', 'customer.reactivated'], $events);
        $payload = json_decode($this->deliveries()->first()->payload, true);
        $this->assertSame((int) $c->id, (int) $payload['data']['customer']['id']);
        $this->assertTrue($payload['data']['customer']['isolated']);
        $this->assertArrayNotHasKey('pppoe_password', $payload['data']['customer']);
    }

    public function test_event_pelanggan_baru_dan_tiket_lewat_observer(): void
    {
        $this->webhook(['customer.created', 'ticket.created', 'ticket.resolved']);
        $obs = new PartnerEventObserver();
        $obs->created($this->customer());
        $this->assertSame(['customer.created'], $this->deliveries()->pluck('event')->all());

        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $t = Ticket::on(self::CONN)->create([
            'ticket_number' => 'TKT-PA-' . random_int(100000, 999999), 'type' => 'gangguan',
            'title' => 'Uji webhook tiket', 'priority' => 'medium', 'status' => 'open',
        ]);
        $t->update(['status' => 'in_progress']);
        $t->update(['status' => 'resolved', 'resolved_at' => now()]);
        $t->update(['status' => 'closed', 'closed_at' => now()]);
        $this->assertSame(['customer.created', 'ticket.created', 'ticket.resolved'], $this->deliveries()->pluck('event')->all());
    }

    public function test_saklar_mati_tidak_mengantre_dan_dispatcher_berhenti(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->webhook(['invoice.paid', 'invoice.created']);
        Setting::set('partner_api_enabled', '0');

        $inv = $this->invoice($this->customer(), ['total_amount' => 100000]);
        $inv->update(['status' => 'paid', 'paid_amount' => 100000]);
        $this->assertSame(0, Webhooks::emit('invoice.created', ['x' => 1], self::CONN));
        $this->assertCount(0, $this->deliveries());

        // Antrian lama tidak dikirim saat mati.
        Setting::set('partner_api_enabled', '1');
        Webhooks::emit('invoice.created', ['x' => 1], self::CONN);
        Setting::set('partner_api_enabled', '0');
        Artisan::call('partner:webhooks-dispatch');
        Http::assertNothingSent();
        $this->assertSame('pending', $this->deliveries()->first()->status);
    }

    public function test_webhook_nonaktif_tidak_menerima_event(): void
    {
        $this->webhook(['invoice.created'], ['is_active' => false]);
        $this->webhook(['invoice.paid']);
        $this->assertSame(0, Webhooks::emit('invoice.created', ['x' => 1], self::CONN));
    }

    // ── Admin & dokumentasi ──────────────────────────────────────────────────

    public function test_halaman_admin_buat_kunci_tampil_sekali_dan_kirim_tes(): void
    {
        $this->actingAs($this->admin());
        foreach (['keys', 'webhooks', 'deliveries', 'logs', 'settings'] as $tab) {
            $this->get(route('partner-api.index', ['tab' => $tab]))->assertOk()->assertSee('Integrasi Mitra');
        }
        $this->get(route('partner-api.docs'))->assertOk()->assertSee('X-Partner-Signature');

        $this->post(route('partner-api.keys.store'), [
            'name' => 'Akuntansi Uji', 'scopes' => ['customers.read', 'invoices.read'], 'rate_limit' => 30,
            'ip_allowlist' => "203.0.113.7\nbukan-ip\n198.51.100.0/24",
        ])->assertRedirect()->assertSessionHas('partner_new_key');
        $new = session('partner_new_key');
        $this->assertIsArray($new);
        $k = ApiKey::on(self::CONN)->where('name', 'Akuntansi Uji')->firstOrFail();
        $this->assertSame(hash('sha256', $new['key']), DB::connection(self::CONN)->table('partner_api_keys')->where('id', $k->id)->value('key_hash'));
        $this->assertSame(['customers.read', 'invoices.read'], $k->scopes);
        $this->assertSame("203.0.113.7\n198.51.100.0/24", $k->ip_allowlist);

        // Ganti kunci → kunci lama tidak berlaku.
        $this->post(route('partner-api.keys.rotate.update', $k->id))->assertRedirect();
        $this->assertNotSame(hash('sha256', $new['key']), DB::connection(self::CONN)->table('partner_api_keys')->where('id', $k->id)->value('key_hash'));

        // Webhook + kirim tes.
        Http::preventStrayRequests();
        Http::fake(['93.184.216.34/*' => Http::response('pong', 200)]);
        $this->post(route('partner-api.webhooks.store'), ['name' => 'CRM', 'url' => self::HOOK_URL, 'events' => ['invoice.paid']])
            ->assertRedirect()->assertSessionHas('partner_new_secret');
        $hook = Webhook::on(self::CONN)->where('name', 'CRM')->firstOrFail();
        $this->post(route('partner-api.webhooks.test.store', $hook->id))->assertRedirect()->assertSessionHas('success');
        $ping = WebhookDelivery::on(self::CONN)->where('event', 'ping')->firstOrFail();
        $this->assertSame('sent', $ping->status);
        $this->get(route('partner-api.deliveries.show', $ping->id))->assertOk()->assertSee('ping');

        $this->post(route('partner-api.webhooks.store'), ['name' => 'Salah', 'url' => 'ftp://x.id', 'events' => ['invoice.paid']])
            ->assertSessionHasErrors('url');

        $this->post(route('partner-api.settings.update'), ['partner_api_enabled' => '1', 'partner_api_rate_limit' => 120])->assertRedirect();
        $this->assertSame('120', PartnerApi::setting('partner_api_rate_limit'));
        $this->assertSame('0', PartnerApi::setting('partner_webhook_allow_private'));
    }

    public function test_dokumentasi_publik_hanya_saat_aktif(): void
    {
        Setting::set('partner_api_enabled', '0');
        $this->get('/api-mitra/dokumentasi')->assertNotFound();
        Setting::set('partner_api_enabled', '1');
        $this->get('/api-mitra/dokumentasi')->assertOk()->assertSee('/api/partner/v1', false)->assertSee('HMAC-SHA256');
    }

    public function test_pangkas_log_lama(): void
    {
        [$key] = $this->key(['customers.read']);
        DB::connection(self::CONN)->table('partner_api_logs')->insert([
            ['key_id' => $key->id, 'method' => 'GET', 'path' => '/lama', 'status' => 200, 'duration_ms' => 1, 'ip' => '1.1.1.1', 'created_at' => now()->subDays(40)],
            ['key_id' => $key->id, 'method' => 'GET', 'path' => '/baru', 'status' => 200, 'duration_ms' => 1, 'ip' => '1.1.1.1', 'created_at' => now()],
        ]);
        $h = $this->webhook(['invoice.created']);
        DB::connection(self::CONN)->table('partner_webhook_deliveries')->insert([
            'webhook_id' => $h->id, 'event' => 'invoice.created', 'event_id' => 'x', 'payload' => '{}', 'status' => 'sent',
            'attempts' => 1, 'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40),
        ]);
        Artisan::call('partner:api-prune');
        $this->assertSame(['/baru'], DB::connection(self::CONN)->table('partner_api_logs')->pluck('path')->all());
        $this->assertSame(0, DB::connection(self::CONN)->table('partner_webhook_deliveries')->count());
    }
}
