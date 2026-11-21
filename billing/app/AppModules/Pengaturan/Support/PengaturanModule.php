<?php

namespace App\AppModules\Pengaturan\Support;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Basis modul grup Pengaturan. Helper: badge aktif, filter status, aksi toggle bulk-action,
 * baris yang sedang dibuka (nilai awal field aksi), sensor rahasia, URL file storage publik.
 */
abstract class PengaturanModule extends AppModule
{
    /** Kunci yang dianggap rahasia → disensor di detail, kosong = tidak diubah. */
    public const SECRET_PATTERN = '/(secret|token|password|api_key|server_key|private|service_account)/i';

    public static function isSecret(string $key): bool
    {
        return (bool) preg_match(self::SECRET_PATTERN, $key) || \App\Models\Setting::isSecretKey($key);
    }

    /** "••••" + 4 karakter terakhir (atau "-" bila kosong). */
    public static function mask(mixed $v): string
    {
        $v = trim((string) $v);
        if ($v === '') return '-';
        return '••••' . (mb_strlen($v) > 8 ? mb_substr($v, -4) : '');
    }

    /** URL publik file di disk public (null bila kosong). */
    public static function fileUrl(?string $path): ?string
    {
        if (!$path) return null;
        if (preg_match('#^https?://#i', $path)) return $path;
        return Storage::disk('public')->url($path);
    }

    /** defaultSort() = [] (urutan query web) aman: tanpa opsi urut default. */
    public function sortable(): array
    {
        $d = $this->defaultSort();
        return $d ? [$d[0] => 'Default'] : [];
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
     * Baris yang sedang dibuka di aplikasi (parameter {id} route API) — untuk nilai awal field aksi.
     * Null untuk daftar/schema/aksi global.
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

    /** Salinan field dengan nilai awal (dipakai field aksi). */
    protected static function withDefault(Field $f, mixed $value): Field
    {
        return (clone $f)->default($value);
    }

    /** Field gambar: nilai = URL publik kolom $column. */
    protected function imageField(string $key, string $label, ?string $column = null): Field
    {
        $column ??= $key;
        return Field::make($key, $label)->type('image')->value(fn ($m) => self::fileUrl($m->{$column}));
    }
}
