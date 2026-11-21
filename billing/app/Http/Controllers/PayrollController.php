<?php

namespace App\Http\Controllers;

use App\Models\HrDepartment;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayslip;
use App\Services\HrAccess;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menu "Penggajian" (HR): periode gaji bulanan → hitung slip dari absensi → setujui
 * (periode terkunci) → dibayar Finance. Juga halaman "Slip Gaji Saya" untuk karyawan.
 * Seluruh logika hitung / status ada di PayrollService; controller hanya tampilan & aksi.
 */
class PayrollController extends Controller
{
    /** Tipe periode gaji (kontrak v2 §3). */
    public const TYPES = ['REGULAR' => 'Reguler', 'THR' => 'THR', 'BONUS' => 'Bonus'];

    /** Warna badge tipe periode. */
    public const TYPE_BADGES = [
        'REGULAR' => 'bg-slate-100 text-slate-700',
        'THR'     => 'bg-emerald-100 text-emerald-700',
        'BONUS'   => 'bg-fuchsia-100 text-fuchsia-700',
    ];

    public function __construct(private PayrollService $payroll)
    {
    }

    // ── Periode ──────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $periods = HrPayrollPeriod::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('type') && isset(self::TYPES[$request->type]), fn ($q) => $q->ofType($request->type))
            ->when($request->filled('year'), fn ($q) => $q->where('period', 'like', $request->year . '-%'))
            ->orderByDesc('period')
            ->when(HrPayrollPeriod::hasTypeColumn(), fn ($q) => $q->orderByRaw("CASE type WHEN 'REGULAR' THEN 0 WHEN 'THR' THEN 1 ELSE 2 END"))
            ->paginate(12)->withQueryString();

        $counts  = HrPayrollPeriod::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $years   = HrPayrollPeriod::selectRaw('LEFT(period, 4) y')->distinct()->orderByDesc('y')->pluck('y');
        $canEdit = auth()->user()->canEditMenu('absensi.payroll.index');

        // Bulan yang disarankan untuk periode baru: bulan berjalan bila belum dibuat.
        $suggest = now()->format('Y-m');
        if (HrPayrollPeriod::regular()->where('period', $suggest)->exists()) {
            $suggest = now()->addMonthNoOverflow()->format('Y-m');
        }

        $types = self::TYPES;

