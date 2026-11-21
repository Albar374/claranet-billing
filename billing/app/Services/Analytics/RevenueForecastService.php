<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Proyeksi Pendapatan (Analitik Bisnis).
 *
 *  - MRR saat ini       : Σ nilai bulanan pelanggan berstatus 'active' (paket [harga reseller bila ada] + addon − diskon
 *                         yang berlaku bulan ini). Rumus disamakan dengan InvoiceService::bulkGenerate; PPN inklusif
 *                         (tidak menambah total), biaya admin tidak dihitung sebagai MRR.
 *  - Proyeksi bulan depan: tagihan = Σ (subtotal + biaya admin − diskon bulan depan) pelanggan aktif yang ditagih
 *                         (paket gratis tanpa addon berbayar dilewati, sama dengan generate massal);
 *                         pemasukan = tagihan × tingkat koleksi historis (Σ terbayar / Σ tagihan invoice bulanan
 *                         6 bulan penuh terakhir; bila < 3 bulan data, hasil diberi tanda `basis_bulan`).
 *  - Tren 12 bulan      : pelanggan baru (join_date), berhenti (status inactive, bulan updated_at — heuristik yang
 *                         sama dengan dashboard), net, tagihan (period_start) & pendapatan (payments.paid_at).
 *  - Piutang & aging    : sisa tagihan unpaid/overdue/partial per umur jatuh tempo (semua invoice, termasuk manual).
 *  - Pendapatan berisiko: MRR pelanggan risiko tinggi (ChurnService) + perkiraan tertimbang skor.
 *
 * Semua angka mentah (float/int); format Rupiah & sensor nominal urusan tampilan.
 */
class RevenueForecastService extends AnalyticsQuery
{
    public const AGING = [
        'belum_jatuh_tempo' => 'Belum jatuh tempo',
        '1_30'              => '1–30 hari',
        '31_60'             => '31–60 hari',
        '61_90'             => '61–90 hari',
        '90_plus'           => '> 90 hari',
    ];

    /** Bulan historis untuk tingkat koleksi. */
    public const COLLECTION_MONTHS = 6;
    public const COLLECTION_MIN_MONTHS = 3;

    private const UNPAID = ['unpaid', 'overdue', 'partial'];

    /** Ringkasan untuk alat owner MyAsistant (Agent D) — angka mentah. */
    public static function summary(?string $connection = null, string $scope = 'isp'): array
    {
        $r = (new static($connection, $scope))->report();
        return [
            'mrr'                  => $r['mrr']['mrr'],
            'pelanggan_aktif'      => $r['mrr']['pelanggan_aktif'],
            'pelanggan_berbayar'   => $r['mrr']['pelanggan_berbayar'],
            'proyeksi_bulan_depan' => [
                'periode'         => $r['proyeksi']['periode'],
                'tagihan'         => $r['proyeksi']['tagihan'],
                'pemasukan'       => $r['proyeksi']['pemasukan'],
                'tingkat_koleksi' => $r['proyeksi']['tingkat_koleksi'],
            ],
            'piutang'              => [
                'total'            => $r['piutang']['total'],
                'jumlah_invoice'   => $r['piutang']['jumlah_invoice'],
                'jumlah_pelanggan' => $r['piutang']['jumlah_pelanggan'],
                'aging'            => array_map(fn ($b) => $b['nominal'], $r['piutang']['aging']),
            ],
            'tren'                 => array_map(fn ($m) => [
                'bulan'      => $m['bulan'],
                'baru'       => $m['baru'],
                'berhenti'   => $m['berhenti'],
                'net'        => $m['net'],
                'pendapatan' => $m['pendapatan'],
            ], array_slice($r['tren'], -3)),
            'pendapatan_hilang_risiko_tinggi' => $r['risiko']['bulanan'],
            'dihitung_pada'        => $r['generated_at'],
        ];
    }

    /** Laporan lengkap (cache singkat). $fresh = hitung ulang. */
    public function report(bool $fresh = false): array
    {
        $key = $this->cacheKey('revenue');
        if ($fresh) Cache::forget($key);
        return Cache::remember($key, self::CACHE_TTL, fn () => $this->compute());
    }

    public function forget(): void
    {
        Cache::forget($this->cacheKey('revenue'));
    }

