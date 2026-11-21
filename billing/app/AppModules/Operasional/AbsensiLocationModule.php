<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrOfficeLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Absensi → Lokasi Kantor (AbsensiDataController::locations): geofence kantor (lat/lng + radius). */
class AbsensiLocationModule extends OperasionalModule
{
    public function key(): string { return 'absensi-locations'; }
    public function menuRoutes(): array { return ['absensi.locations.index']; }
    public function title(): string { return 'Lokasi Kantor'; }
    public function icon(): string { return 'fa-location-dot'; }

    public function query(User $user, Request $request): Builder
    {
        return HrOfficeLocation::withCount('employees');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'employees_count' => 'Jumlah karyawan']; }
    public function searchable(): array { return ['name', 'address', 'branch_code']; }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    protected function locationInputs(): array
    {
        return ['location' => ['latitude', 'longitude']];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->branch_code . ($model->address ? ' · ' . $model->address : ''),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => 'Radius ' . self::num($model->radius_meters) . ' m · ' . self::num($model->employees_count) . ' karyawan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('branch_code', 'Kode Cabang'),
            Field::make('radius_meters', 'Radius (m)')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Lokasi'),
            Field::make('branch_code', 'Kode Cabang'),
            Field::make('address', 'Alamat')->type('textarea'),
            $this->locationField(),
            Field::make('radius_meters', 'Radius (meter)')->type('number'),
            Field::make('employees_count', 'Jumlah Karyawan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    /** Input web: name, address, latitude, longitude, radius_meters, branch_code, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Lokasi')->required()->max(191),
            Field::make('branch_code', 'Kode Cabang')->required()->max(50),
            Field::make('address', 'Alamat')->type('textarea')->max(500),
            $this->locationField()->required(),
            Field::make('radius_meters', 'Radius (meter)')->type('number')->required()->min(10)->max(100000)->default(100),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'absensi.locations.store',
            'update'  => 'absensi.locations.update',
            'destroy' => 'absensi.locations.destroy',
        ];
    }
}
