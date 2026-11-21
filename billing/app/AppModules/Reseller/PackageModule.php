<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PaketChangeRequest;
use App\Models\PppoeProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Paket → Paket Internet (ResellerPaketController::packageIndex dkk).
 * Daftar = paket milik reseller (tidak hidden) + paket Official admin (read-only). Tambah/ubah/hapus
 * TIDAK langsung: web membuat permintaan (PaketChangeRequest) untuk disetujui admin.
 */
class PackageModule extends ResellerModule
{
    public const TYPES = ['pppoe' => 'PPPoE', 'static' => 'Static', 'hotspot' => 'Hotspot'];

    public function key(): string { return 'reseller-packages'; }
    public function menuRoutes(): array { return ['reseller.paket.package.index']; }
    public function title(): string { return 'Paket Internet'; }
    public function icon(): string { return 'fa-wifi'; }

    /** Jenis entitas PaketChangeRequest modul ini. */
    protected function entityType(): string { return 'package'; }

    public function query(User $user, Request $request): Builder
    {
        $rid = $this->rid($user);
        return Package::where(fn ($w) => $w->where(fn ($o) => $o->where('reseller_id', $rid)->where('is_hidden', false))
                ->orWhere(fn ($o) => $o->whereNull('reseller_id')->where('is_official', true)->where('is_active', true)->where('is_hidden', false)))
            // Paket milik sendiri dulu (seperti tabel atas di web), lalu Official; urut harga.
            ->orderByRaw('CASE WHEN reseller_id IS NULL THEN 1 ELSE 0 END')->orderBy('price');
    }

    public function searchable(): array { return ['name', 'description']; }

    public function filters(): array
    {
        return [
            Field::make('source', 'Sumber')->type('select')->options(['own' => 'Paket Saya', 'official' => 'Paket Official'])
                ->apply(fn ($q, $v) => $v === 'official' ? $q->whereNull('reseller_id') : $q->whereNotNull('reseller_id')),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
        ];
    }

    /** Permintaan pending per entity_id (indikator "menunggu persetujuan" seperti pendingMap web). */
    private ?\Illuminate\Support\Collection $pendingMap = null;

    protected function pendingFor(Model $m): ?PaketChangeRequest
    {
        $this->pendingMap ??= PaketChangeRequest::where('reseller_id', $this->rid())->where('entity_type', $this->entityType())
            ->where('status', 'pending')->whereNotNull('entity_id')->get()->keyBy('entity_id');
        return $this->pendingMap[$m->id] ?? null;
    }

    protected function pendingLabel(Model $m): ?string
    {
        $p = $this->pendingFor($m);
        if (!$p) return null;
        return 'Menunggu persetujuan ' . match ($p->action) { 'update' => 'edit', 'delete' => 'hapus', default => $p->action };
    }

    protected function own(Model $m): bool
    {
        return $m->reseller_id !== null && (int) $m->reseller_id === $this->rid();
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => Field::formatMoney($m->price) . '/' . ((int) $m->billing_cycle > 1 ? $m->billing_cycle . ' bln' : 'bln') . ' · ' . (self::TYPES[$m->type] ?? $m->type),
            'badge'    => $this->own($m) ? self::activeBadge((bool) $m->is_active) : ['label' => 'Official', 'tone' => 'info'],
            'meta'     => $this->pendingLabel($m) ?? ($m->speed_limit ?: $m->mikrotik_profile),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Paket'),
            Field::make('price', 'Harga')->money(),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('source', 'Sumber')->value(fn ($m) => $this->own($m) ? 'Paket Saya' : 'Paket Official (admin)'),
            Field::make('name', 'Nama Paket'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('price', 'Harga')->money(),
            Field::make('billing_cycle', 'Siklus Tagihan (bulan)')->type('number'),
            Field::make('mikrotik_profile', 'Profile Mikrotik'),
            Field::make('speed_limit', 'Kecepatan'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('pending', 'Status Permintaan')->value(fn ($m) => $this->pendingLabel($m)),
            Field::make('customers', 'Pelanggan Saya')->type('number')
                ->value(fn ($m) => Customer::where('reseller_id', $this->rid())->where('package_id', $m->id)->count()),
        ];
    }

    /** Modal package-index (packageRules). Profile Mikrotik dari profile aktif milik reseller. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Paket')->required()->max(150),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('type', 'Tipe')->type('select')->required()->options(self::TYPES)->default('pppoe'),
            Field::make('price', 'Harga')->money()->required()->min(0),
            Field::make('billing_cycle', 'Siklus Tagihan (bulan)')->type('number')->required()->min(1)->default(1),
            Field::make('mikrotik_profile', 'Profile Mikrotik')->type('select')
                ->options(fn () => PppoeProfile::where('reseller_id', $this->rid())->where('is_active', true)->orderBy('name')->pluck('name', 'name')->all()),
            Field::make('speed_limit', 'Kecepatan')->max(100)->placeholder('cth: 10 Mbps'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.paket.package.store', 'update' => 'reseller.paket.package.update', 'destroy' => 'reseller.paket.package.destroy'];
    }

    /** Paket Official read-only; paket dengan permintaan pending tidak bisa diajukan ulang. */
    public function allows(string $ability, Model $m): bool
    {
        return $this->own($m) && !$this->pendingFor($m);
    }
}
