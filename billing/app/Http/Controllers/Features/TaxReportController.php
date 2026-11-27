<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Setting;
use App\Services\CompanyContext;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\TaxReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Laporan Pajak & Regulasi (PPN keluaran, CSV e-Faktur, BHP/USO). Konteks perusahaan = koneksi default.
 * Permission tax-reports.index (lihat & ekspor); ubah tarif = tax-reports.index.edit.
 */
class TaxReportController extends Controller
{
    private function can(string $perm): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, $perm);
    }

    /** @return array{0:int,1:int,2:string} [tahun, bulan, scope month|year] */
    private function period(Request $request): array
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);
        if ($year < 2000 || $year > 2100) $year = now()->year;
        if ($month < 1 || $month > 12) $month = now()->month;
        $scope = $request->query('scope') === 'year' ? 'year' : 'month';
        return [$year, $month, $scope];
    }

    private function companyName(): string
    {
        try {
            $n = app(CompanyContext::class)->name();
            if ($n) return $n;
        } catch (\Throwable) {}
        return (string) setting('company_name', config('app.name'));
    }

    public function index(Request $request)
    {
        [$year, $month, $scope] = $this->period($request);
        $rows = TaxReport::ppnInvoices($year, $month);
        return view('features.tax-reports.index', [
            'year' => $year, 'month' => $month, 'scope' => $scope,
            'rows' => $rows,
            'summary' => TaxReport::ppnSummary($rows),
            'bhp' => TaxReport::bhpUso($year, $scope === 'year' ? null : $month),
            'settings' => TaxReport::settings(),
            'hasNpwp' => TaxReport::hasNpwpColumn(),
            'company' => $this->companyName(),
            'canManage' => $this->can('tax-reports.index.edit'),
        ]);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->can('tax-reports.index.edit'), 403, 'Anda tidak memiliki akses mengubah tarif pajak.');
        $data = $request->validate([
            'ppn_rate' => 'required|numeric|min:0|max:100',
            'bhp_rate' => 'required|numeric|min:0|max:100',
            'uso_rate' => 'required|numeric|min:0|max:100',
            'seller_npwp' => ['nullable', 'string', 'max:30', function ($a, $v, $fail) {
                if (trim((string) $v) !== '' && TaxReport::npwp16((string) $v) === '') $fail('NPWP perusahaan harus 15 atau 16 digit.');
            }],
            'seller_nitku' => ['nullable', 'string', 'max:30', function ($a, $v, $fail) {
                $d = preg_replace('/\D/', '', (string) $v);
                if ($d !== '' && strlen($d) !== 22) $fail('NITKU perusahaan harus 22 digit.');
            }],
            'trx_code'  => 'nullable|in:01,02,03,04',
            'unit'      => ['nullable', 'regex:/^UM\.\d{4}$/'],
            'item_code' => ['nullable', 'regex:/^\d{6}$/'],
        ]);
        $g = 'tax_reports';
        Setting::set(TaxReport::SETTING, $request->boolean('enabled') ? '1' : '0', 'Laporan Pajak & Regulasi aktif', 'boolean', $g);
        Setting::set('tax_ppn_rate', (string) (float) $data['ppn_rate'], 'Tarif PPN laporan pajak (%) — invoice tanpa data pajak', 'number', $g);
        Setting::set('tax_ppn_inclusive', $request->boolean('ppn_inclusive') ? '1' : '0', 'Harga termasuk PPN (invoice tanpa data pajak)', 'boolean', $g);
        Setting::set('tax_bhp_rate', (string) (float) $data['bhp_rate'], 'Tarif BHP Telekomunikasi (%)', 'number', $g);
        Setting::set('tax_uso_rate', (string) (float) $data['uso_rate'], 'Tarif kontribusi USO (%)', 'number', $g);
        if ($request->has('seller_npwp')) {
            Setting::set('tax_seller_npwp', TaxReport::npwp16((string) ($data['seller_npwp'] ?? '')), 'NPWP perusahaan (penjual) untuk faktur Coretax', 'text', $g);
            Setting::set('tax_seller_nitku', preg_replace('/\D/', '', (string) ($data['seller_nitku'] ?? '')), 'NITKU perusahaan (22 digit, kosong = NPWP + 000000)', 'text', $g);
            Setting::set('tax_coretax_trx_code', $data['trx_code'] ?? '04', 'Kode transaksi faktur Coretax', 'text', $g);
            Setting::set('tax_coretax_unit', $data['unit'] ?? 'UM.0033', 'Kode satuan faktur Coretax', 'text', $g);
            Setting::set('tax_coretax_item_code', $data['item_code'] ?? '000000', 'Kode jasa faktur Coretax', 'text', $g);
        }
        return back()->with('success', 'Tarif pajak & regulasi disimpan.');
    }

    public function exportEfaktur(Request $request)
    {
        if (!TaxReport::enabled()) return back()->with('error', 'Laporan Pajak & Regulasi dinonaktifkan.');
        [$year, $month] = $this->period($request);
        $csv = TaxReport::toCsv(TaxReport::efakturRows(TaxReport::ppnInvoices($year, $month)));
        $name = sprintf('efaktur-ppn-%04d-%02d-%s.csv', $year, $month, now()->format('His'));
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    public function exportCoretax(Request $request)
    {
        if (!TaxReport::enabled()) return back()->with('error', 'Laporan Pajak & Regulasi dinonaktifkan.');
        [$year, $month] = $this->period($request);
        try {
            $xml = TaxReport::coretaxXml(TaxReport::ppnInvoices($year, $month));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $name = sprintf('coretax-faktur-%04d-%02d-%s.xml', $year, $month, now()->format('His'));
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    public function exportBhpUso(Request $request)
    {
        if (!TaxReport::enabled()) return back()->with('error', 'Laporan Pajak & Regulasi dinonaktifkan.');
        [$year, $month, $scope] = $this->period($request);
        $d = TaxReport::bhpUso($year, $scope === 'year' ? null : $month);
        $rows = [];
        foreach ($d['months'] as $m) {
            $rows[] = [$m['label'], $m['billed'], $m['revenue'], $m['bhp'], $m['uso'], $m['bhp_uso_total']];
        }
        $rows[] = ['TOTAL', $d['billed'], $d['revenue'], $d['bhp'], $d['uso'], $d['bhp_uso_total']];
        $rows[] = ['Tarif (%)', '', '', $d['bhp_rate'], $d['uso_rate'], ''];
        $headings = ['Periode', 'Tagihan Diterbitkan', 'Pendapatan Kotor (Diterima)',
                     'BHP Telekomunikasi', 'Kontribusi USO', 'Total BHP + USO'];

        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $base = sprintf('bhp-uso-%04d%s', $year, $scope === 'year' ? '' : sprintf('-%02d', $month));
        if ($format === 'csv') {
            return Excel::download(new RowsExport('BHP USO', $headings, $rows), $base . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }
        return Excel::download(new RowsExport('BHP USO', $headings, $rows), $base . '.xlsx');
    }

    /** Simpan NPWP / NITKU pelanggan (dipanggil via fetch dari partial form edit pelanggan). */
    public function updateCustomerTaxId(Request $request, Customer $customer)
    {
        if (!TaxReport::hasNpwpColumn($customer->getConnectionName())) {
            return response()->json(['success' => false, 'message' => 'Kolom NPWP belum ada. Jalankan php artisan migrate.'], 422);
        }
        $data = $request->validate([
            'npwp'  => ['nullable', 'string', 'max:30', 'regex:/^[0-9.\-\s]*$/'],
            'nitku' => ['nullable', 'string', 'max:30', 'regex:/^[0-9.\-\s]*$/'],
        ], ['npwp.regex' => 'NPWP hanya boleh angka, titik, dan strip.', 'nitku.regex' => 'NITKU hanya boleh angka.']);

        $npwp = trim((string) ($data['npwp'] ?? ''));
        $digits = preg_replace('/\D/', '', $npwp);
        if ($npwp !== '' && !in_array(strlen($digits), [15, 16], true)) {
            return response()->json(['success' => false, 'message' => 'NPWP harus 15 atau 16 digit.'], 422);
        }
        DB::connection($customer->getConnectionName())->table('customers')->where('id', $customer->id)->update([
            'npwp'  => $npwp !== '' ? $npwp : null,
            'nitku' => trim((string) ($data['nitku'] ?? '')) ?: null,
            'updated_at' => now(),
        ]);
        return response()->json(['success' => true, 'message' => 'NPWP pelanggan disimpan.']);
    }
}
