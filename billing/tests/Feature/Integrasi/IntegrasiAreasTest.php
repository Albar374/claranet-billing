<?php

namespace Tests\Feature\Integrasi;

class IntegrasiAreasTest extends IntegrasiTestCase
{
    public function test_daftar_area_butuh_kunci_dan_berbentuk_tetap(): void
    {
        $this->setServiceKey('msk_kunci_benar');

        $this->getJson('/api/integrasi/areas', ['Accept' => 'application/json'])
            ->assertStatus(401);

        $this->getJson('/api/integrasi/areas', $this->headers('msk_kunci_benar'))
            ->assertOk()
            ->assertJson(['ok' => true])
            ->assertJsonStructure(['ok', 'count', 'areas']);
    }

    public function test_pelanggan_cari_membawa_zona_odp_olt(): void
    {
        $this->setServiceKey('msk_kunci_benar');
        $res = $this->postJson('/api/integrasi/pelanggan/cari', ['whatsapp' => '628111222333'], $this->headers('msk_kunci_benar'))
            ->assertOk();
        // Nomor uji boleh tidak dikenal; yang dipastikan adalah bentuk baris
        // pelanggan bila ada: kunci lokasi selalu ikut (boleh null).
        foreach ($res->json('pelanggan') ?? [] as $row) {
            $this->assertArrayHasKey('zone', $row);
            $this->assertArrayHasKey('odp', $row);
            $this->assertArrayHasKey('olt', $row);
        }
    }
}
