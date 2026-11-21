<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Pengaturan → Pengaturan Umum (ResellerPortalController::settings/settingsSave).
 * Satu baris = akun reseller. Perubahan TIDAK langsung: web membuat permohonan (ResellerSettingsRequest)
 * untuk disetujui admin; selama masih ada permohonan pending, aksi ubah disembunyikan (form web inert).
 */
class SettingsModule extends ResellerModule
{
    public function key(): string { return 'reseller-settings'; }
    public function menuRoutes(): array { return ['reseller.settings']; }
    public function title(): string { return 'Pengaturan Umum'; }
    public function icon(): string { return 'fa-sliders'; }

    public function query(User $user, Request $request): Builder
    {
        return Reseller::whereKey($this->rid($user));
    }

    private static function pending(Model $m)
    {
        return $m->settingsRequests()->where('status', 'pending')->latest()->first();
    }

    public function row(Model $m): array
    {
        $p = self::pending($m);
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->owner_name, $m->whatsapp, $m->email])->filter()->implode(' · '),
            'badge'    => $p ? ['label' => 'Menunggu persetujuan', 'tone' => 'warning'] : null,
        ];
    }

    private function pageFields(): array
    {
        return [
            Field::make('name', 'Nama Usaha')->required()->max(255),
            Field::make('owner_name', 'Nama Pemilik')->max(255),
            Field::make('nik', 'NIK')->max(20),
            Field::make('address', 'Alamat')->type('textarea')->max(500),
            Field::make('whatsapp', 'WhatsApp')->type('phone')->max(30),
            Field::make('email', 'Email')->type('email')->max(255),
            Field::make('bank_name', 'Nama Bank')->max(100),
            Field::make('bank_account', 'No. Rekening')->max(255),
            Field::make('bank_account_name', 'Atas Nama Rekening')->max(255),
        ];
    }

    public function detailFields(): array
    {
        return array_merge($this->pageFields(), [
            Field::make('commission_percent', 'Komisi (%)')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ]);
    }

    public function detail(Model $m): array
    {
        $last = $m->settingsRequests()->latest()->first();
        $out = ['fields' => $this->resolveFields($this->detailFields(), $m)];
        if ($last) {
            $out['sections'] = [['title' => 'Permohonan Terakhir', 'fields' => [
                self::line('Status', $last->status, ChangeRequestModule::STATUS[$last->status] ?? $last->status),
                self::line('Diajukan', (string) $last->created_at, Field::formatDate($last->created_at)),
                self::line('Catatan Admin', $last->admin_notes),
            ]]];
        }
        return $out;
    }

    public function actions(): array
    {
        return [
            // Form settings: semua field + pks_file (PDF) & logo_file (gambar) opsional.
            Action::make('edit', 'Ajukan Perubahan')->route('reseller.settings.save')->icon('fa-pen')->params(fn () => [])
                ->visible(fn ($m) => $m && !self::pending($m))
                ->fields(array_merge($this->prefill($this->pageFields()), [
                    Field::make('pks_file', 'File PKS (PDF)')->type('file')->help('Opsional, maks 5 MB'),
                    Field::make('logo_file', 'Logo')->type('image')->help('Opsional, maks 2 MB'),
                ]))
                ->confirm('Kirim permohonan perubahan pengaturan ke admin?'),
        ];
    }
}
