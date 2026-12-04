<?php

namespace Tests\Feature;

use App\Imports\Jaringan\OdcCapacityImport;
use App\Imports\Jaringan\OdpCapacityImport;
use App\Models\Setting;
use App\Models\User;
use App\Support\DataTransfer\Registry;
use App\Support\DataTransfer\Types\FiturJaringan;
use App\Support\Features\Capacity\Capacity;
use App\Support\Features\Ipam\Ipam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * 1.0.62 — Ekspor & Impor fitur Jaringan: ekspor Excel dari halaman IPAM, Kapasitas Jaringan, Kesehatan Integrasi,
 * Kualitas Koneksi, Insiden Gangguan (+ terdampak & kompensasi), Pelanggan Berisiko; diblokir untuk user bersensor
 * nominal. Impor kapasitas port ODP/ODC (Pengaturan › Import Data): ubah-saja, idempoten, validasi per baris.
 */
class JaringanExportImportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                'migrations/2026_11_20_240000_create_incident_tables.php',
                'migrations/2026_11_28_100000_create_churn_tables.php',
                'migrations/2026_11_28_110000_create_quality_alerts_table.php',
                'migrations/2026_11_29_140000_create_network_ops_tables.php',
            ];
            $original = DB::getDefaultConnection();
            foreach ($files as $f) {
                $path = $app->databasePath($f);
                if (!is_file($path)) continue;
                foreach (['mysql', 'mysql_b'] as $conn) {
                    DB::setDefaultConnection($conn);
                    try { (require $path)->up(); } catch (\Throwable) {}
                    DB::setDefaultConnection($original);
                }
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fakeRadiusKick(1, false); // RADIUS mati → IPAM/Kualitas tidak konek ke server sungguhan
        foreach ([
            'ipam_enabled' => '1', 'capacity_enabled' => '1', 'capacity_notify_enabled' => '0',
            'health_enabled' => '1', 'quality_enabled' => '1', 'radius_enabled' => '0',
        ] as $k => $v) Setting::set($k, $v);
        Ipam::flush();
        Capacity::flush();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function makeAdmin(bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Jaringan', 'email' => 'jrx_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'hide_nominal' => $hideNominal, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function newOdc(string $name, int $capacity = 8): int
    {
        return DB::connection(self::CONN)->table('odcs')->insertGetId([
            'name' => $name, 'capacity' => $capacity, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function newOdp(string $name, int $capacity = 8, ?int $odc = null): int
    {
        return DB::connection(self::CONN)->table('odps')->insertGetId([
            'name' => $name, 'capacity' => $capacity, 'odc_id' => $odc, 'latitude' => 5.5, 'longitude' => -40.0,
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function rowsOf(array $rows): Collection
    {
        return collect($rows)->map(fn ($r) => collect($r));
    }

    /** Data minimal untuk semua halaman ekspor. @return array{incident:int} */
    private function seedNetworkData(): array
    {
        $cust = $this->insertCustomer(self::CONN, ['name' => 'Pelanggan Ekspor Jaringan', 'whatsapp' => '081200000001']);

        $now = now();
        DB::connection(self::CONN)->table('integration_health_checks')->insert([
            'check_key' => 'radius', 'component' => 'radius', 'label' => 'RADIUS', 'company' => null, 'status' => 'fail',
            'message' => 'Timeout', 'latency_ms' => 3000, 'source' => 'manual', 'changed' => 1,
            'checked_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::connection(self::CONN)->table('quality_alerts')->insert([
            'customer_id' => $cust, 'type' => 'flapping', 'detail' => json_encode(['disconnects' => 7, 'window_hours' => 6]),
            'status' => 'open', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::connection(self::CONN)->table('churn_scores')->insert([
            'customer_id' => $cust, 'score' => 80, 'level' => 'tinggi',
            'reasons' => json_encode([['code' => 'late', 'text' => 'Sering telat bayar', 'points' => 30]]),
            'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $incident = DB::connection(self::CONN)->table('incidents')->insertGetId([
            'code' => 'INC-JRX-' . random_int(1000, 9999), 'title' => 'Putus kabel feeder', 'severity' => 'major',
            'status' => 'investigating', 'is_global' => 1, 'is_public' => 1, 'affected_count' => 1,
            'started_at' => $now->copy()->subHours(2), 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::connection(self::CONN)->table('incident_customers')->insert(['incident_id' => $incident, 'customer_id' => $cust]);
        DB::connection(self::CONN)->table('credit_notes')->insert([
            'customer_id' => $cust, 'incident_id' => $incident, 'source' => 'incident', 'days' => 2, 'amount' => 10000,
            'remaining' => 10000, 'method' => 'invoice', 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->newOdp('ODP JRX Export ' . substr(uniqid(), -6), 8);

        return ['incident' => $incident];
    }

    /** @return array<string, string> nama route ekspor => URL */
    private function exportUrls(int $incident): array
    {
        return [
            'ipam-pools'        => route('ipam.export', ['tab' => 'pools']),
            'ipam-static'       => route('ipam.export', ['tab' => 'static', 'type' => 'static']),
            'ipam-conflicts'    => route('ipam.export', ['tab' => 'conflicts']),
            'ipam-outside'      => route('ipam.export', ['tab' => 'outside']),
            'capacity-odp'      => route('capacity.export', ['tab' => 'odp', 'level' => 'ok']),
            'capacity-odc'      => route('capacity.export', ['tab' => 'odc']),
            'capacity-demand'   => route('capacity.export', ['tab' => 'demand']),
            'health'            => route('integration-health.export'),
            'health-key'        => route('integration-health.export', ['key' => 'radius']),
            'quality'           => route('quality.export', ['status' => 'open']),
            'quality-skor'      => route('quality.export-skor'),
            'incidents'         => route('incidents.export', ['status' => 'active']),
            'incident-affected' => route('incidents.export-terdampak', $incident),
            'incident-credits'  => route('incidents.credits.export', ['status' => 'pending']),
            'churn'             => route('churn.export', ['level' => 'berisiko', 'scope' => 'all']),
        ];
    }

    // ── Ekspor ───────────────────────────────────────────────────────────────

    public function test_semua_ekspor_jaringan_mengunduh_xlsx(): void
    {
        $seed = $this->seedNetworkData();
        $this->actingAs($this->makeAdmin());

        foreach ($this->exportUrls($seed['incident']) as $name => $url) {
            $res = $this->get($url);
            $this->assertSame(200, $res->getStatusCode(), "Ekspor {$name} gagal (status {$res->getStatusCode()}).");
            $disp = (string) $res->headers->get('content-disposition');
            $this->assertStringContainsString('.xlsx', $disp, "Ekspor {$name} bukan file xlsx.");
        }
    }

    public function test_tombol_ekspor_tampil_di_halaman(): void
    {
        $seed = $this->seedNetworkData();
        $this->actingAs($this->makeAdmin());

        $this->get(route('ipam.index'))->assertOk()->assertSee(route('ipam.export', ['tab' => 'pools']), false);
        $this->get(route('capacity.index'))->assertOk()->assertSee('Ekspor Excel')->assertSee('form-imp-kapasitas-odp', false);
        $this->get(route('integration-health.index'))->assertOk()->assertSee(route('integration-health.export'), false);
        $this->get(route('quality.index'))->assertOk()->assertSee('Ekspor Excel');
        $this->get(route('incidents.index'))->assertOk()->assertSee('Ekspor Excel');
        $this->get(route('incidents.show', $seed['incident']))->assertOk()->assertSee(route('incidents.export-terdampak', $seed['incident']), false);
        $this->get(route('incidents.credits'))->assertOk()->assertSee('Ekspor Excel');
        $this->get(route('churn.index'))->assertOk()->assertSee('Ekspor Excel');
    }

    public function test_ekspor_diblokir_untuk_user_sensor_nominal(): void
    {
        $seed = $this->seedNetworkData();
        $this->actingAs($this->makeAdmin(hideNominal: true));

        foreach ($this->exportUrls($seed['incident']) as $name => $url) {
            $res = $this->get($url);
            $this->assertTrue($res->isRedirect(), "Ekspor {$name} seharusnya ditolak untuk user bersensor nominal.");
        }
        $this->get(route('incidents.index'))->assertOk()->assertDontSee('Ekspor Excel');
    }

    // ── Impor kapasitas port ─────────────────────────────────────────────────

    public function test_registry_memuat_jenis_kapasitas_odp_odc(): void
    {
        $this->assertSame(OdpCapacityImport::class, Registry::get('kapasitas-odp')['import'] ?? null);
        $this->assertSame(OdcCapacityImport::class, Registry::get('kapasitas-odc')['import'] ?? null);
        $this->assertSame('jaringan', Registry::get('kapasitas-odp')['group']);

        $name = 'ODP JRX Reg ' . substr(uniqid(), -6);
        $this->newOdp($name, 12);
        $row = collect(FiturJaringan::odpRows())->firstWhere(0, $name);
        $this->assertSame([$name, 12, null, 0], $row);

        $this->actingAs($this->makeAdmin());
        $this->get(route('settings.import.template', 'kapasitas-odp'))->assertOk();
        $this->get(route('settings.import.export', 'kapasitas-odp'))->assertOk();
        $this->get(route('settings.import.export', 'kapasitas-odc'))->assertOk();
    }

    public function test_impor_kapasitas_odp_ubah_saja_dan_idempoten(): void
    {
        $sfx = substr(uniqid(), -6);
        $odcName = "ODC JRX {$sfx}";
        $odc = $this->newOdc($odcName, 24);
        $a = $this->newOdp("ODP JRX A {$sfx}", 8);
        $b = $this->newOdp("ODP JRX B {$sfx}", 8, $odc);
        $this->newOdp("ODP JRX Kembar {$sfx}", 8);
        $this->newOdp("ODP JRX Kembar {$sfx}", 8);

        $rows = $this->rowsOf([
            ['nama_odp' => "odp jrx a {$sfx}", 'kapasitas_port' => 16, 'odc' => $odcName, 'port_terpakai' => 99], // ok (case-insensitive)
            ['nama_odp' => "ODP JRX B {$sfx}", 'kapasitas_port' => '8', 'odc' => '', 'port_terpakai' => ''],       // sama → dilewati
            ['nama_odp' => "ODP JRX Tidak Ada {$sfx}", 'kapasitas_port' => 8, 'odc' => ''],                       // tidak ditemukan
            ['nama_odp' => "ODP JRX Kembar {$sfx}", 'kapasitas_port' => 8, 'odc' => ''],                          // nama kembar
            ['nama_odp' => "ODP JRX A {$sfx}", 'kapasitas_port' => 32, 'odc' => ''],                              // duplikat di file
            ['nama_odp' => '', 'kapasitas_port' => 8],                                                             // nama kosong
            ['nama_odp' => "ODP JRX B {$sfx}", 'kapasitas_port' => 0],                                             // (duplikat) —
            ['nama_odp' => '', 'kapasitas_port' => '', 'odc' => ''],                                               // baris kosong
        ]);
        $imp = new OdpCapacityImport();
        $imp->collection($rows);

        $this->assertSame(1, $imp->updated);
        $this->assertSame(0, $imp->imported);
        $this->assertCount(5, $imp->errors);
        $this->assertSame(6, $imp->skipped);
        $odpA = DB::connection(self::CONN)->table('odps')->find($a);
        $this->assertSame([16, $odc], [(int) $odpA->capacity, (int) $odpA->odc_id]);
        $this->assertSame(8, (int) DB::connection(self::CONN)->table('odps')->find($b)->capacity);

        // Kapasitas tidak valid & ODC tak dikenal ditolak tanpa mengubah data.
        $imp = new OdpCapacityImport();
        $imp->collection($this->rowsOf([
            ['nama_odp' => "ODP JRX B {$sfx}", 'kapasitas_port' => 0],
            ['nama_odp' => "ODP JRX B {$sfx}x", 'kapasitas_port' => 2000],
            ['nama_odp' => "ODP JRX A {$sfx}", 'kapasitas_port' => 4, 'odc' => 'ODC Tidak Ada'],
        ]));
        $this->assertSame(0, $imp->updated);
        $this->assertCount(3, $imp->errors);
        $this->assertSame(16, (int) DB::connection(self::CONN)->table('odps')->find($a)->capacity);

        // Impor ulang file hasil ekspor → tidak ada perubahan (idempoten).
        $export = array_values(array_filter(FiturJaringan::odpRows(), fn ($r) => str_ends_with((string) $r[0], $sfx) && !str_contains((string) $r[0], 'Kembar')));
        $imp = new OdpCapacityImport();
        $imp->collection($this->rowsOf(array_map(fn ($r) => array_combine(['nama_odp', 'kapasitas_port', 'odc', 'port_terpakai'], $r), $export)));
        $this->assertSame(0, $imp->updated);
        $this->assertSame([], $imp->errors);
    }

    public function test_impor_kapasitas_odc(): void
    {
        $sfx = substr(uniqid(), -6);
        $odc = $this->newOdc("ODC JRX C {$sfx}", 8);

        $imp = new OdcCapacityImport();
        $imp->collection($this->rowsOf([
            ['nama_odc' => "ODC JRX C {$sfx}", 'kapasitas_port' => '48', 'odp_terhubung' => 3],
            ['nama_odc' => "ODC JRX Hilang {$sfx}", 'kapasitas_port' => 8],
            ['nama_odc' => "ODC JRX C {$sfx}", 'kapasitas_port' => 'abc'],
        ]));
        $this->assertSame(1, $imp->updated);
        $this->assertCount(2, $imp->errors);
        $this->assertSame(48, (int) DB::connection(self::CONN)->table('odcs')->find($odc)->capacity);

        $imp = new OdcCapacityImport();
        $imp->collection($this->rowsOf([['nama_odc' => "ODC JRX C {$sfx}", 'kapasitas_port' => 48]]));
        $this->assertSame([0, 1, []], [$imp->updated, $imp->skipped, $imp->errors]);
    }
}
