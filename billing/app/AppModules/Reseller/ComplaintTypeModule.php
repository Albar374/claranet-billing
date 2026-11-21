<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\ComplaintType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Pengaturan → Jenis Gangguan (ResellerPortalController::complaintTypeIndex dkk).
 * Jenis gangguan milik reseller: warna, tampil di aplikasi pelanggan, aktif.
 */
class ComplaintTypeModule extends ResellerModule
{
    public function key(): string { return 'reseller-complaint-types'; }
    public function menuRoutes(): array { return ['reseller.complaint-types.index']; }
    public function title(): string { return 'Jenis Gangguan'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }

    public function query(User $user, Request $request): Builder
    {
        return ComplaintType::where('reseller_id', $this->rid($user))->orderBy('name');
    }

    public function searchable(): array { return ['name', 'description']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => $m->description ?: '-',
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => $m->show_in_app ? 'Tampil di aplikasi pelanggan' : 'Tidak tampil di aplikasi',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('color', 'Warna')->type('color'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('show_in_app', 'Tampil di Aplikasi Pelanggan')->type('toggle'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal complaint-types: name, color (hidden, default #6b7280), description, show_in_app (+ is_active saat edit). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('color', 'Warna')->type('color')->default('#6b7280')->max(20),
            Field::make('description', 'Deskripsi')->type('textarea')->max(255),
            Field::make('show_in_app', 'Tampil di Aplikasi Pelanggan')->type('toggle')->default(true),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.complaint-types.store', 'update' => 'reseller.complaint-types.update', 'destroy' => 'reseller.complaint-types.destroy'];
    }
}
