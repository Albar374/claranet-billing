<?php

namespace Tests\Feature\Integrasi;

use App\Models\User;
use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Peran owner: nomor pemilik usaha di MyAsistant boleh menanyakan ringkasan
 * bisnis, tunggakan terbesar, kondisi jaringan, dan analitik — untuk SEMUA
 * perusahaan sekaligus, baca-saja.
 *
 * Pagar yang diuji sama dengan supervisor: saklar Pengaturan (default mati),
 * daftar alat yang sempit tanpa alat tulis, dan peran ini tidak melonggarkan
 * jalur pelanggan maupun peran lain. Angka diuji lewat SELISIH sebelum/sesudah
 * data uji dimasukkan, supaya tidak bergantung pada isi database tes.
 */
class IntegrasiOwnerTest extends IntegrasiTestCase
{
    private function aktifkanOwner(bool $on = true): void
    {
        IntegrasiGateway::saveSettings(['owner' => $on ? '1' : '0']);
    }

    private function headersOwner(string $key, string $pengirim = '6281299990888'): array
    {
        return $this->headers($key, null, $pengirim) + ['X-Peran' => 'owner'];
    }

    private function jalankan(string $key, string $name, array $args = []): array
    {
        return $this->postJson('/api/integrasi/tools/execute', ['name' => $name, 'arguments' => $args], $this->headersOwner($key))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('name', $name)
            ->assertJsonPath('company', null)->assertJsonPath('customer_id', null)
            ->json('result');
    }

    public function test_saklar_owner_default_mati(): void
    {
        $this->assertSame('0', IntegrasiGateway::SETTING_DEFAULTS['owner']);
        $this->assertFalse(IntegrasiGateway::ownerEnabled());
    }

