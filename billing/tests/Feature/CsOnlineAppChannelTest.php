<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Support\Features\AppChat;
use App\Support\Features\CustomerNotifier;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * CS Online × kanal Aplikasi Pelanggan: inbox menampilkan percakapan app (badge/kanal, info pelanggan,
 * filter kanal), balasan agen pada percakapan app lewat AppChat::agentReply (TANPA gateway WA),
 * ambil alih / serahkan ke MyAssistant, halaman pengaturan "Chat Aplikasi & MyAssistant"
 * (simpan, API key rahasia tidak bocor ke HTML, tes koneksi dengan Http::fake).
 */
class CsOnlineAppChannelTest extends IntegrasiTestCase
{
    private const MA_KEY = 'ma_key_rahasia_123';
    private static bool $tablesReady = false;

    /** Status HTTP yang dibalas MyAssistant tiruan untuk GET /api/v1/status. */
    private int $maStatus = 200;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                $app->databasePath('migrations/2026_11_24_110000_add_target_to_customer_notifications.php'),
                $app->databasePath('migrations/2026_11_25_100000_add_channel_to_whatsapp_conversations.php'),
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    if (!is_file($f)) continue;
                    try { (require $f)->up(); } catch (\Throwable) {}
                }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        if (class_exists(AppChat::class)) AppChat::flushCache();
        if (class_exists(CustomerNotifier::class) && method_exists(CustomerNotifier::class, 'flushCache')) CustomerNotifier::flushCache();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(AppChat::class) || !AppChat::ready()) {
            $this->markTestSkipped('AppChat / kolom channel whatsapp_conversations belum tersedia.');
        }
        $this->withoutVite();

        config(['services.wa_gateway.url' => 'http://wa-gw.test', 'services.wa_gateway.key' => 'gw']);
        Setting::set('wa_gateway_url', 'http://wa-gw.test');
        Setting::set('cs_wa_session', '');
        Setting::set('cs_ai_enabled', '0');
        Setting::set('cs_app_chat_enabled', '1');
        Setting::set('cs_app_ai_engine', 'myassistant');
        Setting::set('cs_app_greeting', '');
        Setting::set('cs_app_assistant_name', '');
        Setting::set('myassistant_base_url', 'http://ma.test');
        Setting::setSecret('myassistant_api_key', self::MA_KEY);
        Setting::set('customer_notif_enabled', '1');

        $this->maStatus = 200;
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'ma.test/api/v1/status')) {
                return Http::response(['ok' => $this->maStatus < 400], $this->maStatus);
            }
            if (str_contains($url, 'ma.test')) {
                return Http::response(['accepted' => true, 'chat_id' => 1], 202);
            }
            return Http::response(['sessions' => []], 200);
        });
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin CS Uji', 'email' => 'cs_app_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function customer(): Customer
    {
        $id = $this->insertCustomer('mysql', [
            'name' => 'Budi Aplikasi', 'whatsapp' => '0812' . random_int(10000000, 99999999),
        ]);
        return Customer::on('mysql')->findOrFail($id);
    }

    /** Percakapan kanal app (ai_enabled sesuai argumen) + satu pesan masuk pelanggan. */
    private function appConversation(Customer $c, bool $ai = true): WhatsappConversation
    {
        $conv = AppChat::conversationFor($c, true);
        $conv->forceFill(['ai_enabled' => $ai, 'ai_handoff_at' => $ai ? null : now(), 'status' => 'open', 'last_message_at' => now()])->save();
        WhatsappMessage::create([
            'conversation_id' => $conv->id, 'contact_id' => $conv->contact_id, 'direction' => 'in',
            'type' => 'text', 'content' => 'Internet saya mati dari pagi', 'status' => 'delivered', 'sent_at' => now(),
        ]);
        return $conv->fresh();
    }

    /** Percakapan WhatsApp biasa di sesi CS Online default. */
    private function waConversation(): WhatsappConversation
    {
        $contact = WhatsappContact::create(['wa_number' => '62857' . random_int(10000000, 99999999), 'name' => 'Pelanggan WA Uji']);
        $conv = new WhatsappConversation();
        $conv->forceFill([
            'contact_id' => $contact->id, 'session_id' => 'cs-online', 'channel' => 'wa', 'status' => 'open',
            'ai_enabled' => false, 'unread_count' => 1, 'last_message_at' => now(),
        ])->save();
        WhatsappMessage::create([
            'conversation_id' => $conv->id, 'contact_id' => $contact->id, 'direction' => 'in',
            'type' => 'text', 'content' => 'Halo dari WA', 'status' => 'delivered', 'sent_at' => now(),
        ]);
        return $conv;
    }

    private function listIds(string $channel): array
    {
        return collect($this->getJson(route('cs-online.conversations', ['status' => 'open', 'channel' => $channel]))
            ->assertOk()->json('data'))->pluck('id')->all();
    }

    // ── Inbox ────────────────────────────────────────────────────────────────

    public function test_inbox_menampilkan_percakapan_app_dengan_badge_dan_filter_kanal(): void
    {
        $this->actingAs($this->admin());
        $c   = $this->customer();
        $app = $this->appConversation($c, true);
        $wa  = $this->waConversation();

        $this->get(route('cs-online.index'))->assertOk()
            ->assertSee('📱 Aplikasi', false)
            ->assertSee(route('cs-online.app-chat.settings'), false);

        $rows = collect($this->getJson(route('cs-online.conversations', ['status' => 'open']))->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($rows->has($app->id), 'percakapan app harus tampil di inbox');
        $this->assertTrue($rows->has($wa->id), 'percakapan WA tetap tampil');

        $row = $rows[$app->id];
        $this->assertSame('app', $row['channel']);
        $this->assertSame('ai', $row['mode']);
        $this->assertSame('Dijawab MyAssistant', $row['mode_label']);
        $this->assertSame('Budi Aplikasi', $row['customer_name']);
        $this->assertSame($c->customer_id, $row['customer_code']);
        $this->assertSame(route('customers.show', $c->id), $row['customer_url']);
        $this->assertSame('wa', $rows[$wa->id]['channel']);
        $this->assertNull($rows[$wa->id]['mode']);

        $appOnly = $this->listIds('app');
        $this->assertContains($app->id, $appOnly);
        $this->assertNotContains($wa->id, $appOnly);

        $waOnly = $this->listIds('wa');
        $this->assertContains($wa->id, $waOnly);
        $this->assertNotContains($app->id, $waOnly);

        $this->getJson(route('cs-online.messages', $app))->assertOk()
            ->assertJsonPath('channel', 'app')
            ->assertJsonPath('mode', 'ai')
            ->assertJsonPath('customer_code', $c->customer_id)
            ->assertJsonPath('data.0.sender_kind', 'customer')
            ->assertJsonPath('data.0.content', 'Internet saya mati dari pagi');
    }

    // ── Balasan & mode ───────────────────────────────────────────────────────

    public function test_balasan_agen_ke_percakapan_app_lewat_appchat_tanpa_gateway_wa(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $c    = $this->customer();
        $conv = $this->appConversation($c, true);
        $logsBefore = DB::connection('mysql')->table('whatsapp_logs')->count();

        $this->postJson(route('cs-online.send', $conv), ['text' => 'Baik Pak, kami cek sekarang.'])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('channel', 'app')
            ->assertJsonPath('ai_enabled', false)
            ->assertJsonPath('mode', 'agent')
            ->assertJsonPath('mode_label', 'Ditangani CS');

        $msg = WhatsappMessage::where('conversation_id', $conv->id)->where('direction', 'out')->latest('id')->first();
        $this->assertNotNull($msg);
        $this->assertSame('Baik Pak, kami cek sekarang.', $msg->content);
        $this->assertSame((int) $admin->id, (int) $msg->sent_by);
        $this->assertFalse((bool) $conv->fresh()->ai_enabled);

        // Tidak ada kiriman ke gateway WA & tidak ada log WA baru.
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/send'));
        $this->assertSame($logsBefore, DB::connection('mysql')->table('whatsapp_logs')->count());
        // MyAssistant diberi tahu percakapan diambil alih (mode manual).
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'ma.test/api/v1/inbound/mode') && $r['mode'] === 'manual');

        $data = $this->getJson(route('cs-online.messages', $conv))->assertOk()->json('data');
        $last = end($data);
        $this->assertSame('agent', $last['sender_kind']);
        $this->assertSame('Admin CS Uji', $last['sender_name']);
    }

    public function test_bubble_membedakan_ai_manusia_dan_sistem(): void
    {
        $this->actingAs($this->admin());
        $conv = $this->appConversation($this->customer(), true);
        foreach ([
            ['type' => 'text', 'content' => 'Halo, saya MyAssistant.', 'raw' => ['ai' => true, 'source' => 'ai', 'sender_name' => 'MyAssistant']],
            ['type' => 'system', 'content' => 'Permintaan diteruskan ke CS.', 'raw' => ['system' => true]],
            ['type' => 'text', 'content' => 'Saya Rina dari MyAssistant.', 'raw' => ['ai' => false, 'source' => 'manual', 'sender_name' => 'Rina']],
        ] as $m) {
            WhatsappMessage::create([
                'conversation_id' => $conv->id, 'contact_id' => $conv->contact_id, 'direction' => 'out',
                'type' => $m['type'], 'content' => $m['content'], 'status' => 'sent', 'raw_payload' => $m['raw'], 'sent_at' => now(),
            ]);
        }

        $data = collect($this->getJson(route('cs-online.messages', $conv))->assertOk()->json('data'))->keyBy('content');
        $this->assertSame('ai', $data['Halo, saya MyAssistant.']['sender_kind']);
        $this->assertSame('MyAssistant', $data['Halo, saya MyAssistant.']['sender_name']);
        $this->assertTrue($data['Halo, saya MyAssistant.']['is_ai']);
        $this->assertSame('system', $data['Permintaan diteruskan ke CS.']['sender_kind']);
        $this->assertSame('agent', $data['Saya Rina dari MyAssistant.']['sender_kind']);
        $this->assertStringContainsString('Rina', $data['Saya Rina dari MyAssistant.']['sender_name']);
    }

    public function test_ambil_alih_dan_serahkan_ke_myassistant(): void
    {
        $this->actingAs($this->admin());
        $conv = $this->appConversation($this->customer(), true);

        $this->postJson(route('cs-online.toggle-ai', $conv), ['on' => 0])->assertOk()
            ->assertJsonPath('ai_enabled', false)
            ->assertJsonPath('mode', 'waiting')
            ->assertJsonPath('mode_label', 'Menunggu CS');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'ma.test/api/v1/inbound/mode') && $r['mode'] === 'manual');

        $this->postJson(route('cs-online.toggle-ai', $conv), ['on' => 1])->assertOk()
            ->assertJsonPath('ai_enabled', true)
            ->assertJsonPath('mode', 'ai')
            ->assertJsonPath('mode_label', 'Dijawab MyAssistant');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'ma.test/api/v1/inbound/mode') && $r['mode'] === 'auto');

        // Resolve / reopen berlaku sama.
        $this->postJson(route('cs-online.resolve', $conv))->assertOk()->assertJsonPath('status', 'closed');
        $this->postJson(route('cs-online.reopen', $conv))->assertOk()->assertJsonPath('status', 'open');
    }

    public function test_toggle_ai_percakapan_wa_tetap_jalur_lama(): void
    {
        $this->actingAs($this->admin());
        $wa = $this->waConversation();

        $this->postJson(route('cs-online.toggle-ai', $wa))->assertOk()->assertJsonPath('ai_enabled', true);
        $this->assertTrue((bool) $wa->fresh()->ai_enabled);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'ma.test'));
    }

    // ── Pengaturan ───────────────────────────────────────────────────────────

    public function test_pengaturan_butuh_login(): void
    {
        $this->get(route('cs-online.app-chat.settings'))->assertRedirect();
        $this->post(route('cs-online.app-chat.update'), [])->assertRedirect();
        $this->post(route('cs-online.app-chat.test'))->assertRedirect();
    }

    public function test_pengaturan_simpan_dan_api_key_tidak_bocor(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('cs-online.app-chat.settings'))->assertOk()
            ->assertSee('Chat Aplikasi')
            ->assertSee('tersimpan')
            ->assertDontSee(self::MA_KEY);

        $newKey = 'ma_kunci_baru_ZX98';
        $this->from(route('cs-online.app-chat.settings'))->post(route('cs-online.app-chat.update'), [
            'cs_app_chat_enabled'  => '1',
            'cs_app_ai_engine'     => 'myassistant',
            'myassistant_base_url' => 'https://asisten.contoh.test/',
            'myassistant_api_key'  => $newKey,
            'cs_app_greeting'      => 'Halo! Ada yang bisa dibantu?',
        ])->assertRedirect(route('cs-online.app-chat.settings'))->assertSessionHas('success');

        $this->assertSame('1', (string) Setting::get('cs_app_chat_enabled'));
        $this->assertSame('myassistant', (string) Setting::get('cs_app_ai_engine'));
        $this->assertSame('https://asisten.contoh.test', (string) Setting::get('myassistant_base_url'));
        $this->assertSame('Halo! Ada yang bisa dibantu?', (string) Setting::get('cs_app_greeting'));
        $this->assertSame($newKey, Setting::getSecret('myassistant_api_key'));
        $raw = (string) DB::connection('mysql')->table('settings')->where('key', 'myassistant_api_key')->value('value');
        $this->assertStringStartsWith(Setting::SECRET_PREFIX, $raw);
        $this->assertStringNotContainsString($newKey, $raw);

        $this->get(route('cs-online.app-chat.settings'))->assertOk()->assertDontSee($newKey);

        // Kunci kosong = tidak diubah; fitur dimatikan & mesin 'off'.
        $this->post(route('cs-online.app-chat.update'), [
            'cs_app_chat_enabled'  => '0',
            'cs_app_ai_engine'     => 'off',
            'myassistant_base_url' => 'https://asisten.contoh.test',
            'myassistant_api_key'  => '',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($newKey, Setting::getSecret('myassistant_api_key'));
        $this->assertSame('0', (string) Setting::get('cs_app_chat_enabled'));
        $this->assertSame('off', (string) Setting::get('cs_app_ai_engine'));
    }

    public function test_pengaturan_validasi_url_dan_mesin(): void
    {
        $this->actingAs($this->admin());

        $this->from(route('cs-online.app-chat.settings'))->post(route('cs-online.app-chat.update'), [
            'cs_app_chat_enabled'  => '1',
            'cs_app_ai_engine'     => 'billing',
            'myassistant_base_url' => 'bukan url',
        ])->assertRedirect(route('cs-online.app-chat.settings'))->assertSessionHasErrors('myassistant_base_url');

        $this->from(route('cs-online.app-chat.settings'))->post(route('cs-online.app-chat.update'), [
            'cs_app_ai_engine' => 'lainnya',
        ])->assertSessionHasErrors('cs_app_ai_engine');

        $this->assertSame('http://ma.test', (string) Setting::get('myassistant_base_url'));
    }

    public function test_tes_koneksi_berhasil_dan_gagal(): void
    {
        $this->actingAs($this->admin());

        $this->from(route('cs-online.app-chat.settings'))->post(route('cs-online.app-chat.test'))
            ->assertRedirect(route('cs-online.app-chat.settings'))
            ->assertSessionHas('success');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'ma.test/api/v1/status')
            && $r->hasHeader('X-API-Key', self::MA_KEY));

        $this->maStatus = 401;
        $this->from(route('cs-online.app-chat.settings'))->post(route('cs-online.app-chat.test'))
            ->assertRedirect(route('cs-online.app-chat.settings'))
            ->assertSessionHas('error');
    }
}
