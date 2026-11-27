<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\WaBroadcast;
use App\Models\WaBroadcastItem;
use App\Models\WhatsappGateway;
use App\Support\Features\WaSafe\WaSafe;
use App\Support\Features\WaSafe\WaSafeBroadcast;
use App\Support\Features\WaSafe\WaSafeText;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Mode Aman Broadcast WA: antrian broadcast massal (jeda acak, gate balasan per batch,
 * kuota harian), teks acak, pelacakan balasan, bypass gateway resmi, tombol satu klik.
 */
class WaSafeBroadcastTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_11_27_100000_create_wa_broadcasts_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        WaSafe::flushCache();
        WaSafeBroadcast::$sleepEnabled = false;
        config(['services.wa_gateway.url' => 'http://wa.test', 'services.wa_gateway.key' => 'kunci-tes']);
        Http::fake([
            'wa.test/api/send'     => Http::response(['success' => true], 200),
            'wa.test/api/contacts' => Http::response(['success' => true, 'saved' => 1, 'supported' => true], 200),
            '*'                    => Http::response([], 200),
        ]);
        Setting::set('wa_safe_enabled', '0');
        $this->gateway('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        WaSafeBroadcast::$sleepEnabled = true;
        parent::tearDown();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function gateway(string $provider): WhatsappGateway
    {
        WhatsappGateway::query()->update(['is_default' => false]);
        return WhatsappGateway::create([
            'name' => 'GW ' . $provider, 'provider' => $provider, 'api_url' => 'http://wa.test', 'api_key' => 'x',
            'is_active' => true, 'is_default' => true,
        ]);
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin WA', 'email' => 'wasafe_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function phone(): string
    {
        return '0812' . random_int(10000000, 99999999);
    }

    /** Broadcast antrian berisi $n penerima di koneksi mysql. */
    private function queued(int $n, string $message = 'Halo {nama}'): WaBroadcast
    {
        $rec = [];
        for ($i = 0; $i < $n; $i++) $rec[] = ['phone' => $this->phone(), 'name' => 'Pel ' . $i];
        return WaSafeBroadcast::queue('whatsapp_broadcast', 'Tes', $message, $rec, null, '', 'mysql');
    }

    private function sendRequests(): int
    {
        return Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/send'))->count();
    }

    private function sentOf(WaBroadcast $b): int
    {
        return WaBroadcastItem::on('mysql')->where('broadcast_id', $b->id)->where('status', 'sent')->count();
    }

    private function run_(): void
    {
        Artisan::call('wa:broadcast-run');
    }

    private function fastSettings(array $extra = []): void
    {
        WaSafe::enable();
        WaSafe::saveDetail(array_merge(['wa_safe_delay_min' => '0', 'wa_safe_delay_max' => '0'], $extra));
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_mode_mati_broadcast_langsung_terkirim(): void
    {
        $p1 = $this->phone(); $p2 = $this->phone();
        $this->insertCustomer('mysql', ['name' => 'A', 'whatsapp' => $p1, 'status' => 'active']);
        $this->insertCustomer('mysql', ['name' => 'B', 'whatsapp' => $p2, 'status' => 'active']);

        $this->actingAs($this->admin());
        $this->post(route('whatsapp.broadcast'), ['message' => 'Info gangguan', 'target' => 'active'])->assertRedirect();

        $this->assertGreaterThanOrEqual(2, $this->sendRequests());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/send') && $r['message'] === 'Info gangguan');
        $this->assertSame(0, WaBroadcast::on('mysql')->count());
    }

    public function test_mode_aktif_broadcast_masuk_antrian_tanpa_kirim(): void
    {
        WaSafe::enable();
        $this->insertCustomer('mysql', ['name' => 'Budi', 'whatsapp' => $this->phone(), 'status' => 'active']);
        $this->insertCustomer('mysql', ['name' => 'Sari', 'whatsapp' => $this->phone(), 'status' => 'active']);

        $this->actingAs($this->admin());
        $this->post(route('whatsapp.broadcast'), ['message' => '{Halo|Hai} {nama}, info gangguan', 'target' => 'active'])
            ->assertRedirect()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Broadcast masuk antrian Mode Aman') && str_contains($m, 'Antrian Broadcast'))
            ->assertSessionHas('wa_safe_link', route('whatsapp.safe.queue'));

        $this->assertSame(0, $this->sendRequests());
        $b = WaBroadcast::on('mysql')->latest('id')->firstOrFail();
        $this->assertSame('queued', $b->status);
        $this->assertGreaterThanOrEqual(2, $b->total);
        $item = WaBroadcastItem::on('mysql')->where('broadcast_id', $b->id)->where('name', 'Budi')->firstOrFail();
        $this->assertMatchesRegularExpression('/^(Halo|Hai) Budi, info gangguan/u', $item->message);
        $this->assertStringContainsString(WaSafe::DEFAULT_CTA, $item->message);
        $this->assertStringStartsWith('62', $item->phone);

        $this->withoutVite();
        $this->get(route('whatsapp.safe.queue'))->assertOk()->assertSee('Antrian Broadcast')->assertSee('Broadcast WA');
        $this->get(route('whatsapp.safe.show', $b->id))->assertOk()->assertSee('Budi');
    }

    public function test_runner_patuhi_jeda_acak(): void
    {
        WaSafe::enable(); // jeda 20–60 detik
        $t0 = Carbon::parse('2026-11-27 10:00:00');
        Carbon::setTestNow($t0);
        $b = $this->queued(3);

        $this->run_();
        $this->assertSame(1, $this->sentOf($b));
        $b->refresh();
        $this->assertTrue($b->next_send_at->between($t0->copy()->addSeconds(20), $t0->copy()->addSeconds(60)));

        $this->run_();                                  // masih dalam jeda
        $this->assertSame(1, $this->sentOf($b));

        Carbon::setTestNow($t0->copy()->addSeconds(61));
        $this->run_();
        $this->assertSame(2, $this->sentOf($b));
        $this->assertSame(2, $this->sendRequests());
    }

    public function test_gate_balasan_per_batch(): void
    {
        $this->fastSettings();
        Carbon::setTestNow('2026-11-27 09:00:00');
        $b = $this->queued(15);

        $this->run_();
        $this->assertSame(10, $this->sentOf($b));

        $phones = WaBroadcastItem::on('mysql')->where('broadcast_id', $b->id)->where('status', 'sent')->orderBy('id')->pluck('phone');
        foreach ($phones->take(5) as $p) $this->assertTrue(WaSafeBroadcast::markReply($p));

        $this->run_();
        $this->assertSame(10, $this->sentOf($b), '5 balasan < 6 → belum lanjut');
        $this->assertStringContainsString('Menunggu balasan batch 1 (5/6)', WaSafeBroadcast::stateText($b->fresh()));
        $this->assertStringContainsString('lanjut otomatis pukul 12:00', WaSafeBroadcast::stateText($b->fresh()));

        WaSafeBroadcast::markReply($phones[5]);
        $this->run_();
        $this->assertSame(15, $this->sentOf($b));
        $this->assertSame(6, (int) $b->fresh()->replied);
        $this->assertSame(5, WaBroadcastItem::on('mysql')->where('broadcast_id', $b->id)->where('batch_no', 2)->count());

        $this->run_();
        $this->assertSame('done', $b->fresh()->status);
    }

    public function test_gate_lanjut_setelah_batas_tunggu(): void
    {
        $this->fastSettings();
        Carbon::setTestNow('2026-11-27 08:00:00');
        $b = $this->queued(12);

        $this->run_();
        $this->assertSame(10, $this->sentOf($b));

        Carbon::setTestNow('2026-11-27 10:59:00');      // < 180 menit
        $this->run_();
        $this->assertSame(10, $this->sentOf($b));

        Carbon::setTestNow('2026-11-27 11:00:01');      // ≥ 180 menit sejak kiriman terakhir batch
        $this->run_();
        $this->assertSame(12, $this->sentOf($b));
    }

    public function test_kuota_harian(): void
    {
        $this->fastSettings();
        Carbon::setTestNow('2026-11-27 13:00:00');
        $old = WaBroadcast::on('mysql')->create(['source' => 'whatsapp_broadcast', 'title' => 'Lama', 'status' => 'done', 'total' => 256, 'sent' => 256]);
        $rows = [];
        for ($i = 0; $i < 256; $i++) {
            $rows[] = ['broadcast_id' => $old->id, 'phone' => '62811' . str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'message' => 'x',
                'status' => 'sent', 'batch_no' => 1, 'sent_at' => now()->subHours(2), 'created_at' => now(), 'updated_at' => now()];
        }
        DB::connection('mysql')->table('wa_broadcast_items')->insert($rows);
        $this->assertSame(256, WaSafeBroadcast::sentToday());

        $b = $this->queued(2);
        $r = WaSafeBroadcast::run();
        $this->assertSame('cap', $r['stop']);
        $this->assertSame(0, $this->sentOf($b));
        $this->assertSame(0, $this->sendRequests());
        $this->assertStringContainsString('Kuota hari ini habis', WaSafeBroadcast::stateText($b->fresh()));

        Carbon::setTestNow('2026-11-28 07:00:00');      // hari berikutnya
        $this->run_();
        $this->assertSame(2, $this->sentOf($b));
    }

    public function test_balasan_lewat_webhook_inbound(): void
    {
        $this->fastSettings();
        $b = $this->queued(1);
        $this->run_();
        $item = WaBroadcastItem::on('mysql')->where('broadcast_id', $b->id)->firstOrFail();
        $this->assertSame('sent', $item->status);

        $local = '0' . substr($item->phone, 2); // format 08… dari gateway pun cocok
        $this->postJson(route('webhook.wa-inbound'), ['from' => $local, 'message' => 'OK', 'wa_id' => 'WASAFE' . uniqid()],
            ['x-api-key' => 'kunci-tes'])->assertOk();

        $this->assertNotNull($item->fresh()->replied_at);
        $this->assertSame(1, (int) $b->fresh()->replied);
        $this->assertFalse(WaSafeBroadcast::markReply($item->phone), 'sudah dibalas → tidak dihitung dua kali');
    }

    public function test_teks_acak_spintax_cta_dan_unik(): void
    {
        $render = WaSafeText::uniqueRenderer('Balas *OK* ya');
        $out = [];
        for ($i = 0; $i < 60; $i++) $out[] = $render('{Halo|{Hai|Hi}} {nama}, {jaringan|layanan} normal.', 'Budi');

        $this->assertCount(60, array_unique($out));
        foreach ($out as $t) {
            $plain = str_replace(WaSafeText::ZW, '', $t);
            $this->assertMatchesRegularExpression('/^(Halo|Hai|Hi) Budi, (jaringan|layanan) normal\.\n\nBalas \*OK\* ya$/u', $plain);
            $this->assertNotSame($plain, $t, 'ada karakter tak terlihat');
            $this->assertStringNotContainsString('|', $t);
        }
        $this->assertSame('Info {link}', WaSafeText::spin('Info {link}'));
        $this->assertSame("Tes\n\nCTA", str_replace(WaSafeText::ZW, '', WaSafeText::render('Tes', null, 'CTA')));
        $this->assertSame('Halo Pelanggan', WaSafeText::base('Halo {nama}', ''));
    }

    public function test_gateway_resmi_qiscus_tidak_diantrekan(): void
    {
        WaSafe::enable();
        $local = WhatsappGateway::where('provider', 'local')->firstOrFail();
        $this->assertTrue(WaSafe::appliesTo($local));

        $local->update(['is_default' => false]);
        $q = $this->gateway('qiscus');
        $this->assertFalse(WaSafe::appliesTo($q));
        $this->assertFalse(WaSafe::appliesTo());        // default sekarang qiscus

        $this->insertCustomer('mysql', ['name' => 'Q', 'whatsapp' => $this->phone(), 'status' => 'active']);
        $this->actingAs($this->admin());
        $this->post(route('whatsapp.broadcast'), ['message' => 'Halo', 'target' => 'active'])->assertRedirect();
        $this->assertSame(0, WaBroadcast::on('mysql')->count());
    }

    public function test_tombol_satu_klik_menulis_semua_default(): void
    {
        Setting::set('wa_safe_daily_cap', '50');
        Setting::set('wa_safe_delay_min', '1');
        Setting::set('wa_safe_reply_cta', '');
        $this->actingAs($this->admin());

        $this->post(route('whatsapp.safe.enable'))->assertRedirect();
        $this->assertTrue(WaSafe::enabled());
        foreach (WaSafe::DEFAULTS as $k => $v) $this->assertSame($v, (string) Setting::get($k), $k);
        $this->assertSame('wa_safe', Setting::where('key', 'wa_safe_daily_cap')->value('group'));
        $cfg = WaSafe::config();
        $this->assertSame([20, 60, 10, 6, 180, 256, true],
            [$cfg['delay_min'], $cfg['delay_max'], $cfg['batch_size'], $cfg['min_replies'], $cfg['reply_timeout_min'], $cfg['daily_cap'], $cfg['save_contact']]);

        $this->post(route('whatsapp.safe.settings'), [
            'wa_safe_delay_min' => 30, 'wa_safe_delay_max' => 90, 'wa_safe_batch_size' => 8, 'wa_safe_min_replies' => 4,
            'wa_safe_reply_timeout_min' => 0, 'wa_safe_daily_cap' => 200, 'wa_safe_reply_cta' => 'Balas ya', 'wa_safe_save_contact' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $cfg = WaSafe::config();
        $this->assertSame([30, 90, 8, 4, 0, 200, 'Balas ya', false],
            [$cfg['delay_min'], $cfg['delay_max'], $cfg['batch_size'], $cfg['min_replies'], $cfg['reply_timeout_min'], $cfg['daily_cap'], $cfg['reply_cta'], $cfg['save_contact']]);

        $this->post(route('whatsapp.safe.disable'))->assertRedirect();
        $this->assertFalse(WaSafe::enabled());
    }

    public function test_jeda_batal_dan_unduh_vcf(): void
    {
        $this->fastSettings();
        $cid = $this->insertCustomer('mysql', ['name' => 'Rina', 'customer_id' => 'PLG-777', 'whatsapp' => '081299990001', 'status' => 'active']);
        $b = WaSafeBroadcast::queue('whatsapp_broadcast', 'Tes', 'Halo', [
            ['customer_id' => $cid, 'phone' => '081299990001', 'name' => 'Rina'],
            ['phone' => $this->phone(), 'name' => 'Dodi'],
        ], null, '', 'mysql');
        $this->actingAs($this->admin());

        $this->post(route('whatsapp.safe.pause', $b->id))->assertRedirect();
        $this->assertSame('paused', $b->fresh()->status);
        $this->run_();
        $this->assertSame(0, $this->sentOf($b));

        $this->get(route('whatsapp.safe.vcf', ['broadcast' => $b->id]))->assertOk()
            ->assertSee('BEGIN:VCARD', false)->assertSee('FN:Rina (PLG-777)', false)->assertSee('TEL;TYPE=CELL:+6281299990001', false);

        $this->post(route('whatsapp.safe.resume', $b->id))->assertRedirect();
        $this->assertSame('running', $b->fresh()->status);
        $this->post(route('whatsapp.safe.cancel', $b->id))->assertRedirect();
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->assertSame(2, WaBroadcastItem::on('mysql')->where('broadcast_id', $b->id)->where('status', 'skipped')->count());
    }
}

