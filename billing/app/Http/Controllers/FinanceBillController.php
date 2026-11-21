<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceBillPayment;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finance → Hutang / Tagihan Vendor (accounts payable).
 *
 * Bayar (penuh/sebagian) membuat satu baris PENGELUARAN di finance_transactions pada akun kas
 * yang dipilih + baris finance_bill_payments, lalu paid_amount/status tagihan dihitung ulang —
 * semuanya dalam satu DB transaction (dengan lock baris tagihan).
 *
 * Pembatalan pembayaran menghapus baris pembayaran BESERTA transaksi pengeluarannya (saldo kas
 * kembali), lalu paid_amount/status dihitung ulang dari sisa pembayaran. Tagihan hanya bisa
 * di-void bila belum ada pembayaran, sehingga kas tidak pernah "yatim" dari tagihannya.
 */
class FinanceBillController extends Controller
{
    // ── Daftar ───────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $q = FinanceBill::with(['category', 'createdBy']);

        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }
        // Filter jatuh tempo: overdue (lewat), soon (≤7 hari), open (semua terbuka).
        match ($request->input('due')) {
            'overdue' => $q->overdue(),
            'soon'    => $q->dueSoon(7),
            'open'    => $q->open(),
            default   => null,
        };
        if ($request->filled('category_id')) $q->where('category_id', $request->category_id);
        if ($request->filled('from'))        $q->whereDate('bill_date', '>=', $request->from);
        if ($request->filled('to'))          $q->whereDate('bill_date', '<=', $request->to);
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($x) => $x->where('supplier_name', 'like', "%$s%")
                ->orWhere('bill_number', 'like', "%$s%")
                ->orWhere('description', 'like', "%$s%"));
        }

        $bills = $q->orderByRaw("CASE WHEN status IN ('unpaid','partial') THEN 0 ELSE 1 END")
            ->orderBy('due_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $summary    = FinanceBill::summary();
        $categories = FinanceCategory::expense()->orderBy('name')->get();

        return view('finance.bills.index', compact('bills', 'summary', 'categories'));
    }

    public function show(FinanceBill $bill)
    {
        $bill->load(['category', 'createdBy', 'payments' => fn ($q) => $q->with(['account', 'transaction', 'createdBy'])->orderByDesc('paid_at')->orderByDesc('id')]);
        $accounts = FinanceAccount::active()->orderBy('sort_order')->orderBy('name')->get();
        foreach ($accounts as $acc) {
            $acc->current_balance = $acc->balance();
        }

        return view('finance.bills.show', compact('bill', 'accounts'));
    }

    // ── Tambah / ubah ────────────────────────────────────────────────────────
    public function create()
    {
        $bill = new FinanceBill([
            'bill_date' => now()->toDateString(),
            'due_date'  => now()->addDays(30)->toDateString(),
        ]);
        $categories = FinanceCategory::expense()->active()->orderBy('name')->get();

        return view('finance.bills.form', compact('bill', 'categories'));
    }

    public function store(Request $request)
    {
        $data = $this->validateBill($request);
        $data['created_by']  = auth()->id();
        $data['paid_amount'] = 0;
        $data['status']      = 'unpaid';

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('finance/bills', 'public');
        }

        $bill = DB::transaction(function () use ($data) {
            $data['bill_number'] = FinanceBill::generateNumber();
            return FinanceBill::create($data);
        });

        return redirect()->route('finance.bills.show', $bill)->with('success', 'Tagihan ' . $bill->bill_number . ' tersimpan.');
    }

    public function edit(FinanceBill $bill)
    {
        if ($bill->status === 'void') {
            return redirect()->route('finance.bills.show', $bill)->with('error', 'Tagihan yang dibatalkan tidak bisa diubah.');
        }
        $categories = FinanceCategory::expense()->active()->orderBy('name')->get();

        return view('finance.bills.form', compact('bill', 'categories'));
    }

    public function update(Request $request, FinanceBill $bill)
    {
        $data = $this->validateBill($request);

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('finance/bills', 'public');
        }

        DB::transaction(function () use ($bill, $data) {
            $locked = FinanceBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'void') {
                throw ValidationException::withMessages(['amount' => 'Tagihan yang dibatalkan tidak bisa diubah.']);
            }
            // Nominal tagihan tidak boleh lebih kecil dari yang sudah dibayar.
            if ((float) $data['amount'] + 0.004 < (float) $locked->payments()->sum('amount')) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal tagihan tidak boleh lebih kecil dari total yang sudah dibayar (' . format_currency($locked->paid_amount) . ').',
                ]);
            }
            $locked->fill($data)->save();
            $locked->recalculate();
        });

        return redirect()->route('finance.bills.show', $bill)->with('success', 'Tagihan diperbarui.');
    }

    /** Batalkan (void) tagihan — hanya bila belum ada pembayaran. */
    public function voidBill(FinanceBill $bill)
    {
        DB::transaction(function () use ($bill) {
            $locked = FinanceBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'void') {
                throw ValidationException::withMessages(['status' => 'Tagihan sudah dibatalkan.']);
            }
            if ($locked->payments()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Tagihan sudah memiliki pembayaran. Batalkan pembayarannya terlebih dahulu sebelum membatalkan tagihan.',
                ]);
            }
            $locked->status = 'void';
            $locked->paid_amount = 0;
            $locked->save();
        });

        return redirect()->route('finance.bills.show', $bill)->with('success', 'Tagihan dibatalkan (void).');
    }

    // ── Pembayaran ───────────────────────────────────────────────────────────
    /** Bayar hutang (penuh/sebagian): buat pengeluaran kas + catat pembayaran secara atomik. */
    public function pay(Request $request, FinanceBill $bill)
    {
        $data = $request->validate([
            'account_id' => 'required|exists:finance_accounts,id',
            'amount'     => 'required|numeric|min:0.01',
            'paid_at'    => 'required|date',
            'notes'      => 'nullable|string|max:255',
        ]);

        $payment = DB::transaction(function () use ($bill, $data) {
            $locked = FinanceBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();

            if (!in_array($locked->status, FinanceBill::OPEN_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'amount' => $locked->status === 'paid' ? 'Tagihan sudah lunas.' : 'Tagihan sudah dibatalkan.',
                ]);
            }

            $remaining = round((float) $locked->amount - (float) $locked->payments()->sum('amount'), 2);
            $amount    = round((float) $data['amount'], 2);
            if ($amount > $remaining + 0.004) {
                throw ValidationException::withMessages([
                    'amount' => 'Jumlah bayar melebihi sisa hutang (' . format_currency($remaining) . ').',
                ]);
            }

            $trx = FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => 'expense',
                'account_id'  => $data['account_id'],
                'category_id' => $locked->category_id,
                'amount'      => $amount,
                'trx_date'    => $data['paid_at'],
                'description' => 'Bayar hutang ' . $locked->bill_number . ' — ' . $locked->supplier_name,
                'reference'   => $locked->bill_number,
                'created_by'  => auth()->id(),
            ]);

            $payment = FinanceBillPayment::create([
                'bill_id'        => $locked->id,
                'account_id'     => $data['account_id'],
                'amount'         => $amount,
                'paid_at'        => $data['paid_at'],
                'transaction_id' => $trx->id,
                'notes'          => $data['notes'] ?? null,
                'created_by'     => auth()->id(),
            ]);

            $locked->recalculate();

            return $payment;
        });

        return redirect()->route('finance.bills.show', $bill)
            ->with('success', 'Pembayaran ' . format_currency($payment->amount) . ' tercatat sebagai pengeluaran kas.');
    }

    /**
     * Batalkan satu pembayaran: hapus baris pembayaran + transaksi pengeluarannya (saldo kas kembali),
     * lalu hitung ulang paid_amount & status tagihan.
     */
    public function cancelPayment(FinanceBill $bill, FinanceBillPayment $payment)
    {
        if ((int) $payment->bill_id !== (int) $bill->id) {
            abort(404);
        }

        DB::transaction(function () use ($bill, $payment) {
            $locked = FinanceBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $p = FinanceBillPayment::whereKey($payment->id)->lockForUpdate()->first();
            if (!$p) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran sudah dibatalkan.']);
            }

            if ($p->transaction_id) {
                // Hapus lewat model agar event deleted jalan (jurnal akuntansi ikut VOID).
                FinanceTransaction::find($p->transaction_id)?->delete();
            }
            $p->delete();

            $locked->recalculate();
        });

        return redirect()->route('finance.bills.show', $bill)->with('success', 'Pembayaran dibatalkan & transaksi kas terkait dihapus.');
    }

    private function validateBill(Request $request): array
    {
        $data = $request->validate([
            'supplier_name' => 'required|string|max:150',
            'category_id'   => 'nullable|exists:finance_categories,id',
            'amount'        => 'required|numeric|min:0.01',
            'bill_date'     => 'required|date',
            'due_date'      => 'required|date|after_or_equal:bill_date',
            'description'   => 'nullable|string|max:1000',
            'attachment'    => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);
        unset($data['attachment']);

        return $data;
    }
}
