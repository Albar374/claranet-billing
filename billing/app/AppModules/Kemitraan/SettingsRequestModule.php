<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\ResellerSettingsRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Request → Request Update Akun (KemitraanController::settingsRequest*). Permintaan
 * reseller mengubah data akun (nama, kontak, rekening, PKS, logo). Setujui = terapkan, atau tolak.
 */
class SettingsRequestModule extends KemitraanModule
{
    public const LABELS = [
        'name' => 'Nama', 'owner_name' => 'Pemilik', 'phone' => 'Telepon', 'whatsapp' => 'WhatsApp', 'email' => 'Email',
        'address' => 'Alamat', 'bank_name' => 'Bank', 'bank_account' => 'No. Rekening', 'bank_account_name' => 'Atas Nama',
        'nik' => 'NIK', 'npwp' => 'NPWP', 'pks_file' => 'File PKS', 'logo_file' => 'Logo',
    ];

    public function key(): string { return 'kemitraan-settings-requests'; }
    public function menuRoutes(): array { return ['kemitraan.settings-requests']; }
    public function title(): string { return 'Request Update Akun'; }
    public function icon(): string { return 'fa-gear'; }

    public function query(User $user, Request $request): Builder
    {
        return self::scopeSafeReseller(ResellerSettingsRequest::with(['reseller', 'reviewer']));
    }

    public function sortable(): array { return ['created_at' => 'Terbaru']; }

    public function filters(): array
    {
        return [$this->resellerFilter(), $this->requestStatusFilter()];
    }

    public function row(Model $m): array
    {
        $keys = array_keys((array) $m->new_data);
        $files = array_keys(array_filter((array) $m->pending_files));
        $changed = collect(array_merge($keys, $files))->map(fn ($k) => self::LABELS[$k] ?? $k)->implode(', ');
        return [
            'id'       => $m->id,
            'title'    => $m->reseller?->name ?? 'Reseller #' . $m->reseller_id,
            'subtitle' => $changed !== '' ? 'Ubah: ' . $changed : null,
            'badge'    => self::reqBadge($m->status),
            'meta'     => Field::formatDate($m->created_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
            Field::make('admin_notes', 'Catatan Admin')->type('textarea'),
            Field::make('reviewer', 'Direview oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Direview')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $old = (array) $m->old_data;
        $lines = [];
        foreach ((array) $m->new_data as $k => $v) {
            $lines[] = self::line(self::LABELS[$k] ?? $k, $v, (($old[$k] ?? null) ?: '-') . ' → ' . ($v ?: '-'));
        }
        foreach (array_filter((array) $m->pending_files) as $k => $path) {
            $lines[] = self::line(self::LABELS[$k] ?? $k, asset('storage/' . $path), 'File baru diunggah');
        }
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [['title' => 'Perubahan (Lama → Baru)', 'fields' => $lines]]];
    }

    public function actions(): array
    {
        return [
            $this->reviewAction('approve', 'Setujui', 'kemitraan.settings-requests.approve', 'success', 'fa-check', 'Setujui & terapkan perubahan akun reseller ini?'),
            $this->reviewAction('reject', 'Tolak', 'kemitraan.settings-requests.reject', 'danger', 'fa-xmark', 'Tolak permintaan ini?'),
        ];
    }
}
