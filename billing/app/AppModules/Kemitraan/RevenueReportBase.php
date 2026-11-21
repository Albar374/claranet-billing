<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\CommissionDeduction;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\User;
use App\Support\ResellerRevenue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Basis Laporan Bagi Hasil & Pendapatan (KemitraanController::commissionReport/revenueReport):
 * satu baris per reseller, pendapatan = invoice lunas (paid_at dalam periode) dikurangi biaya admin,
 * dipecah ResellerRevenue::breakdown (PPN → beban pemerintah → beban reseller) + PPh 21.
 */
abstract class RevenueReportBase extends KemitraanModule
{
    public function query(User $user, Request $request): Builder
    {
        [$start, $end] = $this->period();
        $paid = fn () => Invoice::query()->where('status', 'paid')
            ->whereHas('customer', fn ($c) => $c->whereColumn('customers.reseller_id', 'resellers.id'))
            ->whereBetween('paid_at', [$start, $end]);

        return Reseller::safeMode()->with('deductions')->select('resellers.*')
            ->selectSub($paid()->selectRaw('COUNT(*)'), 'rev_invoices')
            ->selectSub($paid()->selectRaw('COALESCE(SUM(total_amount - COALESCE(admin_fee, 0)), 0)'), 'rev_amount')
            ->afterQuery(fn ($models) => $this->restrictToBagiHasil($models, $start, $end));
    }

    /**
     * Reseller yang pernah/sedang mode "Setoran ke ISP": bagi hasil hanya dari invoice yang lunas
     * saat mode Bagi Hasil (ResellerSetoran::scopePaidInMode). Reseller tanpa riwayat & mode
     * bagi_hasil tidak disentuh (angka sama persis dengan sebelumnya).
     */
    protected function restrictToBagiHasil($models, $start, $end)
    {
        try {
            if (!class_exists(\App\Support\ResellerSetoran::class)
                || !\Illuminate\Support\Facades\Schema::hasColumn('resellers', 'revenue_mode')) return $models;

            $ids = collect($models)->pluck('id')->filter()->all();
            $withHistory = $ids && \Illuminate\Support\Facades\Schema::hasTable('reseller_mode_histories')
                ? \Illuminate\Support\Facades\DB::table('reseller_mode_histories')->whereIn('reseller_id', $ids)
                    ->distinct()->pluck('reseller_id')->map(fn ($v) => (int) $v)->all()
                : [];

            foreach ($models as $m) {
                $mode = (string) ($m->revenue_mode ?? 'bagi_hasil');
                if ($mode === 'bagi_hasil' && !in_array((int) $m->id, $withHistory, true)) continue;

                $q = Invoice::query()->where('status', 'paid')
                    ->whereHas('customer', fn ($c) => $c->where('reseller_id', $m->id))
                    ->whereBetween('paid_at', [$start, $end]);
                \App\Support\ResellerSetoran::scopePaidInMode($q, $m, 'bagi_hasil');

                $m->rev_invoices = (int) (clone $q)->count();
                $m->rev_amount   = (float) (clone $q)->sum(\Illuminate\Support\Facades\DB::raw('total_amount - COALESCE(admin_fee, 0)'));
            }
        } catch (\Throwable $e) {
            \Log::warning('[RevenueReport] restrict bagi hasil gagal: ' . $e->getMessage());
        }
        return $models;
    }

    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return array_merge($this->periodFilters(), [
            Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())
                ->apply(fn ($q, $v) => $q->where('resellers.id', (int) $v)),
        ]);
    }

    /** Rincian per reseller (cache per model agar row/detail tidak menghitung ulang). */
    private ?\Illuminate\Support\Collection $deds = null;
    private array $calcCache = [];

    protected function calc(Model $m): array
    {
        $key = spl_object_id($m);
        if (isset($this->calcCache[$key])) return $this->calcCache[$key];
        $deds = $this->deds ??= CommissionDeduction::active()->orderBy('sort_order')->orderBy('id')->get();
        $bd = ResellerRevenue::breakdown((float) $m->rev_amount, $deds->whereIn('id', $m->deductions->pluck('id')->all()));
        $pph21Pct = (float) setting('pph21_percent', 2.5);
        $net = $bd['net'];
        $pph21 = round($net * $pph21Pct / 100, 2);
        $bd += [
            'pph21_percent' => $pph21Pct,
            'pph21'         => $pph21,
            'final_net'     => max(0, $net - $pph21),
            'tax_total'     => $bd['ppn'] + $bd['gov_total'],
            'pandawa_net'   => $bd['beban_total'],
        ];
        return $this->calcCache[$key] = $bd;
    }

    protected function periodLabel(): string
    {
        [$start, $end] = $this->period();
        return Field::formatDate($start, 'date') . ' – ' . Field::formatDate($end, 'date');
    }
}
