<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Gudang → Kategori (ResellerGudangController::kategoriIndex dkk).
 * Kategori barang milik reseller + jumlah barang; hapus ditolak web bila masih ada barang.
 */
class GudangCategoryModule extends ResellerModule
{
    public function key(): string { return 'reseller-gudang-categories'; }
    public function menuRoutes(): array { return ['reseller.gudang.kategori.index']; }
    public function title(): string { return 'Kategori Barang'; }
    public function icon(): string { return 'fa-tag'; }

    public function query(User $user, Request $request): Builder
    {
        return InventoryCategory::where('reseller_id', $this->rid($user))->withCount('items')->orderBy('name');
    }

    public function searchable(): array { return ['name', 'description']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->description ?: '-',
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => (int) $m->items_count . ' barang',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('color', 'Warna')->type('color'),
            Field::make('items_count', 'Jumlah Barang')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    /** Modal gudang/kategori: name, description, color (+ is_active saat edit). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('description', 'Deskripsi')->type('textarea')->max(255),
            Field::make('color', 'Warna')->type('color')->max(7)->default('#3b82f6'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.gudang.kategori.store', 'update' => 'reseller.gudang.kategori.update', 'destroy' => 'reseller.gudang.kategori.destroy'];
    }
}
