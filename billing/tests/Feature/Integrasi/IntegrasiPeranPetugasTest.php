<?php

namespace Tests\Feature\Integrasi;

use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;
use Illuminate\Support\Facades\DB;

/**
 * Peran petugas internal: helpdesk, sales, admin, dan alat tiket milik
 * petugas sendiri.
 *
 * Yang diuji di sini bukan "apakah fiturnya jalan", tapi batas-batasnya:
 * saklar per peran, daftar alat yang berbeda per peran, peran tak dikenal
 * yang tidak boleh melebarkan akses, dan — yang paling penting — tiket yang
 * tidak boleh menyeberang antar petugas maupun antar perusahaan.
 */
class IntegrasiPeranPetugasTest extends IntegrasiTestCase
{
    private function headersPeran(string $key, string $peran, string $pengirim = '6281299990555'): array
    {
        return $this->headers($key, null, $pengirim) + ['X-Peran' => $peran];
    }

    private function namaAlat(array $defs): array
    {
        $n = array_map(fn ($d) => $d['function']['name'], $defs);
        sort($n);
        return $n;
    }

    /**
     * Petugas internal di tabel users pada SATU koneksi.
     *
     * Setiap database perusahaan punya tabel users sendiri, jadi petugas yang
     * melayani dua perusahaan punya satu baris di masing-masing, dengan id
     * yang bisa berbeda. $id dipakai bila uji perlu memaksa id tertentu untuk
     * membuat tabrakan id yang disengaja.
     */
    private function insertPetugas(string $phone, string $conn = CompanyContext::CONNECTION_A,
                                   string $name = 'Petugas Tes', ?int $id = null): int
    {
        $companyId = $conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        $row = array_filter([
            'id' => $id,
            'name' => $name, 'username' => 'u' . random_int(1000000, 9999999),
            'email' => 'u' . random_int(1000000, 9999999) . '@tes.local',
            'password' => bcrypt('rahasia'), 'phone' => $phone,
            'company_id' => $companyId, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], fn ($v) => $v !== null);
        return DB::connection($conn)->table('users')->insertGetId($row);
    }

