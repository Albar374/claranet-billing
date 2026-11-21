<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Gudang → Daftar Barang (ResellerGudangController::barangIndex/barangDetail dkk).
 * Barang milik reseller, cari nama/kode, filter kategori; detail = stok dipegang teknisi + mutasi terakhir.
 * Aksi "Sesuaikan Stok" (barang.adjust): masuk/keluar/penyesuaian/rusak.
 */
class GudangItemModule extends ResellerModule
{
    public const ADJUST_TYPES = ['in' => 'Stok Masuk', 'out' => 'Stok Keluar', 'adjustment' => 'Penyesuaian (set jumlah)', 'damaged' => 'Rusak'];

    public function key(): string { return 'reseller-gudang-items'; }
    public function menuRoutes(): array { return ['reseller.gudang.barang']; }
    public function title(): string { return 'Daftar Barang'; }
    public function icon(): string { return 'fa-boxes-stacked'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryItem::where('reseller_id', $this->rid($user))->with('category');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        return $q->orderBy('name');
    }

    public function searchable(): array { return ['name', 'code']; }

    private function categoryOptions(): \Closure
    {
        return fn () => InventoryCategory::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('inventory_category_id', 'Kategori')->type('select')->options($this->categoryOptions()),
            Field::make('stock', 'Stok')->type('select')->options(['low' => 'Stok menipis'])
                ->apply(fn ($q, $v) => $v === 'low' ? $q->lowStock() : null),
        ];
    }

    public function row(Model $m): array
    {
        $low = (int) $m->stock_current <= (int) $m->stock_minimum;
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->code, $m->category?->name, $m->location])->filter()->implode(' · '),
            'badge'    => !$m->is_active ? ['label' => 'Nonaktif', 'tone' => 'neutral'] : ($low ? ['label' => 'Menipis', 'tone' => 'warning'] : ['label' => 'Aktif', 'tone' => 'success']),
            'meta'     => 'Stok ' . (int) $m->stock_current . ' ' . ($m->unit ?: 'pcs') . ' · min ' . (int) $m->stock_minimum,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama'),
            Field::make('stock_current', 'Stok')->type('number'),
            Field::make('sell_price', 'Harga Jual')->money(),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama'),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('unit', 'Satuan'),
            Field::make('stock_current', 'Stok Saat Ini')->type('number'),
            Field::make('stock_minimum', 'Stok Minimum')->type('number'),
            Field::make('cost_price', 'Harga Beli')->money(),
            Field::make('sell_price', 'Harga Jual')->money(),
            Field::make('location', 'Lokasi'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detail(Model $m): array
    {
        $holdings = UserItemHolding::with('user')->where('inventory_item_id', $m->id)->where('qty', '>', 0)->get()
            ->map(fn ($h) => self::line($h->user?->name ?? '-', (int) $h->qty, (int) $h->qty . ' ' . ($m->unit ?: 'pcs')))->all();
        $moves = InventoryTransaction::with('creator')->where('inventory_item_id', $m->id)->latest()->limit(15)->get()
            ->map(fn ($t) => self::line(
                Field::formatDate($t->created_at) . ' · ' . (GudangHistoryModule::TYPES[$t->type] ?? $t->type) . ($t->reason ? ' — ' . $t->reason : ''),
                (int) $t->quantity,
                (in_array($t->type, ['in'], true) ? '+' : ($t->type === 'adjustment' ? '±' : '-')) . (int) $t->quantity . ' (' . (int) $t->stock_before . '→' . (int) $t->stock_after . ')'
            ))->all();

        $sections = [];
        if ($holdings) $sections[] = ['title' => 'Dipegang Teknisi', 'fields' => $holdings];
        $sections[] = ['title' => 'Mutasi Terakhir', 'fields' => $moves ?: [self::line('Belum ada mutasi', null)]];

        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => $sections];
    }

    /** Modal barang: stok awal hanya saat tambah; is_active hanya saat ubah. */
    public function formFields(): array
    {
        return [
            Field::make('inventory_category_id', 'Kategori')->type('select')->options($this->categoryOptions()),
            Field::make('name', 'Nama Barang')->required()->max(150),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('unit', 'Satuan')->max(20)->placeholder('pcs'),
            Field::make('cost_price', 'Harga Beli')->money()->min(0),
            Field::make('sell_price', 'Harga Jual')->money()->min(0),
            Field::make('stock_current', 'Stok Awal')->type('number')->required()->min(0)->default(0)->on('create'),
            Field::make('stock_minimum', 'Stok Minimum')->type('number')->required()->min(0)->default(0),
            Field::make('location', 'Lokasi')->max(100),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.gudang.barang.store', 'update' => 'reseller.gudang.barang.update', 'destroy' => 'reseller.gudang.barang.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('adjust', 'Sesuaikan Stok')->route('reseller.gudang.barang.adjust')->icon('fa-sliders')
                ->fields([
                    Field::make('type', 'Jenis')->type('select')->required()->options(self::ADJUST_TYPES)->default('in'),
                    Field::make('quantity', 'Jumlah')->type('number')->required()->min(1)
                        ->help('Penyesuaian: jumlah stok akhir'),
                    Field::make('reason', 'Alasan')->required()->max(255),
                    Field::make('sn', 'Serial Number')->max(100),
                ]),
        ];
    }
}
