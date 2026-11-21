<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Infrastruktur → ODP (OdpController). CRUD + lokasi + foto, aktif/nonaktif lewat bulk-action web.
 * ODP yang masih punya pelanggan ditolak dihapus (web). Import KML tetap di WebView.
 */
class OdpModule extends JaringanModule
{
    public function key(): string { return 'infra-odps'; }
    public function menuRoutes(): array { return ['odps.index']; }
    public function title(): string { return 'ODP'; }
    public function icon(): string { return 'fa-code-branch'; }

    /** Sama dengan OdpController::index (ODC, zona, jumlah pelanggan; urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return Odp::with(['odc', 'zone'])->withCount('customers');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan', 'updated_at' => 'Terakhir diperbarui']; }
    public function searchable(): array { return ['name', 'address']; }
    protected function locationInputs(): array { return ['location' => ['latitude', 'longitude']]; }

    private function odcOptions(): \Closure
    {
        return fn () => Odc::orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            $this->statusFilter(),
            Field::make('odc_id', 'ODC')->type('select')->options($this->odcOptions()),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => ($model->odc ? 'ODC ' . $model->odc->name : 'Tanpa ODC') . ($model->address ? ' · ' . $model->address : ''),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (int) $model->customers_count . ' / ' . (int) $model->capacity . ' pelanggan',
            'avatar'   => $model->photo_url,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama ODP'),
            Field::make('odc', 'ODC')->value(fn ($m) => $m->odc?->name),
            Field::make('address', 'Alamat'),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('capacity', 'Kapasitas')->type('number'),
            Field::make('is_active', 'Status')->type('toggle'),
            Field::make('updated_at', 'Terakhir Diperbarui')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama ODP'),
            Field::make('odc', 'ODC Induk')->value(fn ($m) => $m->odc?->name),
            Field::make('address', 'Alamat'),
            $this->locationField(),
            Field::make('capacity', 'Kapasitas (port)')->type('number'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo', 'Foto')->type('image')->value(fn ($m) => $m->photo_url),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('updated_at', 'Terakhir Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan odps/_form.blade.php (+ is_active & remove_photo di modal edit). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama ODP')->required()->max(100),
            Field::make('odc_id', 'ODC Induk')->type('select')->options($this->odcOptions()),
            Field::make('address', 'Alamat'),
            $this->locationField(),
            Field::make('capacity', 'Kapasitas (port)')->type('number')->min(1)->default(8),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo', 'Foto')->type('image')->help('Maks 2 MB')->value(fn ($m) => $m->photo_url),
            Field::make('remove_photo', 'Hapus foto lama')->type('toggle')->default(false)->on('edit'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'odps.store', 'update' => 'odps.update', 'destroy' => 'odps.destroy'];
    }

    public function actions(): array
    {
        return [$this->bulkToggleAction('odps.bulk-action', 'Ubah status ODP ini?')];
    }
}
