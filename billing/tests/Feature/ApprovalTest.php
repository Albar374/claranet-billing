<?php

namespace Tests\Feature;

use App\AppModules\Persetujuan\ApprovalInboxModule;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Services\WhatsappService;
use App\Support\Features\Approval\Approval;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalHandler;
use App\Support\Features\Approval\ApprovalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * PERSETUJUAN BERJENJANG (mesin): needsApproval (saklar, ambang, penyetuju), request + dedup + notifikasi
 * penyetuju (lonceng + WA), approve → handler dijalankan (executed) / gagal (failed), pembuat tidak boleh
 * menyetujui sendiri, tolak wajib alasan, batal hanya pembuat, approval:expire, pendingResponse web/JSON,
 * halaman admin + izin + Permintaan Saya, modul aplikasi staf.
 */
class ApprovalTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $f = $app->databasePath('migrations/2026_12_01_100000_create_approval_requests_table.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Approval::flushCache();
        if (!Approval::ready(self::CONN)) $this->markTestSkipped('Migration approval_requests belum dijalankan.');
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        FakeApprovalHandler::reset();
        Approval::fakeRegistry([
            'uji_nominal' => ['label' => 'Aksi Uji Nominal', 'handler' => FakeApprovalHandler::class, 'threshold' => 'amount', 'default_on' => true],
            'uji_polos'   => ['label' => 'Aksi Uji Polos', 'handler' => FakeApprovalHandler::class, 'threshold' => null, 'default_on' => false],
        ]);
        foreach ([
            'approval_enabled' => '1', 'approval_expire_hours' => '72', 'approval_wa_numbers' => '', 'whatsapp_enabled' => '0',
            'approval_threshold_uji_nominal' => '100000',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        foreach (['uji_nominal', 'uji_polos'] as $k) {
            Setting::query()->where('key', 'approval_action_' . $k)->delete();
            \Illuminate\Support\Facades\Cache::forget('setting.approval_action_' . $k);
        }
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Approval::fakeRegistry(null);
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator', array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf ' . substr(uniqid(), -5), 'email' => 'apr_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function maker(): User
    {
        return $this->user('Staf Uji Pembuat Persetujuan');
    }

    private function as(User $u): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($u);
    }

    private function makeRequest(User $maker, array $payload = ['nilai' => 150000], ?float $amount = 150000, string $key = 'uji_nominal'): ApprovalRequest
    {
        $this->as($maker);
        return Approval::request($key, null, 'Uji potong Rp 150.000', $payload, $amount, 'Pelanggan komplain');
    }

    // ── needsApproval ────────────────────────────────────────────────────────

    public function test_needs_approval_saklar_ambang_dan_penyetuju(): void
    {
        $maker = $this->maker();
        $admin = $this->user();
        $supervisor = $this->user('Supervisor Uji Persetujuan', ['approvals.index', 'approvals.index.edit']);

        $this->assertTrue(Approval::needsApproval('uji_nominal', 150000, $maker));
        $this->assertTrue(Approval::needsApproval('uji_nominal', 100000, $maker));   // = ambang → perlu
        $this->assertFalse(Approval::needsApproval('uji_nominal', 99999, $maker));   // di bawah ambang
        $this->assertTrue(Approval::needsApproval('uji_nominal', null, $maker));     // nilai tak terukur → perlu
        $this->assertFalse(Approval::needsApproval('uji_nominal', 150000, $admin));  // Administrator = penyetuju
        $this->assertFalse(Approval::needsApproval('uji_nominal', 150000, $supervisor));
        $this->assertFalse(Approval::needsApproval('tidak_ada', 150000, $maker));    // aksi tak terdaftar

        // Aksi default_on=false → mati sampai dinyalakan; tanpa ambang → selalu perlu.
        $this->assertFalse(Approval::needsApproval('uji_polos', null, $maker));
        Setting::set('approval_action_uji_polos', '1');
        $this->assertTrue(Approval::needsApproval('uji_polos', null, $maker));

        // Ambang 0 → semua nilai > 0.
        Setting::set('approval_threshold_uji_nominal', '0');
        $this->assertTrue(Approval::needsApproval('uji_nominal', 1, $maker));
        $this->assertFalse(Approval::needsApproval('uji_nominal', 0, $maker));

        // Aksi dimatikan / fitur dimatikan.
        Setting::set('approval_action_uji_nominal', '0');
        $this->assertFalse(Approval::needsApproval('uji_nominal', 150000, $maker));
        Setting::set('approval_action_uji_nominal', '1');
        Setting::set('approval_enabled', '0');
        $this->assertFalse(Approval::needsApproval('uji_nominal', 150000, $maker));
        $this->assertFalse(Approval::needsApproval('uji_polos', null, $maker));

        // User null → pakai user login.
        Setting::set('approval_enabled', '1');
        $this->as($maker);
        $this->assertTrue(Approval::needsApproval('uji_nominal', 150000));
    }

    // ── request / approve ───────────────────────────────────────────────────

    public function test_request_dedup_dan_notifikasi_penyetuju(): void
    {
        $admin = $this->user();
        $maker = $this->maker();
        $r = $this->makeRequest($maker);

        $this->assertSame('pending', $r->status);
        $this->assertSame((int) $maker->id, (int) $r->requested_by);
        $this->assertSame($maker->name, $r->requested_name);
        $this->assertSame(150000, (int) $r->payloadValue('nilai'));
        $this->assertSame('Pelanggan komplain', $r->reason);
        $this->assertSame(0, FakeApprovalHandler::$executed);

        // Permintaan identik → tidak dobel.
        $again = $this->makeRequest($maker);
        $this->assertSame($r->id, $again->id);
        $other = $this->makeRequest($maker, ['nilai' => 200000], 200000);
        $this->assertNotSame($r->id, $other->id);

        $this->assertSame(1, DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $admin->id)->where('type', 'approval_request')->where('url', 'like', '%/persetujuan/' . $r->id)->count());
        $this->assertSame(0, DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $maker->id)->where('type', 'approval_request')->count());
    }

    public function test_setujui_menjalankan_handler_dan_mengabari_pembuat(): void
    {
        $admin = $this->user();
        $maker = $this->maker();
        $r = $this->makeRequest($maker);

        // Pembuat tidak boleh menyetujui sendiri (walau ia penyetuju) & staf biasa tidak berhak.
        try {
            Approval::approve($r, $maker);
            $this->fail('Pembuat seharusnya tidak boleh menyetujui.');
        } catch (ApprovalException $e) {
            $this->assertStringContainsString('sendiri', $e->getMessage());
        }
        $this->assertSame(0, FakeApprovalHandler::$executed);

        $msg = Approval::approve($r, $admin, 'Oke, sudah dicek');
        $this->assertSame('Uji dijalankan: 150000', $msg);
        $this->assertSame(1, FakeApprovalHandler::$executed);
        $r->refresh();
        $this->assertSame('executed', $r->status);
        $this->assertSame((int) $admin->id, (int) $r->decided_by);
        $this->assertSame('Oke, sudah dicek', $r->decision_note);
        $this->assertNotNull($r->executed_at);
        $this->assertSame('Uji dijalankan: 150000', $r->result_message);
        $this->assertSame(1, DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $maker->id)->where('type', 'approval_decision')->count());

        // Kedua kali → ditolak, handler tidak jalan lagi.
        $this->expectException(ApprovalException::class);
        try {
            Approval::approve($r, $admin);
        } finally {
            $this->assertSame(1, FakeApprovalHandler::$executed);
        }
    }

    public function test_handler_gagal_menandai_failed_dan_rollback(): void
    {
        $admin = $this->user();
        $r = $this->makeRequest($this->maker());
        FakeApprovalHandler::$failWith = 'Invoice sudah lunas.';

        $msg = Approval::approve($r, $admin);
        $this->assertStringContainsString('Invoice sudah lunas.', $msg);
        $this->assertSame('failed', $r->status);
        $this->assertSame('Invoice sudah lunas.', $r->error);
        $this->assertNull($r->executed_at);
        // Tulisan handler sebelum melempar ikut di-rollback.
        $this->assertSame(0, Setting::query()->where('key', 'approval_uji_jejak')->count());
    }

    public function test_tolak_wajib_alasan_dan_batal_hanya_pembuat(): void
    {
        $admin = $this->user();
        $maker = $this->maker();
        $r = $this->makeRequest($maker);

        try {
            Approval::reject($r, $admin, '  ');
            $this->fail('Alasan kosong seharusnya ditolak.');
        } catch (ApprovalException) {}
        Approval::reject($r, $admin, 'Diskon terlalu besar');
        $this->assertSame('rejected', $r->status);
        $this->assertSame('Diskon terlalu besar', $r->decision_note);
        $this->assertSame(0, FakeApprovalHandler::$executed);

        $r2 = $this->makeRequest($maker, ['nilai' => 300000], 300000);
        try {
            Approval::cancel($r2, $admin);
            $this->fail('Selain pembuat seharusnya tidak boleh membatalkan.');
        } catch (ApprovalException) {}
        Approval::cancel($r2, $maker);
        $this->assertSame('cancelled', $r2->status);
        try {
            Approval::approve($r2, $admin);
            $this->fail('Permintaan dibatalkan tidak boleh disetujui.');
        } catch (ApprovalException) {}
        $this->assertSame(0, FakeApprovalHandler::$executed);
    }

    public function test_kedaluwarsa_lewat_command(): void
    {
        $maker = $this->maker();
        $old = $this->makeRequest($maker);
        $fresh = $this->makeRequest($maker, ['nilai' => 120000], 120000);
        DB::connection(self::CONN)->table('approval_requests')->where('id', $old->id)->update(['created_at' => now()->subHours(73)]);

        $this->assertSame(0, Artisan::call('approval:expire'));
        $this->assertSame('expired', $old->fresh()->status);
        $this->assertSame('pending', $fresh->fresh()->status);
        $this->assertSame(1, DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $maker->id)->where('type', 'approval_decision')->count());

        // Idempoten.
        $this->assertSame(0, Approval::expirePending());
    }

    public function test_pending_response_web_dan_json(): void
    {
        $r = $this->makeRequest($this->maker());

        $web = Approval::pendingResponse($r);
        $this->assertTrue($web->isRedirection());
        $this->assertSame("Menunggu persetujuan atasan (#{$r->id})", session('success'));

        $this->app->instance('request', Request::create('/uji', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
        $json = Approval::pendingResponse($r);
        $data = json_decode((string) $json->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertTrue($data['pending_approval']);
        $this->assertSame($r->id, $data['approval_id']);
        $this->assertSame("Menunggu persetujuan atasan (#{$r->id})", $data['message']);
    }

    public function test_wa_penyetuju_opsional(): void
    {
        $wa = new FakeApprovalWhatsapp();
        $this->instance(WhatsappService::class, $wa);
        Setting::set('whatsapp_enabled', '1');
        WhatsappGateway::query()->update(['is_default' => false]);
        WhatsappGateway::create([
            'name' => 'Fonnte Uji Persetujuan', 'provider' => 'fonnte', 'api_url' => 'https://wa-approval.example.test/send',
            'api_key' => 'tes', 'is_active' => true, 'is_default' => true,
        ]);
        Setting::set('approval_wa_numbers', '081234567890');

        $r = $this->makeRequest($this->maker());
        $this->assertCount(1, $wa->sent);
        $this->assertStringContainsString('Permintaan Persetujuan #' . $r->id, $wa->sent[0]['message']);
        $this->assertStringContainsString('Aksi Uji Nominal', $wa->sent[0]['message']);
    }

    // ── Halaman ──────────────────────────────────────────────────────────────

    public function test_halaman_admin_setujui_tolak_pengaturan_dan_izin(): void
    {
        $admin = $this->user();
        $maker = $this->maker();
        $r = $this->makeRequest($maker);
        $r2 = $this->makeRequest($maker, ['nilai' => 250000], 250000);

        $this->as($admin);
        $this->get(route('approvals.index'))->assertOk()->assertSee('Uji potong Rp 150.000');
        $this->get(route('approvals.show', $r->id))->assertOk()->assertSee('Nilai uji')->assertSee('Pelanggan komplain');
        $this->post(route('approvals.approve', $r->id), ['decision_note' => 'ok'])->assertSessionHas('success');
        $this->assertSame('executed', $r->fresh()->status);
        $this->post(route('approvals.reject', $r2->id), [])->assertSessionHasErrors('decision_note');
        $this->post(route('approvals.reject', $r2->id), ['decision_note' => 'Tidak sesuai SOP'])->assertSessionHas('success');
        $this->assertSame('rejected', $r2->fresh()->status);
        $this->get(route('approvals.index', ['status' => 'history']))->assertOk()->assertSee('Ditolak');
        $this->get(route('approvals.show', $r2->id))->assertOk()->assertSee('Tidak sesuai SOP');
        $this->get(route('approvals.index', ['tab' => 'settings']))->assertOk()->assertSee('Aksi Uji Nominal');

        $this->post(route('approvals.settings.update'), [
            'approval_enabled' => '1', 'approval_expire_hours' => 48, 'approval_wa_numbers' => '081200000000',
            'actions' => ['uji_nominal' => ['on' => '1', 'threshold' => 50000], 'uji_polos' => []],
        ])->assertSessionHas('success');
        $s = Approval::settings();
        $this->assertSame(48, $s['approval_expire_hours']);
        $this->assertSame(50000.0, $s['actions']['uji_nominal']['threshold']);
        $this->assertTrue($s['actions']['uji_nominal']['enabled']);
        $this->assertFalse($s['actions']['uji_polos']['enabled']);

        // Staf tanpa izin: kotak masuk ditolak, Permintaan Saya boleh (hanya miliknya) + batalkan.
        $r3 = $this->makeRequest($maker, ['nilai' => 400000], 400000);
        $this->as($maker);
        $this->get(route('approvals.index'))->assertRedirect(route('dashboard'));
        $this->get(route('approval-mine.index'))->assertOk()->assertSee('Uji potong Rp 150.000');
        $this->get(route('approval-mine.show', $r3->id))->assertOk();
        $this->post(route('approval-mine.cancel', $r3->id))->assertSessionHas('success');
        $this->assertSame('cancelled', $r3->fresh()->status);

        $otherMaker = $this->user('Staf Uji Pembuat Lain');
        $this->as($otherMaker);
        $this->get(route('approval-mine.show', $r3->id))->assertNotFound();

        // Izin lihat saja → tidak bisa menyetujui.
        $r4 = $this->makeRequest($maker, ['nilai' => 500000], 500000);
        $this->as($this->user('Staf Uji Lihat Persetujuan', ['approvals.index']));
        $this->get(route('approvals.index'))->assertOk();
        $this->post(route('approvals.approve', $r4->id));
        $this->assertSame('pending', $r4->fresh()->status);
        $this->assertSame(1, FakeApprovalHandler::$executed);
    }

    public function test_modul_aplikasi_staf(): void
    {
        $admin = $this->user();
        $r = $this->makeRequest($this->maker());

        $this->assertSame(ApprovalInboxModule::class, Registry::map()['approvals'] ?? null);
        $m = new ApprovalInboxModule();
        $req = Request::create('/api/staff/m/approvals', 'GET');
        $m->bind($admin, $req);
        $this->assertTrue($m->canView($admin));
        $this->assertTrue($m->canWrite($admin));
        $this->assertSame('approvals.index', $m->permission());
        $model = $m->query($admin, $req)->findOrFail($r->id);
        $this->assertStringContainsString('Uji potong Rp 150.000', $m->row($model)['title']);
        $detail = $m->detail($model);
        $this->assertSame('Nilai uji', $detail['sections'][0]['fields'][0]['label'] ?? null);
        $this->assertSame('approvals.approve', $m->action('setujui')?->routeName());
        $this->assertSame('approvals.reject', $m->action('tolak')?->routeName());
        $this->assertTrue($m->action('setujui')->isVisible($model, $admin));
        $this->assertSame('ok', $m->action('tolak')->buildInput($model, ['decision_note' => 'ok'])['decision_note']);

        // Lewat JSON (seperti WebProxy aplikasi): respons success + status.
        $this->as($admin);
        $this->postJson(route('approvals.approve', $r->id))->assertOk()->assertJson(['success' => true, 'status' => 'executed']);
    }
}

/** Handler tiruan: mencatat eksekusi; $failWith → menulis jejak lalu melempar (untuk uji rollback). */
class FakeApprovalHandler implements ApprovalHandler
{
    public static int $executed = 0;
    public static ?string $failWith = null;

    public static function reset(): void
    {
        self::$executed = 0;
        self::$failWith = null;
    }

    public function label(): string
    {
        return 'Aksi Uji';
    }

    public function describe(ApprovalRequest $r): array
    {
        return ['Nilai uji' => 'Rp ' . number_format((float) $r->payloadValue('nilai'), 0, ',', '.')];
    }

    public function execute(ApprovalRequest $r): string
    {
        if (self::$failWith !== null) {
            Setting::query()->create(['key' => 'approval_uji_jejak', 'value' => '1', 'label' => 'uji', 'type' => 'text', 'group' => 'uji']);
            throw new ApprovalException(self::$failWith);
        }
        self::$executed++;
        return 'Uji dijalankan: ' . (int) $r->payloadValue('nilai');
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeApprovalWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message];
        return true;
    }
}
