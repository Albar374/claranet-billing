<?php

namespace App\Support\Features\Branch;

use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * ADMIN CABANG (Multi Cabang, 1.0.65) — kelola master cabang + profil, penugasan user,
 * pemetaan zona/regional → cabang, pratinjau & jalankan `branch:sync`, pengaturan fitur.
 *
 * Semua tabel cabang per perusahaan (koneksi default = perusahaan aktif). User selalu di
 * koneksi `mysql`, jadi pivot branch_user dibaca/ditulis LANGSUNG lewat DB::table() pada
 * koneksi aktif (bukan relasi Branch::users() yang berjalan di koneksi mysql).
 *
 * Filter data per cabang (BranchAccess) dimiliki modul inti; kelas ini hanya administrasi.
 */
class BranchAdmin
{
    public const PERMISSION = 'branches.index';
    public const PERMISSION_EDIT = 'branches.index.edit';

    /** Pengaturan fitur: key => [label, default]. */
    public const SETTINGS = [
        'branch_enabled'             => ['Multi Cabang aktif (pemisahan data & akses per cabang)', '0'],
        'branch_unassigned_sees_all' => ['User tanpa cabang melihat semua cabang', '1'],
        'branch_invoice_profile'     => ['Tampilkan identitas cabang di tagihan, portal & pesan WA', '0'],
    ];

    public const MAX_BANK_ACCOUNTS = 5;

