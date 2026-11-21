<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\Models\NetworkRouter;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Infrastruktur → Router (NetworkRouterController): router peta jaringan (POP induk, lokasi, jumlah OLT).
 * Router yang masih terhubung ke OLT ditolak dihapus (web).
 */
class NetworkRouterModule extends JaringanModule
{
    public function key(): string { return 'infra-routers'; }
    public function menuRoutes(): array { return ['network-routers.index']; }
    public function title(): string { return 'Router Jaringan'; }
    public function icon(): string { return 'fa-route'; }

    /** Sama dengan NetworkRouterController::index (POP, jumlah OLT, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return NetworkRouter::with('pop')->withCount('oltDevices');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'olt_devices_count' => 'Jumlah OLT']; }
    public function searchable(): array { return ['name', 'host', 'notes', 'pop.name']; }
    protected function locationInputs(): array { return ['location' => ['latitude', 'longitude']]; }

    private function popOptions(): \Closure
    {
        return fn () => Pop::orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('pop_id', 'POP')->type('select')->options($this->popOptions()),
            $this->statusFilter(),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => trim(($model->host ?: '') . ($model->pop ? ' · POP ' . $model->pop->name : ''), ' ·') ?: 'Tanpa POP',
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (int) $model->olt_devices_count . ' OLT',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('host', 'Host / IP'),
            Field::make('pop', 'POP Induk')->value(fn ($m) => $m->pop?->name),
            $this->locationField('location', 'Koordinat'),
            Field::make('olt_devices_count', 'OLT')->type('number'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Router'),
            Field::make('host', 'Host / IP'),
            Field::make('pop', 'POP Induk')->value(fn ($m) => $m->pop?->name),
            $this->locationField(),
            Field::make('olt_devices_count', 'Jumlah OLT')->type('number'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('updated_at', 'Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan network_routers/_form.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Router')->required()->max(100),
            Field::make('host', 'Host / IP')->max(100),
            Field::make('pop_id', 'POP Induk')->type('select')->options($this->popOptions()),
            $this->locationField(),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'network-routers.store', 'update' => 'network-routers.update', 'destroy' => 'network-routers.destroy'];
    }
}
