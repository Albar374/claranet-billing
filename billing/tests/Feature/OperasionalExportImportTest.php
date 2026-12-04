<?php

namespace Tests\Feature;

use App\Imports\Operasional\BookingClosedDateImport;
use App\Imports\Operasional\BookingSlotImport;
use App\Imports\Operasional\MaintenancePlanImport;
use App\Imports\Operasional\PoleImport;
use App\Imports\Operasional\PoleLeaseImport;
use App\Imports\Operasional\PolePermitImport;
use App\Models\Setting;
use App\Models\User;
use App\Support\DataTransfer\Registry;
use App\Support\Features\Booking\BookingClosedDate;
use App\Support\Features\Booking\BookingSlot;
use App\Support\Features\Booking\InstallBooking;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenancePlan;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Ekspor & Impor Operasional Lapangan & Infrastruktur (1.0.62):
 *  - ekspor Excel halaman: Perawatan Berkala (tugas, kepatuhan, riwayat aset), Sewa Tiang & Izin (tiang, kontrak+pembayaran,
 *    izin), Stok Menipis, Jadwal Pemasangan — 200 + xlsx; akun bersensor nominal diblokir GuardNominalExport.
 *  - importer Pengaturan → Import Data (provider FiturOperasional): rencana perawatan, tiang, kontrak sewa, izin, slot &
 *    tanggal tutup jadwal pemasangan — upsert kunci alami (impor ulang idempoten) + validasi baris.
 */
class OperasionalExportImportTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    private const MIGRATIONS = [
        '2026_11_30_110000_create_maintenance_tables.php',
        '2026_12_01_150000_create_poles_tables.php',
        '2026_12_01_130000_create_install_booking_tables.php',
        '2026_11_28_120100_create_purchase_drafts_tables.php',
    ];

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            foreach (self::MIGRATIONS as $m) {
                $file = $app->databasePath('migrations/' . $m);
                foreach (['mysql', 'mysql_b'] as $conn) {
                    DB::setDefaultConnection($conn);
                    try { (require $file)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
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
        if (!Maintenance::ready('mysql') || !Poles::ready('mysql') || !InstallBooking::ready('mysql')) {
            $this->markTestSkipped('Migration Perawatan / Tiang / Jadwal Pemasangan belum dijalankan.');
        }
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        foreach (['maintenance_enabled' => '1', 'poles_enabled' => '1', 'booking_enabled' => '1', 'whatsapp_enabled' => '0',
                  'inventory_lowstock_enabled' => '1'] as $k => $v) {
            Setting::set($k, $v);
        }
        InstallBooking::flushCache();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function staff(bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Staf Ops ' . substr(uniqid(), -5), 'email' => 'ops_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'hide_nominal' => $hideNominal ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    /** Baris import seperti hasil WithHeadingRow (Collection of Collection). */
    private function rows(array ...$rows): Collection
    {
        return collect($rows)->map(fn ($r) => collect($r));
    }

    private function uid(): string
    {
        return strtoupper(substr(uniqid(), -7));
    }

    private function assertXlsx($res, string $prefix): void
    {
        $res->assertOk();
        $disp = (string) $res->headers->get('content-disposition');
        $this->assertStringContainsString($prefix, $disp);
        $this->assertStringContainsString('.xlsx', $disp);
    }

    private function seedPlanWithTask(): MaintenancePlan
    {
        $plan = Maintenance::savePlan([
            'name' => 'Servis Genset ' . $this->uid(), 'asset_type' => 'other', 'asset_label' => 'Genset Uji ' . $this->uid(),
            'interval_value' => 1, 'interval_unit' => 'month', 'next_due_at' => now()->addDay()->toDateString(), 'is_active' => true,
            'checklist' => [['label' => 'Ganti oli', 'require_photo' => true], ['label' => 'Jam operasi', 'require_value' => true, 'unit' => 'jam']],
        ]);
        $this->assertNotNull(Maintenance::generateForPlan($plan, null, true));
        return $plan;
    }

    // ── Ekspor halaman ───────────────────────────────────────────────────────

    public function test_ekspor_perawatan_berkala(): void
    {
        $plan = $this->seedPlanWithTask();
        $this->actingAs($this->staff());

        $this->assertXlsx($this->get(route('maintenance.tasks.export', ['status' => 'open', 'month' => now()->addDay()->format('Y-m')])), 'perawatan-tugas-');
        $this->assertXlsx($this->get(route('maintenance.export-compliance', ['months' => 6])), 'perawatan-kepatuhan-');
        $this->assertXlsx($this->get(route('maintenance.history.export', ['asset_type' => 'other', 'asset_label' => $plan->asset_label])), 'perawatan-riwayat-other-');

        // Tombol ekspor tampil di halaman.
        $this->get(route('maintenance.tasks'))->assertOk()->assertSee(route('maintenance.tasks.export'), false)->assertSee('Ekspor Excel');
        $this->get(route('maintenance.plans'))->assertOk()->assertSee('#form-imp-rencana-perawatan', false);
    }

    public function test_filter_ekspor_tugas_sama_dengan_halaman(): void
    {
        $plan = $this->seedPlanWithTask();
        $req = \Illuminate\Http\Request::create('/', 'GET', ['search' => $plan->asset_label, 'status' => 'open']);
        $this->assertSame(1, \App\Http\Controllers\Features\MaintenanceExportController::taskQuery($req)->count());
        $req = \Illuminate\Http\Request::create('/', 'GET', ['search' => $plan->asset_label, 'status' => 'done']);
        $this->assertSame(0, \App\Http\Controllers\Features\MaintenanceExportController::taskQuery($req)->count());
        $req = \Illuminate\Http\Request::create('/', 'GET', ['search' => $plan->asset_label, 'month' => now()->addYears(2)->format('Y-m')]);
        $this->assertSame(0, \App\Http\Controllers\Features\MaintenanceExportController::taskQuery($req)->count());
    }

    public function test_ekspor_sewa_tiang_dan_izin(): void
    {
        $pole = Poles::savePole(['code' => 'UJI-' . $this->uid(), 'owner_type' => 'pln', 'status' => 'active', 'latitude' => '-6.2', 'longitude' => '106.8']);
        $lease = Poles::saveLease(['name' => 'Sewa Uji ' . $this->uid(), 'lessor_type' => 'pln', 'lessor_name' => 'PLN Uji',
            'price_per_pole' => 5000, 'billing_period' => 'monthly', 'start_date' => '2026-11-01', 'pole_ids' => [$pole->id]]);
        Poles::recordPayment($lease->loadCount('poles'), ['paid_at' => '2026-11-05']);
        Poles::savePermit(['permit_type' => 'tiang', 'title' => 'Izin Uji ' . $this->uid(), 'issuer' => 'Kelurahan', 'scope_type' => 'poles', 'pole_ids' => [$pole->id]]);
        $this->actingAs($this->staff());

        $this->assertXlsx($this->get(route('poles.poles.export', ['search' => $pole->code])), 'tiang-');
        $this->assertXlsx($this->get(route('poles.leases.export', ['status' => 'active'])), 'kontrak-sewa-tiang-');
        $this->assertXlsx($this->get(route('poles.permits.export', ['permit_type' => 'tiang'])), 'izin-jaringan-');
        $this->get(route('poles.leases'))->assertOk()->assertSee('Ekspor Excel');
    }

    public function test_ekspor_stok_menipis_dan_jadwal_pemasangan(): void
    {
        $this->actingAs($this->staff());
        $this->assertXlsx($this->get(route('inventory.low-stock.export')), 'stok-menipis-');
        $this->assertXlsx($this->get(route('booking.export', ['view' => 'week', 'status' => 'all'])), 'jadwal-pemasangan-');
        $this->assertXlsx($this->get(route('booking.export', ['from' => '2026-01-01', 'to' => '2026-12-31'])), 'jadwal-pemasangan-');
        $this->get(route('booking.index'))->assertOk()->assertSee(route('booking.export'), false);
    }

    public function test_rentang_ekspor_jadwal(): void
    {
        $r = fn (array $q) => \App\Http\Controllers\Features\BookingExportController::range(\Illuminate\Http\Request::create('/', 'GET', $q));
        [$f, $t] = $r(['view' => 'week', 'date' => '2026-12-02']);
        $this->assertSame(['2026-11-30', '2026-12-06'], [$f->toDateString(), $t->toDateString()]);
        [$f, $t] = $r(['from' => '2026-12-31', 'to' => '2026-12-01']);
        $this->assertSame(['2026-12-01', '2026-12-31'], [$f->toDateString(), $t->toDateString()]);
        [$f, $t] = $r(['from' => '2026-01-01', 'to' => '2030-01-01']);
        $this->assertSame(\App\Http\Controllers\Features\BookingExportController::MAX_DAYS, (int) $f->diffInDays($t));
    }

    public function test_sensor_nominal_memblokir_ekspor(): void
    {
        $this->actingAs($this->staff(hideNominal: true));
        foreach (['maintenance.tasks.export', 'maintenance.export-compliance', 'poles.poles.export', 'poles.leases.export',
                  'poles.permits.export', 'inventory.low-stock.export', 'booking.export'] as $name) {
            $this->get(route($name))->assertRedirect();
        }
        $this->get(route('poles.leases'))->assertOk()->assertDontSee('Ekspor Excel');
    }

    // ── Registry ─────────────────────────────────────────────────────────────

    public function test_registry_jenis_operasional(): void
    {
        foreach (['rencana-perawatan', 'tiang-jaringan', 'kontrak-sewa-tiang', 'izin-jaringan', 'slot-jadwal-pasang', 'tanggal-tutup-pasang'] as $key) {
            $t = Registry::get($key);
            $this->assertNotNull($t, $key);
            $this->assertSame('operasional', $t['group']);
            $this->assertTrue(class_exists($t['import']));
            $this->assertIsObject(($t['template'])());
            $this->assertIsObject(($t['export'])());
            $this->assertNotNull(Registry::count($t), $key);
        }
        $this->actingAs($this->staff());
        $this->assertXlsx($this->get(route('settings.import.template', 'rencana-perawatan')), 'template-rencana-perawatan');
        $this->assertXlsx($this->get(route('settings.import.export', 'kontrak-sewa-tiang')), 'data-kontrak-sewa-tiang-');
    }

    // ── Importer ─────────────────────────────────────────────────────────────

    public function test_impor_rencana_perawatan_upsert_dan_validasi(): void
    {
        $name = 'Rencana Impor ' . $this->uid();
        $asset = 'Tower Uji ' . $this->uid();
        $row = ['nama' => $name, 'tipe_aset' => 'Lainnya', 'aset' => $asset, 'interval' => 2, 'satuan_interval' => 'minggu',
            'jatuh_tempo_berikutnya' => '15/01/2027', 'teknisi' => '', 'tim_role' => '', 'aktif' => 'ya',
            'checklist' => "Cek grounding [foto]; Tegangan [nilai:V]\nKebersihan", 'catatan' => 'impor'];

        $imp = new MaintenancePlanImport();
        $imp->collection($this->rows($row, ['nama' => 'Tanpa Tipe', 'tipe_aset' => 'gedung', 'aset' => 'x', 'checklist' => 'a']));
        $this->assertSame(1, $imp->imported);
        $this->assertSame(1, $imp->skipped);
        $this->assertStringContainsString('tipe_aset', $imp->errors[0]);

        $plan = MaintenancePlan::where('name', $name)->firstOrFail();
        $this->assertSame('other', $plan->asset_type);
        $this->assertSame('week', $plan->interval_unit);
        $this->assertSame('2027-01-15', $plan->next_due_at->toDateString());
        $items = $plan->checklistItems();
        $this->assertCount(3, $items);
        $this->assertTrue($items[0]['require_photo']);
        $this->assertSame('Cek grounding', $items[0]['label']);
        $this->assertTrue($items[1]['require_value']);
        $this->assertSame('V', $items[1]['unit']);
        $this->assertSame('Cek grounding [foto]; Tegangan [nilai:V]; Kebersihan', MaintenancePlanImport::formatChecklist($items));

        // Impor ulang (kunci nama + aset, beda huruf) → diperbarui, checklist & jatuh tempo kosong = tetap.
        $imp = new MaintenancePlanImport();
        $imp->collection($this->rows(['nama' => mb_strtoupper($name), 'tipe_aset' => 'other', 'aset' => $asset, 'interval' => 3,
            'satuan_interval' => 'bulan', 'aktif' => 'tidak']));
        $this->assertSame([0, 1, 0], [$imp->imported, $imp->updated, $imp->skipped], implode(' | ', $imp->errors));
        $plan->refresh();
        $this->assertSame(1, MaintenancePlan::where('asset_label', $asset)->count());
        $this->assertSame([3, 'month', false], [$plan->interval_value, $plan->interval_unit, $plan->is_active]);
        $this->assertCount(3, $plan->checklistItems());
        $this->assertSame('2027-01-15', $plan->next_due_at->toDateString());

        // Rencana baru tanpa jatuh tempo / checklist ditolak.
        $imp = new MaintenancePlanImport();
        $imp->collection($this->rows(['nama' => 'Baru ' . $this->uid(), 'tipe_aset' => 'other', 'aset' => 'Aset Baru', 'checklist' => 'Cek']));
        $this->assertSame(1, $imp->skipped);
        $this->assertStringContainsString('jatuh_tempo_berikutnya', $imp->errors[0]);
    }

    public function test_impor_ditolak_tanpa_izin_edit_modul(): void
    {
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Staf Ops Lihat ' . $this->uid(), 'guard_name' => 'web']);
        $u = $this->staff();
        $u->syncRoles([$r]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs(User::on('mysql')->findOrFail($u->id));

        $imp = new BookingClosedDateImport();
        $imp->collection($this->rows(['tanggal' => '2031-07-01', 'alasan' => 'tidak boleh']));
        $this->assertSame([0, 1], [$imp->imported, $imp->skipped]);
        $this->assertStringContainsString(InstallBooking::PERMISSION_EDIT, $imp->errors[0]);
        $this->assertSame(0, BookingClosedDate::whereDate('date', '2031-07-01')->count());
    }

    public function test_impor_tiang_kontrak_dan_izin(): void
    {
        $code = 'UJI-' . $this->uid();
        $imp = new PoleImport();
        $imp->collection($this->rows(
            ['kode' => strtolower($code), 'pemilik' => 'Telkom', 'latitude' => '-6,25', 'longitude' => '106,8', 'status' => 'rencana', 'alamat' => 'Jl. Uji'],
            ['kode' => 'UJI-' . $this->uid(), 'status' => 'miring'],
        ));
        $this->assertSame([1, 1], [$imp->imported, $imp->skipped]);
        $pole = Pole::where('code', $code)->firstOrFail();
        $this->assertSame(['telkom', 'planned', 'Jl. Uji'], [$pole->owner_type, $pole->status, $pole->address]);

        $imp = new PoleImport();
        $imp->collection($this->rows(['kode' => $code, 'status' => 'active']));
        $this->assertSame([0, 1], [$imp->imported, $imp->updated]);
        $this->assertSame('Jl. Uji', $pole->fresh()->address); // kolom kosong tidak menimpa
        $this->assertSame('active', $pole->fresh()->status);

        // Kontrak sewa: kunci nomor_kontrak, kode_tiang → daftar tiang.
        $no = 'SPK-' . $this->uid();
        $lease = ['nama' => 'Sewa Impor', 'jenis_pemilik' => 'pln', 'nama_pemilik' => 'PLN Uji', 'nomor_kontrak' => $no,
            'kode_tiang' => $code, 'harga_per_tiang' => '15.000', 'periode' => 'bulanan', 'tanggal_mulai' => '2026-12-01', 'status' => 'aktif'];
        $imp = new PoleLeaseImport();
        $imp->collection($this->rows($lease, ['nama' => 'Salah', 'nama_pemilik' => 'X', 'harga_per_tiang' => 1000, 'tanggal_mulai' => '2026-12-01', 'kode_tiang' => 'TIDAK-ADA-' . $this->uid()]));
        $this->assertSame([1, 1], [$imp->imported, $imp->skipped], implode(' | ', $imp->errors));
        $this->assertStringContainsString('kode tiang tidak ditemukan', $imp->errors[0]);
        $l = PoleLease::where('contract_number', $no)->firstOrFail();
        $this->assertEquals(15000.0, (float) $l->price_per_pole);
        $this->assertSame([$pole->id], $l->poles()->pluck('poles.id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('2026-12-01', $l->next_due_date->toDateString());

        $imp = new PoleLeaseImport();
        $imp->collection($this->rows(array_merge($lease, ['nama' => 'Sewa Impor Ubah', 'kode_tiang' => '', 'harga_per_tiang' => 20000, 'periode' => 'tahunan'])));
        $this->assertSame([0, 1], [$imp->imported, $imp->updated], implode(' | ', $imp->errors));
        $l->refresh();
        $this->assertSame(['Sewa Impor Ubah', 'yearly'], [$l->name, $l->billing_period]);
        $this->assertSame(1, $l->poles()->count()); // kode_tiang kosong = daftar tiang tetap
        $this->assertSame(1, PoleLease::where('contract_number', $no)->count());

        // Izin: kunci nama + penerbit (tanpa nomor), cakupan tiang.
        $title = 'Izin Impor ' . $this->uid();
        $permit = ['jenis_izin' => 'galian', 'nama_izin' => $title, 'penerbit' => 'Dinas PU', 'berlaku_dari' => '2026-01-01',
            'berlaku_sampai' => '2027-06-30', 'cakupan' => 'tiang', 'kode_tiang' => $code, 'status' => 'aktif'];
        $imp = new PolePermitImport();
        $imp->collection($this->rows($permit, ['jenis_izin' => 'tiang', 'nama_izin' => 'X', 'penerbit' => 'Y', 'cakupan' => 'planet']));
        $this->assertSame([1, 1], [$imp->imported, $imp->skipped], implode(' | ', $imp->errors));
        $p = PolePermit::where('title', $title)->firstOrFail();
        $this->assertSame(['galian', 'poles', '2027-06-30'], [$p->permit_type, $p->scope_type, $p->valid_until->toDateString()]);
        $this->assertSame(1, $p->poles()->count());

        $imp = new PolePermitImport();
        $imp->collection($this->rows(array_merge($permit, ['penerbit' => 'dinas pu', 'status' => 'dicabut', 'kode_tiang' => ''])));
        $this->assertSame([0, 1], [$imp->imported, $imp->updated], implode(' | ', $imp->errors));
        $this->assertSame('revoked', $p->fresh()->status);
        $this->assertSame(1, $p->poles()->count());
    }

    public function test_impor_slot_dan_tanggal_tutup_jadwal(): void
    {
        $row = ['hari' => 'Senin, 2', 'jam_mulai' => '05:13', 'jam_selesai' => '06:47', 'kuota' => 2, 'aktif' => 'ya', 'catatan' => 'uji'];
        $imp = new BookingSlotImport();
        $imp->collection($this->rows($row, ['hari' => 'Senin', 'jam_mulai' => '09:00', 'jam_selesai' => '08:00', 'kuota' => 1]));
        $this->assertSame([2, 1], [$imp->imported, $imp->skipped], implode(' | ', $imp->errors));
        $this->assertSame(2, BookingSlot::where('start_time', '05:13')->where('end_time', '06:47')->whereNull('zone_id')->count());

        $imp = new BookingSlotImport();
        $imp->collection($this->rows(array_merge($row, ['kuota' => 7])));
        $this->assertSame([0, 2], [$imp->imported, $imp->updated]);
        $this->assertSame([7], BookingSlot::where('start_time', '05:13')->pluck('quota')->unique()->values()->all());

        $imp = new BookingClosedDateImport();
        $imp->collection($this->rows(
            ['tanggal' => '2031-03-02', 'sampai_tanggal' => '04/03/2031', 'area' => '', 'alasan' => 'Libur uji'],
            ['tanggal' => 'besok'],
            ['tanggal' => '2031-05-01', 'area' => 'Zona Tidak Ada ' . $this->uid()],
        ));
        $this->assertSame([3, 2], [$imp->imported, $imp->skipped], implode(' | ', $imp->errors));
        $this->assertSame(3, BookingClosedDate::whereDate('date', '>=', '2031-03-02')->whereDate('date', '<=', '2031-03-04')->whereNull('zone_id')->count());

        $imp = new BookingClosedDateImport();
        $imp->collection($this->rows(['tanggal' => '2031-03-03', 'alasan' => 'Alasan baru']));
        $this->assertSame([0, 1], [$imp->imported, $imp->updated]);
        $this->assertSame('Alasan baru', BookingClosedDate::whereDate('date', '2031-03-03')->whereNull('zone_id')->value('reason'));
    }
}

