<?php

namespace App\AppModules\Poles;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Portal\TeknisiBase;
use App\Models\User;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\Poles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal teknisi → Infrastruktur → "Data Tiang" (menu teknisi.poles.index): teknisi menambah tiang dari lapangan
 * (kode, pemilik, GPS, foto) dan memperbarui kondisi tiang (status, GPS, foto, alamat, catatan) lewat route web
 * teknisi.poles.store / teknisi.poles.update (WebProxy — validasi identik dengan web). Tanpa hapus.
 * Tersembunyi saat fitur nonaktif (Poles::enabled) dan untuk teknisi mitra (reseller).
 */
class TkPoleModule extends TeknisiBase
{
    public function key(): string { return 'tk-tiang'; }
    public function title(): string { return 'Data Tiang'; }
    public function icon(): string { return 'fa-tower-broadcast'; }
    public function menuRoutes(): array { return ['teknisi.poles.index']; }

    public function canView(User $user): bool
    {
        if (!Poles::enabled() || !parent::canView($user)) return false;
        return !(method_exists($user, 'isTeknisiMitra') && $user->isTeknisiMitra());
    }

    public function query(User $user, Request $request): Builder
    {
        return Pole::query()->with('zone:id,name');
    }

    public function defaultSort(): array { return ['updated_at', 'desc']; }
    public function sortable(): array { return ['updated_at' => 'Terakhir diperbarui', 'code' => 'Kode']; }
    public function searchable(): array { return ['code', 'address']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Poles::POLE_STATUSES)
                ->apply(fn ($q, $v) => $q->where('poles.status', (string) $v)),
            Field::make('gps', 'GPS')->type('select')->options(['none' => 'Belum ada GPS'])
                ->apply(fn ($q, $v) => $v === 'none' ? $q->where(fn ($w) => $w->whereNull('poles.latitude')->orWhereNull('poles.longitude')) : null),
        ];
    }

    public function row(Model $m): array
    {
        /** @var Pole $m */
        return [
            'id'       => $m->id,
            'title'    => $m->code,
            'subtitle' => $m->ownerLabel() . ($m->address ? ' · ' . $m->address : ''),
            'badge'    => ['label' => $m->statusLabel(), 'tone' => $m->statusTone()],
            'meta'     => ($m->zone?->name ? $m->zone->name . ' · ' : '') . ($m->hasLocation() ? 'GPS ✓' : 'Belum GPS'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode Tiang'),
            Field::make('owner', 'Pemilik')->value(fn ($m) => $m->ownerLabel() . ($m->owner_name ? ' · ' . $m->owner_name : '')),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
            Field::make('address', 'Alamat'),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => $m->latLng()),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('has_photo', 'Foto')->value(fn ($m) => $m->photo ? 'Ada (unduh lewat aksi Foto)' : null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('updated_at', 'Terakhir Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan features/poles/teknisi/index.blade.php (tambah) & edit.blade.php (perbarui). */
    public function formFields(): array
    {
        return [
            Field::make('code', 'Kode Tiang')->required()->max(60)->on('create'),
            Field::make('owner_type', 'Pemilik')->type('select')->options(Poles::OWNER_TYPES)->required()->default('pln')->on('create'),
            Field::make('owner_name', 'Nama Pemilik / Unit')->max(150)->on('create'),
            Field::make('zone_id', 'Zona')->type('select')->options(fn () => Poles::zoneOptions())->on('create'),
            Field::make('status', 'Status')->type('select')->options(Poles::POLE_STATUSES)->required()->default('active'),
            Field::make('location', 'Titik Lokasi')->type('location')->value(fn ($m) => $m->latLng())->help('Ambil dari GPS di lokasi tiang'),
            Field::make('address', 'Alamat')->max(255),
            Field::make('notes', 'Catatan')->type('textarea')->max(2000),
            Field::make('photo', 'Foto')->type('image')->help('Opsional, maks 5 MB')->value(fn () => null),
        ];
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = parent::toWebInput($data, $mode, $model);
        unset($input['location']);
        if (array_key_exists('location', $data)) {
            [$input['latitude'], $input['longitude']] = self::parseLocation($data['location']);
        }
        return $input;
    }

    public function routes(): array
    {
        return ['store' => 'teknisi.poles.store', 'update' => 'teknisi.poles.update', 'show' => 'teknisi.poles.edit'];
    }

    public function actions(): array
    {
        return [
            Action::make('foto', 'Foto Tiang')->route('teknisi.poles.photo')->method('GET')->download()->icon('fa-image')->tone('neutral')
                ->visible(fn ($m) => $m && $m->photo),
        ];
    }
}
