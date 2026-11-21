<?php

namespace App\AppModules\Reseller;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Reseller;
use App\Models\User;
use App\Support\WebMenu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Basis modul Portal Reseller (WebMenu::reseller, route group `reseller.*`).
 *
 * Akses: user portal-only reseller tidak punya permission menu (StaffApiController::canMenu → false),
 * jadi canView()/canWrite() meniru middleware grup route web: `auth` + `portal:reseller`
 * (CheckPortalAccess: developer, atau salah satu role ber-portal "reseller") + akun reseller harus ada
 * (ResellerPortalController::reseller() → 403 bila tidak ada). Portal tidak membedakan lihat/ubah.
 *
 * Scope: SETIAP query() wajib dibatasi ke reseller login (rid()) persis controller portal,
 * sehingga detail/ubah/hapus/aksi baris milik reseller lain → 404 dari mesin (find() lewat query()).
 */
abstract class ResellerModule extends AppModule
{
    /** Atribut request: cache reseller per user id, dibagi semua modul reseller dalam satu request. */
    private const RESELLERS_ATTR = '_reseller_module_resellers';

    /** @var array<int, Reseller|null> cache per instance (dipakai bila belum ada request ter-bind). */
    private array $resellers = [];

    /**
     * Sama dengan layouts/reseller-portal: auth()->user()->reseller ?? Reseller::where('user_id', ...).
     * Cache per request (atribut request) atau per instance — bukan statis, jadi tidak bocor antar request/user.
     */
    public function resellerFor(User $user): ?Reseller
    {
        $attrs = $this->request?->attributes;
        $cache = $attrs ? (array) $attrs->get(self::RESELLERS_ATTR, []) : $this->resellers;
        if (!array_key_exists($user->id, $cache)) {
            $cache[$user->id] = $user->reseller ?? Reseller::where('user_id', $user->id)->first();
            if ($attrs) $attrs->set(self::RESELLERS_ATTR, $cache);
            else $this->resellers = $cache;
        }
        return $cache[$user->id];
    }

    /**
     * Dulu mengosongkan cache statis (uji). Cache kini per request/instance sehingga otomatis hilang
     * tiap request baru — dipertahankan sebagai no-op agar pemanggil lama tetap jalan.
     */
    public static function flushResellers(): void
    {
    }

    /** Middleware `portal:reseller` (CheckPortalAccess). */
    public static function hasPortal(User $user): bool
    {
        if ($user->isDeveloper()) return true;
        $user->loadMissing('roles');
        return $user->roles->contains(fn ($role) => ($role->portal ?? '') === 'reseller');
    }

    public function canView(User $user): bool
    {
        return self::hasPortal($user) && $this->resellerFor($user) !== null;
    }

    /** Portal reseller tidak membedakan hak lihat/ubah: semua aksi web terbuka untuk reseller. */
    public function canWrite(User $user): bool
    {
        return $this->canView($user);
    }

    /** Reseller user yang sedang memakai modul (403 bila tidak ada — sama dengan controller). */
    protected function reseller(?User $user = null): Reseller
    {
        $u = $user ?? $this->user;
        $r = $u ? $this->resellerFor($u) : null;
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    protected function rid(?User $user = null): int
    {
        return (int) $this->reseller($user)->id;
    }

    /** Query order dipakai apa adanya (sama dengan web), tanpa opsi urut tambahan. */
    public function defaultSort(): array { return []; }
    public function sortable(): array { return []; }

    // ── Helper ───────────────────────────────────────────────────────────────
    /**
     * Ambil `q` lalu hapus dari request supaya pencarian generik mesin tidak ikut
     * (pencarian diterapkan di query() persis controller web). TODO engine: hook applySearch().
     */
    protected function takeSearch(Request $request): string
    {
        $term = trim((string) $request->query('q', ''));
        $request->query->remove('q');
        return $term;
    }

    protected function filterValue(?Request $request, string $key): mixed
    {
        $f = $request?->query('f', []);
        return is_array($f) ? ($f[$key] ?? null) : null;
    }

    /** Baris yang sedang dibuka (parameter {id} route API) — untuk nilai awal field aksi. */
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

    /** Field aksi dengan nilai awal dari baris yang dibuka. TODO engine: prefill field aksi dari baris. */
    protected function prefill(array $fields, ?\Closure $values = null): array
    {
        $m = $this->contextModel();
        if (!$m) return $fields;
        $vals = $values ? $values($m) : [];
        return array_map(function (Field $f) use ($m, $vals) {
            $v = array_key_exists($f->key(), $vals) ? $vals[$f->key()] : $f->resolve($m);
            return (clone $f)->default($v ?? $f->getDefault());
        }, $fields);
    }

    /** Id teknisi milik reseller (pivot reseller_teknisi, koneksi reseller). */
    protected function teknisiIds(?User $user = null): array
    {
        $r = $this->reseller($user);
        return DB::connection($r->getConnectionName() ?: config('database.default'))
            ->table('reseller_teknisi')->where('reseller_id', $r->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Opsi teknisi aktif reseller (dropdown penugasan web: $r->teknisi()->where('is_active', true)). */
    protected function teknisiOptions(bool $activeOnly = true): \Closure
    {
        return fn () => User::whereIn('id', $this->teknisiIds())
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    protected static function activeBadge(bool $active): array
    {
        return $active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'];
    }

    protected static function statusFilter(string $column = 'is_active'): Field
    {
        return Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
            ->apply(fn ($q, $v) => $q->where($q->qualifyColumn($column), $v === 'active'));
    }

    protected static function line(string $label, mixed $value, ?string $display = null): array
    {
        return ['label' => $label, 'value' => $value, 'display' => $display ?? (($value === null || $value === '') ? '-' : (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)))];
    }

    protected static function money(string $label, mixed $v): array
    {
        return ['label' => $label, 'value' => (float) $v, 'display' => Field::formatMoney($v)];
    }

    /** Opsi bulan "Y-m" (bulan ini mundur $back bulan). */
    protected static function monthOptions(int $back = 23, int $ahead = 0): array
    {
        $out = [];
        $start = now()->startOfMonth()->addMonths($ahead);
        for ($i = 0; $i <= $back + $ahead; $i++) {
            $m = $start->copy()->subMonths($i);
            $out[$m->format('Y-m')] = $m->locale('id')->isoFormat('MMMM YYYY');
        }
        return $out;
    }

    /** Nilai "Y-m" → [awal, akhir] bulan (default bulan ini, sama dengan web). */
    protected static function monthRange(?string $ym): array
    {
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $ym ?: now()->format('Y-m'))->startOfMonth();
        } catch (\Throwable) {
            $start = now()->startOfMonth();
        }
        return [$start, $start->copy()->endOfMonth()];
    }
}
