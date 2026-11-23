<?php

namespace Tests\Feature;

use App\AppModules\Pelanggan\ContractModule;
use App\AppModules\Pelanggan\InstallationRequestModule;
use App\AppModules\Pelanggan\InstallationTicketModule;
use App\AppModules\Pelanggan\OnlineSignupModule;
use App\AppModules\Portal\TkInstallationDoneModule;
use App\AppModules\Portal\TkInstallationModule;
use App\AppModules\Registry;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\FieldIntegration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * INTEGRASI LAPANGAN: kartu/aksi Kontrak Digital di portal teknisi + modul native aplikasi staf
 * (Pendaftaran Online, Kontrak, aksi kontrak di tiket pemasangan). Fitur kontrak / pendaftaran online
 * opsional — modul & route tidak boleh error saat fitur mati/belum ada.
 * Semua tulisan DB di dalam transaksi (IntegrasiTestCase → di-rollback).
 */
class FieldIntegrationTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    protected function setUp(): void
    {
        parent::setUp();
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function contractReady(): bool
    {
        return class_exists(\App\Support\Features\Contract::class)
            && \App\Support\Features\Contract::ready(self::CONN);
    }

    private function teknisi(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Teknisi Kontrak', 'email' => 'tkk_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole(Role::on(self::CONN)->firstOrCreate(['name' => User::TEKNISI_ROLE, 'guard_name' => 'web']));
        return $u;
    }

    /** Tiket pemasangan yang pelanggannya sudah dibuat; $techId = teknisi yang ditugaskan (null = tidak ada). */
    private function installationTicket(?int $techId, array $customer = []): int
    {
        $cid = $this->insertCustomer(self::CONN, array_merge(['name' => 'Pelanggan Kontrak', 'whatsapp' => '081277770001'], $customer));
        $tid = DB::connection(self::CONN)->table('tickets')->insertGetId([
            'ticket_number' => 'TFI' . random_int(1000000, 9999999), 'type' => 'pemasangan', 'customer_id' => $cid,
            'title' => 'Pemasangan Tes Kontrak', 'priority' => 'medium', 'status' => 'in_progress',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($techId) {
            DB::connection(self::CONN)->table('ticket_technicians')->insert(['ticket_id' => $tid, 'user_id' => $techId]);
        }
        return $tid;
    }

    // ── Route ────────────────────────────────────────────────────────────────

    public function test_route_terdaftar(): void
    {
        foreach (['teknisi.tickets.contract.open', 'teknisi.tickets.contract.send',
                     'installation-tickets.contract.open', 'installation-tickets.contract.send'] as $name) {
            $this->assertTrue(Route::has($name), "Route {$name} belum terdaftar");
        }
        $this->assertSame('/teknisi/tiket/5/kontrak/kirim', route('teknisi.tickets.contract.send', 5, false));
        $this->assertSame('/installation-tickets/5/kontrak/buka', route('installation-tickets.contract.open', 5, false));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->post('/teknisi/tiket/1/kontrak/kirim')->assertRedirect();
        $this->post('/teknisi/tiket/1/kontrak/buka')->assertRedirect();
        $this->post('/installation-tickets/1/kontrak/kirim')->assertRedirect();
        $this->postJson('/teknisi/tiket/1/kontrak/kirim')->assertUnauthorized();
    }

    public function test_teknisi_lain_ditolak(): void
    {
        $tid = $this->installationTicket(null);
        $this->actingAs($this->teknisi());
        $this->postJson("/teknisi/tiket/{$tid}/kontrak/kirim")->assertForbidden();
    }

    public function test_fitur_kontrak_mati_404_dan_kartu_tidak_tampil(): void
    {
        Setting::set('contract_enabled', '0');
        $this->assertFalse(FieldIntegration::contractsEnabled());

        $u = $this->teknisi();
        $tid = $this->installationTicket($u->id);
        $this->actingAs($u);
        $this->postJson("/teknisi/tiket/{$tid}/kontrak/kirim")->assertNotFound();
        $this->postJson("/teknisi/tiket/{$tid}/kontrak/buka")->assertNotFound();

        $this->assertNull(FieldIntegration::contractCard(\App\Models\Customer::on(self::CONN)->first()));
        $keys = array_map(fn ($a) => $a->key(), (new TkInstallationModule())->actions());
        $this->assertNotContains('contract-send', $keys);
        $this->assertNotContains('contract-open', $keys);
        $fieldKeys = array_map(fn ($f) => $f->key(), (new TkInstallationModule())->detailFields());
        $this->assertNotContains('contract_sign_url', $fieldKeys);
    }

    public function test_fitur_kontrak_aktif_teknisi_buka_link_tanda_tangan(): void
    {
        if (!$this->contractReady()) {
            $this->markTestSkipped('Fitur/tabel Kontrak Digital belum ada di DB tes.');
        }
        Setting::set('contract_enabled', '1');
        Setting::set('whatsapp_enabled', '0');
        if (!DB::connection(self::CONN)->table('contract_templates')->where('is_active', true)->exists()) {
            DB::connection(self::CONN)->table('contract_templates')->insert([
                'name' => 'Tes', 'body' => "# Perjanjian\n\nNama: {nama_pelanggan}", 'is_default' => true, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->assertTrue(FieldIntegration::contractsEnabled());

        $u = $this->teknisi();
        $tid = $this->installationTicket($u->id);
        $this->actingAs($u);

        $res = $this->postJson("/teknisi/tiket/{$tid}/kontrak/buka")->assertOk();
        $this->assertStringContainsString('/kontrak/', (string) $res->json('url'));
        $cid = DB::connection(self::CONN)->table('tickets')->where('id', $tid)->value('customer_id');
        $this->assertSame(1, DB::connection(self::CONN)->table('customer_contracts')->where('customer_id', $cid)->count());

        // Buka lagi → kontrak yang sama (idempoten); kirim WA → tetap satu kontrak.
        $this->postJson("/teknisi/tiket/{$tid}/kontrak/buka")->assertOk()->assertJsonPath('url', $res->json('url'));
        $this->postJson("/teknisi/tiket/{$tid}/kontrak/kirim")->assertOk();
        $this->assertSame(1, DB::connection(self::CONN)->table('customer_contracts')->where('customer_id', $cid)->count());

        // Form web: buka → redirect ke halaman tanda tangan.
        $this->post("/teknisi/tiket/{$tid}/kontrak/buka")->assertRedirect($res->json('url'));

        // Kartu & aksi modul aplikasi.
        $card = FieldIntegration::contractCard(\App\Models\Customer::on(self::CONN)->findOrFail($cid));
        $this->assertNotNull($card);
        $this->assertSame($res->json('url'), $card['sign_url']);
        $keys = array_map(fn ($a) => $a->key(), (new TkInstallationModule())->actions());
        $this->assertContains('contract-send', $keys);
        $this->assertContains('contract-open', $keys);
    }

    // ── Modul aplikasi ──────────────────────────────────────────────────────

    public function test_modul_terdaftar_tanpa_error(): void
    {
        $map = Registry::map();
        $this->assertSame(OnlineSignupModule::class, $map['online-signups'] ?? null);
        $this->assertSame(ContractModule::class, $map['contracts'] ?? null);
        $this->assertContains('online-signups', Registry::keysForRoute('installation-requests.index'));
        $this->assertSame(['installation-requests', 'online-signups'],
            array_column(Registry::siblings('installation-requests'), 'key'));

        // Definisi (field/filter/aksi) bisa dibangun baik fitur aktif maupun mati.
        foreach (['0', '1'] as $on) {
            Setting::set('contract_enabled', $on);
            foreach ([new OnlineSignupModule(), new ContractModule(), new InstallationRequestModule(),
                         new InstallationTicketModule(), new TkInstallationModule(), new TkInstallationDoneModule()] as $m) {
                $this->assertIsArray($m->listFields());
                $this->assertIsArray($m->detailFields());
                $this->assertIsArray($m->filters());
                $this->assertIsArray($m->actions());
                $this->assertNotSame('', $m->permission());
            }
        }
        $this->assertSame('installation-requests.index', (new OnlineSignupModule())->permission());
        $this->assertSame('contracts.index', (new ContractModule())->permission());
    }

    public function test_modul_tersembunyi_bila_fitur_belum_siap(): void
    {
        $admin = User::on(self::CONN)->findOrFail(DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Admin FI', 'email' => 'afi_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $admin->assignRole(Role::on(self::CONN)->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']));

        $this->assertSame(FieldIntegration::signupReady(), (new OnlineSignupModule())->canView($admin));
        $this->assertSame(FieldIntegration::contractsReady(), (new ContractModule())->canView($admin));
        $this->assertTrue((new InstallationRequestModule())->canView($admin));
    }

    public function test_helper_pendaftaran_online_aman(): void
    {
        $r = new \App\Models\InstallationRequest(['name' => 'Calon', 'whatsapp' => '0812', 'status' => 'pending']);
        $this->assertIsArray(FieldIntegration::timeline($r));
        $this->assertSame('Tercover', FieldIntegration::coverageLabel('tercover'));
        $this->assertNull(FieldIntegration::coverageLabel(null));
        $row = (new OnlineSignupModule())->row($r);
        $this->assertSame('Calon', $row['title']);
    }
}
