<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Inventaris → Kategori Barang (InventoryCategoryController). Hapus web = POST {id}/delete
 * (bukan DELETE), jadi dipetakan sebagai aksi "Hapus".
 */
class InventoryCategoryModule extends OperasionalModule
{
    public function key(): string { return 'inventory-categories'; }
    public function menuRoutes(): array { return ['inventory-categories.index']; }
    public function title(): string { return 'Kategori Barang'; }
    public function icon(): string { return 'fa-tags'; }

    /** Sama dengan InventoryCategoryController::index (semua kategori + jumlah barang). */
    public function query(User $user, Request $request): Builder
    {
        return InventoryCategory::withCount('items');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'items_count' => 'Jumlah barang']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->description ?: null,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => self::num($model->items_count) . ' barang',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('items_count', 'Barang')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Kategori'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('color', 'Warna')->type('color'),
            Field::make('items_count', 'Jumlah Barang')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Nama input = modal tambah/edit di inventory/categories/index.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('color', 'Warna')->type('color')->default('#3B82F6')->help('Format #RRGGBB'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'  => 'inventory-categories.store',
            'update' => 'inventory-categories.update',
        ];
    }

    public function actions(): array
    {
        return [
            $this->bulkToggleAction('inventory-categories.bulk-action', 'Ubah status kategori ini?'),
            Action::make('delete-category', 'Hapus')->route('inventory-categories.destroy')->icon('fa-trash')->tone('danger')
                ->params(fn ($m) => [$m->id])
                ->confirm('Hapus kategori ini?'),
        ];
    }
}
