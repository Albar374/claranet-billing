<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\IpPool;
use App\Models\User;
use App\Services\IsolirSyncService;
use App\Services\OfficialPackageSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Paket → IP Pool (ResellerPaketController::poolIndex dkk).
 * Daftar = pool sistem (ISOLIR + pool paket Official, read-only) + pool milik reseller; tambah/ubah/hapus
 * lewat permintaan approval admin. "Sinkron ke MikroTik" (poolSync) menghubungi router → tetap di web.
 */
class PoolModule extends PackageModule
{
    public function key(): string { return 'reseller-pools'; }
    public function menuRoutes(): array { return ['reseller.paket.pool.index']; }
    public function title(): string { return 'IP Pool'; }
    public function icon(): string { return 'fa-network-wired'; }

    protected function entityType(): string { return 'pool'; }

    protected function systemIds(): array
    {
        $ids = app(OfficialPackageSyncService::class)->officialPools()->pluck('id')->all();
        if ($iso = app(IsolirSyncService::class)->getIsolirPool()) $ids[] = $iso->id;
        return $ids;
    }

    public function query(User $user, Request $request): Builder
    {
        $rid = $this->rid($user);
        $sys = $this->systemIds();
        return IpPool::where(fn ($w) => $w->where('reseller_id', $rid)->when($sys, fn ($o) => $o->orWhereIn('id', $sys)))
            ->orderByRaw('CASE WHEN reseller_id IS NULL THEN 0 ELSE 1 END')->orderBy('name');
    }

    public function searchable(): array { return ['name', 'ranges', 'comment']; }

    public function filters(): array
    {
        return [
            Field::make('source', 'Sumber')->type('select')->options(['own' => 'Milik Saya', 'system' => 'Sistem / Official'])
                ->apply(fn ($q, $v) => $v === 'system' ? $q->whereNull('reseller_id') : $q->whereNotNull('reseller_id')),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->ranges,
            'badge'    => $this->own($m) ? null : ['label' => 'Sistem', 'tone' => 'info'],
            'meta'     => $this->pendingLabel($m) ?? $m->comment,
        ];
    }

    public function listFields(): array
    {
        return [Field::make('name', 'Nama Pool'), Field::make('ranges', 'Range IP')];
    }

    public function detailFields(): array
    {
        return [
            Field::make('source', 'Sumber')->value(fn ($m) => $this->own($m) ? 'Milik Saya' : 'Sistem / Official (admin)'),
            Field::make('name', 'Nama Pool'),
            Field::make('ranges', 'Range IP')->type('textarea'),
            Field::make('comment', 'Keterangan')->type('textarea'),
            Field::make('pending', 'Status Permintaan')->value(fn ($m) => $this->pendingLabel($m)),
        ];
    }

    /** Modal pool-index (poolRules): name, ranges, comment. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Pool')->required()->max(100),
            Field::make('ranges', 'Range IP')->type('textarea')->required()->max(1000)->placeholder('cth: 10.10.0.2-10.10.0.254'),
            Field::make('comment', 'Keterangan')->type('textarea')->max(500),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.paket.pool.store', 'update' => 'reseller.paket.pool.update', 'destroy' => 'reseller.paket.pool.destroy'];
    }
}
