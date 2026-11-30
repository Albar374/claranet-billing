<?php

namespace App\Support\Features\Profit;

use App\Models\Odc;
use App\Models\Pop;
use App\Models\Regional;
use App\Models\Zone;
use App\Support\Features\Investor\InvestorException;
use App\Support\Features\Investor\InvestorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * LABA PER POP / AREA — laba-rugi bulanan per POP, ODC, Area (zona) atau Regional (koneksi DB aktif = perusahaan aktif).
 *
 * Pemetaan pelanggan → POP/area memakai logika cakupan Bagi Hasil Investor (InvestorService::expandScopes:
 * POP → router → OLT → ODC → ODP + pelanggan yang tercatat langsung di OLT; ODC → ODP; zona = customers.zone_id;
 * regional = customers.regional_id). Pelanggan dihitung berdasar lokasinya SAAT laporan dibuka. Satu pelanggan hanya
 * masuk ke satu POP/area (yang pertama menurut urutan nama) agar tidak terhitung ganda.
 *
 * Pendapatan = pembayaran (payments) yang diterima di bulan itu (COALESCE(paid_at, created_at)) atas invoice pelanggan
 * dalam cakupan; opsi tanpa PPN (InvestorService::taxPortion). Pelanggan yang tidak terpetakan masuk baris
 * "Belum terpetakan" agar total cocok dengan pendapatan perusahaan.
 *
 * Biaya:
 *  1. Item biaya per POP/area (profit_cost_items): nominal tetap, Biaya Rutin, kategori Transaksi Kas, atau Hutang
 *     Vendor per supplier — dikali porsi alokasi (%).
 *  2. Bagi hasil investor: laporan disetujui/dibayar (opsional draft) periode itu, dialokasikan per pelanggan dari
 *     rincian laporan (share_amount × net/share laporan).
 *  3. Biaya teknisi (opsional, setting profit_tech_cost / bulan): dibagi menurut porsi tiket (dibuat bulan itu, per
 *     pelanggan) + tugas perawatan selesai bulan itu (per aset); tanpa pekerjaan → menurut jumlah pelanggan aktif.
 *
 * Saklar: setting profit_enabled (default '0') — halaman tetap bisa dibuka untuk persiapan (item biaya).
 */
final class Profit
{
    public const DIMENSIONS = [
        'pop'      => 'POP',
        'odc'      => 'ODC',
        'zone'     => 'Area',
        'regional' => 'Regional',
    ];

    /** Kolom biaya laporan (kategori item biaya + biaya turunan). */
    public const COST_COLUMNS = [
        'bandwidth' => 'Bandwidth Upstream',
        'listrik'   => 'Listrik',
        'sewa'      => 'Sewa Tempat',
        'lainnya'   => 'Lainnya',
        'investor'  => 'Bagi Hasil Investor',
        'teknisi'   => 'Biaya Teknisi',
    ];

    public const UNMAPPED = 0;
    public const UNMAPPED_LABEL = 'Belum terpetakan';

    /** @var array<string, bool> */
    private static array $ready = [];
    /** @var array<string, array> cache pemetaan per (koneksi, dimensi) — satu request */
    private static array $maps = [];
    /** @var array<string, array> cache laporan per (koneksi, dimensi, periode, ppn) — satu request */
    private static array $reports = [];

    // ── Saklar & pengaturan ──────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('profit_enabled', '0') === '1' && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $ok = Schema::connection($conn)->hasTable('profit_cost_items');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function excludeTaxDefault(): bool
    {
        return (string) setting('profit_exclude_tax', '1') === '1';
    }

    public static function techCost(): float
    {
        return max(0.0, round((float) setting('profit_tech_cost', '0'), 2));
    }

    public static function investorIncludeDraft(): bool
    {
        return (string) setting('profit_investor_draft', '0') === '1';
    }