    private function compute(): array
    {
        $mrr = $this->mrrAndProjection();
        $rate = $this->collectionRate();
        $mrr['proyeksi']['tingkat_koleksi'] = $rate['rate'];
        $mrr['proyeksi']['basis_bulan'] = $rate['months'];
        $mrr['proyeksi']['pemasukan'] = round($mrr['proyeksi']['tagihan'] * $rate['rate'], 2);

        return [
            'generated_at' => now()->toIso8601String(),
            'scope'        => $this->scope,
            'mrr'          => $mrr['mrr'],
            'proyeksi'     => $mrr['proyeksi'],
            'koleksi'      => $rate,
            'tren'         => $this->trend(),
            'piutang'      => $this->receivables(),
            'risiko'       => $this->revenueAtRisk(),
        ];
    }

    // ── Harga & nilai bulanan pelanggan ──────────────────────────────────────

    /** Peta harga (1 query per tabel): paket, addon, harga khusus reseller. */
    public function pricing(): array
    {
        $db = $this->db();
        $packages = $db->table('packages')->pluck('price', 'id')->map(fn ($v) => (float) $v)->all();
        $addons = $this->hasTable('addons')
            ? $db->table('addons')->pluck('price', 'id')->map(fn ($v) => (float) $v)->all() : [];
        $reseller = [];
        if ($this->hasTable('reseller_packages')) {
            foreach ($db->table('reseller_packages')->whereNotNull('price')->get(['reseller_id', 'package_id', 'price']) as $r) {
                $reseller[$r->reseller_id . '-' . $r->package_id] = (float) $r->price;
            }
        }
        return ['packages' => $packages, 'addons' => $addons, 'reseller' => $reseller];
    }

    /** Kolom pelanggan yang dibutuhkan valueOf(). */
    public static function valueColumns(): array
    {
        return ['id', 'package_id', 'reseller_id', 'addon_ids', 'tax_enabled',
                'discount_type', 'discount_value', 'discount_period_from', 'discount_period_to'];
    }

    /**
     * Nilai bulanan satu pelanggan (baris mentah) untuk periode $period — padanan bulkGenerate:
     * paket (harga reseller bila ada) + addon, diskon pelanggan bila aktif di bulan tsb (dibatasi subtotal).
     *
     * @return array{package: float, addons: float, subtotal: float, discount: float, value: float, billable: bool}
     */
    public static function valueOf(object $c, array $pricing, Carbon $period): array
    {
        $hasPackage = $c->package_id !== null && array_key_exists($c->package_id, $pricing['packages']);
        $pkg = $hasPackage ? (float) $pricing['packages'][$c->package_id] : 0.0;
        if ($hasPackage && !empty($c->reseller_id) && isset($pricing['reseller'][$c->reseller_id . '-' . $c->package_id])) {
            $pkg = (float) $pricing['reseller'][$c->reseller_id . '-' . $c->package_id];
        }

        $ids = $c->addon_ids ?? null;
        if (is_string($ids)) $ids = json_decode($ids, true);
        $addons = 0.0;
        foreach (is_array($ids) ? $ids : [] as $id) {
            $addons += (float) ($pricing['addons'][$id] ?? 0);
        }

        $subtotal = $pkg + $addons;
        $discount = self::discountFor($c, $subtotal, $period);

        return [
            'package'  => $pkg,
            'addons'   => $addons,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'value'    => max(0.0, $subtotal - $discount),
            // generate massal: tanpa paket → dilewati; paket gratis tanpa addon berbayar → dilewati.
            'billable' => $hasPackage && $subtotal > 0,
        ];
    }

    /** Diskon pelanggan (salinan Customer::resolveDiscount tanpa prorata) untuk baris mentah. */
    public static function discountFor(object $c, float $subtotal, Carbon $period): float
    {
        $type = $c->discount_type ?? null;
        $value = (float) ($c->discount_value ?? 0);
        if (!$type || $value <= 0) return 0.0;

        $month = $period->copy()->startOfMonth();
        if (!empty($c->discount_period_from) && $month->lt(Carbon::parse($c->discount_period_from)->startOfMonth())) return 0.0;
        if (!empty($c->discount_period_to) && $month->gt(Carbon::parse($c->discount_period_to)->startOfMonth())) return 0.0;

        $amount = $type === 'percentage' ? round($subtotal * $value / 100, 2) : $value;
        return max(0.0, min($amount, $subtotal));
    }

    // ── MRR & proyeksi tagihan ───────────────────────────────────────────────

