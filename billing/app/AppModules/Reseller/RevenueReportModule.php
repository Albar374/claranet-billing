<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\AppModules\Reseller\Support\ArrayRow;
use App\Models\CommissionDeduction;
use App\Models\Invoice;
use App\Models\ResellerWithdrawal;
use App\Models\User;
use App\Support\ResellerRevenue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Portal Reseller → Laporan → Laporan Pendapatan (ResellerPortalController::laporanPendapatan).
 * Read-only. Baris pertama = ringkasan periode terpilih (pendapatan, PPN, potongan, beban, net, dicairkan);
 * baris berikutnya = per bulan (data grafik web). Filter preset sama dengan web
 * (semua = 12 bulan terakhir untuk rincian bulanan, ringkasan semua waktu).
 */
class RevenueReportModule extends ResellerModule
{
    public const PRESETS = ['semua' => 'Semua Waktu', 'bulan_ini' => 'Bulan Ini', '3_bulan' => '3 Bulan Terakhir', 'tahun_ini' => 'Tahun Ini'];

    public function key(): string { return 'reseller-revenue-report'; }
    public function menuRoutes(): array { return ['reseller.laporan.pendapatan']; }
    public function title(): string { return 'Laporan Pendapatan'; }
    public function icon(): string { return 'fa-coins'; }

    private function range(): array
    {
        return match ((string) ($this->filterValue($this->request, 'preset') ?: 'semua')) {
            'bulan_ini' => [now()->startOfMonth(), now()->endOfMonth()],
            '3_bulan'   => [now()->subMonths(2)->startOfMonth(), now()->endOfMonth()],
            'tahun_ini' => [now()->startOfYear(), now()->endOfYear()],
            default     => [null, null],
        };
    }

    private function applied(): \Illuminate\Support\Collection
    {
        $r = $this->reseller();
        $r->loadMissing('deductions');
        return CommissionDeduction::orderBy('sort_order')->orderBy('id')->get()->whereIn('id', $r->deductions->pluck('id')->all())->values();
    }

    private function paid(): Builder
    {
        $rid = $this->rid();
        return Invoice::where('status', 'paid')->whereHas('customer', fn ($q) => $q->where('reseller_id', $rid));
    }

    public function query(User $user, Request $request): Builder
    {
        $this->bind($user, $request);
        [$start, $end] = $this->range();
        $applied = $this->applied();
        $rid = $this->rid();

        $base = $this->paid()->when($start, fn ($q) => $q->whereBetween('paid_at', [$start, $end]));
        $total = (float) (clone $base)->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
        $wd = ResellerWithdrawal::where('reseller_id', $rid)->when($start, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->where('status', 'completed')->sum('amount');
        $rows = [[
            'id' => 'total', 'title' => 'Ringkasan ' . (self::PRESETS[(string) ($this->filterValue($request, 'preset') ?: 'semua')] ?? self::PRESETS['semua']),
            'cnt' => (clone $base)->count(), 'revenue' => $total, 'net' => ResellerRevenue::net($total, $applied), 'withdrawn' => (float) $wd,
        ]];

        $cStart = $start ? $start->copy() : now()->subMonths(11)->startOfMonth();
        $cEnd = $end ? $end->copy() : now()->endOfMonth();
        $monthly = $this->paid()->whereBetween('paid_at', [$cStart, $cEnd])
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as ym, COUNT(*) as cnt, SUM(total_amount - COALESCE(admin_fee, 0)) as rev")
            ->groupBy('ym')->get()->keyBy('ym');
        $wdm = ResellerWithdrawal::where('reseller_id', $rid)->where('status', 'completed')->whereBetween('created_at', [$cStart, $cEnd])
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, SUM(amount) as total")->groupBy('ym')->pluck('total', 'ym');
        $months = [];
        for ($c = $cStart->copy()->startOfMonth(); $c->lte($cEnd); $c->addMonth()) {
            $ym = $c->format('Y-m');
            $rev = (float) ($monthly[$ym]->rev ?? 0);
            $months[] = ['id' => $ym, 'title' => $c->locale('id')->isoFormat('MMMM YYYY'), 'cnt' => (int) ($monthly[$ym]->cnt ?? 0),
                'revenue' => $rev, 'net' => ResellerRevenue::net($rev, $applied), 'withdrawn' => (float) ($wdm[$ym] ?? 0)];
        }
        $rows = array_merge($rows, array_reverse($months));

        return ArrayRow::rows($rows, ['title' => 'VARCHAR(100)', 'cnt' => 'INT', 'revenue' => 'DECIMAL(18,2)', 'net' => 'DECIMAL(18,2)', 'withdrawn' => 'DECIMAL(18,2)']);
    }

    public function filters(): array
    {
        return [Field::make('preset', 'Periode')->type('select')->options(self::PRESETS)->default('semua')->apply(fn () => null)];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->title,
            'subtitle' => 'Pendapatan ' . Field::formatMoney($m->revenue) . ' · ' . (int) $m->cnt . ' invoice',
            'badge'    => $m->id === 'total' ? ['label' => 'Ringkasan', 'tone' => 'info'] : null,
            'meta'     => 'Net ' . Field::formatMoney($m->net) . ' · dicairkan ' . Field::formatMoney($m->withdrawn),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Periode'),
            Field::make('cnt', 'Invoice Lunas')->type('number'),
            Field::make('revenue', 'Pendapatan (tanpa biaya admin)')->money(),
            Field::make('net', 'Net Komisi')->money(),
            Field::make('withdrawn', 'Dicairkan (selesai)')->money(),
        ];
    }

    /** Rincian potongan (ResellerRevenue::breakdown) + daftar pencairan periode. */
    public function detail(Model $m): array
    {
        if ($m->id === 'total') {
            [$start, $end] = $this->range();
        } else {
            [$start, $end] = self::monthRange($m->id);
        }
        $bd = ResellerRevenue::breakdown((float) $m->revenue, $this->applied());
        $lines = [self::money('Pendapatan', $bd['revenue']), self::money('PPN (' . Field::formatNumber($bd['ppn_percent']) . '%)', -1 * $bd['ppn'])];
        foreach ($bd['gov_lines'] as $g) $lines[] = self::money($g['name'] . ' (' . Field::formatNumber($g['percent']) . '%)', -1 * $g['amount']);
        foreach ($bd['beban_lines'] as $b) $lines[] = self::money($b['name'], -1 * $b['amount']);
        $lines[] = self::money('Net Komisi', $bd['net']);

        $wds = ResellerWithdrawal::where('reseller_id', $this->rid())->when($start, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->latest()->limit(50)->get()
            ->map(fn ($w) => self::line(Field::formatDate($w->created_at) . ' · ' . $w->statusLabel() . ($w->notes ? ' · ' . $w->notes : ''), (float) $w->amount, Field::formatMoney($w->amount)))->all();

        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [
                ['title' => 'Rincian Potongan', 'fields' => $lines],
                ['title' => 'Pencairan', 'fields' => $wds ?: [self::line('Tidak ada pencairan', null)]],
            ],
        ];
    }
}
