<?php

namespace App\AppModules\Portal;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Basis modul portal staf (teknisi / gudang / sales). User portal-only tidak punya permission
 * menu admin, jadi hak akses meniru middleware route portal web (`portal:<x>` =
 * CheckPortalAccess): Developer selalu boleh, selain itu salah satu role harus ber-portal <x>.
 * Portal tidak membedakan lihat/tulis → canWrite = canView. Query tiap modul menyalin scope
 * controller portal (tiket teknisi sendiri, lead/pelanggan milik sales sendiri, dsb.).
 */
abstract class PortalModule extends AppModule
{
    private array $ctxCache = [];

    /** teknisi | gudang | sales */
    abstract protected function portal(): string;

    /**
     * Sama dengan CheckPortalAccess::handle: kolom `portal` role; role lama tanpa `portal` memakai
     * nama role portal (Teknisi/Gudang/...); portal teknisi juga untuk role teknisi & teknisi mitra.
     */
    public static function hasPortal(User $user, string $portal): bool
    {
        if ($user->isDeveloper()) return true;
        $user->loadMissing('roles');
        $byRole = $user->roles->contains(function ($role) use ($portal) {
            if (!empty($role->portal)) return $role->portal === $portal;
            if (in_array($role->name, User::ADMIN_ROLES, true)) return false;
            return in_array($role->name, User::PORTAL_ROLES, true) && strtolower($role->name) === $portal;
        });
        if ($byRole) return true;
        return $portal === 'teknisi' && ($user->isTeknisiRole()
            || (method_exists($user, 'isTeknisiMitra') && $user->isTeknisiMitra()));
    }

    public function canView(User $user): bool
    {
        return self::hasPortal($user, $this->portal());
    }

    public function canWrite(User $user): bool
    {
        return $this->canView($user);
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    /**
     * Ambil `q` lalu hapus dari request agar pencarian generik engine tidak ikut
     * (pencarian diterapkan di query() persis controller portal). TODO engine: hook applySearch().
     */
    protected function takeSearch(Request $request): string
    {
        $term = trim((string) $request->query('q', ''));
        $request->query->remove('q');
        return $term;
    }

    protected function filterValue(Request $request, string $key): mixed
    {
        $f = $request->query('f', []);
        return is_array($f) ? ($f[$key] ?? null) : null;
    }

    /** Default filter web hanya untuk daftar — saat buka detail/aksi ({id}) baris tetap ditemukan. */
    protected function isListing(Request $request): bool
    {
        return $request->route('id') === null;
    }

    /** reseller_teknisi: id reseller bila teknisi ini milik reseller (null = teknisi ISP). */
    protected static function resellerIdOf(User $user): ?int
    {
        // Helper User (cek koneksi default lalu perusahaan lain — teknisi mitra Perusahaan B).
        if (method_exists($user, 'resellerIdAsTeknisi')) return $user->resellerIdAsTeknisi();
        $id = DB::table('reseller_teknisi')->where('user_id', $user->id)->value('reseller_id');
        return $id !== null ? (int) $id : null;
    }

    /** Baris yang sedang dibuka (parameter {id} route API) — nilai awal/opsi field aksi. */
    protected function contextModel(): ?Model
    {
        $id = $this->request?->route('id');
        if ($id === null || $id === '_' || !$this->user) return null;
        if (!array_key_exists((string) $id, $this->ctxCache)) {
            try {
                $this->ctxCache[(string) $id] = $this->query($this->user, $this->request)->whereKey($id)->first();
            } catch (\Throwable) {
                $this->ctxCache[(string) $id] = null;
            }
        }
        return $this->ctxCache[(string) $id];
    }

    /** Field aksi dengan nilai awal dari baris yang dibuka. */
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

    /** Nilai field lokasi "lat,lng" dari dua kolom. */
    protected static function latLng(mixed $lat, mixed $lng): ?string
    {
        if ($lat === null || $lng === null || $lat === '' || $lng === '') return null;
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 7, '.', ''), '0'), '.');
        return $f($lat) . ',' . $f($lng);
    }

    /** "lat,lng" (maps_pin) → [lat, lng]. */
    protected static function pin(?string $pin): array
    {
        [$lat, $lng] = array_pad(explode(',', (string) $pin, 2), 2, null);
        return [is_numeric(trim((string) $lat)) ? (float) $lat : null, is_numeric(trim((string) $lng)) ? (float) $lng : null];
    }

    /** Path storage publik → URL foto. */
    protected static function photo(?string $path): ?string
    {
        if (!$path) return null;
        return str_starts_with($path, 'http') ? $path : asset('storage/' . ltrim($path, '/'));
    }

    protected static function line(string $label, mixed $value, ?string $display = null): array
    {
        return ['label' => $label, 'value' => $value, 'display' => $display ?? (($value === null || $value === '') ? '-' : (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)))];
    }

    protected static function money(string $label, mixed $v): array
    {
        return ['label' => $label, 'value' => (float) $v, 'display' => Field::formatMoney($v)];
    }

    protected static function num(mixed $v): string
    {
        return Field::formatNumber($v ?? 0);
    }

    protected static function badgeOf(array $labels, array $tones, ?string $value): array
    {
        return ['label' => $labels[$value] ?? ucfirst((string) $value), 'tone' => $tones[$value] ?? 'neutral'];
    }

    protected static function names($collection): string
    {
        $n = collect($collection)->pluck('name')->filter()->implode(', ');
        return $n !== '' ? $n : '-';
    }

    /** Opsi bulan "Y-m" (24 bulan terakhir) untuk filter periode. */
    protected static function monthOptions(int $back = 24): array
    {
        $out = [];
        $start = now(Field::TZ)->startOfMonth();
        for ($i = 0; $i < $back; $i++) {
            $m = $start->copy()->subMonths($i);
            $out[$m->format('Y-m')] = $m->locale('id')->translatedFormat('F Y');
        }
        return $out;
    }

    /** Filter yang dibaca di query() (engine tidak menerapkan apa-apa). */
    protected static function readFilter(Field $f): Field
    {
        return $f->apply(fn () => null);
    }
}
