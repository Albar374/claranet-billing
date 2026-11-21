<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Sistem → Log Tracking (TrackingController) — tabel log aktivitas & lokasi per user,
 * baca saja (filter role/tipe/tanggal sama dengan web). Ringkasan per user tetap di web.
 * Tidak dijaga middleware role (cukup permission tracking.index).
 */
class TrackingLogModule extends SystemLogModule
{
    public function key(): string { return 'tracking-logs'; }
    public function menuRoutes(): array { return ['tracking.index']; }
    public function title(): string { return 'Log Tracking'; }
    public function icon(): string { return 'fa-location-crosshairs'; }

    public function canView(User $user): bool
    {
        return StaffApiController::canMenu($user, $this->permission());
    }

    /** Sama dengan tabel log TrackingController::index (terbaru dulu). */
    public function query(User $user, Request $request): Builder
    {
        return SystemLog::query()->orderByDesc('created_at')->orderByDesc('id');
    }

    public function searchable(): array { return ['user_name', 'description', 'location', 'ip_address']; }

    public function filters(): array
    {
        return [
            Field::make('role', 'Role')->type('select')->options(static::distinctOptions('user_role'))->apply(fn ($q, $v) => $q->where('user_role', $v)),
            Field::make('type', 'Tipe')->type('select')->options(static::distinctOptions('type')),
            ...static::dateFilters(),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => ($model->user_name ?: 'Sistem') . ($model->user_role ? ' · ' . $model->user_role : ''),
            'subtitle' => $model->description ?: $model->type,
            'badge'    => ['label' => (string) $model->type, 'tone' => $model->type === 'login' ? 'success' : ($model->latitude !== null ? 'info' : 'neutral')],
            'meta'     => trim(($model->location ?: $model->ip_address ?: '') . ($model->created_at ? ' · ' . Field::formatDate($model->created_at) : ''), ' ·') ?: null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('created_at', 'Waktu')->type('datetime'),
            Field::make('user_name', 'User'),
            Field::make('user_role', 'Role'),
            Field::make('type', 'Tipe'),
            Field::make('action', 'Aksi'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('location', 'Lokasi'),
            Field::make('gps', 'Koordinat GPS')->type('location')
                ->value(fn ($m) => $m->latitude !== null && $m->longitude !== null ? $m->latitude . ',' . $m->longitude : null),
            Field::make('ip_address', 'IP Address'),
            Field::make('method', 'Metode'),
            Field::make('url', 'URL'),
            Field::make('user_agent', 'User Agent'),
        ];
    }

    public function actions(): array
    {
        return [];
    }
}
