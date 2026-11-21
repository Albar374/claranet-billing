<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pelanggan\CustomerQueueModule;
use App\AppModules\Pelanggan\ProspectBase;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Vlan;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Antrian Pelanggan (customer-queue.index?from=kemitraan): prospek RESELLER status
 * 'approved', urut waktu approve. Ubah lewat customer-queue.update, aksi tiket pemasangan /
 * pending / hapus dari antrian sama dengan antrian ISP (VLAN = milik reseller).
 */
class ResellerCustomerQueueModule extends CustomerQueueModule
{
    public function key(): string { return 'kemitraan-customer-queue'; }
    public function menuRoutes(): array { return ['customer-queue.index@kemitraan']; }
    public function permission(): string { return 'customer-queue.index'; }
    public function title(): string { return 'Antrian Pelanggan Reseller'; }
    public function icon(): string { return 'fa-list-check'; }

    public function query(User $user, Request $request): Builder
    {
        $q = ProspectBase::baseQuery('approved')->with(['approvedBy', 'reseller']);
        $rid = $this->filterValue($request, 'reseller_id');
        $rid && is_numeric($rid) ? $q->where('reseller_id', (int) $rid) : $q->whereNotNull('reseller_id');
        $this->applySearch($q, $this->takeSearch($request), false);

        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')
                ->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all())->apply(fn () => null),
            Field::make('zone_id', 'Zona')->type('select')
                ->options(fn () => Zone::whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function row(Model $model): array
    {
        $row = parent::row($model);
        $row['meta'] = collect([$model->reseller?->name, $model->zone?->name])->filter()->implode(' · ') ?: null;
        return $row;
    }

    public function detailFields(): array
    {
        $f = array_values(array_filter(parent::detailFields(), fn (Field $f) => $f->key() !== 'regional'));
        array_splice($f, 1, 0, [Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name)]);
        return $f;
    }

    public function formFields(): array
    {
        return array_map(fn (Field $f) => $f->key() === 'zone_id'
            ? Field::make('zone_id', 'Zona')->type('select')->on('edit')
                ->options(fn () => Zone::whereNotNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all())
            : $f, parent::formFields());
    }

    public function actions(): array
    {
        return array_map(function (Action $a) {
            if ($a->key() !== 'installation-ticket') return $a;
            return $a->fields(array_map(fn (Field $f) => $f->key() === 'vlan'
                ? Field::make('vlan', 'VLAN')->type('select')
                    ->options(fn () => Vlan::whereNotNull('reseller_id')->orderBy('vlan_id')->get(['vlan_id', 'name'])
                        ->mapWithKeys(fn ($v) => [$v->vlan_id => $v->vlan_id . ($v->name ? ' — ' . $v->name : '')])->all())
                : $f, $a->getFields()));
        }, parent::actions());
    }
}
