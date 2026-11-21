<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\PppoeProfile;
use App\Models\User;
use App\Services\IsolirSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Paket → Profile Mikrotik (KemitraanPaketController::profile*). Profile PPPoE milik
 * reseller; CRUD lewat kemitraan.paket.profile.* (web auto-sync ke MikroTik reseller), aksi global
 * sinkron ke MikroTik reseller. Profile ISOLIR (sistem) tidak bisa dihapus.
 */
class ResellerProfileModule extends KemitraanModule
{
    public function key(): string { return 'kemitraan-profiles'; }
    public function menuRoutes(): array { return ['kemitraan.paket.profile.index']; }
    public function title(): string { return 'Profile Mikrotik Reseller'; }
    public function icon(): string { return 'fa-sliders'; }

    public function query(User $user, Request $request): Builder
    {
        $q = PppoeProfile::with('reseller')->whereNotNull('reseller_id');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('rate_limit_up', 'like', "%{$s}%")
                ->orWhere('rate_limit_down', 'like', "%{$s}%")->orWhere('remote_address', 'like', "%{$s}%")
                ->orWhere('description', 'like', "%{$s}%")->orWhereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$s}%")));
        }
        return $q->orderBy('reseller_id')->orderBy('name');
    }

    public function searchable(): array { return ['name']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }

    public function filters(): array
    {
        return [$this->resellerFilter(), $this->statusFilter()];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => '↑ ' . $m->rate_limit_up . ' / ↓ ' . $m->rate_limit_down . ($m->remote_address ? ' · ' . $m->remote_address : ''),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => $m->reseller?->name,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Profile'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('rate_limit_up', 'Upload'),
            Field::make('rate_limit_down', 'Download'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return array_merge(
            [Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name)],
            array_map(fn (Field $f) => $f->key() === 'reseller_id' ? $f->hidden() : $f, $this->formFields()),
        );
    }

    /** Modal profile di kemitraan/paket/profile-index.blade.php (profileRules). */
    public function formFields(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->required()->options($this->resellerOptions()),
            Field::make('name', 'Nama Profile')->required()->max(100),
            Field::make('rate_limit_up', 'Rate Limit Upload')->required()->max(30)->placeholder('cth: 10M'),
            Field::make('rate_limit_down', 'Rate Limit Download')->required()->max(30)->placeholder('cth: 20M'),
            Field::make('burst_limit_up', 'Burst Limit Upload')->max(30),
            Field::make('burst_limit_down', 'Burst Limit Download')->max(30),
            Field::make('burst_threshold_up', 'Burst Threshold Upload')->max(30),
            Field::make('burst_threshold_down', 'Burst Threshold Download')->max(30),
            Field::make('burst_time', 'Burst Time')->max(20),
            Field::make('priority', 'Prioritas')->type('number')->min(1)->max(8),
            Field::make('limit_at_up', 'Limit At Upload')->max(30),
            Field::make('limit_at_down', 'Limit At Download')->max(30),
            Field::make('local_address', 'Local Address')->max(45),
            Field::make('remote_address', 'Remote Address / Pool')->max(100),
            Field::make('dns_1', 'DNS 1')->max(45)->help('Kosong = 103.250.14.251'),
            Field::make('dns_2', 'DNS 2')->max(45)->help('Kosong = 103.250.14.252'),
            Field::make('session_timeout', 'Session Timeout')->max(30),
            Field::make('idle_timeout', 'Idle Timeout')->max(30),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.paket.profile.store',
            'update'  => 'kemitraan.paket.profile.update',
            'destroy' => 'kemitraan.paket.profile.destroy',
        ];
    }

    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete' || !IsolirSyncService::isIsolirName($m->name);
    }

    public function actions(): array
    {
        return [
            Action::make('sync', 'Sinkron ke MikroTik')->route('kemitraan.paket.profile.sync')->icon('fa-rotate')->tone('neutral')->global()
                ->fields([Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())->help('Kosong = semua reseller aktif')])
                ->confirm('Kirim profile & pool (termasuk ISOLIR) ke MikroTik reseller?'),
        ];
    }
}
