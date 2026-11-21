<?php

namespace Tests\Feature\Integrasi;

use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;
use Illuminate\Support\Facades\DB;

/**
 * Peran supervisor: nomor supervisor di MyAsistant boleh menanyakan kondisi
 * jaringan (perangkat MikroTik, OLT, jumlah tiket) lewat gerbang yang sama.
 *
 * Yang diuji di sini bukan "apakah datanya benar" — itu urusan AiAssistantTools
 * — melainkan tiga pagar yang membuat peran ini aman dipasang: saklar
 * Pengaturan, daftar alat yang sempit, dan kenyataan bahwa peran ini TIDAK
 * memberi akses ke data pelanggan.
 */
class IntegrasiSupervisorTest extends IntegrasiTestCase
{
    /** Alat yang tidak boleh dijangkau peran supervisor, meski saklarnya nyala. */
    private const BUKAN_UNTUK_SUPERVISOR = [
        // mengubah perangkat
        'olt_send_cli', 'olt_register_ont',
        // keuangan perusahaan
        'outstanding_summary', 'unpaid_aging', 'search_invoices',
        // data pelanggan lain
        'search_customers', 'get_customer', 'tagihan_saya',
        // akses mentah
        'run_sql', 'read_code_file', 'alat_karangan',
    ];

    private function aktifkanSupervisor(bool $on = true): void
    {
        IntegrasiGateway::saveSettings(['supervisor' => $on ? '1' : '0']);
    }

    private function headersSupervisor(string $key, string $pengirim = '6281299990777'): array
    {
        return $this->headers($key, null, $pengirim) + ['X-Peran' => 'supervisor'];
    }

