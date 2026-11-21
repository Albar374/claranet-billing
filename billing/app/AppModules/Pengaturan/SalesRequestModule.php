<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\InstallationRequest;
use App\Models\Package;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Akun → Sales (TeknisiPortalController::salesRequests*, konteks admin): request
 * pelanggan milik user yang login + kirim request baru (sales.requests.store). Link form publik
 * (sales_token) tetap di web. Simpan di web memakai permission Request Pemasangan
 * (alias CheckMenuAccess: sales.requests → installation-requests.index, wajib akses Edit).
 */
class SalesRequestModule extends PengaturanModule
{
    public const STATUS = ['pending' => 'Pending', 'processed' => 'Diproses', 'rejected' => 'Ditolak'];
    public const STATUS_TONE = ['pending' => 'warning', 'processed' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'sales-requests'; }
    public function menuRoutes(): array { return ['sales.requests.index']; }
    public function title(): string { return 'Sales'; }
    public function icon(): string { return 'fa-handshake'; }

    public function canWrite(User $user): bool
    {
        return StaffApiController::canEdit($user, 'installation-requests.index');
    }

    /** Sama dengan salesRequests: hanya request buatan user ini, terbaru dulu. */
    public function query(User $user, Request $request): Builder
    {
        return InstallationRequest::query()->with('package')->where('created_by', $user->id);
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function searchable(): array { return ['name', 'whatsapp', 'address']; }
    public function filters(): array { return [Field::make('status', 'Status')->type('select')->options(self::STATUS)]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => trim(($model->package?->name ?? '-') . ' · ' . $model->whatsapp),
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => $model->created_at ? Field::formatDate($model->created_at) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('nik', 'NIK'),
            Field::make('email', 'Email')->type('email'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('location', 'Lokasi')->type('location')->value(fn ($m) => $m->maps_pin),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            $this->imageField('house_photo', 'Foto Rumah'),
            $this->imageField('id_card_photo', 'Foto KTP'),
            Field::make('created_at', 'Dikirim')->type('datetime'),
        ];
    }

    /** Input sama dengan form web sales-request-create (lokasi → latitude/longitude). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Calon Pelanggan')->required()->max(150),
            Field::make('whatsapp', 'WhatsApp')->type('phone')->required()->max(30)->placeholder('08xxxxxxxxxx'),
            Field::make('nik', 'NIK')->required()->max(20),
            Field::make('email', 'Email')->type('email')->required()->max(150),
            Field::make('address', 'Alamat')->type('textarea')->required()->max(500),
            Field::make('package_id', 'Paket Internet')->type('select')->required()
                ->options(fn () => Package::where('is_active', true)->orderBy('name')->get()
                    ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' — ' . Field::formatMoney($p->price)])->all()),
            Field::make('location', 'Pin Lokasi')->type('location')->required()->input('latitude')->help('Ambil dari GPS atau isi "latitude,longitude"'),
            $this->imageField('house_photo', 'Foto Rumah')->help('Maks. 5 MB'),
            $this->imageField('id_card_photo', 'Foto KTP')->help('Maks. 5 MB'),
            Field::make('notes', 'Catatan')->type('textarea')->max(500),
        ];
    }

    /** "lat,lng" aplikasi → input latitude & longitude web. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = parent::toWebInput($data, $mode, $model);
        unset($input['latitude']);
        if (array_key_exists('location', $data)) {
            $v = $data['location'];
            [$lat, $lng] = is_array($v) ? [$v['lat'] ?? $v['latitude'] ?? $v[0] ?? '', $v['lng'] ?? $v['longitude'] ?? $v[1] ?? '']
                : array_pad(array_map('trim', explode(',', (string) $v)), 2, '');
            $input['latitude'] = (string) $lat;
            $input['longitude'] = (string) $lng;
        }
        return $input;
    }

    public function routes(): array
    {
        return ['store' => 'sales.requests.store', 'show' => 'sales.requests.show'];
    }
}
