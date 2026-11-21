<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Jaringan\Radius\RadPool;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * RADIUS → IP Pool (RadiusController::pools): satu baris per pool_name radippool (total IP, lease aktif,
 * rentang). Tambah = radius.pools.save (generate IP rentang), aksi "Tambah Rentang" ke pool yang ada,
 * hapus = radius.pools.delete. Pool tidak punya form ubah di web.
 */
class RadiusPoolModule extends RadiusModule
{
    public function key(): string { return 'radius-pools'; }
    public function menuRoutes(): array { return ['radius.pools.index']; }
    public function title(): string { return 'IP Pool RADIUS'; }
    public function icon(): string { return 'fa-network-wired'; }

    /** "terpakai" = lease aktif (expiry_time > NOW), sama dengan web. */
    protected function radiusTable(): ?string { return 'radippool'; }

    public function query(User $user, Request $request): Builder
    {
        if ($this->radiusProblem()) return $this->offlineQuery(RadPool::class);
        return $this->radiusQuery(RadPool::class)
            ->select('radippool.pool_name')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(radippool.expiry_time > NOW()) AS terpakai')
            ->selectRaw('MIN(radippool.framedipaddress) AS ip_min')
            ->selectRaw('MAX(radippool.framedipaddress) AS ip_max')
            ->groupBy('radippool.pool_name');
    }

    public function defaultSort(): array { return ['pool_name', 'asc']; }
    public function sortable(): array { return ['pool_name' => 'Nama']; }
    public function searchable(): array { return ['pool_name']; }

    public function filters(): array
    {
        // Server RADIUS tidak tersedia → tanpa filter (kolomnya tidak ada di builder kosong).
        if ($this->radiusProblem()) return [];
        return [
            Field::make('usage', 'Pemakaian')->type('select')->options(['used' => 'Terpakai', 'free' => 'Kosong'])
                ->apply(fn ($q, $v) => $v === 'used'
                    ? $q->havingRaw('SUM(radippool.expiry_time > NOW()) > 0')
                    : $q->havingRaw('COALESCE(SUM(radippool.expiry_time > NOW()), 0) = 0')),
        ];
    }

    public function row(Model $model): array
    {
        $used = (int) $model->terpakai;
        return [
            'id'       => $model->pool_name,
            'title'    => $model->pool_name,
            'subtitle' => $model->ip_min . ' – ' . $model->ip_max,
            'badge'    => $used > 0 ? ['label' => $used . ' terpakai', 'tone' => 'info'] : ['label' => 'Kosong', 'tone' => 'neutral'],
            'meta'     => number_format((int) $model->total, 0, ',', '.') . ' IP',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('pool_name', 'Nama Pool'),
            Field::make('range', 'Rentang')->value(fn ($m) => $m->ip_min . ' – ' . $m->ip_max),
            Field::make('total', 'Total IP')->type('number'),
            Field::make('terpakai', 'Terpakai')->type('number'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('pool_name', 'Nama Pool'),
            Field::make('ip_min', 'IP Terendah'),
            Field::make('ip_max', 'IP Tertinggi'),
            Field::make('total', 'Total IP')->type('number'),
            Field::make('terpakai', 'Lease Aktif')->type('number')->value(fn ($m) => (int) $m->terpakai),
        ];
    }

    /** Input sama dengan modal tambah pool web (pool_name, ip_start, ip_end; maks 5000 IP). */
    public function formFields(): array
    {
        return [
            Field::make('pool_name', 'Nama Pool')->required()->max(30)->on('create'),
            Field::make('ip_start', 'IP Awal')->required()->placeholder('10.10.0.2')->on('create'),
            Field::make('ip_end', 'IP Akhir')->required()->placeholder('10.10.0.254')->on('create')
                ->help('Maksimal 5000 IP sekali tambah'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'radius.pools.save',
            'update'  => null,
            'destroy' => 'radius.pools.delete',
        ];
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $model ? ['pool_name' => $model->pool_name] : [];
    }

    public function actions(): array
    {
        return [
            Action::make('add-range', 'Tambah Rentang IP')->route('radius.pools.save')->icon('fa-plus')->params(fn () => [])
                ->fields([
                    Field::make('ip_start', 'IP Awal')->required(),
                    Field::make('ip_end', 'IP Akhir')->required()->help('Maksimal 5000 IP sekali tambah; IP yang sudah ada dilewati'),
                ])
                ->input(fn ($m) => ['pool_name' => $m->pool_name]),
        ];
    }
}
