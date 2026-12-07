<?php

namespace App\AppModules\Iot;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Models\IotEvent;
use App\Models\User;
use App\Support\Features\Iot\IotAdminView as V;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * MODUL PERANGKAT IoT di aplikasi staf: daftar perangkat (filter akun/tipe/lokasi/status) + detail nilai terkini &
 * kejadian terakhir. Aksi Nyalakan/Matikan/Reboot diteruskan ke route web iot.control.command (izin iot.control,
 * hanya perangkat ber-"switch"). Kelola akun/perangkat & grafik tetap di web. Konteks perusahaan aktif.
 */
class IotDeviceModule extends AppModule
{
    /** @var array<string, string>|null cache nama lokasi per request */
    private ?array $names = null;

    public function key(): string { return 'iot-devices'; }
    public function menuRoutes(): array { return ['iot.index']; }
    public function tabLabel(): ?string { return 'Perangkat'; }
    public function permission(): string { return 'iot.index'; }
    public function title(): string { return 'Perangkat IoT'; }
    public function icon(): string { return 'fa-microchip'; }

    public function canView(User $user): bool
    {
        return V::ready() && V::enabled() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    public function query(User $user, Request $request): Builder
    {
        return V::scopeBranch(IotDevice::query()->with('account:id,name,driver')->where('is_active', true), $user);
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'last_seen_at' => 'Terakhir terlihat']; }
    public function searchable(): array { return ['name', 'external_id']; }

    public function filters(): array
    {
        return [
            Field::make('online', 'Status')->type('select')->options(['1' => 'Online', '0' => 'Offline'])
                ->apply(fn ($q, $v) => $q->where('online', (string) $v === '1')),
            Field::make('location_type', 'Lokasi')->type('select')->options(IotDevice::LOCATION_TYPES)
                ->apply(fn ($q, $v) => $q->where('location_type', (string) $v)),
            Field::make('type', 'Tipe')->type('select')->options(IotDevice::TYPES)
                ->apply(fn ($q, $v) => $q->where('type', (string) $v)),
            Field::make('account_id', 'Akun')->type('select')
                ->options(fn () => IotAccount::query()->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->where('account_id', (int) $v)),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $row = (clone $q)->setEagerLoads([])->reorder()
            ->selectRaw('COUNT(*) as n, SUM(CASE WHEN online = 1 THEN 1 ELSE 0 END) as on_n')->toBase()->first();
        $n = (int) ($row->n ?? 0);
        $on = (int) ($row->on_n ?? 0);
        return [
            ['label' => 'Online', 'value' => $on, 'type' => 'number', 'tone' => 'success'],
            ['label' => 'Offline', 'value' => $n - $on, 'type' => 'number', 'tone' => $n - $on > 0 ? 'danger' : 'neutral'],
        ];
    }

    private function names(Model $m): array
    {
        if ($this->names === null) $this->names = [];
        $key = $m->location_type . ':' . $m->location_id;
        if ($m->location_type && $m->location_id && !array_key_exists($key, $this->names)) {
            $this->names += V::locationNames([$m]) + [$key => '#' . $m->location_id];
        }
        return $this->names;
    }

    /** Ringkas nilai utama: "PLN: Ada · Suhu: 28,5 °C". */
    private function valuesLine(IotDevice $m, int $limit = 3): string
    {
        $parts = [];
        foreach (V::metricsOf($m) as $metric) {
            if ($m->value($metric) === null) continue;
            $parts[] = V::label($metric) . ': ' . V::format($metric, $m->value($metric));
            if (count($parts) >= $limit) break;
        }
        return implode(' · ', $parts);
    }

    public function row(Model $model): array
    {
        /** @var IotDevice $model */
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->typeLabel() . ' · ' . V::locationText($model, $this->names($model)),
            'badge'    => ['label' => $model->online ? 'Online' : 'Offline', 'tone' => $model->online ? 'success' : 'danger'],
            'meta'     => $this->valuesLine($model) ?: V::seenText($model),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Perangkat'),
            Field::make('type', 'Tipe')->value(fn ($m) => $m->typeLabel()),
            Field::make('lokasi', 'Lokasi')->value(fn ($m) => V::locationText($m, $this->names($m))),
            Field::make('status', 'Status')->value(fn ($m) => $m->online ? 'Online' : 'Offline'),
            Field::make('last_seen_at', 'Terakhir terlihat')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Perangkat'),
            Field::make('type', 'Tipe')->value(fn ($m) => $m->typeLabel()),
            Field::make('account', 'Akun')->value(fn ($m) => $m->account ? $m->account->name . ' (' . $m->account->driverLabel() . ')' : '-'),
            Field::make('lokasi', 'Lokasi')->value(fn ($m) => V::locationText($m, $this->names($m))),
            Field::make('status', 'Status')->value(fn ($m) => $m->online ? 'Online' : 'Offline'),
            Field::make('last_seen_at', 'Terakhir terlihat')->type('datetime'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    public function detail(Model $model): array
    {
        /** @var IotDevice $model */
        $values = [];
        foreach (V::metricsOf($model) as $metric) {
            $v = $model->value($metric);
            $values[] = ['label' => V::label($metric), 'value' => $v, 'display' => V::format($metric, $v)];
        }
        $events = [];
        foreach (IotEvent::where('device_id', $model->id)->orderByDesc('id')->limit(10)->get() as $e) {
            $events[] = [
                'label'   => $e->created_at?->format('d/m/Y H:i') ?? '-',
                'value'   => $e->message,
                'display' => (IotEvent::TYPES[$e->type] ?? $e->type) . ($e->message ? ' — ' . $e->message : ''),
            ];
        }

        $sections = [];
        $sections[] = ['title' => 'Nilai Terkini', 'fields' => $values ?: [['label' => 'Nilai', 'value' => null, 'display' => 'Belum ada data']]];
        if ($events) $sections[] = ['title' => 'Kejadian Terakhir', 'fields' => $events];

        return ['fields' => $this->resolveFields($this->detailFields(), $model), 'sections' => $sections];
    }

    public function actions(): array
    {
        $visible = fn (?Model $m, User $u) => $m instanceof IotDevice && $m->is_active && $m->controllable()
            && V::enabled() && V::canControl($u);
        $make = fn (string $key, string $label, string $icon, string $tone, string $confirm) => Action::make($key, $label)
            ->route('iot.control.command')->method('POST')->icon($icon)->tone($tone)
            ->permission('view')                     // izin sebenarnya iot.control (dicek visible + route web)
            ->visible($visible)
            ->input(fn () => ['action' => $key])
            ->confirm($confirm);

        return [
            $make('on', 'Nyalakan', 'fa-power-off', 'success', 'Nyalakan perangkat ini?'),
            $make('off', 'Matikan', 'fa-power-off', 'danger', 'Matikan perangkat ini? Peralatan yang terhubung ke relay akan mati.'),
            $make('reboot', 'Reboot', 'fa-rotate', 'warning', 'Reboot perangkat ini?'),
        ];
    }
}