    /** Kosongkan cache request (dipakai uji / setelah data berubah). */
    public static function flush(): void
    {
        self::$maps = [];
        self::$reports = [];
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    // ── Periode ──────────────────────────────────────────────────────────────
    public static function normalizePeriod(?string $period): string
    {
        try {
            return InvestorService::normalizePeriod($period);
        } catch (InvestorException $e) {
            throw new ProfitException($e->getMessage());
        }
    }

    /** Periode dari input; kosong/tidak valid → bulan lalu. */
    public static function periodOrDefault(?string $period): string
    {
        try {
            return self::normalizePeriod($period);
        } catch (ProfitException) {
            return InvestorService::previousPeriod();
        }
    }

    public static function periodLabel(string $period): string
    {
        return InvestorService::periodLabel($period);
    }

    /** @return string[] $months periode berakhir di $period (lama → baru). */
    public static function periodsUntil(string $period, int $months = 6): array
    {
        $end = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfMonth();
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $out[] = $end->copy()->subMonthsNoOverflow($i)->format('Y-m');
        }
        return $out;
    }

    /** Pilihan periode 12 bulan terakhir (baru → lama). @return array<string,string> */
    public static function periodOptions(int $months = 12): array
    {
        $out = [];
        $m = now()->startOfMonth();
        for ($i = 0; $i < $months; $i++) {
            $p = $m->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $out[$p] = self::periodLabel($p);
        }
        return $out;
    }

    public static function normalizeDimension(?string $dim): string
    {
        $dim = (string) $dim;
        return array_key_exists($dim, self::DIMENSIONS) ? $dim : 'pop';
    }

    // ── POP / area ───────────────────────────────────────────────────────────
    private static function dimensionModels(): array
    {
        return ['pop' => Pop::class, 'odc' => Odc::class, 'zone' => Zone::class, 'regional' => Regional::class];
    }

