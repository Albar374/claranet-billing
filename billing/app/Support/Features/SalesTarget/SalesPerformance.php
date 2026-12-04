<?php

namespace App\Support\Features\SalesTarget;

use App\Models\Sales;
use App\Models\SalesLead;
use App\Models\User;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TARGET SALES & PAPAN PERINGKAT — target bulanan per sales / per area + capaian dari data nyata.
 *
 * Atribusi pelanggan ke sales (sama dengan Laporan Sales & komisi NEW_CUSTOMER):
 *  - customers.sales_id (users.id) → master Sales dengan user_id itu; bila tidak ada, nama user dicocokkan ke nama Sales;
 *  - lalu customers.sales_name (teks manual) dicocokkan ke nama Sales (tanpa beda huruf besar/kecil).
 * Pelanggan baru bulan X = join_date di bulan X (join_date kosong → created_at), status bukan pending/batal/prospek,
 * bukan pelanggan mitra/reseller (reseller_id kosong), tidak terhapus. MRC baru = jumlah harga paket bulanan pelanggan tsb.
 * Lead (sales_leads, DB A lintas perusahaan) bulan X = dibuat di bulan X, milik sales lewat created_by / sales_name.
 * Funnel: Lead → Ditindaklanjuti (dihubungi/tertarik/konversi) → Request/Survei (konversi ke request pemasangan)
 *         → Terpasang (pelanggan baru bulan itu); konversi % = terpasang / lead.
 *
 * Hanya MEMBACA data pelanggan/lead/komisi — perhitungan komisi (CommissionService) tidak disentuh.
 * Saklar: setting sales_target_enabled (default '0'); halaman admin tetap bisa dibuka untuk mengaktifkan.
 */
final class SalesPerformance
{
    public const PERMISSION      = 'sales-targets.index';
    public const PERMISSION_EDIT = 'sales-targets.index.edit';

    /**
     * CommissionService::EXCLUDED_CUSTOMER_STATUSES (disalin, komisi tidak diubah) + 'pending' (pelanggan belum aktif /
     * belum dipasang — target menghitung pelanggan baru yang sudah aktif; berhenti/OFF setelahnya tetap terhitung).
     */
    public const EXCLUDED_STATUSES = ['cancelled', 'canceled', 'batal', 'dibatalkan', 'prospect', 'prospek', 'pending'];

    public const SORTS = [
        'capaian'   => 'Capaian target',
        'pelanggan' => 'Pelanggan baru',
        'mrc'       => 'MRC baru',
        'lead'      => 'Jumlah lead',
    ];

    public const FOLLOWED_STATUSES = ['dihubungi', 'tertarik', 'konversi'];

    /** Batas persen per komponen saat menghitung skor capaian (agar satu komponen tidak mendominasi). */
    public const SCORE_CAP = 200.0;

    /** @var array<string,bool> */
    private static array $ready = [];
    /** @var array<string,bool> */
    private static array $columns = [];

    // ── Saklar & kesiapan ───────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) setting('sales_target_enabled', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $ok = Schema::connection($conn)->hasTable('sales_targets') && Schema::connection('mysql')->hasTable('sales');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function available(?string $conn = null): bool
    {
        return self::enabled() && self::ready($conn);
    }

    public static function flush(): void
    {
        self::$ready = [];
        self::$columns = [];
    }

    private static function hasColumn(string $conn, string $table, string $column): bool
    {
        $k = "{$conn}.{$table}.{$column}";
        if (!array_key_exists($k, self::$columns)) {
            try {
                self::$columns[$k] = Schema::connection($conn)->hasColumn($table, $column);
            } catch (\Throwable) {
                self::$columns[$k] = false;
            }
        }
        return self::$columns[$k];
    }

    // ── Format & periode ─────────────────────────────────────────────────────

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    public static function pct(?float $v): string
    {
        return $v === null ? '—' : number_format($v, $v >= 100 ? 0 : 1, ',', '.') . '%';
    }

