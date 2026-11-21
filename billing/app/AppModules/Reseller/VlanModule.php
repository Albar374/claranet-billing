<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Models\Vlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Paket → VLAN (ResellerPortalController::vlanIndex dkk). VLAN milik reseller,
 * cari nama/VLAN ID/deskripsi, aktif/nonaktif lewat bulk-action web (ids[] + action).
 */
class VlanModule extends ResellerModule
{
    public function key(): string { return 'reseller-vlans'; }
    public function menuRoutes(): array { return ['reseller.vlan.index']; }
    public function title(): string { return 'VLAN'; }
    public function icon(): string { return 'fa-diagram-project'; }

    public function query(User $user, Request $request): Builder
    {
        return Vlan::where('reseller_id', $this->rid($user))->orderBy('vlan_id');
    }

    public function searchable(): array { return ['name', 'vlan_id', 'description']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => 'VLAN ' . $m->vlan_id . ' — ' . $m->name,
            'subtitle' => $m->description ?: '-',
            'badge'    => self::activeBadge((bool) $m->is_active),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('vlan_id', 'VLAN ID')->type('number'),
            Field::make('name', 'Nama'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('vlan_id', 'VLAN ID')->type('number'),
            Field::make('name', 'Nama'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function formFields(): array
    {
        return [
            Field::make('vlan_id', 'VLAN ID')->type('number')->required()->min(1)->max(4094),
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('description', 'Deskripsi')->type('textarea')->max(255),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.vlan.store', 'update' => 'reseller.vlan.update', 'destroy' => 'reseller.vlan.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('toggle', 'Aktif/Nonaktif')->route('reseller.vlan.bulk-action')->icon('fa-power-off')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->params(fn () => [])
                ->input(fn ($m) => ['ids' => [$m->id], 'action' => $m->is_active ? 'disable' : 'enable'])
                ->confirm('Ubah status VLAN ini?'),
        ];
    }
}
