<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Infrastruktur → Zona (ResellerPortalController::infraZona dkk).
 * Zona milik reseller + jumlah pelanggan; tambah/ubah/hapus langsung (tanpa approval).
 */
class ZoneModule extends ResellerModule
{
    public function key(): string { return 'reseller-zones'; }
    public function menuRoutes(): array { return ['reseller.infra.zona']; }
    public function title(): string { return 'Zona'; }
    public function icon(): string { return 'fa-map-marker-alt'; }

    public function query(User $user, Request $request): Builder
    {
        return Zone::withCount('customers')->where('reseller_id', $this->rid($user))->orderBy('name');
    }

    public function searchable(): array { return ['name', 'description']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->description ?: 'Tanpa deskripsi',
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => number_format((int) $m->customers_count, 0, ',', '.') . ' pelanggan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Zona'),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Zona'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal tambah/edit infra-zona: name, description, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Zona')->required()->max(100)->placeholder('cth: Zona Utara'),
            Field::make('description', 'Deskripsi')->type('textarea')->max(255),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.infra.zona.store', 'update' => 'reseller.infra.zona.update', 'destroy' => 'reseller.infra.zona.destroy'];
    }
}
