<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Paket → Zona (KemitraanPaketController::zone*). Zona milik reseller (nama unik per
 * reseller), filter reseller/status. CRUD lewat kemitraan.paket.zona.* (hapus ditolak web bila
 * masih dipakai pelanggan).
 */
class ResellerZoneModule extends KemitraanModule
{
    public function key(): string { return 'kemitraan-zones'; }
    public function menuRoutes(): array { return ['kemitraan.paket.zona.index']; }
    public function title(): string { return 'Zona Reseller'; }
    public function icon(): string { return 'fa-map-location-dot'; }

    public function query(User $user, Request $request): Builder
    {
        $q = Zone::with('reseller')->whereNotNull('reseller_id')->withCount('customers');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")
                ->orWhereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$s}%")));
        }
        return $q->orderBy('reseller_id')->orderBy('name');
    }

    public function searchable(): array { return ['name']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan']; }

    public function filters(): array
    {
        return [$this->resellerFilter(), $this->statusFilter()];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->reseller?->name,
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => number_format((int) $m->customers_count, 0, ',', '.') . ' pelanggan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Zona'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Zona'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal zona di kemitraan/paket/zone-index.blade.php (zoneRules). */
    public function formFields(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->required()->options($this->resellerOptions()),
            Field::make('name', 'Nama Zona')->required()->max(100)->help('Unik per reseller'),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.paket.zona.store',
            'update'  => 'kemitraan.paket.zona.update',
            'destroy' => 'kemitraan.paket.zona.destroy',
        ];
    }
}
