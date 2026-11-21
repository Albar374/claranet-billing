<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\FinanceBudget;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Finance → Anggaran (FinanceBudgetController): kategori pengeluaran + anggaran vs realisasi
 * per bulan. Periode dipilih lewat filter f[period] (default bulan berjalan, sama dengan web).
 * Baris = kategori; "Edit" = atur anggaran kategori itu (PUT finance/anggaran/{category}).
 */
class FinanceBudgetModule extends AppModule
{
    public function key(): string { return 'finance-budgets'; }
    public function menuRoutes(): array { return ['finance.budgets.index']; }
    public function title(): string { return 'Anggaran'; }
    public function icon(): string { return 'fa-money-check-dollar'; }

    /** Periode aktif dari filter aplikasi (f[period]) — default bulan berjalan. */
    protected function period(?Request $request = null): string
    {
        $f = ($request ?? $this->request ?? request())->query('f', []);
        return FinanceBudget::normalizePeriod(is_array($f) ? ($f['period'] ?? null) : null);
    }

    /** Pilihan periode: 12 bulan ke belakang s/d 3 bulan ke depan. */
    private static function periodOptions(): \Closure
    {
        return function () {
            $out = [];
            for ($i = 3; $i >= -12; $i--) {
                $m = now()->startOfMonth()->addMonthsNoOverflow($i);
                $out[$m->format('Y-m')] = $m->translatedFormat('F Y');
            }
            return $out;
        };
    }

    public function query(User $user, Request $request): Builder
    {
        return FinanceBudget::categoryReport($this->period($request));
    }

    public function defaultSort(): array { return ['sort_order', 'asc']; }
    public function sortable(): array
    {
        return ['sort_order' => 'Urutan', 'name' => 'Nama', 'budget_amount' => 'Anggaran', 'realized_amount' => 'Realisasi'];
    }
    public function searchable(): array { return ['name']; }

    /** Filter periode dibaca di query() — apply kosong agar tidak jadi where kolom. */
    public function filters(): array
    {
        return [
            Field::make('period', 'Periode')->type('select')->options(self::periodOptions())
                ->default(now()->format('Y-m'))->apply(fn () => null),
        ];
    }

    private static function nums(Model $m): array
    {
        $budget   = $m->budget_amount !== null ? (float) $m->budget_amount : null;
        $realized = (float) $m->realized_amount;
        return [$budget, $realized, $budget !== null ? $budget - $realized : null, FinanceBudget::percent($budget, $realized)];
    }

    private static function tone(?float $pct): string
    {
        if ($pct === null) return 'neutral';
        return $pct > 100 ? 'danger' : ($pct >= 80 ? 'warning' : 'success');
    }

    private static function pctLabel(?float $pct): string
    {
        return $pct === null ? '-' : number_format($pct, 1, ',', '.') . '%';
    }

    public function row(Model $m): array
    {
        [$budget, $realized, $remaining, $pct] = self::nums($m);

        $row = [
            'id'       => $m->id,
            'title'    => $m->name . ($m->is_active ? '' : ' (nonaktif)'),
            'subtitle' => 'Anggaran ' . ($budget !== null ? Field::formatMoney($budget) : 'belum diatur')
                . ' · Realisasi ' . Field::formatMoney($realized),
            'badge'    => $pct !== null
                ? ['label' => self::pctLabel($pct), 'tone' => self::tone($pct)]
                : ['label' => $realized > 0 ? 'Tanpa anggaran' : 'Belum diatur', 'tone' => 'neutral'],
        ];
        if ($remaining !== null) {
            $row['meta'] = 'Sisa ' . Field::formatMoney($remaining);
        }

        return $row;
    }

    public function listSummary(Builder $q, User $user): array
    {
        $rows = $q->get();
        $budget = 0.0;
        $realized = 0.0;
        $realizedBudgeted = 0.0;
        foreach ($rows as $r) {
            $realized += (float) $r->realized_amount;
            if ($r->budget_amount !== null) {
                $budget += (float) $r->budget_amount;
                $realizedBudgeted += (float) $r->realized_amount;
            }
        }
        $pct = FinanceBudget::percent($budget, $realizedBudgeted);

        return [
            ['label' => 'Anggaran', 'value' => $budget, 'type' => 'money', 'tone' => 'info'],
            ['label' => 'Realisasi', 'value' => $realized, 'type' => 'money', 'tone' => 'danger'],
            ['label' => 'Sisa', 'value' => $budget - $realized, 'type' => 'money', 'tone' => $budget - $realized >= 0 ? 'success' : 'danger'],
            ['label' => 'Pemakaian', 'value' => $pct, 'display' => self::pctLabel($pct), 'type' => 'text', 'tone' => self::tone($pct)],
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Kategori'),
            Field::make('period_label', 'Periode')->value(fn ($m) => FinanceBudget::periodLabel($this->period())),
            Field::make('budget_amount', 'Anggaran')->type('money'),
            Field::make('realized_amount', 'Realisasi')->type('money'),
            Field::make('remaining', 'Sisa')->type('money')->value(fn ($m) => self::nums($m)[2]),
            Field::make('percent', 'Pemakaian')->value(fn ($m) => self::pctLabel(self::nums($m)[3])),
            Field::make('budget_notes', 'Catatan Anggaran'),
        ];
    }

    /** Input sama dengan form inline web: period, amount (0/kosong = hapus anggaran), notes. */
    public function formFields(): array
    {
        return [
            Field::make('period', 'Periode')->type('select')->required()->options(self::periodOptions())
                ->default(now()->format('Y-m'))->value(fn ($m) => $this->period()),
            Field::make('amount', 'Anggaran')->type('money')->min(0)
                ->help('Kosongkan / 0 untuk menghapus anggaran periode ini')
                ->value(fn ($m) => $m->budget_amount !== null ? (float) $m->budget_amount : null),
            Field::make('notes', 'Catatan')->max(255)->value(fn ($m) => $m->budget_notes),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => null,
            'update'  => 'finance.budgets.update',
            'destroy' => null,
        ];
    }

    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete';
    }

    public function actions(): array
    {
        return [
            Action::make('copy', 'Salin dari bulan lalu')->route('finance.budgets.copy')->global()
                ->icon('fa-copy')->tone('primary')
                ->fields([
                    Field::make('period', 'Salin ke periode')->type('select')->required()
                        ->options(self::periodOptions())->default(now()->format('Y-m'))
                        ->help('Anggaran bulan sebelumnya disalin; kategori yang sudah diatur tidak ditimpa'),
                ])
                ->params(fn () => [])
                ->confirm('Salin anggaran bulan sebelumnya ke periode terpilih?'),
        ];
    }
}