        return view('absensi.payroll.index', compact('periods', 'counts', 'years', 'canEdit', 'suggest', 'types'));
    }

    public function store(Request $request)
    {
        $type = strtoupper((string) $request->input('type', 'REGULAR')) ?: 'REGULAR';
        $data = $request->validate([
            'type'             => ['nullable', Rule::in(array_keys(self::TYPES))],
            'period'           => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/',
                Rule::unique('hr_payroll_periods', 'period')->where(fn ($q) => HrPayrollPeriod::hasTypeColumn() ? $q->where('type', $type) : $q)],
            'label'            => 'nullable|string|max:100',
            'pay_date'         => [Rule::requiredIf($type === 'THR'), 'nullable', 'date'],
            'bonus_multiplier' => 'nullable|numeric|min:0|max:100',
        ], [
            'period.required'   => 'Pilih bulan periode gaji.',
            'period.regex'      => 'Format periode harus YYYY-MM.',
            'period.unique'     => 'Periode ' . (self::TYPES[$type] ?? $type) . ' bulan tersebut sudah ada.',
            'type.in'           => 'Tipe periode tidak dikenal.',
            'pay_date.required' => 'Tanggal acuan THR (hari raya / tanggal bayar) wajib diisi.',
            'pay_date.date'     => 'Tanggal acuan tidak valid.',
            'bonus_multiplier.numeric' => 'Pengali bonus harus berupa angka.',
            'bonus_multiplier.min'     => 'Pengali bonus minimal 0.',
            'bonus_multiplier.max'     => 'Pengali bonus maksimal 100.',
        ]);

        // Opsi periode THR/Bonus; REGULAR tidak memakai opsi.
        $opts = [];
        if ($type !== 'REGULAR') {
            $opts = array_filter([
                'label'            => trim((string) ($data['label'] ?? '')) ?: null,
                'pay_date'         => $data['pay_date'] ?? null,
                'bonus_multiplier' => $type === 'BONUS' && isset($data['bonus_multiplier']) ? (float) $data['bonus_multiplier'] : null,
            ], fn ($v) => $v !== null);
        }

        try {
            $period = $this->payroll->createPeriod($data['period'], auth()->user(), $type, $opts);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        } catch (\RuntimeException|\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('absensi.payroll.show', $period)
            ->with('success', 'Periode ' . self::periodTitle($period) . " dibuat & dihitung ({$period->employee_count} karyawan).");
    }

    public function show(Request $request, HrPayrollPeriod $period)
    {
        $payslips = $period->payslips()
            ->with(['employee.department', 'employee.position'])
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($e) => $request->department_id === 'none'
                ? $e->whereNull('department_id') : $e->where('department_id', $request->department_id)))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('slip_number', 'like', "%{$request->search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$request->search}%")
                    ->orWhere('employee_code', 'like', "%{$request->search}%"))))
            ->get()
            ->sortBy(fn ($s) => mb_strtolower((string) $s->employee?->full_name))
            ->values();

        $departments = HrDepartment::orderBy('name')->get();
        $canEdit     = auth()->user()->canEditMenu('absensi.payroll.index');
        $label       = self::periodTitle($period);
        $cashTransactions = self::cashTransactions($period);

        return view('absensi.payroll.show', compact('period', 'payslips', 'departments', 'canEdit', 'label', 'cashTransactions'));
    }

    public function recalculate(HrPayrollPeriod $period)
    {
        if ($period->status !== 'DRAFT') {
            return back()->with('error', 'Hanya periode berstatus Draf yang bisa dihitung ulang. Buka kembali periode dulu.');
        }
        return $this->attempt(fn () => $this->payroll->calculate($period), 'Slip gaji periode ' . self::periodTitle($period) . ' dihitung ulang dari data terbaru.');
    }

    public function approve(HrPayrollPeriod $period)
    {
        if ($period->status !== 'DRAFT') {
            return back()->with('error', 'Periode ini sudah tidak berstatus Draf.');
        }
        return $this->attempt(fn () => $this->payroll->approve($period, auth()->user()),
            'Periode ' . self::periodTitle($period) . ' disetujui & dikunci. Absensi/izin/koreksi pada periode ini tidak bisa diubah lagi; lanjutkan pembayaran di Finance.');
    }

    public function reopen(HrPayrollPeriod $period)
    {
        if ($period->status !== 'APPROVED') {
            return back()->with('error', $period->status === 'PAID'
                ? 'Periode yang sudah dibayar tidak bisa dibuka kembali.'
                : 'Periode ini belum disetujui.');
        }
        return $this->attempt(fn () => $this->payroll->reopen($period, auth()->user()),
            'Periode ' . self::periodTitle($period) . ' dibuka kembali (Draf). Kunci absensi dilepas.');
    }

    // ── Slip ─────────────────────────────────────────────────────────────────
    public function payslip(Request $request, HrPayslip $payslip)
    {
        $payslip->load(['period', 'employee.department', 'employee.position']);
        $lines = PayrollService::payslipLines($payslip);

        if ($request->boolean('pdf')) {
            return self::pdfResponse($payslip, $lines);
        }

        $canEdit = auth()->user()->canEditMenu('absensi.payroll.index') && $payslip->status === 'DRAFT'
            && $payslip->period?->status === 'DRAFT';

        return view('absensi.payroll.payslip', [
            'payslip'  => $payslip,
            'lines'    => $lines,
            'label'    => $payslip->period ? self::periodTitle($payslip->period) : '',
            'canEdit'  => $canEdit,
            'layout'   => 'layouts.app',
            'self'     => false,
        ]);
    }

    /** Penyesuaian manual HR (bonus / potongan lain); tidak hilang saat hitung ulang. */
    public function payslipUpdate(Request $request, HrPayslip $payslip)
    {
        $data = $request->validate([
            'adjustments'          => 'nullable|array|max:20',
            'adjustments.*.label'  => 'nullable|string|max:100',
            'adjustments.*.type'   => 'nullable|in:PLUS,MINUS',
            'adjustments.*.amount' => 'nullable|numeric|min:0|max:9999999999999',
        ], [], ['adjustments.*.label' => 'keterangan', 'adjustments.*.amount' => 'nominal']);

        $rows = collect($data['adjustments'] ?? [])
            ->filter(fn ($a) => trim((string) ($a['label'] ?? '')) !== '' && (float) ($a['amount'] ?? 0) > 0)
            ->map(fn ($a) => [
                'label'  => trim((string) $a['label']),
                'amount' => round((float) $a['amount']) * (($a['type'] ?? 'PLUS') === 'MINUS' ? -1 : 1),
            ])
            ->values()->all();

        if ($payslip->status !== 'DRAFT') {
            return back()->with('error', 'Slip sudah disetujui/dibayar — buka kembali periode dulu untuk mengubah penyesuaian.');
        }

        return $this->attempt(fn () => $this->payroll->setAdjustments($payslip, $rows, auth()->user()), 'Penyesuaian slip disimpan & total dihitung ulang.');
    }

    // ── Slip Gaji Saya (karyawan) ────────────────────────────────────────────
    public function mySlips(Request $request)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee, 403, 'Akun Anda belum terdaftar sebagai karyawan.');

        $payslips = HrPayslip::with('period')
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['APPROVED', 'PAID'])
            ->get()
            ->sortByDesc(fn ($s) => (string) $s->period?->period)
            ->values();

        // Tahun yang punya slip DIBAYAR → bukti potong 1721-A1 tersedia.
        $a1Years = $payslips->where('status', 'PAID')
            ->map(fn ($s) => (int) substr((string) $s->period?->period, 0, 4))
            ->filter()->unique()->sortDesc()->values();

        return view('absensi.payroll.my-payslips', [
            'employee' => $employee,
            'payslips' => $payslips,
            'a1Years'  => $a1Years,
            'layout'   => $this->selfLayout($request),
        ]);
    }

    public function mySlip(Request $request, HrPayslip $payslip)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee && (int) $payslip->employee_id === (int) $employee->id
            && in_array($payslip->status, ['APPROVED', 'PAID'], true), 404);

        $payslip->load(['period', 'employee.department', 'employee.position']);
        $lines = PayrollService::payslipLines($payslip);

        if ($request->boolean('pdf')) {
            return self::pdfResponse($payslip, $lines);
        }

        return view('absensi.payroll.payslip', [
            'payslip' => $payslip,
            'lines'   => $lines,
            'label'   => $payslip->period ? self::periodTitle($payslip->period) : '',
            'canEdit' => false,
            'layout'  => $this->selfLayout($request),
            'self'    => true,
        ]);
    }

    // ── Bukti Potong 1721-A1 ─────────────────────────────────────────────────
    /** Rekap bukti potong PPh 21 tahunan (1721-A1) per karyawan; `&pdf=1` → PDF satu karyawan. */
    public function a1(Request $request)
    {
        $years = HrPayrollPeriod::selectRaw('LEFT(period, 4) y')->distinct()->orderByDesc('y')->pluck('y')
            ->map(fn ($y) => (int) $y)->filter()->values();
        $year = (int) ($request->input('year') ?: ($years->first() ?: now()->year));
        if ($year < 2000 || $year > 2100) {
            $year = (int) now()->year;
        }

        // Karyawan yang punya slip DIBAYAR pada tahun tsb.
        $employeeIds = HrPayslip::where('status', 'PAID')
            ->whereHas('period', fn ($q) => $q->where('period', 'like', $year . '-%'))
            ->distinct()->pluck('employee_id');
        $employees = \App\Models\HrEmployee::with(['department', 'position'])
            ->whereIn('id', $employeeIds)->orderBy('full_name')->get();

        if ($request->filled('employee_id')) {
            $employee = $employees->firstWhere('id', (int) $request->employee_id)
                ?? \App\Models\HrEmployee::findOrFail((int) $request->employee_id);
            $summary = \App\Services\PayrollTax::annualSummary($employee, $year);

            if ($request->boolean('pdf')) {
                return self::a1PdfResponse($employee, $year, $summary);
            }

            return view('absensi.payroll.a1', [
                'year' => $year, 'years' => $years, 'employees' => $employees, 'rows' => collect(),
                'employee' => $employee, 'summary' => $summary,
            ]);
        }

        $rows = $employees->map(function ($e) use ($year) {
            try {
                $sum = \App\Services\PayrollTax::annualSummary($e, $year);
            } catch (\Throwable $ex) {
                report($ex);
                $sum = [];
            }
            return ['employee' => $e, 'summary' => $sum];
        });

        return view('absensi.payroll.a1', [
            'year' => $year, 'years' => $years, 'employees' => $employees, 'rows' => $rows,
            'employee' => null, 'summary' => null,
        ]);
    }

    /** Self-service: PDF 1721-A1 milik karyawan login. */
    public function myA1(Request $request, int $year)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee, 403, 'Akun Anda belum terdaftar sebagai karyawan.');
        abort_unless($year >= 2000 && $year <= 2100, 404);
        abort_unless(HrPayslip::where('employee_id', $employee->id)->where('status', 'PAID')
            ->whereHas('period', fn ($q) => $q->where('period', 'like', $year . '-%'))->exists(), 404, 'Belum ada gaji dibayar pada tahun tersebut.');

        return self::a1PdfResponse($employee, $year, \App\Services\PayrollTax::annualSummary($employee, $year));
    }

    /** PDF bukti potong 1721-A1 (view standalone absensi.payroll.a1-pdf). */
    public static function a1PdfResponse(\App\Models\HrEmployee $employee, int $year, array $summary, bool $download = false)
    {
        $pdf = Pdf::loadView('absensi.payroll.a1-pdf', [
            'employee' => $employee,
            'year'     => $year,
            'summary'  => $summary,
            'company'  => self::companyInfo(),
        ])->setPaper('a4');
        $name = '1721-A1-' . $year . '-' . ($employee->employee_code ?: $employee->id) . '.pdf';

        return $download ? $pdf->download($name) : $pdf->stream($name);
    }

    // ── Helper (dipakai juga API / laporan) ──────────────────────────────────
    /** Judul periode: "November 2026" (reguler) / "THR Idul Fitri · Maret 2026" / "Bonus · Desember 2026". */
    public static function periodTitle(?HrPayrollPeriod $p): string
    {
        if (!$p) {
            return '';
        }
        $month = self::periodLabel($p->period);
        $type  = $p->type ?? 'REGULAR';
        if ($type === 'REGULAR') {
            return $month;
        }
        $name = trim((string) ($p->label ?? '')) ?: (self::TYPES[$type] ?? $type);

        return $name . ' · ' . $month;
    }

    /** Prefix reference transaksi kas periode: GAJI-YYYYMM / THR-YYYYMM / BONUS-YYYYMM (kontrak v2 §8). */
    public static function cashReference(HrPayrollPeriod $p): string
    {
        $prefix = ['THR' => 'THR', 'BONUS' => 'BONUS'][$p->type ?? 'REGULAR'] ?? 'GAJI';

        return $prefix . '-' . str_replace('-', '', (string) $p->period);
    }

    /**
     * Transaksi kas yang dibuat saat periode dibayar (GAJI-YYYYMM, -RB, -KB / THR-/BONUS-).
     * Hanya bila periode PAID; transaksi dihapus/tidak ada → koleksi kosong.
     */
    public static function cashTransactions(HrPayrollPeriod $p): \Illuminate\Support\Collection
    {
        if ($p->status !== 'PAID') {
            return collect();
        }
        $ref = self::cashReference($p);

        return \App\Models\FinanceTransaction::with(['category', 'account'])
            ->where(fn ($q) => $q->where('reference', $ref)->orWhere('reference', 'like', $ref . '-%'))
            ->orderBy('id')
            ->get();
    }


    /** "2026-11" → "November 2026". */
    public static function periodLabel(?string $period): string
    {
        if (!$period || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return (string) $period;
        }
        return Carbon::createFromFormat('!Y-m', $period)->translatedFormat('F Y');
    }

    /** Identitas perusahaan untuk kop slip PDF (logo sudah base64 agar aman di DomPDF). */
    public static function companyInfo(): array
    {
        $logo = setting('invoice_logo') ?: setting('company_logo');
        $logoSrc = null;
        if ($logo) {
            $path = Storage::disk('public')->path($logo);
            if (is_file($path)) {
                $logoSrc = 'data:' . (mime_content_type($path) ?: 'image/png') . ';base64,' . base64_encode(file_get_contents($path));
            }
        }

        return [
            'name'    => setting('company_name', config('app.name')),
            'address' => setting('company_address', ''),
            'phone'   => setting('company_phone', ''),
            'email'   => setting('company_email', ''),
            'logo'    => $logoSrc,
        ];
    }

    /** PDF slip gaji A4 (view standalone absensi.payroll.slip-pdf). */
    public static function pdfResponse(HrPayslip $payslip, array $lines)
    {
        $payslip->loadMissing(['period', 'employee.department', 'employee.position']);

        return Pdf::loadView('absensi.payroll.slip-pdf', [
            'payslip' => $payslip,
            'lines'   => $lines,
            'company' => self::companyInfo(),
        ])->setPaper('a4')->stream(($payslip->slip_number ?: 'slip-gaji-' . $payslip->id) . '.pdf');
    }

    private function selfLayout(Request $request): string
    {
        return in_array($request->user()->portalType(), ['teknisi', 'gudang', 'sales'], true)
            ? 'layouts.staff-portal' : 'layouts.app';
    }

    private function attempt(callable $fn, string $success)
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        } catch (\RuntimeException|\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', $success);
    }
}
