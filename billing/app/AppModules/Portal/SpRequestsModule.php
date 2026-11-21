<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\ProspectCustomer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Riwayat Request (requests): semua calon pelanggan (ProspectCustomer) atas nama sales ini
 * (sales_id), urut terbaru, filter status sama dengan web. Hanya baca.
 * Staf bersama: gabung DB A & B (companies() → CompanyMerge, sama dengan web).
 */
class SpRequestsModule extends SalesBase
{
    /** Label web sales_portal/requests.blade.php. */
    public const STATUS = ['pending' => 'Pending', 'on_hold' => 'Pending', 'approved' => 'Disetujui', 'ticketed' => 'Tiket Dibuat',
        'in_progress' => 'Dikerjakan', 'activated' => 'Terpasang', 'rejected' => 'Ditolak'];
    public const STATUS_TONE = ['pending' => 'warning', 'on_hold' => 'warning', 'approved' => 'info', 'ticketed' => 'info',
        'in_progress' => 'info', 'activated' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'sp-requests'; }
    public function menuRoutes(): array { return ['salesportal.requests.index']; }
    public function title(): string { return 'Riwayat Request'; }
    public function icon(): string { return 'fa-clock-rotate-left'; }

    public function companies(User $user): array { return self::mergedConnections(); }

    protected function base(User $user, Request $request): Builder
    {
        $q = ProspectCustomer::with(['package', 'zone'])->where('prospect_customers.sales_id', $user->id);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function query(User $user, Request $request): Builder
    {
        return $this->base($user, $request);
    }

    public function searchable(): array { return ['name', 'whatsapp', 'address']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')
            ->options(['pending' => 'Pending', 'approved' => 'Disetujui', 'activated' => 'Terpasang', 'rejected' => 'Ditolak'])];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->whatsapp, $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => collect([$model->zone?->name, Field::formatDate($model->created_at)])->filter()->implode(' · ') ?: null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($m->latitude, $m->longitude)),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('suggested_customer_id', 'ID Pelanggan'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
        ];
    }
}
