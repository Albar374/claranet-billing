<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Inventaris → Stok Barang (InventoryController index/create/edit/show + adjust-stock).
 * Hanya barang admin (reseller_id NULL) seperti web.
 */
class InventoryItemModule extends OperasionalModule
{
    public function key(): string { return 'inventory-items'; }
    public function menuRoutes(): array { return ['inventory.index']; }
    public function title(): string { return 'Stok Barang'; }
    public function icon(): string { return 'fa-boxes-stacked'; }

    /** Sama dengan InventoryController::index — barang admin + kategori. */
    public function query(User $user, Request $request): Builder
    {
        return InventoryItem::whereNull('inventory_items.reseller_id')->with('category');
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array
    {
        return ['created_at' => 'Terbaru', 'code' => 'Kode', 'name' => 'Nama', 'stock_current' => 'Stok', 'sell_price' => 'Harga Jual'];
    }
    public function searchable(): array { return ['name', 'code']; }

    public static function categoryOptions(): \Closure
    {
        return fn () => InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('category', 'Kategori')->type('select')->options(self::categoryOptions())
                ->apply(fn ($q, $v) => $q->where('inventory_category_id', $v)),
            Field::make('low_stock', 'Stok Rendah')->type('toggle')
                ->apply(fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? $q->lowStock() : null),
            $this->statusFilter('is_active'),
        ];
    }

    public function row(Model $model): array
    {
        $low = $model->stock_current <= $model->stock_minimum;
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->code . ' · ' . ($model->category?->name ?? 'Tanpa kategori'),
            'badge'    => !$model->is_active ? ['label' => 'Nonaktif', 'tone' => 'neutral']
                : ($low ? ['label' => 'Stok Rendah', 'tone' => 'warning'] : ['label' => 'Aktif', 'tone' => 'success']),
            'meta'     => 'Stok ' . self::num($model->stock_current) . ' ' . $model->unit . ' · ' . self::rupiah($model->sell_price),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('unit', 'Satuan'),
            Field::make('stock_current', 'Stok')->type('number'),
            Field::make('sell_price', 'Harga Jual')->money(),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('unit', 'Satuan'),
            Field::make('stock_current', 'Stok Saat Ini')->type('number'),
            Field::make('stock_minimum', 'Stok Minimum')->type('number'),
            Field::make('cost_price', 'Harga Modal')->money(),
            Field::make('sell_price', 'Harga Jual')->money(),
            Field::make('location', 'Lokasi / Gudang'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $trx = $model->transactions()->with('creator:id,name')->latest()->limit(10)->get();
        return parent::detail($model) + ['sections' => [
            ['title' => 'Riwayat Transaksi Terbaru', 'fields' => $trx->map(fn ($t) => self::line(
                $t->reference_number . ' · ' . (InventoryTransactionBase::TYPES[$t->type] ?? $t->type),
                $t->quantity . ' (' . $t->stock_before . ' → ' . $t->stock_after . ')'
                    . ($t->reason ? ' · ' . $t->reason : '') . ' · ' . Field::formatDate($t->created_at)
            ))->values()->all()],
        ]];
    }

    /** Nama input = inventory/create.blade.php & edit.blade.php. Stok awal & SN hanya saat tambah. */
    public function formFields(): array
    {
        return [
            Field::make('code', 'Kode Barang')->required()->max(50)->help('Kode unik barang'),
            Field::make('name', 'Nama Barang')->required()->max(200),
            Field::make('inventory_category_id', 'Kategori')->type('select')->options(self::categoryOptions())
                ->help('Kategori ONT wajib disertai SN sebanyak stok awal'),
            Field::make('unit', 'Satuan')->type('select')->required()->default('pcs')
                ->options(fn () => InventoryUnit::active()->orderBy('name')->pluck('name', 'name')->all()),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('cost_price', 'Harga Modal')->money()->min(0)->default(0),
            Field::make('sell_price', 'Harga Jual')->money()->min(0)->default(0),
            Field::make('stock_current', 'Stok Awal')->type('number')->required()->min(0)->default(0)->on('create'),
            Field::make('stock_minimum', 'Stok Minimum')->type('number')->required()->min(0)->default(0),
            Field::make('location', 'Lokasi / Gudang')->max(100)->help('Kosongkan = gudang utama'),
            Field::make('sn', 'Serial Number')->type('textarea')->on('create')->max(2000)
                ->help('Pisahkan dengan koma (wajib untuk barang ONT)'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function formFieldsFor(string $mode): array
    {
        $fields = parent::formFieldsFor($mode);
        if ($mode === 'create') {
            // Kode otomatis seperti InventoryController::create ($nextCode).
            foreach ($fields as $i => $f) {
                if ($f->key() === 'code') $fields[$i] = (clone $f)->default(InventoryItem::generateCode());
            }
        }
        return $fields;
    }

    public function routes(): array
    {
        return [
            'store'   => 'inventory.store',
            'update'  => 'inventory.update',
            'destroy' => 'inventory.destroy',
            'show'    => 'inventory.show',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('adjust-stock', 'Sesuaikan Stok')->route('inventory.adjust-stock')->icon('fa-sliders')
                ->fields([
                    Field::make('type', 'Jenis')->type('select')->required()->default('in')
                        ->options(['in' => 'Masuk (tambah stok)', 'out' => 'Keluar (kurangi stok)', 'adjustment' => 'Sesuaian (set ke nilai tertentu)']),
                    Field::make('quantity', 'Jumlah')->type('number')->required()->min(1),
                    Field::make('unit_price', 'Harga Satuan')->money()->min(0),
                    Field::make('reason', 'Alasan')->max(200),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                    Field::make('sn', 'Serial Number')->type('textarea')->max(2000)->help('Pisahkan dengan koma (barang ONT)'),
                ]),
        ];
    }
}
