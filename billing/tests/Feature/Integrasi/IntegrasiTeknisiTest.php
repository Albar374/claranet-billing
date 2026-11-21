<?php

namespace Tests\Feature\Integrasi;

use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;

/**
 * Peran teknisi: alat baca-saja tentang SATU pelanggan yang disebut. Yang
 * diuji: saklar, daftar alat yang sempit, pelanggan wajib disebut dan harus
 * ada, dan tidak ada akses ke alat pelanggan/keuangan.
 */
class IntegrasiTeknisiTest extends IntegrasiTestCase
{
    private function aktifkanTeknisi(bool $on = true): void
    {
        IntegrasiGateway::saveSettings(['teknisi' => $on ? '1' : '0']);
    }

    private function headersTeknisi(string $key, string $pengirim = '6281299990555'): array
    {
        return $this->headers($key, null, $pengirim) + ['X-Peran' => 'teknisi'];
    }

    public function test_peran_teknisi_ditolak_selama_saklarnya_mati(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanTeknisi(false);
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'cek_pelanggan', 'arguments' => ['pelanggan' => 'X']], $this->headersTeknisi($key))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Peran teknisi belum diaktifkan di Pengaturan › Integrasi.');
        $this->getJson('/api/integrasi/tools', $this->headersTeknisi($key))->assertOk()->assertExactJson([]);
    }

    public function test_katalog_teknisi_hanya_alat_lapangan(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanTeknisi();
        $names = array_map(fn ($d) => $d['function']['name'], $this->getJson('/api/integrasi/tools', $this->headersTeknisi($key))->assertOk()->json());
        sort($names);
        $this->assertSame(['cek_coverage', 'cek_pelanggan', 'foto_pelanggan', 'lokasi_pelanggan', 'putus_sesi_pelanggan',
            'status_koneksi_pelanggan', 'tiket_petugas'], $names);

        // Saklar putus_sesi mati → satu alat tulis itu hilang, sisanya baca-saja.
        IntegrasiGateway::saveSettings(['putus_sesi' => '0']);
        $names = array_map(fn ($d) => $d['function']['name'], $this->getJson('/api/integrasi/tools', $this->headersTeknisi($key))->assertOk()->json());
        sort($names);
        $this->assertSame(['cek_coverage', 'cek_pelanggan', 'foto_pelanggan', 'lokasi_pelanggan',
            'status_koneksi_pelanggan', 'tiket_petugas'], $names);
    }

    public function test_teknisi_memutus_sesi_pelanggan_yang_disebut(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanTeknisi();
        $cid = 'TKN' . random_int(100000, 999999);
        $this->insertCustomer(CompanyContext::CONNECTION_A, ['customer_id' => $cid, 'name' => 'Sesi Lapangan', 'whatsapp' => '6281234000777',
            'pppoe_username' => strtolower($cid) . '@isp']);
        $fake = $this->fakeRadiusKick(1);
        $exec = fn (array $args) => $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'putus_sesi_pelanggan', 'arguments' => $args], $this->headersTeknisi($key));

        $exec(['pelanggan' => $cid])->assertOk()->assertJsonPath('result.perlu_konfirmasi', true);
        $this->assertSame([], $fake->kicked);

        $exec(['pelanggan' => $cid, 'konfirmasi' => true])->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('result.ok', true)->assertJsonPath('result.sesi_diputus', 1)
            ->assertJsonPath('result.pelanggan.customer_id', $cid);
        $this->assertSame([strtolower($cid) . '@isp'], $fake->kicked);

        IntegrasiGateway::saveSettings(['putus_sesi' => '0']);
        $exec(['pelanggan' => $cid, 'konfirmasi' => true])->assertStatus(403);
    }

    public function test_alat_pelanggan_dan_keuangan_tidak_bisa_dipakai_teknisi(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanTeknisi();
        foreach (['get_customer', 'tagihan_saya', 'search_customers', 'outstanding_summary', 'run_sql', 'olt_send_cli'] as $name) {
            $this->postJson('/api/integrasi/tools/execute', ['name' => $name], $this->headersTeknisi($key))
                ->assertStatus(403);
        }
    }

    public function test_pelanggan_harus_disebut_dan_harus_ada(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanTeknisi();
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'cek_pelanggan', 'arguments' => []], $this->headersTeknisi($key))
            ->assertOk()->assertJsonPath('ok', false)
            ->assertJsonPath('result.error', 'Sebutkan ID pelanggan atau nomor HP terdaftar pelanggan yang dimaksud.');
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'cek_pelanggan', 'arguments' => ['pelanggan' => 'TIDAK-ADA']], $this->headersTeknisi($key))
            ->assertOk()->assertJsonPath('ok', false);
    }

    public function test_pelanggan_ditemukan_lewat_id_dan_nomor(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanTeknisi();
        $cid = 'TKN' . random_int(100000, 999999);
        $this->insertCustomer(CompanyContext::CONNECTION_A, ['customer_id' => $cid, 'name' => 'Budi Lapangan', 'whatsapp' => '6281234000111',
            'installation_address' => 'Jl. Melati 3', 'latitude' => -6.5, 'longitude' => 106.8, 'photo_house' => 'customers/rumah.jpg']);

        $byId = $this->postJson('/api/integrasi/tools/execute', ['name' => 'cek_pelanggan', 'arguments' => ['pelanggan' => strtolower($cid)]], $this->headersTeknisi($key))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('customer_id', $cid);
        $this->assertSame('Budi Lapangan', $byId->json('result.name'));
        $this->assertArrayNotHasKey('pppoe_password', $byId->json('result'));

        $lokasi = $this->postJson('/api/integrasi/tools/execute', ['name' => 'lokasi_pelanggan', 'arguments' => ['pelanggan' => '081234000111']], $this->headersTeknisi($key))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('result.alamat', 'Jl. Melati 3');
        // Desimal disimpan dengan nol di belakang ("-6.50000000"); yang penting
        // tautannya menunjuk ke koordinat pelanggan.
        $this->assertStringStartsWith('https://maps.google.com/?q=-6.5', (string) $lokasi->json('result.maps_url'));

        $foto = $this->postJson('/api/integrasi/tools/execute', ['name' => 'foto_pelanggan', 'arguments' => ['pelanggan' => $cid]], $this->headersTeknisi($key))
            ->assertOk()->assertJsonPath('result.jumlah', 1)->json('result.foto');
        $this->assertSame('rumah', $foto[0]['jenis']);
        $this->assertStringNotContainsString('ktp', json_encode($foto));
    }
}