    /** 'YYYY-MM' valid → dikembalikan; kosong → bulan ini; tidak valid → SalesTargetException bila $strict, else bulan ini. */
    public static function normalizePeriod(?string $period, bool $strict = false): string
    {
        $p = trim((string) $period);
        if ($p === '') return now()->format('Y-m');
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $p, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return sprintf('%04d-%02d', (int) $m[1], (int) $m[2]);
        }
        if ($strict) throw new SalesTargetException("Periode \"{$p}\" tidak valid (format YYYY-MM, mis. " . now()->format('Y-m') . ').');
        return now()->format('Y-m');
    }

    /** @return array{0: Carbon, 1: Carbon} awal & akhir bulan */
    public static function range(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfDay();
        return [$start, $start->copy()->endOfMonth()];
    }

    public static function periodLabel(string $period): string
    {
        return self::range($period)[0]->locale('id')->translatedFormat('F Y');
    }

    /** Opsi bulan [YYYY-MM => label] dari $ahead bulan ke depan s.d. $back bulan ke belakang. */
    public static function periodOptions(int $back = 12, int $ahead = 2): array
    {
        $out = [];
        for ($i = -$ahead; $i <= $back; $i++) {
            $d = now()->startOfMonth()->subMonths($i);
            $out[$d->format('Y-m')] = $d->locale('id')->translatedFormat('F Y');
        }
        return $out;
    }

    private static function nameKey(?string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name)));
    }

    // ── Master ───────────────────────────────────────────────────────────────

    /** Master sales (DB A). Kosong bila tabel belum ada. */
    public static function salesPeople(bool $activeOnly = false): Collection
    {
        try {
            return Sales::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'phone', 'user_id', 'is_active']);
        } catch (\Throwable) {
            return collect();
        }
    }

    /** [id => nama] area (zona) perusahaan aktif. */
    public static function areas(?string $conn = null): array
    {
        try {
            return Zone::on($conn ?? DB::getDefaultConnection())->orderBy('name')->orderBy('id')->pluck('name', 'id')
                ->map(fn ($v) => (string) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Master Sales milik user login (user_id; fallback nama sama). */
    public static function salesForUser(User $user): ?Sales
    {
        try {
            return Sales::where('user_id', $user->id)->orderByDesc('is_active')->orderBy('id')->first()
                ?? Sales::whereRaw('LOWER(name) = ?', [self::nameKey($user->name)])->whereNull('user_id')->orderBy('id')->first();
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Data mentah ──────────────────────────────────────────────────────────

    /**
     * Pelanggan baru periode (lihat docblock kelas). Baris: id, customer_id, name, status, zone_id, package_name, price,
     * join_date (Y-m-d), sales_id (users.id|null), sales_name (string|null).
     */
    public static function newCustomers(string $period, ?int $zoneId = null, ?string $conn = null): Collection
    {
        $conn ??= DB::getDefaultConnection();
        [$from, $to] = self::range($period);
        try {
            if (!Schema::connection($conn)->hasTable('customers')) return collect();
        } catch (\Throwable) {
            return collect();
        }
        $hasJoin = self::hasColumn($conn, 'customers', 'join_date');
        $hasSalesId = self::hasColumn($conn, 'customers', 'sales_id');
        $hasSalesName = self::hasColumn($conn, 'customers', 'sales_name');

        $cols = ['c.id', 'c.customer_id', 'c.name', 'c.status', 'c.zone_id', 'c.created_at', 'p.name as package_name', 'p.price as package_price'];
        if ($hasJoin) $cols[] = 'c.join_date';
        if ($hasSalesId) $cols[] = 'c.sales_id';
        if ($hasSalesName) $cols[] = 'c.sales_name';

        $rows = DB::connection($conn)->table('customers as c')
            ->leftJoin('packages as p', 'p.id', '=', 'c.package_id')
            ->where(fn ($q) => $q->whereNull('c.status')->orWhereNotIn('c.status', self::EXCLUDED_STATUSES))
            ->when(self::hasColumn($conn, 'customers', 'deleted_at'), fn ($q) => $q->whereNull('c.deleted_at'))
            ->when(self::hasColumn($conn, 'customers', 'reseller_id'), fn ($q) => $q->whereNull('c.reseller_id'))
            ->when($zoneId, fn ($q) => $q->where('c.zone_id', $zoneId))
            ->where(function ($q) use ($from, $to, $hasJoin) {
                if ($hasJoin) {
                    $q->whereBetween('c.join_date', [$from->toDateString(), $to->toDateString()])
                      ->orWhere(fn ($x) => $x->whereNull('c.join_date')->whereBetween('c.created_at', [$from, $to->copy()->endOfDay()]));
                } else {
                    $q->whereBetween('c.created_at', [$from, $to->copy()->endOfDay()]);
                }
            })
            ->orderBy('c.id')
            ->get($cols);

        return $rows->map(function ($r) use ($hasJoin) {
            $date = ($hasJoin && !empty($r->join_date)) ? $r->join_date : $r->created_at;
            return (object) [
                'id'           => (int) $r->id,
                'customer_id'  => $r->customer_id,
                'name'         => (string) $r->name,
                'status'       => $r->status,
                'zone_id'      => $r->zone_id ? (int) $r->zone_id : null,
                'package_name' => $r->package_name,
                'price'        => (float) ($r->package_price ?? 0),
                'join_date'    => $date ? Carbon::parse($date)->toDateString() : null,
                'sales_id'     => !empty($r->sales_id) ? (int) $r->sales_id : null,
                'sales_name'   => isset($r->sales_name) && trim((string) $r->sales_name) !== '' ? trim((string) $r->sales_name) : null,
            ];
        });
    }

    /** Lead dibuat di periode (DB A). Baris: id, status, created_by, sales_name, converted. */
    public static function leads(string $period): Collection
    {
        [$from, $to] = self::range($period);
        try {
            if (!Schema::connection('mysql')->hasTable('sales_leads')) return collect();
            $cols = ['id', 'status', 'created_by', 'converted_request_id'];
            if (self::hasColumn('mysql', 'sales_leads', 'sales_name')) $cols[] = 'sales_name';
            return SalesLead::query()->whereBetween('created_at', [$from, $to->copy()->endOfDay()])->get($cols)
                ->map(fn ($l) => (object) [
                    'id'         => (int) $l->id,
                    'status'     => (string) $l->status,
                    'created_by' => $l->created_by ? (int) $l->created_by : null,
                    'sales_name' => trim((string) ($l->sales_name ?? '')) ?: null,
                    'converted'  => $l->status === 'konversi' || !empty($l->converted_request_id),
                ]);
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Pencocok (users.id, nama teks) → sales.id. Urutan: user_id master Sales → nama user = nama Sales → nama teks = nama Sales.
     * @param int[] $userIds users.id yang mungkin dicocokkan (nama user dimuat sekali)
     */
    public static function matcher(Collection $sales, array $userIds = []): \Closure
    {
        $byUser = [];
        $byName = [];
        foreach ($sales as $s) {
            if ($s->user_id) $byUser[(int) $s->user_id] ??= (int) $s->id;
            $k = self::nameKey($s->name);
            if ($k !== '') $byName[$k] ??= (int) $s->id;
        }
        $userNames = [];
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($userIds) {
            try {
                $userNames = User::whereIn('id', $userIds)->pluck('name', 'id')->all();
            } catch (\Throwable) {
                $userNames = [];
            }
        }

        return function (?int $userId, ?string $name) use ($byUser, $byName, $userNames): ?int {
            if ($userId) {
                if (isset($byUser[$userId])) return $byUser[$userId];
                $un = self::nameKey($userNames[$userId] ?? '');
                if ($un !== '' && isset($byName[$un])) return $byName[$un];
            }
            $k = self::nameKey($name);
            return $k !== '' ? ($byName[$k] ?? null) : null;
        };
    }

    // ── Perhitungan ──────────────────────────────────────────────────────────

    /** Funnel dari baris lead. */
    public static function funnel(Collection $leads, int $closed): array
    {
        $n = $leads->count();
        return [
            'leads'      => $n,
            'followed'   => $leads->filter(fn ($l) => in_array($l->status, self::FOLLOWED_STATUSES, true) || $l->converted)->count(),
            'requests'   => $leads->filter(fn ($l) => $l->converted)->count(),
            'cancelled'  => $leads->filter(fn ($l) => $l->status === 'batal')->count(),
            'closed'     => $closed,
            'conversion' => $n > 0 ? round($closed / $n * 100, 1) : null,
        ];
    }

    private static function percent(float $actual, float $target): ?float
    {
        return $target > 0 ? round($actual / $target * 100, 1) : null;
    }

    /** Satu baris capaian (sales atau area). */
    public static function achievement(Collection $customers, ?SalesTarget $target, ?array $funnel = null): array
    {
        $count = $customers->count();
        $mrc = (float) $customers->sum('price');
        $tc = (int) ($target?->target_customers ?? 0);
        $tm = (float) ($target?->target_mrc ?? 0);
        $tl = (int) ($target?->target_leads ?? 0);
        $leads = $funnel['leads'] ?? 0;

        $pc = self::percent($count, $tc);
        $pm = self::percent($mrc, $tm);
        $pl = $funnel !== null ? self::percent($leads, $tl) : null;
        $parts = array_values(array_filter([$pc, $pm, $pl], fn ($v) => $v !== null));
        $score = $parts ? round(array_sum(array_map(fn ($v) => min($v, self::SCORE_CAP), $parts)) / count($parts), 1) : null;

        return [
            'customers'        => $count,
            'active'           => $customers->where('status', 'active')->count(),
            'mrc'              => $mrc,
            'target_id'        => $target?->id,
            'target_customers' => $tc,
            'target_mrc'       => $tm,
            'target_leads'     => $tl,
            'pct_customers'    => $pc,
            'pct_mrc'          => $pm,
            'pct_leads'        => $pl,
            'score'            => $score,
            'has_target'       => $target !== null && ($tc > 0 || $tm > 0 || $tl > 0),
            'funnel'           => $funnel,
        ];
    }

    /**
     * Papan peringkat periode. $zoneId membatasi pelanggan ke satu area (lead tidak punya area → funnel lead tetap semua).
     * @return array{period:string, zone_id:?int, sort:string, rows:array, totals:array, unattributed:array}
     */
    public static function leaderboard(string $period, ?int $zoneId = null, string $sort = 'capaian', ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $period = self::normalizePeriod($period);
        $sort = array_key_exists($sort, self::SORTS) ? $sort : 'capaian';

        $sales = self::salesPeople();
        $customers = self::newCustomers($period, $zoneId, $conn);
        $leads = self::leads($period);
        $targets = self::targets($period, 'sales', $conn)->keyBy('sales_id');

        $match = self::matcher($sales, array_merge($customers->pluck('sales_id')->all(), $leads->pluck('created_by')->all()));
        $custBy = [];
        $unattributed = [];
        foreach ($customers as $c) {
            $sid = $match($c->sales_id, $c->sales_name);
            if ($sid) $custBy[$sid][] = $c; else $unattributed[] = $c;
        }
        $leadBy = [];
        foreach ($leads as $l) {
            $sid = $match($l->created_by, $l->sales_name);
            if ($sid) $leadBy[$sid][] = $l;
        }

        $rows = [];
        foreach ($sales as $s) {
            $sid = (int) $s->id;
            $target = $targets->get($sid);
            $mine = collect($custBy[$sid] ?? []);
            $myLeads = collect($leadBy[$sid] ?? []);
            if (!$s->is_active && !$target && $mine->isEmpty() && $myLeads->isEmpty()) continue;
            $rows[] = [
                'sales_id'  => $sid,
                'name'      => (string) $s->name,
                'user_id'   => $s->user_id ? (int) $s->user_id : null,
                'is_active' => (bool) $s->is_active,
            ] + self::achievement($mine, $target, self::funnel($myLeads, $mine->count()));
        }

        $rows = self::sortRows($rows, $sort);
        foreach ($rows as $i => &$r) $r['rank'] = $i + 1;
        unset($r);

        $un = collect($unattributed);
        $totLeads = array_sum(array_map(fn ($r) => $r['funnel']['leads'], $rows));
        $totClosed = array_sum(array_column($rows, 'customers'));

        return [
            'period'  => $period,
            'zone_id' => $zoneId,
            'sort'    => $sort,
            'rows'    => $rows,
            'totals'  => [
                'sales'            => count($rows),
                'customers'        => $totClosed,
                'active'           => array_sum(array_column($rows, 'active')),
                'mrc'              => (float) array_sum(array_column($rows, 'mrc')),
                'target_customers' => array_sum(array_column($rows, 'target_customers')),
                'target_mrc'       => (float) array_sum(array_column($rows, 'target_mrc')),
                'leads'            => $totLeads,
                'requests'         => array_sum(array_map(fn ($r) => $r['funnel']['requests'], $rows)),
                'followed'         => array_sum(array_map(fn ($r) => $r['funnel']['followed'], $rows)),
                'conversion'       => $totLeads > 0 ? round($totClosed / $totLeads * 100, 1) : null,
                'all_customers'    => $customers->count(),
                'all_mrc'          => (float) $customers->sum('price'),
            ],
            'unattributed' => ['customers' => $un->count(), 'mrc' => (float) $un->sum('price')],
        ];
    }

    public static function sortRows(array $rows, string $sort): array
    {
        usort($rows, function ($a, $b) use ($sort) {
            $keys = match ($sort) {
                'pelanggan' => [[$b['customers'], $a['customers']], [$b['mrc'], $a['mrc']]],
                'mrc'       => [[$b['mrc'], $a['mrc']], [$b['customers'], $a['customers']]],
                'lead'      => [[$b['funnel']['leads'] ?? 0, $a['funnel']['leads'] ?? 0], [$b['customers'], $a['customers']]],
                default     => [[$b['score'] ?? -1, $a['score'] ?? -1], [$b['customers'], $a['customers']], [$b['mrc'], $a['mrc']]],
            };
            foreach ($keys as [$x, $y]) {
                if ($x != $y) return $x <=> $y;
            }
            return strcasecmp($a['name'], $b['name']);
        });
        return array_values($rows);
    }

    /** Capaian per area (zona): semua pelanggan baru di area tsb (dengan/tanpa sales) vs target area. */
    public static function areaBoard(string $period, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $period = self::normalizePeriod($period);
        $areas = self::areas($conn);
        $byZone = self::newCustomers($period, null, $conn)->groupBy(fn ($c) => (int) ($c->zone_id ?? 0));
        $targets = self::targets($period, 'area', $conn)->keyBy('zone_id');

        $rows = [];
        foreach ($areas as $id => $name) {
            $target = $targets->get($id);
            $mine = $byZone->get($id, collect());
            if (!$target && $mine->isEmpty()) continue;
            $rows[] = ['zone_id' => (int) $id, 'name' => $name] + self::achievement($mine, $target);
        }
        $rows = self::sortRows($rows, 'capaian');
        return $rows;
    }

    /**
     * Pelanggan baru & lead milik satu sales di periode (pencocokan memakai SEMUA master sales, sama dengan papan peringkat,
     * agar nama yang cocok ke sales lain tidak ikut terhitung). @return array{0: Collection, 1: Collection}
     */
    private static function salesData(Sales $sales, string $period, string $conn, ?Collection $all = null): array
    {
        $all ??= self::salesPeople();
        if (!$all->contains('id', $sales->id)) $all = $all->concat([$sales]);
        $customers = self::newCustomers($period, null, $conn);
        $leads = self::leads($period);
        $match = self::matcher($all, array_merge($customers->pluck('sales_id')->all(), $leads->pluck('created_by')->all()));
        $sid = (int) $sales->id;
        return [
            $customers->filter(fn ($c) => $match($c->sales_id, $c->sales_name) === $sid)->values(),
            $leads->filter(fn ($l) => $match($l->created_by, $l->sales_name) === $sid)->values(),
        ];
    }

    /** Capaian satu sales di periode (tanpa tren) — dipakai modul aplikasi "Target Saya". */
    public static function salesAchievement(Sales $sales, string $period, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $period = self::normalizePeriod($period);
        [$customers, $leads] = self::salesData($sales, $period, $conn);
        $target = self::targets($period, 'sales', $conn)->firstWhere('sales_id', (int) $sales->id);
        return self::achievement($customers, $target, self::funnel($leads, $customers->count()));
    }

    /** Detail satu sales: capaian periode, daftar pelanggan baru, funnel lead, tren 6 bulan. */
    public static function salesDetail(Sales $sales, string $period, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $period = self::normalizePeriod($period);
        $all = self::salesPeople();
        $mine = fn (string $p) => self::salesData($sales, $p, $conn, $all);

        [$customers, $leads] = $mine($period);
        $target = self::targets($period, 'sales', $conn)->firstWhere('sales_id', (int) $sales->id);
        $row = self::achievement($customers, $target, self::funnel($leads, $customers->count()));

        $trend = [];
        $start = self::range($period)[0];
        $targetsByPeriod = self::targetsBetween($start->copy()->subMonths(5)->format('Y-m'), $period, $conn)
            ->where('scope', 'sales')->where('sales_id', (int) $sales->id)->keyBy('period');
        for ($i = 5; $i >= 0; $i--) {
            $p = $start->copy()->subMonths($i)->format('Y-m');
            [$c, $l] = $i === 0 ? [$customers, $leads] : $mine($p);
            $t = $targetsByPeriod->get($p);
            $trend[] = [
                'period'           => $p,
                'label'            => self::range($p)[0]->locale('id')->translatedFormat('M Y'),
                'customers'        => $c->count(),
                'mrc'              => (float) $c->sum('price'),
                'leads'            => $l->count(),
                'target_customers' => (int) ($t?->target_customers ?? 0),
                'target_mrc'       => (float) ($t?->target_mrc ?? 0),
            ];
        }

        return [
            'sales'     => $sales,
            'period'    => $period,
            'row'       => $row,
            'target'    => $target,
            'customers' => $customers,
            'trend'     => $trend,
        ];
    }

    // ── Target ───────────────────────────────────────────────────────────────

    public static function targets(string $period, ?string $scope = null, ?string $conn = null): Collection
    {
        try {
            return SalesTarget::on($conn ?? DB::getDefaultConnection())->where('period', self::normalizePeriod($period))
                ->when($scope, fn ($q) => $q->where('scope', $scope))->orderBy('id')->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    private static function targetsBetween(string $from, string $to, ?string $conn = null): Collection
    {
        try {
            return SalesTarget::on($conn ?? DB::getDefaultConnection())->whereBetween('period', [$from, $to])->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Simpan (buat / perbarui) target. $data: period, scope (sales|area), sales_id | zone_id, target_customers, target_mrc,
     * target_leads (opsional), notes. Idempoten per (period, scope, sales/area).
     */
    public static function saveTarget(array $data, ?int $userId = null, ?string $conn = null): SalesTarget
    {
        $conn ??= DB::getDefaultConnection();
        $period = self::normalizePeriod((string) ($data['period'] ?? ''), true);
        $scope = (string) ($data['scope'] ?? 'sales');
        if (!array_key_exists($scope, SalesTarget::SCOPES)) throw new SalesTargetException('Jenis target harus sales atau area.');

        if ($scope === 'sales') {
            $id = (int) ($data['sales_id'] ?? 0);
            if ($id <= 0 || !Sales::whereKey($id)->exists()) throw new SalesTargetException('Sales tidak ditemukan.');
        } else {
            $id = (int) ($data['zone_id'] ?? 0);
            if ($id <= 0 || !Zone::on($conn)->whereKey($id)->exists()) throw new SalesTargetException('Area tidak ditemukan.');
        }

        $customers = (int) ($data['target_customers'] ?? 0);
        $mrc = round((float) ($data['target_mrc'] ?? 0), 2);
        $leadsRaw = $data['target_leads'] ?? null;
        $leads = ($leadsRaw === null || $leadsRaw === '') ? null : (int) $leadsRaw;
        if ($customers < 0 || $customers > 100000) throw new SalesTargetException('Target pelanggan baru harus 0–100.000.');
        if ($mrc < 0 || $mrc > 100000000000) throw new SalesTargetException('Target MRC tidak valid.');
        if ($leads !== null && ($leads < 0 || $leads > 1000000)) throw new SalesTargetException('Target lead harus 0–1.000.000.');
        if ($customers === 0 && $mrc <= 0 && !$leads) throw new SalesTargetException('Isi minimal satu target (pelanggan baru, MRC, atau lead).');

        $notes = trim((string) ($data['notes'] ?? ''));
        $key = SalesTarget::keyFor($scope, $id);
        $t = SalesTarget::on($conn)->firstOrNew(['period' => $period, 'scope_key' => $key]);
        if (!$t->exists) $t->created_by = $userId;
        $t->fill([
            'scope'            => $scope,
            'sales_id'         => $scope === 'sales' ? $id : null,
            'zone_id'          => $scope === 'area' ? $id : null,
            'target_customers' => $customers,
            'target_mrc'       => $mrc,
            'target_leads'     => $leads,
            'notes'            => $notes !== '' ? mb_substr($notes, 0, 255) : null,
            'updated_by'       => $userId,
        ]);
        $t->save();
        return $t;
    }

    /** Salin semua target periode $from ke $to (target yang sudah ada di $to tidak ditimpa). @return int jumlah disalin */
    public static function copyTargets(string $from, string $to, ?int $userId = null, ?string $conn = null): int
    {
        $conn ??= DB::getDefaultConnection();
        $from = self::normalizePeriod($from, true);
        $to = self::normalizePeriod($to, true);
        if ($from === $to) throw new SalesTargetException('Periode asal dan tujuan sama.');
        $existing = SalesTarget::on($conn)->where('period', $to)->pluck('scope_key')->all();
        $n = 0;
        foreach (self::targets($from, null, $conn) as $t) {
            if (in_array($t->scope_key, $existing, true)) continue;
            SalesTarget::on($conn)->create([
                'period' => $to, 'scope' => $t->scope, 'scope_key' => $t->scope_key, 'sales_id' => $t->sales_id, 'zone_id' => $t->zone_id,
                'target_customers' => $t->target_customers, 'target_mrc' => $t->target_mrc, 'target_leads' => $t->target_leads,
                'notes' => $t->notes, 'created_by' => $userId, 'updated_by' => $userId,
            ]);
            $n++;
        }
        return $n;
    }
}
