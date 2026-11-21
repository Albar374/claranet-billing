<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FinanceController extends Controller
{
    // ── Dashboard ────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $month = $request->filled('month') ? Carbon::parse($request->month . '-01') : now();
        $start = $month->copy()->startOfMonth();
        $end   = $month->copy()->endOfMonth();

        // Pendapatan usaha (pembayaran invoice) + pemasukan lain (ledger).
        $invoiceIncome = (float) Payment::whereBetween('paid_at', [$start, $end])->sum('amount');
        $otherIncome   = (float) FinanceTransaction::income()->period($start->toDateString(), $end->toDateString())->sum('amount');
        $expense       = (float) FinanceTransaction::expense()->period($start->toDateString(), $end->toDateString())->sum('amount');
        $totalIncome   = $invoiceIncome + $otherIncome;
        $net           = $totalIncome - $expense;

        // Saldo semua akun kas.
        $accounts = FinanceAccount::active()->orderBy('sort_order')->orderBy('name')->get();
        $totalCash = 0.0;
        foreach ($accounts as $acc) {
            $acc->current_balance = $acc->balance();
            $totalCash += $acc->current_balance;
        }

        // Tren 6 bulan terakhir (pemasukan vs pengeluaran).
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m  = now()->copy()->subMonths($i);
            $s  = $m->copy()->startOfMonth();
            $e  = $m->copy()->endOfMonth();
            $inv = (float) Payment::whereBetween('paid_at', [$s, $e])->sum('amount');
            $oth = (float) FinanceTransaction::income()->period($s->toDateString(), $e->toDateString())->sum('amount');
            $exp = (float) FinanceTransaction::expense()->period($s->toDateString(), $e->toDateString())->sum('amount');
            $trend[] = [
                'label'   => $m->translatedFormat('M Y'),
                'income'  => $inv + $oth,
                'expense' => $exp,
            ];
        }

        // Pengeluaran per kategori bulan ini.
        $expenseByCat = FinanceTransaction::expense()
            ->period($start->toDateString(), $end->toDateString())
            ->selectRaw('category_id, SUM(amount) as total')
            ->groupBy('category_id')
            ->with('category')
            ->get()
            ->map(fn ($r) => [
                'id'    => $r->category_id,
                'name'  => $r->category->name ?? 'Tanpa Kategori',
                'total' => (float) $r->total,
            ])
            ->sortByDesc('total')
            ->values();

        $recent = FinanceTransaction::with(['account', 'toAccount', 'category'])
            ->orderByDesc('trx_date')->orderByDesc('id')->limit(10)->get();

        // Ringkasan hutang vendor (jatuh tempo ≤7 hari & lewat jatuh tempo); null bila tabel belum ada.
        $billSummary = null;
        try {
            $billSummary = \App\Models\FinanceBill::summary();
        } catch (\Throwable) {
            $billSummary = null;
        }

        // Ringkasan gaji (periode terakhir & siap bayar); null bila tabel penggajian belum ada.
        $payrollSummary = null;
        try {
            $payrollSummary = \App\Http\Controllers\FinancePayrollController::dashboardSummary();
        } catch (\Throwable) {
            $payrollSummary = null;
        }

        return view('finance.dashboard', compact(
            'month', 'invoiceIncome', 'otherIncome', 'expense', 'totalIncome', 'net',
            'accounts', 'totalCash', 'trend', 'expenseByCat', 'recent', 'billSummary', 'payrollSummary'
        ));
    }

    // ── Akun Kas & Bank ──────────────────────────────────────────────────────
    public function accounts()
    {
        $accounts = FinanceAccount::orderBy('sort_order')->orderBy('name')->get();
        foreach ($accounts as $acc) {
            $acc->current_balance = $acc->balance();
        }
        return view('finance.accounts', compact('accounts'));
    }

    public function accountsStore(Request $request)
    {
        $data = $this->validateAccount($request);
        FinanceAccount::create($data);
        return back()->with('success', 'Akun kas berhasil ditambahkan.');
    }

    public function accountsUpdate(Request $request, FinanceAccount $account)
    {
        $data = $this->validateAccount($request);
        $account->update($data);
        return back()->with('success', 'Akun kas berhasil diperbarui.');
    }

    public function accountsDestroy(FinanceAccount $account)
    {
        if ($account->transactions()->exists() ||
            FinanceTransaction::where('to_account_id', $account->id)->exists()) {
            return back()->with('error', 'Akun tidak bisa dihapus karena sudah punya transaksi. Nonaktifkan saja.');
        }
        $account->delete();
        return back()->with('success', 'Akun kas dihapus.');
    }

    private function validateAccount(Request $request): array
    {
        return $request->validate([
            'name'            => 'required|string|max:150',
            'type'            => 'required|in:cash,bank,ewallet,other',
            'bank_name'       => 'nullable|string|max:150',
            'account_number'  => 'nullable|string|max:100',
            'account_holder'  => 'nullable|string|max:150',
            'opening_balance' => 'nullable|numeric|min:0',
            'notes'           => 'nullable|string|max:255',
            'is_active'       => 'nullable|boolean',
            'sort_order'      => 'nullable|integer|min:0',
        ]) + ['is_active' => $request->boolean('is_active'), 'opening_balance' => (float) $request->input('opening_balance', 0)];
    }

    // ── Kategori ─────────────────────────────────────────────────────────────
    public function categories()
    {
        $income  = FinanceCategory::income()->orderBy('sort_order')->orderBy('name')->get();
        $expense = FinanceCategory::expense()->orderBy('sort_order')->orderBy('name')->get();
        return view('finance.categories', compact('income', 'expense'));
    }

    public function categoriesStore(Request $request)
    {
        $data = $this->validateCategory($request);
        FinanceCategory::create($data);
        return back()->with('success', 'Kategori ditambahkan.');
    }

    public function categoriesUpdate(Request $request, FinanceCategory $category)
    {
        $data = $this->validateCategory($request);
        $category->update($data);
        return back()->with('success', 'Kategori diperbarui.');
    }

    public function categoriesDestroy(FinanceCategory $category)
    {
        if ($category->transactions()->exists()) {
            return back()->with('error', 'Kategori sudah dipakai transaksi — nonaktifkan saja.');
        }
        $category->delete();
        return back()->with('success', 'Kategori dihapus.');
    }

    private function validateCategory(Request $request): array
    {
        return $request->validate([
            'name'       => 'required|string|max:150',
            'type'       => 'required|in:income,expense',
            'color'      => 'nullable|string|max:20',
            'notes'      => 'nullable|string|max:255',
            'is_active'  => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]) + ['is_active' => $request->boolean('is_active')];
    }

    // ── Buku Transaksi ───────────────────────────────────────────────────────
    public function transactions(Request $request)
    {
        $q = FinanceTransaction::with(['account', 'toAccount', 'category', 'createdBy']);

        if ($request->filled('type'))        $q->where('type', $request->type);
        if ($request->filled('account_id'))  $q->where(function ($x) use ($request) {
            $x->where('account_id', $request->account_id)->orWhere('to_account_id', $request->account_id);
        });
        if ($request->filled('category_id')) $q->where('category_id', $request->category_id);
        if ($request->filled('from'))        $q->whereDate('trx_date', '>=', $request->from);
        if ($request->filled('to'))          $q->whereDate('trx_date', '<=', $request->to);
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($x) => $x->where('description', 'like', "%$s%")
                ->orWhere('trx_number', 'like', "%$s%")
                ->orWhere('reference', 'like', "%$s%"));
        }

        $transactions = $q->orderByDesc('trx_date')->orderByDesc('id')->paginate(25)->withQueryString();

        // Ringkasan sesuai filter aktif.
        $base = FinanceTransaction::query();
        if ($request->filled('from')) $base->whereDate('trx_date', '>=', $request->from);
        if ($request->filled('to'))   $base->whereDate('trx_date', '<=', $request->to);
        $sumIncome  = (float) (clone $base)->where('type', 'income')->sum('amount');
        $sumExpense = (float) (clone $base)->where('type', 'expense')->sum('amount');

        $accounts   = FinanceAccount::orderBy('name')->get();
        $categories = FinanceCategory::active()->orderBy('name')->get();

        return view('finance.transactions.index', compact(
            'transactions', 'accounts', 'categories', 'sumIncome', 'sumExpense'
        ));
    }

    public function transactionsCreate(Request $request)
    {
        $type       = in_array($request->type, ['income', 'expense', 'transfer'], true) ? $request->type : 'expense';
        $accounts   = FinanceAccount::active()->orderBy('name')->get();
        $categories = FinanceCategory::active()->orderBy('name')->get();
        $transaction = new FinanceTransaction(['type' => $type, 'trx_date' => now()->toDateString()]);
        return view('finance.transactions.form', compact('transaction', 'accounts', 'categories', 'type'));
    }

    public function transactionsStore(Request $request)
    {
        $data = $this->validateTransaction($request);
        $data['trx_number'] = FinanceTransaction::generateNumber();
        $data['created_by'] = auth()->id();

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('finance', 'public');
        }

        FinanceTransaction::create($data);
        return redirect()->route('finance.transactions.index')->with('success', 'Transaksi tersimpan.');
    }

    public function transactionsEdit(FinanceTransaction $transaction)
    {
        if ($resp = $this->guardBillPaymentTransaction($transaction)) return $resp;
        $accounts   = FinanceAccount::active()->orderBy('name')->get();
        $categories = FinanceCategory::active()->orderBy('name')->get();
        $type       = $transaction->type;
        return view('finance.transactions.form', compact('transaction', 'accounts', 'categories', 'type'));
    }

    public function transactionsUpdate(Request $request, FinanceTransaction $transaction)
    {
        if ($resp = $this->guardBillPaymentTransaction($transaction)) return $resp;
        $data = $this->validateTransaction($request);

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('finance', 'public');
        }

        $transaction->update($data);
        return redirect()->route('finance.transactions.index')->with('success', 'Transaksi diperbarui.');
    }

    public function transactionsDestroy(FinanceTransaction $transaction)
    {
        if ($resp = $this->guardBillPaymentTransaction($transaction)) return $resp;
        $transaction->delete();
        return back()->with('success', 'Transaksi dihapus.');
    }

    /**
     * Transaksi pengeluaran hasil "Bayar" hutang vendor tidak boleh diubah/dihapus dari Transaksi Kas
     * (paid_amount tagihan bisa tidak sinkron) — kelola lewat menu Hutang Vendor (batalkan pembayaran).
     */
    private function guardBillPaymentTransaction(FinanceTransaction $transaction)
    {
        // Pembayaran gaji / THR / bonus (GAJI-, THR-, BONUS-) & kasbon karyawan (KSB-) dikelola dari menunya
        // masing-masing — jaga total slip, saldo kasbon & kas tetap sinkron.
        $ref = strtoupper((string) $transaction->reference);
        if (str_starts_with($ref, 'GAJI-') || str_starts_with($ref, 'THR-') || str_starts_with($ref, 'BONUS-')) {
            return redirect()->route('finance.transactions.index')->with('error',
                'Transaksi ini adalah pembayaran gaji ' . $transaction->reference . '. Tidak bisa diubah/dihapus dari Transaksi Kas — kelola lewat menu Pembayaran Gaji.');
        }
        if (str_starts_with($ref, 'KSB-')) {
            return redirect()->route('finance.transactions.index')->with('error',
                'Transaksi ini adalah pencairan/pelunasan kasbon ' . $transaction->reference . '. Tidak bisa diubah/dihapus dari Transaksi Kas — kelola lewat menu Kasbon Karyawan.');
        }

        try {
            $payment = \App\Models\FinanceBillPayment::with('bill')->where('transaction_id', $transaction->id)->first();
        } catch (\Throwable) {
            return null;
        }
        if (!$payment) return null;

        return redirect()->route('finance.transactions.index')->with('error',
            'Transaksi ini adalah pembayaran hutang ' . ($payment->bill->bill_number ?? '') .
            '. Ubah/batalkan lewat menu Hutang Vendor.');
    }

    private function validateTransaction(Request $request): array
    {
        $rules = [
            'type'        => 'required|in:income,expense,transfer',
            'account_id'  => 'required|exists:finance_accounts,id',
            'amount'      => 'required|numeric|min:0.01',
            'trx_date'    => 'required|date',
            'description' => 'nullable|string|max:255',
            'reference'   => 'nullable|string|max:150',
            'attachment'  => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ];

        if ($request->type === 'transfer') {
            $rules['to_account_id'] = 'required|different:account_id|exists:finance_accounts,id';
        } else {
            $rules['category_id'] = 'nullable|exists:finance_categories,id';
        }

        $data = $request->validate($rules);

        // Bersihkan field yang tak relevan dengan tipe.
        if ($request->type === 'transfer') {
            $data['category_id'] = null;
        } else {
            $data['to_account_id'] = null;
        }

        return $data;
    }
}
