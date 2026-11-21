<?php

namespace App\AppModules;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use App\Support\WebMenu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Definisi satu menu billing yang tampil native di aplikasi MySkynet.
 *
 * Baca data memakai query() (salin scope controller index web); tulis data diteruskan ke
 * route web asli lewat WebProxy, jadi validasi/service/log/notifikasi identik dengan web.
 * Kontrak lengkap: docs/app-native-engine.md.
 */
abstract class AppModule
{
    /** User & request API yang sedang memakai modul (diisi controller lewat bind()). */
    protected ?User $user = null;
    protected ?Request $request = null;

    public function bind(User $user, Request $request): static
    {
        $this->user = $user;
        $this->request = $request;
        return $this;
    }

    // ── Identitas ────────────────────────────────────────────────────────────
    /** Kunci unik modul (dipakai di URL /api/staff/m/{key}). */
    abstract public function key(): string;

    /** Nama route menu web yang digantikan, mis. ['customers.index']. */
    abstract public function menuRoutes(): array;

    public function title(): string
    {
        return $this->menuItem()['label'] ?? Str::headline($this->key());
    }

    public function icon(): string
    {
        return $this->menuItem()['icon'] ?? 'fa-circle';
    }

    /** Permission lihat (default route menu pertama, tanpa akhiran "@from"). Tulis = "{permission}.edit". */
    public function permission(): string
    {
        return self::splitMenuRoute((string) ($this->menuRoutes()[0] ?? ''))[0];
    }

    /** Entri menuRoutes() "route@from" → [route, from|null]. */
    public static function splitMenuRoute(string $entry): array
    {
        $at = strpos($entry, '@');
        return $at === false ? [$entry, null] : [substr($entry, 0, $at), substr($entry, $at + 1) ?: null];
    }

    /**
     * Label tab bila beberapa modul berbagi satu item menu (mis. Departemen & Jabatan di
     * absensi.org.index). Hanya modul yang SEMUANYA punya tabLabel() yang dijadikan tab;
     * schema mendapat `tabs:[{key,label}]`. Default null (tanpa tab).
     */
    public function tabLabel(): ?string
    {
        return null;
    }

    // ── Hak akses (sama dengan web) ──────────────────────────────────────────
    public function canView(User $user): bool
    {
        return StaffApiController::canMenu($user, $this->permission());
    }

    public function canWrite(User $user): bool
    {
        return StaffApiController::canEdit($user, $this->permission());
    }

    /**
     * Izin per baris (opsional): 'edit' | 'delete' | key aksi. Default true —
     * mis. kembalikan false untuk 'delete' bila baris terkunci.
     */
    public function allows(string $ability, Model $model): bool
    {
        return true;
    }

    // ── Daftar ───────────────────────────────────────────────────────────────
    /** Builder Eloquent daftar & detail — WAJIB menyalin scope controller index web. */
    abstract public function query(User $user, Request $request): Builder;

    /**
     * Baris daftar: {id, title, subtitle, badge?:{label,tone}, meta?:string, avatar?:url}.
     */
    abstract public function row(Model $model): array;

    /** @return Field[] kolom daftar (info untuk tampilan tablet / urut). */
    public function listFields(): array
    {
        return [];
    }

    /** @return Field[] chip filter (select/date/toggle) — dikirim sebagai f[key]. */
    public function filters(): array
    {
        return [];
    }

    /** Kolom pencarian `q` (boleh relasi bertitik, mis. 'regional.name'). */
    public function searchable(): array
    {
        return [];
    }

    /** [kolom, arah] urutan default. */
    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    /** Kolom yang boleh dipakai `sort` (key => label). Default hanya kolom urutan default. */
    public function sortable(): array
    {
        $col = $this->defaultSort()[0] ?? null;
        return $col ? [$col => 'Default'] : [];
    }

    /**
     * Hook pencarian `q`: kembalikan true bila modul sudah menerapkan pencarian sendiri ke $q
     * (pencarian generik `searchable()` engine dilewati). Default false.
     * (Nama bukan applySearch() karena nama itu sudah dipakai helper protected di modul grup.)
     */
    public function handleSearch(Builder $q, string $term): bool
    {
        return false;
    }

    /**
     * Ringkasan di atas daftar (opsional): [['label'=>..,'value'=>..,'display'?:..,'type'?:'money'|'number'|'text','tone'?:..]].
     * $q = query daftar SETELAH cari & filter (sudah di-clone; bebas diubah). Default [] (tanpa `summary`).
     */
    public function listSummary(Builder $q, User $user): array
    {
        return [];
    }

