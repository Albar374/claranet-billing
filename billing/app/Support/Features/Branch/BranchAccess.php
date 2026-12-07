<?php

namespace App\Support\Features\Branch;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — akses data per cabang (CONTRACT B).
 *
 * Tidak memakai Eloquent global scope (akan bocor ke command/scheduler/API/InvoiceService).
 * Filter dipasang EKSPLISIT di query list/laporan web lewat applyToCustomers()/applyViaCustomer().
 *
 *  - allowedIds()   : cabang yang BOLEH dilihat user (null = tanpa batas).
 *  - activeId()     : cabang yang dipilih di switcher header (session branch_active_id).
 *  - effectiveIds() : gabungan keduanya — INI yang dipakai list/laporan (null = tanpa filter).
 *
 * Semua method menerima ?User opsional (argumen terakhir) — wajib diisi untuk request API
 * Sanctum ($request->user()); default = user web yang login. Tanpa user (console/queue) = null.
 * Fitur mati (setting branch_enabled = 0) → semua method no-op (null / true).
 */
class BranchAccess
{
    public const SESSION_KEY = 'branch_active_id';

    /** Role yang selalu melihat semua cabang (selain Developer). */
    public const UNRESTRICTED_ROLES = ['Administrator'];

    /** Cache hasColumn per koneksi (skema tidak berubah di tengah proses). */
    private static array $columnCache = [];

    public static function enabled(): bool
    {
        return (bool) (int) Setting::get('branch_enabled', 0);
    }

    public static function unassignedSeesAll(): bool
    {
        return (bool) (int) Setting::get('branch_unassigned_sees_all', 1);
    }

    /** Tabel & kolom cabang sudah dimigrasi di koneksi tsb. */
    public static function ready(?string $conn = null): bool
    {
        $conn = $conn ?: DB::getDefaultConnection();
        if (array_key_exists($conn, self::$columnCache)) return self::$columnCache[$conn];
        try {
            $ok = Schema::connection($conn)->hasTable('branches')
                && Schema::connection($conn)->hasTable('branch_user')
                && Schema::connection($conn)->hasColumn('customers', 'branch_id');
        } catch (\Throwable) {
            $ok = false;
        }
        // Hanya cache hasil positif (migration bisa dijalankan belakangan dalam proses yang sama).
        if ($ok) self::$columnCache[$conn] = true;
        return $ok;
    }

    /**
     * Cabang yang boleh diakses user.
     * null = tanpa batas (fitur mati, tanpa user, console/queue, Developer/Administrator, atau
     * user tanpa baris branch_user saat branch_unassigned_sees_all = 1). Array (bisa kosong) = dibatasi.
     */
    public static function allowedIds(?User $u = null): ?array
    {
        if (!self::enabled()) return null;
        $u = $u ?: self::currentUser();
        if (!$u) return null;
        if (!self::ready()) return null;

        try {
            if ($u->isDeveloper() || $u->hasRole(self::UNRESTRICTED_ROLES)) return null;
        } catch (\Throwable) {
            // role tidak bisa dibaca → perlakukan sebagai user biasa
        }

        $ids = self::userBranchIds($u);
        if (empty($ids)) {
            return self::unassignedSeesAll() ? null : [];
        }
        return $ids;
    }

    /**
     * Cabang yang dipilih di switcher header (hanya web; API tanpa session → null).
     * Berlaku untuk user tanpa batas, atau user terbatas yang punya >1 cabang dan memilih salah satunya.
     */
    public static function activeId(?User $u = null): ?int
    {
        if (!self::enabled()) return null;
        $raw = self::sessionValue();
        if ($raw === null || $raw === '' || (int) $raw <= 0) return null;
        $id = (int) $raw;

        $allowed = self::allowedIds($u);
        if ($allowed === null) {
            return (self::currentUser() || $u) ? $id : null;
        }
        if (count($allowed) > 1 && in_array($id, $allowed, true)) return $id;
        return null;
    }

    /** Filter efektif untuk list/laporan: null = tanpa filter, array = whereIn branch_id. */
    public static function effectiveIds(?User $u = null): ?array
    {
        if (!self::enabled()) return null;
        $active = self::activeId($u);
        if ($active !== null) return [$active];
        return self::allowedIds($u);
    }

