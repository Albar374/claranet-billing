<?php

namespace App\Support\Features\Branch;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use App\Services\Analytics\RevenueForecastService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * LAPORAN PER CABANG (/laporan-cabang, permission branch-reports.index, baca-saja).
 *
 * Kinerja per cabang (atau per area di dalam satu cabang untuk drill-down) pada periode terpilih:
 *  - Pelanggan aktif      : status 'active' saat ini (snapshot).
 *  - Pelanggan baru       : join_date di periode (sama dengan Laporan Owner).
 *  - Berhenti             : status 'inactive' dengan updated_at di periode (heuristik dashboard / Analitik Bisnis).
 *  - MRC                  : Σ nilai bulanan pelanggan aktif — rumus RevenueForecastService::valueOf
 *                           (paket + addon − diskon bulan berjalan, sama dengan generate tagihan massal).
 *  - Tagihan terbit       : invoice_date di periode, status bukan cancelled/temporarily_off (count + nominal).
 *  - Terbayar             : bagian terbayar dari tagihan terbit tsb (lunas → total; sebagian → paid_amount).
 *  - Collection rate      : terbayar / nominal tagihan terbit.
 *  - Tunggakan            : sisa tagihan unpaid/overdue/partial yang sudah jatuh tempo, periode s.d. akhir
 *                           periode terpilih (keadaan sekarang). % = pelanggan AKTIF yang menunggak / pelanggan aktif.
 *  - Tiket gangguan       : tiket ber-pelanggan selain 'pemasangan' dibuat di periode; rata-rata jam selesai
 *                           = created_at → COALESCE(closed_at, resolved_at) untuk tiket resolved/closed.
 *
 * Cakupan: pelanggan langsung ISP (reseller_id NULL), perusahaan aktif (koneksi default). Akses cabang:
 * BranchAccess::effectiveIds($user) — user terbatas hanya melihat cabangnya; baris "Tanpa cabang"
 * (branch_id NULL) hanya untuk user tanpa batas. Nominal disensor di tampilan untuk hidesNominal().
 * Saklar: mengikuti fitur Multi Cabang (setting branch_enabled, default 0).
 */
final class BranchReport
{
    public const PERMISSION = 'branch-reports.index';

    public const NO_BRANCH = 0;
    public const NO_BRANCH_LABEL = 'Tanpa cabang';
    public const NO_ZONE_LABEL = 'Tanpa area';

    public const MAX_RANGE_DAYS = 366;
    public const TREND_MONTHS = 12;
    public const TOP_UNPAID = 20;

    /** Metrik grafik tren (kunci series). */
    public const TREND_METRICS = [
        'paid'       => 'Terbayar',
        'issued'     => 'Tagihan terbit',
        'collection' => 'Collection rate (%)',
        'new'        => 'Pelanggan baru',
        'tickets'    => 'Tiket gangguan',
    ];
    public const MONEY_METRICS = ['paid', 'issued'];

    private const ISSUED_EXCLUDED = ['cancelled', 'temporarily_off'];
    private const PAID = ['paid', 'verified'];
    private const UNPAID = ['unpaid', 'overdue', 'partial'];

    /** @var array<string,bool> */
    private static array $columns = [];

    // ── Saklar & akses ──────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return BranchAccess::enabled() && BranchAccess::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Cabang yang boleh dilihat user di laporan (null = semua + baris "Tanpa cabang"). */
    public static function scopeIds(?User $user = null): ?array
    {
        try {
            $ids = BranchAccess::effectiveIds($user);
        } catch (\Throwable) {
            return null;
        }
        return $ids === null ? null : array_values(array_unique(array_map('intval', $ids)));
    }

    /** Boleh membuka drill-down cabang $branch (0 = tanpa cabang)? */
    public static function canSeeBranch(?array $ids, int $branch): bool
    {
        if ($ids === null) return true;
        return $branch !== self::NO_BRANCH && in_array($branch, $ids, true);
    }

    public static function hidesMoney(?User $user): bool
    {
        return $user && method_exists($user, 'hidesNominal') && $user->hidesNominal();
    }

