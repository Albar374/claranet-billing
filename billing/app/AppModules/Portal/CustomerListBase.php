<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Bagian bersama daftar pelanggan portal (sales / teknisi-sales / vendor): baris & detail pelanggan.
 */
trait CustomerListBase
{
    public static array $CUST_STATUS = ['active' => 'Aktif', 'inactive' => 'Nonaktif', 'off_sementara' => 'Off Sementara', 'pending' => 'Pending'];
    public static array $CUST_TONE = ['active' => 'success', 'inactive' => 'neutral', 'off_sementara' => 'warning', 'pending' => 'warning'];

    protected function customerRow(Model $c): array
    {
        $badge = $c->service_status === 'isolir' ? ['label' => 'Isolir', 'tone' => 'danger'] : self::badgeOf(self::$CUST_STATUS, self::$CUST_TONE, $c->status);
        return [
            'id'       => $c->id,
            'title'    => $c->name,
            'subtitle' => collect([$c->customer_id, $c->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => $badge,
            'meta'     => collect([$c->zone?->name, $c->join_date ? 'Bergabung ' . Field::formatDate($c->join_date, 'date') : null])->filter()->implode(' · ') ?: null,
        ];
    }

    protected function customerFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($m->latitude, $m->longitude)),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('status', 'Status')->type('select')->options(self::$CUST_STATUS)->badge(self::$CUST_TONE),
            Field::make('service_status', 'Status Layanan'),
            Field::make('join_date', 'Tanggal Bergabung')->type('date'),
        ];
    }
}
