<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Anggaran pengeluaran per kategori per bulan (period = 'YYYY-MM'). */
class FinanceBudget extends Model
{
    protected $fillable = ['category_id', 'period', 'amount', 'notes', 'created_by'];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Periode 'YYYY-MM' yang valid; selain itu (kosong/salah format) → bulan berjalan. */
    public static function normalizePeriod(?string $period): string
    {
        $period = trim((string) $period);
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period)) {
            return $period;
        }
        return now()->format('Y-m');
    }

    /** [awal, akhir] bulan periode sebagai string tanggal (Y-m-d). */
    public static function periodRange(string $period): array
    {
        $m = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfDay();
        return [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString()];
    }

    /** Label periode, mis. "November 2026". */
    public static function periodLabel(string $period): string
    {
        return Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->translatedFormat('F Y');
    }

    /** Periode bulan sebelumnya, mis. '2026-11' → '2026-10'. */
    public static function previousPeriod(string $period): string
    {
        return Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->subMonthNoOverflow()->format('Y-m');
    }

    /**
     * Kategori pengeluaran + anggaran & realisasi untuk satu periode.
     * Kolom tambahan: budget_amount (null = belum diatur), budget_notes, realized_amount.
     * Kategori nonaktif tetap tampil bila punya anggaran/realisasi pada periode tsb.
     * Dipakai halaman web Anggaran & modul native (angka identik).
     */
    public static function categoryReport(string $period): Builder
    {
        $period = self::normalizePeriod($period);
        [$start, $end] = self::periodRange($period);

        $budget = fn (string $col) => static::query()
            ->select($col)
            ->whereColumn('finance_budgets.category_id', 'finance_categories.id')
            ->where('finance_budgets.period', $period)
            ->limit(1);

        $realized = FinanceTransaction::query()
            ->selectRaw('COALESCE(SUM(finance_transactions.amount), 0)')
            ->whereColumn('finance_transactions.category_id', 'finance_categories.id')
            ->where('finance_transactions.type', 'expense')
            ->whereDate('finance_transactions.trx_date', '>=', $start)
            ->whereDate('finance_transactions.trx_date', '<=', $end);

        return FinanceCategory::query()
            ->where('finance_categories.type', 'expense')
            ->select('finance_categories.*')
            ->selectSub($budget('finance_budgets.amount'), 'budget_amount')
            ->selectSub($budget('finance_budgets.notes'), 'budget_notes')
            ->selectSub($realized, 'realized_amount')
            ->where(function ($q) use ($period, $start, $end) {
                $q->where('finance_categories.is_active', true)
                    ->orWhereExists(fn ($x) => $x->from('finance_budgets')
                        ->whereColumn('finance_budgets.category_id', 'finance_categories.id')
                        ->where('finance_budgets.period', $period))
                    ->orWhereExists(fn ($x) => $x->from('finance_transactions')
                        ->whereColumn('finance_transactions.category_id', 'finance_categories.id')
                        ->where('finance_transactions.type', 'expense')
                        ->whereDate('finance_transactions.trx_date', '>=', $start)
                        ->whereDate('finance_transactions.trx_date', '<=', $end));
            });
    }

    /** Persentase realisasi terhadap anggaran (null bila anggaran kosong/0). */
    public static function percent(?float $budget, float $realized): ?float
    {
        if ($budget === null || $budget <= 0) {
            return null;
        }
        return round($realized / $budget * 100, 1);
    }
}
