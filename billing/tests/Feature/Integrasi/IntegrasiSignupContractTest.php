<?php

namespace Tests\Feature\Integrasi;

use App\Services\IntegrasiGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Alat MyAsistant untuk dua fitur opsional:
 *
 *  - Pendaftaran Online (calon pelanggan): link_pendaftaran, status_pendaftaran.
 *    Boleh dipanggil nomor yang BELUM pelanggan, tetapi status_pendaftaran
 *    hanya pernah membaca pendaftaran atas nomor X-Pengirim sendiri.
 *  - Kontrak Digital: kontrak_saya (pelanggan) dan kontrak_pelanggan
 *    (admin kantor / helpdesk), hanya selama Contract::enabled().
 *
 * Kedua fitur dibangun terpisah. Selama kelasnya belum ada (atau fiturnya
 * mati), yang diuji adalah bahwa alatnya TIDAK ada sama sekali; tes yang
 * butuh fiturnya hidup di-skip.
 */
class IntegrasiSignupContractTest extends IntegrasiTestCase
{
    private const PROSPEK = '6281299997001';
    private const ORANG_LAIN = '6281299997002';

    private function jalankan(string $key, string $name, string $pengirim, array $args = [], array $extra = [])
    {
        return $this->postJson('/api/integrasi/tools/execute', ['name' => $name, 'arguments' => $args],
            $this->headers($key, null, $pengirim) + $extra);
    }

    private function namaAlat(array $defs): array
    {
        return array_map(fn ($d) => $d['function']['name'], $defs);
    }

    private function perluSignup(): void
    {
        if (!IntegrasiGateway::signupAvailable()) {
            $this->markTestSkipped('Fitur Pendaftaran Online (SignupService / rute signup.form) belum terpasang.');
        }
    }

    private function perluKontrak(): void
    {
        $cls = \App\Support\Features\Contract::class;
        if (!class_exists($cls) || !$cls::ready('mysql') || !$cls::ready('mysql_b')) {
            $this->markTestSkipped('Tabel Kontrak Digital belum ada (migration belum dijalankan).');
        }
        // Saklar fitur default mati; nyalakan di dalam transaksi tes (di-rollback).
        \App\Models\Setting::set('contract_enabled', '1');
        $this->assertTrue(IntegrasiGateway::contractAvailable());
    }

    /** Insert mentah (tanpa observer notifikasi grup). */
    private function insertPendaftaran(array $attrs): int
    {
        $row = array_merge([
            'name'       => 'Calon Tes',
            'address'    => 'Jl. Daftar No. 1',
            'status'     => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs);
        if (Schema::connection('mysql')->hasColumn('installation_requests', 'track_token') && !isset($row['track_token'])) {
            $row['track_token'] = Str::random(40);
        }
        return DB::connection('mysql')->table('installation_requests')->insertGetId($row);
    }

    // ── Tanpa fitur: alatnya tidak ada ──────────────────────────────────────

    public function test_tanpa_fitur_pendaftaran_alatnya_tidak_ada(): void
    {
        if (IntegrasiGateway::signupAvailable()) {
            $this->markTestSkipped('Fitur Pendaftaran Online terpasang; kasus "tanpa fitur" tidak bisa diuji.');
        }
        $key = $this->setServiceKey();
        $names = $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk()->json());
        foreach (IntegrasiGateway::PUBLIC_TOOLS as $n) {
            $this->assertNotContains($n, $names);
            $this->jalankan($key, $n, self::PROSPEK)->assertStatus(403);
        }
    }

    public function test_tanpa_fitur_kontrak_alatnya_tidak_ada(): void
    {
        if (IntegrasiGateway::contractAvailable()) {
            $this->markTestSkipped('Fitur Kontrak aktif; kasus "tanpa fitur" tidak bisa diuji.');
        }
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['admin_staf' => '1', 'helpdesk' => '1']);