    /** Boleh melihat nama pelanggan (daftar tunggakan teratas)? = punya akses menu Pelanggan. */
    public static function canSeeCustomers(?User $user): bool
    {
        if (!$user) return false;
        try {
            return StaffApiController::canMenu($user, 'customers.index');
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Filter & periode ────────────────────────────────────────────────────

    /**
     * Normalisasi filter: mode 'month' (period YYYY-MM) atau 'range' (from/to Y-m-d, maks MAX_RANGE_DAYS).
     * branch: null = semua cabang; 0 = tanpa cabang; >0 = id cabang (drill-down).
     */
    public static function filters(array $in): array
    {
        $mode = ($in['mode'] ?? 'month') === 'range' ? 'range' : 'month';
        $period = self::normalizePeriod($in['period'] ?? null);
        $date = function ($v) {
            $v = trim((string) $v);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
            try {
                $d = Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
                return $d->format('Y-m-d') === $v ? $d : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $date($in['from'] ?? null);
        $to = $date($in['to'] ?? null);
        if ($mode === 'range') {
            $from ??= Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
            $to ??= now()->startOfDay();
            if ($to->lt($from)) [$from, $to] = [$to, $from];
            if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) $from = $to->copy()->subDays(self::MAX_RANGE_DAYS);
        } else {
            $from = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
            $to = $from->copy()->endOfMonth()->startOfDay();
        }
        $b = $in['branch'] ?? null;
        $branch = ($b === null || $b === '' || !is_numeric($b) || (int) $b < 0) ? null : (int) $b;

        return ['mode' => $mode, 'period' => $period, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'branch' => $branch];
    }

    public static function normalizePeriod(mixed $period): string
    {
        $p = trim((string) $period);
        if (preg_match('/^(\d{4})-(\d{2})$/', $p, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return $p;
        }
        return now()->format('Y-m');
    }

    /** @return array{0: Carbon, 1: Carbon} awal hari "from" & akhir hari "to" */
    public static function range(array $f): array
    {
        return [Carbon::parse($f['from'])->startOfDay(), Carbon::parse($f['to'])->endOfDay()];
    }

    public static function label(array $f): string
    {
        if ($f['mode'] === 'month') return self::monthLabel($f['period']);
        [$s, $e] = self::range($f);
        return $s->format('d/m/Y') . ' – ' . $e->format('d/m/Y');
    }

    public static function monthLabel(string $ym): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $ym . '-01')->locale('id')->isoFormat('MMMM YYYY');
        } catch (\Throwable) {
            return $ym;
        }
    }

    /** @return array<string,string> 24 bulan terakhir (terbaru dulu) */
    public static function periodOptions(int $months = 24): array
    {
        $out = [];
        $m = now()->startOfMonth();
        for ($i = 0; $i < $months; $i++) {
            $p = $m->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $out[$p] = self::monthLabel($p);
        }
        return $out;
    }

    // ── Master cabang ───────────────────────────────────────────────────────

    /** @return array<int, array{id:int,code:string,name:string,is_active:bool}> cabang yang terlihat (id => data) */
    public static function branches(?array $ids): array
    {
        try {
            if (!Schema::hasTable('branches')) return [];
            $q = DB::table('branches')->orderBy('name');
            if ($ids !== null) $q->whereIn('id', $ids ?: [0]);
            $out = [];
            foreach ($q->get(['id', 'code', 'name', 'is_active']) as $b) {
                $out[(int) $b->id] = ['id' => (int) $b->id, 'code' => (string) $b->code, 'name' => (string) $b->name, 'is_active' => (bool) $b->is_active];
            }
            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    public static function branchName(int $branch, ?array $ids = null): string
    {
        if ($branch === self::NO_BRANCH) return self::NO_BRANCH_LABEL;
        return self::branches($ids)[$branch]['name'] ?? ('Cabang #' . $branch);
    }

    // ── Query dasar ─────────────────────────────────────────────────────────

    private static function hasColumn(string $table, string $column): bool
    {
        $k = DB::getDefaultConnection() . '.' . $table . '.' . $column;
        if (!array_key_exists($k, self::$columns)) {
            try {
                self::$columns[$k] = Schema::hasColumn($table, $column);
            } catch (\Throwable) {
                self::$columns[$k] = false;
            }
        }
        return self::$columns[$k];
    }

    public static function flush(): void
    {
        self::$columns = [];
    }

    /** Terapkan cakupan pelanggan (ISP, cabang terlihat, opsional satu cabang) ke query yang memuat alias "c". */
    private static function scope(Builder $q, ?array $ids, ?int $branch): Builder
    {
        if (self::hasColumn('customers', 'reseller_id')) $q->whereNull('c.reseller_id');
        if ($ids !== null) $q->whereIn('c.branch_id', $ids ?: [0]);
        if ($branch !== null) {
            $branch === self::NO_BRANCH ? $q->whereNull('c.branch_id') : $q->where('c.branch_id', $branch);
        }
        return $q;
    }

    /** Ekspresi kunci kelompok: per cabang atau per area (zona). */
    private static function groupExpr(string $group): string
    {
        return $group === 'zone' ? 'COALESCE(c.zone_id, 0)' : 'COALESCE(c.branch_id, 0)';
    }

    private static function ymExpr(string $col): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$col})" : "DATE_FORMAT({$col}, '%Y-%m')";
    }

