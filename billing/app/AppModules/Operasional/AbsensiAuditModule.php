<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Absensi → Audit Log (AbsensiController::audit). Hanya baca. */
class AbsensiAuditModule extends OperasionalModule
{
    public function key(): string { return 'absensi-audit'; }
    public function menuRoutes(): array { return ['absensi.audit.index']; }
    public function title(): string { return 'Audit Log Absensi'; }
    public function icon(): string { return 'fa-shield-halved'; }

    public function query(User $user, Request $request): Builder
    {
        return HrAuditLog::query();
    }

    public function defaultSort(): array { return ['id', 'desc']; }
    public function sortable(): array { return ['id' => 'Terbaru']; }
    public function searchable(): array { return ['action', 'actor_name']; }

    public function filters(): array
    {
        return [
            Field::make('entity', 'Entitas')->type('select')
                ->options(fn () => HrAuditLog::distinct()->orderBy('entity')->pluck('entity', 'entity')->all()),
            Field::make('actor_type', 'Pelaku')->type('select')
                ->options(fn () => HrAuditLog::distinct()->orderBy('actor_type')->pluck('actor_type', 'actor_type')->all()),
            self::dateFrom('created_at'),
            self::dateTo('created_at'),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->action,
            'subtitle' => trim(($model->actor_name ?: $model->actor_type) . ' · ' . $model->entity . ($model->entity_id ? ' #' . $model->entity_id : ''), ' ·'),
            'meta'     => Field::formatDate($model->created_at) . ($model->ip_address ? ' · ' . $model->ip_address : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('created_at', 'Waktu')->type('datetime'),
            Field::make('action', 'Aksi'),
            Field::make('entity', 'Entitas'),
            Field::make('actor_name', 'Pelaku'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('created_at', 'Waktu')->type('datetime'),
            Field::make('action', 'Aksi'),
            Field::make('entity', 'Entitas'),
            Field::make('entity_id', 'ID Entitas'),
            Field::make('actor_type', 'Jenis Pelaku'),
            Field::make('actor_name', 'Pelaku'),
            Field::make('ip_address', 'Alamat IP'),
            Field::make('metadata', 'Metadata')->type('json'),
        ];
    }
}