    public static function ready(?string $conn = null): bool
    {
        try {
            $s = Schema::connection($conn ?? DB::getDefaultConnection());
            return $s->hasTable('branches') && $s->hasTable('branch_user')
                && $s->hasColumn('customers', 'branch_id') && $s->hasColumn('zones', 'branch_id')
                && $s->hasColumn('regionals', 'branch_id');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function setting(string $key): bool
    {
        $default = self::SETTINGS[$key][1] ?? '0';
        return (string) Setting::get($key, $default) === '1';
    }

    public static function saveSettings(array $values): void
    {
        foreach (self::SETTINGS as $key => [$label]) {
            Setting::set($key, !empty($values[$key]) ? '1' : '0', $label, 'boolean', 'branch');
        }
    }

    /** Fitur aktif (BranchAccess bila tersedia, fallback setting). */
    public static function enabled(): bool
    {
        return class_exists(BranchAccess::class) ? BranchAccess::enabled() : self::setting('branch_enabled');
    }

    /** Id cabang yang boleh dilihat user (null = tak dibatasi). */
    public static function allowedIds(?User $u = null): ?array
    {
        if (!class_exists(BranchAccess::class)) return null;
        try {
            return BranchAccess::allowedIds($u ?? auth()->user());
        } catch (\Throwable) {
            return null;
        }
    }

    /** Punya izin Edit menu Cabang. */
    public static function hasEditPermission(?User $u = null): bool
    {
        $u ??= auth()->user();
        if (!$u) return false;
        try {
            $ctx = app(DeveloperRoleContextService::class);
            if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
            return $ctx->canAccessPermission($u, self::PERMISSION_EDIT);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Boleh mengelola (tulis): izin Edit DAN tidak sedang dibatasi ke cabang tertentu
     * (user terbatas tidak boleh menambah dirinya ke cabang lain / memindah pemetaan).
     */
    public static function canManage(?User $u = null): bool
    {
        $u ??= auth()->user();
        return $u !== null && self::hasEditPermission($u) && self::allowedIds($u) === null;
    }

    // ── Cabang ───────────────────────────────────────────────────────────────

    /** Cabang yang tampil di halaman admin (user terbatas: hanya cabangnya). */
    public static function branches(?User $u = null): Collection
    {
        $q = Branch::query()->orderByDesc('is_active')->orderBy('name');
        $allowed = self::allowedIds($u);
        if ($allowed !== null) $q->whereIn('id', $allowed ?: [0]);
        $rows = $q->get();
        if ($rows->isEmpty()) return $rows;

        $ids = $rows->pluck('id')->all();
        $customers = DB::table('customers')->whereIn('branch_id', $ids)->groupBy('branch_id')
            ->selectRaw('branch_id, COUNT(*) as n')->pluck('n', 'branch_id');
        $zones = DB::table('zones')->whereIn('branch_id', $ids)->groupBy('branch_id')
            ->selectRaw('branch_id, COUNT(*) as n')->pluck('n', 'branch_id');
        $regionals = DB::table('regionals')->whereIn('branch_id', $ids)->groupBy('branch_id')
            ->selectRaw('branch_id, COUNT(*) as n')->pluck('n', 'branch_id');
        $users = DB::table('branch_user')->whereIn('branch_id', $ids)->groupBy('branch_id')
            ->selectRaw('branch_id, COUNT(*) as n')->pluck('n', 'branch_id');

        return $rows->each(function (Branch $b) use ($customers, $zones, $regionals, $users) {
            $b->setAttribute('customers_count', (int) ($customers[$b->id] ?? 0));
            $b->setAttribute('zones_count', (int) ($zones[$b->id] ?? 0));
            $b->setAttribute('regionals_count', (int) ($regionals[$b->id] ?? 0));
            $b->setAttribute('users_count', (int) ($users[$b->id] ?? 0));
        });
    }

    /** [id => "Nama (KODE)"] semua cabang (aktif dulu). */
    public static function branchOptions(bool $activeOnly = false): array
    {
        $q = Branch::query()->orderByDesc('is_active')->orderBy('name');
        if ($activeOnly) $q->where('is_active', true);
        return $q->get(['id', 'code', 'name', 'is_active'])
            ->mapWithKeys(fn (Branch $b) => [$b->id => $b->name . ' (' . $b->code . ')' . ($b->is_active ? '' : ' — nonaktif')])
            ->all();
    }

    /**
     * Simpan cabang (baru bila $branch null). $data sudah tervalidasi; bank_accounts berupa
     * array baris {bank, number, holder} (baris kosong dibuang). Logo diurus controller.
     */
    public static function save(array $data, ?Branch $branch = null): Branch
    {
        $branch ??= new Branch();
        $branch->fill([
            'code'         => mb_strtoupper(trim((string) $data['code'])),
            'name'         => trim((string) $data['name']),
            'is_active'    => (bool) ($data['is_active'] ?? true),
            'address'      => self::nullable($data['address'] ?? null),
            'phone'        => self::nullable($data['phone'] ?? null),
            'whatsapp'     => self::nullable($data['whatsapp'] ?? null),
            'email'        => self::nullable($data['email'] ?? null),
            'head_user_id' => !empty($data['head_user_id']) ? (int) $data['head_user_id'] : null,
            'bank_accounts'=> self::cleanBankAccounts($data['bank_accounts'] ?? []) ?: null,
            'invoice_note' => self::nullable($data['invoice_note'] ?? null),
        ]);
        $branch->save();
        return $branch;
    }

    public static function cleanBankAccounts(mixed $rows): array
    {
        $out = [];
        foreach ((array) $rows as $r) {
            if (!is_array($r)) continue;
            $bank = trim((string) ($r['bank'] ?? ''));
            $number = trim((string) ($r['number'] ?? ''));
            $holder = trim((string) ($r['holder'] ?? ''));
            if ($bank === '' && $number === '' && $holder === '') continue;
            $out[] = ['bank' => mb_substr($bank, 0, 60), 'number' => mb_substr($number, 0, 60), 'holder' => mb_substr($holder, 0, 120)];
            if (count($out) >= self::MAX_BANK_ACCOUNTS) break;
        }
        return $out;
    }

    /** Hapus cabang hanya bila tak ada pelanggan; zona/regional/user dilepas. Return pesan error atau null. */
    public static function delete(Branch $branch): ?string
    {
        $customers = DB::table('customers')->where('branch_id', $branch->id)->count();
        if ($customers > 0) {
            return "Cabang {$branch->name} masih memiliki {$customers} pelanggan — pindahkan pelanggan / nonaktifkan cabang saja.";
        }
        DB::transaction(function () use ($branch) {
            DB::table('zones')->where('branch_id', $branch->id)->update(['branch_id' => null]);
            DB::table('regionals')->where('branch_id', $branch->id)->update(['branch_id' => null]);
            if (Schema::hasColumn('prospect_customers', 'branch_id')) {
                DB::table('prospect_customers')->where('branch_id', $branch->id)->update(['branch_id' => null]);
            }
            DB::table('branch_user')->where('branch_id', $branch->id)->delete();
            $branch->delete();
        });
        if ($branch->logo_path) self::deleteLogo($branch->logo_path);
        return null;
    }

    public static function deleteLogo(?string $path): void
    {
        if (!$path || !str_starts_with($path, 'branches/')) return;
        try {
            Storage::disk('public')->delete($path);
        } catch (\Throwable) {
        }
    }

    public static function logoUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    // ── Penugasan user ───────────────────────────────────────────────────────

    /** Staf yang bisa ditugaskan (aktif, koneksi mysql). */
    public static function staffOptions(): Collection
    {
        return User::query()->where('is_active', true)->with('roles:id,name')->orderBy('name')
            ->get(['id', 'name', 'email', 'company_id']);
    }

    /** [branch_id => [user_id,...]] */
    public static function usersByBranch(): array
    {
        $out = [];
        foreach (DB::table('branch_user')->get(['branch_id', 'user_id']) as $r) {
            $out[(int) $r->branch_id][] = (int) $r->user_id;
        }
        return $out;
    }

    /** [user_id => [branch_id,...]] */
    public static function branchesByUser(): array
    {
        $out = [];
        foreach (DB::table('branch_user')->get(['branch_id', 'user_id']) as $r) {
            $out[(int) $r->user_id][] = (int) $r->branch_id;
        }
        return $out;
    }

    public static function userBranchIds(int $userId): array
    {
        return DB::table('branch_user')->where('user_id', $userId)->pluck('branch_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Ganti daftar user satu cabang. */
    public static function syncBranchUsers(int $branchId, array $userIds): void
    {
        $userIds = self::validUserIds($userIds);
        DB::transaction(function () use ($branchId, $userIds) {
            DB::table('branch_user')->where('branch_id', $branchId)->whereNotIn('user_id', $userIds ?: [0])->delete();
            $existing = DB::table('branch_user')->where('branch_id', $branchId)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            $now = now();
            $rows = [];
            foreach (array_diff($userIds, $existing) as $uid) {
                $rows[] = ['branch_id' => $branchId, 'user_id' => $uid, 'created_at' => $now, 'updated_at' => $now];
            }
            if ($rows) DB::table('branch_user')->insert($rows);
        });
    }

    /** Ganti daftar cabang satu user. */
    public static function syncUserBranches(int $userId, array $branchIds): void
    {
        $branchIds = array_values(array_unique(array_map('intval', array_filter($branchIds))));
        $branchIds = $branchIds ? Branch::query()->whereIn('id', $branchIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        DB::transaction(function () use ($userId, $branchIds) {
            DB::table('branch_user')->where('user_id', $userId)->whereNotIn('branch_id', $branchIds ?: [0])->delete();
            $existing = self::userBranchIds($userId);
            $now = now();
            $rows = [];
            foreach (array_diff($branchIds, $existing) as $bid) {
                $rows[] = ['branch_id' => $bid, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now];
            }
            if ($rows) DB::table('branch_user')->insert($rows);
        });
    }

    private static function validUserIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        if (!$ids) return [];
        return User::query()->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    // ── Pemetaan zona / regional ─────────────────────────────────────────────

    public static function zones(): Collection
    {
        $counts = DB::table('customers')->whereNotNull('zone_id')->groupBy('zone_id')
            ->selectRaw('zone_id, COUNT(*) as n')->pluck('n', 'zone_id');
        $regionals = DB::table('regionals')->pluck('name', 'id');
        return DB::table('zones')->orderBy('name')->get(['id', 'name', 'regional_id', 'reseller_id', 'is_active', 'branch_id'])
            ->map(function ($z) use ($counts, $regionals) {
                $z->customers = (int) ($counts[$z->id] ?? 0);
                $z->regional_name = $z->regional_id ? ($regionals[$z->regional_id] ?? null) : null;
                return $z;
            });
    }

    public static function regionals(): Collection
    {
        $counts = DB::table('customers')->whereNotNull('regional_id')->groupBy('regional_id')
            ->selectRaw('regional_id, COUNT(*) as n')->pluck('n', 'regional_id');
        $zones = DB::table('zones')->whereNotNull('regional_id')->groupBy('regional_id')
            ->selectRaw('regional_id, COUNT(*) as n')->pluck('n', 'regional_id');
        return DB::table('regionals')->orderBy('name')->get(['id', 'name', 'code', 'is_active', 'branch_id'])
            ->map(function ($r) use ($counts, $zones) {
                $r->customers = (int) ($counts[$r->id] ?? 0);
                $r->zones = (int) ($zones[$r->id] ?? 0);
                return $r;
            });
    }

    /**
     * Petakan baris tabel ('zones' | 'regionals') ke cabang. $map = [row_id => branch_id|''].
     * Return jumlah baris yang berubah.
     */
    public static function applyMap(string $table, array $map): int
    {
        if (!in_array($table, ['zones', 'regionals'], true)) return 0;
        $valid = array_flip(Branch::query()->pluck('id')->map(fn ($v) => (int) $v)->all());
        $current = DB::table($table)->whereIn('id', array_map('intval', array_keys($map)) ?: [0])->pluck('branch_id', 'id');
        $changed = 0;
        foreach ($map as $id => $branchId) {
            $id = (int) $id;
            if (!$current->has($id)) continue;
            $new = ($branchId === '' || $branchId === null) ? null : (int) $branchId;
            if ($new !== null && !isset($valid[$new])) continue;
            $old = $current[$id] === null ? null : (int) $current[$id];
            if ($old === $new) continue;
            DB::table($table)->where('id', $id)->update(['branch_id' => $new, 'updated_at' => now()]);
            $changed++;
        }
        return $changed;
    }

    // ── Sinkronisasi pelanggan (branch:sync) ─────────────────────────────────

    /**
     * Pratinjau setara `branch:sync --dry-run` (koneksi aktif): target pelanggan = zona.branch_id
     * → regional.branch_id. Return [fill, fill_by_branch, unmapped, force_changes, total, without_branch].
     */
    public static function syncPreview(): array
    {
        $rows = DB::table('customers as c')
            ->leftJoin('zones as z', 'z.id', '=', 'c.zone_id')
            ->leftJoin('regionals as r', 'r.id', '=', 'c.regional_id')
            ->selectRaw('c.branch_id as current_id, COALESCE(z.branch_id, r.branch_id) as target_id, COUNT(*) as n')
            ->groupBy('c.branch_id', DB::raw('COALESCE(z.branch_id, r.branch_id)'))
            ->get();

        $out = ['fill' => 0, 'fill_by_branch' => [], 'unmapped' => 0, 'force_changes' => 0, 'total' => 0, 'without_branch' => 0];
        foreach ($rows as $r) {
            $n = (int) $r->n;
            $cur = $r->current_id === null ? null : (int) $r->current_id;
            $tgt = $r->target_id === null ? null : (int) $r->target_id;
            $out['total'] += $n;
            if ($cur === null) {
                $out['without_branch'] += $n;
                if ($tgt === null) {
                    $out['unmapped'] += $n;
                } else {
                    $out['fill'] += $n;
                    $out['fill_by_branch'][$tgt] = ($out['fill_by_branch'][$tgt] ?? 0) + $n;
                }
            }
            if ($tgt !== null && $cur !== $tgt) $out['force_changes'] += $n;
        }
        return $out;
    }

    /**
     * Jalankan `branch:sync --connection=<koneksi aktif>` (hanya perusahaan aktif).
     * Return [exitCode, output].
     */
    public static function runSync(bool $force = false, bool $dryRun = false): array
    {
        $all = Artisan::all();
        if (!isset($all['branch:sync'])) {
            return [1, 'Perintah branch:sync belum tersedia.'];
        }
        $def = $all['branch:sync']->getDefinition();
        $opts = [];
        if ($force && $def->hasOption('force')) $opts['--force'] = true;
        if ($dryRun && $def->hasOption('dry-run')) $opts['--dry-run'] = true;
        // Hanya perusahaan aktif (koneksi default request ini).
        if ($def->hasOption('connection')) $opts['--connection'] = DB::getDefaultConnection();

        try {
            $code = Artisan::call('branch:sync', $opts);
            return [$code, trim(Artisan::output())];
        } catch (\Throwable $e) {
            report($e);
            return [1, 'Sinkronisasi gagal: ' . $e->getMessage()];
        }
    }

    private static function nullable(mixed $v): ?string
    {
        $v = trim((string) ($v ?? ''));
        return $v === '' ? null : $v;
    }
}
