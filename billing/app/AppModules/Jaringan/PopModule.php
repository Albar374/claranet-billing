<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Infrastruktur → POP (PopController). CRUD + lokasi; POP yang masih punya router ditolak dihapus (web). */
class PopModule extends JaringanModule
{
    public function key(): string { return 'infra-pops'; }
    public function menuRoutes(): array { return ['pops.index']; }
    public function title(): string { return 'POP'; }
    public function icon(): string { return 'fa-building'; }

    /** Sama dengan PopController::index (jumlah router, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return Pop::withCount('routers');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'routers_count' => 'Jumlah router']; }
    public function searchable(): array { return ['name', 'address', 'notes']; }
    protected function locationInputs(): array { return ['location' => ['latitude', 'longitude']]; }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->address ?: 'Tanpa alamat',
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (int) $model->routers_count . ' router',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('address', 'Alamat'),
            $this->locationField('location', 'Koordinat'),
            Field::make('routers_count', 'Router')->type('number'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama POP'),
            Field::make('address', 'Alamat'),
            $this->locationField(),
            Field::make('routers_count', 'Jumlah Router')->type('number'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('updated_at', 'Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan pops/_form.blade.php (name, address, latitude, longitude, notes, is_active). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama POP')->required()->max(100),
            Field::make('address', 'Alamat')->max(255),
            $this->locationField(),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'pops.store', 'update' => 'pops.update', 'destroy' => 'pops.destroy'];
    }
}
