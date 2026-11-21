<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Services\CoverageService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/** Menu Cek Coverage portal sales: 5 ODP + 10 pelanggan terdekat, nama tersensor. */
class SalesCoverageTest extends IntegrasiTestCase
{
    // Titik uji di tengah laut (jauh dari data dev yang mungkin ter-clone) agar hasil deterministik.
    private const LAT = -10.5;
    private const LNG = 100.5;

    private function user(string $roleName, ?string $portal, ?int $companyId = null): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        DB::connection('mysql')->table('roles')->where('id', $role->id)->update(['portal' => $portal]);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Sales Cov', 'email' => 'cov_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => $companyId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($role);
        return $u;
    }

    /** Titik yang bergeser $meters ke utara dari titik uji. */
    private function north(int $meters): float
    {
        return self::LAT + $meters / 111195;
    }

    private function odp(string $name, int $meters, ?int $capacity): int
    {
        $row = [
            'name' => $name, 'latitude' => $this->north($meters), 'longitude' => self::LNG,
            'capacity' => $capacity, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ];
        $id = DB::connection('mysql')->table('odps')->insertGetId($row);
        // ODP di-mirror ke DB B dengan id sama (FK customers.odp_id di B).
        DB::connection('mysql_b')->table('odps')->insert($row + ['id' => $id]);
        return $id;
    }

    private function customer(string $conn, string $name, int $meters, ?float $rx, ?int $odpId = null, string $status = 'active'): void
    {
        $this->insertCustomer($conn, [
            'name' => $name, 'latitude' => $this->north($meters), 'longitude' => self::LNG,
            'rx_last' => $rx, 'odp_id' => $odpId, 'status' => $status,
        ]);
    }

    private function check(): \Illuminate\Testing\TestResponse
    {
        return $this->getJson(route('salesportal.coverage.check', ['lat' => self::LAT, 'lng' => self::LNG]));
    }

    public function test_sensor_nama_per_kata(): void
    {
        $this->assertSame('Bu** Sa*****', CoverageService::maskName('Budi Santoso'));
        $this->assertSame('A** Wi**', CoverageService::maskName('  Ani   Wina '));
        $this->assertSame('M Ri***', CoverageService::maskName('M Rizki'));
        $this->assertSame('Ša****', CoverageService::maskName('Šarūna'));
        $this->assertSame('-', CoverageService::maskName(''));
    }

    public function test_halaman_dan_menu_muncul_untuk_sales(): void
    {
        $this->actingAs($this->user('Sales/Marketing', 'sales'));
        $this->get(route('salesportal.coverage'))->assertOk()
            ->assertSee('Pakai GPS Saya')->assertSee('Link Google Maps')->assertSee('Koordinat (lat, lng)')
            ->assertSee('href="' . route('salesportal.coverage') . '"', false);
    }

    public function test_odp_dan_pelanggan_terdekat_gabungan_a_b_dengan_nama_tersensor(): void
    {
        $this->actingAs($this->user('Sales/Marketing', 'sales')); // company_id null = shared staff (A+B)

        $odpNear = $this->odp('ODP-ZZ-01', 100, 2);
        $this->odp('ODP-ZZ-02', 300, 8);
        foreach ([3, 4, 5, 6, 7] as $i) $this->odp("ODP-ZZ-0{$i}", 1000 + $i * 100, 8);

        // ODP-ZZ-01 penuh (2/2 dipakai pelanggan A & B); off permanen tidak menghitung port.
        $this->customer('mysql',   'Budi Santoso', 50, -19.5, $odpNear);
        $this->customer('mysql_b', 'Siti Aminah',  80, -27.1, $odpNear);
        $this->customer('mysql',   'Joko Off', 90, null, $odpNear, 'inactive');
        foreach (range(1, 9) as $i) {
            $this->customer($i % 2 ? 'mysql' : 'mysql_b', "Pelanggan Jauh {$i}", 2000 + $i * 10, -22.0);
        }

        $res = $this->check()->assertOk()->json();

        // 5 ODP terdekat, urut jarak; port terpakai dijumlah A+B.
        $this->assertSame(['ODP-ZZ-01', 'ODP-ZZ-02', 'ODP-ZZ-03', 'ODP-ZZ-04', 'ODP-ZZ-05'], array_column($res['odps'], 'nama'));
        $this->assertEqualsWithDelta(100, $res['odps'][0]['jarak'], 2);
        $this->assertSame([2, 0, 2], [$res['odps'][0]['terpakai'], $res['odps'][0]['sisa'], $res['odps'][0]['kapasitas']]);
        $this->assertEqualsWithDelta(-23.3, $res['odps'][0]['rx_rata'], 0.01);

        // ODP terdekat penuh → ODP berikutnya (300 m) = perlu survei.
        $this->assertSame('survei', $res['status']['kode']);
        $this->assertStringContainsString('ODP-ZZ-02', $res['status']['pesan']);

        // 10 pelanggan terdekat dari A+B, urut jarak, nama tersensor & tanpa nama asli.
        $this->assertCount(10, $res['customers']);
        $this->assertSame(['Bu** Sa*****', 'Si** Am****', 'Jo** O**'], array_column(array_slice($res['customers'], 0, 3), 'nama'));
        $this->assertSame([-19.5, 'baik', 'ODP-ZZ-01', 'Aktif'],
            [$res['customers'][0]['rx'], $res['customers'][0]['rx_level'], $res['customers'][0]['odp'], $res['customers'][0]['status']]);
        $this->assertSame(['lemah', 'Off'], [$res['customers'][1]['rx_level'], $res['customers'][2]['status']]);
        $this->assertNull($res['customers'][2]['rx']);
        $raw = json_encode($res);
        foreach (['Budi', 'Santoso', 'Siti', 'Aminah', 'Pelanggan Jauh'] as $real) {
            $this->assertStringNotContainsString($real, $raw);
        }
        $this->assertArrayNotHasKey('customer_id', $res['customers'][0]);
    }

    public function test_tercover_bila_odp_dekat_masih_ada_port(): void
    {
        $this->actingAs($this->user('Sales/Marketing', 'sales'));
        $this->odp('ODP-ZZ-11', 120, 8);
        $res = $this->check()->assertOk()->json();
        $this->assertSame('tercover', $res['status']['kode']);
        $this->assertSame(8, $res['odps'][0]['sisa']);
    }

    /**
     * Rekomendasi harus membawa kesimpulan DAN buktinya.
     *
     * Pemakai kedua layanan ini bot WhatsApp, yang menjawab "tercover atau
     * tidak" dalam satu kalimat. Kalau kesimpulannya disusun model sendiri
     * dari 15 baris angka, ia bisa salah tanpa ada yang menandainya.
     */
    public function test_rekomendasi_membawa_kesimpulan_dan_bukti(): void
    {
        $this->actingAs($this->user('Sales/Marketing', 'sales'));
        $odp = $this->odp('ODP-ZZ-21', 120, 8);
        $this->customer('mysql', 'Budi Santoso', 80, -22.5, $odp);
        $this->customer('mysql', 'Siti Aminah', 150, -25.5, $odp);
        // Jauh di luar jendela bukti: tidak boleh ikut dihitung.
        $this->customer('mysql', 'Jauh Sekali', 4000, -40.0, $odp);

        $r = $this->check()->assertOk()->json()['rekomendasi'];

        $this->assertSame('tercover', $r['kode']);
        $this->assertStringContainsString('Tercover', $r['ringkas']);
        $this->assertSame('Bisa dijadwalkan pemasangan.', $r['tindakan']);

        $bukti = implode(' | ', $r['bukti']);
        $this->assertStringContainsString('ODP-ZZ-21', $bukti);
        // Sisa port dihitung dari SEMUA pelanggan di ODP itu, termasuk yang
        // 4 km jauhnya: port tetap terpakai di mana pun orangnya tinggal.
        $this->assertStringContainsString('sisa 5 port', $bukti);
        $this->assertStringContainsString('2 pelanggan dalam 500 m', $bukti);
        // Rata-rata DUA pelanggan di sekitar (-24.0), bukan tiga: pelanggan
        // 4 km jauhnya tidak mengatakan apa pun tentang titik ini.
        $this->assertStringContainsString('rata-rata -24 dBm', $bukti);
        $this->assertStringNotContainsString('-40', $bukti);
    }

    public function test_rekomendasi_mengatakan_terus_terang_saat_tidak_ada_data(): void
    {
        $this->actingAs($this->user('Sales/Marketing', 'sales'));
        $this->odp('ODP-ZZ-31', 900, 8);

        $r = $this->check()->assertOk()->json()['rekomendasi'];

        $this->assertSame('tidak', $r['kode']);
        $bukti = implode(' | ', $r['bukti']);
        $this->assertStringContainsString('Belum ada pelanggan terdaftar dalam 500 m', $bukti);
        $this->assertStringContainsString('Redaman pelanggan sekitar belum tercatat', $bukti);
        $this->assertStringContainsString('Belum bisa dipasang', $r['tindakan']);
    }

    public function test_validasi_koordinat_dan_akses_non_sales(): void
    {
        $this->actingAs($this->user('Sales/Marketing', 'sales'));
        $this->getJson(route('salesportal.coverage.check', ['lat' => 120, 'lng' => 10]))
            ->assertStatus(422)->assertJsonPath('errors.lat.0', 'Latitude harus antara -90 dan 90.');
        $this->getJson(route('salesportal.coverage.check'))->assertStatus(422);

        $this->actingAs($this->user('Teknisi Cov', 'teknisi'));
        $this->getJson(route('salesportal.coverage.check', ['lat' => self::LAT, 'lng' => self::LNG]))->assertForbidden();
    }
}
