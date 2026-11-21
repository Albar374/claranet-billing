<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\PppoeProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Paket → Paket Internet (KemitraanPaketController::package*). Paket milik reseller,
 * filter reseller/status/tipe, cari nama/deskripsi/speed/profile/reseller. CRUD lewat
 * kemitraan.paket.package.* (hapus ditolak web bila masih dipakai).
 */
class ResellerPackageModule extends KemitraanModule
{
    public const TYPES = ['pppoe' => 'PPPoE', 'static' => 'Static IP', 'hotspot' => 'Hotspot'];

    public function key(): string { return 'kemitraan-packages'; }
    public function menuRoutes(): array { return ['kemitraan.paket.package.index']; }
    public function title(): string { return 'Paket Internet Reseller'; }
    public function icon(): string { return 'fa-wifi'; }

    public function query(User $user, Request $request): Builder
    {
        $q = Package::with('reseller')->whereNotNull('reseller_id')->withCount('customers');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")
                ->orWhere('speed_limit', 'like', "%{$s}%")->orWhere('mikrotik_profile', 'like', "%{$s}%")
                ->orWhereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$s}%")));
        }
        // Web: urut reseller lalu harga.
        return $q->orderBy('reseller_id')->orderBy('price');
    }

    public function searchable(): array { return ['name']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['price' => 'Harga', 'name' => 'Nama', 'customers_count' => 'Jumlah pelanggan']; }

    public function filters(): array
    {
        return [
            $this->resellerFilter(),
            $this->statusFilter(),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => Field::formatMoney($m->price) . ' / ' . (int) $m->billing_cycle . ' bln · ' . (self::TYPES[$m->type] ?? $m->type),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => collect([$m->reseller?->name, number_format((int) $m->customers_count, 0, ',', '.') . ' pelanggan', $m->is_hidden ? 'Tersembunyi' : null])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('price', 'Harga')->money(),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('price', 'Harga')->money(),
            Field::make('billing_cycle', 'Siklus Tagihan (bulan)')->type('number'),
            Field::make('speed_limit', 'Kecepatan'),
            Field::make('mikrotik_profile', 'Profile MikroTik'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('is_hidden', 'Disembunyikan')->type('toggle'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
        ];
    }

    /** Statistik packageShow (pelanggan, isolir, invoice, pendapatan). */
    public function detail(Model $m): array
    {
        $c = Customer::where('package_id', $m->id);
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [['title' => 'Statistik', 'fields' => [
            self::line('Pelanggan', (clone $c)->count()),
            self::line('Aktif', (clone $c)->where('status', 'active')->count()),
            self::line('Isolir', (clone $c)->where('service_status', 'isolir')->count()),
            self::line('Invoice', Invoice::where('package_id', $m->id)->count()),
            self::money('Pendapatan (lunas)', Invoice::where('package_id', $m->id)->where('status', 'paid')->sum('total_amount')),
        ]]]];
    }

    /** Modal paket di kemitraan/paket/package-index.blade.php (packageRules). */
    public function formFields(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->required()->options($this->resellerOptions()),
            Field::make('name', 'Nama Paket')->required()->max(150),
            Field::make('type', 'Tipe')->type('select')->required()->options(self::TYPES)->default('pppoe'),
            Field::make('price', 'Harga')->money()->required()->min(0),
            Field::make('billing_cycle', 'Siklus Tagihan (bulan)')->type('number')->required()->min(1)->default(1),
            Field::make('mikrotik_profile', 'Profile MikroTik')->type('select')
                ->options(fn () => PppoeProfile::with('reseller:id,name')->whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->get()
                    ->mapWithKeys(fn ($p) => [$p->name => $p->name . ' · ' . ($p->reseller?->name ?? '-')])->all())
                ->help('Profile milik reseller terpilih'),
            Field::make('speed_limit', 'Kecepatan')->max(100)->placeholder('cth: 20M/20M'),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
            Field::make('is_hidden', 'Sembunyikan dari pelanggan')->type('toggle')->default(false),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.paket.package.store',
            'update'  => 'kemitraan.paket.package.update',
            'destroy' => 'kemitraan.paket.package.destroy',
        ];
    }
}