    private function mrrAndProjection(): array
    {
        $pricing = $this->pricing();
        $thisMonth = now()->startOfMonth();
        $nextMonth = $thisMonth->copy()->addMonth();
        $taxPct = (float) self::setting('tax_percent', \App\Support\ResellerRevenue::PPN_PERCENT);
        $adminFee = (bool) (int) self::setting('default_use_admin_fee', '1') ? (float) self::setting('admin_fee', 5000) : 0.0;

        $cols = array_values(array_filter(self::valueColumns(), fn ($c) => $c === 'id' || $this->hasColumn('customers', $c)));

        $mrr = 0.0; $active = 0; $billable = 0; $free = 0;
        $billNext = 0.0; $billNextCount = 0; $discNext = 0.0; $ppn = 0.0;

        foreach ($this->customers(true)->select($cols)->lazyById(2000, 'id') as $c) {
            $active++;
            $now = self::valueOf($c, $pricing, $thisMonth);
            $mrr += $now['value'];
            $now['billable'] ? $billable++ : $free++;

            $next = self::valueOf($c, $pricing, $nextMonth);
            if (!$next['billable']) continue;
            $total = max(0.0, $next['subtotal'] + $adminFee - $next['discount']);
            $billNext += $total;
            $billNextCount++;
            $discNext += $next['discount'];
            // PPN inklusif: porsi PPN di dalam harga (informasi saja, total tidak naik).
            if (!empty($c->tax_enabled) && $taxPct > 0) {
                $ppn += $next['value'] * $taxPct / (100 + $taxPct);
            }
        }

        return [
            'mrr' => [
                'mrr'                => round($mrr, 2),
                'pelanggan_aktif'    => $active,
                'pelanggan_berbayar' => $billable,
                'pelanggan_gratis'   => $free,
                'arpu'               => $billable > 0 ? round($mrr / $billable, 2) : 0.0,
            ],
            'proyeksi' => [
                'periode'         => $nextMonth->format('Y-m'),
                'tagihan'         => round($billNext, 2),
                'jumlah_tagihan'  => $billNextCount,
                'diskon'          => round($discNext, 2),
                'biaya_admin'     => round($adminFee * $billNextCount, 2),
                'ppn_termasuk'    => round($ppn, 2),
                'pemasukan'       => 0.0,
                'tingkat_koleksi' => 1.0,
                'basis_bulan'     => 0,
            ],
        ];
    }

    // ── Tingkat koleksi historis ─────────────────────────────────────────────

    /** Σ terbayar / Σ tagihan invoice bulanan (non-manual) per bulan period_start, 6 bulan penuh terakhir. */
    public function collectionRate(): array
    {
        $to = now()->startOfMonth();
        $from = $to->copy()->subMonths(self::COLLECTION_MONTHS);
        $ym = $this->ymExpr('period_start');

        $rows = $this->db()->table('invoices')
            ->where('is_manual', false)
            ->whereNotIn('status', ['cancelled', 'temporarily_off'])
            ->where('period_start', '>=', $from->toDateString())
            ->where('period_start', '<', $to->toDateString())
            ->whereIn('customer_id', $this->customerIds())
            ->selectRaw("{$ym} AS ym, SUM(total_amount) AS tagihan, SUM(CASE WHEN status IN ('paid','verified') THEN total_amount WHEN paid_amount > total_amount THEN total_amount ELSE paid_amount END) AS terbayar")
            ->groupByRaw($ym)
            ->orderByRaw($ym)
            ->get();

        $months = [];
        $sumBill = 0.0; $sumPaid = 0.0;
        foreach ($rows as $r) {
            $bill = (float) $r->tagihan; $paid = (float) $r->terbayar;
            if ($bill <= 0) continue;
            $months[] = ['bulan' => $r->ym, 'tagihan' => round($bill, 2), 'terbayar' => round($paid, 2), 'rasio' => round($paid / $bill, 4)];
            $sumBill += $bill; $sumPaid += $paid;
        }

        return [
            // Tanpa riwayat → asumsi 100% (ditandai months=0 di tampilan).
            'rate'    => $sumBill > 0 ? round(min(1, $sumPaid / $sumBill), 4) : 1.0,
            'months'  => count($months),
            'cukup'   => count($months) >= self::COLLECTION_MIN_MONTHS,
            'detail'  => $months,
        ];
    }

    // ── Tren 12 bulan ────────────────────────────────────────────────────────

    public function trend(int $months = 12): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $db = $this->db();

        $jd = $this->ymExpr('join_date');
        $new = $this->customers()->whereNotNull('join_date')->where('join_date', '>=', $start->toDateString())
            ->selectRaw("{$jd} AS ym, COUNT(*) AS n")->groupByRaw($jd)->pluck('n', 'ym');

