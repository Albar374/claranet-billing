<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Teknisi → Infrastruktur → ODP (odpIndex): cari nama/alamat, filter status & ODC; tambah/ubah via request. */
class TkInfraOdpModule extends TkInfraBase
{
    public function key(): string { return 'tk-infra-odp'; }
    public function menuRoutes(): array { return ['teknisi.infra.odp']; }
    public function title(): string { return 'ODP'; }
    public function icon(): string { return 'fa-code-branch'; }
    protected function infraType(): string { return 'odp'; }

    public function query(User $user, Request $request): Builder
    {
        $rid = self::resellerIdOf($user);
        return Odp::when($rid !== null, fn ($q) => $q->where('odps.reseller_id', $rid))
            ->with(['odc', 'zone'])->withCount('customers');
    }

    public function searchable(): array { return ['name', 'address']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('odps.is_active', $v === 'aktif')),
            Field::make('odc', 'ODC')->type('select')->options($this->scopedOptions(Odc::class))
                ->apply(fn ($q, $v) => $q->where('odps.odc_id', $v)),
        ];
    }

    public function row(Model $model): array
    {
        $used = (int) $model->customers_count;
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->odc?->name ? 'ODC ' . $model->odc->name : null, $model->zone?->name])->filter()->implode(' · ') ?: $model->address,
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => 'Terpakai ' . $used . ($model->capacity ? '/' . $model->capacity : '') . ' port',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('odc_name', 'ODC')->value(fn ($m) => $m->odc?->name),
            Field::make('zone_name', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('capacity', 'Kapasitas')->type('number'),
            Field::make('customers_count', 'Pelanggan Terhubung')->type('number'),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($m->latitude, $m->longitude)),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('photo_url', 'Foto')->type('image'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }
}
