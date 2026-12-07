<?php

namespace App\Support\Features\Branch;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — operasional per cabang (konsumen BranchAccess):
 *  - Penugasan teknisi: teknisi cabang pelanggan tiket ditampilkan PALING ATAS di daftar pilihan;
 *    setting branch_strict_technicians (default 0) = HANYA teknisi cabang tsb. Bila cabang belum
 *    punya teknisi sama sekali, daftar tetap utuh (agar penugasan tidak buntu).
 *    Teknisi "milik" cabang = user di pivot branch_user cabang tsb.
 *  - Aplikasi staf: daftar/detail modul (customers, tiket, invoice, pembayaran, …) disaring cabang
 *    user token (scopeModuleQuery) — dipanggil oleh StaffModuleApiController.
 * Fitur mati (branch_enabled = 0) → semua method no-op (perilaku lama, urutan sama).
 */
class BranchStaff
{
    /** Cache hasColumn [conn.table.col => bool]. */
    private static array $columns = [];

    public static function strict(): bool
    {
        return (bool) (int) Setting::get('branch_strict_technicians', 0);
    }

    /**
     * Id user (teknisi) yang ditugaskan ke cabang. null = tanpa preferensi (fitur mati, cabang
     * kosong, tabel belum ada). Array = id user cabang (bisa kosong).
     */
    public static function technicianIdsFor(?int $branchId): ?array
    {
        if (!$branchId) return null;
        return self::technicianIdsForBranches([$branchId]);
    }

