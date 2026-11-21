<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\OltDevice;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Integrasi → OLT (ResellerPortalController::oltIndex dkk). Perangkat OLT milik reseller.
 * Detail native TIDAK menghubungi OLT (halaman oltShow web yang telnet kartu/port tetap di web).
 * Password/enable password kosong saat ubah = tetap.
 */
class OltModule extends ResellerModule
{
    public function key(): string { return 'reseller-olt'; }
    public function menuRoutes(): array { return ['reseller.olt.index']; }
    public function title(): string { return 'OLT'; }
    public function icon(): string { return 'fa-network-wired'; }

    public function query(User $user, Request $request): Builder
    {
        return OltDevice::with('zone')->where('reseller_id', $this->rid($user))->orderBy('name');
    }

    public function searchable(): array { return ['name', 'host', 'brand', 'model']; }

    private function zoneOptions(): \Closure
    {
        return fn () => Zone::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('device_type', 'Tipe')->type('select')->options(['olt' => 'OLT', 'lainnya' => 'Lainnya']),
            self::statusFilter(),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => trim($m->brand . ' ' . $m->model) . ($m->host ? ' · ' . $m->host : ''),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => collect([strtoupper((string) $m->connection_type), $m->zone?->name])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('device_type', 'Tipe')->type('select')->options(['olt' => 'OLT', 'lainnya' => 'Lainnya']),
            Field::make('brand', 'Merek'),
            Field::make('model', 'Model'),
            Field::make('host', 'Host / IP'),
            Field::make('connection_type', 'Koneksi')->type('select')->options(['telnet' => 'Telnet', 'snmp' => 'SNMP']),
            Field::make('port', 'Port Telnet')->type('number'),
            Field::make('username', 'Username'),
            Field::make('snmp_port', 'Port SNMP')->type('number'),
            Field::make('snmp_version', 'Versi SNMP'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('last_connected', 'Terakhir Terhubung')->type('datetime'),
        ];
    }

    /** Modal olt-index: semua input validasi oltStore/oltUpdate. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('device_type', 'Tipe')->type('select')->required()->options(['olt' => 'OLT', 'lainnya' => 'Lainnya'])->default('olt'),
            Field::make('brand', 'Merek')->required()->max(50)->default('ZTE'),
            Field::make('model', 'Model')->required()->max(50),
            Field::make('host', 'Host / IP')->max(100),
            Field::make('connection_type', 'Koneksi')->type('select')->options(['telnet' => 'Telnet', 'snmp' => 'SNMP'])->default('telnet'),
            Field::make('port', 'Port Telnet')->type('number')->min(1)->max(65535)->default(23),
            Field::make('username', 'Username')->max(100),
            Field::make('password', 'Password')->type('password')->max(200)->help('Saat ubah: kosongkan = tetap'),
            Field::make('enable_password', 'Enable Password')->type('password')->max(200)->help('Saat ubah: kosongkan = tetap'),
            Field::make('snmp_port', 'Port SNMP')->type('number')->min(1)->max(65535)->default(161),
            Field::make('snmp_version', 'Versi SNMP')->type('select')->options(['v1' => 'v1', 'v2c' => 'v2c', 'v3' => 'v3'])->default('v2c'),
            Field::make('snmp_community', 'SNMP Community')->max(100),
            Field::make('zone_id', 'Zona')->type('select')->options($this->zoneOptions()),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.olt.store', 'update' => 'reseller.olt.update', 'destroy' => 'reseller.olt.destroy'];
    }
}