    public function test_peran_owner_ditolak_selama_saklarnya_mati(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner(false);

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'ringkasan_bisnis'], $this->headersOwner($key))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Peran owner belum diaktifkan di Pengaturan › Integrasi.');

        $this->getJson('/api/integrasi/tools', $this->headersOwner($key))->assertOk()->assertExactJson([]);
    }

    public function test_katalog_owner_persis_alat_owner_tanpa_alat_tulis(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner();

        $this->assertSame([], array_values(array_intersect(IntegrasiGateway::OWNER_TOOLS, IntegrasiGateway::WRITE_TOOLS)),
            'peran owner harus baca-saja');

        $defs = $this->getJson('/api/integrasi/tools', $this->headersOwner($key))->assertOk()->json();
        $nama = collect($defs)->pluck('function.name')->sort()->values()->all();
        $this->assertSame(collect(IntegrasiGateway::OWNER_TOOLS)->sort()->values()->all(), $nama);
        foreach ($defs as $d) {
            $this->assertSame('function', $d['type']);
            $this->assertSame('object', $d['function']['parameters']['type']);
        }

        // Katalog pelanggan & supervisor tidak ikut berubah.
        $pelanggan = collect($this->getJson('/api/integrasi/tools', $this->headers($key))->json())->pluck('function.name')->all();
        foreach (IntegrasiGateway::OWNER_TOOLS as $n) $this->assertNotContains($n, $pelanggan);
    }

    public function test_alat_lain_ditolak_untuk_owner_dan_alat_owner_ditolak_untuk_peran_lain(): void
    {
        $key = $this->setServiceKey();
        IntegrasiGateway::saveSettings(['owner' => '1', 'supervisor' => '1', 'tiket_supervisor' => '1', 'admin_staf' => '1']);

        foreach (['buat_tiket', 'mikrotik_status', 'search_customers', 'run_sql', 'outstanding_summary', 'tagihan_saya', 'cek_pelanggan'] as $n) {
            $this->postJson('/api/integrasi/tools/execute', ['name' => $n], $this->headersOwner($key))
                ->assertStatus(403)->assertJsonPath('message', "Alat '{$n}' tidak diizinkan untuk peran owner.");
        }

        $this->insertCustomer('mysql', ['customer_id' => 'ZZOWN000', 'whatsapp' => '081299990889']);
        foreach (IntegrasiGateway::OWNER_TOOLS as $n) {
            $this->postJson('/api/integrasi/tools/execute', ['name' => $n], $this->headers($key, null, '6281299990889'))
                ->assertStatus(403, "alat {$n} tidak boleh terbuka untuk pelanggan");
            $this->postJson('/api/integrasi/tools/execute', ['name' => $n], $this->headers($key, null, '6281299990777') + ['X-Peran' => 'supervisor'])
                ->assertStatus(403, "alat {$n} tidak boleh terbuka untuk supervisor");
            $this->postJson('/api/integrasi/tools/execute', ['name' => $n], $this->headers($key, null, '6281299990777') + ['X-Peran' => 'admin'])
                ->assertStatus(403, "alat {$n} tidak boleh terbuka untuk admin kantor");
        }
    }

    public function test_pengirim_tetap_wajib(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner();

        $this->postJson('/api/integrasi/tools/execute', ['name' => 'ringkasan_bisnis'], $this->headers($key) + ['X-Peran' => 'owner'])
            ->assertStatus(422);
    }

    public function test_ringkasan_bisnis_per_perusahaan_dan_total(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner();

        $sebelum = $this->jalankan($key, 'ringkasan_bisnis', ['periode' => 'hari_ini']);

        // A: pelanggan baru hari ini, satu tagihan terbit hari ini dan dibayar,
        // satu tagihan lama yang lewat jatuh tempo.
        $a = $this->insertCustomer('mysql', ['customer_id' => 'ZZOWN001', 'join_date' => today()->toDateString()]);
        $invA = $this->insertInvoice('mysql', $a, ['invoice_date' => today()->toDateString(), 'total_amount' => 200000,
            'paid_amount' => 200000, 'status' => 'paid']);
        DB::connection('mysql')->table('payments')->insert([
            'payment_number' => 'PAY-ZZ-OWN-1', 'invoice_id' => $invA, 'customer_id' => $a, 'amount' => 200000,
            'method' => 'cash', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->insertInvoice('mysql', $a, ['invoice_number' => 'INV-ZZ-OWN-A2', 'invoice_date' => today()->subMonths(2)->toDateString(),
            'period_start' => today()->subMonths(2)->startOfMonth()->toDateString(), 'period_end' => today()->subMonths(2)->endOfMonth()->toDateString(),
            'due_date' => today()->subDays(40)->toDateString(), 'total_amount' => 150000, 'status' => 'overdue']);

        // B: satu tagihan sebagian dibayar yang lewat jatuh tempo.
        $b = $this->insertCustomer('mysql_b', ['customer_id' => 'ZZOWN002', 'join_date' => today()->subYear()->toDateString()]);
        $this->insertInvoice('mysql_b', $b, ['invoice_date' => today()->subMonth()->toDateString(),
            'period_start' => today()->subMonth()->startOfMonth()->toDateString(), 'period_end' => today()->subMonth()->endOfMonth()->toDateString(),
            'due_date' => today()->subDays(5)->toDateString(), 'total_amount' => 100000, 'paid_amount' => 30000, 'status' => 'partial']);

        $res = $this->jalankan($key, 'ringkasan_bisnis', ['periode' => 'hari_ini']);
        $this->assertSame('hari_ini', $res['periode']);
        $this->assertArrayHasKey('a', $res['per_perusahaan']);
        $this->assertArrayHasKey('b', $res['per_perusahaan']);

        $d = fn (string $path) => data_get($res, $path) - data_get($sebelum, $path);
        $this->assertEqualsWithDelta(200000, $d('per_perusahaan.a.pembayaran_masuk.nominal'), 0.01);
        $this->assertSame(1, $d('per_perusahaan.a.pembayaran_masuk.jumlah'));
        $this->assertSame(1, $d('per_perusahaan.a.tagihan_terbit.jumlah'));
        $this->assertEqualsWithDelta(150000, $d('per_perusahaan.a.tunggakan.nominal'), 0.01);
        $this->assertSame(1, $d('per_perusahaan.a.pelanggan.baru'));
        $this->assertSame(0, $d('per_perusahaan.b.pelanggan.baru'));
        $this->assertEqualsWithDelta(70000, $d('per_perusahaan.b.tunggakan.nominal'), 0.01);
        $this->assertSame(1, $d('per_perusahaan.b.tunggakan.jumlah_pelanggan'));

        // Total = A + B.
        foreach (['pembayaran_masuk.nominal', 'tunggakan.nominal', 'piutang.nominal', 'pelanggan.aktif', 'tiket.terbuka'] as $p) {
            $this->assertEqualsWithDelta(
                data_get($res, "per_perusahaan.a.{$p}") + data_get($res, "per_perusahaan.b.{$p}"),
                data_get($res, "total.{$p}"), 0.01, "total.{$p} harus A + B");
        }
        $this->assertEqualsWithDelta(220000, $d('total.tunggakan.nominal'), 0.01);
    }

    public function test_periode_tidak_dikenal_jatuh_ke_hari_ini(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner();

        $this->assertSame('hari_ini', $this->jalankan($key, 'ringkasan_bisnis', ['periode' => 'tahun_kabisat'])['periode']);
        foreach (IntegrasiGateway::OWNER_PERIODS as $p) {
            $this->assertSame($p, $this->jalankan($key, 'ringkasan_bisnis', ['periode' => $p])['periode']);
        }
    }

    public function test_tunggakan_teratas_urut_dan_dibatasi(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner();

        // Nominal sangat besar supaya pasti di urutan teratas meski DB tes berisi data lain.
        $a = $this->insertCustomer('mysql', ['customer_id' => 'ZZOWN010', 'name' => 'Penunggak A']);
        $this->insertInvoice('mysql', $a, ['due_date' => today()->subDays(12)->toDateString(), 'total_amount' => 990000000, 'status' => 'overdue']);
        $b = $this->insertCustomer('mysql_b', ['customer_id' => 'ZZOWN011', 'name' => 'Penunggak B']);
        $this->insertInvoice('mysql_b', $b, ['due_date' => today()->subDays(3)->toDateString(), 'total_amount' => 995000000, 'status' => 'unpaid']);
        // Tenggat sementara (janji bayar) belum lewat → BUKAN tunggakan.
        $c = $this->insertCustomer('mysql', ['customer_id' => 'ZZOWN012']);
        $this->insertInvoice('mysql', $c, ['due_date' => today()->subDays(20)->toDateString(),
            'pending_due_date' => today()->addDays(3)->toDateString(), 'total_amount' => 999000000, 'status' => 'overdue']);

        $res = $this->jalankan($key, 'tunggakan_teratas', ['limit' => 2]);
        $this->assertSame(2, $res['limit']);
        $this->assertCount(2, $res['daftar']);
        $this->assertSame(['ZZOWN011', 'ZZOWN010'], array_column($res['daftar'], 'customer_id'));
        $this->assertSame('b', $res['daftar'][0]['company']);
        $this->assertSame(1, $res['daftar'][0]['peringkat']);
        $this->assertSame(3, $res['daftar'][0]['telat_hari']);
        $this->assertSame(12, $res['daftar'][1]['telat_hari']);
        $this->assertEqualsWithDelta(995000000, $res['daftar'][0]['nominal'], 0.01);
        $this->assertNotContains('ZZOWN012', array_column($res['daftar'], 'customer_id'));

        // Batas 1–20.
        $this->assertSame(20, $this->jalankan($key, 'tunggakan_teratas', ['limit' => 500])['limit']);
        $this->assertSame(10, $this->jalankan($key, 'tunggakan_teratas')['limit']);
    }

    public function test_kondisi_jaringan_dan_analitik_membaca_kedua_perusahaan(): void
    {
        $key = $this->setServiceKey();
        $this->aktifkanOwner();
        DB::connection(CompanyContext::CONNECTION_B)->table('mikrotik_devices')->insert([
            'name' => 'MT-ZZ-OWNER', 'host' => '10.0.0.1', 'username' => 'u', 'password' => 'p',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $net = $this->jalankan($key, 'kondisi_jaringan');
        foreach (['a', 'b'] as $c) {
            $this->assertArrayHasKey($c, $net['per_perusahaan']);
            $this->assertArrayHasKey('mikrotik', $net['per_perusahaan'][$c]);
            $this->assertArrayHasKey('olt', $net['per_perusahaan'][$c]);
            $this->assertArrayHasKey('tiket', $net['per_perusahaan'][$c]);
        }
        $this->assertContains('MT-ZZ-OWNER', array_column($net['per_perusahaan']['b']['mikrotik']['perangkat'], 'nama'));
        $this->assertNotContains('MT-ZZ-OWNER', array_column($net['per_perusahaan']['a']['mikrotik']['perangkat'], 'nama'));
        $this->assertSame(
            $net['per_perusahaan']['a']['mikrotik']['total'] + $net['per_perusahaan']['b']['mikrotik']['total'],
            $net['total']['mikrotik']['total']);

        // Modul analitik boleh belum terpasang: jawabannya tetap 200 dengan
        // bagian churn & proyeksi per perusahaan, bukan galat.
        $an = $this->jalankan($key, 'analitik_bisnis');
        foreach (['a', 'b'] as $c) {
            $this->assertArrayHasKey('churn', $an['per_perusahaan'][$c]);
            $this->assertArrayHasKey('proyeksi', $an['per_perusahaan'][$c]);
        }

        // Konteks perusahaan request dikembalikan seperti semula.
        $this->assertSame(CompanyContext::CONNECTION_A, DB::getDefaultConnection());
    }

    public function test_saklar_owner_bisa_dinyalakan_dari_halaman_pengaturan(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r  = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Owner', 'email' => 'intg_own_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        $this->actingAs($u);

        $this->get(route('integrasi-myasistant.index'))->assertOk()->assertSee('name="owner"', false);

        $dasar = ['rate_limit' => 500, 'verifikasi_jam' => 2, 'verif_mode' => 'salah_satu', 'verif_max_wa' => 3, 'verif_max_id' => 7];
        $this->put(route('integrasi-myasistant.update'), $dasar + ['owner' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(IntegrasiGateway::ownerEnabled());
        $this->put(route('integrasi-myasistant.update'), $dasar)->assertSessionHasNoErrors();
        $this->assertFalse(IntegrasiGateway::ownerEnabled());
    }
}
