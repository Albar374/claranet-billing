<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\Addon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Paket → Addons (KemitraanPaketController::addonIndex). Daftar addon milik reseller
 * (hanya lihat — addon dikelola reseller dari portalnya), filter reseller.
 */
class ResellerAddonModule extends KemitraanModule
{
    public function key(): string { return 'kemitraan-addons'; }
    public function menuRoutes(): array { return ['kemitraan.paket.addon.index']; }
    public function title(): string { return 'Addons Reseller'; }
    public function icon(): string { return 'fa-puzzle-piece'; }

    public function query(User $user, Request $request): Builder
    {
        return Addon::with('reseller')->whereNotNull('reseller_id')
            ->orderBy('reseller_id')->orderBy('sort_order')->orderBy('name');
    }

    public function searchable(): array { return ['name', 'description']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'price' => 'Harga']; }

    public function filters(): array
    {
        return [$this->resellerFilter(), $this->statusFilter()];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => Field::formatMoney($m->price) . ($m->description ? ' · ' . $m->description : ''),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => $m->reseller?->name,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Addon'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('price', 'Harga')->money(),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Addon'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('price', 'Harga')->money(),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('sort_order', 'Urutan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }
}
