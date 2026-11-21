<?php

namespace App\Http\Controllers;

use App\Exports\FinanceReportExport;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\Invoice;
use App\Models\Zone;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Laporan Finance: "Piutang & Umur Piutang" dan "Posisi Keuangan".
 *
 * Piutang = sisa tagihan (total_amount − paid_amount) invoice berstatus unpaid/partial/overdue —
 * sama dengan angka "outstanding" di Dashboard. Umur dihitung dari due_date terhadap tanggal acuan.
 * Posisi Keuangan = saldo akun kas/bank (FinanceAccount::balance) + piutang − hutang vendor
 * (tabel finance_bills, hanya bila sudah ada) − gaji terutang (periode gaji APPROVED belum dibayar,
 * hanya bila tabel hr_payroll_periods sudah ada).
 */
class FinancePiutangController extends Controller
{
    /** Status invoice yang masih punya sisa tagihan (sama dengan outstanding Dashboard). */
    public const OPEN_STATUSES = ['unpaid', 'partial', 'overdue'];

    /** Kelompok umur piutang (hari lewat jatuh tempo): kunci => label. */
    public const BUCKETS = [
        'b0' => 'Belum Jatuh Tempo',
        'b1' => '1–30 Hari',
        'b2' => '31–60 Hari',
        'b3' => '61–90 Hari',
        'b4' => '> 90 Hari',
    ];

    /** Filter jenis pelanggan. */
    public const SEGMENTS = ['isp' => 'Pelanggan ISP', 'reseller' => 'Pelanggan Reseller'];

    /** Urutan daftar piutang. */
    public const SORTS = ['total' => 'Piutang terbesar', 'aging' => 'Paling lama', 'name' => 'Nama pelanggan'];