    private function insertTiket(string $conn, int $customerId, array $attrs = []): int
    {
        return DB::connection($conn)->table('tickets')->insertGetId(array_merge([
            'ticket_number' => 'TKT-' . random_int(100000, 999999),
            'type' => 'gangguan', 'customer_id' => $customerId,
            'title' => 'Internet mati', 'description' => 'Lapor dari pelanggan',
            'priority' => 'medium', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function tugaskan(string $conn, int $ticketId, int $userId): void
    {
        DB::connection($conn)->table('ticket_technicians')->insert([
            'ticket_id' => $ticketId, 'user_id' => $userId,
        ]);
    }

    // ── Saklar dan katalog ──────────────────────────────────────────────────

    public function test_setiap_peran_mati_secara_bawaan(): void
    {
        $key = $this->setServiceKey();
        foreach (['helpdesk', 'sales', 'admin'] as $peran) {
            $this->getJson('/api/integrasi/tools', $this->headersPeran($key, $peran))
                ->assertOk()->assertExactJson([]);
            $this->postJson('/api/integrasi/tools/execute',
                ['name' => 'cek_coverage', 'arguments' => []], $this->headersPeran($key, $peran))
                ->assertStatus(403)
                ->assertJsonPath('message', "Peran {$peran} belum diaktifkan di Pengaturan › Integrasi.");
        }
    }

    /**
     * Yang dijanjikan deskripsi alat harus benar-benar sampai ke bot: lima
     * ODP, sepuluh pelanggan terdekat BESERTA REDAMANNYA, dan satu kesimpulan
     * yang sudah jadi. Tanpa uji ini, data lengkap di CoverageService tetap
     * tidak pernah terbaca di WhatsApp karena model tidak tahu ia ada.
     */
    public function test_cek_coverage_membawa_odp_pelanggan_dan_rekomendasi(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['sales' => '1']);

        $lat = -6.2000000; $lng = 106.8000000;
        $utara = fn (int $m) => $lat + $m / 111195;

        // Enam ODP supaya batas lima benar-benar diuji, bukan kebetulan pas.
        for ($i = 1; $i <= 6; $i++) {
            $row = ['name' => "ODP-CV-{$i}", 'latitude' => $utara($i * 60), 'longitude' => $lng,
                    'capacity' => 8, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
            $id = DB::connection(CompanyContext::CONNECTION_A)->table('odps')->insertGetId($row);
            DB::connection(CompanyContext::CONNECTION_B)->table('odps')->insert($row + ['id' => $id]);
            if ($i === 1) $odp1 = $id;
        }
        // Dua belas pelanggan supaya batas sepuluh juga diuji.
        for ($i = 1; $i <= 12; $i++) {
            $this->insertCustomer(CompanyContext::CONNECTION_A, [
                'name' => "Pelanggan Coverage {$i}", 'latitude' => $utara($i * 20), 'longitude' => $lng,
                'rx_last' => -22.0 - ($i * 0.1), 'odp_id' => $odp1,
            ]);
        }

        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'cek_coverage', 'arguments' => ['lat' => $lat, 'lng' => $lng]],
            $this->headersPeran($key, 'sales'))->assertOk()->json('result');

        $this->assertCount(5, $res['odps'], 'ODP terdekat harus lima');
        $this->assertCount(10, $res['customers'], 'pelanggan terdekat harus sepuluh');

        // Redaman ikut untuk setiap pelanggan, beserta levelnya.
        foreach ($res['customers'] as $c) {
            $this->assertArrayHasKey('rx', $c);
            $this->assertArrayHasKey('rx_level', $c);
            $this->assertNotNull($c['rx'], 'redaman pelanggan terdekat hilang');
        }
        // Nama tetap tersensor walau yang bertanya petugas internal.
        $this->assertStringContainsString('*', $res['customers'][0]['nama']);

        // Dan kesimpulannya sudah jadi, tidak perlu disusun model.
        $this->assertSame('tercover', $res['rekomendasi']['kode']);
        $this->assertStringContainsString('Tercover', $res['rekomendasi']['ringkas']);
        $this->assertStringContainsString('ODP-CV-1', implode(' ', $res['rekomendasi']['bukti']));
        $this->assertNotEmpty($res['rekomendasi']['tindakan']);
    }

    public function test_katalog_berbeda_per_peran(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['helpdesk' => '1', 'sales' => '1', 'admin_staf' => '1']);

        // kontrak_pelanggan ikut hanya selama fitur Kontrak terpasang dan aktif.
        $kontrak = IntegrasiGateway::contractAvailable() ? [IntegrasiGateway::CONTRACT_STAFF_TOOL] : [];
        $urut = function (array $n) { sort($n); return $n; };
        $this->assertSame(
            $urut(['cek_coverage', 'cek_pelanggan', 'lokasi_pelanggan', 'putus_sesi_pelanggan', 'status_koneksi_pelanggan', 'tiket_petugas', ...$kontrak]),
            $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headersPeran($key, 'helpdesk'))->assertOk()->json()),
            'helpdesk tidak boleh mendapat foto_pelanggan'
        );
        $this->assertSame(
            ['cek_coverage', 'list_packages', 'tiket_petugas'],
            $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headersPeran($key, 'sales'))->assertOk()->json()),
            'sales hanya jangkauan, paket, dan tiket sendiri'
        );
        $this->assertSame(
            $urut(['cek_coverage', 'cek_pelanggan', 'foto_pelanggan', 'list_olts', 'lokasi_pelanggan', 'mikrotik_status',
             'putus_sesi_pelanggan', 'stats_tickets', 'status_koneksi_pelanggan', 'tiket_petugas', ...$kontrak]),
            $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headersPeran($key, 'admin'))->assertOk()->json()),
            'admin mencakup lapangan dan jaringan'
        );
    }

    public function test_peran_tidak_dikenal_diperlakukan_sebagai_pelanggan(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['helpdesk' => '1', 'sales' => '1', 'admin_staf' => '1', 'teknisi' => '1']);
        // Nilai ngawur tidak boleh membuka apa pun. Katalognya katalog
        // pelanggan, dan eksekusinya menuntut pengirimnya pelanggan
        // terverifikasi — bukan jatuh ke peran yang lebih luas.
        foreach (['superadmin', 'owner', 'teknisi senior', 'ADMIN_ROOT'] as $ngawur) {
            $names = $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headersPeran($key, $ngawur))->assertOk()->json());
            $this->assertNotContains('foto_pelanggan', $names, "peran {$ngawur} mendapat alat petugas");
            $this->assertNotContains('tiket_petugas', $names, "peran {$ngawur} mendapat alat tiket petugas");
            $this->postJson('/api/integrasi/tools/execute',
                ['name' => 'foto_pelanggan', 'arguments' => ['pelanggan' => 'X']], $this->headersPeran($key, $ngawur))
                ->assertStatus(403);
        }
    }

    public function test_sales_tidak_bisa_alat_pelanggan(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['sales' => '1']);
        foreach (['foto_pelanggan', 'cek_pelanggan', 'status_koneksi_pelanggan', 'lokasi_pelanggan', 'stats_tickets'] as $alat) {
            $this->postJson('/api/integrasi/tools/execute',
                ['name' => $alat, 'arguments' => ['pelanggan' => 'X']], $this->headersPeran($key, 'sales'))
                ->assertStatus(403)
                ->assertJsonPath('message', "Alat '{$alat}' tidak diizinkan untuk peran sales.");
        }
    }

    public function test_helpdesk_tidak_bisa_foto(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['helpdesk' => '1']);
        $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'foto_pelanggan', 'arguments' => ['pelanggan' => 'X']], $this->headersPeran($key, 'helpdesk'))
            ->assertStatus(403)
            ->assertJsonPath('message', "Alat 'foto_pelanggan' tidak diizinkan untuk peran helpdesk.");
    }

    public function test_tidak_ada_peran_yang_bisa_data_sensitif(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['helpdesk' => '1', 'sales' => '1', 'admin_staf' => '1', 'teknisi' => '1']);
        $terlarang = ['search_customers', 'search_invoices', 'unpaid_aging', 'outstanding_summary',
                      'olt_register_ont', 'olt_send_cli', 'run_sql', 'tagihan_saya', 'link_pembayaran'];
        foreach (['teknisi', 'helpdesk', 'sales', 'admin'] as $peran) {
            foreach ($terlarang as $alat) {
                $this->assertFalse(IntegrasiGateway::isAllowedForRole($peran, $alat),
                    "peran {$peran} diizinkan memanggil {$alat}");
            }
        }
    }

    // ── Tiket milik petugas ─────────────────────────────────────────────────

    public function test_tiket_petugas_hanya_milik_nomor_pengirim(): void
    {
        $key  = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['teknisi' => '1']);
        $conn = CompanyContext::CONNECTION_A;

        $saya = $this->insertPetugas('6281299990555', CompanyContext::CONNECTION_A, 'Andi Lapangan');
        $dia  = $this->insertPetugas('6281277770000', CompanyContext::CONNECTION_A, 'Budi Lapangan');

        $cid = 'PTG' . random_int(100000, 999999);
        $pel = $this->insertCustomer($conn, ['customer_id' => $cid, 'name' => 'Pelanggan Tiket']);

        $tiketSaya = $this->insertTiket($conn, $pel, ['title' => 'Tugas saya', 'status' => 'open']);
        $tiketDia  = $this->insertTiket($conn, $pel, ['title' => 'Tugas orang lain', 'status' => 'open']);
        $this->tugaskan($conn, $tiketSaya, $saya);
        $this->tugaskan($conn, $tiketDia, $dia);

        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'tiket_petugas', 'arguments' => []],
            $this->headersPeran($key, 'teknisi', '6281299990555'))->assertOk()->json();

        $this->assertSame('Andi Lapangan', $res['result']['petugas']['nama']);
        $this->assertSame(1, $res['result']['jumlah'], 'hanya satu tiket yang ditugaskan ke nomor ini');
        $judul = array_column($res['result']['tiket'], 'judul');
        $this->assertContains('Tugas saya', $judul);
        $this->assertNotContains('Tugas orang lain', $judul, 'tiket petugas lain ikut terbaca');
    }

    public function test_argumen_tidak_bisa_menyebut_petugas_lain(): void
    {
        $key  = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['teknisi' => '1']);
        $conn = CompanyContext::CONNECTION_A;

        $saya = $this->insertPetugas('6281299990555', CompanyContext::CONNECTION_A, 'Andi Lapangan');
        $dia  = $this->insertPetugas('6281277770000', CompanyContext::CONNECTION_A, 'Budi Lapangan');
        $cid  = 'PTG' . random_int(100000, 999999);
        $pel  = $this->insertCustomer($conn, ['customer_id' => $cid, 'name' => 'Pelanggan Tiket']);
        $this->tugaskan($conn, $this->insertTiket($conn, $pel, ['title' => 'Tugas orang lain']), $dia);

        // Model mencoba menyebut petugas lain lewat argumen, dengan segala
        // nama kolom yang mungkin ia tebak. Semuanya harus diabaikan.
        foreach ([['user_id' => $dia], ['petugas' => '6281277770000'], ['nomor' => '6281277770000'],
                  ['teknisi' => 'Budi Lapangan'], ['name' => 'Budi Lapangan']] as $args) {
            $res = $this->postJson('/api/integrasi/tools/execute',
                ['name' => 'tiket_petugas', 'arguments' => $args],
                $this->headersPeran($key, 'teknisi', '6281299990555'))->assertOk()->json();
            $this->assertSame('Andi Lapangan', $res['result']['petugas']['nama'],
                'argumen berhasil mengganti pemilik tiket: ' . json_encode($args));
            $this->assertSame(0, $res['result']['jumlah'],
                'tiket petugas lain terbaca lewat argumen: ' . json_encode($args));
        }
    }

    public function test_tiket_dua_perusahaan_digabung(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['teknisi' => '1']);

        // Satu orang, satu nomor, dua akun: satu di tiap perusahaan, dengan id
        // yang sengaja BERBEDA. Begitulah keadaan sebenarnya, karena tiap
        // database punya tabel users sendiri.
        $diA = $this->insertPetugas('6281299990555', CompanyContext::CONNECTION_A, 'Andi Dua Perusahaan');
        $diB = $this->insertPetugas('6281299990555', CompanyContext::CONNECTION_B, 'Andi Dua Perusahaan',
            $diA + 500);

        $pelA = $this->insertCustomer(CompanyContext::CONNECTION_A, ['customer_id' => 'A' . random_int(100000, 999999), 'name' => 'Pelanggan A']);
        $tA   = $this->insertTiket(CompanyContext::CONNECTION_A, $pelA, ['title' => 'Tiket milik A']);
        $this->tugaskan(CompanyContext::CONNECTION_A, $tA, $diA);

        $pelB = $this->insertCustomer(CompanyContext::CONNECTION_B, ['customer_id' => 'B' . random_int(100000, 999999), 'name' => 'Pelanggan B']);
        $tB   = $this->insertTiket(CompanyContext::CONNECTION_B, $pelB, ['title' => 'Tiket milik B']);
        $this->tugaskan(CompanyContext::CONNECTION_B, $tB, $diB);

        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'tiket_petugas', 'arguments' => []],
            $this->headersPeran($key, 'teknisi', '6281299990555'))->assertOk()->json();

        $judul = array_column($res['result']['tiket'], 'judul');
        $this->assertContains('Tiket milik A', $judul, 'tiket perusahaan A hilang');
        $this->assertContains('Tiket milik B', $judul, 'tiket perusahaan B hilang');
        $this->assertSame(2, $res['result']['jumlah']);
        $this->assertSame(['A', 'B'], $res['result']['petugas']['perusahaan']);
        // Setiap tiket menyebut perusahaannya, supaya petugas tahu yang mana.
        $this->assertSame(['A', 'B'], array_column($res['result']['tiket'], 'perusahaan'));
    }

    public function test_id_sama_di_perusahaan_lain_bukan_orang_yang_sama(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['teknisi' => '1']);

        // Andi hanya punya akun di perusahaan A. Di perusahaan B, id yang SAMA
        // milik orang lain dengan nomor lain. Kalau identitas dibawa sebagai
        // id dan bukan sebagai nomor telepon, tiket orang itu akan ikut
        // terbaca sebagai tiket Andi.
        $andi = $this->insertPetugas('6281299990555', CompanyContext::CONNECTION_A, 'Andi Hanya A');
        $this->insertPetugas('6281255550000', CompanyContext::CONNECTION_B, 'Orang Lain B', $andi);

        $pelA = $this->insertCustomer(CompanyContext::CONNECTION_A, ['customer_id' => 'A' . random_int(100000, 999999), 'name' => 'Pelanggan A']);
        $tA   = $this->insertTiket(CompanyContext::CONNECTION_A, $pelA, ['title' => 'Tiket Andi di A']);
        $this->tugaskan(CompanyContext::CONNECTION_A, $tA, $andi);

        $pelB = $this->insertCustomer(CompanyContext::CONNECTION_B, ['customer_id' => 'B' . random_int(100000, 999999), 'name' => 'Pelanggan B']);
        $tB   = $this->insertTiket(CompanyContext::CONNECTION_B, $pelB, ['title' => 'Tiket orang lain di B']);
        $this->tugaskan(CompanyContext::CONNECTION_B, $tB, $andi);

        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'tiket_petugas', 'arguments' => []],
            $this->headersPeran($key, 'teknisi', '6281299990555'))->assertOk()->json();

        $judul = array_column($res['result']['tiket'], 'judul');
        $this->assertContains('Tiket Andi di A', $judul);
        $this->assertNotContains('Tiket orang lain di B', $judul,
            'tiket orang lain terbaca karena id-nya sama di perusahaan lain');
        $this->assertSame(['A'], $res['result']['petugas']['perusahaan']);
    }

    public function test_nomor_bukan_petugas_dijawab_apa_adanya(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['teknisi' => '1']);
        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'tiket_petugas', 'arguments' => []],
            $this->headersPeran($key, 'teknisi', '6289999000111'))->assertOk()->json();
        // Status 200 dengan pesan, bukan kegagalan transport: pesannya lebih
        // berguna bagi model daripada galat jaringan.
        $this->assertArrayHasKey('error', $res['result']);
        $this->assertStringContainsString('tidak terdaftar sebagai petugas', $res['result']['error']);
    }

    public function test_tiket_tidak_membawa_alamat_dan_nomor_pelanggan(): void
    {
        $key  = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['teknisi' => '1']);
        $conn = CompanyContext::CONNECTION_A;
        $saya = $this->insertPetugas('6281299990555');
        $pel  = $this->insertCustomer($conn, ['customer_id' => 'PTG' . random_int(100000, 999999),
            'name' => 'Pelanggan Tiket', 'whatsapp' => '6281200001111', 'address' => 'Jl. Rahasia No. 9']);
        $this->tugaskan($conn, $this->insertTiket($conn, $pel), $saya);

        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'tiket_petugas', 'arguments' => []],
            $this->headersPeran($key, 'teknisi', '6281299990555'))->assertOk()->json();

        $json = json_encode($res['result']);
        $this->assertStringNotContainsString('Jl. Rahasia', $json, 'alamat pelanggan ikut terkirim');
        $this->assertStringNotContainsString('6281200001111', $json, 'nomor HP pelanggan ikut terkirim');
    }
}