    private static function emptyRow(int $key, string $name): array
    {
        return ['key' => $key, 'name' => $name, 'active' => 0, 'new' => 0, 'stopped' => 0, 'mrc' => 0.0,
            'issued_count' => 0, 'issued_amount' => 0.0, 'paid_amount' => 0.0,
            'arrears' => 0.0, 'arrears_customers' => 0, 'arrears_active' => 0,
            'tickets' => 0, 'resolved' => 0, 'resolve_hours_sum' => 0.0];
    }

    private static function finish(array $r): array
    {
        foreach (['mrc', 'issued_amount', 'paid_amount', 'arrears'] as $k) $r[$k] = round((float) $r[$k], 2);
        $r['collection_rate'] = $r['issued_amount'] > 0 ? round($r['paid_amount'] / $r['issued_amount'] * 100, 1) : null;
        $r['arrears_pct'] = $r['active'] > 0 ? round($r['arrears_active'] / $r['active'] * 100, 1) : null;
        $r['avg_resolve_hours'] = $r['resolved'] > 0 ? round($r['resolve_hours_sum'] / $r['resolved'], 1) : null;
        return $r;
    }

    // ── Agregasi ────────────────────────────────────────────────────────────

    /**
     * Baris per cabang ($group = 'branch') atau per area di satu cabang ($group = 'zone', $branch wajib).
     * @return array{rows: array<int,array>, totals: array, from: Carbon, to: Carbon}
     */
    public static function build(array $f, ?array $ids, string $group = 'branch'): array
    {
        $group = $group === 'zone' ? 'zone' : 'branch';
        $branch = $f['branch'] ?? null;
        [$from, $to] = self::range($f);
        $g = self::groupExpr($group);
        $rows = [];
        $row = function (int $k) use (&$rows) {
            $rows[$k] ??= self::emptyRow($k, '');
        };

        // Kerangka baris: semua cabang terlihat (+ "Tanpa cabang" untuk user tanpa batas).
        if ($group === 'branch') {
            foreach (self::branches($ids) as $id => $b) {
                if ($branch !== null && $branch !== $id) continue;
                $rows[$id] = self::emptyRow($id, $b['name']);
            }
            if ($ids === null && ($branch === null || $branch === self::NO_BRANCH)) {
                $rows[self::NO_BRANCH] = self::emptyRow(self::NO_BRANCH, self::NO_BRANCH_LABEL);
            }
        }

        // 1. Pelanggan: aktif (snapshot), baru (join_date), berhenti (inactive, updated_at).
        try {
            $q = self::scope(DB::table('customers as c'), $ids, $branch)
                ->selectRaw("{$g} as g,
                    SUM(CASE WHEN c.status = 'active' THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN c.join_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as new_n,
                    SUM(CASE WHEN c.status = 'inactive' AND c.updated_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as stopped",
                    [$from->toDateString(), $to->toDateString(), $from->toDateTimeString(), $to->toDateTimeString()])
                ->groupByRaw($g);
            foreach ($q->get() as $r) {
                $k = (int) $r->g;
                $row($k);
                $rows[$k]['active'] = (int) $r->active;
                $rows[$k]['new'] = (int) $r->new_n;
                $rows[$k]['stopped'] = (int) $r->stopped;
            }
        } catch (\Throwable $e) {
            Log::info('[BranchReport] pelanggan gagal: ' . $e->getMessage());
        }

        // 2. MRC pelanggan aktif (rumus Proyeksi Pendapatan / generate massal).
        try {
            $pricing = (new RevenueForecastService(null, 'isp', []))->pricing();
            $cols = array_values(array_filter(RevenueForecastService::valueColumns(),
                fn ($c) => $c === 'id' || self::hasColumn('customers', $c)));
            $month = now()->startOfMonth();
            self::scope(DB::table('customers as c'), $ids, $branch)->where('c.status', 'active')
                ->select(array_map(fn ($c) => 'c.' . $c, $cols))->selectRaw("{$g} as g")
                ->chunkById(2000, function ($chunk) use (&$rows, $row, $pricing, $month) {
                    foreach ($chunk as $c) {
                        $k = (int) $c->g;
                        $row($k);
                        $rows[$k]['mrc'] += RevenueForecastService::valueOf($c, $pricing, $month)['value'];
                    }
                }, 'c.id', 'id');
        } catch (\Throwable $e) {
            Log::info('[BranchReport] MRC gagal: ' . $e->getMessage());
        }

        // 3. Tagihan terbit & terbayar.
        try {
            $paid = "'" . implode("','", self::PAID) . "'";
            $q = self::scope(DB::table('invoices as i')->join('customers as c', 'c.id', '=', 'i.customer_id'), $ids, $branch)
                ->whereNotIn('i.status', self::ISSUED_EXCLUDED)
                ->whereBetween('i.invoice_date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw("{$g} as g, COUNT(*) as n, COALESCE(SUM(i.total_amount), 0) as amt,
                    COALESCE(SUM(CASE WHEN i.status IN ({$paid}) THEN i.total_amount
                        WHEN i.paid_amount > i.total_amount THEN i.total_amount ELSE i.paid_amount END), 0) as pa")
                ->groupByRaw($g);
            foreach ($q->get() as $r) {
                $k = (int) $r->g;
                $row($k);
                $rows[$k]['issued_count'] = (int) $r->n;
                $rows[$k]['issued_amount'] = (float) $r->amt;
                $rows[$k]['paid_amount'] = (float) $r->pa;
            }
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tagihan gagal: ' . $e->getMessage());
        }

        // 4. Tunggakan (sudah jatuh tempo, periode tagihan s.d. akhir periode terpilih).
        try {
            $q = self::scope(DB::table('invoices as i')->join('customers as c', 'c.id', '=', 'i.customer_id'), $ids, $branch)
                ->whereIn('i.status', self::UNPAID)
                ->whereColumn('i.total_amount', '>', 'i.paid_amount')
                ->whereRaw('COALESCE(i.due_date, i.invoice_date) < ?', [now()->toDateString()])
                ->where('i.period_start', '<=', $to->toDateString())
                ->selectRaw("{$g} as g, COALESCE(SUM(i.total_amount - i.paid_amount), 0) as amt,
                    COUNT(DISTINCT i.customer_id) as n,
                    COUNT(DISTINCT CASE WHEN c.status = 'active' THEN i.customer_id END) as na")
                ->groupByRaw($g);
            foreach ($q->get() as $r) {
                $k = (int) $r->g;
                $row($k);
                $rows[$k]['arrears'] = (float) $r->amt;
                $rows[$k]['arrears_customers'] = (int) $r->n;
                $rows[$k]['arrears_active'] = (int) $r->na;
            }
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tunggakan gagal: ' . $e->getMessage());
        }

        // 5. Tiket gangguan + rata-rata jam selesai.
        try {
            $hasClosed = self::hasColumn('tickets', 'closed_at');
            $q = self::scope(DB::table('tickets as t')->join('customers as c', 'c.id', '=', 't.customer_id'), $ids, $branch)
                ->whereBetween('t.created_at', [$from->toDateTimeString(), $to->toDateTimeString()]);
            if (self::hasColumn('tickets', 'type')) {
                $q->where(fn ($w) => $w->whereNull('t.type')->orWhere('t.type', '!=', 'pemasangan'));
            }
            $cols = ['t.id', 't.status', 't.created_at', 't.resolved_at'];
            if ($hasClosed) $cols[] = 't.closed_at';
            $q->select($cols)->selectRaw("{$g} as g")
                ->chunkById(5000, function ($chunk) use (&$rows, $row) {
                    foreach ($chunk as $t) {
                        $k = (int) $t->g;
                        $row($k);
                        $rows[$k]['tickets']++;
                        if (!in_array($t->status, ['resolved', 'closed'], true)) continue;
                        $done = ($t->closed_at ?? null) ?: $t->resolved_at;
                        if (!$done || !$t->created_at) continue;
                        $h = Carbon::parse($t->created_at)->diffInMinutes(Carbon::parse($done), false) / 60;
                        if ($h < 0) continue;
                        $rows[$k]['resolved']++;
                        $rows[$k]['resolve_hours_sum'] += $h;
                    }
                }, 't.id', 'id');
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tiket gagal: ' . $e->getMessage());
        }

        // Nama baris + urutan.
        $names = $group === 'zone' ? self::zoneNames() : array_map(fn ($b) => $b['name'], self::branches(null));
        foreach ($rows as $k => &$r) {
            if ($r['name'] === '') {
                $r['name'] = $k === 0
                    ? ($group === 'zone' ? self::NO_ZONE_LABEL : self::NO_BRANCH_LABEL)
                    : ($names[$k] ?? (($group === 'zone' ? 'Area #' : 'Cabang #') . $k));
            }
            $r = self::finish($r);
        }
        unset($r);
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => [$a['key'] === 0, $group === 'zone' ? -$a['active'] : 0, $a['name']]
            <=> [$b['key'] === 0, $group === 'zone' ? -$b['active'] : 0, $b['name']]);

        $totals = self::emptyRow(-1, 'Total');
        foreach ($rows as $r) {
            foreach (['active', 'new', 'stopped', 'mrc', 'issued_count', 'issued_amount', 'paid_amount', 'arrears',
                'arrears_customers', 'arrears_active', 'tickets', 'resolved', 'resolve_hours_sum'] as $k) {
                $totals[$k] += $r[$k];
            }
        }

        return ['rows' => $rows, 'totals' => self::finish($totals), 'from' => $from, 'to' => $to];
    }

    /**
     * Tren TREND_MONTHS bulan (berakhir di bulan akhir periode) per cabang.
     * @return array{months: string[], labels: string[], series: array<int, array{key:int,name:string,issued:float[],paid:float[],collection:(float|null)[],new:int[],tickets:int[]}>}
     */
    public static function trend(array $f, ?array $ids): array
    {
        $branch = $f['branch'] ?? null;
        [, $to] = self::range($f);
        $end = $to->copy()->startOfMonth();
        $start = $end->copy()->subMonthsNoOverflow(self::TREND_MONTHS - 1);
        $last = $end->copy()->endOfMonth();
        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonthNoOverflow()) $months[] = $m->format('Y-m');
        $idx = array_flip($months);
        $g = self::groupExpr('branch');

        $series = [];
        $ensure = function (int $k) use (&$series, $months) {
            $z = array_fill(0, count($months), 0);
            $series[$k] ??= ['key' => $k, 'name' => '', 'issued' => $z, 'paid' => $z, 'collection' => $z, 'new' => $z, 'tickets' => $z];
        };
        foreach (self::branches($ids) as $id => $b) {
            if ($branch !== null && $branch !== $id) continue;
            $ensure($id);
        }

        try {
            $ym = self::ymExpr('i.invoice_date');
            $paid = "'" . implode("','", self::PAID) . "'";
            $q = self::scope(DB::table('invoices as i')->join('customers as c', 'c.id', '=', 'i.customer_id'), $ids, $branch)
                ->whereNotIn('i.status', self::ISSUED_EXCLUDED)
                ->whereBetween('i.invoice_date', [$start->toDateString(), $last->toDateString()])
                ->selectRaw("{$g} as g, {$ym} as ym, COALESCE(SUM(i.total_amount), 0) as amt,
                    COALESCE(SUM(CASE WHEN i.status IN ({$paid}) THEN i.total_amount
                        WHEN i.paid_amount > i.total_amount THEN i.total_amount ELSE i.paid_amount END), 0) as pa")
                ->groupByRaw("{$g}, {$ym}");
            foreach ($q->get() as $r) {
                if (!isset($idx[$r->ym])) continue;
                $k = (int) $r->g;
                $ensure($k);
                $series[$k]['issued'][$idx[$r->ym]] = round((float) $r->amt, 2);
                $series[$k]['paid'][$idx[$r->ym]] = round((float) $r->pa, 2);
            }
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tren tagihan gagal: ' . $e->getMessage());
        }

        try {
            $ym = self::ymExpr('c.join_date');
            $q = self::scope(DB::table('customers as c'), $ids, $branch)
                ->whereBetween('c.join_date', [$start->toDateString(), $last->toDateString()])
                ->selectRaw("{$g} as g, {$ym} as ym, COUNT(*) as n")->groupByRaw("{$g}, {$ym}");
            foreach ($q->get() as $r) {
                if (!isset($idx[$r->ym])) continue;
                $k = (int) $r->g;
                $ensure($k);
                $series[$k]['new'][$idx[$r->ym]] = (int) $r->n;
            }
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tren pelanggan gagal: ' . $e->getMessage());
        }

        try {
            $ym = self::ymExpr('t.created_at');
            $q = self::scope(DB::table('tickets as t')->join('customers as c', 'c.id', '=', 't.customer_id'), $ids, $branch)
                ->whereBetween('t.created_at', [$start->toDateTimeString(), $last->toDateTimeString()]);
            if (self::hasColumn('tickets', 'type')) {
                $q->where(fn ($w) => $w->whereNull('t.type')->orWhere('t.type', '!=', 'pemasangan'));
            }
            foreach ($q->selectRaw("{$g} as g, {$ym} as ym, COUNT(*) as n")->groupByRaw("{$g}, {$ym}")->get() as $r) {
                if (!isset($idx[$r->ym])) continue;
                $k = (int) $r->g;
                $ensure($k);
                $series[$k]['tickets'][$idx[$r->ym]] = (int) $r->n;
            }
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tren tiket gagal: ' . $e->getMessage());
        }

        $names = array_map(fn ($b) => $b['name'], self::branches(null));
        foreach ($series as $k => &$s) {
            $s['name'] = $k === self::NO_BRANCH ? self::NO_BRANCH_LABEL : ($names[$k] ?? ('Cabang #' . $k));
            foreach ($s['issued'] as $i => $amt) {
                $s['collection'][$i] = $amt > 0 ? round($s['paid'][$i] / $amt * 100, 1) : null;
            }
        }
        unset($s);
        $series = array_values($series);
        usort($series, fn ($a, $b) => [$a['key'] === 0, $a['name']] <=> [$b['key'] === 0, $b['name']]);

        return [
            'months' => $months,
            'labels' => array_map(fn ($m) => Carbon::createFromFormat('Y-m-d', $m . '-01')->locale('id')->isoFormat('MMM YY'), $months),
            'series' => $series,
        ];
    }

    /**
     * Pelanggan dengan tunggakan terbesar di satu cabang (drill-down). Data per pelanggan — pemanggil
     * wajib memastikan user boleh melihat pelanggan (canSeeCustomers).
     * @return array<int, array{id:int,code:string,name:string,zone:string,status:string,amount:float,invoices:int,oldest_due:?string}>
     */
    public static function topUnpaid(array $f, ?array $ids, int $limit = self::TOP_UNPAID): array
    {
        [, $to] = self::range($f);
        try {
            $q = self::scope(DB::table('invoices as i')->join('customers as c', 'c.id', '=', 'i.customer_id'), $ids, $f['branch'] ?? null)
                ->leftJoin('zones as z', 'z.id', '=', 'c.zone_id')
                ->whereIn('i.status', self::UNPAID)
                ->whereColumn('i.total_amount', '>', 'i.paid_amount')
                ->whereRaw('COALESCE(i.due_date, i.invoice_date) < ?', [now()->toDateString()])
                ->where('i.period_start', '<=', $to->toDateString())
                ->groupBy('c.id', 'c.customer_id', 'c.name', 'c.status', 'z.name')
                ->selectRaw('c.id, c.customer_id as code, c.name, c.status, z.name as zone,
                    SUM(i.total_amount - i.paid_amount) as amt, COUNT(*) as n, MIN(COALESCE(i.due_date, i.invoice_date)) as oldest')
                ->orderByDesc('amt')->limit(max(1, $limit));
            return $q->get()->map(fn ($r) => [
                'id' => (int) $r->id, 'code' => (string) ($r->code ?? ''), 'name' => (string) $r->name,
                'zone' => (string) ($r->zone ?? self::NO_ZONE_LABEL), 'status' => (string) $r->status,
                'amount' => round((float) $r->amt, 2), 'invoices' => (int) $r->n,
                'oldest_due' => $r->oldest ? Carbon::parse($r->oldest)->format('Y-m-d') : null,
            ])->all();
        } catch (\Throwable $e) {
            Log::info('[BranchReport] tunggakan teratas gagal: ' . $e->getMessage());
            return [];
        }
    }

    /** @return array<int,string> id => nama zona (koneksi aktif) */
    public static function zoneNames(): array
    {
        try {
            return DB::table('zones')->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ── Format ──────────────────────────────────────────────────────────────

    public static function rp(float|int|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    public static function pct(?float $v): string
    {
        return $v === null ? '–' : number_format($v, 1, ',', '.') . '%';
    }

    public static function hours(?float $v): string
    {
        return $v === null ? '–' : number_format($v, 1, ',', '.') . ' jam';
    }
}
