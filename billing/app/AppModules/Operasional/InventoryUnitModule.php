<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\InventoryUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Inventaris → Satuan Barang (InventoryUnitController): CRUD + aktif/nonaktif via bulk-action. */
class InventoryUnitModule extends OperasionalModule
{
    public function key(): string { return 'inventory-units'; }
    public function menuRoutes(): array { return ['inventory-units.index']; }
    public function title(): string { return 'Satuan Barang'; }
    public function icon(): string { return 'fa-ruler'; }

    public function query(User $user, Request $request): Builder
    {
        return InventoryUnit::query();
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'description']; }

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
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Satuan'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Satuan')->required()->max(50)->placeholder('cth: pcs, meter, roll'),
            Field::make('description', 'Deskripsi')->max(200),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'inventory-units.store',
            'update'  => 'inventory-units.update',
            'destroy' => 'inventory-units.destroy',
        ];
    }

    public function actions(): array
    {
        return [$this->bulkToggleAction('inventory-units.bulk-action', 'Ubah status satuan ini?')];
    }
}
