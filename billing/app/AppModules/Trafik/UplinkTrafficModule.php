<?php

namespace App\AppModules\Trafik;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Http\Controllers\Features\TrafficDashboardController as TD;
use App\Models\Pop;
use App\Models\User;
use App\Support\Features\Traffic\UplinkInterface;
use App\Support\Features\Traffic\UplinkTraffic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Monitoring Trafik Uplink → daftar uplink + status di aplikasi staf (baca-saja, menu traffic.index).
 * Angka sama dengan halaman web (UplinkTraffic::summary 30 hari + saran upgrade TrafficDashboardController::advice).
 * Grafik, per POP & ekspor tetap di web. Modul tersembunyi bila fitur nonaktif.
 */
class UplinkTrafficModule extends AppModule
{
    /** Cache per request: id interface => ['summary' => .., 'advice' => ..]. */
    private array $cache = [];

    public function key(): string { return 'trafik-uplink'; }
    public function menuRoutes(): array { return ['traffic.index']; }
    public function permission(): string { return TD::MENU; }
    public function title(): string { return 'Trafik Uplink'; }
    public function icon(): string { return 'fa-gauge-high'; }

    public function canView(User $user): bool
    {
        return UplinkTraffic::enabled() && UplinkTraffic::ready() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    private function info(Model $m): array
    {
        $id = (int) $m->id;
        if (!isset($this->cache[$id])) {
            try {
                $s = UplinkTraffic::summary($id, 30);
            } catch (\Throwable) {
                $s = ['capacity_mbps' => $m->capacity_mbps, 'peak_mbps' => 0.0, 'p95_mbps' => 0.0, 'avg_mbps' => 0.0,
                    'utilization_p95_pct' => null, 'trend_mbps_per_month' => 0.0, 'days_to_full' => null, 'status' => 'unknown'];
            }
            $this->cache[$id] = ['summary' => $s, 'advice' => TD::advice($s)];
        }
        return $this->cache[$id];
    }

    /** Uplink aktif (infrastruktur bersama, koneksi mysql) — sama dengan UplinkTraffic::interfaces(). */
    public function query(User $user, Request $request): Builder
    {
        return UplinkInterface::query()->with(['router', 'pop'])->where('is_active', true);
    }

    public function defaultSort(): array { return ['label', 'asc']; }
    public function sortable(): array { return ['label' => 'Nama', 'capacity_mbps' => 'Kapasitas']; }
    public function searchable(): array { return ['label', 'interface_name', 'router.name', 'pop.name']; }

    public function filters(): array
    {
        return [
            Field::make('pop_id', 'POP')->type('select')
                ->options(fn () => Pop::query()->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->where('pop_id', (int) $v)),
        ];
    }

    private function name(Model $m): string
    {
        return trim((string) $m->label) !== '' ? (string) $m->label : (string) $m->interface_name;
    }

    public function row(Model $model): array
    {
        $i = $this->info($model);
        $s = $i['summary'];
        $st = TD::status($s['status'] ?? null);
        return [
            'id'       => $model->id,
            'title'    => $this->name($model),
            'subtitle' => ($model->router->name ?? '-') . ' · ' . $model->interface_name . ($model->pop ? ' · POP ' . $model->pop->name : ''),
            'badge'    => ['label' => (($s['utilization_p95_pct'] ?? null) !== null ? TD::pct((float) $s['utilization_p95_pct']) . ' · ' : '') . $st['label'], 'tone' => $st['tone']],
            'meta'     => 'p95 ' . TD::mbps((float) ($s['p95_mbps'] ?? 0)) . ' / ' . TD::mbps($s['capacity_mbps'] ?? null)
                . (($s['days_to_full'] ?? null) !== null ? ' · penuh ±' . $s['days_to_full'] . ' hari' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('label', 'Uplink')->value(fn ($m) => $this->name($m)),
            Field::make('pop', 'POP')->value(fn ($m) => $m->pop?->name),
            Field::make('capacity_mbps', 'Kapasitas (Mbps)')->type('number'),
            Field::make('p95', 'p95 (Mbps)')->type('number')->value(fn ($m) => $this->info($m)['summary']['p95_mbps'] ?? null),
            Field::make('util', 'Utilisasi p95 (%)')->type('number')->value(fn ($m) => $this->info($m)['summary']['utilization_p95_pct'] ?? null),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('label', 'Uplink')->value(fn ($m) => $this->name($m)),
            Field::make('router', 'Router')->value(fn ($m) => $m->router?->name),
            Field::make('interface_name', 'Interface'),
            Field::make('pop', 'POP')->value(fn ($m) => $m->pop?->name),
            Field::make('capacity_mbps', 'Kapasitas (Mbps)')->type('number'),
            Field::make('avg', 'Rata-rata 30 hari (Mbps)')->type('number')->value(fn ($m) => $this->info($m)['summary']['avg_mbps'] ?? null),
            Field::make('p95', 'p95 30 hari (Mbps)')->type('number')->value(fn ($m) => $this->info($m)['summary']['p95_mbps'] ?? null),
            Field::make('peak', 'Puncak 30 hari (Mbps)')->type('number')->value(fn ($m) => $this->info($m)['summary']['peak_mbps'] ?? null),
            Field::make('util', 'Utilisasi p95 (%)')->type('number')->value(fn ($m) => $this->info($m)['summary']['utilization_p95_pct'] ?? null),
            Field::make('trend', 'Tren (Mbps/bulan)')->type('number')->value(fn ($m) => $this->info($m)['summary']['trend_mbps_per_month'] ?? null),
            Field::make('days_to_full', 'Perkiraan penuh (hari)')->type('number')->value(fn ($m) => $this->info($m)['summary']['days_to_full'] ?? null),
            Field::make('status', 'Status')->value(fn ($m) => TD::status($this->info($m)['summary']['status'] ?? null)['label']),
            Field::make('advice', 'Saran')->value(function ($m) {
                $a = $this->info($m)['advice'];
                if ($a === null) return 'Kapasitas belum diisi';
                return $a['needed'] ? 'Upgrade ke ' . TD::mbps($a['recommended_mbps']) . ' (' . implode('; ', $a['reasons']) . ')' : 'Belum perlu upgrade';
            }),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $crit = 0; $warn = 0;
        foreach ((clone $q)->limit(500)->get() as $m) {
            $s = $this->info($m)['summary']['status'] ?? 'unknown';
            if ($s === 'critical') $crit++;
            elseif ($s === 'warn') $warn++;
        }
        return [
            ['label' => 'Kritis', 'value' => $crit, 'type' => 'number', 'tone' => 'danger'],
            ['label' => 'Waspada', 'value' => $warn, 'type' => 'number', 'tone' => 'warning'],
        ];
    }
}