    /**
     * Filter query pelanggan (atau tabel lain yang punya kolom branch_id pelanggan).
     * Pelanggan dengan branch_id NULL hanya terlihat oleh user tanpa batas.
     *
     * @param  EloquentBuilder|QueryBuilder|Relation  $q
     * @return EloquentBuilder|QueryBuilder|Relation
     */
    public static function applyToCustomers($q, string $col = 'customers.branch_id', ?User $u = null)
    {
        $ids = self::effectiveIds($u);
        if ($ids === null) return $q;
        return $q->whereIn($col, $ids);
    }

    /**
     * Filter query tabel yang punya kolom customer_id (invoices, payments, tickets, ...).
     * Baris tanpa customer_id ikut tersaring untuk user terbatas.
     *
     * @param  EloquentBuilder|QueryBuilder|Relation  $q
     * @return EloquentBuilder|QueryBuilder|Relation
     */
    public static function applyViaCustomer($q, string $customerIdCol = 'customer_id', ?User $u = null)
    {
        $ids = self::effectiveIds($u);
        if ($ids === null) return $q;
        $conn = self::connectionOf($q);
        $sub = ($conn ? Customer::on($conn) : Customer::query())->select('id')->whereIn('branch_id', $ids);
        return $q->whereIn($customerIdCol, $sub);
    }

    /**
     * Boleh membuka detail pelanggan? Memakai allowedIds (bukan switcher) — switcher hanya
     * menyaring daftar, tidak memblokir detail cabang lain yang memang diizinkan.
     */
    public static function canAccessCustomer(Customer $c, ?User $u = null): bool
    {
        $ids = self::allowedIds($u);
        if ($ids === null) return true;
        if ($c->branch_id === null) return false;
        return in_array((int) $c->branch_id, $ids, true);
    }

    /** Calon pelanggan (prospect_customers.branch_id) boleh dibuka? */
    public static function canAccessProspect(?Model $p, ?User $u = null): bool
    {
        $ids = self::allowedIds($u);
        if ($ids === null || !$p) return true;
        $bid = $p->getAttribute('branch_id');
        return $bid !== null && in_array((int) $bid, $ids, true);
    }

    /**
     * Tiket boleh dibuka? Ikut cabang pelanggannya; tiket pemasangan/survei tanpa pelanggan
     * ikut cabang calon pelanggan (prospect_id).
     */
    public static function canAccessTicket(Model $t, ?User $u = null): bool
    {
        if (self::allowedIds($u) === null) return true;
        $conn = $t->getConnectionName() ?: DB::getDefaultConnection();
        if ($t->getAttribute('customer_id')) {
            $c = Customer::on($conn)->find($t->getAttribute('customer_id'));
            return $c ? self::canAccessCustomer($c, $u) : false;
        }
        if ($t->getAttribute('prospect_id')) {
            try {
                $bid = DB::connection($conn)->table('prospect_customers')->where('id', $t->getAttribute('prospect_id'))->value('branch_id');
            } catch (\Throwable) {
                $bid = null;
            }
            $ids = self::allowedIds($u);
            return $bid !== null && in_array((int) $bid, $ids, true);
        }
        return false;
    }

    /**
     * Filter daftar tiket: tiket berpelanggan ikut cabang pelanggan; tiket tanpa pelanggan
     * (pemasangan/survei dari calon pelanggan) ikut cabang calon pelanggan.
     *
     * @param  EloquentBuilder|QueryBuilder|Relation  $q
     */
    public static function applyToTickets($q, string $table = 'tickets', ?User $u = null)
    {
        $ids = self::effectiveIds($u);
        if ($ids === null) return $q;
        $conn = self::connectionOf($q);
        $customers = ($conn ? Customer::on($conn) : Customer::query())->select('id')->whereIn('branch_id', $ids);
        $prospects = ($conn ? DB::connection($conn) : DB::connection())->table('prospect_customers')->select('id')->whereIn('branch_id', $ids);
        return $q->where(function ($w) use ($table, $customers, $prospects) {
            $w->whereIn("{$table}.customer_id", $customers)
              ->orWhere(function ($p) use ($table, $prospects) {
                  $p->whereNull("{$table}.customer_id")->whereIn("{$table}.prospect_id", $prospects);
              });
        });
    }