    public function test_peran_supervisor_ditolak_selama_saklarnya_mati(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor(false);

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'mikrotik_status'], $this->headersSupervisor($key))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Peran supervisor belum diaktifkan di Pengaturan › Integrasi.');

        // Dan katalognya pun kosong, supaya bot tidak menawarkan alat yang pasti ditolak.
        $this->getJson('/api/integrasi/tools', $this->headersSupervisor($key))
            ->assertOk()->assertExactJson([]);
    }

    public function test_alat_jaringan_dijalankan_untuk_kedua_perusahaan(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();

        // Pengirimnya BUKAN pelanggan mana pun: itu intinya — supervisor adalah
        // staf, dan memintanya memverifikasi ID pelanggan tidak masuk akal.
        $res = $this->postJson('/api/integrasi/tools/execute', ['name' => 'mikrotik_status'], $this->headersSupervisor($key))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('name', 'mikrotik_status')
            ->assertJsonPath('customer_id', null);

        $per = $res->json('result.per_perusahaan');
        $this->assertIsArray($per, 'hasilnya harus dipecah per perusahaan');
        $this->assertArrayHasKey('a', $per);
        $this->assertArrayHasKey('b', $per);
        // "Kondisi jaringan" berarti seluruh jaringan; satu perusahaan saja
        // adalah jawaban yang terdengar lengkap padahal separuh.
        foreach (['a', 'b'] as $c) {
            $this->assertTrue(
                array_key_exists('devices', $per[$c]) || array_key_exists('error', $per[$c]),
                "perusahaan {$c} harus mengembalikan data atau alasan, bukan kosong"
            );
        }
    }

    public function test_tiga_alat_jaringan_bisa_dipanggil(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();

        // Alat TULIS dilewati di sini: ia punya saklarnya sendiri dan butuh
        // argumen, jadi ia diuji terpisah di bawah.
        foreach (IntegrasiGateway::SUPERVISOR_TOOLS as $name) {
            if (in_array($name, IntegrasiGateway::WRITE_TOOLS, true)) continue;
            $this->postJson('/api/integrasi/tools/execute', ['name' => $name], $this->headersSupervisor($key))
                ->assertOk()->assertJsonPath('name', $name);
        }
    }

    /** Alat baca-saja milik peran supervisor. */
    private function alatBacaSupervisor(): array
    {
        return collect(IntegrasiGateway::SUPERVISOR_TOOLS)
            ->reject(fn ($n) => in_array($n, IntegrasiGateway::WRITE_TOOLS, true))
            ->sort()->values()->all();
    }

    public function test_alat_berbahaya_tetap_ditolak_untuk_supervisor(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();

        foreach (self::BUKAN_UNTUK_SUPERVISOR as $name) {
            $this->postJson('/api/integrasi/tools/execute',
                ['name' => $name, 'arguments' => ['sql' => 'SELECT 1', 'command' => 'show version']],
                $this->headersSupervisor($key))
                ->assertStatus(403, "alat {$name} seharusnya ditolak untuk peran supervisor");
        }
    }

    public function test_alat_jaringan_tetap_ditolak_untuk_pelanggan(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();
        $this->insertCustomer('mysql', ['customer_id' => 'ZZSUP001', 'whatsapp' => '081299990778']);

        // Tanpa header peran, permintaan yang sama adalah permintaan pelanggan.
        // Menyalakan saklar supervisor tidak boleh melonggarkan jalur pelanggan.
        foreach (IntegrasiGateway::SUPERVISOR_TOOLS as $name) {
            $this->postJson('/api/integrasi/tools/execute', ['name' => $name], $this->headers($key, null, '6281299990778'))
                ->assertStatus(403, "alat {$name} seharusnya tidak pernah terbuka untuk pelanggan");
        }
    }

    public function test_pengirim_tetap_wajib_dicatat(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();

        // Bukan untuk otorisasi — kunci layanan yang mengotorisasi — tapi supaya
        // tercatat siapa yang bertanya.
        $this->postJson('/api/integrasi/tools/execute', ['name' => 'mikrotik_status'],
            $this->headers($key) + ['X-Peran' => 'supervisor'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Header X-Pengirim (nomor WhatsApp pengirim) wajib diisi.');
    }

    public function test_katalog_peran_supervisor_hanya_alat_jaringan(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();

        $sup = collect($this->getJson('/api/integrasi/tools', $this->headersSupervisor($key))->assertOk()->json())
            ->pluck('function.name')->sort()->values()->all();
        // Dengan saklar tiket mati, katalognya hanya alat baca. Alat tulis
        // tidak boleh muncul hanya karena peran supervisornya nyala.
        $this->assertSame($this->alatBacaSupervisor(), $sup);

        // Katalog pelanggan tidak berubah: tidak ada alat jaringan di dalamnya.
        $pelanggan = collect($this->getJson('/api/integrasi/tools', $this->headers($key))->assertOk()->json())
            ->pluck('function.name')->all();
        foreach (IntegrasiGateway::SUPERVISOR_TOOLS as $name) {
            $this->assertNotContains($name, $pelanggan);
        }
        $this->assertContains('tagihan_saya', $pelanggan);
    }

    // ── Membuat tiket dari chat supervisor ──────────────────────────────────

    /**
     * Supervisor juga bisa cek jangkauan.
     *
     * Janggal kalau admin kantor dan sales bisa menjawab "lokasi ini bisa
     * dipasang tidak" sementara atasannya tidak — dan nomor yang terdaftar
     * sebagai supervisor DAN pelanggan selalu dilayani sebagai supervisor,
     * jadi orang itu kehilangan jawabannya sama sekali.
     */
    public function test_supervisor_bisa_cek_coverage(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['supervisor' => '1']);

        $nama = array_map(
            fn ($d) => $d['function']['name'],
            $this->getJson('/api/integrasi/tools', $this->headersSupervisor($key))->assertOk()->json()
        );
        $this->assertContains('cek_coverage', $nama, 'katalog supervisor tidak memuat cek_coverage');

        DB::connection(CompanyContext::CONNECTION_A)->table('odps')->insert([
            'name' => 'ODP-SUP-1', 'latitude' => -6.2, 'longitude' => 106.8,
            'capacity' => 8, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $res = $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'cek_coverage', 'arguments' => ['lat' => -6.2, 'lng' => 106.8]],
            $this->headersSupervisor($key))->assertOk()->json('result');

        // Bentuknya harus bentuk jangkauan, BUKAN sapuan per perusahaan:
        // CoverageService sudah membaca semua perusahaan di dalam dirinya.
        $this->assertArrayNotHasKey('per_perusahaan', $res,
            'cek_coverage ikut tersapu per perusahaan dan dijalankan dua kali');
        $this->assertArrayHasKey('odps', $res);
        $this->assertArrayHasKey('rekomendasi', $res);
        $this->assertSame('ODP-SUP-1', $res['odps'][0]['nama']);
    }

    /**
     * Dua daftar yang pernah disatukan harus tetap terpisah.
     *
     * SUPERVISOR_TOOLS menjawab "siapa boleh memanggil", NETWORK_TOOLS
     * menjawab "bagaimana menjalankannya". Waktu keduanya satu, menambah
     * cek_coverage ke daftar pertama diam-diam mengubah cara kerja yang
     * kedua, dan SEMUA peran lapangan langsung mendapat "Tool tidak dikenal".
     */
    public function test_alat_jaringan_terpisah_dari_alat_supervisor(): void
    {
        foreach (IntegrasiGateway::NETWORK_TOOLS as $nama) {
            $this->assertContains($nama, IntegrasiGateway::SUPERVISOR_TOOLS,
                "alat jaringan {$nama} harus tetap boleh dipanggil supervisor");
        }
        // Dan yang memakai argumen tidak boleh ada di daftar sapuan, karena
        // sapuan itu memanggil alatnya tanpa argumen sama sekali.
        foreach (['cek_coverage', 'buat_tiket'] as $berargumen) {
            $this->assertNotContains($berargumen, IntegrasiGateway::NETWORK_TOOLS,
                "{$berargumen} memakai argumen, jadi tidak boleh ikut sapuan per perusahaan");
        }
    }

    public function test_buat_tiket_mati_secara_bawaan(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();

        // Tidak muncul di katalog, dan ditolak kalau tetap dipanggil.
        $names = collect($this->getJson('/api/integrasi/tools', $this->headersSupervisor($key))->assertOk()->json())
            ->pluck('function.name')->all();
        $this->assertNotContains('buat_tiket', $names);

        $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'buat_tiket', 'arguments' => ['pelanggan' => 'X', 'judul' => 'Y']],
            $this->headersSupervisor($key))->assertStatus(403);
    }

    public function test_buat_tiket_membuat_baris_untuk_pelanggan_yang_disebut(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();
        IntegrasiGateway::saveSettings(['tiket_supervisor' => '1']);

        $cid = 'TKT' . random_int(100000, 999999);
        $this->insertCustomer(CompanyContext::CONNECTION_A, ['customer_id' => $cid, 'name' => 'Budi Tiket']);

        $names = collect($this->getJson('/api/integrasi/tools', $this->headersSupervisor($key))->assertOk()->json())
            ->pluck('function.name')->all();
        $this->assertContains('buat_tiket', $names, 'alat tidak muncul padahal saklarnya nyala');

        $res = $this->postJson('/api/integrasi/tools/execute', ['name' => 'buat_tiket', 'arguments' => [
            'pelanggan' => $cid, 'judul' => 'Internet putus sejak pagi',
            'keterangan' => 'Jadwalkan kunjungan besok pagi.', 'prioritas' => 'high',
        ]], $this->headersSupervisor($key))->assertOk()->json();

        $this->assertTrue($res['result']['ok'] ?? false, json_encode($res));
        $this->assertSame('open', $res['result']['status']);
        $this->assertSame('high', $res['result']['prioritas']);
        $this->assertSame($cid, $res['result']['pelanggan']['customer_id']);

        $row = DB::connection(CompanyContext::CONNECTION_A)->table('tickets')
            ->where('ticket_number', $res['result']['tiket'])->first();
        $this->assertNotNull($row, 'tiket tidak tersimpan di database');
        $this->assertSame('gangguan', $row->type);
        $this->assertSame('open', $row->status);
        // Permintaan supervisor dan jejak pembuatnya ikut tersimpan, karena
        // billing tidak punya kolom jadwal kunjungan tersendiri.
        $this->assertStringContainsString('Jadwalkan kunjungan besok pagi.', $row->description);
        $this->assertStringContainsString('lewat chat MyAsistant', $row->description);
        // Tidak ditugaskan ke siapa pun: menugaskan orang adalah keputusan
        // yang dibuat di dashboard, tempat beban kerja terlihat.
        $this->assertSame(0, DB::connection(CompanyContext::CONNECTION_A)
            ->table('ticket_technicians')->where('ticket_id', $row->id)->count());
    }

    public function test_buat_tiket_menolak_pelanggan_yang_tidak_jelas(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanSupervisor();
        IntegrasiGateway::saveSettings(['tiket_supervisor' => '1']);

        $exec = fn (array $args) => $this->postJson('/api/integrasi/tools/execute',
            ['name' => 'buat_tiket', 'arguments' => $args], $this->headersSupervisor($key))->assertOk()->json();

        $this->assertStringContainsString('Sebutkan ID pelanggan', $exec(['judul' => 'Ada gangguan'])['result']['error']);
        $this->assertStringContainsString('judul', $exec(['pelanggan' => 'X'])['result']['error']);

        $sebelum = DB::connection(CompanyContext::CONNECTION_A)->table('tickets')->count();
        $res = $exec(['pelanggan' => 'TIDAKADA999', 'judul' => 'Ada gangguan']);
        $this->assertStringContainsString('tidak ditemukan', $res['result']['error']);
        $this->assertSame($sebelum, DB::connection(CompanyContext::CONNECTION_A)->table('tickets')->count(),
            'tiket terbuat padahal pelanggannya tidak ditemukan');
    }
}