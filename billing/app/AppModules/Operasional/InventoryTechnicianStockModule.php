<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Inventaris → Stok Teknisi (InventoryController::technicianStock): barang yang dipegang teknisi. Hanya baca. */
class InventoryTechnicianStockModule extends OperasionalModule
{
    public function key(): string { return 'inventory-teknisi-stock'; }
    public function menuRoutes(): array { return ['inventory.teknisi-stock']; }
    public function title(): string { return 'Stok Teknisi'; }
    public function icon(): string { return 'fa-user-gear'; }

    public function query(User $user, Request $request): Builder
    {
        return UserItemHolding::with(['item.category:id,name', 'user:id,name,phone'])->where('qty', '>', 0);
    }

    public function defaultSort(): array { return ['updated_at', 'desc']; }
    public function sortable(): array { return ['updated_at' => 'Terakhir berubah', 'qty' => 'Qty']; }
    public function searchable(): array { return ['user.name', 'item.name', 'item.code']; }

    public function filters(): array
    {
        return [
            Field::make('user_id', 'Teknisi')->type('select')
                ->options(fn () => User::whereIn('id', UserItemHolding::where('qty', '>', 0)->distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->user?->name ?? '—',
            'subtitle' => ($model->item?->name ?? '—') . ' (' . ($model->item?->code ?? '-') . ')',
            'badge'    => ['label' => self::num($model->qty) . ' ' . ($model->item?->unit ?? ''), 'tone' => 'info'],
            'meta'     => $model->item?->category?->name,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('user', 'Teknisi')->value(fn ($m) => $m->user?->name),
            Field::make('item', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('qty', 'Qty Dipegang')->type('number'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('user', 'Teknisi')->value(fn ($m) => $m->user?->name),
            Field::make('phone', 'No. HP')->type('phone')->value(fn ($m) => $m->user?->phone),
            Field::make('item', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('qty', 'Qty Dipegang')->type('number'),
            Field::make('sns', 'SN Dipegang')->value(function ($m) {
                try {
                    return $m->item ? (implode(', ', $m->item->technicianHeldSns((int) $m->user_id)) ?: null) : null;
                } catch (\Throwable) {
                    return null;
                }
            }),
            Field::make('updated_at', 'Terakhir Berubah')->type('datetime'),
        ];
    }
}
