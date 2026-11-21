<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\PppoeProfile;
use App\Models\User;
use App\Services\IsolirSyncService;
use App\Services\OfficialPackageSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Paket → Profile Mikrotik (ResellerPaketController::profileIndex dkk).
 * Daftar = profile sistem (ISOLIR + profile paket Official, read-only) + profile milik reseller.
 * Tambah/ubah/hapus lewat permintaan approval admin. Aksi "Sinkron ke MikroTik" (profileSync)
 * menghubungi router reseller → tidak dibuat native (tetap di web).
 */
class ProfileModule extends PackageModule
{
    public function key(): string { return 'reseller-profiles'; }
    public function menuRoutes(): array { return ['reseller.paket.profile.index']; }
    public function title(): string { return 'Profile Mikrotik'; }
    public function icon(): string { return 'fa-sliders'; }

    protected function entityType(): string { return 'profile'; }

    /** Id profile sistem yang ikut tampil di web. */
    protected function systemIds(): array
    {
        $ids = app(OfficialPackageSyncService::class)->officialProfiles()->pluck('id')->all();
        if ($iso = app(IsolirSyncService::class)->getIsolirProfile()) $ids[] = $iso->id;
        return $ids;
    }

    public function query(User $user, Request $request): Builder
    {
        $rid = $this->rid($user);
        $sys = $this->systemIds();
        return PppoeProfile::where(fn ($w) => $w->where('reseller_id', $rid)->when($sys, fn ($o) => $o->orWhereIn('id', $sys)))
            ->orderByRaw('CASE WHEN reseller_id IS NULL THEN 0 ELSE 1 END')->orderBy('name');
    }

    public function searchable(): array { return ['name', 'remote_address', 'description']; }

    public function filters(): array
    {
        return [
            Field::make('source', 'Sumber')->type('select')->options(['own' => 'Milik Saya', 'system' => 'Sistem / Official'])
                ->apply(fn ($q, $v) => $v === 'system' ? $q->whereNull('reseller_id') : $q->whereNotNull('reseller_id')),
            self::statusFilter(),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => '↑ ' . $m->rate_limit_up . ' / ↓ ' . $m->rate_limit_down . ($m->remote_address ? ' · ' . $m->remote_address : ''),
            'badge'    => $this->own($m) ? self::activeBadge((bool) $m->is_active) : ['label' => 'Sistem', 'tone' => 'info'],
            'meta'     => $this->pendingLabel($m) ?? $m->description,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Profile'),
            Field::make('rate_limit_up', 'Upload'),
            Field::make('rate_limit_down', 'Download'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return array_merge(
            [Field::make('source', 'Sumber')->value(fn ($m) => $this->own($m) ? 'Milik Saya' : 'Sistem / Official (admin)')],
            $this->formFields(),
            [Field::make('pending', 'Status Permintaan')->value(fn ($m) => $this->pendingLabel($m))],
        );
    }

    /**
     * Modal profile-index (profileRules). Web: saat tambah field burst/limit/address/timeout wajib
     * (strict), saat edit opsional — di skema ditandai lewat help (satu field per key).
     */
    public function formFields(): array
    {
        $strict = 'Wajib saat tambah';
        return [
            Field::make('name', 'Nama Profile')->required()->max(100),
            Field::make('rate_limit_up', 'Rate Limit Upload')->required()->max(30)->placeholder('cth: 10M'),
            Field::make('rate_limit_down', 'Rate Limit Download')->required()->max(30)->placeholder('cth: 20M'),
            Field::make('burst_limit_up', 'Burst Limit Upload')->max(30)->help($strict),
            Field::make('burst_limit_down', 'Burst Limit Download')->max(30)->help($strict),
            Field::make('burst_threshold_up', 'Burst Threshold Upload')->max(30)->help($strict),
            Field::make('burst_threshold_down', 'Burst Threshold Download')->max(30)->help($strict),
            Field::make('burst_time', 'Burst Time')->max(20)->help($strict),
            Field::make('priority', 'Prioritas')->type('number')->min(1)->max(8)->default(8)->help($strict),
            Field::make('limit_at_up', 'Limit At Upload')->max(30)->help($strict),
            Field::make('limit_at_down', 'Limit At Download')->max(30)->help($strict),
            Field::make('local_address', 'Local Address')->max(45)->help($strict),
            Field::make('remote_address', 'Remote Address / Pool')->max(100)->help($strict),
            Field::make('dns_1', 'DNS 1')->max(45)->help('Kosong = 103.250.14.251'),
            Field::make('dns_2', 'DNS 2')->max(45)->help('Kosong = 103.250.14.252'),
            Field::make('session_timeout', 'Session Timeout')->max(30)->help($strict),
            Field::make('idle_timeout', 'Idle Timeout')->max(30)->help($strict),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.paket.profile.store', 'update' => 'reseller.paket.profile.update', 'destroy' => 'reseller.paket.profile.destroy'];
    }
}