    // ── Gabung DB perusahaan A & B (CompanyMerge) ───────────────────────────
    /**
     * Koneksi DB yang digabung untuk daftar (mis. ['mysql', 'mysql_b']) — padanan CompanyMerge::collect
     * di controller web. Default [] = satu koneksi (konteks perusahaan aktif, perilaku lama).
     * Bila >= 2 koneksi: engine menjalankan query() sekali per koneksi (koneksi default DB diganti selama
     * query dibangun & dijalankan), menggabung, mengurutkan (sort aktif) lalu mem-paginate di memori.
     * Id baris dari koneksi B diberi awalan "b:" — detail/form/ubah/hapus/aksi untuk id itu berjalan di
     * konteks perusahaan B (sama dengan ?c=b di web; WebProxy meneruskan c=b untuk staf bersama).
     * Helper: mergedConnections() = semua koneksi hanya untuk staf bersama (isSharedStaff), atau
     * allConnections() bila web selalu memindai dua DB (mis. tiket teknisi).
     */
    public function companies(User $user): array
    {
        return [];
    }

    /** Semua koneksi perusahaan (single-company -> hanya 'mysql'). */
    protected static function allConnections(): array
    {
        return app(\App\Services\CompanyContext::class)->allConnections();
    }

    /** Koneksi gabungan hanya untuk staf bersama (company_id null) — pola `if ($ctx->isSharedStaff())` web. */
    protected static function mergedConnections(): array
    {
        $ctx = app(\App\Services\CompanyContext::class);
        return $ctx->isSharedStaff() ? $ctx->allConnections() : [];
    }

    // ── Detail ───────────────────────────────────────────────────────────────
    /** @return Field[] */
    public function detailFields(): array
    {
        return $this->listFields();
    }

    /**
     * Isi detail. Default: field dari detailFields(). Boleh tambah
     * 'sections' => [['title' => .., 'fields' => [['label'=>..,'value'=>..,'display'=>..]]]].
     */
    public function detail(Model $model): array
    {
        return ['fields' => $this->resolveFields($this->detailFields(), $model)];
    }

    // ── Form & tulis ─────────────────────────────────────────────────────────
    /** @return Field[] field form (pakai ->on('create'|'edit') untuk field satu mode). */
    public function formFields(): array
    {
        return [];
    }

    /**
     * Route web untuk tulis. 'show'/'edit' (opsional) dipakai mengambil id baru dari URL redirect.
     * 'store' boleh `[routeName, fn(array $data): array]` bila route tambah butuh parameter dari isian
     * form (mis. `teknisi.my-items.submit` {item}); $data = isian aplikasi per key field.
     * @return array{store?:string|array|null, update?:?string, destroy?:?string, show?:?string, edit?:?string}
     */
    public function routes(): array
    {
        return [];
    }

    /** Metode HTTP route web `update`: PUT (default) | PATCH | POST. */
    public function updateMethod(): string
    {
        return 'PUT';
    }

    /** Metode HTTP route web `destroy`: DELETE (default) | POST. */
    public function destroyMethod(): string
    {
        return 'DELETE';
    }

    /**
     * true (default): sub-request WebProxy memakai `Accept: application/json` (validasi → 422 JSON).
     * false: `Accept: text/html` tanpa X-Requested-With — untuk controller yang bercabang di
     * expectsJson() dan jalur JSON-nya berbeda dari form web; error validasi dibaca dari sesi.
     */
    public function acceptJson(): bool
    {
        return true;
    }

    /** Parameter route web untuk baris (update/destroy). */
    public function routeParams(Model $model): array
    {
        return [$model->getRouteKey()];
    }

    /** Nilai awal form edit (default dari formFields). */
    public function formValues(Model $model): array
    {
        $out = [];
        foreach ($this->formFields() as $f) {
            $out[$f->key()] = $f->resolve($model);
        }
        return $out;
    }

    /**
     * Data aplikasi → input form web. Default: tiap field form mode ini dipetakan ke
     * inputName() + konversi tipe; field yang tidak dikirim aplikasi tidak ikut.
     */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = [];
        foreach ($this->formFieldsFor($mode) as $f) {
            if ($f->isReadonly()) continue;
            if ($f->isFileType()) {
                // File dikirim lewat multipart (StaffModuleApiController::files); di sini hanya daftar hapus.
                $input += self::removeInputFor($f, $data);
                continue;
            }
            if (array_key_exists($f->key(), $data)) {
                $input[$f->inputName()] = $f->inputValue($data[$f->key()]);
            }
        }

