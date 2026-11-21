<?php

namespace App\AppModules;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Builder field modul aplikasi (dipakai untuk daftar, detail, form, dan filter).
 *
 * Contoh: Field::make('regional_id', 'Regional')->type('select')->options(fn () => [...])->input('regional_id');
 * `key` = nama field di JSON aplikasi, `input` = nama input form web (default sama dengan key).
 */
class Field
{
    public const TYPES = ['text', 'textarea', 'number', 'money', 'email', 'phone', 'password', 'date', 'datetime', 'time',
        'select', 'multiselect', 'toggle', 'file', 'image', 'location', 'color', 'url', 'json', 'readonly', 'repeater'];

    public const TZ = 'Asia/Jakarta';

    protected string $type = 'text';
    protected bool $required = false;
    protected bool $readonly = false;
    protected bool $remote = false;
    protected bool $multiple = false;
    protected bool $hidden = false;
    protected ?string $input = null;
    protected ?string $help = null;
    protected ?string $placeholder = null;
    protected mixed $default = null;
    protected mixed $min = null;
    protected mixed $max = null;
    protected array|string $rules = [];
    protected array|Closure|null $options = null;
    protected ?array $resolvedOptions = null;
    protected ?array $showIf = null;
    protected ?array $badge = null;
    protected ?string $on = null;
    protected ?Closure $valueUsing = null;
    protected ?Closure $displayUsing = null;
    protected ?Closure $applyUsing = null;
    protected ?Closure $toInputUsing = null;
    /** @var Field[] sub-field tipe `repeater`. */
    protected array $subFields = [];
    /** Nama input web untuk daftar file lama yang dihapus (file/image `multiple`). */
    protected ?string $removeInput = null;

    final public function __construct(protected string $key, protected string $label) {}

    public static function make(string $key, string $label): static
    {
        return new static($key, $label);
    }

