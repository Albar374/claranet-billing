<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Features\TaxReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Laporan Pajak & Regulasi: matematika PPN (inklusif/eksklusif, data invoice vs setting), baris CSV e-Faktur
 * (FK/LT/OF) hanya untuk pelanggan ber-NPWP, rekap BHP/USO. Angka DB dibandingkan sebagai selisih /
 * difilter per nomor invoice fixture supaya tidak bergantung data lain.
 */
class TaxReportTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00'));
        Setting::set(TaxReport::SETTING, '1');
        Setting::set('tax_ppn_rate', '11');
        Setting::set('tax_ppn_inclusive', '1');
        Setting::set('tax_bhp_rate', '0.5');
        Setting::set('tax_uso_rate', '1.25');
    }

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => 'Admin Pajak', 'email' => 'tax_' . uniqid() . '@tes.local',
            'password' => bcrypt('x'), 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        return $u;
    }

    private function requireNpwp(): void
    {
        if (!TaxReport::hasNpwpColumn(self::CONN)) {
            $this->markTestSkipped('Migration NPWP pelanggan belum dijalankan.');
        }
    }

    public function test_matematika_ppn_inklusif_dan_eksklusif(): void
    {
        $this->assertSame(['dpp' => 100000, 'ppn' => 11000, 'rate' => 11.0], TaxReport::splitPpn(111000, 11, true));
        $this->assertSame(['dpp' => 100000, 'ppn' => 11000, 'rate' => 11.0], TaxReport::splitPpn(100000, 11, false));
        // 150.000 termasuk PPN 11% → DPP 135.135, PPN dibulatkan ke bawah 14.864.
        $this->assertSame(['dpp' => 135135, 'ppn' => 14864, 'rate' => 11.0], TaxReport::splitPpn(150000, 11, true));
        $this->assertSame(['dpp' => 200000, 'ppn' => 0, 'rate' => 0.0], TaxReport::splitPpn(200000, 0, true));

        // a) PPN tersimpan di invoice (eksklusif).
        $t = TaxReport::taxForInvoice(['total_amount' => 111000, 'tax_percent' => 11, 'tax_amount' => 11000]);
        $this->assertSame([100000, 11000, 'invoice'], [$t['dpp'], $t['ppn'], $t['source']]);
        // b) Tarif di invoice, tax_amount 0 → harga termasuk PPN.
        $t = TaxReport::taxForInvoice(['total_amount' => 222000, 'tax_percent' => 11, 'tax_amount' => 0]);
        $this->assertSame([200000, 22000, 'invoice'], [$t['dpp'], $t['ppn'], $t['source']]);
        // c) Tanpa data pajak → setting (inklusif 11%).
        $t = TaxReport::taxForInvoice(['total_amount' => 111000, 'tax_percent' => 0, 'tax_amount' => 0]);
        $this->assertSame([100000, 11000, 'setting'], [$t['dpp'], $t['ppn'], $t['source']]);
        // c) Setting eksklusif 10%.
        Setting::set('tax_ppn_inclusive', '0');
        Setting::set('tax_ppn_rate', '10');
        $t = TaxReport::taxForInvoice(['total_amount' => 100000, 'tax_percent' => 0, 'tax_amount' => 0]);
        $this->assertSame([100000, 10000, 'setting'], [$t['dpp'], $t['ppn'], $t['source']]);
        $this->assertEquals(10.0, TaxReport::ppnRate());
        $this->assertFalse(TaxReport::ppnInclusive());
    }

    public function test_csv_efaktur_hanya_pelanggan_ber_npwp(): void
    {
        $this->requireNpwp();
        $pkp = $this->insertCustomer(self::CONN, ['name' => 'PT Pajak Uji', 'npwp' => '01.234.567.8-901.000',
            'installation_address' => 'Jl. Faktur No. 7', 'whatsapp' => '081211112222']);
        $biasa = $this->insertCustomer(self::CONN, ['name' => 'Rumah Tanpa NPWP']);
        $base = ['invoice_date' => '2026-11-05', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'due_date' => '2026-11-15'];
        $no1 = 'INV-TAX-' . random_int(100000, 999999);
        $no2 = 'INV-TAX-' . random_int(100000, 999999);
        $no3 = 'INV-TAX-' . random_int(100000, 999999);
        $this->insertInvoice(self::CONN, $pkp, $base + ['invoice_number' => $no1, 'total_amount' => 111000, 'tax_percent' => 11, 'tax_amount' => 0]);
        $this->insertInvoice(self::CONN, $biasa, $base + ['invoice_number' => $no2, 'total_amount' => 111000, 'tax_percent' => 11, 'tax_amount' => 0]);
        // Bulan lain → tidak ikut.
        $this->insertInvoice(self::CONN, $pkp, ['invoice_number' => $no3, 'invoice_date' => '2026-10-05', 'period_start' => '2026-10-01',
            'period_end' => '2026-10-31', 'due_date' => '2026-10-15', 'total_amount' => 111000, 'tax_percent' => 11]);

        $rows = array_values(array_filter(TaxReport::ppnInvoices(2026, 11, self::CONN),
            fn ($r) => in_array($r['invoice_number'], [$no1, $no2, $no3], true)));
        $this->assertCount(2, $rows);
        $byNo = collect($rows)->keyBy('invoice_number');
        $this->assertTrue($byNo[$no1]['has_npwp']);
        $this->assertFalse($byNo[$no2]['has_npwp']);
        $this->assertSame(100000, $byNo[$no1]['dpp']);
        $this->assertSame(11000, $byNo[$no1]['ppn']);

        $s = TaxReport::ppnSummary($rows);
        $this->assertSame(2, $s['count']);
        $this->assertSame(200000, $s['dpp']);
        $this->assertSame(22000, $s['ppn']);
        $this->assertSame(1, $s['npwp_count']);
        $this->assertSame(1, $s['other_count']);

        $csvRows = TaxReport::efakturRows($rows);
        $this->assertSame(TaxReport::EFAKTUR_HEADERS, array_slice($csvRows, 0, 3));
        $this->assertCount(6, $csvRows); // 3 header + FK/LT/OF untuk 1 invoice ber-NPWP
        [$fk, $lt, $of] = array_slice($csvRows, 3, 3);
        $this->assertSame(['FK', '01', '0', '', '11', '2026', '05/11/2026', '012345678901000', 'PT Pajak Uji', 'Jl. Faktur No. 7',
            '100000', '11000', '0', '', '0', '0', '0', '0', $no1, ''], $fk);
        $this->assertSame('LT', $lt[0]);
        $this->assertSame('012345678901000', $lt[1]);
        $this->assertSame('081211112222', $lt[13]);
        $this->assertSame(['OF', '', $of[2], '100000', '1', '100000', '0', '100000', '11000', '0', '0'], $of);
        $this->assertStringStartsWith('Jasa Layanan Internet', $of[2]);

        $csv = TaxReport::toCsv($csvRows);
        $this->assertStringStartsWith('"FK","KD_JENIS_TRANSAKSI","FG_PENGGANTI"', $csv);
        $this->assertStringNotContainsString($no2, $csv);

        // Endpoint ekspor (admin) memuat invoice ber-NPWP saja.
        $this->actingAs($this->admin());
        $this->get(route('tax-reports.index', ['year' => 2026, 'month' => 11]))->assertOk()->assertSee($no1);
        $res = $this->get(route('tax-reports.export-efaktur', ['year' => 2026, 'month' => 11]));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));
        $body = $res->getContent();
        $this->assertStringContainsString('"' . $no1 . '"', $body);
        $this->assertStringNotContainsString($no2, $body);
    }

    public function test_xml_coretax(): void
    {
        $this->requireNpwp();
        // Perhitungan kode 04: DPP 100.000 -> DPP Nilai Lain 91.666,67, PPN 12% = 11.000.
        $this->assertSame(['tax_base' => 100000, 'other_tax_base' => 91666.67, 'vat_rate' => 12.0, 'vat' => 11000],
            TaxReport::coretaxAmounts(100000, 11000, 11, '04'));
        $this->assertSame(['tax_base' => 100000, 'other_tax_base' => 100000.0, 'vat_rate' => 11.0, 'vat' => 11000],
            TaxReport::coretaxAmounts(100000, 11000, 11, '01'));
        $this->assertSame('91666.67', TaxReport::num2(91666.67));
        $this->assertSame('12', TaxReport::num2(12.0));
        $this->assertSame('0012345678901000', TaxReport::npwp16('01.234.567.8-901.000'));

        $pkp = $this->insertCustomer(self::CONN, ['name' => 'PT Coretax & Uji', 'npwp' => '01.234.567.8-901.000',
            'installation_address' => 'Jl. Faktur <7>', 'email' => 'pajak@uji.local']);
        $biasa = $this->insertCustomer(self::CONN, ['name' => 'Rumah Biasa']);
        $base = ['invoice_date' => '2026-11-05', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'due_date' => '2026-11-15',
                 'total_amount' => 111000, 'tax_percent' => 11, 'tax_amount' => 0];
        $no1 = 'INV-CTX-' . random_int(100000, 999999);
        $no2 = 'INV-CTX-' . random_int(100000, 999999);
        $this->insertInvoice(self::CONN, $pkp, $base + ['invoice_number' => $no1]);
        $this->insertInvoice(self::CONN, $biasa, $base + ['invoice_number' => $no2]);
        $rows = array_values(array_filter(TaxReport::ppnInvoices(2026, 11, self::CONN),
            fn ($r) => in_array($r['invoice_number'], [$no1, $no2], true)));

        // NPWP penjual wajib.
        Setting::set('tax_seller_npwp', '');
        try { TaxReport::coretaxXml($rows); $this->fail('Harus menolak tanpa NPWP penjual'); }
        catch (\InvalidArgumentException) { $this->assertTrue(true); }

        Setting::set('tax_seller_npwp', '0987654321098000');
        Setting::set('tax_seller_nitku', '');
        Setting::set('tax_coretax_trx_code', '04');
        $xml = TaxReport::coretaxXml($rows);
        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc);
        $this->assertSame('TaxInvoiceBulk', $doc->getName());
        $this->assertSame('0987654321098000', (string) $doc->TIN);
        $this->assertCount(1, $doc->ListOfTaxInvoice->TaxInvoice);
        $ti = $doc->ListOfTaxInvoice->TaxInvoice[0];
        $this->assertSame(['TaxInvoiceDate', 'TaxInvoiceOpt', 'TrxCode', 'AddInfo', 'CustomDoc', 'CustomDocMonthYear', 'RefDesc',
            'FacilityStamp', 'SellerIDTKU', 'BuyerTin', 'BuyerDocument', 'BuyerCountry', 'BuyerDocumentNumber', 'BuyerName',
            'BuyerAdress', 'BuyerEmail', 'BuyerIDTKU', 'ListOfGoodService'],
            array_map(fn ($e) => $e->getName(), iterator_to_array($ti->children(), false)));
        $this->assertSame('2026-11-05', (string) $ti->TaxInvoiceDate);
        $this->assertSame('04', (string) $ti->TrxCode);
        $this->assertSame($no1, (string) $ti->RefDesc);
        $this->assertSame('0987654321098000000000', (string) $ti->SellerIDTKU);
        $this->assertSame('0012345678901000', (string) $ti->BuyerTin);
        $this->assertSame('0012345678901000000000', (string) $ti->BuyerIDTKU);
        $this->assertSame('PT Coretax & Uji', (string) $ti->BuyerName);
        $this->assertSame('Jl. Faktur <7>', (string) $ti->BuyerAdress);
        $this->assertSame('pajak@uji.local', (string) $ti->BuyerEmail);
        $g = $ti->ListOfGoodService->GoodService[0];
        $this->assertSame(['B', '100000', '100000', '91666.67', '12', '11000', 'UM.0033', '000000'],
            [(string) $g->Opt, (string) $g->Price, (string) $g->TaxBase, (string) $g->OtherTaxBase, (string) $g->VATRate,
             (string) $g->VAT, (string) $g->Unit, (string) $g->Code]);
        $this->assertStringNotContainsString($no2, $xml);

        // Endpoint ekspor.
        $this->actingAs($this->admin());
        $res = $this->get(route('tax-reports.export-coretax', ['year' => 2026, 'month' => 11]));
        $res->assertOk();
        $this->assertStringContainsString('application/xml', (string) $res->headers->get('content-type'));
        $this->assertStringContainsString('<RefDesc>' . $no1 . '</RefDesc>', $res->getContent());
        $this->get(route('tax-reports.index', ['year' => 2026, 'month' => 11]))->assertOk()->assertSee('Ekspor XML Coretax');
    }

    public function test_simpan_npwp_pelanggan(): void
    {
        $this->requireNpwp();
        $cid = $this->insertCustomer(self::CONN, ['name' => 'Calon PKP']);
        $this->actingAs($this->admin());
        $this->postJson(route('customers.tax-id.update', $cid), ['npwp' => '123'])->assertStatus(422);
        $this->postJson(route('customers.tax-id.update', $cid), ['npwp' => '01.234.567.8-901.000', 'nitku' => '0123456789010000000000'])
            ->assertOk()->assertJson(['success' => true]);
        $row = DB::connection(self::CONN)->table('customers')->where('id', $cid)->first();
        $this->assertSame('01.234.567.8-901.000', $row->npwp);
        $this->assertSame('0123456789010000000000', $row->nitku);
    }

    public function test_rekap_bhp_uso(): void
    {
        $this->assertSame(['bhp' => 5000.0, 'uso' => 12500.0, 'bhp_uso_total' => 17500.0], TaxReport::bhpUsoAmounts(1000000, 0.5, 1.25));

        $before = TaxReport::bhpUso(2026, 11, self::CONN);
        $c = $this->insertCustomer(self::CONN, ['name' => 'BHP Uji']);
        $inv = $this->insertInvoice(self::CONN, $c, ['invoice_date' => '2026-11-03', 'period_start' => '2026-11-01',
            'period_end' => '2026-11-30', 'due_date' => '2026-11-10', 'total_amount' => 1000000, 'paid_amount' => 1000000, 'status' => 'paid']);
        DB::connection(self::CONN)->table('payments')->insert([
            'payment_number' => 'PAY-TAX-' . random_int(100000, 999999), 'invoice_id' => $inv, 'customer_id' => $c,
            'amount' => 1000000, 'method' => 'cash', 'paid_at' => '2026-11-04 09:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $d = TaxReport::bhpUso(2026, 11, self::CONN);

        $this->assertEquals(1000000, $d['revenue'] - $before['revenue']);
        $this->assertEquals(1000000, $d['billed'] - $before['billed']);
        $this->assertEquals(0.5, $d['bhp_rate']);
        $this->assertEquals(1.25, $d['uso_rate']);
        $this->assertEquals(round($d['revenue'] * 0.5 / 100), $d['bhp']);
        $this->assertEquals(round($d['revenue'] * 1.25 / 100), $d['uso']);
        $this->assertEquals($d['bhp'] + $d['uso'], $d['bhp_uso_total']);
        $this->assertCount(1, $d['months']);
        $this->assertSame('November 2026', $d['months'][0]['label']);

        $year = TaxReport::bhpUso(2026, null, self::CONN);
        $this->assertCount(12, $year['months']);
        $this->assertGreaterThanOrEqual($d['revenue'], $year['revenue']);

        // Tarif dari setting.
        Setting::set('tax_bhp_rate', '1');
        Setting::set('tax_uso_rate', '2');
        $d2 = TaxReport::bhpUso(2026, 11, self::CONN);
        $this->assertEquals(round($d2['revenue'] / 100), $d2['bhp']);
        $this->assertEquals(round($d2['revenue'] * 2 / 100), $d2['uso']);

        // Halaman & ekspor XLSX.
        $this->actingAs($this->admin());
        $this->get(route('tax-reports.index', ['year' => 2026, 'month' => 11, 'scope' => 'year']))->assertOk()->assertSee('BHP');
        $this->get(route('tax-reports.export-bhp', ['year' => 2026, 'month' => 11, 'format' => 'xlsx']))->assertOk();
    }
}
