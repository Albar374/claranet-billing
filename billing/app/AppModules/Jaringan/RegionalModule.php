<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\Models\Regional;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Mikrotik → Regional Paket (RegionalController). CRUD regional; hapus melepas paket & pelanggan
 * dari regional (dilakukan web).
 */
class RegionalModule extends JaringanModule
{
    public function key(): string { return 'package-regionals'; }
    public function menuRoutes(): array { return ['regionals.index']; }
    public function title(): string { return 'Regional Paket'; }
    public function icon(): string { return 'fa-map'; }

    /** Sama dengan RegionalController::index (jumlah paket & pelanggan, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return Regional::withCount(['packages', 'customers']);
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'packages_count' => 'Jumlah paket', 'customers_count' => 'Jumlah pelanggan']; }
    public function searchable(): array { return ['name', 'code', 'description']; }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->code ? 'Kode ' . $model->code : ($model->description ?: null),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (int) $model->packages_count . ' paket · ' . number_format((int) $model->customers_count, 0, ',', '.') . ' pelanggan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('code', 'Kode'),
            Field::make('packages_count', 'Paket')->type('number'),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Regional'),
            Field::make('code', 'Kode'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('packages_count', 'Jumlah Paket')->type('number'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan modal regional web (name, code, description, is_active). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Regional')->required()->max(150),
            Field::make('code', 'Kode')->max(50),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'regionals.store',
            'update'  => 'regionals.update',
            'destroy' => 'regionals.destroy',
        ];
    }
}