    /** Sama seperti technicianIdsFor() untuk beberapa cabang sekaligus. */
    public static function technicianIdsForBranches(?array $branchIds): ?array
    {
        $branchIds = array_values(array_filter(array_map('intval', (array) $branchIds)));
        if (!$branchIds || !BranchAccess::enabled() || !BranchAccess::ready()) return null;
        try {
            return DB::table('branch_user')->whereIn('branch_id', $branchIds)->pluck('user_id')
                ->map(fn ($v) => (int) $v)->unique()->values()->all();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Urutkan koleksi teknisi (wajib memuat kolom id): teknisi cabang di atas, sisanya di bawah
     * (urutan asli dipertahankan). Mode ketat → hanya teknisi cabang (bila ada).
     */
    public static function arrange(Collection $techs, ?int $branchId): Collection
    {
        return self::arrangeByIds($techs, self::technicianIdsFor($branchId));
    }

    /** arrange() untuk halaman tanpa tiket tertentu: cabang efektif user yang membuka (switcher/akses). */
    public static function arrangeForUser(Collection $techs, ?User $u = null): Collection
    {
        if (!BranchAccess::enabled()) return $techs;
        return self::arrangeByIds($techs, self::technicianIdsForBranches(BranchAccess::effectiveIds($u)));
    }

    /**
     * Teknisi pilihan untuk penugasan otomatis: teknisi cabang bila ada, selain itu semua
     * (mode non-ketat juga memprioritaskan cabang — auto-assign tidak menyeberang cabang bila bisa).
     */
    public static function preferred(Collection $techs, ?int $branchId): Collection
    {
        $ids = self::technicianIdsFor($branchId);
        if ($ids === null) return $techs;
        $in = $techs->filter(fn ($u) => in_array((int) $u->id, $ids, true))->values();
        return $in->isNotEmpty() ? $in : $techs;
    }

    /**
     * Versi array opsi [id => nama] (aplikasi staf): cabang user token di atas / ketat = hanya cabang.
     * Urutan kunci dipertahankan.
     */
    public static function arrangeOptions(array $options, ?User $u = null): array
    {
        if (!BranchAccess::enabled() || !$u) return $options;
        $ids = self::technicianIdsForBranches(BranchAccess::effectiveIds($u));
        if ($ids === null) return $options;
        $in = $out = [];
        foreach ($options as $id => $name) {
            if (in_array((int) $id, $ids, true)) $in[$id] = $name; else $out[$id] = $name;
        }
        if (!$in) return $options;
        return self::strict() ? $in : $in + $out;
    }

    /** Cabang tiket: cabang pelanggan → cabang calon pelanggan (tiket pemasangan) → null. */
    public static function branchIdForTicket(?Ticket $t): ?int
    {
        if (!$t || !BranchAccess::enabled()) return null;
        try {
            $id = $t->customer?->branch_id;
            if (!$id && $t->prospect_id) $id = $t->prospect?->branch_id;
            return $id ? (int) $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Cabang pelanggan berdasarkan id (form tiket baru). */
    public static function branchIdForCustomer($customerId): ?int
    {
        if (!$customerId || !BranchAccess::enabled() || !BranchAccess::ready()) return null;
        try {
            $id = Customer::whereKey((int) $customerId)->value('branch_id');
            return $id ? (int) $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Tabel ber-customer_id yang disaring lewat pelanggan (selaras dengan filter web agent inti). */
    public const VIA_CUSTOMER_TABLES = ['invoices', 'payments', 'relocation_tickets', 'customer_dismantles'];

    /** Awalan permission modul portal (teknisi/gudang/sales/mitra) — tidak disaring cabang. */
    private const PORTAL_PREFIXES = ['teknisi.', 'tk.', 'gudang.', 'salesportal.', 'reseller.', 'kemitraan.'];

    /**
     * Saring query modul aplikasi staf (StaffModuleApiController: daftar + detail). Modul portal
     * (teknisi/gudang/sales/mitra — data milik user sendiri, mis. tiket yang ditugaskan lintas cabang)
     * dibiarkan apa adanya.
     */
    public static function scopeModule(\App\AppModules\AppModule $m, Builder $q, ?User $u): Builder
    {
        if (!$u || !BranchAccess::enabled()) return $q;
        try {
            if ($m instanceof \App\AppModules\Portal\PortalModule || $m instanceof \App\AppModules\Reseller\ResellerModule) return $q;
            $perm = $m->permission();
            foreach (self::PORTAL_PREFIXES as $p) {
                if (str_starts_with($perm, $p)) return $q;
            }
        } catch (\Throwable) {
            return $q;
        }
        return self::scopeModuleQuery($q, $u);
    }

    /**
     * Saring query berdasarkan cabang user token ($request->user()).
     * customers / prospect_customers → kolom branch_id; tickets → cabang pelanggan atau calon
     * pelanggan (tiket pemasangan); VIA_CUSTOMER_TABLES → lewat pelanggan.
     * Tabel lain tidak disentuh. User tanpa batas / fitur mati → query apa adanya.
     */
    public static function scopeModuleQuery(Builder $q, ?User $u): Builder
    {
        if (!$u || !BranchAccess::enabled()) return $q;
        try {
            $ids = BranchAccess::effectiveIds($u);
            if ($ids === null) return $q;

            $model = $q->getModel();
            $table = $model->getTable();
            $conn  = $q->getQuery()->getConnection()->getName();
            if (!BranchAccess::ready($conn)) return $q;

            if ($table === 'customers') {
                return BranchAccess::applyToCustomers($q, 'customers.branch_id', $u);
            }
            if ($table === 'prospect_customers') {
                return self::hasColumn($conn, 'prospect_customers', 'branch_id')
                    ? $q->whereIn('prospect_customers.branch_id', $ids) : $q;
            }
            if ($table === 'tickets') {
                return BranchAccess::applyToTickets($q, 'tickets', $u);
            }
            if (in_array($table, self::VIA_CUSTOMER_TABLES, true) && self::hasColumn($conn, $table, 'customer_id')) {
                return BranchAccess::applyViaCustomer($q, $table . '.customer_id', $u);
            }
        } catch (\Throwable $e) {
            Log::warning('[BranchStaff] saring modul gagal: ' . $e->getMessage());
        }
        return $q;
    }

    // ── internal ────────────────────────────────────────────────────────────

    private static function arrangeByIds(Collection $techs, ?array $ids): Collection
    {
        if ($ids === null) return $techs;
        [$in, $out] = $techs->partition(fn ($u) => in_array((int) $u->id, $ids, true));
        if ($in->isEmpty()) return $techs;
        if (self::strict()) return $in->values();
        return $in->values()->concat($out->values())->values();
    }

    private static function hasColumn(string $conn, string $table, string $col): bool
    {
        $k = "{$conn}.{$table}.{$col}";
        if (!array_key_exists($k, self::$columns)) {
            try {
                self::$columns[$k] = Schema::connection($conn)->hasColumn($table, $col);
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$columns[$k];
    }
}
