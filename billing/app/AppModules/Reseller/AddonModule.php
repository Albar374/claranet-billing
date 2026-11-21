<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\Addon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Paket → Addons (ResellerPaketController::addonIndex dkk).
 * Addon milik reseller, diubah langsung (tanpa approval admin).
 */
class AddonModule extends ResellerModule
{
    public function key(): string { return 'reseller-addons'; }
    public function menuRoutes(): array { return ['reseller.paket.addon.index']; }
    public function title(): string { return 'Addons'; }
    public function icon(): string { return 'fa-puzzle-piece'; }

    public function query(User $user, Request $request): Builder
    {
        return Addon::where('reseller_id', $this->rid($user))->orderBy('sort_order')->orderBy('name');
    }

    public function searchable(): array { return ['name', 'description']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => Field::formatMoney($m->price) . ($m->description ? ' · ' . $m->description : ''),
            'badge'    => self::activeBadge((bool) $m->is_active),
        ];
    }

    public function listFields(): array
    {
        return [Field::make('name', 'Nama'), Field::make('price', 'Harga')->money(), Field::make('is_active', 'Aktif')->type('toggle')];
    }

    public function detailFields(): array
    {
        return array_merge($this->formFields(), [Field::make('created_at', 'Dibuat')->type('datetime')]);
    }

    /** Modal addons (addonRules). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Addon')->required()->max(255),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('price', 'Harga')->money()->required()->min(0),
            Field::make('sort_order', 'Urutan')->type('number')->min(0)->default(0),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.paket.addon.store', 'update' => 'reseller.paket.addon.update', 'destroy' => 'reseller.paket.addon.destroy'];
    }
}
