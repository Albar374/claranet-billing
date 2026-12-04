<?php

namespace Tests\Feature;

use App\Imports\InvestorContractImport;
use App\Imports\InvestorImport;
use App\Imports\ProfitCostItemImport;
use App\Models\CustomerContract;
use App\Models\OwnerReport as OwnerReportModel;
use App\Models\User;
use App\Support\DataTransfer\Registry;
use App\Support\Features\Approval\Approval;
use App\Support\Features\Approval\ApprovalRequest;
use App\Support\Features\Audit\Audit;
use App\Support\Features\Contract;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Investor\InvestorStatement;
use App\Support\Features\Investor\InvestorStatementLine;
use App\Support\Features\OwnerReport;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Ekspor & impor modul Manajemen & Keuangan (1.0.62):
 *  - Ekspor Excel: Persetujuan Berjenjang (approvals.export, ikut filter), Audit (audit-findings.export-excel),
 *    Bagi Hasil Investor (investor.statements.export + investor.statements.lines.export), Laba per POP/Area
 *    (profit.export-excel), Laporan Owner (owner-report.export), Kontrak Digital (contracts.export).
 *  - User dengan nominal disensor diblokir GuardNominalExport.
 *  - Import registry: 'investor', 'kontrak-investor', 'biaya-laba-pop' — buat/perbarui (idempoten) + validasi.
 */
class ManajemenExportImportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = [
                '2026_11_23_100000_create_contract_tables.php',
                '2026_11_24_120000_create_owner_reports_table.php',
                '2026_11_30_100000_create_audit_findings_table.php',
                '2026_11_30_120000_create_investor_tables.php',
                '2026_12_01_100000_create_approval_requests_table.php',
                '2026_12_01_120000_create_profit_tables.php',
            ];
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                foreach ($files as $f) {
                    $path = $app->databasePath('migrations/' . $f);
                    try { if (is_file($path)) (require $path)->up(); } catch (\Throwable) { /* tes di-skip per fitur */ }
                }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Approval::flushCache();
        Audit::flushCache();
        Profit::flush();
    }

    protected function tearDown(): void
    {
        Profit::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function makeAdmin(bool $hideNominal = false): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Admin Ekspor Manajemen', 'email' => 'mnj_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'hide_nominal' => $hideNominal, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    /** Respons unduhan xlsx → baris sheet pertama (baris 1 = judul kolom). */
    private function xlsxRows($res, string $prefix): array
    {
        $res->assertOk();
        $disp = (string) $res->headers->get('content-disposition');
        $this->assertStringContainsString($prefix, $disp);
        $this->assertStringContainsString('.xlsx', $disp);
        $file = $res->baseResponse->getFile()->getPathname();
        return IOFactory::load($file)->getSheet(0)->toArray(null, false, false, false);
    }

    private function flatText(array $rows): string
    {
        return implode("\n", array_map(fn ($r) => implode('|', array_map(fn ($v) => (string) $v, $r)), $rows));
    }

    /** Baris import seperti hasil WithHeadingRow (Collection per baris). */
    private function importRows(array $rows): Collection
    {
        return collect($rows)->map(fn ($r) => collect($r));
    }

    private function zone(string $name): int
    {
        return DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => $name, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ── Ekspor ──────────────────────────────────────────────────────────────

    public function test_ekspor_persetujuan_mengikuti_filter(): void
    {
        if (!Approval::ready(self::CONN)) $this->markTestSkipped('Tabel approval_requests belum ada.');
        $tag = 'UJIEKS' . random_int(1000, 9999);
        ApprovalRequest::create(['action_key' => 'uji_ekspor', 'summary' => "Diskon {$tag} menunggu", 'amount' => 150000,
            'status' => 'pending', 'requested_name' => 'Kasir Uji']);
        ApprovalRequest::create(['action_key' => 'uji_ekspor', 'summary' => "Diskon {$tag} ditolak", 'amount' => 90000,
            'status' => 'rejected', 'requested_name' => 'Kasir Uji', 'decided_name' => 'Owner Uji', 'decision_note' => 'Tidak wajar']);

        $this->actingAs($this->makeAdmin());
        $this->get(route('approvals.index'))->assertOk()->assertSee('Ekspor Excel');

        $text = $this->flatText($this->xlsxRows($this->get(route('approvals.export', ['status' => 'rejected', 'q' => $tag])), 'persetujuan-'));
        $this->assertStringContainsString("Diskon {$tag} ditolak", $text);
        $this->assertStringContainsString('Tidak wajar', $text);
        $this->assertStringNotContainsString("Diskon {$tag} menunggu", $text);

        // Tanpa status = sama dengan halaman (menunggu)
        $text = $this->flatText($this->xlsxRows($this->get(route('approvals.export', ['q' => $tag])), 'persetujuan-'));
        $this->assertStringContainsString("Diskon {$tag} menunggu", $text);
        $this->assertStringNotContainsString("Diskon {$tag} ditolak", $text);
    }

    public function test_ekspor_excel_audit(): void
    {
        if (!Audit::ready(self::CONN)) $this->markTestSkipped('Tabel audit_findings belum ada.');
        DB::connection(self::CONN)->table('audit_findings')->insert([
            'rule_key' => 'invoice_cancelled', 'severity' => 'high', 'dedup_key' => 'ekspor|' . uniqid(),
            'title' => 'Invoice INV-EKSUJI dibatalkan', 'amount' => 125000, 'actor_name' => 'Kasir Ekspor', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->makeAdmin());
        $this->get(route('audit-findings.index'))->assertOk()->assertSee(route('audit-findings.export-excel'), false);
        $rows = $this->xlsxRows($this->get(route('audit-findings.export-excel', ['status' => 'all', 'q' => 'INV-EKSUJI'])), 'audit-kecurangan-');
        $this->assertSame('Judul', $rows[0][5]);
        $this->assertStringContainsString('Invoice INV-EKSUJI dibatalkan', $this->flatText($rows));
        // CSV lama tetap jalan
        $this->get(route('audit-findings.export', ['status' => 'all']))->assertOk();
    }

    public function test_ekspor_laporan_dan_rincian_bagi_hasil(): void
    {
        if (!InvestorService::ready(self::CONN)) $this->markTestSkipped('Tabel Bagi Hasil Investor belum ada.');
        $i = Investor::create(['name' => 'Investor Ekspor ' . uniqid(), 'is_active' => true]);
        $k = InvestorContract::create(['investor_id' => $i->id, 'name' => 'Kontrak Ekspor Uji', 'capital_amount' => 1000000,
            'start_date' => '2026-01-01', 'share_percent' => 40, 'basis' => 'paid', 'status' => 'active']);
        $s = InvestorStatement::create(['number' => 'BH-EKS-' . uniqid(), 'investor_id' => $i->id, 'contract_id' => $k->id,
            'period' => '2031-04', 'period_start' => '2031-04-01', 'period_end' => '2031-04-30', 'basis' => 'paid',
            'share_percent' => 40, 'base_amount' => 500000, 'share_amount' => 200000, 'net_amount' => 200000, 'status' => 'draft']);
        InvestorStatementLine::create(['statement_id' => $s->id, 'customer_name' => 'Pelanggan Rincian Uji', 'area_name' => 'Area Uji',
            'ref_date' => '2031-04-05', 'amount' => 500000, 'base_amount' => 500000, 'share_amount' => 200000]);

        $this->actingAs($this->makeAdmin());
        $this->get(route('investor.index', ['period' => '2031-04']))->assertOk()->assertSee('Ekspor Excel')->assertSee('form-imp-investor');

        $text = $this->flatText($this->xlsxRows($this->get(route('investor.statements.export', ['period' => '2031-04', 'investor_id' => $i->id])), 'bagi-hasil-investor-2031-04'));
        $this->assertStringContainsString($s->number, $text);
        $this->assertStringContainsString('Kontrak Ekspor Uji', $text);
        $empty = $this->xlsxRows($this->get(route('investor.statements.export', ['period' => '2031-04', 'status' => 'paid', 'investor_id' => $i->id])), 'bagi-hasil-investor-');
        $this->assertCount(1, $empty); // hanya judul kolom

        $this->get(route('investor.statements.show', $s->id))->assertOk()->assertSee(route('investor.statements.lines.export', $s->id), false);
        $text = $this->flatText($this->xlsxRows($this->get(route('investor.statements.lines.export', $s->id)), 'rincian-'));
        $this->assertStringContainsString('Pelanggan Rincian Uji', $text);
    }

    public function test_ekspor_excel_laba_pop(): void
    {
        if (!Profit::ready(self::CONN)) $this->markTestSkipped('Tabel Laba per POP/Area belum ada.');
        $this->actingAs($this->makeAdmin());
        $this->get(route('profit.index', ['dimension' => 'pop', 'period' => '2031-03']))->assertOk()
            ->assertSee('Ekspor Excel')->assertSee('form-imp-biaya-laba-pop');
        $rows = $this->xlsxRows($this->get(route('profit.export-excel', ['dimension' => 'zone', 'period' => '2031-03', 'ex_tax' => 1])), 'laba-zone-2031-03-tanpa-ppn');
        $this->assertSame('Area', $rows[0][0]);
        $this->assertSame('Margin %', end($rows[0]));
        $this->get(route('profit.export', ['dimension' => 'pop', 'period' => '2031-03']))->assertOk(); // CSV lama
    }

    public function test_ekspor_laporan_owner(): void
    {
        if (!OwnerReport::ready(self::CONN)) $this->markTestSkipped('Tabel owner_reports belum ada.');
        OwnerReportModel::create(['period' => 'monthly', 'period_start' => '2031-01-01', 'period_end' => '2031-01-31', 'status' => 'sent',
            'summary' => ['revenue' => ['total' => 7654321, 'prev' => 7000000, 'change_pct' => 9.3], 'customers' => ['active' => 321, 'new' => 12]],
            'sent_to' => [['channel' => 'wa', 'to' => '6281200001111', 'ok' => true]]]);
        $this->actingAs($this->makeAdmin());
        $this->get(route('owner-report.index'))->assertOk()->assertSee(route('owner-report.export'), false);
        $rows = $this->xlsxRows($this->get(route('owner-report.export', ['period' => 'monthly'])), 'laporan-owner-');
        $this->assertSame('Pendapatan', $rows[0][7]);
        $this->assertStringContainsString('7654321', $this->flatText($rows));
        $this->assertStringContainsString('6281200001111', $this->flatText($rows));
    }

    public function test_ekspor_kontrak_digital_mengikuti_filter(): void
    {
        if (!Contract::ready(self::CONN)) $this->markTestSkipped('Tabel Kontrak Digital belum ada.');
        $c = $this->insertCustomer(self::CONN, ['name' => 'Pelanggan Kontrak Ekspor']);
        $tag = 'KTR-EKS-' . random_int(10000, 99999);
        CustomerContract::create(['customer_id' => $c, 'customer_name' => 'Pelanggan Kontrak Ekspor', 'number' => $tag . '-A',
            'token' => \Illuminate\Support\Str::random(40), 'status' => 'signed', 'signer_name' => 'Penanda Uji', 'signed_at' => now()]);
        CustomerContract::create(['customer_id' => $c, 'customer_name' => 'Pelanggan Kontrak Ekspor', 'number' => $tag . '-B',
            'token' => \Illuminate\Support\Str::random(40), 'status' => 'void', 'voided_reason' => 'Salah paket']);

        $this->actingAs($this->makeAdmin());
        $this->get(route('contracts.index'))->assertOk()->assertSee('Ekspor Excel');
        $text = $this->flatText($this->xlsxRows($this->get(route('contracts.export', ['status' => 'signed', 'search' => $tag])), 'kontrak-digital-'));
        $this->assertStringContainsString($tag . '-A', $text);
        $this->assertStringContainsString('Penanda Uji', $text);
        $this->assertStringNotContainsString($tag . '-B', $text);
    }

    public function test_sensor_nominal_memblokir_ekspor(): void
    {
        $this->actingAs($this->makeAdmin(hideNominal: true));
        foreach (['approvals.export', 'audit-findings.export-excel', 'investor.statements.export', 'profit.export-excel',
                     'owner-report.export', 'contracts.export'] as $name) {
            $this->get(route($name))->assertRedirect();
        }
    }

    // ── Import: registry ────────────────────────────────────────────────────

    public function test_registry_memuat_jenis_manajemen(): void
    {
        foreach (['investor' => InvestorImport::class, 'kontrak-investor' => InvestorContractImport::class,
                     'biaya-laba-pop' => ProfitCostItemImport::class] as $key => $cls) {
            $t = Registry::get($key);
            $this->assertNotNull($t, $key);
            $this->assertSame('keuangan', $t['group']);
            $this->assertSame($cls, $t['import']);
            $this->assertIsObject(($t['template'])());
            $this->assertIsObject(($t['export'])());
        }
    }

    // ── Import: investor & kontrak ──────────────────────────────────────────

    public function test_import_investor_dan_kontrak_idempoten(): void
    {
        if (!InvestorService::ready(self::CONN)) $this->markTestSkipped('Tabel Bagi Hasil Investor belum ada.');
        $sfx = substr(uniqid(), -6);
        $zoneA = $this->zone("Zona Impor A {$sfx}");
        $zoneB = $this->zone("Zona Impor B {$sfx}");
        $invName = "Investor Impor {$sfx}";

        $imp = new InvestorImport();
        $imp->collection($this->importRows([
            ['nama' => $invName, 'no_wa' => '081200009999', 'bank' => 'BCA', 'no_rekening' => '0012345678', 'atas_nama' => $invName, 'aktif' => 'ya'],
            ['nama' => '', 'no_wa' => '0812'],
            ['nama' => mb_strtoupper($invName), 'bank' => 'BRI'], // duplikat di file
        ]));
        $this->assertSame(1, $imp->imported);
        $this->assertSame(2, $imp->skipped);
        $inv = Investor::where('name', $invName)->firstOrFail();
        $this->assertSame('0012345678', $inv->bank_account);

        $again = new InvestorImport();
        $again->collection($this->importRows([['nama' => mb_strtolower($invName), 'no_wa' => '081200008888', 'aktif' => 'tidak']]));
        $this->assertSame(0, $again->imported);
        $this->assertSame(1, $again->updated);
        $this->assertSame(1, Investor::whereRaw('LOWER(name) = ?', [mb_strtolower($invName)])->count());
        $inv->refresh();
        $this->assertSame('081200008888', $inv->phone);
        $this->assertSame('0012345678', $inv->bank_account); // kolom tidak ada di file → tidak diubah
        $this->assertFalse($inv->is_active);

        $row = [
            'investor' => $invName, 'nama_kontrak' => 'Kontrak Impor Uji', 'modal' => '15.000.000', 'mulai' => '2026-01-01',
            'selesai' => '', 'bagi_hasil_persen' => 40, 'dasar' => 'paid', 'tanpa_ppn' => 'ya', 'potongan_bulanan' => 50000,
            'ket_potongan' => 'Sewa tiang', 'stop_balik_modal' => 'ya', 'status' => 'active', 'area' => "Zona Impor A {$sfx}",
        ];
        $ki = new InvestorContractImport();
        $ki->collection($this->importRows([
            $row,
            ['investor' => 'Investor Tidak Ada ' . $sfx, 'nama_kontrak' => 'X', 'modal' => 1, 'mulai' => '2026-01-01', 'bagi_hasil_persen' => 10, 'area' => "Zona Impor A {$sfx}"],
            ['investor' => $invName, 'nama_kontrak' => 'Persen Salah', 'modal' => 1, 'mulai' => '2026-01-01', 'bagi_hasil_persen' => 150, 'area' => "Zona Impor A {$sfx}"],
            ['investor' => $invName, 'nama_kontrak' => 'Tanpa Cakupan', 'modal' => 1, 'mulai' => '2026-01-01', 'bagi_hasil_persen' => 10],
            ['investor' => $invName, 'nama_kontrak' => 'Area Salah', 'modal' => 1, 'mulai' => '2026-01-01', 'bagi_hasil_persen' => 10, 'area' => 'Zona Tak Dikenal ' . $sfx],
            ['investor' => $invName, 'nama_kontrak' => 'Tanggal Terbalik', 'modal' => 1, 'mulai' => '2026-05-01', 'selesai' => '2026-01-01', 'bagi_hasil_persen' => 10, 'area' => "Zona Impor A {$sfx}"],
        ]));
        $this->assertSame(1, $ki->imported, implode(' | ', $ki->errors));
        $this->assertSame(5, $ki->skipped);
        $k = InvestorContract::with('areas')->where('investor_id', $inv->id)->where('name', 'Kontrak Impor Uji')->firstOrFail();
        $this->assertEquals(15000000, (float) $k->capital_amount);
        $this->assertTrue($k->stop_at_payback);
        $this->assertSame([['zone', $zoneA]], $k->areas->map(fn ($s) => [$s->scope_type, (int) $s->scope_id])->all());

        // Impor ulang: diperbarui, cakupan diganti; kolom cakupan kosong → cakupan lama dipertahankan
        $ki2 = new InvestorContractImport();
        $ki2->collection($this->importRows([array_merge($row, ['bagi_hasil_persen' => 35, 'area' => "Zona Impor A {$sfx}, Zona Impor B {$sfx}"])]));
        $this->assertSame(1, $ki2->updated, implode(' | ', $ki2->errors));
        $ki3 = new InvestorContractImport();
        $ki3->collection($this->importRows([array_merge($row, ['nama_kontrak' => 'kontrak impor uji', 'area' => '', 'status' => 'Dijeda'])]));
        $this->assertSame(1, $ki3->updated, implode(' | ', $ki3->errors));
        $this->assertSame(1, InvestorContract::where('investor_id', $inv->id)->count());
        $k->refresh()->load('areas');
        $this->assertEquals(40, (float) $k->share_percent);
        $this->assertSame('paused', $k->status);
        $this->assertEqualsCanonicalizing([$zoneA, $zoneB], $k->areas->pluck('scope_id')->map(fn ($v) => (int) $v)->all());
    }

    // ── Import: item biaya Laba per POP/Area ─────────────────────────────────

    public function test_import_item_biaya_laba_pop(): void
    {
        if (!Profit::ready(self::CONN)) $this->markTestSkipped('Tabel Laba per POP/Area belum ada.');
        $sfx = substr(uniqid(), -6);
        $popName = "POP Impor {$sfx}";
        $pop = DB::connection(self::CONN)->table('pops')->insertGetId(['name' => $popName, 'created_at' => now(), 'updated_at' => now()]);
        $zoneName = "Area Impor {$sfx}";
        $zone = $this->zone($zoneName);

        $imp = new ProfitCostItemImport();
        $imp->collection($this->importRows([
            ['dimensi' => 'pop', 'pop_area' => $popName, 'kategori' => 'bandwidth', 'nama' => 'Upstream Uji', 'sumber' => 'fixed',
             'nominal' => '7.500.000', 'alokasi_persen' => 100, 'periode_mulai' => '2026-01', 'aktif' => 'ya'],
            ['dimensi' => 'area', 'pop_area' => $zoneName, 'kategori' => 'Sewa Tempat', 'nama' => 'Sewa Rak', 'sumber' => 'finance_bill',
             'referensi_sumber' => 'PT Supplier Uji', 'alokasi_persen' => 50],
            ['dimensi' => 'pop', 'pop_area' => 'POP Tidak Ada ' . $sfx, 'nama' => 'X', 'nominal' => 1],
            ['dimensi' => 'gedung', 'pop_area' => $popName, 'nama' => 'X'],
            ['dimensi' => 'pop', 'pop_area' => $popName, 'nama' => 'Alokasi Salah', 'nominal' => 1, 'alokasi_persen' => 150],
            ['dimensi' => 'pop', 'pop_area' => $popName, 'nama' => 'Periode Terbalik', 'nominal' => 1, 'periode_mulai' => '2026-05', 'periode_akhir' => '2026-01'],
            ['dimensi' => 'pop', 'pop_area' => $popName, 'nama' => 'Supplier Kosong', 'sumber' => 'finance_bill'],
        ]));
        $this->assertSame(2, $imp->imported, implode(' | ', $imp->errors));
        $this->assertSame(5, $imp->skipped);

        $it = ProfitCostItem::where('scope_type', 'pop')->where('scope_id', $pop)->where('name', 'Upstream Uji')->firstOrFail();
        $this->assertEquals(7500000, (float) $it->amount);
        $this->assertSame('2026-01', $it->start_period);
        $this->assertSame($popName, $it->scope_name);
        $bill = ProfitCostItem::where('scope_type', 'zone')->where('scope_id', $zone)->firstOrFail();
        $this->assertSame('sewa', $bill->category);
        $this->assertSame('PT Supplier Uji', $bill->source_text);
        $this->assertEquals(50, (float) $bill->allocation_percent);

        // Impor ulang (beda huruf besar/kecil) → diperbarui, tidak dobel
        $again = new ProfitCostItemImport();
        $again->collection($this->importRows([
            ['dimensi' => 'POP', 'pop_area' => mb_strtolower($popName), 'nama' => 'upstream uji', 'sumber' => 'fixed', 'nominal' => 8000000, 'aktif' => 'tidak'],
        ]));
        $this->assertSame(1, $again->updated, implode(' | ', $again->errors));
        $this->assertSame(1, ProfitCostItem::where('scope_type', 'pop')->where('scope_id', $pop)->count());
        $it->refresh();
        $this->assertEquals(8000000, (float) $it->amount);
        $this->assertFalse($it->is_active);
        $this->assertSame('bandwidth', $it->category); // kategori kosong → tidak berubah
    }
}