    // ── Builder ──────────────────────────────────────────────────────────────
    public function type(string $type): static
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Tipe field tidak dikenal: {$type}");
        }
        $this->type = $type;
        if ($type === 'multiselect') $this->multiple = true;
        if ($type === 'readonly') $this->readonly = true;

        return $this;
    }

    public function required(bool $on = true): static { $this->required = $on; return $this; }
    public function readonly(bool $on = true): static { $this->readonly = $on; return $this; }
    public function remote(bool $on = true): static { $this->remote = $on; return $this; }
    /**
     * select → pilih banyak; file/image → banyak file sekaligus (input web `name[]`, nilai = daftar
     * `[{url, value?, name?}]` atau daftar URL; `max()` = jumlah file maksimum).
     */
    public function multiple(bool $on = true): static { $this->multiple = $on; return $this; }
    /**
     * File/image `multiple`: file lama boleh dihapus dari aplikasi. Aplikasi mengirim `<key>__remove`
     * (daftar `value` item lama yang dihapus) → diteruskan ke web sebagai `<name>[]`, mis. `remove_photos[]`.
     */
    public function removeInput(string $name): static { $this->removeInput = $name; return $this; }
    /** Disembunyikan dari detail/daftar (tetap dikirim ke form bila ada di formFields). */
    public function hidden(bool $on = true): static { $this->hidden = $on; return $this; }
    /** Nama input form web bila beda dari key (error 422 dipetakan balik ke key). */
    public function input(string $name): static { $this->input = $name; return $this; }
    public function help(?string $text): static { $this->help = $text; return $this; }
    public function placeholder(?string $text): static { $this->placeholder = $text; return $this; }
    public function default(mixed $value): static { $this->default = $value; return $this; }
    public function min(mixed $v): static { $this->min = $v; return $this; }
    public function max(mixed $v): static { $this->max = $v; return $this; }
    /** Aturan validasi (informasi saja — validasi sebenarnya tetap di controller web). */
    public function rules(array|string $rules): static { $this->rules = $rules; return $this; }
    public function money(): static { return $this->type('money'); }

    /**
     * Field baris berulang (mis. item invoice): `Field::repeater('items', 'Item')->fields([...])`.
     * Nilai = daftar objek `[{sub_key: nilai}, ...]`; ke web dikirim `items[i][sub_input]`.
     * min()/max() = jumlah baris minimum/maksimum.
     */
    public static function repeater(string $key, string $label): static
    {
        return static::make($key, $label)->type('repeater');
    }

    /** Sub-field repeater (Field[]; file/image di dalam repeater tidak didukung). */
    public function fields(array $fields): static { $this->subFields = array_values($fields); return $this; }

    /**
     * Opsi select: `[value => label]`, `[[value, label], ...]`, `[['value'=>..,'label'=>..]]`,
     * atau Closure yang mengembalikan salah satunya (dievaluasi saat dipakai).
     */
    public function options(array|Closure $options): static { $this->options = $options; $this->resolvedOptions = null; return $this; }

    /** Tampilkan field hanya bila field lain memenuhi syarat, mis. showIf('type', '=', 'pppoe'). */
    public function showIf(string $field, string $op, mixed $value = null): static
    {
        $this->showIf = ['field' => $field, 'op' => $op, 'value' => $value];
        return $this;
    }

    /** Tampilkan nilai sebagai badge; `$tones` = [value => tone] (success|danger|warning|info|neutral). */
    public function badge(array $tones = []): static { $this->badge = $tones; return $this; }

    /** Field form hanya untuk mode tertentu: 'create' atau 'edit' (default keduanya). */
    public function on(string $mode): static { $this->on = $mode; return $this; }

    /** Cara mengambil nilai dari model (default data_get($model, key)). */
    public function value(Closure $fn): static { $this->valueUsing = $fn; return $this; }

    /** Cara menampilkan nilai (default per tipe). fn($value, $model): string */
    public function display(Closure $fn): static { $this->displayUsing = $fn; return $this; }

    /** Cara menerapkan filter ke query. fn(Builder $q, $value): void */
    public function apply(Closure $fn): static { $this->applyUsing = $fn; return $this; }

    /** Konversi nilai dari aplikasi → nilai input web. fn($value): mixed */
    public function toInput(Closure $fn): static { $this->toInputUsing = $fn; return $this; }

    // ── Getter ───────────────────────────────────────────────────────────────
    public function key(): string { return $this->key; }
    public function label(): string { return $this->label; }
    public function getType(): string { return $this->type; }
    public function inputName(): string { return $this->input ?? $this->key; }
    public function isHidden(): bool { return $this->hidden; }
    public function isReadonly(): bool { return $this->readonly; }
    public function isRemote(): bool { return $this->remote; }
    public function isMultiple(): bool { return $this->multiple; }
    public function isFileType(): bool { return in_array($this->type, ['file', 'image'], true); }
    /** File/image dengan banyak file (`->multiple()`). */
    public function isMultipleFile(): bool { return $this->multiple && $this->isFileType(); }
    public function getRemoveInput(): ?string { return $this->removeInput; }
    public function getDefault(): mixed { return $this->default; }
    public function getRules(): array|string { return $this->rules; }
    public function applier(): ?Closure { return $this->applyUsing; }
    /** Nilai diambil lewat ->value() (bukan data_get default). */
    public function hasValueResolver(): bool { return $this->valueUsing !== null; }
    /** @return Field[] sub-field repeater */
    public function getFields(): array { return $this->subFields; }

    public function availableOn(string $mode): bool
    {
        return $this->on === null || $this->on === $mode;
    }

    /** Opsi ter-normalisasi: [['value'=>..,'label'=>..], ...]. */
    public function getOptions(): ?array
    {
        if ($this->options === null) return null;
        if ($this->resolvedOptions !== null) return $this->resolvedOptions;

        $raw = $this->options instanceof Closure ? ($this->options)() : $this->options;
        $out = [];
        foreach ($raw ?? [] as $k => $v) {
            if (is_array($v) && array_key_exists('value', $v)) {
                $out[] = ['value' => $v['value'], 'label' => (string) ($v['label'] ?? $v['value'])];
            } elseif (is_array($v) && array_is_list($v)) {
                $out[] = ['value' => $v[0], 'label' => (string) ($v[1] ?? $v[0])];
            } else {
                $out[] = ['value' => $k, 'label' => (string) $v];
            }
        }

        return $this->resolvedOptions = $out;
    }

    /** Serialisasi schema untuk aplikasi (lihat docs/app-native-engine.md). */
    public function toSchema(): array
    {
        $schema = [
            'key'         => $this->key,
            'label'       => $this->label,
            'type'        => $this->type,
            'required'    => $this->required,
            'readonly'    => $this->readonly,
            'help'        => $this->help,
            'placeholder' => $this->placeholder,
            'remote'      => $this->remote,
            'multiple'    => $this->multiple,
            'min'         => $this->min,
            'max'         => $this->max,
            'input'       => $this->inputName(),
            'default'     => $this->default,
        ];
        if (!$this->remote && ($opts = $this->getOptions()) !== null) {
            $schema['options'] = $opts;
        }
        if ($this->showIf) {
            $schema['show_if'] = $this->showIf;
        }
        if ($this->badge !== null) {
            $schema['badge'] = (object) $this->badge;
        }
        if ($this->type === 'repeater') {
            $schema['fields'] = array_map(fn (Field $f) => $f->toSchema(), $this->subFields);
        }
        if ($this->isMultipleFile()) {
            $schema['removable'] = $this->removeInput !== null;
        }

        return $schema;
    }

    // ── Nilai ────────────────────────────────────────────────────────────────
    /** Nilai mentah untuk JSON (tanggal → string, toggle → bool). */
    public function resolve(Model $model): mixed
    {
        $v = $this->valueUsing ? ($this->valueUsing)($model) : data_get($model, $this->key);

        return $this->normalize($v);
    }

    public function normalize(mixed $v): mixed
    {
        if ($v instanceof \BackedEnum) $v = $v->value;
        if ($v instanceof \DateTimeInterface) {
            $c = Carbon::instance($v);
            if ($this->type !== 'date') $c = $c->timezone(self::TZ);
            return match ($this->type) {
                'date' => $c->format('Y-m-d'),
                'time' => $c->format('H:i'),
                default => $c->toIso8601String(),
            };
        }
        if ($this->type === 'repeater') {
            return $this->normalizeRows($v);
        }
        if ($this->isMultipleFile()) {
            return $this->normalizeFiles($v);
        }
        return match ($this->type) {
            'toggle' => $v === null ? null : (bool) $v,
            'money', 'number' => $v === null || $v === '' ? null : (is_numeric($v) ? $v + 0 : $v),
            'password' => null,
            default => $v,
        };
    }

    /** Repeater: daftar baris → [{sub_key: nilai ter-normalisasi}]. */
    protected function normalizeRows(mixed $v): array
    {
        if (is_string($v)) $v = json_decode($v, true);
        if ($v instanceof \Illuminate\Support\Collection) $v = $v->all();
        if (!is_iterable($v)) return [];
        $out = [];
        foreach ($v as $row) {
            // Model / array / objek — data_get membaca ketiganya (cast tanggal model tetap Carbon).
            if (!is_array($row) && !is_object($row)) continue;
            $item = [];
            foreach ($this->subFields as $f) {
                $item[$f->key()] = $f->normalize(data_get($row, $f->key()));
            }
            $out[] = $item;
        }
        return $out;
    }

    /** File `multiple`: → [{url, value, name?}] (URL teks → {url, value: url}); item kosong dibuang. */
    protected function normalizeFiles(mixed $v): array
    {
        if (is_string($v)) $v = ($d = json_decode($v, true)) !== null || $v === 'null' ? $d : [$v];
        if ($v instanceof \Illuminate\Support\Collection) $v = $v->all();
        if ($v === null || $v === '') return [];
        if (!is_array($v) || isset($v['url'])) $v = [$v];
        $out = [];
        foreach ($v as $item) {
            if (is_string($item) && $item !== '') {
                $out[] = ['url' => $item, 'value' => $item];
            } elseif (is_array($item) && !empty($item['url'])) {
                $out[] = array_filter([
                    'url'   => (string) $item['url'],
                    'value' => isset($item['value']) && is_scalar($item['value']) ? (string) $item['value'] : (string) $item['url'],
                    'name'  => isset($item['name']) && is_scalar($item['name']) ? (string) $item['name'] : null,
                ], fn ($x) => $x !== null);
            }
        }
        return $out;
    }

    /** Teks siap tampil: uang "Rp 150.000", tanggal "13 Nov 2026 14:05", toggle "Ya"/"Tidak", select → label. */
    public function format(mixed $value, ?Model $model = null): string
    {
        if ($this->displayUsing) {
            return (string) (($this->displayUsing)($value, $model) ?? '-');
        }
        if ($value === null || $value === '' || $value === []) {
            return '-';
        }

        if ($this->isMultipleFile()) {
            $n = is_array($value) ? count($value) : 1;
            return $n . ($this->type === 'image' ? ' foto' : ' file');
        }

        switch ($this->type) {
            case 'money':
                return self::formatMoney($value);
            case 'number':
                return is_numeric($value) ? self::formatNumber($value) : (string) $value;
            case 'toggle':
                return $value ? 'Ya' : 'Tidak';
            case 'date':
            case 'datetime':
            case 'time':
                return self::formatDate($value, $this->type);
            case 'select':
            case 'multiselect':
                $labels = collect($this->getOptions() ?? [])->pluck('label', 'value');
                $vals = is_array($value) ? $value : [$value];
                return collect($vals)->map(fn ($v) => $labels[$v] ?? (string) $v)->implode(', ');
            case 'password':
                return '••••••';
            case 'repeater':
                // Satu baris per item: "nilai sub 1 · nilai sub 2".
                return collect(is_array($value) ? $value : [])->map(fn ($row) => collect($this->subFields)
                    ->map(fn (Field $f) => ($d = $f->format(data_get($row, $f->key()))) === '-' ? null : $d)
                    ->filter()->implode(' · '))->filter()->implode("\n") ?: '-';
            case 'json':
            case 'location':
                return is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            default:
                return is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        }
    }

    /** Nilai dari aplikasi → nilai input form web (toggle → "1"/"0"). */
    public function inputValue(mixed $value): mixed
    {
        if ($this->toInputUsing) {
            return ($this->toInputUsing)($value);
        }
        if ($this->type === 'repeater') {
            $rows = [];
            foreach (is_array($value) ? array_values($value) : [] as $row) {
                if (!is_array($row)) continue;
                $item = [];
                foreach ($this->subFields as $f) {
                    if ($f->isReadonly() || !array_key_exists($f->key(), $row)) continue;
                    $item[$f->inputName()] = $f->inputValue($row[$f->key()]);
                }
                $rows[] = $item;
            }
            return $rows;
        }
        return match ($this->type) {
            'toggle' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'multiselect' => array_values((array) $value),
            default => is_bool($value) ? ($value ? '1' : '0') : $value,
        };
    }

    // ── Format helper (dipakai juga oleh modul) ─────────────────────────────
    public static function formatMoney(mixed $v): string
    {
        $n = (float) $v;
        return ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    }

    public static function formatNumber(mixed $v): string
    {
        $n = (float) $v;
        $dec = floor($n) == $n ? 0 : 2;
        return number_format($n, $dec, ',', '.');
    }

    public static function formatDate(mixed $v, string $type = 'datetime'): string
    {
        try {
            $c = $v instanceof CarbonInterface ? $v->copy() : Carbon::parse($v);
        } catch (\Throwable) {
            return (string) $v;
        }
        // Tanggal murni tidak digeser zona waktu (hindari mundur sehari).
        $c = ($type === 'date' ? $c : $c->timezone(self::TZ))->locale('id');

        return $c->translatedFormat(match ($type) {
            'date' => 'd M Y',
            'time' => 'H:i',
            default => 'd M Y H:i',
        });
    }
}
