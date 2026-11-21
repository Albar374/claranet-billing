<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Gudang → Laporan → Rekap Barang (reportSummary / resolvePeriod): total masuk/keluar/rusak/dicek per
 * barang yang bergerak pada periode (tanggal / bulan / tahun / rentang; default bulan ini), urut
 * masuk terbanyak. Rekap total periode ada di detail. Hanya baca.
 */
class GdReportSummaryModule extends GudangBase
{
    public function key(): string { return 'gd-report-summary'; }
    public function menuRoutes(): array { return ['gudang.reports.summary']; }
    public function title(): string { return 'Rekap Barang'; }
    public function icon(): string { return 'fa-chart-pie'; }

    /** Sama dengan resolvePeriod: [from, to, label]. */
    private function period(): array
    {
        $r = $this->request;
        $fv = fn ($k) => $r ? $this->filterValue($r, $k) : null;
        $now = now();
        $mode = $fv('period') ?: 'month';
        if ($mode === 'date') {
            $d = $fv('date') ?: $now->toDateString();
            return [$d, $d, 'Tanggal ' . Field::formatDate($d, 'date')];
        }
        if ($mode === 'year') {
            $y = (int) ($fv('year') ?: $now->year);
            return ["{$y}-01-01", "{$y}-12-31", "Tahun {$y}"];
        }
        if ($mode === 'range') {
            $f = $fv('date_from');
            $t = $fv('date_to');
            if (!$f && !$t) { $f = $now->copy()->startOfMonth()->toDateString(); $t = $now->toDateString(); }
            return [$f ?: null, $t ?: null, 'Rentang ' . ($f ? Field::formatDate($f, 'date') : '…') . ' – ' . ($t ? Field::formatDate($t, 'date') : '…')];
        }
        try {
            $start = Carbon::createFromFormat('Y-m', (string) ($fv('month') ?: $now->format('Y-m')))->startOfMonth();
        } catch (\Throwable) {
            $start = $now->copy()->startOfMonth();
        }
        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString(), $start->locale('id')->translatedFormat('F Y')];
    }

    private function base(?string $from, ?string $to): Builder
    {
        return InventoryTransaction::query()
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')->whereNull('rejected_at')
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to));
    }

    public function query(User $user, Request $request): Builder
    {
        [$from, $to] = $this->period();
        $agg = $this->base($from, $to)->groupBy('inventory_item_id')
            ->selectRaw('inventory_item_id,
                SUM(CASE WHEN type = "in" THEN quantity ELSE 0 END) as masuk,
                SUM(CASE WHEN type = "out" THEN quantity ELSE 0 END) as keluar,
                SUM(CASE WHEN type = "damaged" THEN quantity ELSE 0 END) as rusak,
                SUM(CASE WHEN type = "check" THEN quantity ELSE 0 END) as dicek');
        $q = InventoryItem::query()->whereNull('inventory_items.reseller_id')
            ->joinSub($agg, 't', 't.inventory_item_id', '=', 'inventory_items.id')
            ->with('category:id,name')
            ->select('inventory_items.*', 't.masuk', 't.keluar', 't.rusak', 't.dicek')
            ->orderByDesc('t.masuk')->orderBy('inventory_items.name');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('inventory_items.name', 'like', "%{$s}%")->orWhere('inventory_items.code', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'code']; }
    /** Urutan query (masuk terbanyak) — kolom agregat tidak boleh di-qualify engine. */
    public function defaultSort(): array { return []; }
    public function sortable(): array { return []; }

    public function filters(): array
    {
        $years = [];
        foreach (range((int) date('Y'), (int) date('Y') - 5) as $y) $years[$y] = (string) $y;
        return [
            self::readFilter(Field::make('period', 'Periode')->type('select')->default('month')
                ->options(['date' => 'Per tanggal', 'month' => 'Per bulan', 'year' => 'Per tahun', 'range' => 'Rentang tanggal'])),
            self::readFilter(Field::make('month', 'Bulan')->type('select')->options(fn () => self::monthOptions())->default(now()->format('Y-m'))),
            self::readFilter(Field::make('date', 'Tanggal')->type('date')),
            self::readFilter(Field::make('year', 'Tahun')->type('select')->options($years)),
            self::readFilter(Field::make('date_from', 'Dari Tanggal')->type('date')),
            self::readFilter(Field::make('date_to', 'Sampai Tanggal')->type('date')),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->code, $model->category?->name])->filter()->implode(' · '),
            'badge'    => ['label' => 'Masuk ' . self::num($model->masuk), 'tone' => 'success'],
            'meta'     => 'Keluar ' . self::num($model->keluar) . ' · Rusak ' . self::num($model->rusak) . ' · Dicek ' . self::num($model->dicek),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('category_name', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('masuk', 'Masuk')->type('number'),
            Field::make('keluar', 'Keluar')->type('number'),
            Field::make('rusak', 'Rusak')->type('number'),
            Field::make('dicek', 'Perlu Dicek')->type('number'),
            Field::make('stock_current', 'Stok Saat Ini')->type('number'),
        ];
    }

    public function detail(Model $model): array
    {
        [$from, $to, $label] = $this->period();
        $sum = $this->base($from, $to)->selectRaw('type, SUM(quantity) as qty')->groupBy('type')->pluck('qty', 'type');
        return parent::detail($model) + ['sections' => [
            ['title' => 'Rekap ' . $label, 'fields' => [
                self::line('Barang masuk', (int) ($sum['in'] ?? 0)),
                self::line('Barang keluar', (int) ($sum['out'] ?? 0)),
                self::line('· ke pelanggan', (int) $this->base($from, $to)->where('type', 'out')->where('related_type', Customer::class)->sum('quantity')),
                self::line('· ke teknisi', (int) $this->base($from, $to)->where('type', 'out')->where('related_type', User::class)->sum('quantity')),
                self::line('Rusak', (int) ($sum['damaged'] ?? 0)),
                self::line('Perlu dicek', (int) ($sum['check'] ?? 0)),
            ]],
        ]];
    }
}
