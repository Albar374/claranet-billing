<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\HrLoan;
use App\Services\HrLoanService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Finance → Kasbon Karyawan: cairkan kasbon yang sudah disetujui HR (transaksi kas
 * "Kasbon Karyawan") dan catat pelunasan manual (transaksi kas "Pelunasan Kasbon").
 * Ringkasan piutang karyawan = Σ sisa kasbon berjalan.
 */
class FinanceLoanController extends Controller
{
    public function __construct(private HrLoanService $loans)
    {
    }

    public function index(Request $request)
    {
        $tab = in_array($request->get('tab'), ['ready', 'active', 'paid'], true) ? $request->get('tab') : 'ready';

        $ready = HrLoan::with(['employee.department', 'approver'])->where('status', 'APPROVED')->orderBy('approved_at')->get();

        $listQ = HrLoan::with(['employee.department', 'financeAccount'])
            ->where('status', $tab === 'paid' ? 'PAID_OFF' : 'ACTIVE')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('loan_number', 'like', "%{$request->search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$request->search}%")
                    ->orWhere('employee_code', 'like', "%{$request->search}%"))));
        $list = ($tab === 'paid' ? $listQ->latest('updated_at') : $listQ->orderByDesc('disbursed_at'))
            ->paginate(20)->withQueryString();
        // Cicilan yang sudah terkunci di slip gaji disetujui (belum dibayar) — batas pelunasan manual.
        $list->getCollection()->each(fn ($l) => $l->setAttribute('reserved', HrLoanService::reservedInApprovedSlips($l)));

        $summary = [
            'receivable'   => (float) HrLoan::where('status', 'ACTIVE')->sum('remaining'),
            'active_count' => HrLoan::where('status', 'ACTIVE')->count(),
            'ready_total'  => (float) $ready->sum(fn ($l) => $l->principal),
            'ready_count'  => $ready->count(),
            'disbursed_year' => (float) HrLoan::whereIn('status', ['ACTIVE', 'PAID_OFF'])->whereYear('disbursed_at', now()->year)->get()->sum(fn ($l) => $l->principal),
        ];

        $accounts = FinanceAccount::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $canEdit  = auth()->user()->canEditMenu('finance.loans.index');

        return view('finance.loans.index', compact('tab', 'ready', 'list', 'summary', 'accounts', 'canEdit'));
    }

    public function disburse(Request $request, HrLoan $loan)
    {
        $data = $request->validate([
            'account_id' => 'required|integer',
            'date'       => 'nullable|date|before_or_equal:today',
        ], [
            'account_id.required'  => 'Pilih akun kas/bank sumber dana.',
            'date.before_or_equal' => 'Tanggal pencairan tidak boleh di masa depan.',
        ]);

        return $this->attempt(fn () => $this->loans->disburse($loan, (int) $data['account_id'], auth()->user(), $data['date'] ?? null),
            "Kasbon {$loan->loan_number} dicairkan & tercatat di buku kas (kategori \"" . HrLoanService::DISBURSE_CATEGORY . '").');
    }

    public function repay(Request $request, HrLoan $loan)
    {
        $data = $request->validate([
            'amount'     => 'required|numeric|min:1|max:9999999999999',
            'account_id' => 'required|integer',
            'date'       => 'nullable|date|before_or_equal:today',
            'notes'      => 'nullable|string|max:255',
        ], [
            'amount.required'      => 'Isi nominal pelunasan.',
            'account_id.required'  => 'Pilih akun kas/bank tujuan dana.',
            'date.before_or_equal' => 'Tanggal pelunasan tidak boleh di masa depan.',
        ]);

        return $this->attempt(fn () => $this->loans->repayManual($loan, (float) $data['amount'], (int) $data['account_id'], auth()->user(), $data['date'] ?? null, $data['notes'] ?? null),
            "Pelunasan kasbon {$loan->loan_number} dicatat (kategori \"" . HrLoanService::REPAY_CATEGORY . '").');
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
