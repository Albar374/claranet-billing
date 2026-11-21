<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\AppModules\Pelanggan\CustomerModule;
use App\Models\Addon;
use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Vlan;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Pelanggan Reseller (KemitraanController::customers). Daftar pelanggan milik reseller
 * (safe_reseller_ids), filter reseller/status/zona/paket/data kurang. Tambah lewat customers.store
 * dengan reseller_id (sama dengan form kemitraan.customer-create), ubah/hapus lewat customers_reseller.*,
 * aksi status layanan sama dengan Data Pelanggan.
 */
class ResellerCustomerModule extends CustomerModule
{
    public function key(): string { return 'kemitraan-customers'; }
    public function menuRoutes(): array { return ['kemitraan.customers']; }
    public function title(): string { return 'Pelanggan Reseller'; }
    public function icon(): string { return 'fa-users'; }

    public function query(User $user, Request $request): Builder
    {
        $sr = safe_reseller_ids();
        $q = Customer::with(['package', 'reseller', 'zone'])->whereNotNull('reseller_id')
            ->when($sr !== null, fn ($q) => $q->whereIn('reseller_id', $sr));

        if (($search = $this->takeSearch($request)) !== '') {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%");
                $numOnly = preg_replace('/\D/', '', $search);
                if (strlen($numOnly) >= 5) {
                    foreach (Customer::phoneVariants($numOnly) as $v) {
                        $w->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                    }
                }
            });
        }

        return $q;
    }

    public function searchable(): array { return ['name', 'customer_id', 'pppoe_username', 'whatsapp']; }

    private function resellerOptions(): \Closure
    {
        return fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Zona reseller (label menyertakan nama reseller). */
    private function zoneOptions(bool $activeOnly = true): \Closure
    {
        return fn () => Zone::with('reseller:id,name')->whereNotNull('reseller_id')
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->get()
            ->mapWithKeys(fn ($z) => [$z->id => $z->name . ' · ' . ($z->reseller?->name ?? '-')])->all();
    }

    /** Paket official admin + paket milik reseller (sama dengan customerCreate). */
    private function packageOptions(): \Closure
    {
        return fn () => Package::with('reseller:id,name')->where('is_active', true)
            ->where(fn ($q) => $q->whereNotNull('reseller_id')->orWhere(fn ($w) => $w->whereNull('reseller_id')->where('is_official', true)))
            ->orderBy('price')->get(['id', 'name', 'price', 'reseller_id'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' - ' . Field::formatMoney($p->price) . '/bln · ' . ($p->reseller?->name ?? 'Official')])->all();
    }

    public function filters(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions()),
            Field::make('status', 'Status')->type('select')
                ->options(['active' => 'Aktif', 'isolir' => 'Isolir', 'off_sementara' => 'Off Sementara', 'inactive' => 'Off Permanen'])
                ->apply(fn ($q, $v) => $v === 'isolir' ? $q->where('service_status', 'isolir') : $q->where('status', $v)),
            Field::make('zone_id', 'Zona')->type('select')->options(fn () => Zone::active()->safeMode()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('package_id', 'Paket')->type('select')->options(fn () => Package::active()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('incomplete', 'Data Kurang')->type('select')
                ->options(fn () => ['any' => 'Semua field inti'] + array_map(fn ($l) => $l . ' kosong', Customer::CHECKABLE_FIELDS))
                ->apply(fn ($q, $v) => $q->incomplete($v)),
            ...self::dashboardFilters(),
        ];
    }

    public function row(Model $model): array
    {
        $row = parent::row($model);
        $row['meta'] = collect([$model->reseller?->name, $model->zone?->name, $model->pppoe_username ?: $model->ip_address])->filter()->implode(' · ');
        return $row;
    }

    public function listFields(): array
    {
        $f = parent::listFields();
        array_splice($f, 2, 0, [Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name)]);
        return $f;
    }

    public function detailFields(): array
    {
        return array_values(array_filter(parent::detailFields(), fn (Field $f) => $f->key() !== 'regional'));
    }

    /**
     * Form customers/create (mode kemitraan: reseller dipilih) & customers/edit pelanggan reseller.
     * Regional tidak dipakai reseller; opsi zona/paket/perangkat/VLAN/addon = milik reseller.
     */
    public function formFields(): array
    {
        $replace = [
            'zone_id' => Field::make('zone_id', 'Zona')->type('select')->required()->options($this->zoneOptions()),
            'package_id' => Field::make('package_id', 'Paket Internet')->type('select')->required()->options($this->packageOptions()),
            'addon_ids' => Field::make('addon_ids', 'Addon')->type('multiselect')
                ->options(fn () => Addon::active()->whereNotNull('reseller_id')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'price'])
                    ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' · ' . Field::formatMoney($a->price)])->all())
                ->value(fn ($m) => array_values(array_map('intval', $m->addon_ids ?: []))),
            'mikrotik_device_id' => Field::make('mikrotik_device_id', 'MikroTik')->type('select')->showIf('use_radius', '!=', true)
                ->options(fn () => MikrotikDevice::whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->help('Wajib bila tidak memakai RADIUS'),
            'odp_id' => Field::make('odp_id', 'ODP')->type('select')
                ->options(fn () => Odp::whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            'olt_device_id' => Field::make('olt_device_id', 'Perangkat OLT')->type('select')
                ->options(fn () => OltDevice::whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            'vlan' => Field::make('vlan', 'VLAN')->type('select')
                ->options(fn () => Vlan::whereNotNull('reseller_id')->orderBy('vlan_id')->get(['vlan_id', 'name'])
                    ->mapWithKeys(fn ($v) => [$v->vlan_id => $v->vlan_id . ($v->name ? ' — ' . $v->name : '')])->all()),
        ];

        $out = [
            Field::make('reseller_id', 'Reseller')->type('select')->required()->options($this->resellerOptions())->on('create')
                ->help('Pelanggan didaftarkan atas nama reseller ini'),
        ];
        foreach (parent::formFields() as $f) {
            if ($f->key() === 'regional_id') continue;
            $out[] = $replace[$f->key()] ?? $f;
        }
        return $out;
    }

    public function routes(): array
    {
        return [
            'store'   => 'customers.store',
            'update'  => 'customers_reseller.update',
            'destroy' => 'customers_reseller.destroy',
            'show'    => 'customers_reseller.show',
        ];
    }

    /** reseller_id dikirim dari field form (bukan dikosongkan seperti form ISP). */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return [];
    }

    public function options(string $field, string $q): array
    {
        return [];
    }
}