        $this->assertNotContains(IntegrasiGateway::CONTRACT_TOOL,
            $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk()->json()));
        foreach (['admin', 'helpdesk'] as $peran) {
            $this->assertNotContains(IntegrasiGateway::CONTRACT_STAFF_TOOL, IntegrasiGateway::roleTools($peran));
        }

        $this->insertCustomer('mysql', ['customer_id' => 'ZZKTR000', 'whatsapp' => '081299997010']);
        $this->jalankan($key, IntegrasiGateway::CONTRACT_TOOL, '6281299997010')->assertStatus(403);
    }

    // ── Pendaftaran ─────────────────────────────────────────────────────────

    public function test_link_pendaftaran_terbuka_untuk_nomor_yang_belum_pelanggan(): void
    {
        $this->perluSignup();
        $key = $this->setServiceKey();

        $names = $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk()->json());
        $this->assertContains('link_pendaftaran', $names);
        $this->assertContains('status_pendaftaran', $names);

        // Nomor ini bukan pelanggan, tapi alat calon pelanggan tetap jalan.
        $res = $this->jalankan($key, 'link_pendaftaran', self::PROSPEK)
            ->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('company', null)->assertJsonPath('customer_id', null)
            ->json('result');
        $this->assertSame(route('signup.form'), $res['link_pendaftaran']);
        $this->assertIsArray($res['paket']);
        foreach ($res['paket'] as $p) {
            $this->assertArrayHasKey('nama', $p);
            $this->assertArrayHasKey('harga', $p);
        }

        // Alat pelanggan lain tetap menuntut verifikasi.
        $this->jalankan($key, 'tagihan_saya', self::PROSPEK)
            ->assertStatus(403)->assertJsonPath('kode', 'belum_terverifikasi');
    }

    public function test_status_pendaftaran_hanya_milik_nomor_pengirim(): void
    {
        $this->perluSignup();
        $key = $this->setServiceKey();

        // Disimpan seperti diketik di formulir: 08… dengan pemisah.
        $this->insertPendaftaran(['name' => 'Budi Prospek', 'whatsapp' => '0812-9999-7001']);
        $this->insertPendaftaran(['name' => 'Orang Lain', 'whatsapp' => '081299997002', 'address' => 'Alamat Rahasia 9']);

        $res = $this->jalankan($key, 'status_pendaftaran', self::PROSPEK,
            // Argumen apa pun diabaikan: tidak bisa menyebut nomor lain.
            ['whatsapp' => self::ORANG_LAIN, 'nomor' => '081299997002'])
            ->assertOk()->json('result');

        $this->assertTrue($res['ditemukan']);
        $this->assertSame('Budi Prospek', $res['nama']);
        $json = json_encode($res);
        $this->assertStringNotContainsString('Orang Lain', $json);
        $this->assertStringNotContainsString('Alamat Rahasia', $json);
        $this->assertStringNotContainsString('Jl. Daftar', $json, 'alamat tidak ikut dikirim');
        foreach ($res['timeline'] ?? [] as $t) {
            $this->assertArrayHasKey('tahap', $t);
            $this->assertIsBool($t['selesai']);
        }
    }

    public function test_status_pendaftaran_kosong_menawarkan_link(): void
    {
        $this->perluSignup();
        $key = $this->setServiceKey();

        $res = $this->jalankan($key, 'status_pendaftaran', '6281299997099')->assertOk()->json('result');
        $this->assertFalse($res['ditemukan']);
        $this->assertSame(route('signup.form'), $res['link_pendaftaran']);
    }

    public function test_alat_pendaftaran_tidak_dibuka_untuk_peran_petugas(): void
    {
        $this->perluSignup();
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['admin_staf' => '1']);

        $this->jalankan($key, 'status_pendaftaran', self::PROSPEK, [], ['X-Peran' => 'admin'])
            ->assertStatus(403);
    }

    // ── Kontrak ─────────────────────────────────────────────────────────────

    /** Buat kontrak langsung lewat model fitur (kolom wajib: number & token unik). */
    private function buatKontrak(string $conn, int $customerId, string $status): \App\Models\CustomerContract
    {
        return \App\Models\CustomerContract::on($conn)->create([
            'customer_id'   => $customerId,
            'number'        => 'KTR-ZZ-' . random_int(10000, 99999),
            'token'         => Str::random(40),
            'status'        => $status,
            'body_snapshot' => '<p>Kontrak uji</p>',
            'signer_name'   => $status === 'signed' ? 'Penanda Uji' : null,
            'signed_at'     => $status === 'signed' ? now() : null,
            'sent_at'       => $status !== 'draft' ? now() : null,
        ]);
    }

    public function test_kontrak_saya_milik_pengirim(): void
    {
        $this->perluKontrak();
        $key = $this->setServiceKey();

        $id = $this->insertCustomer('mysql', ['customer_id' => 'ZZKTR001', 'whatsapp' => '081299997011']);
        $k  = $this->buatKontrak('mysql', $id, 'sent');

        $this->assertContains(IntegrasiGateway::CONTRACT_TOOL,
            $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk()->json()));

        $res = $this->jalankan($key, IntegrasiGateway::CONTRACT_TOOL, '6281299997011')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('customer_id', 'ZZKTR001')
            ->json('result');
        $this->assertTrue($res['ada_kontrak']);
        $this->assertSame($k->number, $res['nomor']);
        $this->assertSame('sent', $res['status']);
        $this->assertArrayNotHasKey('link_pdf', $res, 'kontrak belum ditandatangani tidak punya PDF');

        // Nomor yang bukan pelanggan tidak bisa membaca kontrak siapa pun.
        $this->jalankan($key, IntegrasiGateway::CONTRACT_TOOL, '6281299997012')
            ->assertStatus(403)->assertJsonPath('kode', 'belum_terverifikasi');
        // Dan customer_id milik orang lain ditolak.
        $this->insertCustomer('mysql', ['customer_id' => 'ZZKTR002', 'whatsapp' => '081299997013']);
        $this->jalankan($key, IntegrasiGateway::CONTRACT_TOOL, '6281299997013', ['customer_id' => 'ZZKTR001'])
            ->assertStatus(403)->assertJsonPath('kode', 'bukan_milik_pengirim');
    }

    public function test_kontrak_saya_perusahaan_b_dan_tanpa_kontrak(): void
    {
        $this->perluKontrak();
        $key = $this->setServiceKey();

        $id = $this->insertCustomer('mysql_b', ['customer_id' => 'ZZKTRB01', 'whatsapp' => '081299997021']);
        $this->buatKontrak('mysql_b', $id, 'signed');
        $res = $this->jalankan($key, IntegrasiGateway::CONTRACT_TOOL, '6281299997021')
            ->assertOk()->assertJsonPath('company', 'b')->json('result');
        $this->assertTrue($res['ada_kontrak']);
        $this->assertSame('signed', $res['status']);
        $this->assertArrayNotHasKey('link_tanda_tangan', $res, 'kontrak yang sudah ditandatangani tidak ditawarkan tanda tangan lagi');

        $this->insertCustomer('mysql', ['customer_id' => 'ZZKTR003', 'whatsapp' => '081299997022']);
        $res = $this->jalankan($key, IntegrasiGateway::CONTRACT_TOOL, '6281299997022')->assertOk()->json('result');
        $this->assertFalse($res['ada_kontrak']);
    }

    public function test_kontrak_pelanggan_untuk_admin_bukan_sales_atau_teknisi(): void
    {
        $this->perluKontrak();
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['admin_staf' => '1', 'helpdesk' => '1', 'sales' => '1', 'teknisi' => '1']);

        $id = $this->insertCustomer('mysql', ['customer_id' => 'ZZKTR004', 'whatsapp' => '081299997031']);
        $this->buatKontrak('mysql', $id, 'sent');

        foreach (['admin', 'helpdesk'] as $peran) {
            $this->assertContains(IntegrasiGateway::CONTRACT_STAFF_TOOL,
                $this->namaAlat($this->getJson('/api/integrasi/tools', $this->headers($key) + ['X-Peran' => $peran])->assertOk()->json()));
            $res = $this->jalankan($key, IntegrasiGateway::CONTRACT_STAFF_TOOL, '6281299997777', ['pelanggan' => 'ZZKTR004'], ['X-Peran' => $peran])
                ->assertOk()->assertJsonPath('customer_id', 'ZZKTR004')->json('result');
            $this->assertTrue($res['ada_kontrak']);
            $this->assertSame('ZZKTR004', $res['pelanggan']['customer_id']);
        }
        foreach (['sales', 'teknisi'] as $peran) {
            $this->jalankan($key, IntegrasiGateway::CONTRACT_STAFF_TOOL, '6281299997777', ['pelanggan' => 'ZZKTR004'], ['X-Peran' => $peran])
                ->assertStatus(403);
        }
    }
}
