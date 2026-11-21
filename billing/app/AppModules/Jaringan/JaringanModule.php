<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis modul grup Jaringan (Mikrotik, RADIUS, Infrastruktur, OLT).
 * Helper bersama: field lokasi (latitude/longitude web ↔ "lat,lng" aplikasi), badge status,
 * aksi aktif/nonaktif lewat bulk-action web.
 */
abstract class JaringanModule extends AppModule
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
                ? rtrim(rtrim(number_format((float) $m->latitude, 7, '.', ''), '0'), '.') . ',' . rtrim(rtrim(number_format((float) $m->longitude, 7, '.', ''), '0'), '.')
                : null)
            ->help('Ambil dari GPS atau isi "latitude,longitude"');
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
        $lat = $lat === null ? '' : trim((string) $lat);
        $lng = $lng === null ? '' : trim((string) $lng);

        return [$lat, $lng];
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

    /**
     * Baris yang sedang dibuka di aplikasi (parameter {id} route API), dipakai untuk mengisi
     * nilai awal field aksi "Ubah". Null untuk daftar/schema/aksi global.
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

    /**
     * Aksi "Ubah" untuk route simpan web ber-metode POST (mis. radius.*.save), karena
     * update standar mesin selalu memakai PUT. Field = form edit, nilai awal dari baris yang dibuka.
     */
    protected function editAction(string $route, \Closure $input): Action
    {
        $m = $this->contextModel();
        $values = $m ? $this->formValues($m) : [];
        $fields = array_map(
            fn (Field $f) => (clone $f)->default(array_key_exists($f->key(), $values) ? $values[$f->key()] : $f->getDefault()),
            $this->formFieldsFor('edit')
        );

        return Action::make('edit', 'Ubah')->route($route)->icon('fa-pen')->params(fn () => [])
            ->fields($fields)->input($input);
    }

    /** Opsi select dari query [id => name] untuk remote options. */
    protected static function searchOptions($query, string $q, string $label = 'name', int $limit = 50): array
    {
        return $query->when($q !== '', fn ($w) => $w->where($label, 'like', '%' . $q . '%'))
            ->orderBy($label)->limit($limit)->get()
            ->map(fn ($r) => ['value' => $r->id, 'label' => (string) $r->{$label}])->all();
    }
}