    /** Cabang hasil pemetaan: zona.branch_id → regional.branch_id → null. */
    public static function resolveForCustomer(Customer $c): ?int
    {
        return self::resolveFor($c);
    }

    /** Sama dengan resolveForCustomer untuk model apa pun ber-zone_id/regional_id (mis. calon pelanggan). */
    public static function resolveFor(Model $m): ?int
    {
        $conn = $m->getConnectionName() ?: DB::getDefaultConnection();
        try {
            $zoneId = $m->getAttribute('zone_id');
            if ($zoneId && Schema::connection($conn)->hasColumn('zones', 'branch_id')) {
                $id = DB::connection($conn)->table('zones')->where('id', $zoneId)->value('branch_id');
                if ($id) return (int) $id;
            }
            $regionalId = $m->getAttribute('regional_id');
            if ($regionalId && Schema::connection($conn)->hasColumn('regionals', 'branch_id')) {
                $id = DB::connection($conn)->table('regionals')->where('id', $regionalId)->value('branch_id');
                if ($id) return (int) $id;
            }
        } catch (\Throwable) {
            // tabel belum ada → tanpa cabang
        }
        return null;
    }

    /** Cabang aktif yang terlihat oleh user (untuk dropdown/switcher). */
    public static function options(?User $u = null): Collection
    {
        if (!self::ready()) return collect();
        try {
            $q = Branch::query()->where('is_active', true)->orderBy('name');
            $ids = self::allowedIds($u);
            if ($ids !== null) $q->whereIn('id', $ids);
            return $q->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Set cabang aktif switcher (null/0 = semua). Return false bila cabang tidak diizinkan.
     */
    public static function setActiveId(?int $id, ?User $u = null): bool
    {
        if (!request()->hasSession()) return false;
        if (!$id) {
            request()->session()->forget(self::SESSION_KEY);
            return true;
        }
        if (!self::options($u)->contains('id', $id)) return false;
        request()->session()->put(self::SESSION_KEY, $id);
        return true;
    }

    // ── Penugasan user ↔ cabang (koneksi perusahaan aktif) ─────────────────────

    /** Id cabang yang ditugaskan ke user (tabel branch_user di koneksi perusahaan aktif). */
    public static function userBranchIds(User $u, ?string $conn = null): array
    {
        try {
            return DB::connection($conn ?: DB::getDefaultConnection())->table('branch_user')
                ->where('user_id', $u->id)->pluck('branch_id')
                ->map(fn ($v) => (int) $v)->unique()->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Ganti seluruh penugasan cabang user (koneksi perusahaan aktif). */
    public static function syncUserBranches(User $u, array $branchIds, ?string $conn = null): void
    {
        $db = DB::connection($conn ?: DB::getDefaultConnection());
        $ids = collect($branchIds)->map(fn ($v) => (int) $v)->filter()->unique()->values();
        $db->transaction(function () use ($db, $u, $ids) {
            $db->table('branch_user')->where('user_id', $u->id)->whereNotIn('branch_id', $ids->all())->delete();
            $have = $db->table('branch_user')->where('user_id', $u->id)->pluck('branch_id')->map(fn ($v) => (int) $v)->all();
            foreach ($ids->diff($have) as $bid) {
                $db->table('branch_user')->insert([
                    'branch_id' => $bid, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    // ── internal ────────────────────────────────────────────────────────────────

    private static function currentUser(): ?User
    {
        try {
            $u = auth()->user();
        } catch (\Throwable) {
            return null;
        }
        return $u instanceof User ? $u : null;
    }

    private static function sessionValue(): mixed
    {
        try {
            $req = request();
            if (!$req || !$req->hasSession()) return null;
            return $req->session()->get(self::SESSION_KEY);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function connectionOf($q): ?string
    {
        try {
            if ($q instanceof Relation) $q = $q->getQuery();
            if ($q instanceof EloquentBuilder) $q = $q->getQuery();
            if ($q instanceof QueryBuilder) return $q->getConnection()->getName();
        } catch (\Throwable) {
        }
        return null;
    }
}
