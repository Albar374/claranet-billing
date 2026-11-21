<?php

namespace App\Http\Controllers;

use App\Exports\FinanceReportExport;
use App\Models\HrDepartment;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayslip;
use App\Services\PayrollTax;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Laporan Finance → Laporan PPh 21 & Laporan BPJS (kontrak v2 §11).
 *
 * Sumber data: slip gaji (REGULAR/THR/BONUS) periode Disetujui/Dibayar dalam rentang bulan.
 * PPh 21: bruto kena pajak (tax_details.taxable_gross), PPh dipotong (deduction TAX) & PPh
 * ditanggung perusahaan (employer_contributions TAX_ER), per bulan & per karyawan.
 * BPJS: iuran karyawan (deductions BPJS_*) + perusahaan (employer_contributions BPJS_*_ER) per program.
 */
class FinancePayrollReportController extends Controller
{
    /** Program BPJS: kode potongan karyawan & kode iuran perusahaan. */
    public const BPJS_PROGRAMS = [
        'KES'    => ['label' => 'BPJS Kesehatan',        'employee' => ['BPJS_KES'], 'employer' => ['BPJS_KES_ER']],
        'JHT'    => ['label' => 'JHT (Jaminan Hari Tua)', 'employee' => ['BPJS_JHT'], 'employer' => ['BPJS_JHT_ER']],
        'JP'     => ['label' => 'JP (Jaminan Pensiun)',   'employee' => ['BPJS_JP'],  'employer' => ['BPJS_JP_ER']],
        'JKK'    => ['label' => 'JKK (Kecelakaan Kerja)', 'employee' => [],           'employer' => ['BPJS_JKK_ER']],
        'JKM'    => ['label' => 'JKM (Kematian)',         'employee' => [],           'employer' => ['BPJS_JKM_ER']],
        'SIMPLE' => ['label' => 'BPJS (persen sederhana)', 'employee' => ['BPJS'],    'employer' => []],
    ];

    // ── Laporan PPh 21 ───────────────────────────────────────────────────────
    public function pph21(Request $request)
    {
        $f = $this->filters($request);
        $slips = $this->slips($f);

        $tax = fn (HrPayslip $s) => PayrollTax::sumCodes($s->deductions ?? [], ['TAX']);
        $borne = fn (HrPayslip $s) => PayrollTax::sumCodes($s->employer_contributions ?? [], ['TAX_ER']);
        $taxable = fn (HrPayslip $s) => PayrollTax::slipTaxableGross($s);

        // Per bulan (masa pajak) — slip THR/Bonus bulan yg sama digabung.
        $monthRows = $slips->groupBy(fn ($s) => (string) $s->period?->period)->sortKeys()
            ->map(fn ($g, $month) => (object) [
                'month'     => $month,
                'label'     => PayrollController::periodLabel($month),
                'employees' => $g->pluck('employee_id')->unique()->count(),
                'taxable'   => (float) $g->sum($taxable),
                'withheld'  => (float) $g->sum($tax),
                'borne'     => (float) $g->sum($borne),
            ])->values();

        // Per karyawan.
        $empRows = $slips->groupBy('employee_id')->map(function ($g) use ($tax, $borne, $taxable) {
            $e = $g->first()->employee;
            $last = $g->sortBy(fn ($s) => (string) $s->period?->period)->last();
            return (object) [
                'name'       => $e->full_name ?? '(karyawan terhapus)',
                'code'       => $e->employee_code ?? '',
                'department' => $e->department->name ?? '-',
                'npwp'       => $e->npwp ?? null,
                'nik'        => $e->nik ?? null,
                'ptkp'       => $last->tax_details['ptkp'] ?? ($e->salaryProfile->ptkp_status ?? '-'),
                'method'     => $last->tax_details['method'] ?? ($e->salaryProfile->tax_method ?? '-'),
                'slips'      => $g->count(),
                'taxable'    => (float) $g->sum($taxable),
                'withheld'   => (float) $g->sum($tax),
                'borne'      => (float) $g->sum($borne),
            ];
        })->sortBy(fn ($r) => mb_strtolower($r->name))->values();

        $totals = [
            'employees' => $empRows->count(),
            'slips'     => $slips->count(),
            'taxable'   => (float) $monthRows->sum('taxable'),
            'withheld'  => (float) $monthRows->sum('withheld'),
            'borne'     => (float) $monthRows->sum('borne'),
        ];
        $totals['total'] = $totals['withheld'] + $totals['borne'];

        if ($request->filled('export')) {
            return $this->exportPph21($request->export, $f, $monthRows, $empRows, $totals);
        }

        return view('finance.reports.pph21', $f + compact('monthRows', 'empRows', 'totals') + [
            'departments' => HrDepartment::orderBy('name')->get(),
        ]);
    }

