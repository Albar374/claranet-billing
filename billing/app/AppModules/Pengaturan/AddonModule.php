<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\Addon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Addons (AddonController, /settings/addons). */
class AddonModule extends PengaturanModule
{
    public function key(): string { return 'settings-addons'; }
    public function menuRoutes(): array { return ['addons.index']; }
    public function title(): string { return 'Addons'; }
    public function icon(): string { return 'fa-puzzle-piece'; }

    /** Sama dengan AddonController::index (urut sort_order, nama). */
    public function query(User $user, Request $request): Builder
    {
        return Addon::query()->orderBy('sort_order')->orderBy('name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'price' => 'Harga']; }
    public function searchable(): array { return ['name', 'description']; }
    public function filters(): array { return [$this->statusFilter()]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->description,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => Field::formatMoney($model->price) . ' · urutan ' . (int) $model->sort_order,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Addon'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('price', 'Harga')->money(),
            Field::make('sort_order', 'Urutan')->type('number'),
            Field::make('is_active', 'Aktif (tampil di pilihan)')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan modal web: name, description, price, sort_order, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Addon')->required()->max(255),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('price', 'Harga')->money()->required()->min(0),
            Field::make('sort_order', 'Urutan')->type('number')->min(0)->default(0),
            Field::make('is_active', 'Aktif (tampil di pilihan)')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'addons.store', 'update' => 'addons.update', 'destroy' => 'addons.destroy'];
    }
}
