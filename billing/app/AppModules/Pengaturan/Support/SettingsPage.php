<?php

namespace App\AppModules\Pengaturan\Support;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Halaman pengaturan berbentuk SATU form web → modul dengan satu baris "Pengaturan":
 * detail = nilai saat ini, ubah = form dengan nama input persis form web.
 *
 * - Route simpan web POST → aksi "Ubah Pengaturan" (update mesin selalu PUT);
 *   route PUT tanpa parameter → update standar mesin (routes()['update']).
 * - Field rahasia (secretFields): detail disensor "••••1234"; form kosong = tidak diubah
 *   (key tidak dikirim, atau — bila web mewajibkannya — nilai tersimpan dikirim ulang dari server).
 * - Key yang tidak dikirim aplikasi memakai nilai saat ini, jadi form web yang menyimpan
 *   SEMUA input tidak mereset field lain.
 */
abstract class SettingsPage extends PengaturanModule
{
    /** @return Field[] field form (key = nama input web kecuali diberi ->input()). */
    abstract protected function pageFields(): array;

    /** Nilai saat ini per key field (rahasia: nilai asli, hanya dipakai server). */
    abstract protected function current(): array;

    /** Route simpan web. */
    abstract protected function saveRoute(): string;

    /** 'POST' (aksi edit) atau 'PUT' (update mesin, route tanpa parameter). */
    protected function saveMethod(): string
    {
        return 'POST';
    }

    /** Key field rahasia. */
    protected function secretFields(): array
    {
        return [];
    }

    /** Rahasia wajib di web (kosong → kirim ulang nilai tersimpan). */
    protected function requiredSecrets(): array
    {
        return [];
    }

    /** Ringkasan baris daftar. */
    protected function summary(): ?string
    {
        return null;
    }

    /** Bagian tambahan detail (status, daftar terkait, ...). */
    protected function sections(): array
    {
        return [];
    }

    private ?array $currentCache = null;

    protected function values(): array
    {
        return $this->currentCache ??= $this->current();
    }

    // ── Daftar ───────────────────────────────────────────────────────────────
    public function query(User $user, Request $request): Builder
    {
        return VirtualRow::single();
    }

    public function defaultSort(): array { return []; }

    public function row(Model $model): array
    {
        return ['id' => 'pengaturan', 'title' => 'Pengaturan', 'subtitle' => $this->summary() ?? $this->title(), 'badge' => $this->badge()];
    }

    protected function badge(): ?array
    {
        return null;
    }

    // ── Detail ───────────────────────────────────────────────────────────────
    public function detailFields(): array
    {
        return array_map(fn (Field $f) => $this->displayField($f), array_values(array_filter($this->pageFields(), fn (Field $f) => !in_array($f->getType(), ['file'], true))));
    }

    /** Field detail: rahasia jadi teks tersensor, nilai dari current(). */
    protected function displayField(Field $f): Field
    {
        $key = $f->key();
        $secret = in_array($key, $this->secretFields(), true);
        $d = clone $f;
        if ($secret) {
            $d = Field::make($key, $f->label())->type('text');
            return $d->value(fn () => self::mask($this->values()[$key] ?? null))->display(fn ($v) => $v);
        }
        return $d->value(fn () => $this->values()[$key] ?? null);
    }

    public function detail(Model $model): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $model)];
        if ($s = $this->sections()) $out['sections'] = $s;
        return $out;
    }

    // ── Form ─────────────────────────────────────────────────────────────────
    /** Field form dengan nilai saat ini (rahasia kosong). */
    protected function editFields(): array
    {
        $vals = $this->values();
        return array_map(function (Field $f) use ($vals) {
            $key = $f->key();
            $v = in_array($key, $this->secretFields(), true) || in_array($f->getType(), ['file', 'image', 'password'], true) ? null : ($vals[$key] ?? null);
            $c = clone $f;
            if ($f->getType() === 'toggle') $v = $v === null ? null : filter_var($v, FILTER_VALIDATE_BOOLEAN);
            return $c->default($v)->value(fn () => $v);
        }, $this->pageFields());
    }

    public function formFields(): array
    {
        return $this->saveMethod() === 'PUT' ? $this->editFields() : [];
    }

    public function routes(): array
    {
        return $this->saveMethod() === 'PUT' ? ['update' => $this->saveRoute()] : [];
    }

    public function routeParams(Model $model): array
    {
        return [];
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        return array_filter($this->webInput($data), fn ($v) => $v !== null);
    }

    public function actions(): array
    {
        if ($this->saveMethod() === 'PUT') return $this->extraActions();

        return array_merge([
            RawAction::make('edit', 'Ubah Pengaturan')->route($this->saveRoute())->icon('fa-pen')
                ->params(fn () => [])->fields($this->editFields())
                ->input(fn ($m, $data) => $this->webInput($data)),
        ], $this->extraActions());
    }

    /** @return Action[] aksi tambahan. */
    protected function extraActions(): array
    {
        return [];
    }

    /**
     * Data aplikasi → input web: semua field (nilai aplikasi, atau nilai saat ini bila tidak dikirim).
     * Toggle → "1"/"0"; rahasia kosong → tidak dikirim (wajib → nilai tersimpan); file → lewat files.
     */
    protected function webInput(array $data): array
    {
        $vals = $this->values();
        $input = [];
        foreach ($this->pageFields() as $f) {
            $key = $f->key();
            if ($f->isReadonly() || in_array($f->getType(), ['file', 'image'], true)) continue;
            if (in_array($key, $this->secretFields(), true) || $f->getType() === 'password') {
                $v = trim((string) ($data[$key] ?? ''));
                if ($v === '') {
                    if (in_array($key, $this->requiredSecrets(), true)) $input[$f->inputName()] = $vals[$key] ?? null;
                    continue;
                }
                $input[$f->inputName()] = $v;
                continue;
            }
            $v = array_key_exists($key, $data) ? $data[$key] : ($vals[$key] ?? null);
            if ($f->getType() === 'toggle') $v = filter_var($v, FILTER_VALIDATE_BOOLEAN);
            $input[$f->inputName()] = $v === null ? '' : $f->inputValue($v);
        }

        return $input;
    }
}
