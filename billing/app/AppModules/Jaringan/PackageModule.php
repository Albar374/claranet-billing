<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Package;
use App\Models\PppoeProfile;
use App\Models\Regional;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Mikrotik → Paket Internet (PackageController). CRUD paket admin + aktif/nonaktif (bulk-action web)
 * + set profile MikroTik. Paket official ikut di-sync ke MikroTik reseller oleh web.
 */
class PackageModule extends JaringanModule
{
    public const TYPES = ['pppoe' => 'PPPoE', 'static' => 'Static IP', 'hotspot' => 'Hotspot'];

    public function key(): string { return 'mikrotik-packages'; }
    public function menuRoutes(): array { return ['packages.index']; }
    public function title(): string { return 'Paket Internet'; }
    public function icon(): string { return 'fa-box'; }

    /** Sama dengan PackageController::index — paket admin (reseller_id NULL), urut harga. */
    public function query(User $user, Request $request): Builder
    {
        return Package::with('regional')->withCount('customers')->whereNull('reseller_id');
    }

    public function defaultSort(): array { return ['price', 'asc']; }
    public function sortable(): array { return ['price' => 'Harga', 'name' => 'Nama', 'customers_count' => 'Jumlah pelanggan']; }
    public function searchable(): array { return ['name', 'type', 'price']; }

    private function regionalOptions(): \Closure
    {
        return fn () => Regional::active()->orderBy('name')->pluck('name', 'id')->all();
    }

    private function profileOptions(): \Closure
    {
        return fn () => PppoeProfile::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->pluck('name')
            ->mapWithKeys(fn ($n) => [$n => $n])->all();
    }

    public function filters(): array
    {
        return [
            // Web: paket regional terpilih + paket tanpa regional (berlaku semua).
            Field::make('regional_id', 'Regional')->type('select')->options($this->regionalOptions())
                ->apply(fn ($q, $v) => $q->where(fn ($w) => $w->where('packages.regional_id', (int) $v)->orWhereNull('packages.regional_id'))),
            $this->statusFilter(),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => Field::formatMoney($model->price) . ' / ' . (int) $model->billing_cycle . ' bln · ' . (self::TYPES[$model->type] ?? $model->type),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => ($model->regional?->name ?? 'Semua regional') . ' · ' . number_format((int) $model->customers_count, 0, ',', '.') . ' pelanggan'
                . ($model->is_official ? ' · Official' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('regional', 'Regional')->value(fn ($m) => $m->regional?->name),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('price', 'Harga')->money(),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('price', 'Harga')->money(),
            Field::make('billing_cycle', 'Siklus Tagihan (bulan)')->type('number'),
            Field::make('mikrotik_profile', 'Profile Mikrotik'),
            Field::make('speed_limit', 'Limit Kecepatan'),
            Field::make('regional', 'Regional')->value(fn ($m) => $m->regional?->name ?? 'Semua regional'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('is_official', 'Paket Official')->type('toggle'),
            Field::make('show_on_landing', 'Tampil di Landing Page')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan packages/create & edit.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Paket')->required()->max(100),
            Field::make('type', 'Tipe')->type('select')->required()->options(self::TYPES)->default('pppoe'),
            Field::make('price', 'Harga')->money()->required()->min(0),
            Field::make('billing_cycle', 'Siklus Tagihan (bulan)')->type('number')->required()->min(1)->default(1),
            Field::make('mikrotik_profile', 'Profile Mikrotik PPPoE')->type('select')->required()->options($this->profileOptions()),
            Field::make('regional_id', 'Regional')->type('select')->options($this->regionalOptions())
                ->help('Wajib kecuali paket official')->showIf('is_official', '!=', true),
            Field::make('speed_limit', 'Limit Kecepatan')->max(100)->placeholder('cth: 10M/10M'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
            Field::make('is_official', 'Paket Official (berlaku semua regional & reseller)')->type('toggle')->default(false),
            Field::make('show_on_landing', 'Tampil di Landing Page')->type('toggle')->default(false),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'packages.store',
            'update'  => 'packages.update',
            'destroy' => 'packages.destroy',
            'edit'    => 'packages.edit',
        ];
    }

    public function actions(): array
    {
        return [
            $this->bulkToggleAction('packages.bulk-action', 'Ubah status paket ini?'),
            Action::make('set-profile', 'Set Profile MikroTik')->route('packages.set-profile')->icon('fa-sliders')->tone('neutral')
                ->fields([
                    Field::make('mikrotik_profile', 'Profile MikroTik')->type('select')->options($this->profileOptions())
                        ->help('Kosongkan untuk melepas profile'),
                ]),
        ];
    }
}
