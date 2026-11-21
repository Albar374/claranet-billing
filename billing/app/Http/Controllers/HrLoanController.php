<?php

namespace App\Http\Controllers;

use App\Models\HrLoan;
use App\Services\HrAccess;
use App\Services\HrLoanService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Kasbon karyawan — sisi HR (menu Absensi → Kasbon: setujui / tolak) dan self-service
 * "Kasbon Saya" (karyawan login: ajukan, lihat cicilan, batalkan bila belum cair).
 * Logika status & validasi ada di HrLoanService.
 */
class HrLoanController extends Controller
{
    public function __construct(private HrLoanService $loans)
    {
    }

    // ── HR ───────────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $items = HrLoan::with(['employee.department', 'approver'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('loan_number', 'like', "%{$request->search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$request->search}%")
                    ->orWhere('employee_code', 'like', "%{$request->search}%"))))
            ->orderByRaw("FIELD(status, 'PENDING', 'APPROVED', 'ACTIVE') = 0, FIELD(status, 'PENDING', 'APPROVED', 'ACTIVE')")
            ->latest()
            ->paginate(20)->withQueryString();

        $counts  = HrLoan::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $outstanding = (float) HrLoan::where('status', 'ACTIVE')->sum('remaining');
        $canEdit = auth()->user()->canEditMenu('absensi.loans.index');
        $limits  = self::limits();

        return view('absensi.loans.index', compact('items', 'counts', 'outstanding', 'canEdit', 'limits'));
    }

    public function show(HrLoan $loan)
    {
        $loan->load(['employee.department', 'employee.position', 'approver', 'disburser', 'financeAccount', 'repayments.payslip.period', 'repayments.creator']);

        return view('absensi.loans.show', [
            'loan'    => $loan,
            'canEdit' => auth()->user()->canEditMenu('absensi.loans.index'),
            'layout'  => 'layouts.app',
            'self'    => false,
            'other'   => HrLoan::where('employee_id', $loan->employee_id)->whereKeyNot($loan->id)->latest()->limit(10)->get(),
        ]);
    }

    public function approve(Request $request, HrLoan $loan)
    {
        $data = $request->validate([
            'approved_amount' => 'required|numeric|min:1|max:9999999999999',
            'installments'    => 'required|integer|min:1|max:' . HrLoanService::MAX_INSTALLMENTS,
            'start_period'    => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [
            'approved_amount.required' => 'Isi nominal yang disetujui.',
            'installments.required'    => 'Isi jumlah cicilan.',
            'installments.max'         => 'Jumlah cicilan maksimal ' . HrLoanService::MAX_INSTALLMENTS . ' bulan.',
            'start_period.regex'       => 'Format periode mulai potong harus YYYY-MM.',
        ]);

        return $this->attempt(fn () => $this->loans->approve($loan, auth()->user(), (float) $data['approved_amount'], (int) $data['installments'], $data['start_period'] ?? null),
            "Kasbon {$loan->loan_number} disetujui — menunggu pencairan Finance.");
    }

    public function reject(Request $request, HrLoan $loan)
    {
        $data = $request->validate(['reason' => 'required|string|max:255'], ['reason.required' => 'Tulis alasan penolakan.']);

        return $this->attempt(fn () => $this->loans->reject($loan, auth()->user(), $data['reason']), "Kasbon {$loan->loan_number} ditolak.");
    }

    // ── Kasbon Saya (karyawan) ───────────────────────────────────────────────
    public function myLoans(Request $request)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee, 403, 'Akun Anda belum terdaftar sebagai karyawan.');

        $loans = HrLoan::where('employee_id', $employee->id)->latest()->get();

        return view('absensi.loans.my-loans', [
            'employee'    => $employee,
            'loans'       => $loans,
            'outstanding' => HrLoanService::outstanding($employee),
            'canApply'    => $employee->is_active && HrLoanService::canApply($employee),
            'limits'      => self::limits(),
            'layout'      => $this->selfLayout($request),
        ]);
    }

    public function myStore(Request $request)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee, 403, 'Akun Anda belum terdaftar sebagai karyawan.');

        $data = $request->validate([
            'amount'       => 'required|numeric|min:1|max:9999999999999',
            'installments' => 'required|integer|min:1|max:' . HrLoanService::maxInstallments(),
            'purpose'      => 'required|string|max:255',
        ], [
            'amount.required'       => 'Isi nominal kasbon.',
            'amount.min'            => 'Nominal kasbon harus lebih dari Rp 0.',
            'installments.required' => 'Pilih jumlah cicilan.',
            'installments.max'      => 'Jumlah cicilan maksimal ' . HrLoanService::maxInstallments() . ' bulan.',
            'purpose.required'      => 'Tulis keperluan kasbon.',
        ]);

        try {
            $loan = $this->loans->submit($employee, $data);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors())->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('absensi.my-loans.show', $loan)->with('success', "Kasbon {$loan->loan_number} diajukan — menunggu persetujuan HR.");
    }

    public function myShow(Request $request, HrLoan $loan)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee && (int) $loan->employee_id === (int) $employee->id, 404);

        $loan->load(['employee.department', 'employee.position', 'repayments.payslip.period']);

        return view('absensi.loans.show', [
            'loan'    => $loan,
            'canEdit' => false,
            'layout'  => $this->selfLayout($request),
            'self'    => true,
            'other'   => collect(),
        ]);
    }

    public function myCancel(Request $request, HrLoan $loan)
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee && (int) $loan->employee_id === (int) $employee->id, 404);

        return $this->attempt(fn () => $this->loans->cancel($loan, $employee), "Kasbon {$loan->loan_number} dibatalkan.");
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    /** Batas pengajuan (pengaturan payroll) untuk ditampilkan. */
    public static function limits(): array
    {
        return [
            'max_amount'       => HrLoanService::maxAmount(),
            'max_installments' => HrLoanService::maxInstallments(),
            'max_active'       => HrLoanService::maxActive(),
        ];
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
        }
        return back()->with('success', $success);
    }
}
