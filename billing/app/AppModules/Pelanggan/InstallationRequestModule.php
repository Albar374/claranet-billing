<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InstallationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Request Pemasangan (InstallationRequestController). Daftar + detail, hapus, aksi
 * pindahkan ke Pelanggan Pending (to-pending). Default menyembunyikan status "processed".
 * "Proses jadi Calon Pelanggan" (form prospects.create prefill) tetap di web.
 */
class InstallationRequestModule extends PelangganModule
{
    public const STATUS = ['pending' => 'Pending', 'processed' => 'Diproses', 'rejected' => 'Ditolak'];
    public const STATUS_TONE = ['pending' => 'warning', 'processed' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'installation-requests'; }
    public function menuRoutes(): array { return ['installation-requests.index']; }
    public function title(): string { return 'Request Pemasangan'; }
    public function icon(): string { return 'fa-file-signature'; }
    /** Tab bersama OnlineSignupModule ("Pendaftaran Online") — tab hanya muncul bila keduanya boleh dilihat. */
    public function tabLabel(): ?string { return 'Semua Request'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InstallationRequest::with(['package', 'creator']);
        if ($this->hidesByDefault($request, 'status')) {
            $q->where('status', '!=', 'processed');
        }

        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'address']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->whatsapp, $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => collect([$model->creator ? 'Sales: ' . $model->creator->name : null, $model->assigned_company ? 'Perusahaan ' . strtoupper($model->assigned_company) : null])->filter()->implode(' · ') ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        $photo = fn (?string $p) => $p ? asset('storage/' . $p) : null;

        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('nik', 'NIK'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null),
            Field::make('maps_pin', 'Titik Lokasi'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('assigned_company', 'Perusahaan Tujuan')->type('select')->options(['a' => 'Perusahaan A', 'b' => 'Perusahaan B']),
            Field::make('creator', 'Sales')->value(fn ($m) => $m->creator?->name),
            Field::make('id_card_photo', 'Foto KTP')->type('image')->value(fn ($m) => $photo($m->id_card_photo)),
            Field::make('house_photo', 'Foto Rumah')->type('image')->value(fn ($m) => $photo($m->house_photo)),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Masuk')->type('datetime'),
        ];
    }

    public function routes(): array
    {
        return ['destroy' => 'installation-requests.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('to-pending', 'Pindahkan ke Pelanggan Pending')->route('installation-requests.to-pending')->icon('fa-user-clock')->tone('primary')
                ->visible(fn ($m) => $m && $m->status !== 'processed')
                ->fields([
                    Field::make('company', 'Perusahaan Tujuan')->type('select')->required()->options(['a' => 'Perusahaan A', 'b' => 'Perusahaan B']),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
        ];
    }
}
