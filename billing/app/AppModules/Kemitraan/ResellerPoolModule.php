<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\User;
use App\Services\IsolirSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Paket → IP Pool (KemitraanPaketController::pool*). IP pool milik reseller; CRUD lewat
 * kemitraan.paket.pool.* (web auto-sync ke MikroTik reseller), aksi global sinkron ke MikroTik.
 * Pool ISOLIR (sistem) tidak bisa dihapus.
 */
class ResellerPoolModule extends KemitraanModule
{
    public function key(): string { return 'kemitraan-pools'; }
    public function menuRoutes(): array { return ['kemitraan.paket.pool.index']; }
    public function title(): string { return 'IP Pool Reseller'; }
    public function icon(): string { return 'fa-network-wired'; }

    public function query(User $user, Request $request): Builder
    {
        $q = IpPool::with('reseller')->whereNotNull('reseller_id');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('ranges', 'like', "%{$s}%")
                ->orWhere('comment', 'like', "%{$s}%")->orWhereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$s}%")));
        }
        return $q->orderBy('reseller_id')->orderBy('name');
    }

    public function searchable(): array { return ['name']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }

    public function filters(): array
    {
        return [$this->resellerFilter()];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->ranges,
            'meta'     => collect([$m->reseller?->name, $m->comment])->filter()->implode(' · ') ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Pool'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('ranges', 'Range'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Pool'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('ranges', 'Range IP')->type('textarea'),
            Field::make('comment', 'Komentar')->type('textarea'),
            Field::make('mikrotik', 'MikroTik Tujuan')->value(fn ($m) => $m->mikrotik_ids
                ? MikrotikDevice::whereIn('id', $m->mikrotik_ids)->pluck('name')->implode(', ') : 'Semua MikroTik reseller'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal pool di kemitraan/paket/pool-index.blade.php. MikroTik tujuan hanya saat tambah. */
    public function formFields(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->required()->options($this->resellerOptions()),
            Field::make('name', 'Nama Pool')->required()->max(100),
            Field::make('ranges', 'Range IP')->type('textarea')->required()->max(1000)->placeholder('10.10.0.2-10.10.0.254'),
            Field::make('comment', 'Komentar')->type('textarea')->max(500),
            Field::make('mikrotik_ids', 'MikroTik Tujuan')->type('multiselect')->on('create')
                ->options(fn () => MikrotikDevice::with('reseller:id,name')->whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->get()
                    ->mapWithKeys(fn ($d) => [$d->id => $d->name . ' · ' . ($d->reseller?->name ?? '-')])->all())
                ->help('Kosong = semua MikroTik reseller'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.paket.pool.store',
            'update'  => 'kemitraan.paket.pool.update',
            'destroy' => 'kemitraan.paket.pool.destroy',
        ];
    }

    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete' || !IsolirSyncService::isIsolirName($m->name);
    }

    public function actions(): array
    {
        return [
            Action::make('sync', 'Sinkron ke MikroTik')->route('kemitraan.paket.pool.sync')->icon('fa-rotate')->tone('neutral')->global()
                ->fields([Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())->help('Kosong = semua reseller aktif')])
                ->confirm('Kirim IP pool (termasuk ISOLIR) ke MikroTik reseller?'),
        ];
    }
}
