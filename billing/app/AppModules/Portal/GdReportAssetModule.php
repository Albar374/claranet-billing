<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Http\Controllers\InventoryController;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Gudang → Laporan → Nilai Aset (reportAsset → InventoryController::assetReportQuery): stok saat ini
 * × harga modal/jual per barang; filter cari/kategori/status/stok. Total di detail. Hanya baca.
 */
class GdReportAssetModule extends GudangBase
{
    public function key(): string { return 'gd-report-asset'; }
    public function menuRoutes(): array { return ['gudang.reports.asset']; }
    public function title(): string { return 'Nilai Aset'; }
    public function icon(): string { return 'fa-sack-dollar'; }

    private function filtersArr(Request $request): array
    {
        return ['search' => $this->takeSearch($request), 'category' => $this->filterValue($request, 'category'),
            'status' => $this->filterValue($request, 'status'), 'stock' => $this->filterValue($request, 'stock')];
    }

    public function query(User $user, Request $request): Builder
    {
        return InventoryController::assetReportQuery($this->filtersArr($request));
    }

    public function searchable(): array { return ['name', 'code']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'stock_current' => 'Stok']; }

    public function filters(): array
    {
        return [
            self::readFilter(Field::make('category', 'Kategori')->type('select')->options(self::categoryOptions())),
            self::readFilter(Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])),
            self::readFilter(Field::make('stock', 'Stok')->type('select')->options(['low' => 'Stok rendah', 'out' => 'Habis', 'in' => 'Tersedia'])),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->code, $model->category?->name])->filter()->implode(' · '),
            'badge'    => ['label' => Field::formatMoney($model->stock_current * $model->cost_price), 'tone' => 'info'],
            'meta'     => 'Stok ' . self::num($model->stock_current) . ' ' . $model->unit . ' · nilai jual ' . Field::formatMoney($model->stock_current * $model->sell_price),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('category_name', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('stock_current', 'Stok')->type('number'),
            Field::make('cost_price', 'Harga Modal')->money(),
            Field::make('sell_price', 'Harga Jual')->money(),
            Field::make('cost_value', 'Nilai Modal')->money()->value(fn ($m) => $m->stock_current * $m->cost_price),
            Field::make('sell_value', 'Nilai Jual')->money()->value(fn ($m) => $m->stock_current * $m->sell_price),
        ];
    }

    public function detail(Model $model): array
    {
        $base = InventoryController::assetReportQuery(['search' => '', 'category' => $this->filterValue($this->request, 'category'),
            'status' => $this->filterValue($this->request, 'status'), 'stock' => $this->filterValue($this->request, 'stock')]);
        return parent::detail($model) + ['sections' => [
            ['title' => 'Total (sesuai filter)', 'fields' => [
                self::line('Jenis barang', (clone $base)->count()),
                self::line('Total stok', (int) (clone $base)->sum('stock_current')),
                self::money('Total nilai modal', (clone $base)->sum(DB::raw('stock_current * cost_price'))),
                self::money('Total nilai jual', (clone $base)->sum(DB::raw('stock_current * sell_price'))),
            ]],
        ]];
    }
}