        $ud = $this->ymExpr('updated_at');
        $stop = $this->customers()->where('status', 'inactive')->where('updated_at', '>=', $start->toDateTimeString())
            ->selectRaw("{$ud} AS ym, COUNT(*) AS n")->groupByRaw($ud)->pluck('n', 'ym');

        $pd = $this->ymExpr('paid_at');
        $payQ = $db->table('payments')->whereNotNull('paid_at')->where('paid_at', '>=', $start->toDateTimeString());
        if ($this->scope !== 'all' || $this->zones !== null) $payQ->whereIn('customer_id', $this->customerIds());
        $revenue = $payQ->selectRaw("{$pd} AS ym, SUM(amount) AS n")->groupByRaw($pd)->pluck('n', 'ym');

        $ps = $this->ymExpr('period_start');
        $billed = $db->table('invoices')->where('is_manual', false)->whereNotIn('status', ['cancelled'])
            ->where('period_start', '>=', $start->toDateString())
            ->whereIn('customer_id', $this->customerIds())
            ->selectRaw("{$ps} AS ym, SUM(total_amount) AS n")->groupByRaw($ps)->pluck('n', 'ym');

        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $m = $start->copy()->addMonths($i);
            $k = $m->format('Y-m');
            $baru = (int) ($new[$k] ?? 0);
            $berhenti = (int) ($stop[$k] ?? 0);
            $out[] = [
                'bulan'      => $k,
                'label'      => $m->locale('id')->isoFormat('MMM YY'),
                'baru'       => $baru,
                'berhenti'   => $berhenti,
                'net'        => $baru - $berhenti,
                'tagihan'    => round((float) ($billed[$k] ?? 0), 2),
                'pendapatan' => round((float) ($revenue[$k] ?? 0), 2),
            ];
        }
        return $out;
    }

    // ── Piutang & aging ──────────────────────────────────────────────────────

    public function receivables(): array
    {
        $today = now()->toDateString();
        $diff = $this->daysDiffExpr('?', 'COALESCE(due_date, invoice_date)');

        $base = $this->db()->table('invoices')
            ->whereIn('status', self::UNPAID)
            ->whereRaw('total_amount > paid_amount')
            ->whereIn('customer_id', $this->customerIds());

        $inner = (clone $base)->selectRaw("customer_id, (total_amount - paid_amount) AS sisa, {$diff} AS umur", [$today]);
        $rows = $this->db()->query()->fromSub($inner, 'x')
            ->selectRaw("CASE WHEN umur IS NULL OR umur <= 0 THEN 'belum_jatuh_tempo' WHEN umur <= 30 THEN '1_30' WHEN umur <= 60 THEN '31_60' WHEN umur <= 90 THEN '61_90' ELSE '90_plus' END AS bucket, SUM(sisa) AS nominal, COUNT(*) AS n, COUNT(DISTINCT customer_id) AS pelanggan")
            ->groupBy('bucket')
            ->get()->keyBy('bucket');

        $aging = [];
        $total = 0.0; $count = 0;
        foreach (self::AGING as $k => $label) {
            $r = $rows->get($k);
            $nom = round((float) ($r->nominal ?? 0), 2);
            $aging[$k] = ['label' => $label, 'nominal' => $nom, 'jumlah_invoice' => (int) ($r->n ?? 0), 'jumlah_pelanggan' => (int) ($r->pelanggan ?? 0)];
            $total += $nom; $count += (int) ($r->n ?? 0);
        }
        $overdue = $total - $aging['belum_jatuh_tempo']['nominal'];

        return [
            'total'            => round($total, 2),
            'jatuh_tempo'      => round($overdue, 2),
            'jumlah_invoice'   => $count,
            'jumlah_pelanggan' => (int) (clone $base)->distinct()->count('customer_id'),
            'aging'            => $aging,
        ];
    }

    // ── Pendapatan berisiko (churn) ──────────────────────────────────────────

    public function revenueAtRisk(): array
    {
        $churn = (new ChurnService($this->conn, $this->scope, $this->zones))->compute();
        $high = 0.0; $highCount = 0; $weighted = 0.0;
        foreach ($churn['rows'] as $r) {
            $weighted += $r['mrr'] * $r['score'] / 100;
            if ($r['level'] === 'tinggi') { $high += $r['mrr']; $highCount++; }
        }
        return [
            'bulanan'          => round($high, 2),
            'tahunan'          => round($high * 12, 2),
            'tertimbang'       => round($weighted, 2),
            'jumlah_pelanggan' => $highCount,
        ];
    }
}
