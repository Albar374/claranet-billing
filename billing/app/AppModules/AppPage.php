<?php

namespace App\AppModules;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Halaman native non-daftar (dashboard, grafik, peta, monitor live, konsol, pratinjau) untuk menu web
 * yang bukan daftar CRUD. Turunan AppModule: hak akses, filter (`f[...]`), aksi global (WebProxy ke
 * route web asli, POST /api/staff/m/{key}/_/action/{aksi}) dan registry grup sama persis dengan modul.
 *
 * Isi halaman = daftar blok (lihat docs/app-native-engine.md "Halaman native"):
 *   GET /api/staff/m/{key}/page?f[..]= → {key,title,icon,page:true,filters,actions,refresh,blocks:[...]}
 * Item menu mendapat `native_page: key` (bukan `native`) agar aplikasi lama tetap WebView.
 */
abstract class AppPage extends AppModule
{
    /**
     * Blok halaman. Tipe: stats, chart, table, list, kv, map, text, html, console, progress, image.
     * Nilai uang: pakai $this->rupiah() agar Sensor Nominal (hidesNominal) ikut berlaku.
     */
    abstract public function blocks(User $user, Request $request): array;

    /** Detik auto-refresh (null = manual tarik-untuk-muat-ulang). */
    public function refresh(): ?int
    {
        return null;
    }

    /** Nilai filter aktif dari f[key] (atau default field). */
    protected function filterValue(string $key, mixed $default = null): mixed
    {
        $f = (array) $this->request?->query('f', []);
        if (array_key_exists($key, $f) && $f[$key] !== '' && $f[$key] !== null) return $f[$key];
        foreach ($this->filters() as $field) {
            if ($field->key() === $key && $field->getDefault() !== null) return $field->getDefault();
        }
        return $default;
    }

    /** "Rp 1.500.000" — disensor "Rp ••••" bila user hidesNominal (sama dengan web). */
    protected function rupiah(mixed $v): string
    {
        if ($this->user && method_exists($this->user, 'hidesNominal') && $this->user->hidesNominal()) {
            return \App\Http\Controllers\Api\StaffModuleApiController::NOMINAL_MASK;
        }
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    protected static function num(mixed $v): string
    {
        return number_format((float) $v, 0, ',', '.');
    }

    // ── Bukan daftar: endpoint daftar/detail modul tidak dipakai halaman ──────
    public function query(User $user, Request $request): Builder
    {
        return User::query()->whereRaw('1 = 0');
    }

    public function row(Model $model): array
    {
        return ['id' => $model->getKey(), 'title' => (string) $model->getKey()];
    }

    public function routes(): array
    {
        return [];
    }
}
