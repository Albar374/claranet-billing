<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Integrasi → VLANs (VlanController). */
class VlanModule extends PengaturanModule
{
    public function key(): string { return 'vlans'; }
    public function menuRoutes(): array { return ['vlans.index']; }
    public function title(): string { return 'VLANs'; }
    public function icon(): string { return 'fa-diagram-project'; }

    /**
     * Sama dengan VlanController::index (urut vlan_id) + jumlah pelanggan
     * (customers.vlan = vlans.vlan_id, seperti $customerCounts di web).
     */
    public function query(User $user, Request $request): Builder
    {
        $count = Customer::query()->selectRaw('COUNT(*)')->whereColumn('customers.vlan', 'vlans.vlan_id');

        return Vlan::query()->select('vlans.*')->selectSub($count->toBase(), 'customers_count')->orderBy('vlan_id');
    }

    public function defaultSort(): array { return ['vlan_id', 'asc']; }
    public function sortable(): array { return ['vlan_id' => 'VLAN ID', 'name' => 'Nama', 'customers_count' => 'Jumlah pelanggan']; }
    public function searchable(): array { return ['name', 'vlan_id', 'description']; }
    public function filters(): array { return [$this->statusFilter()]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => 'VLAN ' . $model->vlan_id . ' · ' . $model->name,
            'subtitle' => $model->description,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => number_format((int) $model->customers_count, 0, ',', '.') . ' pelanggan',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('vlan_id', 'VLAN ID')->type('number'),
            Field::make('name', 'Nama'),
            Field::make('description', 'Deskripsi'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan modal web: vlan_id, name, description. */
    public function formFields(): array
    {
        return [
            Field::make('vlan_id', 'VLAN ID')->type('number')->required()->min(1)->max(4094),
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('description', 'Deskripsi')->max(255),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'vlans.store', 'update' => 'vlans.update', 'destroy' => 'vlans.destroy'];
    }

    public function actions(): array
    {
        return [$this->bulkToggleAction('vlans.bulk-action', 'Ubah status VLAN ini?')];
    }
}
