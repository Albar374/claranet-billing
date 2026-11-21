<?php

namespace Tests\Feature;

use App\Models\Reseller;
use App\Models\WhatsappGateway;
use App\Services\ResellerWaSession;
use App\Services\WhatsappService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * WhatsApp per reseller: tiap mitra punya sesi Baileys sendiri ("reseller-{id}"),
 * status/QR/logout lewat /sessions/{sid}/..., TIDAK pernah lewat endpoint legacy
 * /api/qr, /api/logout, /api/status (= sesi "default" milik ISP).
 *
 * Aman dijalankan di server: semua tulisan DB di dalam transaksi (DatabaseTransactions
 * via IntegrasiTestCase → di-rollback), semua HTTP di-fake + preventStrayRequests
 * (tak ada request sungguhan ke gateway).
 */
class ResellerWhatsappSessionTest extends IntegrasiTestCase
{
    private const GW = 'http://wa-gw.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.wa_gateway.url' => self::GW, 'services.wa_gateway.key' => 'tes-key']);
        Http::preventStrayRequests();
    }

    /** Reseller baru (hanya kolom wajib + config WA), ikut di-rollback. */
    private function reseller(array $waConfig = []): Reseller
    {
        $r = new Reseller();
        $r->forceFill([
            'name'                    => 'Mitra Tes WA ' . uniqid(),
            'is_active'               => true,
            'whatsapp_gateway_config' => $waConfig ?: null,
        ]);
        $r->save();
        return $r->fresh();
    }

    /** Fake gateway: rute spesifik dulu, sisanya dijawab OK generik. */
    private function fakeGateway(array $routes = []): void
    {
        $stubs = [];
        foreach ($routes as $path => $response) $stubs['wa-gw.test' . $path] = $response;
        $stubs['*'] = Http::response(['status' => true, 'success' => true], 200);
        Http::fake($stubs);
    }

    private function sessionsList(array $sessions): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['status' => true, 'sessions' => $sessions], 200);
    }

    private function assertNoLegacyEndpoint(): void
    {
        Http::assertNotSent(fn (Request $req) => str_contains($req->url(), '/api/qr')
            || str_contains($req->url(), '/api/logout')
            || str_contains($req->url(), '/api/status'));
    }

    // ── sessionId ──────────────────────────────────────────────────────────

    public function test_session_id_reseller_pada_koneksi_default(): void
    {
        $r = $this->reseller();
        $this->assertSame('reseller-' . $r->id, ResellerWaSession::sessionId($r));
        $this->assertTrue(ResellerWaSession::isResellerSession(ResellerWaSession::sessionId($r)));
        $this->assertFalse(ResellerWaSession::isResellerSession('default'));
        $this->assertFalse(ResellerWaSession::isResellerSession(null));
    }

    public function test_session_id_reseller_pada_koneksi_lain_memuat_nama_koneksi(): void
    {
        // Tanpa simpan ke DB: cukup id + nama koneksi non-default.
        $r = (new Reseller())->forceFill(['id' => 987654, 'name' => 'Mitra B']);
        $r->setConnection('mysql_b');
        $sid = ResellerWaSession::sessionId($r);

        $this->assertSame('reseller-mysqlb-987654', $sid);
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_-]+$/', $sid);
    }

    // ── status ─────────────────────────────────────────────────────────────

    public function test_status_connected_mengembalikan_nomor_sesi_reseller_bukan_isp(): void
    {
        $r   = $this->reseller(['provider' => 'local']);
        $sid = 'reseller-' . $r->id;
        $this->fakeGateway(['/sessions' => $this->sessionsList([
            ['id' => 'default', 'name' => 'ISP', 'status' => 'connected', 'phone' => '6289900000000', 'qr_ready' => false],
            ['id' => $sid, 'name' => 'Mitra', 'status' => 'connected', 'phone' => '6281211112222', 'qr_ready' => false],
        ])]);

        $st = ResellerWaSession::status($r);

        $this->assertSame('connected', $st['status']);
        $this->assertTrue($st['connected']);
        $this->assertSame('6281211112222', $st['phone']);
        $this->assertIsString($st['label']);
        $this->assertTrue(ResellerWaSession::isConnected($r));

        Http::assertSent(fn (Request $req) => $req->method() === 'GET'
            && $req->url() === self::GW . '/sessions'
            && $req->hasHeader('x-api-key', 'tes-key'));
        $this->assertNoLegacyEndpoint();
    }

    public function test_status_tidak_ikut_sesi_isp_bila_sesi_reseller_belum_ada(): void
    {
        $r = $this->reseller(['provider' => 'local']);
        $this->fakeGateway(['/sessions' => $this->sessionsList([
            ['id' => 'default', 'name' => 'ISP', 'status' => 'connected', 'phone' => '6289900000000', 'qr_ready' => false],
        ])]);

        $st = ResellerWaSession::status($r);

        $this->assertFalse($st['connected']);
        $this->assertNotSame('connected', $st['status']);
        $this->assertNotSame('6289900000000', $st['phone']);
        // Sesi belum ada → ensure(): POST /sessions dengan session_id reseller.
        Http::assertSent(fn (Request $req) => $req->method() === 'POST'
            && $req->url() === self::GW . '/sessions'
            && ($req->data()['session_id'] ?? null) === 'reseller-' . $r->id);
        $this->assertNoLegacyEndpoint();
    }

    public function test_status_gateway_mati_unreachable_tanpa_exception(): void
    {
        $r = $this->reseller(['provider' => 'local']);
        Http::fake(function () {
            throw new ConnectionException('tes: gateway mati');
        });

        $st = ResellerWaSession::status($r);

        $this->assertSame('unreachable', $st['status']);
        $this->assertFalse($st['connected']);
        $this->assertFalse(ResellerWaSession::isConnected($r));
        $this->assertNull(ResellerWaSession::qrDataUrl($r));
        $this->assertFalse(ResellerWaSession::logout($r));
    }

    // ── QR & logout ────────────────────────────────────────────────────────

    public function test_qr_lewat_endpoint_sesi_reseller_bukan_api_qr(): void
    {
        $r   = $this->reseller(['provider' => 'local']);
        $sid = 'reseller-' . $r->id;
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUg==';
        $this->fakeGateway([
            '/sessions'           => $this->sessionsList([
                ['id' => $sid, 'name' => 'Mitra', 'status' => 'qr', 'phone' => null, 'qr_ready' => true],
            ]),
            "/sessions/{$sid}/qr" => Http::response(['status' => true, 'qr' => $png], 200),
        ]);

        $this->assertSame($png, ResellerWaSession::qrDataUrl($r));

        Http::assertSent(fn (Request $req) => $req->method() === 'GET'
            && $req->url() === self::GW . "/sessions/{$sid}/qr");
        $this->assertNoLegacyEndpoint();
    }

    public function test_qr_belum_siap_null(): void
    {
        $r   = $this->reseller(['provider' => 'local']);
        $sid = 'reseller-' . $r->id;
        $this->fakeGateway([
            '/sessions'           => $this->sessionsList([
                ['id' => $sid, 'name' => 'Mitra', 'status' => 'initializing', 'phone' => null, 'qr_ready' => false],
            ]),
            "/sessions/{$sid}/qr" => Http::response(['status' => false, 'msg' => 'QR belum siap, tunggu sebentar...'], 200),
        ]);

        $this->assertNull(ResellerWaSession::qrDataUrl($r));
        $this->assertNoLegacyEndpoint();
    }

    public function test_logout_lewat_endpoint_sesi_reseller_bukan_api_logout(): void
    {
        $r   = $this->reseller(['provider' => 'local']);
        $sid = 'reseller-' . $r->id;
        $this->fakeGateway([
            "/sessions/{$sid}/logout" => Http::response(['status' => true, 'msg' => 'Logout berhasil.'], 200),
        ]);

        $this->assertTrue(ResellerWaSession::logout($r));

        Http::assertSent(fn (Request $req) => $req->method() === 'POST'
            && $req->url() === self::GW . "/sessions/{$sid}/logout");
        // Sesi ISP tak tersentuh.
        Http::assertNotSent(fn (Request $req) => str_contains($req->url(), '/sessions/default'));
        $this->assertNoLegacyEndpoint();
    }

    // ── WhatsappService::forReseller ───────────────────────────────────────

    public function test_for_reseller_local_memakai_sesi_reseller(): void
    {
        $r  = $this->reseller(['provider' => 'local']);
        $gw = WhatsappService::forReseller($r);

        $this->assertNotNull($gw);
        $this->assertSame('local', $gw->provider);
        $this->assertSame('reseller-' . $r->id, $gw->extra['session_id'] ?? null);
        $this->assertSame($r->id, $gw->extra['reseller_id'] ?? null);
        $this->assertNull($gw->id, 'gateway reseller transient, tidak disimpan');
    }

    // ── resellerCustomerGateway ────────────────────────────────────────────

    public function test_customer_gateway_null_bila_customer_notif_mati(): void
    {
        $this->fakeGateway();
        $svc = app(WhatsappService::class);

        $this->assertNull($svc->resellerCustomerGateway(null));
        $this->assertNull($svc->resellerCustomerGateway($this->reseller(['provider' => 'fonnte', 'token' => 'tok-mitra'])));
        $this->assertNull($svc->resellerCustomerGateway($this->reseller(['provider' => 'fonnte', 'token' => 'tok-mitra', 'customer_notif' => false])));
        $this->assertNull($svc->resellerCustomerGateway($this->reseller([])));
    }

    public function test_customer_gateway_fonnte_aktif_dengan_token(): void
    {
        $this->fakeGateway();
        $svc = app(WhatsappService::class);

        $gw = $svc->resellerCustomerGateway($this->reseller(['provider' => 'fonnte', 'token' => 'tok-mitra', 'customer_notif' => true]));
        $this->assertNotNull($gw);
        $this->assertSame('fonnte', $gw->provider);
        $this->assertSame('tok-mitra', $gw->api_key);

        // Aktif tapi token kosong → tidak dipakai.
        $this->assertNull($svc->resellerCustomerGateway($this->reseller(['provider' => 'fonnte', 'token' => '', 'customer_notif' => true])));
    }

    public function test_customer_gateway_local_hanya_bila_sesi_reseller_connected(): void
    {
        $on  = $this->reseller(['provider' => 'local', 'customer_notif' => true]);
        $off = $this->reseller(['provider' => 'local', 'customer_notif' => true]);
        $this->fakeGateway(['/sessions' => $this->sessionsList([
            ['id' => 'default', 'name' => 'ISP', 'status' => 'connected', 'phone' => '6289900000000', 'qr_ready' => false],
            ['id' => 'reseller-' . $on->id, 'name' => 'Mitra', 'status' => 'connected', 'phone' => '6281211112222', 'qr_ready' => false],
            ['id' => 'reseller-' . $off->id, 'name' => 'Mitra', 'status' => 'qr', 'phone' => null, 'qr_ready' => true],
        ])]);
        $svc = app(WhatsappService::class);

        $gw = $svc->resellerCustomerGateway($on);
        $this->assertNotNull($gw);
        $this->assertSame('reseller-' . $on->id, $gw->extra['session_id'] ?? null);

        $this->assertNull($svc->resellerCustomerGateway($off));
        $this->assertNoLegacyEndpoint();
    }

    // ── send() ─────────────────────────────────────────────────────────────

    public function test_send_via_gateway_reseller_local_mengirim_session_id_reseller(): void
    {
        $r = $this->reseller(['provider' => 'local']);
        $this->fakeGateway(['/api/send' => Http::response(['success' => true], 200)]);

        $ok = app(WhatsappService::class)->send('081211112222', 'Halo dari mitra', WhatsappService::forReseller($r));

        $this->assertTrue($ok);
        Http::assertSent(fn (Request $req) => $req->method() === 'POST'
            && $req->url() === self::GW . '/api/send'
            && ($req->data()['session_id'] ?? null) === 'reseller-' . $r->id
            && ($req->data()['phone'] ?? null) === '081211112222');
    }

    public function test_send_via_gateway_isp_local_tanpa_session_id(): void
    {
        // Gateway ISP (tanpa extra.reseller_id) → perilaku lama: tidak memaksa session_id.
        $this->fakeGateway(['/api/send' => Http::response(['success' => true], 200)]);
        $isp = (new WhatsappGateway())->forceFill([
            'name' => 'ISP Lokal Tes', 'provider' => 'local', 'api_url' => self::GW,
            'extra' => ['session_id' => 'default'], 'is_active' => true, 'is_default' => false,
        ]);

        $this->assertTrue(app(WhatsappService::class)->send('081211112222', 'Halo dari ISP', $isp));

        Http::assertSent(fn (Request $req) => $req->url() === self::GW . '/api/send'
            && !isset($req->data()['session_id']));
    }
}
