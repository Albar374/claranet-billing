<?php

namespace App\AppModules\Sla;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Sla\Sla;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * SLA Tiket → papan SLA tiket aktif di aplikasi staf (baca-saja, menu sla.index).
 * Sumber sama dengan halaman web (Sla::boardQuery, perusahaan aktif). Kebijakan, laporan & pengaturan tetap di web.
 */
class SlaBoardModule extends AppModule
{
    public function key(): string { return 'sla-papan'; }
    public function menuRoutes(): array { return ['sla.index']; }
    public function permission(): string { return Sla::PERMISSION; }
    public function title(): string { return 'SLA Tiket'; }
    public function icon(): string { return 'fa-stopwatch'; }

    public function canView(User $user): bool
    {
        return Sla::enabled() && Sla::ready() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function query(User $user, Request $request): Builder
    {
        return Sla::boardQuery();
    }

    public function defaultSort(): array { return ['resolve_due_at', 'asc']; }
    public function sortable(): array { return ['resolve_due_at' => 'Target selesai', 'response_due_at' => 'Target respons']; }

    public function handleSearch(Builder $q, string $term): bool
    {
        $like = '%' . addcslashes($term, '%_\\') . '%';
        $q->where(fn ($w) => $w->where('tickets.ticket_number', 'like', $like)->orWhere('tickets.title', 'like', $like));
        return true;
    }

    public function filters(): array
    {
        $states = [];
        foreach (['on_track', 'at_risk', 'breached'] as $k) $states[$k] = Sla::STATES[$k]['label'];
        return [
            Field::make('state', 'Status SLA')->type('select')->options($states)
                ->apply(fn ($q, $v) => Sla::applyState($q, (string) $v)),
            Field::make('type', 'Jenis')->type('select')->options(Sla::TICKET_TYPES)
                ->apply(fn ($q, $v) => $q->where('tickets.type', (string) $v)),
        ];
    }

    public function row(Model $model): array
    {
        $st = Sla::stateOf($model);
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number . ' · ' . $model->ticket_title,
            'subtitle' => (Sla::TICKET_TYPES[$model->ticket_type] ?? $model->ticket_type) . ' · ' . (Sla::PRIORITIES[$model->ticket_priority] ?? $model->ticket_priority),
            'badge'    => ['label' => Sla::STATES[$st]['label'], 'tone' => Sla::STATES[$st]['tone']],
            'meta'     => 'Selesai ' . ($model->resolve_due_at?->format('d/m H:i') ?? '-') . ' (' . Sla::humanLeft($model->resolve_due_at) . ')'
                . ($model->escalation_level ? ' · L' . $model->escalation_level : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('ticket_title', 'Judul'),
            Field::make('state', 'Status SLA')->value(fn ($m) => Sla::STATES[Sla::stateOf($m)]['label']),
            Field::make('resolve_due_at', 'Target Selesai')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('ticket_title', 'Judul'),
            Field::make('ticket_type', 'Jenis')->value(fn ($m) => Sla::TICKET_TYPES[$m->ticket_type] ?? $m->ticket_type),
            Field::make('ticket_priority', 'Prioritas')->value(fn ($m) => Sla::PRIORITIES[$m->ticket_priority] ?? $m->ticket_priority),
            Field::make('state', 'Status SLA')->value(fn ($m) => Sla::STATES[Sla::stateOf($m)]['label']),
            Field::make('response_due_at', 'Target Respons')->type('datetime'),
            Field::make('responded_at', 'Direspons')->type('datetime'),
            Field::make('resolve_due_at', 'Target Selesai')->type('datetime'),
            Field::make('resolve_left', 'Sisa Waktu')->value(fn ($m) => Sla::humanLeft($m->resolve_due_at)),
            Field::make('escalation_level', 'Level Eskalasi')->value(fn ($m) => $m->escalation_level ? (Sla::LEVELS[$m->escalation_level] ?? $m->escalation_level) : '—'),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $c = Sla::boardCounts();
        return [
            ['label' => 'Melewati SLA', 'value' => $c['breached'], 'type' => 'number', 'tone' => 'danger'],
            ['label' => 'Berisiko', 'value' => $c['at_risk'], 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Sesuai Target', 'value' => $c['on_track'], 'type' => 'number', 'tone' => 'success'],
        ];
    }
}
