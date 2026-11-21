<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Http\Controllers\InventoryController;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Inventaris → Laporan Barang (InventoryController::report): nilai aset per barang
 * (stok × harga modal/jual). Query = InventoryController::assetReportQuery. Hanya baca;
 * ringkasan total & rekap kategori tampil di detail tiap barang.
 */
class InventoryReportModule extends OperasionalModule
{
    public function key(): string { return 'inventory-report'; }
    public function menuRoutes(): array { return ['inventory.report']; }
    public function title(): string { return 'Laporan Barang'; }
    public function icon(): string { return 'fa-chart-pie'; }

    public function query(User $user, Request $request): Builder
    {
        return InventoryController::assetReportQuery([])
            ->select('inventory_items.*')
            ->selectRaw('inventory_items.stock_current * inventory_items.cost_price as cost_value')
            ->selectRaw('inventory_items.stock_current * inventory_items.sell_price as sell_value');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'stock_current' => 'Stok', 'cost_price' => 'Harga modal', 'sell_price' => 'Harga jual']; }
    public function searchable(): array { return ['name', 'code']; }

    public function filters(): array
    {
        return [
            Field::make('category', 'Kategori')->type('select')->options(InventoryItemModule::categoryOptions())
                ->apply(fn ($q, $v) => $q->where('inventory_category_id', $v)),
            Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', $v === 'active')),
            Field::make('stock', 'Kondisi Stok')->type('select')->options(['in' => 'Ada Stok', 'low' => 'Stok Menipis', 'out' => 'Habis'])
                ->apply(fn ($q, $v) => match ($v) {
                    'low' => $q->lowStock(),
                    'out' => $q->where('stock_current', '<=', 0),
                    'in'  => $q->where('stock_current', '>', 0),
                    default => null,
                }),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->code . ' · ' . ($model->category?->name ?? 'Tanpa kategori'),
            'badge'    => $model->stock_current <= 0 ? ['label' => 'Habis', 'tone' => 'danger']
                : ($model->stock_current <= $model->stock_minimum ? ['label' => 'Menipis', 'tone' => 'warning'] : ['label' => 'Ada Stok', 'tone' => 'success']),
            'meta'     => 'Stok ' . self::num($model->stock_current) . ' · modal ' . self::rupiah($model->cost_value) . ' · jual ' . self::rupiah($model->sell_value),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('stock_current', 'Stok')->type('number'),
            Field::make('cost_value', 'Nilai Modal')->money(),
            Field::make('sell_value', 'Nilai Jual')->money(),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('unit', 'Satuan'),
            Field::make('stock_current', 'Stok')->type('number'),
            Field::make('stock_minimum', 'Stok Minimum')->type('number'),
            Field::make('cost_price', 'Harga Modal')->money(),
            Field::make('sell_price', 'Harga Jual')->money(),
            Field::make('cost_value', 'Nilai Modal (stok × modal)')->money(),
            Field::make('sell_value', 'Nilai Jual (stok × jual)')->money(),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    /** Ringkasan seluruh barang admin (kartu total di report.blade.php). */
    public function detail(Model $model): array
    {
        $base = InventoryController::assetReportQuery([]);
        return parent::detail($model) + ['sections' => [
            ['title' => 'Ringkasan Semua Barang', 'fields' => [
                self::line('Jenis barang', self::num((clone $base)->count())),
                self::line('Total stok', self::num((clone $base)->sum('stock_current'))),
                self::line('Nilai modal', self::rupiah((clone $base)->sum(\DB::raw('stock_current * cost_price')))),
                self::line('Nilai jual', self::rupiah((clone $base)->sum(\DB::raw('stock_current * sell_price')))),
            ]],
        ]];
    }
}
