<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Gudang → Kategori Barang (categories + store/update/destroy): kategori gudang admin + jumlah barang. */
class GdCategoriesModule extends GudangBase
{
    public function key(): string { return 'gd-categories'; }
    public function menuRoutes(): array { return ['gudang.categories']; }
    public function title(): string { return 'Kategori Barang'; }
    public function icon(): string { return 'fa-tags'; }

    public function query(User $user, Request $request): Builder
    {
        return InventoryCategory::whereNull('inventory_categories.reseller_id')
            ->withCount(['items' => fn ($i) => $i->whereNull('reseller_id')]);
    }

    public function searchable(): array { return ['name', 'description']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'items_count' => 'Jumlah barang']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
            ->apply(fn ($q, $v) => $q->where('inventory_categories.is_active', $v === 'active'))];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->description,
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => self::num($model->items_count) . ' barang',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('items_count', 'Jumlah Barang')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Kategori')->required()->max(100),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'gudang.categories.store', 'update' => 'gudang.categories.update', 'destroy' => 'gudang.categories.destroy'];
    }
}