    // ── Laporan BPJS ─────────────────────────────────────────────────────────
    public function bpjs(Request $request)
    {
        $f = $this->filters($request);
        $slips = $this->slips($f);

        $sum = fn (array $items, array $codes) => $codes ? PayrollTax::sumCodes($items, $codes) : 0.0;

        // Per program.
        $programRows = collect(self::BPJS_PROGRAMS)->map(function ($p, $key) use ($slips, $sum) {
            $ee = (float) $slips->sum(fn ($s) => $sum($s->deductions ?? [], $p['employee']));
            $er = (float) $slips->sum(fn ($s) => $sum($s->employer_contributions ?? [], $p['employer']));
            $n  = $slips->filter(fn ($s) => $sum($s->deductions ?? [], $p['employee']) + $sum($s->employer_contributions ?? [], $p['employer']) > 0)
                ->pluck('employee_id')->unique()->count();
            return (object) ['key' => $key, 'label' => $p['label'], 'employees' => $n, 'employee' => $ee, 'employer' => $er, 'total' => $ee + $er];
        })->filter(fn ($r) => $r->total > 0 || in_array($r->key, ['KES', 'JHT', 'JP', 'JKK', 'JKM'], true))->values();

        $eeCodes = collect(self::BPJS_PROGRAMS)->pluck('employee')->flatten()->all();
        $erCodes = collect(self::BPJS_PROGRAMS)->pluck('employer')->flatten()->all();

        // Per bulan.
        $monthRows = $slips->groupBy(fn ($s) => (string) $s->period?->period)->sortKeys()
            ->map(fn ($g, $month) => (object) [
                'month'     => $month,
                'label'     => PayrollController::periodLabel($month),
                'employees' => $g->filter(fn ($s) => $sum($s->deductions ?? [], $eeCodes) + $sum($s->employer_contributions ?? [], $erCodes) > 0)->pluck('employee_id')->unique()->count(),
                'employee'  => (float) $g->sum(fn ($s) => $sum($s->deductions ?? [], $eeCodes)),
                'employer'  => (float) $g->sum(fn ($s) => $sum($s->employer_contributions ?? [], $erCodes)),
            ])->map(function ($r) {
                $r->total = $r->employee + $r->employer;
                return $r;
            })->filter(fn ($r) => $r->total > 0)->values();

        // Per karyawan (kolom per program: karyawan + perusahaan).
        $empRows = $slips->groupBy('employee_id')->map(function ($g) use ($sum) {
            $e = $g->first()->employee;
            $row = (object) [
                'name'       => $e->full_name ?? '(karyawan terhapus)',
                'code'       => $e->employee_code ?? '',
                'department' => $e->department->name ?? '-',
                'programs'   => [],
                'employee'   => 0.0,
                'employer'   => 0.0,
            ];
            $programs = [];
            foreach (self::BPJS_PROGRAMS as $key => $p) {
                $ee = (float) $g->sum(fn ($s) => $sum($s->deductions ?? [], $p['employee']));
                $er = (float) $g->sum(fn ($s) => $sum($s->employer_contributions ?? [], $p['employer']));
                $programs[$key] = $ee + $er;
                $row->employee += $ee;
                $row->employer += $er;
            }
            $row->programs = $programs;
            $row->total = $row->employee + $row->employer;
            return $row;
        })->filter(fn ($r) => $r->total > 0)->sortBy(fn ($r) => mb_strtolower($r->name))->values();

        $totals = [
            'employees' => $empRows->count(),
            'employee'  => (float) $programRows->sum('employee'),
            'employer'  => (float) $programRows->sum('employer'),
        ];
        $totals['total'] = $totals['employee'] + $totals['employer'];
        $programs = collect(self::BPJS_PROGRAMS)->map(fn ($p) => $p['label']);
        // Kolom "persen sederhana" hanya ditampilkan bila dipakai.
        if (!$empRows->contains(fn ($r) => ($r->programs['SIMPLE'] ?? 0) > 0)) {
            $programs->forget('SIMPLE');
        }

        if ($request->filled('export')) {
            return $this->exportBpjs($request->export, $f, $programRows, $monthRows, $empRows, $totals, $programs);
        }

        return view('finance.reports.bpjs', $f + compact('programRows', 'monthRows', 'empRows', 'totals', 'programs') + [
            'departments' => HrDepartment::orderBy('name')->get(),
        ]);
    }

