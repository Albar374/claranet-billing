<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis modul grup Operasional (Inventaris, Vendor, Absensi).
 * Helper bersama: badge status, filter aktif/nonaktif, aksi toggle via bulk-action web,
 * field lokasi (latitude/longitude web ↔ "lat,lng" aplikasi), opsi bulan, opsi remote.
 */
abstract class OperasionalModule extends AppModule
{
    /** Kunci field lokasi → [input latitude, input longitude] di form web. */
    protected function locationInputs(): array
    {
        return [];
    }

    /** Field lokasi: nilai "lat,lng" dari kolom latitude/longitude; dikirim ke web sebagai 2 input. */
    protected function locationField(string $key = 'location', string $label = 'Lokasi'): Field
    {
        return Field::make($key, $label)->type('location')->input('latitude')
            ->value(fn ($m) => ($m->latitude !== null && $m->longitude !== null && $m->latitude !== '' && $m->longitude !== '')
                ? self::coord($m->latitude) . ',' . self::coord($m->longitude)
                : null)
            ->help('Ambil dari GPS atau isi "latitude,longitude"');
    }

    private static function coord(mixed $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 7, '.', ''), '0'), '.');
    }

    /** "lat,lng" | {lat,lng} | [lat,lng] → [lat, lng] (string kosong bila tidak diisi). */
    public static function parseLocation(mixed $v): array
    {
        if (is_array($v)) {
            $lat = $v['lat'] ?? $v['latitude'] ?? $v[0] ?? null;
            $lng = $v['lng'] ?? $v['lon'] ?? $v['longitude'] ?? $v[1] ?? null;
        } else {
            $parts = array_map('trim', explode(',', (string) $v));
            $lat = $parts[0] ?? null;
            $lng = $parts[1] ?? null;
        }

        return [$lat === null ? '' : trim((string) $lat), $lng === null ? '' : trim((string) $lng)];
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = parent::toWebInput($data, $mode, $model);
        foreach ($this->locationInputs() as $key => [$latIn, $lngIn]) {
            if (!array_key_exists($key, $data)) continue;
            [$lat, $lng] = self::parseLocation($data[$key]);
            $input[$latIn] = $lat;
            $input[$lngIn] = $lng;
        }
        return $input;
    }

    protected static function activeBadge(bool $active, string $on = 'Aktif', string $off = 'Nonaktif'): array
    {
        return $active ? ['label' => $on, 'tone' => 'success'] : ['label' => $off, 'tone' => 'neutral'];
    }

    /** Badge dari peta status → [label, tone]. */
    protected static function statusBadge(?string $status, array $labels, array $tones): ?array
    {
        if ($status === null || $status === '') return null;
        return ['label' => $labels[$status] ?? ucfirst(strtolower($status)), 'tone' => $tones[$status] ?? 'neutral'];
    }

    protected function statusFilter(string $column = 'is_active'): Field
    {
        return Field::make('status', 'Status')->type('select')
            ->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
            ->apply(fn ($q, $v) => $q->where($q->qualifyColumn($column), $v === 'active'));
    }

    /** Aksi aktif/nonaktif lewat route bulk-action web (ids[] + action enable/disable). */
    protected function bulkToggleAction(string $route, string $confirm): Action
    {
        return Action::make('toggle', 'Aktif/Nonaktif')->route($route)->icon('fa-power-off')
            ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
            ->params(fn () => [])
            ->input(fn ($m) => ['ids' => [$m->id], 'action' => $m->is_active ? 'disable' : 'enable'])
            ->confirm($confirm);
    }

    /** Filter rentang tanggal (dari/sampai) pada kolom datetime. */
    protected static function dateFrom(string $column, string $label = 'Dari Tanggal'): Field
    {
        return Field::make('from', $label)->type('date')
            ->apply(fn ($q, $v) => $q->where($q->qualifyColumn($column), '>=', \Illuminate\Support\Carbon::parse($v)->startOfDay()));
    }

    protected static function dateTo(string $column, string $label = 'Sampai Tanggal'): Field
    {
        return Field::make('to', $label)->type('date')
            ->apply(fn ($q, $v) => $q->where($q->qualifyColumn($column), '<=', \Illuminate\Support\Carbon::parse($v)->endOfDay()));
    }

    /** Opsi bulan (Y-m) 24 bulan terakhir. */
    protected static function monthOptions(int $count = 24): array
    {
        $out = [];
        $d = now()->startOfMonth();
        for ($i = 0; $i < $count; $i++) {
            $out[$d->format('Y-m')] = $d->copy()->locale('id')->translatedFormat('F Y');
            $d->subMonth();
        }
        return $out;
    }

    /** Nilai filter mentah f[key] dari request API (dipakai query yang bergantung filter). */
    protected function filterValue(string $key): mixed
    {
        $f = $this->request?->query('f', []);
        $v = is_array($f) ? ($f[$key] ?? null) : null;
        return $v === '' ? null : $v;
    }

    /**
     * Baris yang sedang dibuka di aplikasi (parameter {id} route API), dipakai untuk mengisi
     * nilai awal field aksi. Null untuk daftar/schema/aksi global.
     */
    protected function contextModel(): ?Model
    {
        $id = $this->request?->route('id');
        if ($id === null || $id === '_' || !$this->user) return null;
        try {
            return $this->query($this->user, $this->request)->whereKey($id)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Opsi select dari query untuk remote options. */
    protected static function searchOptions($query, string $q, string $label = 'name', int $limit = 50, ?\Closure $format = null, array $also = []): array
    {
        return $query->when($q !== '', function ($w) use ($q, $label, $also) {
            $w->where(function ($x) use ($q, $label, $also) {
                $x->where($label, 'like', '%' . $q . '%');
                foreach ($also as $col) $x->orWhere($col, 'like', '%' . $q . '%');
            });
        })->orderBy($label)->limit($limit)->get()
            ->map(fn ($r) => ['value' => $r->id, 'label' => $format ? $format($r) : (string) $r->{$label}])->all();
    }

    protected static function rupiah(mixed $v): string
    {
        return Field::formatMoney($v);
    }

    protected static function num(mixed $v): string
    {
        return number_format((float) $v, 0, ',', '.');
    }

    /** Baris section detail. */
    protected static function line(string $label, mixed $display): array
    {
        $d = $display === null || $display === '' ? '-' : (string) $display;
        return ['label' => $label, 'value' => $d, 'display' => $d];
    }
}
