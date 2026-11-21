<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Odc;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Teknisi → Infrastruktur → ODC (odcIndex): daftar ODC (scope reseller); tambah/ubah via request. */
class TkInfraOdcModule extends TkInfraBase
{
    public function key(): string { return 'tk-infra-odc'; }
    public function menuRoutes(): array { return ['teknisi.infra.odc']; }
    public function title(): string { return 'ODC'; }
    public function icon(): string { return 'fa-box-open'; }
    protected function infraType(): string { return 'odc'; }

    public function query(User $user, Request $request): Builder
    {
        $rid = self::resellerIdOf($user);
        return Odc::with(['zone', 'oltDevice'])->withCount('odps')
            ->when($rid !== null, fn ($q) => $q->where('odcs.reseller_id', $rid));
    }

    public function searchable(): array { return ['name', 'address']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'odps_count' => 'Jumlah ODP']; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->oltDevice?->name ? 'OLT ' . $model->oltDevice->name : null, $model->zone?->name])->filter()->implode(' · ') ?: $model->address,
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => (int) $model->odps_count . ' ODP' . ($model->capacity ? ' · kapasitas ' . $model->capacity : ''),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('olt_name', 'OLT')->value(fn ($m) => $m->oltDevice?->name),
            Field::make('zone_name', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('capacity', 'Kapasitas')->type('number'),
            Field::make('odps_count', 'Jumlah ODP')->type('number'),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($m->latitude, $m->longitude)),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('photo_url', 'Foto')->type('image'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }
}
