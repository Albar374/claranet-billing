<?php

namespace App\AppModules\Kapasitas;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Odp;
use App\Models\User;
use App\Support\Features\Capacity\Capacity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kapasitas Jaringan → keterisian port ODP di aplikasi staf (baca-saja).
 * Sumber angka sama dengan halaman web (Capacity::odps: pelanggan lintas perusahaan, status != inactive).
 * Pengaturan & tab ODC / permintaan belum tercover tetap di web.
 */
class OdpCapacityModule extends AppModule
{
    /** Cache per request: id ODP => baris kapasitas. */
    private ?array $rows = null;

    public function key(): string { return 'kapasitas-odp'; }
    public function menuRoutes(): array { return ['capacity.index']; }
    public function permission(): string { return Capacity::PERMISSION; }
    public function title(): string { return 'Kapasitas ODP'; }
    public function icon(): string { return 'fa-chart-pie'; }

    public function canView(User $user): bool
    {
        return Capacity::enabled() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    private function rows(): array
    {
        if ($this->rows === null) {
            $this->rows = [];
            foreach (Capacity::odps() as $r) $this->rows[$r['id']] = $r;
        }
        return $this->rows;
    }

    private function cap(Model $m): array
    {
        return $this->rows()[(int) $m->id] ?? [
            'capacity' => (int) $m->capacity, 'used' => 0, 'free' => null, 'pct' => null,
            'level' => Capacity::level(0, (int) $m->capacity), 'odc' => null, 'zone' => null,
        ];
    }

    /** ODP aktif (ODP bersama, koneksi mysql). */
    public function query(User $user, Request $request): Builder
    {
        return Odp::query()->with(['odc:id,name'])->where('is_active', true);
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'capacity' => 'Kapasitas']; }
    public function searchable(): array { return ['name', 'address']; }

    public function filters(): array
    {
        $opts = [];
        foreach (Capacity::LEVELS as $k => $l) $opts[$k] = $l['label'];
        return [
            Field::make('level', 'Keterisian')->type('select')->options($opts)
                ->apply(function ($q, $v) {
                    $ids = array_keys(array_filter($this->rows(), fn ($r) => $r['level'] === (string) $v));
                    $q->whereIn('id', $ids ?: [0]);
                }),
        ];
    }

    public function row(Model $model): array
    {
        $c = $this->cap($model);
        $tone = Capacity::LEVELS[$c['level']]['tone'] ?? 'neutral';
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => ($model->odc ? 'ODC ' . $model->odc->name : 'Tanpa ODC') . ($model->address ? ' · ' . $model->address : ''),
            'badge'    => ['label' => ($c['pct'] !== null ? number_format($c['pct'], 0) . '% · ' : '') . Capacity::LEVELS[$c['level']]['label'], 'tone' => $tone],
            'meta'     => $c['used'] . ' / ' . ($c['capacity'] ?: '–') . ' port' . ($c['free'] !== null ? ' · ' . $c['free'] . ' kosong' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama ODP'),
            Field::make('odc', 'ODC')->value(fn ($m) => $m->odc?->name),
            Field::make('capacity', 'Port')->type('number'),
            Field::make('used', 'Terpakai')->type('number')->value(fn ($m) => $this->cap($m)['used']),
            Field::make('free', 'Kosong')->type('number')->value(fn ($m) => $this->cap($m)['free']),
            Field::make('pct', 'Keterisian (%)')->type('number')->value(fn ($m) => $this->cap($m)['pct']),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama ODP'),
            Field::make('odc', 'ODC Induk')->value(fn ($m) => $m->odc?->name),
            Field::make('address', 'Alamat'),
            Field::make('capacity', 'Kapasitas (port)')->type('number'),
            Field::make('used', 'Port terpakai')->type('number')->value(fn ($m) => $this->cap($m)['used']),
            Field::make('free', 'Port kosong')->type('number')->value(fn ($m) => $this->cap($m)['free']),
            Field::make('pct', 'Keterisian (%)')->type('number')->value(fn ($m) => $this->cap($m)['pct']),
            Field::make('level', 'Status')->value(fn ($m) => Capacity::LEVELS[$this->cap($m)['level']]['label']),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $rows = $this->rows();
        $count = fn (string $lv) => count(array_filter($rows, fn ($r) => $r['level'] === $lv));
        return [
            ['label' => 'Penuh', 'value' => $count('full'), 'type' => 'number', 'tone' => 'danger'],
            ['label' => 'Hampir penuh', 'value' => $count('warn'), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Port kosong', 'value' => array_sum(array_map(fn ($r) => (int) ($r['free'] ?? 0), $rows)), 'type' => 'number', 'tone' => 'success'],
        ];
    }
}