    // ── Filter & data ────────────────────────────────────────────────────────
    /** Filter: from/to (YYYY-MM), department_id, status (APPROVED|PAID; default keduanya). */
    private function filters(Request $request): array
    {
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v);
        $from  = $valid($request->from) ? $request->from : now()->startOfYear()->format('Y-m');
        $to    = $valid($request->to) ? $request->to : now()->format('Y-m');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $deptId = $request->filled('department_id') ? (int) $request->department_id : null;
        $status = in_array((string) $request->status, ['APPROVED', 'PAID'], true) ? (string) $request->status : null;
        $deptName = $deptId ? HrDepartment::whereKey($deptId)->value('name') : null;

        return [
            'from'       => $from,
            'to'         => $to,
            'deptId'     => $deptId,
            'deptName'   => $deptName,
            'status'     => $status,
            'rangeLabel' => PayrollController::periodLabel($from) . ($from !== $to ? ' – ' . PayrollController::periodLabel($to) : ''),
        ];
    }

    private function slips(array $f): Collection
    {
        $periodIds = HrPayrollPeriod::whereBetween('period', [$f['from'], $f['to']])
            ->whereIn('status', $f['status'] ? [$f['status']] : ['APPROVED', 'PAID'])
            ->pluck('id');
        if ($periodIds->isEmpty()) {
            return collect();
        }

        return HrPayslip::with(['period', 'employee.department', 'employee.salaryProfile'])
            ->whereIn('payroll_period_id', $periodIds)
            ->when($f['deptId'], fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $f['deptId'])))
            ->get();
    }

    private function subtitle(array $f, string $extra = ''): string
    {
        return 'Periode ' . $f['rangeLabel']
            . ($f['deptName'] ? ' · Departemen ' . $f['deptName'] : '')
            . ' · ' . ($f['status'] ? (HrPayrollPeriod::STATUSES[$f['status']] ?? $f['status']) : 'Disetujui & Dibayar')
            . ($extra !== '' ? ' · ' . $extra : '');
    }

    // ── Export ───────────────────────────────────────────────────────────────
    private function exportPph21(string $type, array $f, Collection $monthRows, Collection $empRows, array $totals)
    {
        $fname = 'laporan-pph21-' . $f['from'] . ($f['from'] !== $f['to'] ? '_' . $f['to'] : '');
        $subtitle = $this->subtitle($f, $totals['employees'] . ' karyawan');

        if ($type === 'excel') {
            $rows = [['PER MASA PAJAK', '', '', '', '', '', '']];
            foreach ($monthRows as $r) {
                $rows[] = [$r->label, '', '', $r->employees, $r->taxable, $r->withheld, $r->borne];
            }
            $rows[] = ['TOTAL', '', '', $totals['employees'], $totals['taxable'], $totals['withheld'], $totals['borne']];
            $rows[] = ['', '', '', '', '', '', ''];
            $rows[] = ['PER KARYAWAN', 'NPWP / NIK', 'PTKP / Metode', 'Slip', 'Bruto Kena Pajak', 'PPh 21 Dipotong', 'PPh Ditanggung Perusahaan'];
            foreach ($empRows as $r) {
                $rows[] = [
                    trim($r->name . ($r->code ? ' (' . $r->code . ')' : '')),
                    $r->npwp ?: ($r->nik ?: '-'),
                    $r->ptkp . ' / ' . $r->method,
                    $r->slips, $r->taxable, $r->withheld, $r->borne,
                ];
            }

            return Excel::download(new FinanceReportExport('Laporan PPh 21',
                ['Keterangan', 'NPWP / NIK', 'PTKP / Metode', 'Karyawan / Slip', 'Bruto Kena Pajak', 'PPh 21 Dipotong', 'PPh Ditanggung Perusahaan'], $rows), $fname . '.xlsx');
        }

        $m = fn ($v) => format_currency((float) $v);
        $mr = $monthRows->map(fn ($r) => ['cells' => [$r->label, $r->employees, $m($r->taxable), $m($r->withheld), $m($r->borne)], 'class' => ''])->all();
        $mr[] = ['cells' => ['TOTAL', $totals['employees'], $m($totals['taxable']), $m($totals['withheld']), $m($totals['borne'])], 'class' => 'total'];
        $tables = [
            ['heading' => 'Rekap per Masa Pajak', 'headings' => ['Masa', 'Karyawan', 'Bruto Kena Pajak', 'PPh 21 Dipotong', 'Ditanggung Perusahaan'],
             'align' => [1 => 'r', 2 => 'r', 3 => 'r', 4 => 'r'], 'rows' => $mr],
            ['heading' => 'Rekap per Karyawan', 'headings' => ['Karyawan', 'NPWP / NIK', 'PTKP', 'Bruto Kena Pajak', 'PPh 21 Dipotong', 'Ditanggung Prsh'],
             'align' => [3 => 'r', 4 => 'r', 5 => 'r'],
             'rows' => $empRows->map(fn ($r) => ['cells' => [
                 trim($r->name . ($r->code ? ' (' . $r->code . ')' : '')), $r->npwp ?: ($r->nik ?: '-'), $r->ptkp,
                 $m($r->taxable), $m($r->withheld), $m($r->borne),
             ], 'class' => ''])->all()],
        ];

        return Pdf::loadView('finance.reports.pdf', ['title' => 'Laporan PPh 21', 'subtitle' => $subtitle, 'tables' => $tables])
            ->setPaper('a4', 'landscape')->download($fname . '.pdf');
    }

    private function exportBpjs(string $type, array $f, Collection $programRows, Collection $monthRows, Collection $empRows, array $totals, Collection $programs)
    {
        $fname = 'laporan-bpjs-' . $f['from'] . ($f['from'] !== $f['to'] ? '_' . $f['to'] : '');
        $subtitle = $this->subtitle($f, $totals['employees'] . ' karyawan');

        if ($type === 'excel') {
            $rows = [['PER PROGRAM', 'Peserta', 'Iuran Karyawan', 'Iuran Perusahaan', 'Total']];
            foreach ($programRows as $r) {
                $rows[] = [$r->label, $r->employees, $r->employee, $r->employer, $r->total];
            }
            $rows[] = ['TOTAL', $totals['employees'], $totals['employee'], $totals['employer'], $totals['total']];
            $rows[] = ['', '', '', '', ''];
            $rows[] = ['PER BULAN', 'Peserta', 'Iuran Karyawan', 'Iuran Perusahaan', 'Total'];
            foreach ($monthRows as $r) {
                $rows[] = [$r->label, $r->employees, $r->employee, $r->employer, $r->total];
            }
            $rows[] = ['', '', '', '', ''];
            $rows[] = array_merge(['PER KARYAWAN', 'Departemen'], $programs->values()->all(), ['Karyawan', 'Perusahaan', 'Total']);
            foreach ($empRows as $r) {
                $line = [trim($r->name . ($r->code ? ' (' . $r->code . ')' : '')), $r->department];
                foreach ($programs->keys() as $k) {
                    $line[] = $r->programs[$k] ?? 0;
                }
                $rows[] = array_merge($line, [$r->employee, $r->employer, $r->total]);
            }

            return Excel::download(new FinanceReportExport('Laporan BPJS',
                ['Keterangan', 'Peserta / Info', 'Iuran Karyawan', 'Iuran Perusahaan', 'Total'], $rows), $fname . '.xlsx');
        }

        $m = fn ($v) => format_currency((float) $v);
        $pr = $programRows->map(fn ($r) => ['cells' => [$r->label, $r->employees, $m($r->employee), $m($r->employer), $m($r->total)], 'class' => ''])->all();
        $pr[] = ['cells' => ['TOTAL', $totals['employees'], $m($totals['employee']), $m($totals['employer']), $m($totals['total'])], 'class' => 'total'];

        $empHead = array_merge(['Karyawan'], $programs->values()->all(), ['Karyawan', 'Perusahaan', 'Total']);
        $empAlign = [];
        for ($i = 1; $i < count($empHead); $i++) {
            $empAlign[$i] = 'r';
        }
        $tables = [
            ['heading' => 'Rekap per Program', 'headings' => ['Program', 'Peserta', 'Iuran Karyawan', 'Iuran Perusahaan', 'Total'],
             'align' => [1 => 'r', 2 => 'r', 3 => 'r', 4 => 'r'], 'rows' => $pr],
            ['heading' => 'Rekap per Bulan', 'headings' => ['Bulan', 'Peserta', 'Iuran Karyawan', 'Iuran Perusahaan', 'Total'],
             'align' => [1 => 'r', 2 => 'r', 3 => 'r', 4 => 'r'],
             'rows' => $monthRows->map(fn ($r) => ['cells' => [$r->label, $r->employees, $m($r->employee), $m($r->employer), $m($r->total)], 'class' => ''])->all()],
            ['heading' => 'Rekap per Karyawan (karyawan + perusahaan per program)', 'headings' => $empHead, 'align' => $empAlign,
             'rows' => $empRows->map(function ($r) use ($programs, $m) {
                 $cells = [trim($r->name . ($r->code ? ' (' . $r->code . ')' : ''))];
                 foreach ($programs->keys() as $k) {
                     $cells[] = $m($r->programs[$k] ?? 0);
                 }
                 return ['cells' => array_merge($cells, [$m($r->employee), $m($r->employer), $m($r->total)]), 'class' => ''];
             })->all()],
        ];

        return Pdf::loadView('finance.reports.pdf', ['title' => 'Laporan BPJS', 'subtitle' => $subtitle, 'tables' => $tables])
            ->setPaper('a4', 'landscape')->download($fname . '.pdf');
    }
}
