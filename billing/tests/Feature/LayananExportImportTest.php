<?php

namespace Tests\Feature;

use App\Exports\Generic\RowsExport;
use App\Imports\FupRuleImport;
use App\Imports\FupTopupImport;
use App\Imports\LoyaltyAdjustmentImport;
use App\Imports\LoyaltyRewardImport;
use App\Imports\SpeedBoostProductImport;
use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Models\User;
use App\Support\DataTransfer\Registry;
use App\Support\DataTransfer\Types\FiturLayanan;
use App\Support\Features\Boost;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\Models\CustomerFupTopup;
use App\Support\Features\Fup\Models\FupRule;
use App\Support\Features\Fup\Models\FupTopup;
use App\Support\Features\Fup\Models\FupUsage;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyReward;
use App\Support\Features\Promo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Ekspor & Impor Layanan Pelanggan (1.0.62): importer FUP (aturan + produk kuota), Poin Loyalitas (hadiah +
 * penyesuaian poin lewat layanan Loyalty, idempoten), produk Speed Boost; ekspor Excel halaman modul (FUP, poin,
 * boost, voucher, promo, ubah paket/cuti) + sensor nominal; kartu Registry & upload lewat Pengaturan › Import Data.
 */
class LayananExportImportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $perCompany = [
                'migrations/2026_11_20_260000_create_wallet_tables.php',
                'migrations/2026_11_22_100000_create_speed_boost_tables.php',
                'migrations/2026_11_24_110000_add_target_to_customer_notifications.php',
                'migrations/2026_11_29_120000_create_fup_tables.php',
                'migrations/2026_11_29_130000_create_loyalty_tables.php',
                'migrations/2026_11_20_210000_create_hotspot_voucher_tables.php',
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($perCompany as $f) {
                    $f = $app->databasePath($f);
                    try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) { /* tes terkait di-skip */ }
                }
                DB::setDefaultConnection($original);
            }
            foreach (['migrations/2026_11_20_220000_create_promo_tables.php', 'migrations/2026_11_20_250000_create_package_change_tables.php'] as $f) {
                $f = $app->databasePath($f);
                try { if (is_file($f)) (require $f)->up(); } catch (\Throwable) {}
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!Fup::ready(self::CONN) || !Loyalty::ready(self::CONN) || !Boost::ready(self::CONN)) {
            $this->markTestSkipped('Migration FUP / Poin Loyalitas / Speed Boost belum dijalankan.');
        }
        $this->withoutVite();
        Http::preventStrayRequests();
        CustomerNotifier::flushCache();
        Promo::resetReady();
        foreach (['loyalty_enabled' => '1', 'loyalty_notify_wa' => '0', 'loyalty_expiry_months' => '12',
                  'fup_enabled' => '1', 'boost_enabled' => '1', 'customer_notif_enabled' => '0'] as $k => $v) {
            Setting::set($k, $v);
        }
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function makeAdmin(bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Admin Layanan', 'email' => 'lyn_' . uniqid() . '@tes.local', 'password' => bcrypt('x'),
            'company_id' => 1, 'hide_nominal' => $hideNominal, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function makePackage(string $name): int
    {
        return DB::connection(self::CONN)->table('packages')->insertGetId([
            'name' => $name, 'speed_download' => 20480, 'speed_upload' => 20480, 'price' => 150000,
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeCustomer(array $attrs = []): Customer
    {
        return Customer::on(self::CONN)->findOrFail($this->insertCustomer(self::CONN, $attrs));
    }

    /** Jalankan importer dengan baris berheading (seperti WithHeadingRow). */
    private function runImport(object $importer, array $rows): object
    {
        $importer->collection(new Collection(array_map(fn ($r) => new Collection($r), $rows)));
        return $importer;
    }

    // ── Import: FUP ──────────────────────────────────────────────────────────

    public function test_import_aturan_fup_upsert_per_paket_dan_validasi(): void
    {
        $this->actingAs($this->makeAdmin());
        $name = 'Paket FUP Imp ' . uniqid();
        $pkg = $this->makePackage($name);

        $imp = $this->runImport(new FupRuleImport(), [
            ['paket' => mb_strtoupper($name), 'aktif' => 'ya', 'kuota_gb' => 300, 'throttle_upload' => '2M', 'throttle_download' => '5M',
             'malam_aktif' => 'ya', 'malam_mulai' => '23:00', 'malam_selesai' => '06:00', 'malam_upload' => '', 'malam_download' => '',
             'malam_tidak_dihitung' => 'ya', 'malam_saat_throttle' => 'tidak'],
            ['paket' => 'Paket Tidak Ada ' . uniqid(), 'kuota_gb' => 10, 'throttle_upload' => '1M', 'throttle_download' => '1M'],
        ]);
        $this->assertSame(1, $imp->imported);
        $this->assertSame(1, $imp->skipped);
        $this->assertStringContainsString('tidak ditemukan', $imp->errors[0]);

        $rule = FupRule::where('package_id', $pkg)->firstOrFail();
        $this->assertEquals(300.0, (float) $rule->quota_gb);
        $this->assertSame('5M', $rule->throttle_rate_down);
        $this->assertTrue($rule->night_enabled);
        $this->assertSame('23:00', $rule->night_start);
        $this->assertTrue($rule->night_uncounted);
        $this->assertFalse($rule->night_for_throttled);

        // Re-import: diperbarui, tidak dobel. Kuota tanpa throttle → ditolak.
        $imp = $this->runImport(new FupRuleImport(), [
            ['paket' => $name, 'kuota_gb' => 500, 'throttle_upload' => '3M', 'throttle_download' => '6M'],
        ]);
        $this->assertSame(0, $imp->imported);
        $this->assertSame(1, $imp->updated);
        $this->assertSame(1, FupRule::where('package_id', $pkg)->count());
        $this->assertEquals(500.0, (float) FupRule::where('package_id', $pkg)->value('quota_gb'));

        $imp = $this->runImport(new FupRuleImport(), [['paket' => $name, 'kuota_gb' => 100, 'throttle_upload' => '', 'throttle_download' => '']]);
        $this->assertSame(1, $imp->skipped);
        $this->assertStringContainsString('throttle', $imp->errors[0]);
        $this->assertEquals(500.0, (float) FupRule::where('package_id', $pkg)->value('quota_gb'));
    }

    public function test_import_produk_kuota_fup_kunci_nama_paket(): void
    {
        $this->actingAs($this->makeAdmin());
        $name = 'Tambah Imp ' . uniqid();
        $rows = [['nama' => $name, 'paket' => '', 'kuota_gb' => 10, 'harga' => '15.000', 'berlaku_hari' => 0, 'aktif' => 'ya']];

        $imp = $this->runImport(new FupTopupImport(), $rows);
        $this->assertSame(1, $imp->imported);
        $rows[0]['harga'] = 20000;
        $imp = $this->runImport(new FupTopupImport(), $rows);
        $this->assertSame(1, $imp->updated);
        $this->assertSame(1, FupTopup::where('name', $name)->count());
        $this->assertEquals(20000.0, (float) FupTopup::where('name', $name)->value('price'));

        $imp = $this->runImport(new FupTopupImport(), [['nama' => $name . ' X', 'kuota_gb' => 0, 'harga' => 1000]]);
        $this->assertSame(1, $imp->skipped);
        $this->assertStringContainsString('kuota_gb', $imp->errors[0]);
    }

    // ── Import: Poin Loyalitas ───────────────────────────────────────────────

    public function test_import_hadiah_poin_validasi_tipe(): void
    {
        $this->actingAs($this->makeAdmin());
        $boost = SpeedBoost::create(['name' => 'Boost Hadiah ' . uniqid(), 'rate_limit_up' => '50M', 'rate_limit_down' => '50M',
            'duration_hours' => 24, 'price' => 10000, 'is_active' => true, 'sort_order' => 0]);
        $n = uniqid();

        $imp = $this->runImport(new LoyaltyRewardImport(), [
            ['nama' => "Saldo {$n}", 'tipe' => 'saldo', 'poin' => 100, 'nilai' => 10000],
            ['nama' => "Boost {$n}", 'tipe' => 'boost', 'poin' => 150, 'speed_boost' => mb_strtolower($boost->name)],
            ['nama' => "Potong {$n}", 'tipe' => 'potongan_tagihan', 'poin' => 200, 'nilai' => ''],
            ['nama' => "Boost2 {$n}", 'tipe' => 'boost', 'poin' => 150, 'speed_boost' => ''],
        ]);
        $this->assertSame(2, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $this->assertSame($boost->id, (int) LoyaltyReward::where('name', "Boost {$n}")->value('speed_boost_id'));
        $this->assertSame(0, (int) LoyaltyReward::where('name', "Boost {$n}")->value('value'));

        $imp = $this->runImport(new LoyaltyRewardImport(), [['nama' => "saldo {$n}", 'tipe' => 'saldo', 'poin' => 120, 'nilai' => 12000, 'aktif' => 'tidak']]);
        $this->assertSame(1, $imp->updated);
        $r = LoyaltyReward::where('name', "saldo {$n}")->firstOrFail();
        $this->assertSame(120, $r->points);
        $this->assertFalse($r->is_active);
    }

    public function test_import_penyesuaian_poin_lewat_layanan_dan_idempoten(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();

        $rows = [
            ['id_pelanggan' => $a->customer_id, 'poin' => 50, 'catatan' => 'Kompensasi gangguan', 'kode_ref' => 'KOMP-' . $a->id],
            ['id_pelanggan' => $b->customer_id, 'poin' => 30, 'catatan' => 'Bonus', 'kode_ref' => ''],
            ['id_pelanggan' => $b->customer_id, 'poin' => -100, 'catatan' => 'Koreksi', 'kode_ref' => ''],   // saldo kurang
            ['id_pelanggan' => 'TIDAK-ADA-' . uniqid(), 'poin' => 10, 'catatan' => 'x'],
            ['id_pelanggan' => $a->customer_id, 'poin' => 0, 'catatan' => 'nol'],
        ];
        $imp = $this->runImport(new LoyaltyAdjustmentImport(), $rows);
        $this->assertSame(2, $imp->imported);
        $this->assertSame(3, $imp->skipped);
        $this->assertSame(50, Loyalty::balance($a));
        $this->assertSame(30, Loyalty::balance($b));

        $row = DB::table('customer_points')->where('customer_id', $a->id)->where('ref', 'import:KOMP-' . $a->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('adjustment', $row->source);
        $this->assertSame($admin->id, (int) $row->created_by);
        $this->assertNotNull($row->expires_at);

        // File yang sama diimport ulang → tidak menggandakan poin.
        $imp = $this->runImport(new LoyaltyAdjustmentImport(), array_slice($rows, 0, 2));
        $this->assertSame(0, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $this->assertSame(50, Loyalty::balance($a));

        // Pengurangan lewat Loyalty::spend.
        $imp = $this->runImport(new LoyaltyAdjustmentImport(), [['id_pelanggan' => $a->customer_id, 'poin' => -20, 'catatan' => 'Tarik', 'kode_ref' => 'T1']]);
        $this->assertSame(1, $imp->imported);
        $this->assertSame(30, Loyalty::balance($a));

        // Export kartu = riwayat koreksi; mengimport ulang hasil export tidak mengubah saldo.
        $exportRows = (new \ReflectionMethod(FiturLayanan::class, 'adjustRows'))->invoke(null);
        $mine = array_values(array_filter($exportRows, fn ($r) => in_array($r[0], [$a->customer_id, $b->customer_id], true)));
        $this->assertCount(3, $mine);
        $imp = $this->runImport(new LoyaltyAdjustmentImport(), array_map(fn ($r) => array_combine(FiturLayanan::ADJUST_HEADINGS, $r), $mine));
        $this->assertSame(0, $imp->imported);
        $this->assertSame(30, Loyalty::balance($a));
        $this->assertSame(30, Loyalty::balance($b));
    }

    // ── Import: Speed Boost ──────────────────────────────────────────────────

    public function test_import_produk_speed_boost_normalisasi_dan_upsert(): void
    {
        $this->actingAs($this->makeAdmin());
        $name = 'Boost Imp ' . uniqid();
        $imp = $this->runImport(new SpeedBoostProductImport(), [
            ['nama' => $name, 'upload' => '', 'download' => '50m', 'durasi_jam' => 24, 'harga' => 10000],
            ['nama' => $name . ' B', 'upload' => '', 'download' => '', 'profil_mikrotik' => '', 'durasi_jam' => 3, 'harga' => 5000],
            ['nama' => $name . ' C', 'download' => '10M', 'durasi_jam' => 0, 'harga' => 5000],
        ]);
        $this->assertSame(1, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $b = SpeedBoost::where('name', $name)->firstOrFail();
        $this->assertSame('50M', $b->rate_limit_up);
        $this->assertSame('50M', $b->rate_limit_down);

        $imp = $this->runImport(new SpeedBoostProductImport(), [['nama' => $name, 'download' => '512K', 'durasi_jam' => 12, 'harga' => 7000, 'aktif' => 'tidak']]);
        $this->assertSame(1, $imp->updated);
        $b->refresh();
        $this->assertSame('512k', $b->rate_limit_down);
        $this->assertSame(12, $b->duration_hours);
        $this->assertFalse($b->is_active);
        $this->assertSame(1, SpeedBoost::where('name', $name)->count());
    }

    public function test_upload_lewat_halaman_import_data_dan_kartu_registry(): void
    {
        $this->actingAs($this->makeAdmin());
        foreach (['fup-aturan', 'fup-produk', 'loyalty-hadiah', 'loyalty-koreksi', 'boost-produk'] as $key) {
            $t = Registry::get($key);
            $this->assertNotNull($t, $key);
            $this->assertSame('billing', $t['group']);
            $this->get(route('settings.import.template', $key))->assertOk();
            $this->get(route('settings.import.export', $key))->assertOk();
        }

        $name = 'Boost Upload ' . uniqid();
        $content = Excel::raw(new RowsExport('Data', FiturLayanan::BOOST_HEADINGS, [
            [$name, 'tes', '20M', '20M', '', 6, 4000, 0, true],
        ]), \Maatwebsite\Excel\Excel::XLSX);
        $file = UploadedFile::fake()->createWithContent('boost.xlsx', $content);
        $this->post(route('settings.import.do', 'boost-produk'), ['file' => $file])
            ->assertRedirect()->assertSessionHas('import_success');
        $this->assertSame(6, (int) SpeedBoost::where('name', $name)->value('duration_hours'));
    }

    // ── Ekspor halaman modul ─────────────────────────────────────────────────

    public function test_ekspor_excel_halaman_modul(): void
    {
        $this->actingAs($this->makeAdmin());
        $pkg = $this->makePackage('Paket Ekspor ' . uniqid());
        FupRule::create(['package_id' => $pkg, 'is_active' => true, 'quota_gb' => 10, 'throttle_rate_up' => '1M', 'throttle_rate_down' => '2M']);
        $c = $this->makeCustomer(['package_id' => $pkg, 'name' => 'Pelanggan Ekspor Layanan']);
        FupUsage::create(['customer_id' => $c->id, 'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->startOfMonth()->addMonth()->toDateString(), 'counted_bytes' => 5 * Fup::GB, 'night_bytes' => 0]);
        CustomerFupTopup::create(['customer_id' => $c->id, 'name' => 'Tambah 5 GB', 'period_start' => now()->startOfMonth()->toDateString(),
            'gb' => 5, 'price' => 20000, 'source' => 'admin']);
        Loyalty::adjust($c, 40, 'Tes ekspor');
        $boost = SpeedBoost::create(['name' => 'Boost Ekspor ' . uniqid(), 'rate_limit_up' => '50M', 'rate_limit_down' => '50M',
            'duration_hours' => 24, 'price' => 10000, 'is_active' => true, 'sort_order' => 0]);
        CustomerBoost::create(['customer_id' => $c->id, 'speed_boost_id' => $boost->id, 'status' => 'expired',
            'starts_at' => now()->subDay(), 'ends_at' => now(), 'price' => 10000, 'source' => 'admin']);

        $routes = [
            ['fup.export', ['search' => 'Ekspor Layanan'], 'pemakaian-fup'],
            ['fup.export', ['periode' => now()->format('Y-m')], 'pemakaian-fup-'],
            ['fup.export-topups', ['from' => now()->subDay()->toDateString()], 'riwayat-tambahan-kuota'],
            ['loyalty.export', ['source' => 'adjustment'], 'ledger-poin'],
            ['loyalty.export-saldo', [], 'saldo-poin'],
            ['loyalty.export-penukaran', [], 'penukaran-poin'],
            ['boosts.export', ['status' => 'all'], 'speed-boost'],
            ['vouchers.codes.export', ['status' => 'baru'], 'kode-voucher'],
            ['vouchers.sales.export', ['from' => now()->toDateString()], 'penjualan-voucher'],
            ['package-changes.export', ['tab' => 'paket', 'status' => 'all'], 'ubah-paket'],
            ['package-changes.export', ['tab' => 'cuti', 'status' => 'all'], 'cuti-berlangganan'],
        ];
        if (Promo::ready()) $routes[] = ['promo.usages.export', [], 'pemakaian-promo'];

        foreach ($routes as [$name, $params, $file]) {
            $res = $this->get(route($name, $params));
            $res->assertOk();
            $disp = (string) $res->headers->get('content-disposition');
            $this->assertStringContainsString($file, $disp, $name);
            $this->assertStringContainsString('.xlsx', $disp, $name);
        }

        // Tombol ada di halaman (pengguna tanpa sensor nominal).
        $this->get(route('fup.index'))->assertOk()->assertSee(route('fup.export'), false)->assertSee('#form-imp-fup-aturan', false);
        $this->get(route('loyalty.index'))->assertOk()->assertSee(route('loyalty.export-saldo'), false)->assertSee('#form-imp-loyalty-koreksi', false);
        $this->get(route('boosts.index'))->assertOk()->assertSee('Ekspor Excel');
        $this->get(route('boosts.products.index'))->assertOk()->assertSee('#form-imp-boost-produk', false);
        $this->get(route('package-changes.index'))->assertOk()->assertSee(route('package-changes.export'), false);
        $this->get(route('vouchers.codes'))->assertOk()->assertSee(route('vouchers.codes.export'), false);
    }

    public function test_ekspor_diblokir_untuk_sensor_nominal(): void
    {
        $this->actingAs($this->makeAdmin(hideNominal: true));
        foreach (['fup.export', 'fup.export-topups', 'loyalty.export', 'loyalty.export-saldo', 'loyalty.export-penukaran',
                  'boosts.export', 'vouchers.codes.export', 'vouchers.sales.export', 'package-changes.export'] as $name) {
            $res = $this->get(route($name));
            $res->assertRedirect();
            $this->assertStringNotContainsString('.xlsx', (string) $res->headers->get('content-disposition'), $name);
        }
        $this->get(route('boosts.index'))->assertOk()->assertDontSee('Ekspor Excel');
    }
}