        return array_replace($input, $this->extraInput($mode, $model, $data));
    }

    /**
     * File `multiple` + removeInput(): `<key>__remove` dari aplikasi (daftar `value` file lama yang dihapus)
     * -> [removeInput => [...]]. Kosong bila tidak ada.
     */
    public static function removeInputFor(Field $f, array $data): array
    {
        $name = $f->isMultipleFile() ? $f->getRemoveInput() : null;
        $raw = $name ? ($data[$f->key() . '__remove'] ?? null) : null;
        if ($raw === null || $raw === '' || $raw === []) return [];
        $list = array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : null, (array) $raw), fn ($v) => $v !== null && $v !== ''));
        return $list ? [$name => $list] : [];
    }

    /** Input tetap tambahan ke web (mis. hidden input form web). */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return [];
    }

    /** @return Action[] */
    public function actions(): array
    {
        return [];
    }

    /** Opsi remote select besar: [['value'=>..,'label'=>..]]. `$this->user` tersedia. */
    public function options(string $field, string $q): array
    {
        return [];
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    /** @return Field[] */
    public function formFieldsFor(string $mode): array
    {
        return array_values(array_filter($this->formFields(), fn (Field $f) => $f->availableOn($mode)));
    }

    public function route(string $kind): ?string
    {
        $name = $this->routes()[$kind] ?? null;
        if (is_array($name)) $name = $name[0] ?? null;
        return is_string($name) && $name !== '' && Route::has($name) ? $name : null;
    }

    /** Parameter route `store` dari isian form (routes()['store'] = [route, fn($data)]); default []. */
    public function storeParams(array $data): array
    {
        $def = $this->routes()['store'] ?? null;
        $fn = is_array($def) ? ($def[1] ?? null) : null;
        return is_callable($fn) ? array_values((array) $fn($data)) : [];
    }

    public function action(string $key): ?Action
    {
        foreach ($this->actions() as $a) {
            if ($a->key() === $key) return $a;
        }
        return null;
    }

    /** Field → [{key,label,type,value,display}] (field hidden dilewati). */
    public function resolveFields(array $fields, Model $model): array
    {
        $out = [];
        foreach ($fields as $f) {
            if ($f->isHidden()) continue;
            $v = $f->resolve($model);
            $out[] = ['key' => $f->key(), 'label' => $f->label(), 'type' => $f->getType(), 'value' => $v, 'display' => $f->format($v, $model)];
        }
        return $out;
    }

    /**
     * Item menu web pertama milik modul (judul & ikon default): WebMenu::admin, lalu
     * WebMenu::staffPortal (teknisi/gudang/sales) dan WebMenu::reseller. Daftar item dibangun sekali
     * per request (atribut request) — bukan cache statis, jadi tidak bocor antar request/user.
     */
    protected function menuItem(): ?array
    {
        $entry = $this->menuRoutes()[0] ?? null;
        if (!$entry) return null;
        if (!array_key_exists($entry, $this->menuItemCache)) {
            [$name, $from] = self::splitMenuRoute($entry);
            $items = collect($this->menuItems())->where('route', $name);
            // "route@from" -> item dengan `from` sama; entri biasa -> utamakan item tanpa `from`.
            $this->menuItemCache[$entry] = $items->first(fn ($i) => ($i['from'] ?? null) === $from)
                ?? ($from === null ? $items->first() : null);
        }
        return $this->menuItemCache[$entry];
    }

    /** @var array<string, ?array> cache per instance (bukan statis) */
    private array $menuItemCache = [];

    /** Semua item menu web (admin + portal staf + portal reseller), datar. */
    private function menuItems(): array
    {
        $attrs = $this->request?->attributes;
        $key = '_app_module_menu_items';
        if ($attrs && is_array($cached = $attrs->get($key))) return $cached;

        $user = $this->user ?? new User();
        $flat = function (array $items): array {
            $out = [];
            foreach ($items as $i) {
                if (!is_array($i)) continue;
                if (isset($i['children']) && is_array($i['children'])) {
                    foreach ($i['children'] as $c) if (is_array($c) && isset($c['route'])) $out[] = $c;
                } elseif (isset($i['route'])) {
                    $out[] = $i;
                }
            }
            return $out;
        };
        $all = [];
        $try = function (callable $fn) use (&$all, $flat) {
            try {
                $all = array_merge($all, $flat($fn()));
            } catch (\Throwable) {
                // menu gagal dibangun — lewati sumber ini
            }
        };
        $try(fn () => collect(WebMenu::admin($user))->flatMap(fn ($g) => $g['items'] ?? [])->all());
        foreach (['teknisi', 'gudang', 'sales'] as $portal) {
            $try(fn () => WebMenu::staffPortal($user, $portal));
        }
        $try(fn () => WebMenu::reseller($user));

        $attrs?->set($key, $all);
        return $all;
    }
}
