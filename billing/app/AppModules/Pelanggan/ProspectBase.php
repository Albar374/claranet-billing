<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Field;
use App\Models\Addon;
use App\Models\ProspectCustomer;
use App\Models\Regional;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis Calon Pelanggan / Pelanggan Pending / Antrian Pelanggan Baru (ProspectCustomerController):
 * ketiganya tabel prospect_customers dengan status berbeda.
 */
abstract class ProspectBase extends PelangganModule
{
    public const STATUS = [
        'pending' => 'Calon', 'on_hold' => 'Pending', 'approved' => 'Antrian', 'ticketed' => 'Tiket Dibuat',
        'in_progress' => 'Dikerjakan', 'activated' => 'Aktif', 'rejected' => 'Ditolak',
    ];
    public const STATUS_TONE = [
        'pending' => 'warning', 'on_hold' => 'neutral', 'approved' => 'info', 'ticketed' => 'info',
        'in_progress' => 'info', 'activated' => 'success', 'rejected' => 'danger',
    ];

    /** Pencarian web: nama, WhatsApp, email (antrian: nama & WhatsApp). */
    protected function applySearch(Builder $q, string $search, bool $withEmail = true): void
    {
        if ($search === '') return;
        $q->where(function ($w) use ($search, $withEmail) {
            $w->where('name', 'like', "%{$search}%")->orWhere('whatsapp', 'like', "%{$search}%");
            if ($withEmail) $w->orWhere('email', 'like', "%{$search}%");
        });
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'name' => 'Nama']; }

    public function filters(): array
    {
        return [
            Field::make('zone_id', 'Zona')->type('select')->options($this->activeZoneOptions()),
            Field::make('package_id', 'Paket')->type('select')->options($this->ispPackageOptions()),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->whatsapp, $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => collect([$model->zone?->name, $model->sales_display ? 'Sales: ' . $model->sales_display : null])->filter()->implode(' · ') ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('id_card', 'No. KTP'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('installation_address', 'Alamat Instalasi')->type('textarea'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('regional', 'Regional')->value(fn ($m) => $m->regional?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package_id)
                ->display(fn ($v, $m) => $m?->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : '-'),
            Field::make('addons', 'Addon')->value(fn ($m) => $m->addon_ids ?: [])
                ->display(fn ($v) => $v ? Addon::whereIn('id', $v)->pluck('name')->implode(', ') : '-'),
            Field::make('tax_enabled', 'PPN')->type('toggle'),
            Field::make('invoice_due_days', 'Jatuh Tempo Invoice (hari)')->type('number'),
            Field::make('sales', 'Sales')->value(fn ($m) => $m->sales_display),
            Field::make('suggested_customer_id', 'ID Pelanggan (rencana)'),
            Field::make('connection_type', 'Tipe Koneksi')->type('select')->options(['pppoe' => 'PPPoE', 'static' => 'IP Static']),
            Field::make('pppoe_username', 'PPPoE Username'),
            Field::make('technician', 'Teknisi')->value(fn ($m) => $m->technician?->name),
            Field::make('location', 'Lokasi')->type('location')
                ->value(fn ($m) => $m->latitude && $m->longitude ? ['lat' => (float) $m->latitude, 'lng' => (float) $m->longitude] : null)
                ->display(fn ($v, $m) => $v ? number_format($v['lat'], 6) . ', ' . number_format($v['lng'], 6) : ($m?->maps_url ?: '-')),
            Field::make('maps_url', 'Link Google Maps')->type('url'),
            Field::make('id_card_photo_url', 'Foto KTP')->type('image'),
            Field::make('house_photo_url', 'Foto Rumah')->type('image'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_by_name', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('approved_by_name', 'Di-approve oleh')->value(fn ($m) => $m->approvedBy?->name),
            Field::make('approved_at', 'Di-approve')->type('datetime'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $model->loadMissing(['zone', 'regional', 'package', 'sales', 'technician', 'createdBy', 'approvedBy']);
        return parent::detail($model);
    }

    /** Field form prospects/create.blade.php & edit.blade.php (ProspectCustomerController::prospectRules). */
    protected function prospectFormFields(bool $strictCreate = true): array
    {
        return [
            Field::make('name', 'Nama Lengkap')->required()->max(150),
            Field::make('email', 'Email')->type('email')->max(100),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->required($strictCreate)->max(20),
            Field::make('id_card', 'No. KTP')->max(30),
            Field::make('sales_id', 'Sales (user terdaftar)')->type('select')->options($this->userOptions()),
            Field::make('sales_name', 'Nama Sales (manual)')->max(150),
            Field::make('id_card_photo', 'Foto KTP')->type('image'),
            Field::make('house_photo', 'Foto Rumah')->type('image'),
            Field::make('address', 'Alamat')->type('textarea')->required(),
            Field::make('regional_id', 'Regional')->type('select')
                ->options(fn () => Regional::active()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('zone_id', 'Zona')->type('select')->required($strictCreate)->options($this->activeZoneOptions()),
            Field::make('package_id', 'Paket Internet')->type('select')->required($strictCreate)->options($this->ispPackageOptions()),
            Field::make('invoice_due_days', 'Jatuh Tempo Invoice (hari)')->type('number')->min(1)->max(60),
            Field::make('tax_enabled', 'Aktifkan PPN')->type('toggle')->default(false),
            Field::make('addon_ids', 'Addon')->type('multiselect')
                ->options(fn () => Addon::active()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                ->value(fn ($m) => array_values(array_map('intval', $m->addon_ids ?: []))),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('maps_url', 'Link Google Maps')->type('url')->max(2048),
            Field::make('latitude', 'Latitude')->type('number')->required($strictCreate)->min(-90)->max(90),
            Field::make('longitude', 'Longitude')->type('number')->required($strictCreate)->min(-180)->max(180),
        ];
    }

    protected static function baseQuery(string $status): Builder
    {
        return ProspectCustomer::with(['zone', 'package', 'createdBy', 'sales'])->where('status', $status);
    }
}
