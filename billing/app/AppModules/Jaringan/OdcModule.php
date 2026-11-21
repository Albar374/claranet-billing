<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\Models\Odc;
use App\Models\OltDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Infrastruktur → ODC (OdcController). CRUD + lokasi + foto, aktif/nonaktif lewat bulk-action web.
 * ODC yang masih punya ODP ditolak dihapus (web). Import KML tetap di WebView.
 */
class OdcModule extends JaringanModule
{
    public function key(): string { return 'infra-odcs'; }
    public function menuRoutes(): array { return ['odcs.index']; }
    public function title(): string { return 'ODC'; }
    public function icon(): string { return 'fa-box-open'; }

    /** Sama dengan OdcController::index (zona, ODP, OLT induk; urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return Odc::with(['zone', 'oltDevice'])->withCount('odps');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'odps_count' => 'Jumlah ODP', 'updated_at' => 'Terakhir diperbarui']; }
    public function searchable(): array { return ['name', 'address']; }
    protected function locationInputs(): array { return ['location' => ['latitude', 'longitude']]; }

    private function oltOptions(): \Closure
    {
        return fn () => OltDevice::orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            $this->statusFilter(),
            Field::make('olt_device_id', 'OLT Induk')->type('select')->options($this->oltOptions()),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->address ?: ($model->oltDevice ? 'OLT ' . $model->oltDevice->name : 'Tanpa alamat'),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (int) $model->odps_count . ' / ' . (int) $model->capacity . ' ODP',
            'avatar'   => $model->photo_url,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama ODC'),
            Field::make('address', 'Alamat'),
            Field::make('capacity', 'Kapasitas')->type('number'),
            Field::make('odps_count', 'ODP')->type('number'),
            $this->locationField('location', 'Koordinat'),
            Field::make('is_active', 'Status')->type('toggle'),
            Field::make('updated_at', 'Terakhir Diperbarui')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama ODC'),
            Field::make('olt', 'OLT Induk')->value(fn ($m) => $m->oltDevice?->name),
            Field::make('address', 'Alamat'),
            $this->locationField(),
            Field::make('capacity', 'Kapasitas (port ODP)')->type('number'),
            Field::make('odps_count', 'Jumlah ODP')->type('number'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo', 'Foto')->type('image')->value(fn ($m) => $m->photo_url),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('updated_at', 'Terakhir Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan odcs/_form.blade.php (+ is_active & remove_photo di modal edit). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama ODC')->required()->max(100)->placeholder('ODC-GKM-01'),
            Field::make('olt_device_id', 'OLT Induk')->type('select')->options($this->oltOptions()),
            Field::make('address', 'Alamat')->placeholder('Jl. Contoh No. 1'),
            $this->locationField(),
            Field::make('capacity', 'Kapasitas (port ODP)')->type('number')->min(1)->default(8),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo', 'Foto')->type('image')->help('Maks 2 MB')->value(fn ($m) => $m->photo_url),
            Field::make('remove_photo', 'Hapus foto lama')->type('toggle')->default(false)->on('edit'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'odcs.store', 'update' => 'odcs.update', 'destroy' => 'odcs.destroy'];
    }

    public function actions(): array
    {
        return [$this->bulkToggleAction('odcs.bulk-action', 'Ubah status ODC ini?')];
    }
}
