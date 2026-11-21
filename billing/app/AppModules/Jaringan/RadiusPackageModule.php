<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\Models\Package;
use App\Models\Regional;
use App\Models\User;
use App\Services\RadiusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * RADIUS → Paket (RadiusController::packages). Paket billing admin dengan profile dari group RADIUS.
 * Tambah & ubah memakai route web yang sama (radius.packages.save, POST; ubah = aksi "edit" dengan
 * input `id`); hapus = radius.packages.delete (input `id`).
 */
class RadiusPackageModule extends JaringanModule
{
    public function key(): string { return 'radius-packages'; }
    public function menuRoutes(): array { return ['radius.packages.index']; }
    public function title(): string { return 'Paket RADIUS'; }
    public function icon(): string { return 'fa-box'; }

    /** Sama dengan RadiusController::packages — paket admin, urut nama. */
    public function query(User $user, Request $request): Builder
    {
        return Package::with('regional')->withCount('customers')->whereNull('reseller_id');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'price' => 'Harga']; }
    public function searchable(): array { return ['name', 'type', 'mikrotik_profile']; }

    private function groupOptions(): \Closure
    {
        return function () {
            try {
                $radius = app(RadiusService::class);
                if (!$radius->enabled()) return [];
                return $radius->connection()->table('radgroupreply')->select('groupname')->distinct()
                    ->orderBy('groupname')->pluck('groupname')->mapWithKeys(fn ($g) => [$g => $g])->all();
            } catch (\Throwable) {
                return [];
            }
        };
    }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => Field::formatMoney($model->price) . ' / ' . (int) $model->billing_cycle . ' bln · ' . (PackageModule::TYPES[$model->type] ?? $model->type),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => 'Profile ' . ($model->mikrotik_profile ?: '-') . ' · ' . ($model->regional?->name ?? 'Semua regional'),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('price', 'Harga')->money(),
            Field::make('mikrotik_profile', 'Profile RADIUS'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('type', 'Tipe')->type('select')->options(PackageModule::TYPES),
            Field::make('price', 'Harga')->money(),
            Field::make('billing_cycle', 'Siklus (bulan)')->type('number'),
            Field::make('mikrotik_profile', 'Profile RADIUS'),
            Field::make('regional', 'Regional')->value(fn ($m) => $m->regional?->name ?? 'Semua regional'),
            Field::make('speed_limit', 'Limit Kecepatan'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('is_official', 'Paket Official')->type('toggle'),
        ];
    }

    /** Input sama dengan modal paket di radius/packages.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Paket')->required()->max(100),
            Field::make('type', 'Tipe')->type('select')->required()->options(PackageModule::TYPES)->default('pppoe'),
            Field::make('price', 'Harga')->money()->required()->min(0),
            Field::make('billing_cycle', 'Siklus (bulan)')->type('number')->required()->min(1)->default(1),
            Field::make('mikrotik_profile', 'Profile RADIUS')->type('select')->required()->options($this->groupOptions())
                ->help('Group dari server RADIUS (radgroupreply)'),
            Field::make('regional_id', 'Regional')->type('select')
                ->options(fn () => Regional::active()->orderBy('name')->pluck('name', 'id')->all())
                ->help('Wajib kecuali paket official')->showIf('is_official', '!=', true),
            Field::make('speed_limit', 'Limit Kecepatan')->max(100),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
            Field::make('is_official', 'Paket Official')->type('toggle')->default(false),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'radius.packages.save',
            // Ubah = aksi "edit" (route simpan web ber-metode POST, bukan PUT).
            'update'  => null,
            'destroy' => 'radius.packages.delete',
        ];
    }

    public function actions(): array
    {
        return [
            $this->editAction('radius.packages.save', fn ($m) => ['id' => $m->id]),
        ];
    }

    /** Route web tanpa parameter — id baris dikirim sebagai input `id`. */
    public function routeParams(Model $model): array
    {
        return [];
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $model ? ['id' => $model->id] : [];
    }
}
