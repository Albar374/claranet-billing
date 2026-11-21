<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\MikrotikDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Integrasi → Mikrotik Router (ResellerPortalController::mikrotikConfig dkk).
 * Router milik reseller; simpan hanya menyimpan konfigurasi (tidak menghubungi router).
 * Password kosong saat ubah = tetap memakai password lama (sama dengan web).
 */
class MikrotikModule extends ResellerModule
{
    public function key(): string { return 'reseller-mikrotik'; }
    public function menuRoutes(): array { return ['reseller.mikrotik']; }
    public function title(): string { return 'Mikrotik Router'; }
    public function icon(): string { return 'fa-server'; }

    public function query(User $user, Request $request): Builder
    {
        return MikrotikDevice::where('reseller_id', $this->rid($user))->orderBy('name');
    }

    public function searchable(): array { return ['name', 'host']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->host . ':' . ($m->port ?: 8728),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => $m->description,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('host', 'Host / IP'),
            Field::make('port', 'Port API')->type('number'),
            Field::make('username', 'Username'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('last_connected', 'Terakhir Terhubung')->type('datetime'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal config-mikrotik: name, host, port, username, password, description, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('host', 'Host / IP')->required()->max(100),
            Field::make('port', 'Port API')->type('number')->min(1)->max(65535)->default(8728),
            Field::make('username', 'Username')->required()->max(100),
            Field::make('password', 'Password')->type('password')->required()->max(200)->on('create'),
            Field::make('password_edit', 'Password')->type('password')->input('password')->max(200)->on('edit')
                ->help('Kosongkan = tetap memakai password lama'),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.mikrotik.store', 'update' => 'reseller.mikrotik.update', 'destroy' => 'reseller.mikrotik.destroy'];
    }
}
