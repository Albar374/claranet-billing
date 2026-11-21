<?php

namespace App\Http\Controllers\Api;

use App\AppModules\Field;
use App\Http\Controllers\Controller;
use App\Models\HrEmployee;
use App\Models\HrLoan;
use App\Models\HrLoanRepayment;
use App\Services\HrAccess;
use App\Services\HrLoanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * API aplikasi MySkynet: Kasbon milik karyawan yang login (self-service) — daftar + ringkasan
 * sisa, ajukan, detail + riwayat cicilan, batalkan (PENDING/APPROVED).
 * Kontrak: docs/hr-finance-v2-contract.md §1.
 */
class StaffLoanApiController extends Controller
{
    public function __construct(private HrLoanService $loans)
    {
    }

    public function index(Request $request)
    {
        $employee = $this->employee($request);
        if (!$employee) {
            return response()->json(['data' => [], 'summary' => self::summary(null)]);
        }

        $items = HrLoan::where('employee_id', $employee->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return response()->json([
            'data'    => $items->map(fn (HrLoan $l) => self::item($l))->values(),
            'summary' => self::summary($employee),
        ]);
    }

    public function store(Request $request)
    {
        $employee = $this->employee($request);
        if (!$employee) {
            return response()->json(['message' => 'Akun Anda belum terdaftar sebagai karyawan.', 'errors' => ['employee' => ['Akun Anda belum terdaftar sebagai karyawan.']]], 422);
        }

        $v = Validator::make($request->all(), [
            'amount'       => 'required|numeric|min:1|max:9999999999999',
            'installments' => 'required|integer|min:1|max:' . HrLoanService::maxInstallments(),
            'purpose'      => 'required|string|max:255',
        ], [
            'amount.required'       => 'Isi nominal kasbon.',
            'amount.numeric'        => 'Nominal kasbon harus berupa angka.',
            'amount.min'            => 'Nominal kasbon harus lebih dari Rp 0.',
            'installments.required' => 'Pilih jumlah cicilan.',
            'installments.integer'  => 'Jumlah cicilan harus berupa angka.',
            'installments.min'      => 'Jumlah cicilan minimal 1 bulan.',
            'installments.max'      => 'Jumlah cicilan maksimal ' . HrLoanService::maxInstallments() . ' bulan.',
            'purpose.required'      => 'Tulis keperluan kasbon.',
            'purpose.max'           => 'Keperluan maksimal 255 karakter.',
        ]);
        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first(), 'errors' => $v->errors()], 422);
        }

        try {
            $loan = $this->loans->submit($employee, $v->validated());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json(['data' => self::item($loan->refresh())], 201);
    }

    public function show(Request $request, HrLoan $loan)
    {
        $loan = $this->owned($request, $loan);
        $loan->load(['repayments.payslip.period']);

        return response()->json(self::item($loan) + [
            'repayments' => $loan->repayments->sortBy(fn ($r) => $r->paid_date?->format('Ymd') . str_pad((string) $r->id, 10, '0', STR_PAD_LEFT))
                ->values()->map(fn (HrLoanRepayment $r) => [
                    'date'           => $r->paid_date?->toDateString(),
                    'amount'         => self::money($r->amount),
                    'amount_display' => Field::formatMoney($r->amount),
                    'source'         => $r->source,
                    'source_label'   => $r->source_label,
                    'period_label'   => $r->period_label,
                ])->values(),
        ]);
    }

    public function cancel(Request $request, HrLoan $loan)
    {
        $loan = $this->owned($request, $loan);

        try {
            $loan = $this->loans->cancel($loan, $this->employee($request));
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json(['data' => self::item($loan->refresh())]);
    }

    // ── Bentuk JSON ──────────────────────────────────────────────────────────
    public static function item(HrLoan $l): array
    {
        $principal = (float) $l->principal;
        $remaining = in_array($l->status, ['ACTIVE', 'PAID_OFF'], true) ? (float) $l->remaining
            : (in_array($l->status, ['PENDING', 'APPROVED'], true) ? $principal : 0.0);

        return [
            'id'                  => $l->id,
            'loan_number'         => $l->loan_number,
            'amount'              => self::money($l->amount),
            'amount_display'      => Field::formatMoney($l->amount),
            'approved_amount'     => $l->approved_amount !== null ? self::money($l->approved_amount) : null,
            'installments'        => (int) $l->installments,
            'installment_amount'  => self::money($l->installment_amount),
            'installment_display' => Field::formatMoney($l->installment_amount),
            'paid_amount'         => self::money($l->paid_amount),
            'remaining'           => self::money($remaining),
            'remaining_display'   => Field::formatMoney($remaining),
            'status'              => $l->status,
            'status_label'        => $l->status_label,
            'purpose'             => $l->purpose,
            'start_period'        => $l->start_period,
            'created_at'          => $l->created_at?->toIso8601String(),
            'disbursed_at'        => $l->disbursed_at?->toIso8601String(),
        ];
    }

    public static function summary(?HrEmployee $e): array
    {
        $outstanding = $e ? HrLoanService::outstanding($e) : 0.0;

        return [
            'outstanding'         => self::money($outstanding),
            'outstanding_display' => Field::formatMoney($outstanding),
            'can_apply'           => $e ? ((bool) $e->is_active && HrLoanService::canApply($e)) : false,
            'max_amount'          => self::money(HrLoanService::maxAmount()),
            'max_installments'    => HrLoanService::maxInstallments(),
        ];
    }

    private static function money(mixed $v): int
    {
        return (int) round((float) $v);
    }

    // ── Hak akses ────────────────────────────────────────────────────────────
    /** Profil karyawan user login; null bila bukan karyawan / tabel kasbon belum ada. */
    private function employee(Request $request): ?HrEmployee
    {
        if (!Schema::hasTable('hr_loans')) return null;

        return HrAccess::employeeOf($request->user());
    }

    private function owned(Request $request, HrLoan $loan): HrLoan
    {
        $employee = $this->employee($request);
        abort_unless($employee && (int) $loan->employee_id === (int) $employee->id, 404, 'Kasbon tidak ditemukan.');

        return $loan;
    }
}
