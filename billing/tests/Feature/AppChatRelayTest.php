<?php

namespace Tests\Feature;

use App\Jobs\RelayAppChatToAssistant;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\CsAiService;
use App\Support\Features\AppChat;
use App\Support\Features\CustomerNotifier;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Relay chat aplikasi ⇄ MyAssistant (K2): billing → MA /api/v1/inbound (header X-API-Key),
 * fallback AI billing saat MA gagal, dan callback MA → POST /api/integrasi/chat/balas
 * (idempoten external_id, validasi kepemilikan & perusahaan, handoff).
 */
class AppChatRelayTest extends IntegrasiTestCase
{
    private const URL = '/api/pelanggan/chat';
    private const BALAS = '/api/integrasi/chat/balas';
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
        Setting::set('cs_app_ai_engine', 'myassistant');
        Setting::set('cs_app_greeting', '');
        Setting::set('cs_app_assistant_name', '');
        Setting::set('myassistant_base_url', 'http://ma.test/');
        Setting::setSecret('myassistant_api_key', 'ma_key_123');
        Setting::set('customer_notif_enabled', '1');
    }

    private function customer(string $conn = 'mysql'): Customer
    {
        $id = $this->insertCustomer($conn, ['whatsapp' => '0813' . random_int(10000000, 99999999), 'name' => 'Ahmad Tes']);
        return Customer::on($conn)->findOrFail($id);
    }

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        $name = $c->getConnectionName() === 'mysql_b' ? 'mobile-b' : 'mobile-a';
        return ['Authorization' => 'Bearer ' . $c->createToken($name)->plainTextToken, 'Accept' => 'application/json'];
    }

    /** Kirim pesan lewat API lalu pastikan job relay berjalan (idempoten bila sudah jalan saat terminate). */
    private function send(Customer $c, string $text): WhatsappMessage
    {
        $id = (int) $this->postJson(self::URL, ['text' => $text], $this->api($c))->assertOk()->json('message.id');
        $msg = WhatsappMessage::findOrFail($id);
        (new RelayAppChatToAssistant((int) $msg->conversation_id, $msg->id))->handle();
        return $msg->fresh();
    }

    private function outMessages(int $convId)
    {
        return WhatsappMessage::where('conversation_id', $convId)->where('direction', 'out')->orderBy('id')->get();
    }

    // ── Billing → MyAssistant ───────────────────────────────────────────────

    public function test_relay_ke_myassistant_dengan_header_dan_payload(): void
    {
        Http::fake(['ma.test/*' => Http::response(['accepted' => true, 'chat_id' => 34], 202)]);
        $ai = new AppChatFakeCsAi();
        $this->instance(CsAiService::class, $ai);

        $c = $this->customer();
        $msg = $this->send($c, 'Internet lambat');
        $conv = WhatsappConversation::findOrFail($msg->conversation_id);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) use ($c, $conv, $msg) {
            return $r->method() === 'POST'
                && $r->url() === 'http://ma.test/api/v1/inbound'
                && $r->hasHeader('X-API-Key', 'ma_key_123')
                && $r['channel'] === 'app'
                && $r['company'] === 'a'
                && $r['conversation_id'] === $conv->id
                && $r['customer_id'] === $c->id
                && $r['customer_code'] === $c->customer_id
                && $r['phone'] === Customer::normalizePhoneNumber($c->whatsapp)
                && $r['name'] === 'Ahmad Tes'
                && $r['text'] === 'Internet lambat'
                && $r['message_id'] === $msg->id;
        });
        $this->assertSame('myassistant', $msg->raw_payload['relay'] ?? null);
        $this->assertSame(0, $ai->calls);
        $this->assertCount(0, $this->outMessages($conv->id));
    }

    public function test_relay_perusahaan_b(): void
    {
        Http::fake(['ma.test/*' => Http::response(['accepted' => true], 202)]);
        $c = $this->customer('mysql_b');
        $this->send($c, 'Halo dari B');
        Http::assertSent(fn (HttpRequest $r) => $r['company'] === 'b' && $r['customer_id'] === $c->id);
    }

    public function test_fallback_ke_ai_billing_saat_myassistant_error(): void
    {
        Http::fake(['ma.test/*' => Http::response(['error' => 'down'], 500)]);
        $ai = new AppChatFakeCsAi(['text' => 'Jawaban cadangan billing.', 'handoff' => false]);
        $this->instance(CsAiService::class, $ai);

        $c = $this->customer();
        $msg = $this->send($c, 'Tagihan saya berapa?');

        $this->assertSame(1, $ai->calls);
        $this->assertSame($c->id, $ai->lastCustomerId);
        $this->assertSame('billing', $msg->raw_payload['relay'] ?? null);
        $this->assertSame('HTTP 500', $msg->raw_payload['relay_error'] ?? null);

        $out = $this->outMessages($msg->conversation_id);
        $this->assertCount(1, $out);
        $this->assertSame('Jawaban cadangan billing.', $out[0]->content);
        $this->assertTrue((bool) ($out[0]->raw_payload['ai'] ?? false));

        // Job dijalankan ulang → tidak menjawab dua kali.
        (new RelayAppChatToAssistant((int) $msg->conversation_id, $msg->id))->handle();
        $this->assertSame(1, $ai->calls);

        $res = $this->getJson(self::URL, $this->api($c))->assertOk();
        $last = collect($res->json('messages'))->last();
        $this->assertSame('ai', $last['from']);
        $this->assertSame('MyAssistant', $last['sender_name']);
    }

    public function test_fallback_saat_timeout_koneksi(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection timed out'));
        $ai = new AppChatFakeCsAi();
        $this->instance(CsAiService::class, $ai);

        $msg = $this->send($this->customer(), 'Halo');
        $this->assertSame(1, $ai->calls);
        $this->assertSame('billing', $msg->raw_payload['relay'] ?? null);
    }

    public function test_mesin_billing_langsung_tanpa_http(): void
    {
        Setting::set('cs_app_ai_engine', 'billing');
        Http::fake();
        $ai = new AppChatFakeCsAi();
        $this->instance(CsAiService::class, $ai);

        $msg = $this->send($this->customer(), 'Halo');
        Http::assertNothingSent();
        $this->assertSame(1, $ai->calls);
        $this->assertCount(1, $this->outMessages($msg->conversation_id));
    }

    public function test_ai_billing_handoff(): void
    {
        Setting::set('cs_app_ai_engine', 'billing');
        $ai = new AppChatFakeCsAi(['text' => 'Saya teruskan ke petugas.', 'handoff' => true]);
        $this->instance(CsAiService::class, $ai);

        $c = $this->customer();
        $msg = $this->send($c, 'Mau bicara dengan orang');
        $conv = WhatsappConversation::findOrFail($msg->conversation_id);
        $this->assertFalse((bool) $conv->ai_enabled);
        $this->assertNotNull($conv->ai_handoff_at);

        $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('conversation.mode', 'waiting');
    }

    public function test_mesin_off_tidak_relay(): void
    {
        Setting::set('cs_app_ai_engine', 'off');
        Http::fake();
        $ai = new AppChatFakeCsAi();
        $this->instance(CsAiService::class, $ai);

        $msg = $this->send($this->customer(), 'Halo');
        Http::assertNothingSent();
        $this->assertSame(0, $ai->calls);
        $this->assertCount(0, $this->outMessages($msg->conversation_id));
    }

    // ── MyAssistant → Billing (callback) ────────────────────────────────────

    private function appConv(Customer $c): WhatsappConversation
    {
        Http::fake(['ma.test/*' => Http::response(['accepted' => true], 202)]);
        $msg = $this->send($c, 'Halo asisten');
        return WhatsappConversation::findOrFail($msg->conversation_id);
    }

    private function balas(string $key, string $company, array $body)
    {
        return $this->postJson(self::BALAS, $body, $this->headers($key, $company));
    }

    public function test_callback_menyimpan_balasan_idempoten(): void
    {
        $key = $this->setServiceKey();
        $c = $this->customer();
        $conv = $this->appConv($c);

        $body = [
            'conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'Halo Pak Ahmad, ada yang bisa dibantu?',
            'source' => 'ai', 'sender_name' => 'MyAssistant', 'handoff' => false, 'reply_to' => 1, 'external_id' => 'ma-abc-1',
        ];
        $id = (int) $this->balas($key, 'a', $body)->assertOk()->assertJsonPath('success', true)->json('message_id');
        $this->assertGreaterThan(0, $id);

        // Kirim ulang external_id sama → id sama, tidak dobel.
        $this->balas($key, 'a', $body)->assertOk()->assertJsonPath('message_id', $id)->assertJsonPath('duplicate', true);
        $this->assertCount(1, $this->outMessages($conv->id));

        $m = WhatsappMessage::findOrFail($id);
        $this->assertSame('out', $m->direction);
        $this->assertSame('ma-abc-1', $m->wa_message_id);
        $this->assertTrue($m->raw_payload['ai']);
        $this->assertSame('ai', $m->raw_payload['source']);

        // Notifikasi pelanggan "Balasan CS".
        $this->assertSame(1, DB::connection('mysql')->table('customer_notifications')
            ->where('customer_id', $c->id)->where('type', 'chat_reply')->where('title', 'Balasan CS')->count());

        $res = $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('conversation.mode', 'ai');
        $last = collect($res->json('messages'))->last();
        $this->assertSame(['ai', 'MyAssistant'], [$last['from'], $last['sender_name']]);
    }

    public function test_callback_manual_tampil_sebagai_agent(): void
    {
        $key = $this->setServiceKey();
        $c = $this->customer();
        $conv = $this->appConv($c);

        $this->balas($key, 'a', [
            'conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'Saya Budi dari kantor.',
            'source' => 'manual', 'sender_name' => 'Budi', 'external_id' => 'ma-manual-1',
        ])->assertOk();

        $last = collect($this->getJson(self::URL, $this->api($c))->assertOk()->json('messages'))->last();
        $this->assertSame(['agent', 'Budi'], [$last['from'], $last['sender_name']]);
    }

    public function test_callback_validasi_kepemilikan_dan_perusahaan(): void
    {
        $key = $this->setServiceKey();
        $c = $this->customer();
        $other = $this->customer();
        $conv = $this->appConv($c);

        // customer_id bukan pemilik percakapan.
        $this->balas($key, 'a', ['conversation_id' => $conv->id, 'customer_id' => $other->id, 'text' => 'x', 'external_id' => 'ma-x1'])
            ->assertStatus(404)->assertJsonPath('success', false);
        // Perusahaan lain.
        $this->balas($key, 'b', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'x', 'external_id' => 'ma-x2'])
            ->assertStatus(404);
        // Percakapan WA (bukan app) tidak bisa dibalas lewat jalur ini.
        $conv->forceFill(['channel' => 'wa'])->save();
        $this->balas($key, 'a', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'x', 'external_id' => 'ma-x3'])
            ->assertStatus(404);
        $conv->forceFill(['channel' => 'app'])->save();

        // Validasi input.
        $this->balas($key, 'a', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => ''])->assertStatus(422);
        $this->balas($key, 'a', ['customer_id' => $c->id, 'text' => 'x'])->assertStatus(422);
        $this->balas($key, 'a', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'x', 'source' => 'robot'])->assertStatus(422);

        // Kunci salah.
        $this->balas('kunci_salah', 'a', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'x'])->assertStatus(401);

        $this->assertCount(0, $this->outMessages($conv->id));
    }

    public function test_callback_external_id_milik_percakapan_lain_409(): void
    {
        $key = $this->setServiceKey();
        $a = $this->customer();
        $b = $this->customer();
        $convA = $this->appConv($a);
        $convB = $this->appConv($b);

        $this->balas($key, 'a', ['conversation_id' => $convA->id, 'customer_id' => $a->id, 'text' => 'A', 'external_id' => 'ma-same'])->assertOk();
        $this->balas($key, 'a', ['conversation_id' => $convB->id, 'customer_id' => $b->id, 'text' => 'B', 'external_id' => 'ma-same'])->assertStatus(409);
        $this->assertCount(0, $this->outMessages($convB->id));
    }

    public function test_callback_perusahaan_b(): void
    {
        $key = $this->setServiceKey();
        $c = $this->customer('mysql_b');
        $conv = $this->appConv($c);
        $this->assertSame('b', $conv->company);

        $this->balas($key, 'a', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'x', 'external_id' => 'ma-b0'])->assertStatus(404);
        $this->balas($key, 'b', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'Halo B', 'external_id' => 'ma-b1'])->assertOk();

        $this->assertSame(1, DB::connection('mysql_b')->table('customer_notifications')
            ->where('customer_id', $c->id)->where('type', 'chat_reply')->count());
    }

    public function test_callback_handoff(): void
    {
        $key = $this->setServiceKey();
        $c = $this->customer();
        $conv = $this->appConv($c);

        $this->balas($key, 'a', [
            'conversation_id' => $conv->id, 'customer_id' => $c->id, 'text' => 'Baik, saya hubungkan ke CS.',
            'source' => 'ai', 'handoff' => true, 'external_id' => 'ma-h1',
        ])->assertOk();

        $conv->refresh();
        $this->assertFalse((bool) $conv->ai_enabled);
        $this->assertNotNull($conv->ai_handoff_at);
        $this->assertSame(1, WhatsappMessage::where('conversation_id', $conv->id)->where('type', 'system')->count());

        $res = $this->getJson(self::URL, $this->api($c))->assertOk()->assertJsonPath('conversation.mode', 'waiting');
        $froms = collect($res->json('messages'))->pluck('from')->all();
        $this->assertSame(['me', 'ai', 'system'], $froms);

        // Pesan berikutnya tidak lagi di-relay ke MyAssistant (AI mati untuk percakapan ini).
        $before = Http::recorded()->count();
        $this->postJson(self::URL, ['text' => 'Halo CS?'], $this->api($c))->assertOk();
        $this->assertSame($before, Http::recorded()->count());

        // Handoff tanpa teks juga diterima.
        $conv->forceFill(['ai_enabled' => true])->save();
        $this->balas($key, 'a', ['conversation_id' => $conv->id, 'customer_id' => $c->id, 'handoff' => true, 'external_id' => 'ma-h2'])
            ->assertOk()->assertJsonPath('message_id', null);
        $this->assertFalse((bool) $conv->fresh()->ai_enabled);
    }

    public function test_agent_reply_dan_set_ai_memberi_tahu_myassistant(): void
    {
        $c = $this->customer();
        $conv = $this->appConv($c);
        Http::fake(['ma.test/*' => Http::response(['ok' => true], 200)]);

        AppChat::agentReply($conv, 'Halo, saya CS.', null);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://ma.test/api/v1/inbound/mode' && $r['mode'] === 'manual'
            && $r['channel'] === 'app' && $r['company'] === 'a' && $r['customer_id'] === $c->id);
        $this->assertFalse((bool) $conv->fresh()->ai_enabled);

        AppChat::setAi($conv->fresh(), true);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/inbound/mode') && $r['mode'] === 'auto');
        $this->assertTrue((bool) $conv->fresh()->ai_enabled);
    }

    public function test_test_connection(): void
    {
        Http::fake(['ma.test/api/v1/status' => Http::response(['ok' => true], 200)]);
        $this->assertTrue(AppChat::testConnection()['ok']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && $r->hasHeader('X-API-Key', 'ma_key_123'));

        Setting::setSecret('myassistant_api_key', '');
        $this->assertFalse(AppChat::testConnection()['ok']);
        $this->assertSame('billing', AppChat::effectiveEngine());
    }
}
