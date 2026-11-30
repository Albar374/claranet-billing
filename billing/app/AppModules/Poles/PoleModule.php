<?php

namespace App\AppModules\Poles;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Jaringan\JaringanModule;
use App\Models\User;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\Poles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sewa Tiang & Izin → "Data Tiang" (menu web poles.index, admin). CRUD tiang + titik GPS + foto lewat route web
 * poles.poles.store / update / destroy (WebProxy; validasi & izin poles.index.edit identik dengan web).
 * Foto di disk private → aksi unduh lewat poles.files.show. Tersembunyi saat fitur nonaktif (Poles::enabled).
 */
class PoleModule extends JaringanModule
{
    public function key(): string { return 'tiang'; }
    public function title(): string { return 'Data Tiang'; }
    public function icon(): string { return 'fa-tower-broadcast'; }
    public function menuRoutes(): array { return ['poles.index']; }
    public function permission(): string { return Poles::PERMISSION; }
    protected function locationInputs(): array { return ['location' => ['latitude', 'longitude']]; }

    public function canView(User $user): bool
    {
        return Poles::enabled() && parent::canView($user);
    }

    public function query(User $user, Request $request): Builder
    {
        return Pole::query()->with('zone:id,name');
    }

    public function defaultSort(): array { return ['code', 'asc']; }
    public function sortable(): array { return ['code' => 'Kode', 'updated_at' => 'Terakhir diperbarui']; }
    public function searchable(): array { return ['code', 'address', 'owner_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Poles::POLE_STATUSES)
                ->apply(fn ($q, $v) => $q->where('poles.status', (string) $v)),
            Field::make('owner_type', 'Pemilik')->type('select')->options(Poles::OWNER_TYPES)
                ->apply(fn ($q, $v) => $q->where('poles.owner_type', (string) $v)),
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

    public function listFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('owner', 'Pemilik')->value(fn ($m) => $m->ownerLabel()),
            Field::make('address', 'Alamat'),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode Tiang'),
            Field::make('owner', 'Pemilik')->value(fn ($m) => $m->ownerLabel() . ($m->owner_name ? ' · ' . $m->owner_name : '')),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
            Field::make('address', 'Alamat'),
            $this->locationField(),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('has_photo', 'Foto')->value(fn ($m) => $m->photo ? 'Ada (unduh lewat aksi Foto)' : null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('updated_at', 'Terakhir Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan features/poles/admin/pole-form.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('code', 'Kode Tiang')->required()->max(60),
            Field::make('owner_type', 'Pemilik')->type('select')->options(Poles::OWNER_TYPES)->required()->default('pln'),
            Field::make('owner_name', 'Nama Pemilik / Unit')->max(150),
            Field::make('status', 'Status')->type('select')->options(Poles::POLE_STATUSES)->required()->default('active'),
            Field::make('address', 'Alamat')->max(255),
            $this->locationField(),
            Field::make('zone_id', 'Zona')->type('select')->options(fn () => Poles::zoneOptions()),
            Field::make('notes', 'Catatan')->type('textarea')->max(2000),
            Field::make('photo', 'Foto')->type('image')->help('Maks 5 MB')->value(fn () => null),
            Field::make('remove_photo', 'Hapus foto lama')->type('toggle')->default(false)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'poles.poles.store', 'update' => 'poles.poles.update', 'destroy' => 'poles.poles.destroy', 'show' => 'poles.poles.show'];
    }

    public function actions(): array
    {
        return [
            Action::make('foto', 'Foto Tiang')->route('poles.files.show')->method('GET')->download()->icon('fa-image')->tone('neutral')
                ->params(fn ($m) => ['kind' => 'tiang', 'id' => $m?->id])
                ->visible(fn ($m) => $m && $m->photo),
        ];
    }
}
