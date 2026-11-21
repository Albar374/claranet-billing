<?php

namespace Tests\Feature;

use App\Models\Reseller;
use App\Models\ResellerTelegramLink;
use App\Services\ResellerTelegram;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Telegram per reseller: bot milik mitra sendiri, pelanggan/teknisi menautkan chat
 * lewat deep link t.me/<bot>?start=<kode>, update diterima lewat polling getUpdates.
 *
 * Aman dijalankan di server: semua tulisan DB di dalam transaksi (DatabaseTransactions
 * via IntegrasiTestCase → di-rollback), semua HTTP di-fake + preventStrayRequests
 * (tak ada request sungguhan ke api.telegram.org).
 */
class ResellerTelegramTest extends IntegrasiTestCase
{
    /** Token berformat valid (lolos validasi TelegramService), bukan token sungguhan. */
    private const TOKEN = '123456789:AAFakeTokenUntukTesSaja_abcdefghij';

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('reseller_telegram_links') || !Schema::hasColumn('resellers', 'telegram_bot_config')) {
            $this->markTestSkipped('Migration Telegram reseller belum dijalankan.');
        }
        Http::preventStrayRequests();
    }

    /** Reseller baru (kolom wajib + config Telegram), ikut di-rollback. */
    private function reseller(array $tgConfig = [], array $templates = []): Reseller
    {
        $r = new Reseller();
        $r->forceFill([
            'name'                => 'Mitra Tes TG ' . uniqid(),
            'is_active'           => true,
            'telegram_bot_config' => $tgConfig ?: null,
            'telegram_templates'  => $templates ?: null,
        ]);
        $r->save();
        return $r->fresh();
    }

    private function activeConfig(array $extra = []): array
    {
        return array_merge([
            'token' => self::TOKEN, 'username' => 'mitra_tes_bot', 'bot_name' => 'Mitra Tes',
            'enabled' => true, 'customer_notif' => true, 'teknisi_notif' => true, 'last_update_id' => 0,
        ], $extra);
    }

    private function link(Reseller $r, string $type, int $id, string $chatId): ResellerTelegramLink
    {
        return ResellerTelegramLink::create([
            'reseller_id' => $r->id, 'linkable_type' => $type, 'linkable_id' => $id,
            'chat_id' => $chatId, 'username' => 'pelanggan_tes', 'first_name' => 'Budi', 'linked_at' => now(),
        ]);
    }

    /** Fake Telegram: getUpdates berisi $updates, sendMessage/getMe/lainnya OK. */
    private function fakeTelegram(array $updates = []): void
    {
        Http::fake([
            'api.telegram.org/*getUpdates*' => Http::response(['ok' => true, 'result' => $updates], 200),
            'api.telegram.org/*getMe*'      => Http::response(['ok' => true, 'result' => [
                'id' => 123456789, 'is_bot' => true, 'first_name' => 'Mitra Tes', 'username' => 'mitra_tes_bot',
            ]], 200),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200),
        ]);
    }

    private function privateMessage(int $updateId, string $chatId, string $text): array
    {
        return [
            'update_id' => $updateId,
            'message'   => [
                'message_id' => $updateId,
                'from' => ['id' => (int) $chatId, 'is_bot' => false, 'first_name' => 'Budi', 'username' => 'budi_tg'],
                'chat' => ['id' => (int) $chatId, 'type' => 'private', 'first_name' => 'Budi', 'username' => 'budi_tg'],
                'date' => time(),
                'text' => $text,
            ],
        ];
    }

    /** Parameter request (form/json/query) — service boleh memakai POST form atau GET. */
    private static function params(Request $req): array
    {
        $data = (array) $req->data();
        parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
        return array_merge($q, $data);
    }

    private static function isSend(Request $req, ?string $chatId = null, ?string $contains = null): bool
    {
        if (!str_contains($req->url(), 'api.telegram.org/bot' . self::TOKEN . '/sendMessage')) return false;
        $p = self::params($req);
        if ($chatId !== null && (string) ($p['chat_id'] ?? '') !== $chatId) return false;
        if ($contains !== null && !str_contains((string) ($p['text'] ?? ''), $contains)) return false;
        return true;
    }

    // ── kode tautan ────────────────────────────────────────────────────────

    public function test_link_code_roundtrip_dan_format(): void
    {
        $r = $this->reseller($this->activeConfig());

        $c = ResellerTelegram::linkCode($r, 'customer', 123);
        $t = ResellerTelegram::linkCode($r, 'teknisi', 45);

        $this->assertStringStartsWith('c123-', $c);
        $this->assertStringStartsWith('t45-', $t);
        foreach ([$c, $t] as $code) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $code);
            $this->assertLessThanOrEqual(64, strlen($code));
        }
        $expectedMac = substr(hash_hmac('sha256', "{$r->id}|customer|123", config('app.key')), 0, 10);
        $this->assertSame('c123-' . $expectedMac, $c);

        $this->assertSame(['type' => 'customer', 'id' => 123], ResellerTelegram::parseLinkCode($r, $c));
        $this->assertSame(['type' => 'teknisi', 'id' => 45], ResellerTelegram::parseLinkCode($r, $t));
    }

    public function test_link_code_hmac_salah_atau_reseller_lain_ditolak(): void
    {
        $r     = $this->reseller($this->activeConfig());
        $other = $this->reseller($this->activeConfig());
        $code  = ResellerTelegram::linkCode($r, 'customer', 123);

        // HMAC diubah satu karakter.
        $last = substr($code, -1);
        $bad  = substr($code, 0, -1) . ($last === '0' ? '1' : '0');
        $this->assertNull(ResellerTelegram::parseLinkCode($r, $bad));
        // ID ditukar dengan HMAC lama.
        $this->assertNull(ResellerTelegram::parseLinkCode($r, 'c124' . substr($code, strlen('c123'))));
        // Kode milik reseller lain.
        $this->assertNull(ResellerTelegram::parseLinkCode($other, $code));
        // Sampah.
        $this->assertNull(ResellerTelegram::parseLinkCode($r, ''));
        $this->assertNull(ResellerTelegram::parseLinkCode($r, 'x1-abc'));
        $this->assertNull(ResellerTelegram::parseLinkCode($r, 'halo'));
    }

    public function test_deep_link_null_tanpa_username(): void
    {
        $r = $this->reseller($this->activeConfig());
        $this->assertSame(
            'https://t.me/mitra_tes_bot?start=' . ResellerTelegram::linkCode($r, 'customer', 9),
            ResellerTelegram::deepLink($r, 'customer', 9)
        );

        $noUser = $this->reseller($this->activeConfig(['username' => '']));
        $this->assertNull(ResellerTelegram::deepLink($noUser, 'customer', 9));
    }

    public function test_is_active_butuh_enabled_dan_token(): void
    {
        $this->assertTrue(ResellerTelegram::isActive($this->reseller($this->activeConfig())));
        $this->assertFalse(ResellerTelegram::isActive($this->reseller($this->activeConfig(['enabled' => false]))));
        $this->assertFalse(ResellerTelegram::isActive($this->reseller($this->activeConfig(['token' => '']))));
        $this->assertFalse(ResellerTelegram::isActive($this->reseller()));
    }

    public function test_verify_token_mengembalikan_username_bot(): void
    {
        $this->fakeTelegram();
        $info = ResellerTelegram::verifyToken(self::TOKEN);
        $this->assertSame('mitra_tes_bot', $info['username'] ?? null);
        $this->assertSame('Mitra Tes', $info['bot_name'] ?? null);
    }

    public function test_verify_token_ditolak_mengembalikan_null(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);
        $this->assertNull(ResellerTelegram::verifyToken('999:AAInvalidTokenInvalidTokenInvalid'));
    }

    // ── template & render ──────────────────────────────────────────────────

    public function test_template_types_sama_dengan_template_wa(): void
    {
        $keys = array_keys(ResellerTelegram::templateTypes());
        foreach (['invoice', 'payment_confirm', 'payment_reminder', 'ticket_assigned', 'ticket_install_tech'] as $k) {
            $this->assertContains($k, $keys);
        }
    }

    public function test_render_escape_html_dan_bold_italic(): void
    {
        $r = $this->reseller($this->activeConfig(), [
            'invoice' => "Halo *{nama_pelanggan}*, total _Rp {total}_ <tag>",
        ]);

        $html = ResellerTelegram::render($r, 'invoice', ['nama_pelanggan' => '<b>A&B</b>', 'total' => '150.000']);

        $this->assertNotNull($html);
        $this->assertStringContainsString('<b>&lt;b&gt;A&amp;B&lt;/b&gt;</b>', $html);
        $this->assertStringContainsString('<i>Rp 150.000</i>', $html);
        $this->assertStringContainsString('&lt;tag&gt;', $html);
        $this->assertStringNotContainsString('<tag>', $html);
        $this->assertStringNotContainsString('{nama_pelanggan}', $html);
    }

    public function test_render_tanpa_template_kustom_pakai_default_wa(): void
    {
        $r = $this->reseller($this->activeConfig());
        $html = ResellerTelegram::render($r, 'invoice', [
            'nama_pelanggan' => 'Budi', 'nomor_invoice' => 'INV-1', 'paket' => '10M', 'total' => '100.000',
            'jatuh_tempo' => '10/12/2026', 'periode' => 'Des 2026', 'link_invoice' => 'https://x.test/i', 'nama_isp' => 'ISP',
        ]);

        $this->assertNotNull($html);
        $this->assertStringContainsString('<b>Budi</b>', $html);
        $this->assertStringContainsString('INV-1', $html);
        $this->assertStringNotContainsString('*', $html);
    }

    // ── poll ───────────────────────────────────────────────────────────────

    public function test_poll_start_kode_valid_membuat_link_dan_membalas(): void
    {
        $r    = $this->reseller($this->activeConfig(['last_update_id' => 499]));
        $cid  = $this->insertCustomer('mysql', ['reseller_id' => $r->id, 'name' => 'Budi Tes']);
        $code = ResellerTelegram::linkCode($r, 'customer', $cid);
        $this->fakeTelegram([$this->privateMessage(500, '777000111', '/start ' . $code)]);

        $n = ResellerTelegram::poll($r);

        $this->assertSame(1, $n);
        $link = ResellerTelegramLink::where('reseller_id', $r->id)
            ->where('linkable_type', 'customer')->where('linkable_id', $cid)->first();
        $this->assertNotNull($link);
        $this->assertSame('777000111', (string) $link->chat_id);
        $this->assertNotNull($link->linked_at);
        $this->assertSame('777000111', ResellerTelegram::chatIdFor($r, 'customer', $cid));

        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'getUpdates')
            && (int) (self::params($req)['offset'] ?? 0) === 500);
        Http::assertSent(fn (Request $req) => self::isSend($req, '777000111', 'berhasil ditautkan'));

        // Offset tersimpan, kunci config lain tidak berubah.
        $cfg = $r->fresh()->telegram_bot_config;
        $this->assertSame(500, (int) ($cfg['last_update_id'] ?? 0));
        $this->assertSame(self::TOKEN, $cfg['token'] ?? null);
        $this->assertSame('mitra_tes_bot', $cfg['username'] ?? null);
        $this->assertTrue((bool) ($cfg['customer_notif'] ?? false));
    }

    public function test_poll_berikutnya_memakai_offset_tersimpan(): void
    {
        $r = $this->reseller($this->activeConfig(['last_update_id' => 0]));
        // Stub Http::fake pertama yang cocok yang dipakai → pakai sequence untuk dua kali poll.
        Http::fake([
            'api.telegram.org/*getUpdates*' => Http::sequence()
                ->push(['ok' => true, 'result' => [$this->privateMessage(41, '777000222', 'halo')]], 200)
                ->push(['ok' => true, 'result' => []], 200),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200),
        ]);
        ResellerTelegram::poll($r);
        $this->assertSame(41, (int) ($r->fresh()->telegram_bot_config['last_update_id'] ?? 0));

        ResellerTelegram::poll($r->fresh());
        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'getUpdates')
            && (int) (self::params($req)['offset'] ?? 0) === 42);
    }

    public function test_poll_start_kode_salah_tidak_menautkan_tapi_membalas_petunjuk(): void
    {
        $r = $this->reseller($this->activeConfig());
        $this->fakeTelegram([
            $this->privateMessage(10, '777000333', '/start c1-0000000000'),
            $this->privateMessage(11, '777000333', '/start'),
        ]);

        ResellerTelegram::poll($r);

        $this->assertSame(0, ResellerTelegramLink::where('reseller_id', $r->id)->count());
        Http::assertSent(fn (Request $req) => self::isSend($req, '777000333'));
        Http::assertNotSent(fn (Request $req) => self::isSend($req, '777000333', 'berhasil ditautkan'));
        $this->assertSame(11, (int) ($r->fresh()->telegram_bot_config['last_update_id'] ?? 0));
    }

    public function test_poll_stop_menghapus_link_chat(): void
    {
        $r   = $this->reseller($this->activeConfig());
        $cid = $this->insertCustomer('mysql', ['reseller_id' => $r->id]);
        $this->link($r, 'customer', $cid, '777000444');
        $this->fakeTelegram([$this->privateMessage(20, '777000444', '/stop')]);

        ResellerTelegram::poll($r);

        $this->assertSame(0, ResellerTelegramLink::where('reseller_id', $r->id)->where('chat_id', '777000444')->count());
        $this->assertNull(ResellerTelegram::chatIdFor($r, 'customer', $cid));
        Http::assertSent(fn (Request $req) => self::isSend($req, '777000444'));
    }

    public function test_poll_bot_nonaktif_tidak_memanggil_api(): void
    {
        Http::fake();
        ResellerTelegram::poll($this->reseller($this->activeConfig(['enabled' => false])));
        ResellerTelegram::poll($this->reseller());
        Http::assertNothingSent();
    }

    // ── notify ─────────────────────────────────────────────────────────────

    public function test_notify_flag_mati_false_tanpa_http(): void
    {
        Http::fake();
        $vars = ['nama_pelanggan' => 'Budi', 'nomor_invoice' => 'INV-1'];

        $off = $this->reseller($this->activeConfig(['customer_notif' => false]));
        $this->link($off, 'customer', 5, '777000555');
        $this->assertFalse(ResellerTelegram::notify($off, 'customer', 5, 'invoice', $vars));

        $disabled = $this->reseller($this->activeConfig(['enabled' => false]));
        $this->link($disabled, 'customer', 5, '777000555');
        $this->assertFalse(ResellerTelegram::notify($disabled, 'customer', 5, 'invoice', $vars));

        $tekOff = $this->reseller($this->activeConfig(['teknisi_notif' => false]));
        $this->link($tekOff, 'teknisi', 8, '777000556');
        $this->assertFalse(ResellerTelegram::notify($tekOff, 'teknisi', 8, 'ticket_assigned', $vars));

        $none = $this->reseller();
        $this->assertFalse(ResellerTelegram::notify($none, 'customer', 5, 'invoice', $vars));

        // Aktif tetapi pelanggan belum menautkan Telegram.
        $unlinked = $this->reseller($this->activeConfig());
        $this->assertFalse(ResellerTelegram::notify($unlinked, 'customer', 5, 'invoice', $vars));

        Http::assertNothingSent();
    }

    public function test_notify_aktif_dan_tertaut_mengirim_ke_chat_id(): void
    {
        $this->fakeTelegram();
        $r = $this->reseller($this->activeConfig(), ['invoice' => 'Halo *{nama_pelanggan}*, invoice {nomor_invoice}']);
        $this->link($r, 'customer', 5, '777000666');

        $ok = ResellerTelegram::notify($r, 'customer', 5, 'invoice', ['nama_pelanggan' => 'Budi', 'nomor_invoice' => 'INV-9']);

        $this->assertTrue($ok);
        Http::assertSent(fn (Request $req) => self::isSend($req, '777000666', '<b>Budi</b>, invoice INV-9'));
    }

    public function test_notify_teknisi_tertaut_mengirim(): void
    {
        $this->fakeTelegram();
        $r = $this->reseller($this->activeConfig(), ['ticket_assigned' => 'Tiket untuk *{nama_teknisi}*']);
        $this->link($r, 'teknisi', 8, '777000777');

        $this->assertTrue(ResellerTelegram::notify($r, 'teknisi', 8, 'ticket_assigned', ['nama_teknisi' => 'Andi']));
        Http::assertSent(fn (Request $req) => self::isSend($req, '777000777', '<b>Andi</b>'));
    }

    public function test_send_gagal_tidak_melempar(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)]);
        $r = $this->reseller($this->activeConfig());
        $this->link($r, 'customer', 5, '777000888');

        $this->assertFalse(ResellerTelegram::sendTo($r, '777000888', 'tes'));
        $this->assertFalse(ResellerTelegram::notify($r, 'customer', 5, 'invoice', ['nama_pelanggan' => 'Budi']));
    }
}
