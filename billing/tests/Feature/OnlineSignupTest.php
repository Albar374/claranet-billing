<?php

namespace Tests\Feature;

use App\Models\InstallationRequest;
use App\Models\Setting;
use App\Services\Signup\SignupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * PENDAFTARAN ONLINE: halaman publik /daftar, cek area (hanya kunci aman), kirim pendaftaran
 * (token lacak + guard duplikat + honeypot), halaman status (timeline) dan saklar signup_enabled.
 * WhatsApp dimatikan (whatsapp_enabled = 0) → tidak ada kiriman nyata. Data di-rollback per tes.
 */
class OnlineSignupTest extends IntegrasiTestCase
{
    private static bool $columnsReady = false;

    /** Kolom track_token/coverage_status ditambahkan SEBELUM transaksi tes (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$columnsReady) {
            $files = glob($app->databasePath('migrations/2026_11_23_120000_add_tracking_to_installation_requests.php')) ?: [];
            $original = DB::getDefaultConnection();
            try {
                DB::setDefaultConnection('mysql');
                foreach ($files as $f) (require $f)->up();
            } catch (\Throwable) {
                // biarkan; setUp akan men-skip bila kolom tetap tidak ada
            } finally {
                DB::setDefaultConnection($original);
            }
            self::$columnsReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        SignupService::resetCache();
        if (!Schema::connection('mysql')->hasColumn('installation_requests', 'track_token')) {
            $this->markTestSkipped('Kolom track_token belum ada di DB tes.');
        }
        Setting::set('signup_enabled', '1');
        Setting::set('whatsapp_enabled', '0');
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name'           => 'Calon Pelanggan Uji',
            'address'        => 'Jl. Uji Coba No. 7, RT 01/02',
            'whatsapp'       => '0812' . random_int(10000000, 99999999),
            'nik'            => '3201' . random_int(100000000000, 999999999999),
            'email'          => 'uji' . random_int(1000, 9999) . '@contoh.test',
            'maps_pin'       => '-6.200000,106.816666',
            'notes'          => 'Tes pendaftaran online',
            'captcha_answer' => 5,
            'website'        => '',
        ], $override);
    }

    private function submit(array $payload)
    {
        return $this->withSession(['req_captcha_a' => 2, 'req_captcha_b' => 3])
            ->postJson(route('signup.store'), $payload);
    }

    // ── Halaman ──────────────────────────────────────────────────────────────

    public function test_halaman_daftar_tampil(): void
    {
        $this->get('/daftar')
            ->assertOk()
            ->assertSee('Daftar Internet Online')
            ->assertSee('su-form', false)
            ->assertSee('Pilih paket internet')
            ->assertSee('name="website"', false); // honeypot

        $this->get(route('signup.lookup'))->assertOk()->assertSee('Cek Status Pendaftaran');
    }

    public function test_signup_dimatikan_halaman_ditutup(): void
    {
        Setting::set('signup_enabled', '0');

        $this->get(route('signup.form'))
            ->assertOk()
            ->assertSee('Pendaftaran online sedang ditutup')
            ->assertDontSee('su-form', false);

        $before = InstallationRequest::count();
        $this->submit($this->payload())->assertStatus(403)->assertJson(['success' => false]);
        $this->postJson(route('signup.check-area'), ['lat' => -6.2, 'lng' => 106.8])->assertStatus(403);
        $this->assertSame($before, InstallationRequest::count());
    }

    // ── Cek area ─────────────────────────────────────────────────────────────

    public function test_cek_area_hanya_mengembalikan_kunci_aman(): void
    {
        // ODP di dekat titik — namanya TIDAK boleh muncul di respons publik.
        try {
            DB::connection('mysql')->table('odps')->insert([
                'name' => 'ODP-RAHASIA-UJI', 'address' => 'Gang Rahasia', 'latitude' => -6.2001, 'longitude' => 106.8167,
                'capacity' => 8, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            // struktur odps berbeda → tes tetap memeriksa bentuk respons
        }

        $res = $this->postJson(route('signup.check-area'), ['lat' => -6.2, 'lng' => 106.816666])->assertOk();

        $json = $res->json();
        $keys = array_keys($json);
        sort($keys);
        $this->assertSame(['label', 'message', 'status'], $keys);
        $this->assertContains($json['status'], ['tercover', 'dekat', 'belum']);
        $res->assertDontSee('ODP-RAHASIA-UJI')->assertDontSee('Gang Rahasia')->assertDontSee('-6.2001');

        $this->postJson(route('signup.check-area'), ['lat' => 'abc'])->assertStatus(422)
            ->assertJsonStructure(['status', 'label', 'message']);
    }

    // ── Kirim pendaftaran ────────────────────────────────────────────────────

    public function test_kirim_pendaftaran_membuat_request_dengan_token(): void
    {
        $p = $this->payload();
        $res = $this->submit($p)->assertOk()->assertJson(['success' => true]);

        $this->assertStringContainsString('/daftar/status/', (string) $res->json('track_url'));

        $req = InstallationRequest::where('nik', $p['nik'])->first();
        $this->assertNotNull($req);
        $this->assertSame('pending', $req->status);
        $this->assertSame(40, strlen((string) $req->track_token));
        $this->assertSame('62' . substr($p['whatsapp'], 1), $req->whatsapp);
        $this->assertContains($req->coverage_status, ['tercover', 'dekat', 'belum']);
        $this->assertSame('#' . $req->id, $res->json('request_number'));
        $this->assertSame(route('signup.status', $req->track_token), $res->json('track_url'));
    }

    public function test_captcha_salah_ditolak(): void
    {
        $p = $this->payload(['captcha_answer' => 99]);
        $this->submit($p)->assertStatus(422)->assertJson(['success' => false])->assertJsonStructure(['captcha' => ['a', 'b']]);
        $this->assertFalse(InstallationRequest::where('nik', $p['nik'])->exists());
    }

    public function test_honeypot_terisi_tidak_disimpan(): void
    {
        $p = $this->payload(['website' => 'http://spam.example']);
        $this->submit($p)->assertOk()->assertJson(['success' => true]);
        $this->assertFalse(InstallationRequest::where('nik', $p['nik'])->exists());
    }

    public function test_duplikat_wa_dalam_24_jam_mengembalikan_link_lama(): void
    {
        $p = $this->payload();
        $first = $this->submit($p)->assertOk()->json();

        // Nomor sama, penulisan beda (62…) → tetap dianggap duplikat.
        $again = $this->submit(array_merge($this->payload(), ['whatsapp' => '62' . substr($p['whatsapp'], 1)]))
            ->assertOk()
            ->assertJson(['success' => true, 'duplicate' => true]);

        $this->assertSame($first['track_url'], $again->json('track_url'));
        $this->assertSame(1, InstallationRequest::whereIn('whatsapp', SignupService::whatsappVariants($p['whatsapp']))->count());
    }

    // ── Status ───────────────────────────────────────────────────────────────

    public function test_halaman_status_menampilkan_timeline(): void
    {
        $req = InstallationRequest::create([
            'name' => 'Budi Santoso', 'address' => 'Jl. Uji', 'whatsapp' => '6281200000001',
            'nik' => '320100000001', 'email' => 'budi@contoh.test', 'status' => 'pending',
        ]);
        $this->assertNotEmpty($req->track_token, 'Token lacak dibuat otomatis saat create.');

        $this->get(route('signup.status', $req->track_token))
            ->assertOk()
            ->assertSee('Pendaftaran diterima')
            ->assertSee('Survei lokasi')
            ->assertSee('Terpasang &amp; aktif', false)
            ->assertSee('data-current-stage="diterima"', false)
            ->assertSee('Bu** Sa*****')
            ->assertDontSee('Budi Santoso');

        $timeline = SignupService::timeline($req);
        $this->assertSame(['diterima', 'diverifikasi', 'survei', 'dijadwalkan', 'terpasang'], array_column($timeline, 'key'));
        $this->assertSame('diterima', SignupService::currentStage($req));

        $req->update(['status' => 'rejected']);
        $this->get(route('signup.status', $req->track_token))
            ->assertOk()
            ->assertSee('Pendaftaran tidak dapat diproses')
            ->assertSee('data-current-stage="ditolak"', false);

        $this->get('/daftar/status/' . str_repeat('x', 40))->assertNotFound();
    }

    public function test_cek_status_lewat_wa_dan_nomor_request(): void
    {
        $req = InstallationRequest::create([
            'name' => 'Sari', 'address' => 'Jl. Uji', 'whatsapp' => '6281200000002',
            'nik' => '320100000002', 'email' => 'sari@contoh.test', 'status' => 'pending',
        ]);

        $this->post(route('signup.lookup.submit'), ['whatsapp' => '081200000002', 'request_number' => '#' . $req->id])
            ->assertRedirect(route('signup.status', $req->fresh()->track_token));

        $this->from(route('signup.lookup'))
            ->post(route('signup.lookup.submit'), ['whatsapp' => '089999999999', 'request_number' => '#' . $req->id])
            ->assertRedirect(route('signup.lookup'))
            ->assertSessionHas('error');
    }
}
