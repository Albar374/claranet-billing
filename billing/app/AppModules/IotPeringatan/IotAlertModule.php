<?php

namespace App\AppModules\IotPeringatan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\IotAlert;
use App\Models\User;
use App\Support\Features\Iot\Rules\IotRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Peringatan IoT → daftar peringatan aturan perangkat IoT di aplikasi staf (baca-saja, menu iot.alerts.index,
 * izin iot.index). Default hanya yang aktif (terbuka + ditangani). Tandai/selesaikan & aturan tetap di web.
 * Perusahaan aktif (koneksi default), sama dengan halaman /iot/peringatan.
 */
class IotAlertModule extends AppModule
{
    public function key(): string { return 'iot-peringatan'; }
    public function menuRoutes(): array { return ['iot.index']; }
    public function tabLabel(): ?string { return 'Peringatan'; }
    public function permission(): string { return IotRules::PERMISSION; }
    public function title(): string { return 'Peringatan IoT'; }
    public function icon(): string { return 'fa-bell'; }

    public function canView(User $user): bool
    {
        return \App\Support\Features\Iot\Iot::enabled() && IotRules::ready() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function query(User $user, Request $request): Builder
    {
        $q = IotAlert::query()->with(['rule:id,name', 'device:id,name,location_type,location_id']);
        $status = $request->input('f.status');
        if (!$status) $q->whereIn('status', ['open', 'acknowledged']);
        return $q;
    }

    public function defaultSort(): array { return ['started_at', 'desc']; }
    public function sortable(): array { return ['started_at' => 'Mulai', 'severity' => 'Tingkat']; }

    public function handleSearch(Builder $q, string $term): bool
    {
        $like = '%' . addcslashes($term, '%_\\') . '%';
        $ids = DB::table('iot_devices')->where('name', 'like', $like)->limit(500)->pluck('id');
        $q->where(fn ($w) => $w->whereIn('device_id', $ids)->orWhere('message', 'like', $like));
        return true;
    }

    public function filters(): array
    {
        $statuses = ['all' => 'Semua'];
        foreach (IotRules::STATUSES as $k => $s) $statuses[$k] = $s['label'];
        $sev = [];
        foreach (IotRules::SEVERITIES as $k => $s) $sev[$k] = $s['label'];
        return [
            Field::make('status', 'Status')->type('select')->options($statuses)
                ->apply(fn ($q, $v) => $v === 'all' ? $q : $q->where('status', (string) $v)),
            Field::make('severity', 'Tingkat')->type('select')->options($sev)
                ->apply(fn ($q, $v) => $q->where('severity', (string) $v)),
        ];
    }

    private function location(Model $m): string
    {
        $d = $m->device;
        if (!$d) return '-';
        return IotRules::locationLabel($m->getConnectionName() ?: DB::getDefaultConnection(), $d->location_type, $d->location_id ? (int) $d->location_id : null);
    }

    public function row(Model $model): array
    {
        $st = IotRules::STATUSES[$model->status] ?? IotRules::STATUSES['open'];
        $sev = IotRules::SEVERITIES[$model->severity] ?? IotRules::SEVERITIES['warning'];
        return [
            'id'       => $model->id,
            'title'    => ($model->device?->name ?? 'Perangkat #' . $model->device_id) . ' — ' . ($model->rule?->name ?? 'Aturan #' . $model->rule_id),
            'subtitle' => (string) $model->message,
            'badge'    => ['label' => $model->status === 'resolved' ? $st['label'] : $sev['label'], 'tone' => $model->status === 'resolved' ? $st['tone'] : $sev['tone']],
            'meta'     => $st['label'] . ' · ' . ($model->started_at?->format('d/m/Y H:i') ?? '-'),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('device', 'Perangkat')->value(fn ($m) => $m->device?->name ?? '#' . $m->device_id),
            Field::make('rule', 'Aturan')->value(fn ($m) => $m->rule?->name ?? '#' . $m->rule_id),
            Field::make('severity', 'Tingkat')->value(fn ($m) => IotRules::SEVERITIES[$m->severity]['label'] ?? $m->severity),
            Field::make('status', 'Status')->value(fn ($m) => IotRules::STATUSES[$m->status]['label'] ?? $m->status),
            Field::make('started_at', 'Mulai')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('device', 'Perangkat')->value(fn ($m) => $m->device?->name ?? '#' . $m->device_id),
            Field::make('location', 'Lokasi')->value(fn ($m) => $this->location($m)),
            Field::make('rule', 'Aturan')->value(fn ($m) => $m->rule?->name ?? '#' . $m->rule_id),
            Field::make('message', 'Kondisi'),
            Field::make('severity', 'Tingkat')->value(fn ($m) => IotRules::SEVERITIES[$m->severity]['label'] ?? $m->severity),
            Field::make('status', 'Status')->value(fn ($m) => IotRules::STATUSES[$m->status]['label'] ?? $m->status),
            Field::make('started_at', 'Mulai')->type('datetime'),
            Field::make('acknowledged_at', 'Ditangani')->type('datetime'),
            Field::make('resolved_at', 'Selesai')->type('datetime'),
            Field::make('ticket_id', 'Tiket')->value(fn ($m) => $m->ticket_id ? '#' . $m->ticket_id : null),
            Field::make('incident_id', 'Insiden')->value(fn ($m) => $m->incident_id ? '#' . $m->incident_id : null),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        return [
            ['label' => 'Terbuka', 'value' => IotAlert::where('status', 'open')->count(), 'type' => 'number', 'tone' => 'danger'],
            ['label' => 'Ditangani', 'value' => IotAlert::where('status', 'acknowledged')->count(), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Kritis aktif', 'value' => IotAlert::whereIn('status', ['open', 'acknowledged'])->where('severity', 'critical')->count(), 'type' => 'number', 'tone' => 'danger'],
        ];
    }
}