    /** Tanggal acuan (?date=Y-m-d), default hari ini. */
    private function asOf(Request $request): Carbon
    {
        try {
            return $request->filled('date') ? Carbon::parse($request->date)->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }

    private function pdf(string $title, string $subtitle, array $tables, string $filename, string $orientation = 'portrait')
    {
        return Pdf::loadView('finance.reports.pdf', compact('title', 'subtitle', 'tables'))
            ->setPaper('a4', $orientation)
            ->download($filename . '.pdf');
    }

    private function excel(string $sheetTitle, array $headings, array $rows, string $filename)
    {
        return Excel::download(new FinanceReportExport($sheetTitle, $headings, $rows), $filename . '.xlsx');
    }

    /**
     * Ringkasan piutang per pelanggan pada tanggal acuan $asOf.
     * Filter opsional: zone_id, segment (isp|reseller), search (nama / ID pelanggan).
     *
     * @return array{0: Collection, 1: array} [baris per pelanggan, total (cnt, customers, total, b0..b4)]
     */
    public static function summary(Carbon $asOf, array $filter = []): array
    {
        $d       = $asOf->toDateString();
        $sz      = safe_zone_ids();
        $zoneId  = $filter['zone_id'] ?? null;
        $segment = $filter['segment'] ?? null;
        $search  = trim((string) ($filter['search'] ?? ''));

        $rem = '(total_amount - paid_amount)';
        $age = 'DATEDIFF(?, due_date)';

        $agg = Invoice::query()
            ->whereIn('status', self::OPEN_STATUSES)
            ->whereRaw('total_amount > paid_amount')
            // Invoice yang terbit setelah tanggal acuan belum dihitung sebagai piutang.
            ->where(fn ($q) => $q->whereNull('invoice_date')->orWhereDate('invoice_date', '<=', $d))
            ->whereHas('customer', function ($c) use ($sz, $zoneId, $segment, $search) {
                $c->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz))
                  ->when($zoneId, fn ($q) => $q->where('zone_id', $zoneId))
                  ->when($segment === 'isp', fn ($q) => $q->whereNull('reseller_id'))
                  ->when($segment === 'reseller', fn ($q) => $q->whereNotNull('reseller_id'))
                  ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                      ->orWhere('customer_id', 'like', "%{$search}%")));
            })
            ->selectRaw(
                "customer_id, COUNT(*) AS cnt, SUM({$rem}) AS total, MIN(due_date) AS oldest_due,"
                . " SUM(CASE WHEN due_date IS NULL OR {$age} <= 0 THEN {$rem} ELSE 0 END) AS b0,"
                . " SUM(CASE WHEN {$age} BETWEEN 1 AND 30 THEN {$rem} ELSE 0 END) AS b1,"
                . " SUM(CASE WHEN {$age} BETWEEN 31 AND 60 THEN {$rem} ELSE 0 END) AS b2,"
                . " SUM(CASE WHEN {$age} BETWEEN 61 AND 90 THEN {$rem} ELSE 0 END) AS b3,"
                . " SUM(CASE WHEN {$age} > 90 THEN {$rem} ELSE 0 END) AS b4",
                [$d, $d, $d, $d, $d]
            )
            ->groupBy('customer_id')
            ->toBase()
            ->get();

        $customers = Customer::with('zone')
            ->whereIn('id', $agg->pluck('customer_id')->filter()->unique()->values()->all())
            ->get()->keyBy('id');

        $rows = $agg->map(function ($r) use ($customers, $asOf) {
            $c      = $customers->get($r->customer_id);
            $oldest = $r->oldest_due ? Carbon::parse($r->oldest_due)->startOfDay() : null;
            $row    = (object) [
                'customer_id' => (int) $r->customer_id,
                'code'        => $c->customer_id ?? '-',
                'name'        => $c->name ?? '(pelanggan terhapus)',
                'zone'        => $c?->zone?->name,
                'reseller'    => !empty($c?->reseller_id),
                'cnt'         => (int) $r->cnt,
                'total'       => (float) $r->total,
                'oldest_due'  => $oldest,
                // Umur invoice tertua (hari lewat jatuh tempo; 0 = belum jatuh tempo).
                'days'        => $oldest ? max(0, (int) $oldest->diffInDays($asOf, false)) : 0,
            ];
            foreach (array_keys(self::BUCKETS) as $k) {
                $row->$k = (float) $r->$k;
            }
            return $row;
        })->sortByDesc('total')->values();

        $totals = ['cnt' => (int) $rows->sum('cnt'), 'customers' => $rows->count(), 'total' => (float) $rows->sum('total')];
        foreach (array_keys(self::BUCKETS) as $k) {
            $totals[$k] = (float) $rows->sum($k);
        }

        return [$rows, $totals];
    }

    /**
     * Ringkasan hutang vendor (tabel finance_bills) pada tanggal acuan.
     * Null bila tabel / kolom wajibnya belum ada (fitur hutang vendor belum terpasang).
     */
    public static function hutang(Carbon $asOf): ?array
    {
        try {
            if (!Schema::hasTable('finance_bills')
                || !Schema::hasColumns('finance_bills', ['amount', 'paid_amount', 'status'])) {
                return null;
            }
            $d = $asOf->toDateString();
            $q = DB::table('finance_bills')
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereRaw('amount > paid_amount');
            if (Schema::hasColumn('finance_bills', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            // Tagihan yang tercatat setelah tanggal acuan belum dihitung (bila ada kolom tanggal tagihan).
            foreach (['bill_date', 'invoice_date', 'issue_date'] as $col) {
                if (Schema::hasColumn('finance_bills', $col)) {
                    $q->where(fn ($w) => $w->whereNull($col)->orWhereDate($col, '<=', $d));
                    break;
                }
            }

            $sum = fn ($b) => (float) ($b->selectRaw('COALESCE(SUM(amount - paid_amount), 0) AS t')->value('t') ?? 0);
            $hasDue = Schema::hasColumn('finance_bills', 'due_date');

            return [
                'cnt'     => (clone $q)->count(),
                'total'   => $sum(clone $q),
                'overdue' => $hasDue ? $sum((clone $q)->whereNotNull('due_date')->whereDate('due_date', '<', $d)) : 0.0,
            ];
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    // ── Piutang & Umur Piutang ───────────────────────────────────────────────
    public function piutang(Request $request)
    {
        $asOf   = $this->asOf($request);
        $filter = $request->only(['zone_id', 'segment', 'search']);
        $sort   = array_key_exists((string) $request->sort, self::SORTS) ? (string) $request->sort : 'total';

        [$rows, $totals] = self::summary($asOf, $filter);
        if ($sort === 'aging') {
            $rows = $rows->sortByDesc('days')->values();
        } elseif ($sort === 'name') {
            $rows = $rows->sortBy(fn ($r) => mb_strtolower($r->name))->values();
        }

        if ($request->filled('export')) {
            $fname    = 'piutang-' . $asOf->format('Ymd');
            $subtitle = 'Per ' . $asOf->translatedFormat('d M Y') . ' · ' . $totals['customers'] . ' pelanggan · ' . $totals['cnt'] . ' invoice';
            $headings = array_merge(['ID Pelanggan', 'Nama', 'Area', 'Invoice', 'Jatuh Tempo Tertua'], array_values(self::BUCKETS), ['Total Piutang']);

            if ($request->export === 'excel') {
                $data = $rows->map(fn ($r) => array_merge(
                    [$r->code, $r->name, $r->zone ?? '', $r->cnt, $r->oldest_due?->format('Y-m-d') ?? ''],
                    array_map(fn ($k) => $r->$k, array_keys(self::BUCKETS)),
                    [$r->total]
                ))->all();
                $data[] = array_merge(['', 'TOTAL', '', $totals['cnt'], ''],
                    array_map(fn ($k) => $totals[$k], array_keys(self::BUCKETS)), [$totals['total']]);
                return $this->excel('Piutang', $headings, $data, $fname);
            }

            $money = fn ($v) => $v ? format_currency($v) : '-';
            $sumRows = [];
            foreach (self::BUCKETS as $k => $label) {
                $sumRows[] = ['cells' => [$label, format_currency($totals[$k])], 'class' => ''];
            }
            $sumRows[] = ['cells' => ['TOTAL PIUTANG', format_currency($totals['total'])], 'class' => 'grand'];

            $detail = $rows->map(fn ($r) => ['cells' => array_merge(
                [$r->code, $r->name, $r->zone ?? '-', $r->cnt, $r->oldest_due?->format('d/m/Y') ?? '-'],
                array_map(fn ($k) => $money($r->$k), array_keys(self::BUCKETS)),
                [format_currency($r->total)]
            ), 'class' => ''])->all();
            $detail[] = ['cells' => array_merge(['', 'TOTAL', '', $totals['cnt'], ''],
                array_map(fn ($k) => format_currency($totals[$k]), array_keys(self::BUCKETS)),
                [format_currency($totals['total'])]), 'class' => 'total'];

            $tables = [
                ['heading' => 'Ringkasan Umur Piutang', 'headings' => ['Umur', 'Jumlah'], 'align' => [1 => 'r'], 'rows' => $sumRows],
                ['heading' => 'Rincian per Pelanggan', 'headings' => $headings,
                 'align' => [3 => 'r', 5 => 'r', 6 => 'r', 7 => 'r', 8 => 'r', 9 => 'r', 10 => 'r'], 'rows' => $detail],
            ];
            return $this->pdf('Laporan Piutang & Umur Piutang', $subtitle, $tables, $fname, 'landscape');
        }

        $perPage = 50;
        $page    = LengthAwarePaginator::resolveCurrentPage();
        $paged   = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $zones = Zone::safeMode()->orderBy('name')->get();

        return view('finance.reports.piutang', compact('asOf', 'rows', 'totals', 'paged', 'zones', 'sort'));
    }

    // ── Posisi Keuangan ──────────────────────────────────────────────────────
    public function posisi(Request $request)
    {
        $asOf = $this->asOf($request);
        $d    = $asOf->toDateString();

        // Saldo per akun sampai tanggal acuan (akun nonaktif hanya tampil bila masih bersaldo).
        $accounts = FinanceAccount::orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($acc) => (object) ['account' => $acc, 'balance' => $acc->balance($d)])
            ->filter(fn ($r) => $r->account->is_active || abs($r->balance) >= 0.01)
            ->values();
        $bankTotal = (float) $accounts->filter(fn ($r) => $r->account->type === 'bank')->sum('balance');
        $cashTotal = (float) $accounts->filter(fn ($r) => $r->account->type !== 'bank')->sum('balance');

        [, $piutang]  = self::summary($asOf);
        $piutangTotal = (float) $piutang['total'];

        $hutang      = self::hutang($asOf); // null = fitur hutang vendor belum ada
        $hutangTotal = (float) ($hutang['total'] ?? 0);

        // Gaji terutang: periode gaji disetujui HR tetapi belum dibayar (null = modul penggajian belum ada).
        $gaji      = FinancePayrollController::gajiTerutang($asOf);
        $gajiTotal = (float) ($gaji['total'] ?? 0);

        // Piutang karyawan (kasbon yang sudah dicairkan, sisa belum dipotong/dilunasi) — null = modul kasbon belum ada.
        $kasbon      = \App\Services\HrLoanService::receivableAsOf($asOf);
        $kasbonTotal = (float) ($kasbon['total'] ?? 0);

        $kewajibanTotal = $hutangTotal + $gajiTotal;
        $asetLancar     = $cashTotal + $bankTotal + $piutangTotal + $kasbonTotal;
        $net            = $asetLancar - $kewajibanTotal;

        if ($request->filled('export')) {
            $fname = 'posisi-keuangan-' . $asOf->format('Ymd');

            $lines   = [];
            $lines[] = ['ASET LANCAR', null, 'section'];
            foreach ($accounts as $r) {
                $lines[] = [$r->account->name . ' (' . $r->account->type_label . ')', $r->balance, ''];
            }
            $lines[] = ['Total Kas & Setara Kas', $cashTotal, 'total'];
            $lines[] = ['Total Bank', $bankTotal, 'total'];
            $lines[] = ['Piutang Usaha (' . $piutang['cnt'] . ' invoice)', $piutangTotal, ''];
            if ($kasbon !== null) {
                $lines[] = ['Piutang Karyawan (Kasbon) (' . $kasbon['cnt'] . ' kasbon)', $kasbonTotal, ''];
            }
            $lines[] = ['Total Aset Lancar', $asetLancar, 'total'];
            $lines[] = ['KEWAJIBAN', null, 'section'];
            $lines[] = [$hutang === null ? 'Hutang Vendor (belum tersedia)' : 'Hutang Vendor (' . $hutang['cnt'] . ' tagihan)', $hutangTotal, ''];
            if ($gaji !== null) {
                $lines[] = ['Gaji Terutang (' . $gaji['cnt'] . ' periode disetujui, belum dibayar)', $gajiTotal, ''];
            }
            $lines[] = ['Total Kewajiban', $kewajibanTotal, 'total'];
            $lines[] = ['POSISI BERSIH', $net, 'grand'];

            if ($request->export === 'excel') {
                $rows = array_map(fn ($l) => [$l[0], $l[1] === null ? '' : $l[1]], $lines);
                return $this->excel('Posisi Keuangan', ['Keterangan', 'Jumlah'], $rows, $fname);
            }
            $tables = [[
                'headings' => ['Keterangan', 'Jumlah'],
                'align'    => [1 => 'r'],
                'rows'     => array_map(fn ($l) => ['cells' => [$l[0], $l[1] === null ? '' : format_currency($l[1])], 'class' => $l[2]], $lines),
            ]];
            return $this->pdf('Laporan Posisi Keuangan', 'Per ' . $asOf->translatedFormat('d M Y'), $tables, $fname);
        }

        return view('finance.reports.posisi', compact(
            'asOf', 'accounts', 'cashTotal', 'bankTotal', 'piutang', 'piutangTotal',
            'hutang', 'hutangTotal', 'gaji', 'gajiTotal', 'kasbon', 'kasbonTotal', 'kewajibanTotal', 'asetLancar', 'net'
        ));
    }
}
