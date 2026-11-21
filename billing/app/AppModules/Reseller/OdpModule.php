<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Infrastruktur → ODP (ResellerPortalController::infraOdp dkk).
 * ODP milik reseller (ODC/zona reseller, jumlah pelanggan reseller); hapus ditolak web bila masih ada pelanggan.
 */
class OdpModule extends OdcModule
{
    public function key(): string { return 'reseller-odps'; }
    public function menuRoutes(): array { return ['reseller.infra.odp']; }
    public function title(): string { return 'ODP'; }
    public function icon(): string { return 'fa-code-branch'; }

    public function query(User $user, Request $request): Builder
    {
        $rid = $this->rid($user);
        return Odp::with(['odc', 'zone'])
            ->withCount(['customers' => fn ($q) => $q->where('reseller_id', $rid)])
            ->where('reseller_id', $rid)->orderBy('name');
    }

    private function odcOptions(): \Closure
    {
        return fn () => Odc::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return array_merge([Field::make('odc_id', 'ODC')->type('select')->options($this->odcOptions())], parent::filters());
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->odc?->name, $m->zone?->name, $m->address])->filter()->implode(' · ') ?: '-',
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => (int) $m->customers_count . '/' . (int) $m->capacity . ' port terpakai',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('odc', 'ODC')->value(fn ($m) => $m->odc?->name),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('capacity', 'Kapasitas')->type('number'),
        ];
    }

    public function detailFields(): array
    {
        $f = parent::detailFields();
        $f = array_values(array_filter($f, fn (Field $x) => $x->key() !== 'odps_count'));
        array_splice($f, 1, 0, [Field::make('odc', 'ODC')->value(fn ($m) => $m->odc?->name)]);
        array_splice($f, 7, 0, [Field::make('customers_count', 'Jumlah Pelanggan')->type('number')]);
        return $f;
    }

    public function formFields(): array
    {
        $f = parent::formFields();
        array_splice($f, 1, 0, [Field::make('odc_id', 'ODC')->type('select')->options($this->odcOptions())]);
        return $f;
    }

    public function routes(): array
    {
        return ['store' => 'reseller.infra.odp.store', 'update' => 'reseller.infra.odp.update', 'destroy' => 'reseller.infra.odp.destroy'];
    }
}