    /** [id => nama] POP/ODC/zona/regional (urut nama). @return array<int,string> */
    public static function entities(string $dim): array
    {
        $cls = self::dimensionModels()[self::normalizeDimension($dim)];
        try {
            return $cls::query()->orderBy('name')->orderBy('id')->pluck('name', 'id')->map(fn ($v) => (string) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Pemetaan pelanggan & ODP ke POP/area dimensi tsb.
     * @return array{customer: array<int,int>, active: array<int,bool>, odp: array<int,int>}
     */
    public static function mapping(string $dim): array
    {
        $dim = self::normalizeDimension($dim);
        $key = DB::getDefaultConnection() . '|' . $dim;
        if (isset(self::$maps[$key])) return self::$maps[$key];

        $customer = $active = $odp = [];
        $entities = self::entities($dim);
        $hasRegional = Schema::hasColumn('customers', 'regional_id');

        if ($dim === 'zone' || $dim === 'regional') {
            // Sama dengan InvestorService::expandScopes untuk zona/regional: langsung kolom pelanggan.
            $col = $dim === 'zone' ? 'zone_id' : 'regional_id';
            if ($dim === 'zone' || $hasRegional) {
                $ids = array_keys($entities);
                foreach (array_chunk($ids, 500) as $chunk) {
                    foreach (DB::table('customers')->whereIn($col, $chunk)->get(['id', 'status', $col]) as $r) {
                        $customer[(int) $r->id] = (int) $r->{$col};
                        $active[(int) $r->id] = $r->status === 'active';
                    }
                }
            }
            if ($dim === 'zone') {
                foreach (DB::table('odps')->whereNotNull('zone_id')->get(['id', 'zone_id']) as $o) {
                    if (isset($entities[(int) $o->zone_id])) $odp[(int) $o->id] = (int) $o->zone_id;
                }
            }
        } else {
            foreach (array_keys($entities) as $eid) {
                $x = InvestorService::expandScopes([['scope_type' => $dim, 'scope_id' => (int) $eid]]);
                foreach ($x['odp'] as $o) $odp[(int) $o] ??= (int) $eid;
                if (!$x['odp'] && !$x['olt']) continue;
                // Klausa sama dengan InvestorService::customerMap (yang butuh InvestorContract).
                $rows = DB::table('customers as c')
                    ->where(function ($w) use ($x) {
                        if ($x['odp']) $w->orWhereIn('c.odp_id', $x['odp']);
                        if ($x['olt']) $w->orWhereIn('c.olt_device_id', $x['olt']);
                    })
                    ->get(['c.id', 'c.status']);
                foreach ($rows as $r) {
                    $cid = (int) $r->id;
                    if (isset($customer[$cid])) continue;
                    $customer[$cid] = (int) $eid;
                    $active[$cid] = $r->status === 'active';
                }
            }
        }

        return self::$maps[$key] = ['customer' => $customer, 'active' => $active, 'odp' => $odp];
    }

    // ── Pendapatan ───────────────────────────────────────────────────────────
    /** Pembayaran diterima di periode per pelanggan (semua pelanggan). @return array<int,float> */
    public static function revenueByCustomer(string $period, bool $excludeTax): array
    {
        [$start, $end] = InvestorService::periodRange(self::normalizePeriod($period));
        $out = [];
        DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->whereRaw('COALESCE(p.paid_at, p.created_at) BETWEEN ? AND ?', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->where('p.amount', '>', 0)
            ->select(['p.id', 'p.amount', 'i.customer_id', 'i.total_amount', 'i.tax_amount', 'i.tax_percent'])
            ->orderBy('p.id')
            ->chunk(2000, function ($rows) use (&$out, $excludeTax) {
                foreach ($rows as $r) {
                    $amount = round((float) $r->amount, 2);
                    $tax = $excludeTax
                        ? InvestorService::taxPortion($amount, (float) $r->total_amount, (float) ($r->tax_amount ?? 0), (float) ($r->tax_percent ?? 0))
                        : 0.0;
                    $cid = (int) $r->customer_id;
                    $out[$cid] = round(($out[$cid] ?? 0) + $amount - $tax, 2);
                }
            });
        return $out;
    }

    // ── Biaya: item per POP/area ─────────────────────────────────────────────
    /** Nominal item biaya untuk periode (sudah dikali porsi alokasi; 0 bila tidak berlaku). */
    public static function itemAmount(ProfitCostItem $item, string $period): float
    {
        if (!$item->activeIn($period)) return 0.0;
        $pct = max(0.0, min(100.0, (float) $item->allocation_percent)) / 100;
        $base = match ((string) $item->source) {
            'finance_recurring' => self::recurringAmount((int) $item->source_id, $period),
            'finance_category'  => self::categoryExpense((int) $item->source_id, $period),
            'finance_bill'      => self::billAmount((string) $item->source_text, $period),
            default             => (float) $item->amount,
        };
        return round(max(0.0, $base) * $pct, 2);
    }

    /**
     * Biaya Rutin: transaksi yang benar-benar tercatat bulan itu (reference RUTIN-{id}-{YYYYMM}, lihat
     * FinanceRecurringService); belum tercatat → nominal Biaya Rutin bila masih aktif.
     */
    private static function recurringAmount(int $id, string $period): float
    {
        if ($id <= 0 || !Schema::hasTable('finance_recurrings')) return 0.0;
        $row = DB::table('finance_recurrings')->where('id', $id)->first(['id', 'type', 'amount', 'is_active']);
        if (!$row || $row->type !== 'expense') return 0.0;
        if (Schema::hasTable('finance_transactions')) {
            $q = DB::table('finance_transactions')->where('type', 'expense')->where('reference', 'RUTIN-' . $id . '-' . str_replace('-', '', $period));
            if ($q->exists()) return round((float) $q->sum('amount'), 2);
        }
        return $row->is_active ? round((float) $row->amount, 2) : 0.0;
    }

    /** Total pengeluaran Transaksi Kas kategori tsb di bulan periode. */
    private static function categoryExpense(int $categoryId, string $period): float
    {
        if ($categoryId <= 0 || !Schema::hasTable('finance_transactions')) return 0.0;
        [$start, $end] = InvestorService::periodRange($period);
        return round((float) DB::table('finance_transactions')->where('type', 'expense')->where('category_id', $categoryId)
            ->whereBetween('trx_date', [$start->toDateString(), $end->toDateString()])->sum('amount'), 2);
    }

    /** Total Hutang Vendor supplier tsb yang tanggal tagihannya di bulan periode (kecuali void). */
    private static function billAmount(string $supplier, string $period): float
    {
        $supplier = trim($supplier);
        if ($supplier === '' || !Schema::hasTable('finance_bills')) return 0.0;
        [$start, $end] = InvestorService::periodRange($period);
        return round((float) DB::table('finance_bills')->where('supplier_name', $supplier)->where('status', '!=', 'void')
            ->whereBetween('bill_date', [$start->toDateString(), $end->toDateString()])->sum('amount'), 2);
    }

    /** Pilihan sumber biaya untuk form. @return array{recurrings: array<int,string>, categories: array<int,string>, suppliers: string[]} */
    public static function sourceOptions(): array
    {
        $out = ['recurrings' => [], 'categories' => [], 'suppliers' => []];
        try {
            if (Schema::hasTable('finance_recurrings')) {
                foreach (DB::table('finance_recurrings')->where('type', 'expense')->orderBy('description')->get(['id', 'description', 'amount', 'is_active']) as $r) {
                    $out['recurrings'][(int) $r->id] = $r->description . ' (' . self::rp($r->amount) . ($r->is_active ? '' : ', nonaktif') . ')';
                }
            }
            if (Schema::hasTable('finance_categories')) {
                $out['categories'] = DB::table('finance_categories')->where('type', 'expense')->orderBy('name')->pluck('name', 'id')
                    ->mapWithKeys(fn ($v, $k) => [(int) $k => (string) $v])->all();
            }
            if (Schema::hasTable('finance_bills')) {
                $out['suppliers'] = DB::table('finance_bills')->distinct()->orderBy('supplier_name')->limit(500)->pluck('supplier_name')
                    ->map(fn ($v) => (string) $v)->all();
            }
        } catch (\Throwable) {
            // tabel finance belum siap
        }
        return $out;
    }

    // ── Biaya: bagi hasil investor ───────────────────────────────────────────
    /**
     * Bagi hasil investor periode itu per POP/area (rincian laporan per pelanggan × net/share laporan).
     * @param array<int,int> $customerMap
     * @return array<int,float>
     */
    public static function investorByEntity(string $period, array $customerMap): array
    {
        $out = [];
        if (!InvestorService::ready()) return $out;
        $statuses = self::investorIncludeDraft() ? ['draft', 'approved', 'paid'] : ['approved', 'paid'];
        $stmts = DB::table('investor_statements')->where('period', $period)->whereIn('status', $statuses)->where('net_amount', '>', 0)
            ->get(['id', 'net_amount']);
        foreach ($stmts as $s) {
            $lines = DB::table('investor_statement_lines')->where('statement_id', $s->id)->get(['customer_id', 'share_amount']);
            $sum = (float) $lines->sum('share_amount');
            $net = (float) $s->net_amount;
            if ($sum <= 0) {
                $out[self::UNMAPPED] = ($out[self::UNMAPPED] ?? 0) + $net;
                continue;
            }
            $ratio = $net / $sum;
            foreach ($lines as $l) {
                $eid = $customerMap[(int) $l->customer_id] ?? self::UNMAPPED;
                $out[$eid] = ($out[$eid] ?? 0) + (float) $l->share_amount * $ratio;
            }
        }
        return array_map(fn ($v) => round($v, 2), $out);
    }

    // ── Biaya: teknisi ───────────────────────────────────────────────────────
    /**
     * Jumlah pekerjaan teknisi per POP/area di periode: tiket (dibuat bulan itu, per pelanggan) + tugas perawatan
     * selesai bulan itu (per aset). @return array<int,int>
     */
    public static function workUnits(string $dim, string $period, array $map): array
    {
        [$start, $end] = InvestorService::periodRange($period);
        $units = [];
        if (Schema::hasTable('tickets')) {
            $rows = DB::table('tickets')->whereNotNull('customer_id')
                ->whereBetween('created_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                ->groupBy('customer_id')->selectRaw('customer_id, COUNT(*) as n')->get();
            foreach ($rows as $r) {
                $eid = $map['customer'][(int) $r->customer_id] ?? self::UNMAPPED;
                $units[$eid] = ($units[$eid] ?? 0) + (int) $r->n;
            }
        }
        if (Schema::hasTable('maintenance_tasks')) {
            $tasks = DB::table('maintenance_tasks')->where('status', 'done')
                ->whereBetween('completed_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                ->get(['asset_type', 'asset_id']);
            $odcFirstOdp = [];
            $routerPop = [];
            foreach ($tasks as $t) {
                $type = (string) $t->asset_type;
                $aid = (int) $t->asset_id;
                $eid = self::UNMAPPED;
                if ($aid > 0) {
                    if ($type === $dim) {
                        $eid = $aid;
                    } elseif ($type === 'odp') {
                        $eid = $map['odp'][$aid] ?? self::UNMAPPED;
                    } elseif ($type === 'odc') {
                        $odcFirstOdp[$aid] ??= DB::table('odps')->where('odc_id', $aid)->orderBy('id')->pluck('id')->all();
                        foreach ($odcFirstOdp[$aid] as $o) {
                            if (isset($map['odp'][(int) $o])) { $eid = $map['odp'][(int) $o]; break; }
                        }
                    } elseif ($dim === 'pop' && ($type === 'router' || $type === 'olt')) {
                        $rid = $type === 'router' ? $aid : (int) DB::table('olt_devices')->where('id', $aid)->value('router_id');
                        if ($rid > 0) {
                            $routerPop[$rid] ??= (int) DB::table('network_routers')->where('id', $rid)->value('pop_id');
                            $eid = $routerPop[$rid] ?: self::UNMAPPED;
                        }
                    }
                }
                $units[$eid] = ($units[$eid] ?? 0) + 1;
            }
        }
        return $units;
    }

    /** Biaya teknisi bulanan dibagi menurut porsi pekerjaan. @return array<int,float> */
    public static function techByEntity(string $dim, string $period, array $map): array
    {
        $cost = self::techCost();
        if ($cost <= 0) return [];
        $weights = self::workUnits($dim, $period, $map);
        if (array_sum($weights) <= 0) {
            // Tanpa pekerjaan tercatat → menurut jumlah pelanggan aktif.
            $weights = [];
            foreach ($map['customer'] as $cid => $eid) {
                if (!empty($map['active'][$cid])) $weights[$eid] = ($weights[$eid] ?? 0) + 1;
            }
        }
        $total = array_sum($weights);
        if ($total <= 0) return [self::UNMAPPED => $cost];
        $out = [];
        foreach ($weights as $eid => $w) $out[$eid] = round($cost * $w / $total, 2);
        return $out;
    }

    // ── Laporan ──────────────────────────────────────────────────────────────
    private static function emptyRow(int $id, string $name): array
    {
        return [
            'id' => $id, 'name' => $name, 'customers' => 0, 'paying' => 0, 'revenue' => 0.0,
            'costs' => array_fill_keys(array_keys(self::COST_COLUMNS), 0.0),
            'cost_total' => 0.0, 'profit' => 0.0, 'margin' => null, 'arpu' => 0.0,
        ];
    }

    /**
     * Laba-rugi satu periode untuk semua POP/area dimensi tsb.
     * @return array{dimension:string, period:string, exclude_tax:bool, rows: array<int,array>, totals: array, items: array<int,array>}
     *         rows urut nama (baris "Belum terpetakan" terakhir, hanya bila ada angka); items = [entity_id => [[item, amount], ...]]
     */
    public static function report(string $dim, string $period, ?bool $excludeTax = null): array
    {
        $dim = self::normalizeDimension($dim);
        $period = self::normalizePeriod($period);
        $excludeTax ??= self::excludeTaxDefault();
        $cacheKey = DB::getDefaultConnection() . "|{$dim}|{$period}|" . (int) $excludeTax;
        if (isset(self::$reports[$cacheKey])) return self::$reports[$cacheKey];

        $entities = self::entities($dim);
        $map = self::mapping($dim);
        $rows = [];
        foreach ($entities as $id => $name) $rows[(int) $id] = self::emptyRow((int) $id, $name);
        $rows[self::UNMAPPED] = self::emptyRow(self::UNMAPPED, self::UNMAPPED_LABEL);

        foreach ($map['customer'] as $cid => $eid) {
            if (!empty($map['active'][$cid]) && isset($rows[$eid])) $rows[$eid]['customers']++;
        }

        foreach (self::revenueByCustomer($period, $excludeTax) as $cid => $amount) {
            $eid = $map['customer'][$cid] ?? self::UNMAPPED;
            if (!isset($rows[$eid])) $eid = self::UNMAPPED;
            $rows[$eid]['revenue'] += $amount;
            if ($amount > 0) $rows[$eid]['paying']++;
        }

        $items = [];
        if (self::ready()) {
            foreach (ProfitCostItem::where('scope_type', $dim)->orderBy('category')->orderBy('name')->get() as $item) {
                $eid = (int) $item->scope_id;
                if (!isset($rows[$eid])) continue;               // POP/area sudah dihapus
                $amount = self::itemAmount($item, $period);
                $items[$eid][] = ['item' => $item, 'amount' => $amount];
                $cat = array_key_exists($item->category, ProfitCostItem::CATEGORIES) ? $item->category : 'lainnya';
                $rows[$eid]['costs'][$cat] += $amount;
            }
        }

        foreach (self::investorByEntity($period, $map['customer']) as $eid => $amount) {
            $rows[isset($rows[$eid]) ? $eid : self::UNMAPPED]['costs']['investor'] += $amount;
        }
        foreach (self::techByEntity($dim, $period, $map) as $eid => $amount) {
            $rows[isset($rows[$eid]) ? $eid : self::UNMAPPED]['costs']['teknisi'] += $amount;
        }

        $totals = self::emptyRow(-1, 'Total');
        foreach ($rows as $eid => &$r) {
            $r = self::finishRow($r);
            foreach (['customers', 'paying', 'revenue', 'cost_total', 'profit'] as $k) $totals[$k] += $r[$k];
            foreach ($r['costs'] as $k => $v) $totals['costs'][$k] += $v;
        }
        unset($r);
        $totals = self::finishRow($totals, false);

        $u = $rows[self::UNMAPPED];
        unset($rows[self::UNMAPPED]);
        if ($u['customers'] > 0 || $u['revenue'] != 0.0 || $u['cost_total'] != 0.0) $rows[self::UNMAPPED] = $u;

        return self::$reports[$cacheKey] = [
            'dimension' => $dim, 'period' => $period, 'exclude_tax' => $excludeTax,
            'rows' => $rows, 'totals' => $totals, 'items' => $items,
        ];
    }

    private static function finishRow(array $r, bool $sumCosts = true): array
    {
        foreach ($r['costs'] as $k => $v) $r['costs'][$k] = round($v, 2);
        $r['revenue'] = round($r['revenue'], 2);
        if ($sumCosts) $r['cost_total'] = round(array_sum($r['costs']), 2);
        $r['cost_total'] = round($r['cost_total'], 2);
        $r['profit'] = round($r['revenue'] - $r['cost_total'], 2);
        $r['margin'] = $r['revenue'] > 0 ? round($r['profit'] / $r['revenue'] * 100, 1) : null;
        $base = $r['customers'] > 0 ? $r['customers'] : $r['paying'];
        $r['arpu'] = $base > 0 ? round($r['revenue'] / $base, 2) : 0.0;
        return $r;
    }

    /**
     * Peringkat POP/area (tanpa baris "Belum terpetakan", hanya yang punya pendapatan atau biaya).
     * @return array{best: array<int,array>, worst: array<int,array>}
     */
    public static function ranking(array $report, int $limit = 5): array
    {
        $rows = array_values(array_filter($report['rows'], fn ($r) => $r['id'] !== self::UNMAPPED && ($r['revenue'] > 0 || $r['cost_total'] > 0)));
        usort($rows, fn ($a, $b) => $b['profit'] <=> $a['profit'] ?: strcmp($a['name'], $b['name']));
        $worst = array_reverse($rows);
        return ['best' => array_slice($rows, 0, $limit), 'worst' => array_slice($worst, 0, $limit)];
    }

    /**
     * Tren N bulan (berakhir di $period): total semua POP/area, atau satu POP/area bila $entityId diisi.
     * @return array<int, array{period:string, label:string, revenue:float, cost_total:float, profit:float, margin:?float, customers:int}>
     */
    public static function trend(string $dim, string $period, ?bool $excludeTax = null, int $months = 6, ?int $entityId = null): array
    {
        $out = [];
        foreach (self::periodsUntil($period, $months) as $p) {
            $rep = self::report($dim, $p, $excludeTax);
            $r = $entityId === null ? $rep['totals'] : ($rep['rows'][$entityId] ?? self::finishRow(self::emptyRow($entityId, '')));
            $out[] = [
                'period' => $p, 'label' => Carbon::createFromFormat('Y-m-d', $p . '-01')->locale('id')->isoFormat('MMM YYYY'),
                'revenue' => $r['revenue'], 'cost_total' => $r['cost_total'], 'profit' => $r['profit'], 'margin' => $r['margin'],
                'customers' => $r['customers'],
            ];
        }
        return $out;
    }

    /**
     * Rincian satu POP/area: baris laporan, item biaya, pelanggan dengan pembayaran terbesar, tren 6 bulan.
     * @return array{row: array, items: array, customers: array<int, array{id:int, name:string, amount:float}>, trend: array, name: string}
     */
    public static function drill(string $dim, int $entityId, string $period, ?bool $excludeTax = null, int $limitCustomers = 50): array
    {
        $dim = self::normalizeDimension($dim);
        $rep = self::report($dim, $period, $excludeTax);
        $name = $entityId === self::UNMAPPED ? self::UNMAPPED_LABEL : (self::entities($dim)[$entityId] ?? null);
        if ($name === null) throw new ProfitException(self::DIMENSIONS[$dim] . ' tidak ditemukan.');
        $row = $rep['rows'][$entityId] ?? self::finishRow(self::emptyRow($entityId, $name));

        $map = self::mapping($dim)['customer'];
        $amounts = [];
        foreach (self::revenueByCustomer($rep['period'], $rep['exclude_tax']) as $cid => $amount) {
            if (($map[$cid] ?? self::UNMAPPED) === $entityId) $amounts[$cid] = $amount;
        }
        arsort($amounts);
        $top = array_slice($amounts, 0, $limitCustomers, true);
        $names = $top ? DB::table('customers')->whereIn('id', array_keys($top))->pluck('name', 'id')->all() : [];
        $customers = [];
        foreach ($top as $cid => $amount) {
            $customers[] = ['id' => (int) $cid, 'name' => (string) ($names[$cid] ?? '#' . $cid), 'amount' => $amount];
        }

        return [
            'name'      => $name,
            'row'       => $row,
            'items'     => $rep['items'][$entityId] ?? [],
            'customers' => $customers,
            'trend'     => self::trend($dim, $rep['period'], $rep['exclude_tax'], 6, $entityId),
        ];
    }
}
