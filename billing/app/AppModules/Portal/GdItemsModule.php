<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Stok Barang (items / item-form / itemDetail / adjustStock): barang gudang admin, cari
 * nama/kode/lokasi, filter lokasi. CRUD lewat gudang.items.store/update/destroy + aksi sesuaikan stok.
 */
class GdItemsModule extends GudangBase
{
    public function key(): string { return 'gd-items'; }
    public function menuRoutes(): array { return ['gudang.items']; }
    public function title(): string { return 'Stok Barang'; }
    public function icon(): string { return 'fa-boxes-stacked'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryItem::whereNull('inventory_items.reseller_id')->with('category');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")->orWhere('location', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'code', 'location']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'code' => 'Kode', 'stock_current' => 'Stok', 'created_at' => 'Terbaru']; }

    public function filters(): array
    {
        return [
            Field::make('location', 'Lokasi')->type('select')
                ->options(fn () => InventoryItem::whereNull('reseller_id')->whereNotNull('location')->distinct()->orderBy('location')->pluck('location', 'location')->all()),
            Field::make('category', 'Kategori')->type('select')->options(self::categoryOptions())
                ->apply(fn ($q, $v) => $q->where('inventory_category_id', $v)),
        ];
    }

    public function row(Model $model): array
    {
        $low = $model->stock_current <= $model->stock_minimum;
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->code, $model->category?->name, $model->location])->filter()->implode(' · '),
            'badge'    => !$model->is_active ? ['label' => 'Nonaktif', 'tone' => 'neutral']
                : ($low ? ['label' => 'Stok Rendah', 'tone' => 'warning'] : ['label' => 'Aktif', 'tone' => 'success']),
            'meta'     => 'Stok ' . self::num($model->stock_current) . ' ' . $model->unit . ' · ' . Field::formatMoney($model->sell_price),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Barang'),
            Field::make('category_name', 'Kategori')->value(fn ($m) => $m->category?->name),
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
        $trx = $model->transactions()->with('creator:id,name')->latest()->limit(15)->get();
        $sections = [['title' => 'Riwayat Transaksi Terbaru', 'fields' => $trx->map(fn ($t) => self::line(
            $t->reference_number . ' · ' . (self::TRX_TYPES[$t->type] ?? $t->type),
            $t->quantity,
            $t->quantity . ' (' . $t->stock_before . ' → ' . $t->stock_after . ')' . ($t->reason ? ' · ' . $t->reason : '') . ' · ' . Field::formatDate($t->created_at)
        ))->values()->all()]];
        if (strtoupper($model->category?->name ?? '') === 'ONT') {
            $sns = $model->gudangAvailableSns();
            $sections[] = ['title' => 'SN Tersedia di Gudang (' . count($sns) . ')', 'fields' => [self::line('SN', implode(', ', $sns))]];
        }
        return parent::detail($model) + ['sections' => $sections];
    }

    /** Nama input = gudang/item-form.blade.php. Stok awal & SN hanya saat tambah. */
    public function formFields(): array
    {
        return [
            Field::make('code', 'Kode Barang')->required()->max(50),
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
            Field::make('location', 'Lokasi / Gudang')->max(100),
            Field::make('sn', 'Serial Number')->type('textarea')->on('create')->max(2000)->help('Pisahkan dengan koma (wajib untuk ONT)'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function formFieldsFor(string $mode): array
    {
        $fields = parent::formFieldsFor($mode);
        if ($mode === 'create') {
            foreach ($fields as $i => $f) {
                if ($f->key() === 'code') $fields[$i] = (clone $f)->default(InventoryItem::generateCode());
            }
        }
        return $fields;
    }

    public function routes(): array
    {
        return ['store' => 'gudang.items.store', 'update' => 'gudang.items.update', 'destroy' => 'gudang.items.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('adjust', 'Sesuaikan Stok')->route('gudang.items.adjust')->icon('fa-sliders')
                ->fields([
                    Field::make('type', 'Jenis')->type('select')->required()->default('in')
                        ->options(['in' => 'Masuk (tambah stok)', 'out' => 'Keluar (kurangi stok)', 'adjustment' => 'Penyesuaian (set ke nilai)']),
                    Field::make('quantity', 'Jumlah')->type('number')->required()->min(1),
                    Field::make('unit_price', 'Harga Satuan')->money()->min(0),
                    Field::make('reason', 'Alasan')->max(200),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                    Field::make('sn', 'Serial Number')->type('textarea')->max(2000)->help('Pisahkan dengan koma (barang ONT)'),
                ]),
        ];
    }
}
