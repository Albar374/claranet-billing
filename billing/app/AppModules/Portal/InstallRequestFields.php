<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InstallationRequest;
use App\Models\Package;
use Illuminate\Database\Eloquent\Model;

/**
 * Bagian bersama Request Pemasangan (InstallationRequest) milik sales/teknisi: status, baris,
 * detail, field form (lokasi GPS → latitude/longitude, foto rumah & KTP).
 */
trait InstallRequestFields
{
    public static array $REQ_STATUS = ['pending' => 'Menunggu', 'processed' => 'Diproses', 'rejected' => 'Ditolak'];
    public static array $REQ_TONE = ['pending' => 'warning', 'processed' => 'info', 'rejected' => 'danger'];

    protected function requestRow(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->whatsapp, $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => self::badgeOf(self::$REQ_STATUS, self::$REQ_TONE, $model->status),
            'meta'     => collect([$model->address, Field::formatDate($model->created_at)])->filter()->implode(' · '),
        ];
    }

    protected function requestDetailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('nik', 'NIK'),
            Field::make('email', 'Email')->type('email'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => ($p = self::pin($m->maps_pin)) && $p[0] !== null ? self::latLng($p[0], $p[1]) : null),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null),
            Field::make('status', 'Status')->type('select')->options(self::$REQ_STATUS)->badge(self::$REQ_TONE),
            Field::make('house_photo', 'Foto Rumah')->type('image')->value(fn ($m) => self::photo($m->house_photo)),
            Field::make('id_card_photo', 'Foto KTP')->type('image')->value(fn ($m) => self::photo($m->id_card_photo)),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Field form (nama input = form web sales-request / install-request). */
    protected function requestFormFields(\Closure $packages, bool $nikRequired): array
    {
        return [
            Field::make('name', 'Nama Lengkap')->required()->max(150),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->required()->max(30),
            Field::make('nik', 'NIK')->required($nikRequired)->max(20),
            Field::make('email', 'Email')->type('email')->required($nikRequired)->max(150),
            Field::make('address', 'Alamat')->type('textarea')->required()->max(500),
            Field::make('package_id', 'Paket Internet')->type('select')->required()->options($packages),
            Field::make('location', 'Titik Lokasi')->type('location')->required()->help('Pin lokasi rumah (GPS)')
                ->value(fn ($m) => ($p = self::pin($m->maps_pin)) && $p[0] !== null ? self::latLng($p[0], $p[1]) : null),
            Field::make('house_photo', 'Foto Rumah')->type('image')->help('Opsional, maks 5 MB'),
            Field::make('id_card_photo', 'Foto KTP')->type('image')->help('Opsional, maks 5 MB'),
            Field::make('notes', 'Catatan')->type('textarea')->max(500),
        ];
    }

    /** Lokasi aplikasi → latitude/longitude web. */
    protected function withLocation(array $input, array $data): array
    {
        unset($input['location']);
        if (array_key_exists('location', $data)) {
            [$lat, $lng] = self::parseLocation($data['location']);
            $input['latitude'] = $lat;
            $input['longitude'] = $lng;
        }
        return $input;
    }

    protected static function packageOptions(bool $paidOnly): \Closure
    {
        return fn () => Package::where('is_active', true)
            ->when($paidOnly, fn ($q) => $q->whereNull('reseller_id')->where('price', '>', 0))
            ->orderBy('name')->get(['id', 'name', 'price'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' · ' . Field::formatMoney($p->price)])->all();
    }
}
