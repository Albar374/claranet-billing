<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\Odc;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Infrastruktur → ODC (ResellerPortalController::infraOdc dkk).
 * ODC milik reseller (relasi zona reseller), foto opsional; hapus ditolak web bila masih punya ODP.
 */
class OdcModule extends ResellerModule
{
    public function key(): string { return 'reseller-odcs'; }
    public function menuRoutes(): array { return ['reseller.infra.odc']; }
    public function title(): string { return 'ODC'; }
    public function icon(): string { return 'fa-box-open'; }

    public function query(User $user, Request $request): Builder
    {
        return Odc::with('zone')->withCount('odps')->where('reseller_id', $this->rid($user))->orderBy('name');
    }

    public function searchable(): array { return ['name', 'address']; }

    protected function zoneOptions(): \Closure
    {
        return fn () => Zone::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('zone_id', 'Zona')->type('select')->options($this->zoneOptions()),
            self::statusFilter(),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->zone?->name, $m->address])->filter()->implode(' · ') ?: '-',
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => 'Kapasitas ' . (int) $m->capacity . ' · ' . (int) ($m->odps_count ?? 0) . ' ODP',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('capacity', 'Kapasitas')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('latitude', 'Latitude'),
            Field::make('longitude', 'Longitude'),
            Field::make('capacity', 'Kapasitas')->type('number'),
            Field::make('odps_count', 'Jumlah ODP')->type('number'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo_url', 'Foto')->type('image'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal infra-odc: name, address, latitude, longitude, capacity, zone_id, notes, photo (+ is_active saat edit). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('zone_id', 'Zona')->type('select')->options($this->zoneOptions()),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('latitude', 'Latitude')->type('number')->min(-90)->max(90),
            Field::make('longitude', 'Longitude')->type('number')->min(-180)->max(180),
            Field::make('capacity', 'Kapasitas')->type('number')->min(1)->default(8),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo', 'Foto')->type('image')->help('Maks 4 MB'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.infra.odc.store', 'update' => 'reseller.infra.odc.update', 'destroy' => 'reseller.infra.odc.destroy'];
    }
}
