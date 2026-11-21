<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\MikrotikDevice;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Mikrotik → Router (MikrotikController). CRUD perangkat + aktif/nonaktif (bulk-action web) +
 * tes koneksi (menghubungi router — POST mikrotik.test). Detail web (live user/sesi PPPoE),
 * terminal & monitor trafik tetap di WebView.
 */
class MikrotikRouterModule extends JaringanModule
{
    public function key(): string { return 'mikrotik-routers'; }
    public function menuRoutes(): array { return ['mikrotik.index']; }
    public function title(): string { return 'Router Mikrotik'; }
    public function icon(): string { return 'fa-server'; }

    /** Sama dengan MikrotikController::index (semua perangkat + reseller, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return MikrotikDevice::with('reseller');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'host' => 'Host', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'host', 'username', 'description']; }

    public function filters(): array
    {
        return [
            $this->statusFilter(),
            Field::make('tipe', 'Pemilik')->type('select')
                ->options(['admin' => 'Admin / ISP', 'reseller' => 'Reseller'])
                ->apply(fn ($q, $v) => $v === 'admin' ? $q->whereNull('reseller_id') : $q->whereNotNull('reseller_id')),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->host . ':' . $model->port . ' · ' . $model->username,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => $model->reseller?->name ? 'Reseller: ' . $model->reseller->name : 'Admin / ISP' . ($model->use_radius ? ' · RADIUS' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('host', 'Host : Port')->value(fn ($m) => $m->host . ':' . $m->port),
            Field::make('username', 'Username'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name ?? 'Admin'),
            Field::make('is_active', 'Status')->type('toggle')->badge(['1' => 'success', '0' => 'neutral']),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Perangkat'),
            Field::make('host', 'IP Address / Host'),
            Field::make('port', 'Port API')->type('number'),
            Field::make('ssh_port', 'Port SSH')->type('number'),
            Field::make('username', 'Username'),
            Field::make('reseller', 'Reseller (Pemilik)')->value(fn ($m) => $m->reseller?->name ?? 'Admin / ISP'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('use_radius', 'Pakai RADIUS')->type('toggle'),
            Field::make('last_connected', 'Terakhir Terhubung')->type('datetime'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    private function resellerOptions(): \Closure
    {
        return fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Input sama dengan mikrotik/create & edit.blade.php. Password kosong saat edit = tidak diubah. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Perangkat')->required()->placeholder('cth: MK-Kantor-01'),
            Field::make('host', 'IP Address / Host')->required()->placeholder('192.168.1.1'),
            Field::make('port', 'Port API')->type('number')->required()->default(8728),
            Field::make('ssh_port', 'Port SSH')->type('number')->min(1)->max(65535)->default(22),
            Field::make('username', 'Username')->required()->default('admin'),
            Field::make('password', 'Password')->type('password')->required()->on('create'),
            Field::make('new_password', 'Password')->type('password')->input('password')->on('edit')
                ->help('Kosongkan jika tidak ingin mengubah password'),
            Field::make('reseller_id', 'Reseller (Pemilik)')->type('select')->options($this->resellerOptions())
                ->help('Kosongkan untuk router milik Admin / ISP'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
            Field::make('use_radius', 'Pakai RADIUS (autentikasi PPPoE via server RADIUS)')->type('toggle')->default(false),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'mikrotik.store',
            'update'  => 'mikrotik.update',
            'destroy' => 'mikrotik.destroy',
        ];
    }

    public function actions(): array
    {
        return [
            // Web: bulk-action hanya untuk router admin (reseller_id NULL).
            $this->bulkToggleAction('mikrotik.bulk-action', 'Ubah status router ini?')
                ->visible(fn ($m) => !$m || $m->reseller_id === null),
            // Menghubungi router asli (API RouterOS).
            Action::make('test', 'Tes Koneksi')->route('mikrotik.test')->icon('fa-plug')->tone('neutral'),
        ];
    }

    public function options(string $field, string $q): array
    {
        if ($field === 'reseller_id') {
            return self::searchOptions(Reseller::safeMode(), $q);
        }
        return [];
    }
}
