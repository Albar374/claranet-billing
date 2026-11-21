<?php
namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Invoice;
use App\Models\Customer;
use App\Models\ComplaintType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Zone;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $range  = $request->range   ?? '';
        $zoneId = $request->zone_id ?? '';
        $sz     = safe_zone_ids(); // null = no safe mode filter

        // Custom range params (always parsed, used only when range=custom)
        $fromMonth = (int) ($request->from_month ?: now()->month);
        $fromYear  = (int) ($request->from_year  ?: now()->year);
        $toMonth   = (int) ($request->to_month   ?: now()->month);
        $toYear    = (int) ($request->to_year    ?: now()->year);

        if ($range === '3months') {
            $dateFrom    = now()->subMonths(2)->startOfMonth();
            $dateTo      = now()->endOfMonth();
            $year        = null; $month = null;
            $periodLabel = '3 Bulan Terakhir';
        } elseif ($range === '6months') {
            $dateFrom    = now()->subMonths(5)->startOfMonth();
            $dateTo      = now()->endOfMonth();
            $year        = null; $month = null;
            $periodLabel = '6 Bulan Terakhir';
        } elseif ($range === '1year') {
            $dateFrom    = now()->subMonths(11)->startOfMonth();
            $dateTo      = now()->endOfMonth();
            $year        = null; $month = null;
            $periodLabel = '1 Tahun Terakhir';
        } elseif (in_array($range, ['q1', 'q2', 'q3', 'q4'])) {
            $year   = (int) ($request->year ?: now()->year);
            $qMap   = ['q1' => [1, 3], 'q2' => [4, 6], 'q3' => [7, 9], 'q4' => [10, 12]];
            [$sm, $em] = $qMap[$range];
            $dateFrom    = \Carbon\Carbon::create($year, $sm, 1)->startOfMonth();
            $dateTo      = \Carbon\Carbon::create($year, $em, 1)->endOfMonth();
            $month       = null;
            $qLabels     = ['q1' => 'Q1 (Jan–Mar)', 'q2' => 'Q2 (Apr–Jun)', 'q3' => 'Q3 (Jul–Sep)', 'q4' => 'Q4 (Okt–Des)'];
            $periodLabel = $qLabels[$range] . ' ' . $year;
        } elseif ($range === 'custom') {
            $dateFrom    = \Carbon\Carbon::create($fromYear, $fromMonth, 1)->startOfMonth();
            $dateTo      = \Carbon\Carbon::create($toYear, $toMonth, 1)->endOfMonth();
            $year        = null; $month = null;
            $periodLabel = $dateFrom->isoFormat('MMM YYYY') . ' – ' . $dateTo->isoFormat('MMM YYYY');
        } else {
            $year        = $request->year  ?: now()->year;
            $month       = $request->month ?: now()->month;
            $dateFrom    = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
            $dateTo      = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();
            $range       = 'month';
            $periodLabel = \Carbon\Carbon::create($year, $month)->isoFormat('MMMM YYYY');
        }

        $isSingleMonth = ($range === 'month');
        $dtFrom = $dateFrom->toDateTimeString();
        $dtTo   = $dateTo->copy()->endOfDay()->toDateTimeString();

        $applyPeriod = function ($q) use ($dtFrom, $dtTo, $zoneId, $sz) {
            $q->whereBetween('paid_at', [$dtFrom, $dtTo])
              ->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
                  ->when($zoneId, fn($q) => $q->where('zone_id', $zoneId))
                  ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)));
            return $q;
        };

        $zones = \App\Models\Zone::safeMode()->orderBy('name')->get();

        // ── Grafik: harian (bulan tunggal) atau bulanan (rentang) ────────────
        if ($isSingleMonth) {
            $chartQ = Payment::selectRaw('DAY(paid_at) as day, method, SUM(amount) as total')
                ->whereBetween('paid_at', [$dtFrom, $dtTo])
                ->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
                    ->when($zoneId, fn($q) => $q->where('zone_id', $zoneId))
                    ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)));

            $revPivot = [];
            foreach ($chartQ->groupBy('day', 'method')->get() as $row) {
                $revPivot[$row->day][$row->method ?? 'cash'] = (float) $row->total;
            }
            $chartRevenue = [];
            $cursor = $dateFrom->copy();
            while ($cursor->lte($dateTo)) {
                $d = $cursor->day;
                $chartRevenue[] = [
                    'label'    => $cursor->format('d M'),
                    'cash'     => $revPivot[$d]['cash']     ?? 0,
                    'transfer' => $revPivot[$d]['transfer'] ?? 0,
                    'doku'     => $revPivot[$d]['doku']     ?? 0,
                ];
                $cursor->addDay();
            }
        } else {
            $chartQ = Payment::selectRaw('YEAR(paid_at) as yr, MONTH(paid_at) as mo, method, SUM(amount) as total')
                ->whereBetween('paid_at', [$dtFrom, $dtTo])
                ->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
                    ->when($zoneId, fn($q) => $q->where('zone_id', $zoneId))
                    ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)));

            $revPivot = [];
            foreach ($chartQ->groupBy('yr', 'mo', 'method')->get() as $row) {
                $key = $row->yr . '-' . str_pad($row->mo, 2, '0', STR_PAD_LEFT);
                $revPivot[$key][$row->method ?? 'cash'] = (float) $row->total;
            }
            $chartRevenue = [];
            $cursor = $dateFrom->copy()->startOfMonth();
            while ($cursor->lte($dateTo)) {
                $key = $cursor->format('Y-m');
                $chartRevenue[] = [
                    'label'    => $cursor->isoFormat('MMM YY'),
                    'cash'     => $revPivot[$key]['cash']     ?? 0,
                    'transfer' => $revPivot[$key]['transfer'] ?? 0,
                    'doku'     => $revPivot[$key]['doku']     ?? 0,
                ];
                $cursor->addMonth();
            }
        }

        // ── Stats metode pembayaran ──────────────────────────────────────────
        $methodTotals = $applyPeriod(Payment::selectRaw('method, SUM(amount) as total'))
            ->groupBy('method')->get()->keyBy('method');

        $monthStats = [
            'revenue'  => $applyPeriod(Payment::query())->sum('amount'),
            'cash'     => (float) ($methodTotals->get('cash')?->total     ?? 0),
            'transfer' => (float) ($methodTotals->get('transfer')?->total ?? 0),
            'doku'     => (float) ($methodTotals->get('doku')?->total     ?? 0),
        ];

        $byMethod = $applyPeriod(Payment::select('method', DB::raw('count(*) as count'), DB::raw('sum(amount) as total')))
            ->groupBy('method')->get();

        // ── Pendapatan per jenis invoice ─────────────────────────────────────
        $byTypeRaw = DB::table('payments')
            ->join('invoices',  'payments.invoice_id',  '=', 'invoices.id')
            ->join('customers', 'payments.customer_id', '=', 'customers.id')
            ->select(
                DB::raw("CASE
                    WHEN invoices.is_manual = 0 THEN 'bulanan'
                    WHEN invoices.manual_type = 'pemasangan_baru' THEN 'psb'
                    WHEN invoices.manual_type = 'aktivasi_ulang'  THEN 'reaktivasi'
                    ELSE 'lainnya'
                END as inv_type"),
                DB::raw('SUM(payments.amount) as total')
            )
            ->whereBetween('payments.paid_at', [$dtFrom, $dtTo])
            ->whereNull('customers.reseller_id')
            ->when($zoneId, fn($q) => $q->where('customers.zone_id', $zoneId))
            ->when($sz !== null, fn($q) => $q->whereIn('customers.zone_id', $sz))
            ->groupBy('inv_type')
            ->get()->keyBy('inv_type');

        $revenueByType = [
            'bulanan'    => (float) ($byTypeRaw->get('bulanan')?->total    ?? 0),
            'psb'        => (float) ($byTypeRaw->get('psb')?->total        ?? 0),
            'reaktivasi' => (float) ($byTypeRaw->get('reaktivasi')?->total ?? 0),
            'lainnya'    => (float) ($byTypeRaw->get('lainnya')?->total    ?? 0),
        ];

        // ── Chart per jenis invoice (harian atau bulanan) ────────────────────
        if ($isSingleMonth) {
            $byTypeCQ = DB::table('payments')
                ->join('invoices',  'payments.invoice_id',  '=', 'invoices.id')
                ->join('customers', 'payments.customer_id', '=', 'customers.id')
                ->selectRaw("DAY(payments.paid_at) as day, payments.method,
                    CASE WHEN invoices.is_manual = 0 THEN 'bulanan'
                         WHEN invoices.manual_type = 'pemasangan_baru' THEN 'psb'
                         WHEN invoices.manual_type = 'aktivasi_ulang'  THEN 'reaktivasi'
                         ELSE 'lainnya' END as inv_type,
                    SUM(payments.amount) as total")
                ->whereBetween('payments.paid_at', [$dtFrom, $dtTo])
                ->whereNull('customers.reseller_id')
                ->when($zoneId, fn($q) => $q->where('customers.zone_id', $zoneId))
                ->when($sz !== null, fn($q) => $q->whereIn('customers.zone_id', $sz))
                ->groupBy('day', 'payments.method', 'inv_type')
                ->get();
            $tPivot = [];
            foreach ($byTypeCQ as $row) {
                $tPivot[$row->inv_type][$row->day][$row->method ?? 'cash'] = (float) $row->total;
            }
            $chartByType = [];
            foreach (['bulanan', 'psb', 'reaktivasi', 'lainnya'] as $t) {
                $series = [];
                $cur = $dateFrom->copy();
                while ($cur->lte($dateTo)) {
                    $d = $cur->day;
                    $series[] = ['label' => $cur->format('d M'), 'cash' => $tPivot[$t][$d]['cash'] ?? 0, 'transfer' => $tPivot[$t][$d]['transfer'] ?? 0, 'doku' => $tPivot[$t][$d]['doku'] ?? 0];
                    $cur->addDay();
                }
                $chartByType[$t] = $series;
            }
        } else {
            $byTypeCQ = DB::table('payments')
                ->join('invoices',  'payments.invoice_id',  '=', 'invoices.id')
                ->join('customers', 'payments.customer_id', '=', 'customers.id')
                ->selectRaw("YEAR(payments.paid_at) as yr, MONTH(payments.paid_at) as mo, payments.method,
                    CASE WHEN invoices.is_manual = 0 THEN 'bulanan'
                         WHEN invoices.manual_type = 'pemasangan_baru' THEN 'psb'
                         WHEN invoices.manual_type = 'aktivasi_ulang'  THEN 'reaktivasi'
                         ELSE 'lainnya' END as inv_type,
                    SUM(payments.amount) as total")
                ->whereBetween('payments.paid_at', [$dtFrom, $dtTo])
                ->whereNull('customers.reseller_id')
                ->when($zoneId, fn($q) => $q->where('customers.zone_id', $zoneId))
                ->when($sz !== null, fn($q) => $q->whereIn('customers.zone_id', $sz))
                ->groupBy('yr', 'mo', 'payments.method', 'inv_type')
                ->get();
            $tPivot = [];
            foreach ($byTypeCQ as $row) {
                $key = $row->yr . '-' . str_pad($row->mo, 2, '0', STR_PAD_LEFT);
                $tPivot[$row->inv_type][$key][$row->method ?? 'cash'] = (float) $row->total;
            }
            $chartByType = [];
            foreach (['bulanan', 'psb', 'reaktivasi', 'lainnya'] as $t) {
                $series = [];
                $cur = $dateFrom->copy()->startOfMonth();
                while ($cur->lte($dateTo)) {
                    $key = $cur->format('Y-m');
                    $series[] = ['label' => $cur->isoFormat('MMM YY'), 'cash' => $tPivot[$t][$key]['cash'] ?? 0, 'transfer' => $tPivot[$t][$key]['transfer'] ?? 0, 'doku' => $tPivot[$t][$key]['doku'] ?? 0];
                    $cur->addMonth();
                }
                $chartByType[$t] = $series;
            }
        }

        // ── Pendapatan per zona ──────────────────────────────────────────────
        $byZone = $applyPeriod(
            Payment::select('zones.name as zone_name', DB::raw('SUM(payments.amount) as total'))
                ->join('customers', 'payments.customer_id', '=', 'customers.id')
                ->join('zones', 'customers.zone_id', '=', 'zones.id')
        )->groupBy('zones.id', 'zones.name')->orderBy('total', 'desc')->get();

        return view('reports.index', compact(
            'chartRevenue', 'chartByType', 'monthStats', 'byMethod', 'revenueByType', 'isSingleMonth',
            'year', 'month', 'range', 'periodLabel', 'zones', 'zoneId', 'byZone',
            'dateFrom', 'dateTo', 'fromMonth', 'fromYear', 'toMonth', 'toYear'
        ));
    }


    /**
     * Laporan Pembayaran Titip Bayar — daftar semua pembayaran yang ditandai titip,
     * mencakup tagihan pelanggan ISP maupun pelanggan reseller. Filter: rentang tanggal,
     * pemilik (ISP/reseller), dan pencarian (penitip / pelanggan / no. bayar).
     */
    public function titipBayar(Request $request)
    {
        $from   = $request->filled('from') ? \Carbon\Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to     = $request->filled('to')   ? \Carbon\Carbon::parse($request->to)->endOfDay()     : now()->endOfMonth();
        $owner  = in_array($request->input('owner'), ['isp', 'reseller'], true) ? $request->input('owner') : '';
        $settle = in_array($request->input('settle'), ['settled', 'unsettled'], true) ? $request->input('settle') : '';
        $search = trim((string) $request->input('q', ''));

        $base = Payment::query()
            ->with(['customer.reseller', 'invoice', 'receivedBy', 'settledBy'])
            ->where('is_titip', true)
            ->whereBetween('paid_at', [$from->toDateTimeString(), $to->toDateTimeString()]);

        if ($owner === 'isp')        $base->whereHas('customer', fn($c) => $c->whereNull('reseller_id'));
        if ($owner === 'reseller')   $base->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id'));
        if ($settle === 'settled')   $base->whereNotNull('titip_settled_at');
        if ($settle === 'unsettled') $base->whereNull('titip_settled_at');
        if ($search !== '') {
            $base->where(function ($w) use ($search) {
                $w->where('titip_by', 'like', "%{$search}%")
                  ->orWhere('payment_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        $totalCount      = (clone $base)->count();
        $totalAmount     = (clone $base)->sum('amount');
        $ispAmount       = (clone $base)->whereHas('customer', fn($c) => $c->whereNull('reseller_id'))->sum('amount');
        // Rekap nominal pelanggan reseller = pemasukan mitra → hanya Developer.
        $resellerAmount  = can_see_mitra_revenue()
            ? (clone $base)->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id'))->sum('amount')
            : null;
        $settledAmount   = (clone $base)->whereNotNull('titip_settled_at')->sum('amount');
        $unsettledAmount = (clone $base)->whereNull('titip_settled_at')->sum('amount');

        $payments = $base->latest('paid_at')->paginate(50)->withQueryString();

        return view('reports.titip-bayar', compact(
            'payments', 'from', 'to', 'owner', 'settle', 'search',
            'totalCount', 'totalAmount', 'ispAmount', 'resellerAmount',
            'settledAmount', 'unsettledAmount'
        ));
    }

    public function customers()
    {
        $byStatus = Customer::select('status', DB::raw('count(*) as total'))
            ->whereNull('reseller_id')
            ->groupBy('status')
            ->get();

        $byPackage = Customer::select('packages.name as package', DB::raw('count(customers.id) as total'))
            ->join('packages', 'customers.package_id', '=', 'packages.id')
            ->whereNull('customers.reseller_id')
            ->groupBy('packages.id', 'packages.name')
            ->get();

        $byZone = Customer::select('zones.name as zone', DB::raw('count(customers.id) as total'))
            ->leftJoin('zones', 'customers.zone_id', '=', 'zones.id')
            ->whereNull('customers.reseller_id')
            ->groupBy('zones.id', 'zones.name')
            ->get();

        return view('reports.customers', compact('byStatus', 'byPackage', 'byZone'));
    }

    /**
     * Rekap pelanggan FREE (paket gratis, harga 0) milik ISP/admin (reseller_id NULL).
     */
    /**
     * Laporan Pelanggan Baru: pelanggan yang AKTIF (join_date) pada bulan terpilih,
     * GABUNGAN perusahaan A & B, lengkap dengan teknisi pemasang, redaman ONU,
     * paket, nominal bulanan & sales. Halaman, Excel & PDF memakai data yang sama
     * dari newActivationData().
     */
    public function newActivations(Request $request)
    {
        $d = $this->newActivationData($request);

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $page    = max(1, (int) $request->input('page', 1));
        $rows    = new \Illuminate\Pagination\LengthAwarePaginator(
            $d['rows']->forPage($page, $perPage)->values(),
            $d['rows']->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('reports.new-activations', $d['filters'] + ['rows' => $rows, 'stats' => $d['stats']]);
    }

    public function newActivationsExportExcel(Request $request)
    {
        $d = $this->newActivationData($request);
        $label = \Carbon\Carbon::create($d['filters']['year'], $d['filters']['month'], 1)->locale('id')->isoFormat('MMMM YYYY');
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\NewActivationsExport($d['rows'], $label, $d['stats']),
            'laporan-pelanggan-baru-' . sprintf('%04d-%02d', $d['filters']['year'], $d['filters']['month']) . '.xlsx'
        );
    }

    /**
     * Batas baris PDF. DomPDF merender tabel di memori: terukur ±240 MB untuk 500
     * baris dan >512 MB untuk 1.000 baris (PHP-FPM produksi 128 MB) → tanpa batas,
     * bulan dengan banyak pelanggan (mis. data impor) mati dgn error 500. Excel
     * tidak dibatasi (2,4 dtk / 130 MB untuk ±4.700 baris).
     */
    private const NEW_ACTIVATIONS_PDF_MAX_ROWS = 400;

    public function newActivationsExportPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $d = $this->newActivationData($request);
        if ($d['rows']->count() > self::NEW_ACTIVATIONS_PDF_MAX_ROWS) {
            return back()->with('error', 'Data terlalu banyak untuk PDF (' . number_format($d['rows']->count())
                . ' pelanggan, maks ' . self::NEW_ACTIVATIONS_PDF_MAX_ROWS . '). Gunakan Export Excel, atau persempit filter (Perusahaan/Jenis/Cari).');
        }
        $d['filters']['periodLabel'] = \Carbon\Carbon::create($d['filters']['year'], $d['filters']['month'], 1)->locale('id')->isoFormat('MMMM YYYY');
        $pdf = Pdf::loadView('reports.new-activations-pdf', $d['filters'] + ['rows' => $d['rows'], 'stats' => $d['stats']])
            ->setPaper('a4', 'landscape');
        return $pdf->download('laporan-pelanggan-baru-' . sprintf('%04d-%02d', $d['filters']['year'], $d['filters']['month']) . '.pdf');
    }

    /**
     * Data Laporan Pelanggan Baru (semua baris, tanpa paginasi) dari DB A & B.
     *
     * - Pelanggan: customers per koneksi (tabel terpisah per perusahaan), join_date
     *   di bulan terpilih. Tiap baris diberi `company` (1=A, 2=B).
     * - Teknisi: tiket pemasangan → pivot ticket_technicians dibaca di koneksi yang
     *   SAMA dengan pelanggan (jangan eager-load technicians() lintas koneksi).
     * - Redaman awal    : customers.rx_initial (pertama kali ONU terbaca dari OLT).
     * - Redaman teknisi : tickets.technician_rx (input teknisi/admin di tiket pemasangan).
     * - Redaman terakhir: customers.rx_last (sinkron penuh ONU harian, default 03:00).
     *   Ketiganya diisi CustomerRxSnapshotService / form tiket — laporan tak lagi
     *   membaca onu_data langsung.
     * - Nominal bulanan: paket + addon (+ PPN bila tax_enabled), tanpa diskon/admin.
     *
     * @return array{rows: \Illuminate\Support\Collection, stats: array, filters: array}
     */
    private function newActivationData(Request $request): array
    {
        $month   = max(1, min(12, (int) ($request->input('month') ?: now()->month)));
        $year    = (int) ($request->input('year') ?: now()->year);
        $scope   = in_array($request->input('scope'), ['isp', 'reseller', 'all'], true) ? $request->input('scope') : 'isp';
        $company = in_array($request->input('company'), ['a', 'b'], true) ? $request->input('company') : 'all';
        $search  = trim((string) $request->input('search', ''));
        // Kategori: free = harga paket 0 · paid = harga paket > 0 ·
        // active = status active · off = selain active (off sementara / off permanen).
        $kind    = in_array($request->input('kind'), ['free', 'paid', 'active', 'off'], true) ? $request->input('kind') : 'all';

        $ctx     = app(\App\Services\CompanyContext::class);
        $taxPct  = (float) setting('tax_percent', \App\Support\ResellerRevenue::PPN_PERCENT);
        $rows    = collect();

        foreach ($ctx->allConnections() as $conn) {
            $companyId = $conn === \App\Services\CompanyContext::CONNECTION_B
                ? \App\Services\CompanyContext::COMPANY_B : \App\Services\CompanyContext::COMPANY_A;
            if ($company === 'a' && $companyId !== \App\Services\CompanyContext::COMPANY_A) continue;
            if ($company === 'b' && $companyId !== \App\Services\CompanyContext::COMPANY_B) continue;

            try {
                $customers = Customer::on($conn)
                    ->whereYear('join_date', $year)->whereMonth('join_date', $month)
                    ->when($scope === 'isp', fn ($q) => $q->whereNull('reseller_id'))
                    ->when($scope === 'reseller', fn ($q) => $q->whereNotNull('reseller_id'))
                    ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_id', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")))
                    ->with(['package:id,name,price', 'sales:id,name'])
                    ->get();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Laporan Pelanggan Baru: koneksi ' . $conn . ' gagal: ' . $e->getMessage());
                continue; // satu DB bermasalah jangan menggagalkan seluruh laporan
            }
            if ($customers->isEmpty()) continue;

            $addonPrices = \App\Models\Addon::on($conn)->pluck('price', 'id');

            // Teknisi pemasang + redaman input teknisi — per 1000 id agar IN() tak terlalu panjang.
            $techByCustomer = [];
            $techRxByCustomer = [];
            foreach ($customers->pluck('id')->chunk(1000) as $ids) {
                $tickets = DB::connection($conn)->table('tickets')
                    ->where('type', 'pemasangan')->whereIn('customer_id', $ids->all())
                    ->orderBy('id')
                    ->get(['id', 'customer_id', 'resolved_by', 'technician_rx']);
                if ($tickets->isEmpty()) continue;
                foreach ($tickets as $t) {
                    // Tiket pemasangan terbaru yang punya nilai menang.
                    if ($t->technician_rx !== null) $techRxByCustomer[$t->customer_id] = (float) $t->technician_rx;
                }
                $pivot = DB::connection($conn)->table('ticket_technicians')
                    ->whereIn('ticket_id', $tickets->pluck('id'))->get(['ticket_id', 'user_id']);
                $userIds = $pivot->pluck('user_id')->merge($tickets->pluck('resolved_by'))->filter()->unique();
                $names   = $userIds->isEmpty() ? collect() : \App\Models\User::whereIn('id', $userIds)->pluck('name', 'id');
                $byTicket = $pivot->groupBy('ticket_id');
                foreach ($tickets as $t) {
                    $list = ($byTicket[$t->id] ?? collect())->pluck('user_id')->map(fn ($u) => $names[$u] ?? null)->filter();
                    if ($list->isEmpty() && $t->resolved_by) $list = collect([$names[$t->resolved_by] ?? null])->filter();
                    $techByCustomer[$t->customer_id] = collect($techByCustomer[$t->customer_id] ?? [])->merge($list)->unique()->values()->all();
                }
            }

            // Redaman dari onu_data yang SUDAH ADA (hasil sinkron OLT terakhir) — dipakai
            // bila snapshot pelanggan belum terisi: rx_last sebelum sinkron 03:00 pertama,
            // rx_initial sebelum sinkron/backfill pertama (pelanggan lama).
            $liveRx = [];
            $withOnu = $customers->filter(fn ($c) => ($c->rx_initial === null || $c->rx_last === null)
                && $c->olt_device_id && (string) $c->olt_port !== '' && (string) $c->olt_ont_id !== '');
            foreach ($withOnu->chunk(1000) as $part) {
                $onus = \App\Models\OnuData::whereIn('olt_device_id', $part->pluck('olt_device_id')->unique()->values())
                    ->whereIn('port', $part->pluck('olt_port')->map(fn ($v) => (string) $v)->unique()->values())
                    ->whereIn('onu_id', $part->pluck('olt_ont_id')->map(fn ($v) => (string) $v)->unique()->values())
                    ->whereNotNull('rx_power')
                    ->get(['olt_device_id', 'port', 'onu_id', 'rx_power', 'last_synced_at'])
                    ->keyBy(fn ($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);
                foreach ($part as $c) {
                    $o = $onus[$c->olt_device_id . '|' . $c->olt_port . '|' . $c->olt_ont_id] ?? null;
                    if ($o) $liveRx[$c->id] = ['rx' => (float) $o->rx_power, 'at' => $o->last_synced_at];
                }
            }

            foreach ($customers as $c) {
                $sub = (float) ($c->package?->price ?? 0);
                foreach ((array) ($c->addon_ids ?? []) as $aid) $sub += (float) ($addonPrices[$aid] ?? 0);
                $rows->push([
                    'company'     => $companyId,
                    'id'          => $c->id,
                    'name'        => $c->name,
                    'customer_id' => $c->customer_id,
                    'status'      => $c->status,
                    'reseller'    => (bool) $c->reseller_id,
                    'address'     => $c->installation_address ?: $c->address,
                    'technicians' => $techByCustomer[$c->id] ?? [],
                    'rx_initial'  => $c->rx_initial !== null ? (float) $c->rx_initial : ($liveRx[$c->id]['rx'] ?? null),
                    'rx_tech'     => $techRxByCustomer[$c->id] ?? null,
                    'rx_last'     => $c->rx_last !== null ? (float) $c->rx_last : ($liveRx[$c->id]['rx'] ?? null),
                    'rx_last_at'  => $c->rx_last_at ? \Carbon\Carbon::parse($c->rx_last_at)
                                   : (isset($liveRx[$c->id]['at']) ? \Carbon\Carbon::parse($liveRx[$c->id]['at']) : null),
                    'package'     => $c->package?->name,
                    // Free = harga PAKET 0 (atau tanpa paket); addon tidak menentukan.
                    'package_price' => (float) ($c->package?->price ?? 0),
                    'monthly'     => $c->tax_enabled ? round($sub * (1 + $taxPct / 100)) : $sub,
                    'join_date'   => $c->join_date,
                    'sales'       => $c->sales?->name ?: $c->sales_name,
                ]);
            }
        }

        $rows = match ($kind) {
            'free'   => $rows->filter(fn ($r) => $r['package_price'] <= 0),
            'paid'   => $rows->filter(fn ($r) => $r['package_price'] > 0),
            'active' => $rows->filter(fn ($r) => $r['status'] === 'active'),
            'off'    => $rows->filter(fn ($r) => $r['status'] !== 'active'),
            default  => $rows,
        };

        $rows = $rows->sortBy([
            fn ($a, $b) => ($a['join_date']?->timestamp ?? 0) <=> ($b['join_date']?->timestamp ?? 0),
            fn ($a, $b) => strcasecmp((string) $a['name'], (string) $b['name']),
        ])->values();

        $stats = [
            'total'   => $rows->count(),
            'active'  => $rows->where('status', 'active')->count(),
            'nominal' => $rows->sum('monthly'),
            'free'    => $rows->where('package_price', '<=', 0)->count(),
            'paid'    => $rows->where('package_price', '>', 0)->count(),
            'a'       => $rows->where('company', \App\Services\CompanyContext::COMPANY_A)->count(),
            'b'       => $rows->where('company', \App\Services\CompanyContext::COMPANY_B)->count(),
        ];

        return [
            'rows'    => $rows,
            'stats'   => $stats,
            'filters' => compact('month', 'year', 'scope', 'company', 'search', 'kind'),
        ];
    }

    public function freeCustomers(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $base = Customer::whereNull('customers.reseller_id')
            ->whereHas('package', fn ($q) => $q->where('price', 0));

        $stats = [
            'total'  => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
        ];

        // Breakdown per paket free
        $byPackage = (clone $base)
            ->select('packages.name as package', DB::raw('count(customers.id) as total'))
            ->join('packages', 'customers.package_id', '=', 'packages.id')
            ->groupBy('packages.id', 'packages.name')
            ->orderByDesc('total')
            ->get();

        // Daftar detail (terfilter search)
        $list = (clone $base)->with(['package:id,name,price', 'zone:id,name']);
        if ($search) {
            $list->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }
        $customers = $list->orderBy('name')->paginate(25)->withQueryString();

        return view('reports.free-customers', compact('stats', 'byPackage', 'customers', 'search'));
    }

    /**
     * Laporan Sales: rekap per sales — total pelanggan & berapa yang sudah aktif.
     * Sales bisa user terdaftar (customers.sales_id) atau nama manual (customers.sales_name).
     * CROSS-DB SAFE: tidak join ke tabel users (users di-pin ke mysql, customer bisa di mysql_b).
     */
    public function sales(Request $request)
    {
        $year   = (int) ($request->input('year') ?: now()->year);
        $search = trim((string) $request->input('search', ''));

        // Pelanggan ISP yang BERGABUNG di tahun terpilih & punya sales.
        $base = fn () => Customer::whereNull('reseller_id')
            ->whereYear('join_date', $year)
            ->where(fn ($q) => $q->whereNotNull('sales_id')
                ->orWhere(fn ($w) => $w->whereNotNull('sales_name')->where('sales_name', '!=', '')));

        // "aktif" = status active; sisanya (off_sementara/inactive) = OFF.
        $byId = (clone $base())->whereNotNull('sales_id')
            ->selectRaw("sales_id, count(*) as total, sum(status = 'active') as aktif")
            ->groupBy('sales_id')->get();
        $userNames = \App\Models\User::whereIn('id', $byId->pluck('sales_id')->all())->pluck('name', 'id');

        $byManual = (clone $base())->whereNull('sales_id')
            ->whereNotNull('sales_name')->where('sales_name', '!=', '')
            ->selectRaw("sales_name, count(*) as total, sum(status = 'active') as aktif")
            ->groupBy('sales_name')->get();

        $recap = [];
        foreach ($byId as $r) {
            $name = $userNames[$r->sales_id] ?? ('User #' . $r->sales_id);
            $recap[mb_strtolower($name)] = ['name' => $name, 'total' => (int) $r->total, 'aktif' => (int) $r->aktif];
        }
        foreach ($byManual as $r) {
            $k = mb_strtolower($r->sales_name);
            if (isset($recap[$k])) {
                $recap[$k]['total'] += (int) $r->total;
                $recap[$k]['aktif'] += (int) $r->aktif;
            } else {
                $recap[$k] = ['name' => $r->sales_name, 'total' => (int) $r->total, 'aktif' => (int) $r->aktif];
            }
        }

        $recap = collect($recap)
            ->when($search !== '', fn ($c) => $c->filter(fn ($x) => str_contains(mb_strtolower($x['name']), mb_strtolower($search))))
            ->map(fn ($x) => array_merge($x, ['off' => $x['total'] - $x['aktif']]))
            ->sortByDesc('total')->values();

        $stats = [
            'sales_count' => $recap->count(),
            'total'       => $recap->sum('total'),
            'aktif'       => $recap->sum('aktif'),
            'off'         => $recap->sum('off'),
        ];

        // Pagination manual (default 10) karena rekap dihitung di PHP.
        $page  = max(1, (int) $request->input('page', 1));
        $paged = new \Illuminate\Pagination\LengthAwarePaginator(
            $recap->forPage($page, 10)->values(),
            $recap->count(), 10, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $years = range(now()->year, now()->year - 6);

        return view('reports.sales', compact('paged', 'stats', 'search', 'year', 'years'));
    }

    /**
     * Detail 1 sales: rekap per BULAN (Jan–Des) tahun terpilih — jumlah pelanggan
     * aktif & off yang bergabung tiap bulan, plus daftar pelanggannya.
     */
    public function salesDetail(Request $request)
    {
        $name = trim((string) $request->input('name', ''));
        abort_if($name === '', 404, 'Nama sales wajib.');
        $year = (int) ($request->input('year') ?: now()->year);

        // Cocokkan sales: nama manual (sales_name) ATAU user (sales_id) dgn nama sama.
        $userIds = \App\Models\User::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->pluck('id')->all();
        $base = fn () => Customer::whereNull('reseller_id')
            ->whereYear('join_date', $year)
            ->where(function ($q) use ($name, $userIds) {
                $q->whereRaw('LOWER(sales_name) = ?', [mb_strtolower($name)]);
                if ($userIds) $q->orWhereIn('sales_id', $userIds);
            });

        // Rekap per bulan (1 query grouped).
        $rows = (clone $base())
            ->selectRaw("MONTH(join_date) as m, count(*) as total, sum(status = 'active') as aktif")
            ->groupBy('m')->get()->keyBy('m');
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $total = (int) ($rows[$m]->total ?? 0);
            $aktif = (int) ($rows[$m]->aktif ?? 0);
            $months[$m] = ['total' => $total, 'aktif' => $aktif, 'off' => $total - $aktif];
        }
        $totals = [
            'total' => array_sum(array_column($months, 'total')),
            'aktif' => array_sum(array_column($months, 'aktif')),
            'off'   => array_sum(array_column($months, 'off')),
        ];

        $customers = (clone $base())->with(['package:id,name', 'zone:id,name'])
            ->orderBy('join_date')->paginate(20)->withQueryString();

        $years = range(now()->year, now()->year - 6);

        return view('reports.sales-detail', compact('name', 'year', 'years', 'months', 'totals', 'customers'));
    }

    public function invoices(Request $request)
    {
        $range  = $request->range ?? '';
        $status = $request->status ?? '';
        $zoneId = $request->zone_id ?? '';
        $sz     = safe_zone_ids();

        // Tentukan rentang tanggal berdasarkan range atau month/year
        if ($range === '3months') {
            $dateFrom = now()->subMonths(2)->startOfMonth();
            $dateTo   = now()->endOfMonth();
            $year = null; $month = null;
            $periodLabel = '3 Bulan Terakhir';
        } elseif ($range === '6months') {
            $dateFrom = now()->subMonths(5)->startOfMonth();
            $dateTo   = now()->endOfMonth();
            $year = null; $month = null;
            $periodLabel = '6 Bulan Terakhir';
        } elseif ($range === '1year') {
            $dateFrom = now()->subMonths(11)->startOfMonth();
            $dateTo   = now()->endOfMonth();
            $year = null; $month = null;
            $periodLabel = '1 Tahun Terakhir';
        } else {
            // Default: bulan ini atau pilihan manual
            // Gunakan ?: bukan ?? agar string kosong ('') juga fallback ke nilai default
            $year  = $request->year  ?: now()->year;
            $month = $request->month ?: now()->month;
            $dateFrom = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
            $dateTo   = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();
            $range = 'month';
            $periodLabel = \Carbon\Carbon::create($year, $month)->isoFormat('MMMM YYYY');
        }

        // Simpan nilai month/year yang benar-benar dikirim user (bukan fallback)
        // Digunakan di blade agar "Bulan Ini" dan pilih bulan manual tidak bentrok selected
        $inputMonth = $request->month ?: null;
        $inputYear  = $request->year  ?: null;

        // Filter dasar: periode + exclude temporarily_off + zona (semua query pakai ini)
        $applyPeriod = function ($q) use ($dateFrom, $dateTo, $zoneId, $sz) {
            $q->whereBetween('period_start', [$dateFrom, $dateTo])
              ->where('invoices.status', '!=', 'temporarily_off')
              ->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
                  ->when($zoneId, fn($q) => $q->where('zone_id', $zoneId))
                  ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)));
            return $q;
        };

        $base = fn() => $applyPeriod(Invoice::query());

        $summary = [
            'total'         => ($base)()->count(),
            'paid'          => ($base)()->where('invoices.status', 'paid')->count(),
            'unpaid'        => ($base)()->whereIn('invoices.status', ['unpaid', 'overdue'])->count(),
            'total_amount'  => ($base)()->sum('total_amount'),
            'paid_amount'   => ($base)()->where('invoices.status', 'paid')->sum('total_amount'),
            'unpaid_amount' => ($base)()->whereIn('invoices.status', ['unpaid', 'overdue'])->sum('total_amount'),
        ];

        $zones = \App\Models\Zone::safeMode()->orderBy('name')->get();

        $chartStatus = [
            'paid'   => ($base)()->where('invoices.status', 'paid')->count(),
            'unpaid' => ($base)()->whereIn('invoices.status', ['unpaid', 'overdue'])->count(),
        ];

        // Chart per zona — gunakan JOIN langsung, zone filter via WHERE jika set
        $chartByZoneQ = Invoice::query()
            ->join('customers', 'invoices.customer_id', '=', 'customers.id')
            ->join('zones', 'customers.zone_id', '=', 'zones.id')
            ->whereBetween('invoices.period_start', [$dateFrom, $dateTo])
            ->where('invoices.status', '!=', 'temporarily_off')
            ->whereNull('customers.reseller_id')
            ->when($zoneId, fn($q) => $q->where('customers.zone_id', $zoneId))
            ->when($sz !== null, fn($q) => $q->whereIn('customers.zone_id', $sz));
        $chartByZone = $chartByZoneQ
            ->select('zones.name as zone', DB::raw('count(invoices.id) as total'), DB::raw('sum(invoices.total_amount) as amount'))
            ->groupBy('zones.id', 'zones.name')
            ->orderBy('zones.name')
            ->get();

        // Tabel rincian invoice dengan pagination — semua filter dari $applyPeriod + status
        $invoiceQ = $applyPeriod(Invoice::with(['customer.zone', 'customer.package']))
            ->orderBy('period_start', 'desc');
        if ($status === 'paid') {
            $invoiceQ->where('invoices.status', 'paid');
        } elseif ($status === 'unpaid') {
            $invoiceQ->whereIn('invoices.status', ['unpaid', 'overdue']);
        }
        $invoices = $invoiceQ->paginate(10)->withQueryString();

        return view('reports.invoices', compact(
            'summary', 'year', 'month', 'status', 'zoneId',
            'zones', 'chartStatus', 'chartByZone', 'range', 'periodLabel', 'invoices',
            'inputMonth', 'inputYear'
        ));
    }

    public function newCustomers(Request $request)
    {
        $year  = $request->year  ?? now()->year;
        $month = $request->month ?? '';

        $sz = safe_zone_ids();
        $q = Invoice::with(['customer.zone', 'customer.package'])
            ->where('is_new_customer', true)
            ->whereYear('period_start', $year)
            ->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
                ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)));

        if ($month !== '') {
            $q->whereMonth('period_start', $month);
        }

        $invoices = (clone $q)->latest('period_start')->paginate(50)->withQueryString();

        $summary = [
            'total'        => (clone $q)->count(),
            'paid'         => (clone $q)->where('status', 'paid')->count(),
            'unpaid'       => (clone $q)->whereIn('status', ['unpaid', 'overdue'])->count(),
            'total_amount' => (clone $q)->sum('total_amount'),
            'paid_amount'  => (clone $q)->where('status', 'paid')->sum('total_amount'),
        ];

        return view('reports.new-customers', compact('invoices', 'summary', 'year', 'month'));
    }

    public function newCustomersExportCsv(Request $request)
    {
        $year  = $request->year  ?? now()->year;
        $month = $request->month ?? '';

        $q = Invoice::with(['customer.zone', 'customer.package'])
            ->where('is_new_customer', true)
            ->whereYear('period_start', $year)
            ->whereHas('customer', fn($c) => $c->whereNull('reseller_id'));

        if ($month !== '') {
            $q->whereMonth('period_start', $month);
        }

        $invoices = $q->latest('period_start')->get();

        $periodLabel = $month !== ''
            ? \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY')
            : $year;

        $csv  = "\xEF\xBB\xBF";
        $csv .= "No. Invoice,Pelanggan,ID Pelanggan,Paket,Zona,Periode Mulai,Periode Akhir,Nominal,Status\n";

        $statusMap = ['paid' => 'Lunas', 'unpaid' => 'Belum Bayar', 'overdue' => 'Jatuh Tempo', 'cancelled' => 'Dibatalkan', 'partial' => 'Sebagian'];

        foreach ($invoices as $inv) {
            $csv .= implode(',', [
                "\"{$inv->invoice_number}\"",
                '"' . addslashes($inv->customer->name ?? '-') . '"',
                '"' . ($inv->customer->customer_id ?? '-') . '"',
                '"' . addslashes($inv->customer->package->name ?? '-') . '"',
                '"' . addslashes($inv->customer->zone->name ?? '-') . '"',
                $inv->period_start?->format('d/m/Y') ?? '-',
                $inv->period_end?->format('d/m/Y') ?? '-',
                $inv->total_amount,
                '"' . ($statusMap[$inv->status] ?? $inv->status) . '"',
            ]) . "\n";
        }

        $filename = 'invoice-pelanggan-baru-' . ($month !== '' ? \Carbon\Carbon::create($year, $month, 1)->format('Y-m') : $year) . '.csv';

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    public function newCustomersExportPdf(Request $request)
    {
        $year  = $request->year  ?? now()->year;
        $month = $request->month ?? '';

        $q = Invoice::with(['customer.zone', 'customer.package'])
            ->where('is_new_customer', true)
            ->whereYear('period_start', $year)
            ->whereHas('customer', fn($c) => $c->whereNull('reseller_id'));

        if ($month !== '') {
            $q->whereMonth('period_start', $month);
        }

        $invoices = $q->latest('period_start')->get();

        $periodLabel = $month !== ''
            ? \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY')
            : 'Tahun ' . $year;

        $summary = [
            'total'        => $invoices->count(),
            'paid'         => $invoices->where('status', 'paid')->count(),
            'unpaid'       => $invoices->whereIn('status', ['unpaid', 'overdue'])->count(),
            'total_amount' => $invoices->sum('total_amount'),
            'paid_amount'  => $invoices->where('status', 'paid')->sum('total_amount'),
        ];

        $html = view('reports.new-customers-pdf', compact('invoices', 'summary', 'periodLabel'))->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Disposition', 'inline; filename="invoice-pelanggan-baru.pdf"');
    }

    public function export(Request $request)
    {
        $from = $request->from ?? now()->startOfMonth()->toDateString();
        $to   = $request->to   ?? now()->endOfMonth()->toDateString();

        // Bangun data bulanan per metode
        $monthlyData = $this->buildMonthlyExportData($from, $to);

        // BOM agar Excel buka UTF-8 dengan benar
        $csv = "\xEF\xBB\xBF";
        $csv .= "Bulan,Cash,Transfer,Doku,Total\n";

        foreach ($monthlyData as $row) {
            $csv .= "\"{$row['label']}\",{$row['cash']},{$row['transfer']},{$row['doku']},{$row['total']}\n";
        }

        // Baris total
        $sumCash     = array_sum(array_column($monthlyData, 'cash'));
        $sumTransfer = array_sum(array_column($monthlyData, 'transfer'));
        $sumDoku     = array_sum(array_column($monthlyData, 'doku'));
        $sumTotal    = $sumCash + $sumTransfer + $sumDoku;
        $csv .= "\"TOTAL\",{$sumCash},{$sumTransfer},{$sumDoku},{$sumTotal}\n";

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="laporan-pendapatan-' . $from . '-sd-' . $to . '.csv"');
    }

    public function exportPdf(Request $request)
    {
        $from = $request->from ?? now()->startOfMonth()->toDateString();
        $to   = $request->to   ?? now()->endOfMonth()->toDateString();

        $monthlyData = $this->buildMonthlyExportData($from, $to);

        $sumCash     = array_sum(array_column($monthlyData, 'cash'));
        $sumTransfer = array_sum(array_column($monthlyData, 'transfer'));
        $sumDoku     = array_sum(array_column($monthlyData, 'doku'));
        $sumTotal    = $sumCash + $sumTransfer + $sumDoku;

        $html = view('reports.export-pdf', compact(
            'monthlyData', 'sumCash', 'sumTransfer', 'sumDoku', 'sumTotal', 'from', 'to'
        ))->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Disposition', 'inline; filename="laporan-pendapatan-' . $from . '-sd-' . $to . '.pdf"');
    }

    private function buildMonthlyExportData(string $from, string $to): array
    {
        $fromDt = \Carbon\Carbon::parse($from);
        $toDt   = \Carbon\Carbon::parse($to);

        $raw = Payment::selectRaw('YEAR(paid_at) as yr, MONTH(paid_at) as mo, method, SUM(amount) as total')
            ->whereBetween('paid_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->whereHas('customer', fn($c) => $c->whereNull('reseller_id'))
            ->groupBy('yr', 'mo', 'method')
            ->orderBy('yr')->orderBy('mo')
            ->get();

        $pivot = [];
        foreach ($raw as $row) {
            $pivot[$row->yr][$row->mo][$row->method ?? 'cash'] = (float) $row->total;
        }

        $result = [];
        $cursor = $fromDt->copy()->startOfMonth();
        while ($cursor->lte($toDt)) {
            $yr = $cursor->year;
            $mo = $cursor->month;
            $cash     = $pivot[$yr][$mo]['cash']     ?? 0;
            $transfer = $pivot[$yr][$mo]['transfer'] ?? 0;
            $doku     = $pivot[$yr][$mo]['doku']     ?? 0;
            $result[] = [
                'label'    => $cursor->locale('id')->isoFormat('MMMM YYYY'),
                'cash'     => $cash,
                'transfer' => $transfer,
                'doku'     => $doku,
                'total'    => $cash + $transfer + $doku,
            ];
            $cursor->addMonth();
        }

        return $result;
    }

    // ── Laporan Gangguan ───────────────────────────────────────────────────
    //
    // Agregasi tiket gangguan (type != pemasangan) per jenis gangguan, zona,
    // status, prioritas, teknisi, dan tren harian. Mendukung filter periode,
    // zona, jenis gangguan, status, dan teknisi.
    public function complaints(Request $request)
    {
        $data = $this->buildComplaintReport($request);

        return view('reports.complaints', $data);
    }

    public function complaintsExportPdf(Request $request)
    {
        $data = $this->buildComplaintReport($request);
        $data['generatedAt'] = now();

        $pdf = Pdf::loadView('reports.complaints-pdf', $data)->setPaper('a4', 'landscape');
        return $pdf->download('laporan-gangguan-' . $data['dateFrom'] . '-sampai-' . $data['dateTo'] . '.pdf');
    }

    private function buildComplaintReport(Request $request): array
    {
        // Default periode = bulan berjalan
        $dateFrom = $request->input('date_from') ?: now()->startOfMonth()->toDateString();
        $dateTo   = $request->input('date_to')   ?: now()->endOfMonth()->toDateString();
        $zoneId   = $request->input('zone_id');
        $cTypeId  = $request->input('complaint_type_id');
        $status   = $request->input('status');
        $techId   = $request->input('technician_id');
        $sz       = safe_zone_ids();

        // Base query: tiket gangguan (type != pemasangan) yang dibuat dalam periode.
        // Pakai prefix `tickets.` untuk antisipasi join (zones/users) yang punya created_at.
        $base = Ticket::query()
            ->where(function ($q) {
                $q->whereNull('tickets.type')->orWhere('tickets.type', '!=', 'pemasangan');
            })
            ->whereDate('tickets.created_at', '>=', $dateFrom)
            ->whereDate('tickets.created_at', '<=', $dateTo);

        if ($zoneId)  $base->whereHas('customer', fn($q) => $q->where('zone_id', $zoneId));
        if ($sz !== null) $base->whereHas('customer', fn($q) => $q->whereIn('zone_id', $sz));
        if ($cTypeId) $base->where('complaint_type_id', $cTypeId);
        if ($status)  $base->where('status', $status);
        if ($techId)  $base->whereHas('technicians', fn($t) => $t->where('users.id', $techId));

        // Statistik utama
        $totalTickets    = (clone $base)->count();
        $openTickets     = (clone $base)->whereNotIn('tickets.status', ['resolved', 'closed'])->count();
        $resolvedTickets = (clone $base)->whereIn('tickets.status', ['resolved', 'closed'])->count();
        // Rata-rata waktu penyelesaian (jam) — hanya tiket yang sudah closed
        $avgResolutionHours = (clone $base)
            ->whereNotNull('tickets.closed_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.closed_at)) as avg_minutes')
            ->value('avg_minutes');
        $avgResolutionHours = $avgResolutionHours ? round($avgResolutionHours / 60, 1) : 0;

        // Breakdown per jenis gangguan
        $byComplaintType = (clone $base)
            ->select('tickets.complaint_type_id', DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN tickets.status IN ('resolved','closed') THEN 1 ELSE 0 END) as resolved"),
                DB::raw("SUM(CASE WHEN tickets.status NOT IN ('resolved','closed') THEN 1 ELSE 0 END) as open"),
                DB::raw('AVG(CASE WHEN tickets.closed_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.closed_at) END) as avg_minutes'))
            ->groupBy('tickets.complaint_type_id')
            ->orderByDesc('total')
            ->with('complaintType:id,name,color')
            ->get()
            ->map(fn($r) => [
                'name'      => $r->complaintType?->name ?? 'Tanpa Jenis',
                'color'     => $r->complaintType?->color ?? '#6b7280',
                'total'     => (int) $r->total,
                'resolved'  => (int) $r->resolved,
                'open'      => (int) $r->open,
                'avg_hours' => $r->avg_minutes ? round($r->avg_minutes / 60, 1) : null,
            ]);

        // Breakdown per zona (via customer)
        $byZone = (clone $base)
            ->join('customers', 'tickets.customer_id', '=', 'customers.id')
            ->join('zones', 'customers.zone_id', '=', 'zones.id')
            ->select('zones.id', 'zones.name',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN tickets.status IN ('resolved','closed') THEN 1 ELSE 0 END) as resolved"),
                DB::raw("SUM(CASE WHEN tickets.status NOT IN ('resolved','closed') THEN 1 ELSE 0 END) as open"))
            ->groupBy('zones.id', 'zones.name')
            ->orderByDesc('total')
            ->get();

        // Breakdown per status
        $byStatus = (clone $base)
            ->select('tickets.status', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.status')
            ->orderByDesc('total')
            ->get();

        // Breakdown per prioritas
        $byPriority = (clone $base)
            ->select('tickets.priority', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.priority')
            ->orderByDesc('total')
            ->get();

        // Top 10 teknisi (berdasarkan jumlah tiket yang ditangani)
        $byTechnician = (clone $base)
            ->join('ticket_technicians', 'tickets.id', '=', 'ticket_technicians.ticket_id')
            ->join('users', 'ticket_technicians.user_id', '=', 'users.id')
            ->select('users.id', 'users.name',
                DB::raw('COUNT(DISTINCT tickets.id) as total'),
                DB::raw("SUM(CASE WHEN tickets.status IN ('resolved','closed') THEN 1 ELSE 0 END) as resolved"))
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // Tren harian — agregasi dari DB
        $dailyMap = (clone $base)
            ->select(DB::raw('DATE(tickets.created_at) as date'), DB::raw('COUNT(*) as total'))
            ->groupBy(DB::raw('DATE(tickets.created_at)'))
            ->pluck('total', 'date');

        // Isi tanggal kosong dengan 0 agar grafik kontinyu (tidak ada gap garis).
        // Batasi maksimal 90 hari biar grafik tetap terbaca; kalau periode > 90 hari
        // tampilkan hanya tanggal yang ada tiket.
        $start  = \Carbon\Carbon::parse($dateFrom);
        $end    = \Carbon\Carbon::parse($dateTo);
        $byDay  = collect();
        $diffDays = $start->diffInDays($end);
        if ($diffDays <= 90) {
            $cursor = $start->copy();
            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $byDay->push([
                    'date'  => $key,
                    'label' => $cursor->locale('id')->isoFormat('D MMM'),
                    'total' => (int) ($dailyMap[$key] ?? 0),
                ]);
                $cursor->addDay();
            }
        } else {
            foreach ($dailyMap as $date => $total) {
                $byDay->push([
                    'date'  => $date,
                    'label' => \Carbon\Carbon::parse($date)->locale('id')->isoFormat('D MMM YY'),
                    'total' => (int) $total,
                ]);
            }
            $byDay = $byDay->sortBy('date')->values();
        }

        // Untuk dropdown filter
        $zones          = Zone::safeMode()->orderBy('name')->get(['id', 'name']);
        $complaintTypes = ComplaintType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']);
        $technicians    = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return compact(
            'dateFrom', 'dateTo', 'zoneId', 'cTypeId', 'status', 'techId',
            'totalTickets', 'openTickets', 'resolvedTickets', 'avgResolutionHours',
            'byComplaintType', 'byZone', 'byStatus', 'byPriority', 'byTechnician', 'byDay',
            'zones', 'complaintTypes', 'technicians'
        );
    }
}
