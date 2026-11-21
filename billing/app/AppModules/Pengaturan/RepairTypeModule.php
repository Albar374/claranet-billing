<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\RepairType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Pengaturan Tiket → Jenis Perbaikan (RepairTypeController). */
class RepairTypeModule extends PengaturanModule
{
    public function key(): string { return 'repair-types'; }
    public function menuRoutes(): array { return ['repair-types.index']; }
    public function title(): string { return 'Jenis Perbaikan'; }
    public function icon(): string { return 'fa-wrench'; }

    /** Sama dengan RepairTypeController::index (semua, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return RepairType::query()->orderBy('name');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'points' => 'Poin', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'description']; }

    public function filters(): array
    {
        return [
            $this->statusFilter(),
            Field::make('is_device_swap', 'Ganti Perangkat')->type('toggle'),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->description ?: ($model->is_device_swap ? 'Ganti perangkat' : null),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (int) $model->points . ' poin' . ($model->is_device_swap ? ' · ganti perangkat' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('points', 'Poin')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle')->badge(['1' => 'success', '0' => 'neutral']),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Jenis Perbaikan'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('points', 'Poin Teknisi')->type('number'),
            Field::make('is_device_swap', 'Ganti Perangkat')->type('toggle'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan modal web: name, description, points, is_device_swap, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100)->placeholder('cth: Ganti Konektor'),
            Field::make('description', 'Deskripsi')->type('textarea')->max(500),
            Field::make('points', 'Poin')->type('number')->min(0)->max(999)->default(0)
                ->help('Poin teknisi untuk tiket dengan perbaikan ini'),
            Field::make('is_device_swap', 'Memerlukan ganti perangkat')->type('toggle')->default(false)
                ->help('Tampilkan pilihan perangkat lama & baru'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'repair-types.store', 'update' => 'repair-types.update', 'destroy' => 'repair-types.destroy'];
    }
}
