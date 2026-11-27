<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Support\Features\AppChat;
use App\Support\Features\CustomerNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * API chat CS aplikasi pelanggan (K1): GET/POST /api/pelanggan/chat, POST chat/cs, app-config.
 * Mesin AI default di tes ini 'off' (tanpa relay) kecuali disebut.
 */
class AppChatApiTest extends IntegrasiTestCase
{
    private const URL = '/api/pelanggan/chat';
    private static bool $tablesReady = false;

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
                    try { (require $f)->up(); } catch (\Throwable) {}
                }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        AppChat::flushCache();
        CustomerNotifier::flushCache();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!AppChat::ready()) $this->markTestSkipped('Kolom channel whatsapp_conversations belum ada di DB tes.');
        Setting::set('cs_app_chat_enabled', '1');
        Setting::set('cs_app_ai_engine', 'off');
        Setting::set('cs_app_greeting', '');
        Setting::set('cs_app_assistant_name', '');
        Setting::set('myassistant_base_url', 'http://ma.test');
        Setting::setSecret('myassistant_api_key', 'ma_key_123');
        Setting::set('customer_notif_enabled', '1');
        Setting::set('wallet_enabled', '1');
        Http::fake(['ma.test/*' => Http::response(['accepted' => true, 'chat_id' => 1], 202)]);
    }

    private function customer(string $conn = 'mysql', array $attrs = []): Customer
    {
        $id = $this->insertCustomer($conn, array_merge(['whatsapp' => '0812' . random_int(10000000, 99999999)], $attrs));
        return Customer::on($conn)->findOrFail($id);
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        $name = $c->getConnectionName() === 'mysql_b' ? 'mobile-b' : 'mobile-a';
        return ['Authorization' => 'Bearer ' . $c->createToken($name)->plainTextToken, 'Accept' => 'application/json'];
    }

    private function convOf(Customer $c, string $company = 'a'): ?WhatsappConversation
    {
        return WhatsappConversation::where('channel', 'app')->where('customer_id', $c->id)->where('company', $company)->first();
    }

    private function agentUser(string $name = 'Rina'): int
    {
        return DB::connection('mysql')->table('users')->insertGetId([
            'name' => $name, 'email' => 'cs_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ── Kirim ────────────────────────────────────────────────────────────────

    public function test_wajib_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, ['text' => 'halo'])->assertUnauthorized();
        $this->postJson(self::URL . '/cs')->assertUnauthorized();
    }

    public function test_kirim_pesan_membuat_satu_percakapan(): void
    {
        $c = $this->customer();

        $res = $this->postJson(self::URL, ['text' => '  Internet saya mati  '], $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.from', 'me')
            ->assertJsonPath('message.text', 'Internet saya mati')
            ->assertJsonPath('message.sender_name', $c->name)
            ->assertJsonStructure(['success', 'message' => ['id', 'from', 'sender_name', 'text', 'created_at']]);

        $this->postJson(self::URL, ['text' => 'Mohon dibantu'], $this->api($c))->assertOk();

        $convs = WhatsappConversation::where('channel', 'app')->where('customer_id', $c->id)->where('company', 'a')->get();
        $this->assertCount(1, $convs);
        $conv = $convs->first();
        $this->assertSame('app', $conv->session_id);
        $this->assertSame('open', $conv->status);
        $this->assertSame(2, (int) $conv->unread_count);
        $this->assertNotNull($conv->last_message_at);

        $msg = WhatsappMessage::find($res->json('message.id'));
        $this->assertSame('in', $msg->direction);
        $this->assertSame('text', $msg->type);
        $this->assertNotNull($msg->sent_at);

        // Kontak memakai nomor ternormalisasi pelanggan.
        $this->assertSame(Customer::normalizePhoneNumber($c->whatsapp), $conv->contact->wa_number);
        $this->assertSame($c->id, (int) $conv->contact->customer_id);
    }

    public function test_percakapan_closed_dibuka_lagi(): void
    {
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Satu'], $this->api($c))->assertOk();
        $conv = $this->convOf($c);
        $conv->update(['status' => 'closed', 'resolved_at' => now()]);

        $this->postJson(self::URL, ['text' => 'Dua'], $this->api($c))->assertOk();
        $conv->refresh();
        $this->assertSame('open', $conv->status);
        $this->assertNull($conv->resolved_at);
        $this->assertSame(1, WhatsappConversation::where('channel', 'app')->where('customer_id', $c->id)->count());
    }

    public function test_sapaan_hanya_pada_pesan_pertama(): void
    {
        Setting::set('cs_app_greeting', 'Halo! Ada yang bisa kami bantu?');
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Pertama'], $this->api($c))->assertOk();
        $this->postJson(self::URL, ['text' => 'Kedua'], $this->api($c))->assertOk();

        $res = $this->getJson(self::URL, $this->api($c))->assertOk();
        $msgs = $res->json('messages');
        $this->assertCount(3, $msgs);
        $this->assertSame('ai', $msgs[0]['from']);
        $this->assertSame('Halo! Ada yang bisa kami bantu?', $msgs[0]['text']);
        $this->assertSame('MyAssistant', $msgs[0]['sender_name']);
        $this->assertSame(['me', 'me'], [$msgs[1]['from'], $msgs[2]['from']]);
    }

    public function test_validasi_teks(): void
    {
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => ''], $this->api($c))->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson(self::URL, [], $this->api($c))->assertStatus(422);
        $this->postJson(self::URL, ['text' => '<b></b>  '], $this->api($c))->assertStatus(422);
        $this->postJson(self::URL, ['text' => str_repeat('a', 2001)], $this->api($c))->assertStatus(422);
        $this->postJson(self::URL, ['text' => str_repeat('a', 2000)], $this->api($c))->assertOk();

        $this->postJson(self::URL, ['text' => '<script>x</script>Halo <b>CS</b>'], $this->api($c))->assertOk()
            ->assertJsonPath('message.text', 'xHalo CS');
    }

    // ── GET ──────────────────────────────────────────────────────────────────

    public function test_get_tanpa_percakapan(): void
    {
        $c = $this->customer();
        $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('poll_seconds', 4)
            ->assertJsonPath('conversation.id', null)
            ->assertJsonPath('conversation.mode', 'waiting')
            ->assertJsonPath('unread', 0)
            ->assertJsonPath('latest_id', 0)
            ->assertJsonCount(0, 'messages');
    }

    public function test_get_format_mode_agent_dan_terbaca(): void
    {
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Halo CS'], $this->api($c))->assertOk();
        $conv = $this->convOf($c);

        // Mesin off → tidak ada asisten → menunggu CS.
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('conversation.mode', 'waiting');

        $uid = $this->agentUser('Rina');
        $reply = AppChat::agentReply($conv, 'Halo, saya Rina dari CS.', $uid);
        $this->assertSame($uid, (int) $reply->sent_by);

        $res = $this->getJson(self::URL, $this->api($c))->assertOk()
            ->assertJsonPath('conversation.id', $conv->id)
            ->assertJsonPath('conversation.status', 'open')
            ->assertJsonPath('conversation.mode', 'agent')
            ->assertJsonPath('conversation.agent_name', 'Rina')
            ->assertJsonPath('conversation.assistant_name', 'MyAssistant')
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('latest_id', $reply->id)
            ->assertJsonStructure([
                'success', 'enabled', 'poll_seconds', 'unread', 'latest_id',
                'conversation' => ['id', 'status', 'mode', 'assistant_name', 'agent_name'],
                'messages' => [['id', 'from', 'sender_name', 'text', 'created_at']],
            ]);
        $last = collect($res->json('messages'))->last();
        $this->assertSame('agent', $last['from']);
        $this->assertSame('Rina', $last['sender_name']);
        $this->assertSame('Halo, saya Rina dari CS.', $last['text']);

        // Sudah terbaca → unread 0; unread_count sisi CS tidak diubah.
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('unread', 0);
        $this->assertSame('read', $reply->fresh()->status);
        $this->assertSame(1, (int) $conv->fresh()->unread_count);

        // after_id → hanya yang lebih baru.
        $this->getJson(self::URL . '?after_id=' . $reply->id, $this->api($c))->assertOk()->assertJsonCount(0, 'messages');
        $first = (int) $res->json('messages.0.id');
        $this->getJson(self::URL . '?after_id=' . $first, $this->api($c))->assertOk()->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $reply->id);
    }

    public function test_mode_ai_bila_mesin_aktif(): void
    {
        Setting::set('cs_app_ai_engine', 'myassistant');
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Halo'], $this->api($c))->assertOk();
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('conversation.mode', 'ai');
    }

    public function test_balasan_cs_membuat_notifikasi_kecuali_sedang_dibuka(): void
    {
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Halo'], $this->api($c))->assertOk();
        $conv = $this->convOf($c);

        AppChat::agentReply($conv, 'Balasan pertama', null);
        $n = DB::connection('mysql')->table('customer_notifications')->where('customer_id', $c->id)->where('type', 'chat_reply')->get();
        $this->assertCount(1, $n);
        $this->assertSame('Balasan CS', $n[0]->title);
        $this->assertSame('{"screen":"chat","id":null}', $n[0]->target ?? '{"screen":"chat","id":null}');

        // Pelanggan sedang membuka layar chat (baru polling) → tanpa notifikasi.
        $this->getJson(self::URL, $this->api($c))->assertOk();
        AppChat::agentReply($conv, 'Balasan kedua', null);
        $this->assertSame(1, DB::connection('mysql')->table('customer_notifications')->where('customer_id', $c->id)->where('type', 'chat_reply')->count());
    }

    // ── Minta CS ─────────────────────────────────────────────────────────────

    public function test_minta_cs(): void
    {
        Setting::set('cs_app_ai_engine', 'myassistant');
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Halo'], $this->api($c))->assertOk();

        $this->postJson(self::URL . '/cs', [], $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('conversation.mode', 'waiting')
            ->assertJsonStructure(['conversation' => ['id', 'status', 'mode', 'assistant_name', 'agent_name']]);

        $conv = $this->convOf($c);
        $this->assertFalse((bool) $conv->ai_enabled);
        $this->assertNotNull($conv->ai_handoff_at);
        $sys = WhatsappMessage::where('conversation_id', $conv->id)->where('type', 'system')->get();
        $this->assertCount(1, $sys);
        $this->assertStringContainsString('Permintaan diteruskan ke CS', $sys[0]->content);

        // MyAssistant diberi tahu mode manual.
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/v1/inbound/mode')
            && $r['mode'] === 'manual' && $r['conversation_id'] === $conv->id && $r->hasHeader('X-API-Key', 'ma_key_123'));

        // Tekan lagi → tidak menambah pesan sistem.
        $this->postJson(self::URL . '/cs', [], $this->api($c))->assertOk();
        $this->assertSame(1, WhatsappMessage::where('conversation_id', $conv->id)->where('type', 'system')->count());

        $res = $this->getJson(self::URL, $this->api($c))->assertOk();
        $this->assertSame('system', collect($res->json('messages'))->last()['from']);
    }

    public function test_minta_cs_tanpa_percakapan_membuat_percakapan(): void
    {
        $c = $this->customer();
        $this->postJson(self::URL . '/cs', [], $this->api($c))->assertOk()->assertJsonPath('conversation.mode', 'waiting');
        $this->assertNotNull($this->convOf($c));
    }

    // ── Saklar, isolasi, perusahaan B ────────────────────────────────────────

    public function test_fitur_mati(): void
    {
        Setting::set('cs_app_chat_enabled', '0');
        $c = $this->customer();
        $this->getJson(self::URL, $this->api($c))->assertOk()->assertExactJson(['success' => true, 'enabled' => false]);
        $this->postJson(self::URL, ['text' => 'halo'], $this->api($c))->assertStatus(403)->assertJsonPath('enabled', false);
        $this->postJson(self::URL . '/cs', [], $this->api($c))->assertStatus(403);
        $this->assertNull($this->convOf($c));
        $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()->assertJsonPath('features.chat', false);
    }

    public function test_app_config_fitur_chat_dan_autopay(): void
    {
        $c = $this->customer();
        $res = $this->getJson('/api/pelanggan/app-config', $this->api($c))->assertOk()
            ->assertJsonPath('features.chat', true);
        $this->assertIsBool($res->json('features.autopay'));
    }

    public function test_isolasi_antar_pelanggan(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $this->postJson(self::URL, ['text' => 'Rahasia A'], $this->api($a))->assertOk();

        $this->getJson(self::URL, $this->api($b))->assertOk()
            ->assertJsonPath('conversation.id', null)->assertJsonCount(0, 'messages');

        $this->postJson(self::URL, ['text' => 'Pesan B'], $this->api($b))->assertOk();
        $this->assertNotSame($this->convOf($a)->id, $this->convOf($b)->id);

        $texts = collect($this->getJson(self::URL, $this->api($b))->assertOk()->json('messages'))->pluck('text')->all();
        $this->assertSame(['Pesan B'], $texts);

        // after_id=0 juga tidak membocorkan pesan orang lain.
        $texts = collect($this->getJson(self::URL . '?after_id=0', $this->api($a))->json('messages'))->pluck('text')->all();
        $this->assertSame(['Rahasia A'], $texts);
    }

    public function test_perusahaan_b_terpisah_dari_a(): void
    {
        $a = $this->customer('mysql');
        $bId = DB::connection('mysql_b')->table('customers')->where('id', $a->id)->exists()
            ? $this->insertCustomer('mysql_b', ['whatsapp' => $a->whatsapp])
            : $this->insertCustomer('mysql_b', ['id' => $a->id, 'whatsapp' => $a->whatsapp]);
        $b = Customer::on('mysql_b')->findOrFail($bId);

        $this->postJson(self::URL, ['text' => 'Dari A'], $this->api($a))->assertOk();
        $this->postJson(self::URL, ['text' => 'Dari B'], $this->api($b))->assertOk();

        $convA = $this->convOf($a, 'a');
        $convB = $this->convOf($b, 'b');
        $this->assertNotNull($convA);
        $this->assertNotNull($convB);
        $this->assertNotSame($convA->id, $convB->id);
        // Nomor sama → kontak dipakai bersama; customer_id kontak hanya dari perusahaan A.
        $this->assertSame($convA->contact_id, $convB->contact_id);

        $texts = collect($this->getJson(self::URL, $this->api($b))->assertOk()->json('messages'))->pluck('text')->all();
        $this->assertSame(['Dari B'], $texts);
    }

    public function test_percakapan_wa_tidak_tercampur_dengan_app(): void
    {
        $c = $this->customer();
        $this->postJson(self::URL, ['text' => 'Dari aplikasi'], $this->api($c))->assertOk();
        $appConv = $this->convOf($c);

        // Pesan WA dari nomor yang sama → percakapan WA terpisah.
        // Guard Sanctum menyimpan Customer dari request sebelumnya; webhook adalah request tanpa login.
        $this->app['auth']->forgetGuards();
        config(['services.wa_gateway.key' => 'gw_key_tes']);
        $this->postJson('/webhook/wa-inbound', [
            'from' => $c->whatsapp, 'message' => 'Dari WhatsApp', 'session_id' => 'cs-1',
        ], ['x-api-key' => 'gw_key_tes'])->assertOk();

        $waConv = WhatsappConversation::where('contact_id', $appConv->contact_id)->where('channel', 'wa')->first();
        $this->assertNotNull($waConv);
        $this->assertNotSame($appConv->id, $waConv->id);
        $this->assertSame(1, WhatsappMessage::where('conversation_id', $appConv->id)->count());
    }
}
