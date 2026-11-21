<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceRecurring;
use App\Services\FinanceRecurringService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Finance → Biaya Rutin: transaksi berulang bulanan yang dicatat otomatis oleh scheduler. */
class FinanceRecurringController extends Controller
{
    public const MENU = 'finance.recurrings.index';

    public function index()
    {
        $recurrings = FinanceRecurring::with(['account', 'category'])
            ->orderByDesc('is_active')->orderBy('day_of_month')->orderBy('description')
            ->get();

        $period         = now()->format('Y-m');
        $monthlyExpense = (float) $recurrings->where('is_active', true)->where('type', 'expense')->sum('amount');
        $monthlyIncome  = (float) $recurrings->where('is_active', true)->where('type', 'income')->sum('amount');
        $accounts       = FinanceAccount::active()->orderBy('name')->get();
        $categories     = FinanceCategory::active()->orderBy('name')->get();
        $canEdit        = (bool) auth()->user()?->canEditMenu(self::MENU);

        return view('finance.recurrings.index', compact(
            'recurrings', 'period', 'monthlyExpense', 'monthlyIncome', 'accounts', 'categories', 'canEdit'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->validateRecurring($request);
        $data['created_by'] = auth()->id();

        // Tanggal bulan ini sudah lewat → pencatatan otomatis mulai bulan depan
        // (gunakan "Catat sekarang" bila bulan ini juga perlu dicatat).
        $note = '';
        if ((int) $data['day_of_month'] < now()->day) {
            $data['last_generated_period'] = now()->format('Y-m');
            $note = ' Tanggal bulan ini sudah lewat — pencatatan otomatis mulai bulan depan.';
        }

        FinanceRecurring::create($data);
        return redirect()->route('finance.recurrings.index')->with('success', 'Biaya rutin ditambahkan.' . $note);
    }

    public function update(Request $request, FinanceRecurring $recurring)
    {
        $recurring->update($this->validateRecurring($request));
        return redirect()->route('finance.recurrings.index')->with('success', 'Biaya rutin diperbarui.');
    }

    public function destroy(FinanceRecurring $recurring)
    {
        $recurring->delete();
        return redirect()->route('finance.recurrings.index')->with('success', 'Biaya rutin dihapus. Transaksi yang sudah tercatat tidak ikut terhapus.');
    }

    /** "Catat sekarang": buat transaksi hari ini untuk bulan berjalan (sekali per bulan). */
    public function generate(FinanceRecurring $recurring, FinanceRecurringService $service)
    {
        abort_unless(auth()->user()?->canEditMenu(self::MENU), 403, 'Anda hanya memiliki akses lihat.');

        $trx = $service->generate($recurring, now(), true, auth()->id());
        if (!$trx) {
            return redirect()->route('finance.recurrings.index')
                ->with('error', 'Biaya rutin "' . $recurring->description . '" sudah dicatat untuk bulan ini.');
        }

        return redirect()->route('finance.recurrings.index')
            ->with('success', 'Transaksi ' . $trx->trx_number . ' dicatat untuk "' . $recurring->description . '".');
    }

    private function validateRecurring(Request $request): array
    {
        $type = $request->input('type') === 'income' ? 'income' : 'expense';

        return $request->validate([
            'type'         => 'required|in:income,expense',
            'account_id'   => 'required|exists:finance_accounts,id',
            'category_id'  => ['nullable', Rule::exists('finance_categories', 'id')->where('type', $type)],
            'amount'       => 'required|numeric|min:0.01',
            'description'  => 'required|string|max:255',
            'day_of_month' => 'required|integer|min:1|max:28',
            'is_active'    => 'nullable|boolean',
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
