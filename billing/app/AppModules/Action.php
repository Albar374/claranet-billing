<?php

namespace App\AppModules;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Builder aksi modul (tombol di detail / daftar) yang diteruskan ke route web lewat WebProxy.
 *
 * Contoh: Action::make('toggle', 'Aktif/Nonaktif')->route('complaint-types.toggle')->confirm('Ubah status?');
 * Default: route param = [model], metode POST, butuh akses Edit menu.
 */
class Action
{
    protected ?string $route = null;
    protected string $method = 'POST';
    protected ?string $icon = null;
    protected string $tone = 'primary';
    protected ?string $confirm = null;
    protected string $scope = 'row';
    protected string $permission = 'edit';
    protected array $fields = [];
    protected ?Closure $paramsUsing = null;
    protected ?Closure $inputUsing = null;
    protected ?Closure $visibleUsing = null;
    protected ?Closure $labelUsing = null;
    protected ?Closure $fieldValuesUsing = null;
    protected bool $download = false;

    final public function __construct(protected string $key, protected string $label) {}

    public static function make(string $key, string $label): static
    {
        return new static($key, $label);
    }

    public function route(string $name): static { $this->route = $name; return $this; }
    /** POST (default), PUT, PATCH, DELETE — PUT/PATCH/DELETE dikirim dengan `_method`. */
    public function method(string $method): static { $this->method = strtoupper($method); return $this; }
    public function icon(string $icon): static { $this->icon = $icon; return $this; }
    /** primary | danger | warning | success | neutral */
    public function tone(string $tone): static { $this->tone = $tone; return $this; }
    public function confirm(?string $text): static { $this->confirm = $text; return $this; }
    /** Aksi tanpa baris (id "_" di URL), mis. sinkron semua. */
    public function global(): static { $this->scope = 'global'; return $this; }
    /** 'edit' (default, butuh "{menu}.edit") atau 'view' (cukup akses lihat). */
    public function permission(string $level): static { $this->permission = $level; return $this; }
    /** Input tambahan yang diisi user sebelum aksi dijalankan (Field[]). */
    public function fields(array $fields): static { $this->fields = $fields; return $this; }
    /** Parameter route web. fn(?Model $m): array (default [$m]). */
    public function params(Closure $fn): static { $this->paramsUsing = $fn; return $this; }
    /** Input tetap yang ikut dikirim ke web. fn(?Model $m, array $data): array */
    public function input(Closure $fn): static { $this->inputUsing = $fn; return $this; }
    /** Tampil/boleh untuk baris tertentu. fn(?Model $m, User $u): bool */
    public function visible(Closure $fn): static { $this->visibleUsing = $fn; return $this; }
    /** Label dinamis per baris (di detail). fn(Model $m): string */
    public function labelUsing(Closure $fn): static { $this->labelUsing = $fn; return $this; }
    /**
     * Nilai awal field aksi dari baris (di detail `action_items[].fields[].value`).
     * fn(Model $m): array [field_key => nilai]. Field aksi ber-->value(fn) juga diisi otomatis.
     */
    public function fieldValues(Closure $fn): static { $this->fieldValuesUsing = $fn; return $this; }

    /**
     * Aksi unduh file (ekspor PDF/Excel, file backup): aplikasi memanggil
     * GET /api/staff/m/{key}/{id|_}/download/{aksi}?<isian> → isi file route web (biasanya ->method('GET')),
     * disimpan & dibuka native. Default permission 'view' (unduh = baca).
     */
    public function download(bool $on = true): static { $this->download = $on; if ($on) $this->permission = 'view'; return $this; }
    public function isDownload(): bool { return $this->download; }

    public function key(): string { return $this->key; }
    public function routeName(): ?string { return $this->route; }
    public function getMethod(): string { return $this->method; }
    public function isGlobal(): bool { return $this->scope === 'global'; }
    public function needsEdit(): bool { return $this->permission !== 'view'; }
    /** @return Field[] */
    public function getFields(): array { return $this->fields; }

    public function isVisible(?Model $model, User $user): bool
    {
        return $this->visibleUsing ? (bool) ($this->visibleUsing)($model, $user) : true;
    }

    public function routeParams(?Model $model): array
    {
        if ($this->paramsUsing) return ($this->paramsUsing)($model);
        return $model ? [$model->getRouteKey()] : [];
    }

    /** Input akhir ke web: field tambahan (dipetakan ke nama input) + input tetap. */
    public function buildInput(?Model $model, array $data): array
    {
        $input = [];
        foreach ($this->fields as $f) {
            if ($f->isMultipleFile()) {
                // File lewat multipart; di sini hanya daftar file lama yang dihapus (removeInput).
                $input += AppModule::removeInputFor($f, $data);
                continue;
            }
            if (array_key_exists($f->key(), $data)) {
                $input[$f->inputName()] = $f->inputValue($data[$f->key()]);
            }
        }
        if ($this->inputUsing) {
            $input = array_replace($input, ($this->inputUsing)($model, $data));
        }

        return $input;
    }

    public function toSchema(?Model $model = null): array
    {
        return [
            'key'     => $this->key,
            'label'   => $model && $this->labelUsing ? ($this->labelUsing)($model) : $this->label,
            'icon'    => $this->icon,
            'tone'    => $this->tone,
            'confirm' => $this->confirm,
            'scope'   => $this->scope,
            'fields'  => $this->fieldSchemas($model),
        ] + ($this->download ? ['download' => true] : []);
    }

    /**
     * Schema field aksi; untuk baris tertentu ditambah `value` (prefill) bila field punya ->value()
     * atau fieldValues() mengisinya. Field tanpa sumber nilai tidak mendapat `value` (bentuk lama).
     */
    protected function fieldSchemas(?Model $model): array
    {
        $vals = [];
        if ($model && $this->fieldValuesUsing) {
            try {
                $vals = (array) ($this->fieldValuesUsing)($model);
            } catch (\Throwable) {
                $vals = [];
            }
        }
        return array_map(function (Field $f) use ($model, $vals) {
            $schema = $f->toSchema();
            if (!$model) return $schema;
            if (array_key_exists($f->key(), $vals)) {
                $schema['value'] = $f->normalize($vals[$f->key()]);
            } elseif ($f->hasValueResolver()) {
                $schema['value'] = $f->resolve($model);
            }
            return $schema;
        }, $this->fields);
    }
}
