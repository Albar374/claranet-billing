<?php

namespace App\Http\Controllers;

use App\Models\FinanceBudget;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Finance → Anggaran: anggaran pengeluaran per kategori per bulan vs realisasi. */
class FinanceBudgetController extends Controller
{
    public const MENU = 'finance.budgets.index';

    public function index(Request $request)
    {
        $period = FinanceBudget::normalizePeriod($request->input('month'));
        [$start, $end] = FinanceBudget::periodRange($period);

        $rows = FinanceBudget::categoryReport($period)
            ->orderBy('finance_categories.sort_order')
            ->orderBy('finance_categories.name')
            ->get();

        foreach ($rows as $r) {
            $r->budget    = $r->budget_amount !== null ? (float) $r->budget_amount : null;
            $r->realized  = (float) $r->realized_amount;
            $r->remaining = $r->budget !== null ? $r->budget - $r->realized : null;
            $r->percent   = FinanceBudget::percent($r->budget, $r->realized);
        }

        $totalBudget   = (float) $rows->sum(fn ($r) => $r->budget ?? 0);
        $totalRealized = (float) $rows->sum('realized');
        // Realisasi hanya dari kategori yang punya anggaran (untuk persentase total yang adil).
        $realizedBudgeted = (float) $rows->filter(fn ($r) => $r->budget !== null)->sum('realized');
        $totalPercent  = FinanceBudget::percent($totalBudget, $realizedBudgeted);

        // Pengeluaran tanpa kategori (tidak bisa dianggarkan) — info saja.
        $uncategorized = (float) FinanceTransaction::expense()
            ->whereNull('category_id')
            ->period($start, $end)
            ->sum('amount');

        $prevPeriod    = FinanceBudget::previousPeriod($period);
        $prevCount     = FinanceBudget::where('period', $prevPeriod)->count();
        $periodLabel   = FinanceBudget::periodLabel($period);
        $prevLabel     = FinanceBudget::periodLabel($prevPeriod);
        $canEdit       = (bool) auth()->user()?->canEditMenu(self::MENU);

        return view('finance.budgets.index', compact(
            'period', 'periodLabel', 'rows', 'totalBudget', 'totalRealized', 'totalPercent',
            'uncategorized', 'prevPeriod', 'prevLabel', 'prevCount', 'canEdit'
        ));
    }

    /** Set / ubah anggaran satu kategori (form inline web). Jumlah kosong/0 = hapus anggaran. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'category_id' => ['required', Rule::exists('finance_categories', 'id')->where('type', 'expense')],
        ] + $this->rules());

        $category = FinanceCategory::findOrFail($data['category_id']);
        return $this->save($category, $data);
    }

    /** Set / ubah anggaran kategori dari route (dipakai aplikasi native). */
    public function update(Request $request, FinanceCategory $category)
    {
        if ($category->type !== 'expense') {
            return back()->with('error', 'Anggaran hanya untuk kategori pengeluaran.');
        }
        $data = $request->validate($this->rules());
        return $this->save($category, $data);
    }

    /** Salin anggaran bulan sebelumnya ke periode terpilih (hanya kategori yang belum diatur). */
    public function copy(Request $request)
    {
        abort_unless(auth()->user()?->canEditMenu(self::MENU), 403, 'Anda hanya memiliki akses lihat.');

        $request->validate(['period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $period = FinanceBudget::normalizePeriod($request->input('period'));
        $prev   = FinanceBudget::previousPeriod($period);

        $source = FinanceBudget::where('period', $prev)->get();
        if ($source->isEmpty()) {
            return redirect()->route('finance.budgets.index', ['month' => $period])
                ->with('error', 'Belum ada anggaran pada ' . FinanceBudget::periodLabel($prev) . ' untuk disalin.');
        }

        $existing = FinanceBudget::where('period', $period)->pluck('category_id')->all();
        $copied = 0;
        foreach ($source as $b) {
            if (in_array($b->category_id, $existing)) {
                continue;
            }
            FinanceBudget::create([
                'category_id' => $b->category_id,
                'period'      => $period,
                'amount'      => $b->amount,
                'notes'       => $b->notes,
                'created_by'  => auth()->id(),
            ]);
            $copied++;
        }

        $msg = $copied > 0
            ? "{$copied} anggaran disalin dari " . FinanceBudget::periodLabel($prev) . '.'
            : 'Semua kategori sudah punya anggaran pada periode ini — tidak ada yang disalin.';

        return redirect()->route('finance.budgets.index', ['month' => $period])->with('success', $msg);
    }

    private function rules(): array
    {
        return [
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'amount' => 'nullable|numeric|min:0',
            'notes'  => 'nullable|string|max:255',
        ];
    }

    private function save(FinanceCategory $category, array $data)
    {
        $period = FinanceBudget::normalizePeriod($data['period']);
        $amount = (float) ($data['amount'] ?? 0);
        $back   = redirect()->route('finance.budgets.index', ['month' => $period]);

        if ($amount <= 0) {
            FinanceBudget::where('category_id', $category->id)->where('period', $period)->delete();
            return $back->with('success', "Anggaran {$category->name} dihapus.");
        }

        $budget = FinanceBudget::firstOrNew(['category_id' => $category->id, 'period' => $period]);
        if (!$budget->exists) {
            $budget->created_by = auth()->id();
        }
        $budget->amount = $amount;
        $budget->notes  = $data['notes'] ?? null;
        $budget->save();

        return $back->with('success', "Anggaran {$category->name} disimpan.");
    }
}
