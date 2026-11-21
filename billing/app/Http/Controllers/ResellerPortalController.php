<?php
namespace App\Http\Controllers;

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Imports\CustomerImport;
use App\Imports\ParseOnlyImport;
use App\Models\ResellerImportRequest;
use App\Models\CommissionDeduction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MikrotikDevice;
use App\Models\Reseller;
use App\Models\ResellerWithdrawal;
use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Services\AppNotificationService;
use App\Services\MikrotikService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ResellerPortalController extends Controller
{
    use CompressesImageUpload;

    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    /**
     * Batasi query invoice lunas hanya yang dibayar saat reseller berada di mode Bagi Hasil.
     * Invoice yang lunas selama mode "Setoran ke ISP" tidak menambah saldo komisi
     * (uangnya sudah dipegang mitra; kewajibannya dihitung di halaman Setoran).
     * No-op untuk reseller yang tidak pernah berpindah mode.
     */
    private function bagiHasilOnly($invoiceQuery, Reseller $r)
    {
        return \App\Support\ResellerSetoran::scopePaidInMode($invoiceQuery, $r, Reseller::MODE_BAGI_HASIL);
    }

    /**
     * Daftar paket yang di-assign ke reseller (hanya paket aktif).
     * Dipakai oleh form tambah/edit pelanggan & prospek di portal reseller
     * agar reseller hanya bisa pilih paket yang admin sudah berikan akses.
     */
    private function resellerPackages(Reseller $r, string $orderBy = 'price'): \Illuminate\Database\Eloquent\Collection
    {
        // Gabungan 2 sumber paket yang bisa dipilih reseller:
        //  1. Paket admin yang ditandai is_official = true (auto-share ke semua reseller)
        //  2. Paket milik reseller sendiri (packages.reseller_id = $r->id)
        // Exclude paket yang di-hidden admin (tidak bisa dipilih untuk pelanggan baru / edit).
        $officialGlobal = \App\Models\Package::whereNull('reseller_id')
            ->where('is_official', true)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->get();

        $own = \App\Models\Package::where('reseller_id', $r->id)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->get();

        return $officialGlobal->merge($own)->unique('id')->sortBy($orderBy)->values();
    }

    /**
     * ID paket yang boleh dipakai reseller — untuk validasi form.
     * Mencakup paket admin yang is_official + paket milik reseller sendiri (yang tidak hidden).
     */
    private function resellerPackageIds(Reseller $r): array
    {
        $officialIds = \App\Models\Package::whereNull('reseller_id')
            ->where('is_official', true)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->pluck('id')->all();

        $ownIds = \App\Models\Package::where('reseller_id', $r->id)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->pluck('id')->all();

        return array_values(array_unique(array_merge($officialIds, $ownIds)));
    }

    public function dashboard()
    {
        $r  = $this->reseller();
        $bc = fn() => Customer::where('reseller_id', $r->id);
        $bi = fn() => Invoice::whereHas('customer', fn($c) => $c->where('reseller_id', $r->id));

        $mo = now()->month;
        $yr = now()->year;

        $stats = [
            // Pelanggan
            'total_customers'     => ($bc)()->count(),
            'active_customers'    => ($bc)()->where('status', 'active')->count(),
            'off_sementara'       => ($bc)()->where('status', 'off_sementara')->count(),
            'disconnected'        => ($bc)()->where('status', 'inactive')->count(),
            'suspended'           => ($bc)()->where('service_status', 'isolir')->count(),
            'new_customers_month' => ($bc)()->whereMonth('join_date', $mo)->whereYear('join_date', $yr)->count(),
            'off_customers_month' => ($bc)()->whereIn('status', ['inactive', 'off_sementara'])
                                        ->whereMonth('updated_at', $mo)->whereYear('updated_at', $yr)->count(),

            // Invoice bulan ini (period_start)
            'invoice_total'         => ($bi)()->whereMonth('period_start', $mo)->whereYear('period_start', $yr)->count(),
            'invoice_total_amount'  => (float)($bi)()->whereMonth('period_start', $mo)->whereYear('period_start', $yr)->sum('total_amount'),
            'invoice_paid_total'    => ($bi)()->where('status', 'paid')->whereMonth('period_start', $mo)->whereYear('period_start', $yr)->count(),
            'invoice_paid_amount'   => (float)($bi)()->where('status', 'paid')->whereMonth('period_start', $mo)->whereYear('period_start', $yr)->sum('total_amount'),
            'invoice_unpaid_total'  => ($bi)()->whereIn('status', ['unpaid', 'overdue', 'partial'])->whereMonth('period_start', $mo)->whereYear('period_start', $yr)->count(),
            'invoice_unpaid_amount' => (float)(($bi)()->whereIn('status', ['unpaid', 'overdue', 'partial'])
                                        ->whereMonth('period_start', $mo)->whereYear('period_start', $yr)
                                        ->selectRaw('SUM(total_amount - paid_amount) as total')->value('total') ?? 0),
            'invoices_overdue'      => ($bi)()->whereIn('status', ['unpaid', 'overdue', 'partial'])
                                        ->where('due_date', '<', today())->whereNull('pending_due_date')
                                        ->whereMonth('period_start', $mo)->whereYear('period_start', $yr)->count(),

            // Revenue
            'revenue_month' => (float)($bi)()->where('status', 'paid')->whereMonth('paid_at', $mo)->whereYear('paid_at', $yr)->sum('total_amount'),
            'revenue_total' => (float)($bi)()->where('status', 'paid')->sum('total_amount'),
        ];

        $months = collect(range(11, 0))->map(fn($i) => now()->startOfMonth()->subMonths($i));

        $customerGrowthLabels = $months->map(fn($m) => $m->locale('id')->isoFormat('MMM YY'))->toArray();
        $customerGrowthData   = $months->map(fn($m) =>
            ($bc)()->whereYear('join_date', $m->year)->whereMonth('join_date', $m->month)->count()
        )->toArray();

        $revenueLabels = $customerGrowthLabels;
        $revenueData   = $months->map(fn($m) =>
            (float)($bi)()->where('status', 'paid')->whereYear('paid_at', $m->year)->whereMonth('paid_at', $m->month)->sum('total_amount')
        )->toArray();

        $withdrawalData = $months->map(fn($m) =>
            (float) ResellerWithdrawal::where('reseller_id', $r->id)
                ->where('status', 'completed')
                ->whereYear('approved_at', $m->year)
                ->whereMonth('approved_at', $m->month)
                ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(net_amount, amount)'))
        )->toArray();

        // ── Saldo harian bulan ini (net setelah semua beban) ───────────────────
        $r->loadMissing('deductions');
        $appliedDeds = \App\Models\CommissionDeduction::active()
            ->orderBy('sort_order')->orderBy('id')->get()
            ->whereIn('id', $r->deductions->pluck('id')->all())
            ->values();

        $startMonth  = now()->startOfMonth();
        $daysInMonth = now()->daysInMonth;

        // Saldo awal bulan = net komisi all-time s/d akhir bulan lalu − pencairan all-time s/d akhir bulan lalu
        $baseRevenue = (float) $this->bagiHasilOnly(\App\Models\Invoice::whereHas('customer', fn($c) => $c->where('reseller_id', $r->id))
            ->where('status', 'paid')
            ->where('paid_at', '<', $startMonth), $r)
            ->sum(\Illuminate\Support\Facades\DB::raw('total_amount - COALESCE(admin_fee, 0)'));

        $baseNet = \App\Support\ResellerRevenue::net($baseRevenue, $appliedDeds);

        $baseWithdrawn = (float) ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')
            ->where('approved_at', '<', $startMonth)
            ->sum('amount');

        $baseSaldo = max(0, $baseNet - $baseWithdrawn);

        // Net & pencairan per hari bulan ini
        $dailyRevenues = $this->bagiHasilOnly(\App\Models\Invoice::whereHas('customer', fn($c) => $c->where('reseller_id', $r->id))
            ->where('status', 'paid')
            ->whereYear('paid_at', $yr)->whereMonth('paid_at', $mo), $r)
            ->selectRaw('DAY(paid_at) as d, SUM(total_amount - COALESCE(admin_fee, 0)) as total')
            ->groupBy('d')->pluck('total', 'd');

        $dailyWithdrawals = ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')
            ->whereYear('approved_at', $yr)->whereMonth('approved_at', $mo)
            ->selectRaw('DAY(approved_at) as d, SUM(amount) as total')
            ->groupBy('d')->pluck('total', 'd');

        $saldoLabels    = [];
        $saldoChartData = [];
        $cumSaldo       = $baseSaldo;
        $lastDay        = min($daysInMonth, now()->day);

        for ($d = 1; $d <= $lastDay; $d++) {
            $dayRevenue = (float)($dailyRevenues[$d] ?? 0);
            $cumSaldo  += \App\Support\ResellerRevenue::net($dayRevenue, $appliedDeds);
            $cumSaldo  -= (float)($dailyWithdrawals[$d] ?? 0);
            $cumSaldo   = max(0, $cumSaldo);
            $saldoLabels[]    = $d . ' ' . now()->locale('id')->isoFormat('MMM');
            $saldoChartData[] = round($cumSaldo);
        }

        // ── Mode Setoran: kartu "Setoran Bulan Ini" menggantikan "Saldo Bulan Ini" ──
        $setoranCard = null;
        if ($r->isSetoran()) {
            $cur = \App\Support\ResellerSetoran::periodSummary($r, now()->format('Y-m'));
            $setoranCard = [
                'obligation'        => (int) $cur['obligation']['amount'],
                'approved'          => (int) $cur['approved'],
                'pending'           => (int) $cur['pending'],
                'outstanding'       => (int) $cur['outstanding'],
                'due_date'          => $cur['due_date'],
                'status'            => $cur['status'],
                'outstanding_total' => \App\Support\ResellerSetoran::outstandingTotal($r),
            ];
        }

        $suspendedList = Customer::where('reseller_id', $r->id)->with(['zone', 'package'])
            ->where('service_status', 'isolir')->orderBy('updated_at', 'desc')->limit(50)->get();

        $newCustomersList = Customer::where('reseller_id', $r->id)->with(['zone', 'package'])
            ->whereMonth('join_date', $mo)->whereYear('join_date', $yr)
            ->orderBy('join_date', 'desc')->limit(50)->get();

        $offCustomersList = Customer::where('reseller_id', $r->id)->with(['zone', 'package'])
            ->whereIn('status', ['inactive', 'off_sementara'])
            ->whereMonth('updated_at', $mo)->whereYear('updated_at', $yr)
            ->orderBy('updated_at', 'desc')->limit(50)->get();

        return view('reseller_portal.dashboard', compact(
            'r', 'stats',
            'customerGrowthLabels', 'customerGrowthData',
            'revenueLabels', 'revenueData',
            'withdrawalData',
            'saldoLabels', 'saldoChartData', 'setoranCard',
            'suspendedList', 'newCustomersList', 'offCustomersList'
        ));
    }

    public function customers(Request $request)
    {
        $r = $this->reseller();
        $q = Customer::with('package')->where('reseller_id', $r->id)->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }
        if ($status = $request->input('status')) {
            if ($status === 'isolir') {
                $q->where('service_status', 'isolir');
            } elseif ($status === 'off') {
                // Grup "Pelanggan Off" (Off Sementara + Off Permanen) — widget dashboard
                $q->whereIn('status', ['inactive', 'off_sementara']);
            } else {
                $q->where('status', $status);
            }
        }
        // Filter "data belum lengkap" — dropdown pilih field tertentu / 'any'
        if ($request->filled('incomplete')) $q->incomplete($request->input('incomplete'));
        $this->applyCustomerMonthFilters($q, $request);

        // Filter Zona
        if ($zoneId = $request->input('zone_id')) {
            $q->where('zone_id', (int) $zoneId);
        }
        // Filter Paket — bisa paket reseller atau paket official yg dipakai
        if ($packageId = $request->input('package_id')) {
            $q->where('package_id', (int) $packageId);
        }

        // Per-page configurable (default 15, opsi: 15, 30, 50, 100)
        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, [15, 30, 50, 100], true)) $perPage = 15;

        $customers = $q->paginate($perPage)->withQueryString();

        // Stats: terapkan filter SAMA dengan list (search, zone, package, incomplete)
        // tapi EXCLUDE filter status — supaya card status tetap akurat (kalau pilih
        // status=active, card "Diisolir" tetap menunjukkan jumlah isolir dalam scope filter).
        $statsBase = Customer::where('reseller_id', $r->id);
        if ($search = trim((string) $request->input('search', ''))) {
            $statsBase->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }
        if ($request->filled('incomplete')) $statsBase->incomplete($request->input('incomplete'));
        $this->applyCustomerMonthFilters($statsBase, $request);
        if ($zoneId = $request->input('zone_id'))       $statsBase->where('zone_id', (int) $zoneId);
        if ($packageId = $request->input('package_id')) $statsBase->where('package_id', (int) $packageId);

        $stats = [
            'active'        => (clone $statsBase)->where('status', 'active')->count(),
            'suspended'     => (clone $statsBase)->where('service_status', 'isolir')->count(),
            'off_sementara' => (clone $statsBase)->where('status', 'off_sementara')->count(),
            'inactive'      => (clone $statsBase)->where('status', 'inactive')->count(),
            'incomplete'    => (clone $statsBase)->incomplete()->count(),
        ];

        // Hanya addon milik reseller ini (tidak termasuk addon admin atau reseller lain).
        $allAddons = \App\Models\Addon::where('reseller_id', $r->id)->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');

        // Daftar zona milik reseller untuk dropdown filter
        $zones = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name']);
        // Daftar paket: paket reseller + paket official yg dipakai customer reseller (in-use)
        $packages = $this->customerPackageOptions($r);

        return view('reseller_portal.customers', compact('r', 'customers', 'stats', 'allAddons', 'zones', 'packages', 'perPage'));
    }

    /**
     * Filter bulan opsional untuk daftar pelanggan (format YYYY-MM), dipakai widget dashboard:
     * - joined  → join_date di bulan tsb (PSB/Pelanggan Baru)
     * - updated → updated_at di bulan tsb (Pelanggan Off bulan ini)
     */
    private function applyCustomerMonthFilters($q, Request $request): void
    {
        foreach (['joined' => 'join_date', 'updated' => 'updated_at'] as $param => $col) {
            if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $request->input($param, ''), $m)) {
                $q->whereYear($col, (int) $m[1])->whereMonth($col, (int) $m[2]);
            }
        }
    }

    /**
     * Daftar paket yang muncul di dropdown filter halaman pelanggan reseller:
     * - Paket milik reseller ini
     * - Plus paket admin (official atau bukan) yang sedang dipakai customer reseller ini
     */
    private function customerPackageOptions(\App\Models\Reseller $r)
    {
        $ownPackageIds  = \App\Models\Package::where('reseller_id', $r->id)->pluck('id');
        $usedPackageIds = Customer::where('reseller_id', $r->id)->whereNotNull('package_id')->pluck('package_id')->unique();
        $ids = $ownPackageIds->merge($usedPackageIds)->unique()->values();

        return \App\Models\Package::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'reseller_id']);
    }

    public function invoices(Request $request)
    {
        $r = $this->reseller();
        $q = Invoice::with(['customer', 'package'])
            ->whereHas('customer', fn($c) => $c->where('reseller_id', $r->id))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%")
                                                       ->orWhere('customer_id', 'like', "%{$search}%"));
            });
        }
        if ($status = $request->input('status')) {
            // Grup status dari widget dashboard (definisi sama dengan angka di dashboard)
            if ($status === 'belum_lunas') {
                $q->whereIn('status', ['unpaid', 'overdue', 'partial']);
            } elseif ($status === 'jatuh_tempo') {
                $q->whereIn('status', ['unpaid', 'overdue', 'partial'])
                  ->where('due_date', '<', today())->whereNull('pending_due_date');
            } else {
                $q->where('status', $status);
            }
        }
        // Filter periode tagihan (period_start, format YYYY-MM) — dipakai widget dashboard
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $request->input('period', ''), $pm)) {
            $q->whereYear('period_start', (int) $pm[1])->whereMonth('period_start', (int) $pm[2]);
        }
        if ($month  = $request->input('month'))  $q->whereMonth('invoice_date', (int) $month);
        if ($year   = $request->input('year'))   $q->whereYear('invoice_date', (int) $year);
        if ($zoneId = $request->input('zone_id')) {
            $q->whereHas('customer', fn($c) => $c->where('zone_id', (int) $zoneId));
        }

        $invoices = $q->paginate(15)->withQueryString();

        // Daftar zona milik reseller untuk dropdown filter
        $zones = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get(['id','name']);

        // Set invoice ID yang ada permintaan pending menunggu admin — untuk badge di view
        $pendingRequestInvoiceIds = \App\Models\CustomerChangeRequest::where('reseller_id', $r->id)
            ->where('request_type', 'invoice_set_pending')
            ->where('status', 'pending')
            ->get()
            ->pluck('new_data.invoice_id')
            ->filter()
            ->map(fn($id) => (int) $id)
            ->all();
        $pendingRequestInvoiceIds = array_flip($pendingRequestInvoiceIds);

        $base        = Invoice::query()->whereHas('customer', fn($c) => $c->where('reseller_id', $r->id));
        $overdueBase = (clone $base)->whereIn('status', ['unpaid','overdue','partial'])
            ->where('due_date', '<', today())
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()));
        $pendingBase = (clone $base)->whereIn('status', ['unpaid','overdue','partial'])
            ->whereNotNull('pending_due_date')->where('pending_due_date', '>=', today());

        $stats = [
            'total'                  => (clone $base)->count(),
            'total_amount'           => (clone $base)->sum('total_amount'),
            // "Lunas bulan ini" = SEMUA invoice berperiode bulan ini yang berstatus paid
            // (patokan period_start, bukan tanggal bayar) — konsisten dengan dashboard.
            'paid'                   => (clone $base)->where('status', 'paid')->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->count(),
            'paid_amount'            => (clone $base)->where('status', 'paid')->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->sum('total_amount'),
            'unpaid'                 => (clone $base)->whereIn('status', ['unpaid','overdue'])->count(),
            'unpaid_amount'          => (clone $base)->whereIn('status', ['unpaid','overdue'])->sum('total_amount'),
            'overdue'                => (clone $overdueBase)->count(),
            'overdue_amount'         => (clone $overdueBase)->sum('total_amount'),
            'pending_due'            => (clone $pendingBase)->count(),
            'pending_due_amount'     => (clone $pendingBase)->sum('total_amount'),
            'temporarily_off'        => (clone $base)->where('status', 'temporarily_off')->count(),
            'temporarily_off_amount' => (clone $base)->where('status', 'temporarily_off')->sum('total_amount'),
        ];

        $years = range(max((int) now()->year - 4, 2020), (int) now()->year);

        return view('reseller_portal.invoices', compact('r', 'invoices', 'stats', 'years', 'pendingRequestInvoiceIds', 'zones'));
    }

    public function invoiceSetPendingDue(Request $request, Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $request->validate([
            'pending_due_date' => 'required|date|after:today',
            'notes'            => 'nullable|string|max:500',
        ]);

        // Batasi pending hanya di bulan yang sama dengan due_date invoice
        $dueDate    = \Carbon\Carbon::parse($invoice->due_date);
        $pendingMax = (clone $dueDate)->endOfMonth();
        $pendingNew = \Carbon\Carbon::parse($request->pending_due_date);
        if (!$pendingNew->between($dueDate->copy()->startOfMonth(), $pendingMax)) {
            return back()->with('error', "Pending hanya boleh di bulan yang sama dengan invoice ({$dueDate->format('F Y')}).");
        }

        $r = $this->reseller();

        // Cegah dobel request pending untuk invoice yang sama
        $existing = \App\Models\CustomerChangeRequest::where('reseller_id', $r->id)
            ->where('request_type', 'invoice_set_pending')
            ->where('status', 'pending')
            ->whereJsonContains('new_data->invoice_id', $invoice->id)
            ->first();
        if ($existing) {
            return back()->with('error', "Sudah ada permintaan pending untuk invoice {$invoice->invoice_number} menunggu persetujuan admin.");
        }

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => $invoice->customer_id,
            'request_type' => 'invoice_set_pending',
            'old_data'     => [
                'invoice_number'   => $invoice->invoice_number,
                'pending_due_date' => $invoice->pending_due_date ? \Carbon\Carbon::parse($invoice->pending_due_date)->toDateString() : null,
                'due_date'         => $dueDate->toDateString(),
                'status'           => $invoice->status,
            ],
            'new_data'     => [
                'invoice_id'       => $invoice->id,
                'invoice_number'   => $invoice->invoice_number,
                'pending_due_date' => $pendingNew->toDateString(),
                'due_date'         => $dueDate->toDateString(),
            ],
            'notes'        => $request->input('notes'),
            'status'       => 'pending',
        ]);

        app(AppNotificationService::class)->notifyAdminChangeRequest(
            $r->name,
            $invoice->customer?->name ?? $invoice->invoice_number,
            route('kemitraan.request-update.show', $cr),
            $r->id
        );

        return back()->with('success', "Permintaan pending invoice {$invoice->invoice_number} dikirim ke admin untuk disetujui.");
    }

    public function resellerReport(Request $request)
    {
        $r = $this->reseller();
        $year = (int) $request->input('year', now()->year);
        $years = range(max(now()->year - 4, 2020), now()->year);

        $monthly = [];
        for ($m = 1; $m <= 12; $m++) {
            $start = \Carbon\Carbon::create($year, $m, 1)->startOfMonth();
            $end   = (clone $start)->endOfMonth();

            $base = Invoice::whereHas('customer', fn($c) => $c->where('reseller_id', $r->id))
                ->where('status', 'paid')
                ->whereBetween('paid_at', [$start, $end]);

            $rev = (float) (clone $base)->sum('total_amount');
            $monthly[$m] = [
                'label'         => $start->locale('id')->isoFormat('MMM'),
                'invoice_count' => (clone $base)->count(),
                'revenue'       => $rev,
                'commission'    => round($rev * (float) $r->commission_percent / 100, 2),
            ];
        }

        $yearTotals = [
            'revenue'    => array_sum(array_column($monthly, 'revenue')),
            'invoices'   => array_sum(array_column($monthly, 'invoice_count')),
            'commission' => array_sum(array_column($monthly, 'commission')),
        ];

        $customerStats = [
            'total'          => Customer::where('reseller_id', $r->id)->count(),
            'active'         => Customer::where('reseller_id', $r->id)->where('status', 'active')->count(),
            'suspended'      => Customer::where('reseller_id', $r->id)->where('service_status', 'isolir')->count(),
            'off_sementara'  => Customer::where('reseller_id', $r->id)->where('status', 'off_sementara')->count(),
        ];

        return view('reseller_portal.reseller-report', compact(
            'r', 'monthly', 'yearTotals', 'customerStats', 'year', 'years'
        ));
    }

    // ── Infrastruktur ─────────────────────────────────────────────────────────

    public function infraMap()
    {
        $r = $this->reseller();
        return view('reseller_portal.infra-map', compact('r'));
    }

    public function infraMapData()
    {
        $r = $this->reseller();

        $customers = Customer::with(['odp', 'package'])
            ->where('reseller_id', $r->id)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->get()->map(fn($c) => [
                'id'             => $c->id,
                'name'           => $c->name,
                'address'        => $c->address,
                'lat'            => (float) $c->latitude,
                'lng'            => (float) $c->longitude,
                'status'         => $c->status,
                'odp_id'         => $c->odp_id,
                'odp_name'       => $c->odp?->name,
                'package'        => $c->package?->name,
                'whatsapp'       => $c->whatsapp,
                'pppoe_username' => $c->pppoe_username,
                'url'            => route('reseller.customers.show', $c->id),
            ]);

        $odps = \App\Models\Odp::with(['odc', 'zone'])
            ->withCount(['customers' => fn($q) => $q->where('reseller_id', $r->id)])
            ->where('reseller_id', $r->id)
            ->get()->map(fn($o) => [
                'id'             => $o->id,
                'name'           => $o->name,
                'address'        => $o->address,
                'lat'            => $o->latitude,
                'lng'            => $o->longitude,
                'capacity'       => $o->capacity,
                'customers_count'=> $o->customers_count,
                'odc_id'         => $o->odc_id,
                'odc_name'       => $o->odc?->name,
                'zone'           => $o->zone?->name,
                'is_active'      => $o->is_active,
                'photo_url'      => $o->photo_url ?? null,
            ]);

        $odcIds = \App\Models\Odp::where('reseller_id', $r->id)->whereNotNull('odc_id')->pluck('odc_id')->unique();
        $odcs = \App\Models\Odc::with('zone')->where('reseller_id', $r->id)->get()->map(fn($o) => [
            'id'       => $o->id,
            'name'     => $o->name,
            'address'  => $o->address,
            'lat'      => $o->latitude,
            'lng'      => $o->longitude,
            'capacity' => $o->capacity,
            'zone'     => $o->zone?->name,
            'is_active'=> $o->is_active,
            'photo_url'=> $o->photo_url ?? null,
        ]);

        return response()->json(compact('customers', 'odps', 'odcs'));
    }

    public function infraMapAssign(Request $request)
    {
        $r = $this->reseller();
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'odp_id'      => 'nullable|exists:odps,id',
        ]);
        $customer = Customer::where('id', $request->customer_id)->where('reseller_id', $r->id)->firstOrFail();
        if ($request->odp_id) {
            \App\Models\Odp::where('id', $request->odp_id)->where('reseller_id', $r->id)->firstOrFail();
        }
        $customer->update(['odp_id' => $request->odp_id]);
        $odp = $request->odp_id
            ? \App\Models\Odp::withCount(['customers' => fn($q) => $q->where('reseller_id', $r->id)])->find($request->odp_id)
            : null;
        return response()->json([
            'success'         => true,
            'customer_name'   => $customer->name,
            'odp_name'        => $odp?->name,
            'customers_count' => $odp?->customers_count,
        ]);
    }

    public function infraMapPosition(Request $request)
    {
        $r = $this->reseller();
        $request->validate([
            'type' => 'required|in:odc,odp',
            'id'   => 'required|integer',
            'lat'  => 'required|numeric',
            'lng'  => 'required|numeric',
        ]);
        $model = match($request->type) {
            'odc' => \App\Models\Odc::where('id', $request->id)->where('reseller_id', $r->id)->firstOrFail(),
            'odp' => \App\Models\Odp::where('id', $request->id)->where('reseller_id', $r->id)->firstOrFail(),
        };
        $model->update(['latitude' => $request->lat, 'longitude' => $request->lng]);
        return response()->json(['success' => true]);
    }

    public function infraMapPppoe()
    {
        $r       = $this->reseller();
        $service = new MikrotikService();
        $devices = MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->get();
        $online  = [];
        $sessions= [];

        foreach ($devices as $device) {
            try {
                if ($service->connect($device)) {
                    foreach ($service->getActiveSessions() as $s) {
                        if (empty($s['name'])) continue;
                        $u = $s['name'];
                        if (!in_array($u, $online)) $online[] = $u;
                        $sessions[$u] = [
                            'address' => $s['address']   ?? null,
                            'uptime'  => $s['uptime']    ?? null,
                        ];
                    }
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }

        return response()->json(['online' => $online, 'sessions' => $sessions]);
    }

    public function infraOdc()
    {
        $r     = $this->reseller();
        $odcs  = \App\Models\Odc::with('zone')->where('reseller_id', $r->id)->orderBy('name')->get();
        $zones = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get();
        return view('reseller_portal.infra-odc', compact('r', 'odcs', 'zones'));
    }

    public function infraOdcStore(Request $request)
    {
        $r    = $this->reseller();
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'address'   => 'nullable|string',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'capacity'  => 'nullable|integer|min:1',
            'zone_id'   => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'notes'     => 'nullable|string',
            'photo'     => 'nullable|image|max:4096',
        ]);
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odc');
        } else {
            unset($data['photo']);
        }
        $data['reseller_id'] = $r->id;
        $data['is_active']   = true;
        $data['capacity']    = $data['capacity'] ?? 8;
        \App\Models\Odc::create($data);
        return back()->with('success', 'ODC berhasil ditambahkan.');
    }

    public function infraOdcUpdate(Request $request, \App\Models\Odc $odc)
    {
        $r = $this->reseller();
        abort_unless($odc->reseller_id === $r->id, 403);
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'address'   => 'nullable|string',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'capacity'  => 'nullable|integer|min:1',
            'zone_id'   => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'notes'     => 'nullable|string',
            'photo'     => 'nullable|image|max:4096',
        ]);
        if ($request->hasFile('photo')) {
            if ($odc->photo) \Illuminate\Support\Facades\Storage::disk('public')->delete($odc->photo);
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odc');
        } elseif ($request->input('remove_photo') === '1') {
            if ($odc->photo) \Illuminate\Support\Facades\Storage::disk('public')->delete($odc->photo);
            $data['photo'] = null;
        } else {
            unset($data['photo']);
        }
        $data['is_active'] = $request->boolean('is_active', true);
        $odc->update($data);
        return back()->with('success', 'ODC berhasil diperbarui.');
    }

    public function infraOdcDestroy(\App\Models\Odc $odc)
    {
        $r = $this->reseller();
        abort_unless($odc->reseller_id === $r->id, 403);
        if ($odc->odps()->exists()) {
            return back()->with('error', 'ODC tidak bisa dihapus karena masih memiliki ODP.');
        }
        $odc->delete();
        return back()->with('success', 'ODC dihapus.');
    }

    public function infraOdp()
    {
        $r    = $this->reseller();
        $odps = \App\Models\Odp::with(['odc', 'zone'])
            ->withCount(['customers' => fn($q) => $q->where('reseller_id', $r->id)])
            ->where('reseller_id', $r->id)->orderBy('name')->get();
        $odcs  = \App\Models\Odc::where('reseller_id', $r->id)->orderBy('name')->get();
        $zones = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get();
        return view('reseller_portal.infra-odp', compact('r', 'odps', 'odcs', 'zones'));
    }

    public function infraOdpStore(Request $request)
    {
        $r    = $this->reseller();
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'address'   => 'nullable|string',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'capacity'  => 'nullable|integer|min:1',
            'odc_id'    => ['nullable', Rule::exists('odcs', 'id')->where('reseller_id', $r->id)],
            'zone_id'   => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'notes'     => 'nullable|string',
            'photo'     => 'nullable|image|max:4096',
        ]);
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odp');
        } else {
            unset($data['photo']);
        }
        $data['reseller_id'] = $r->id;
        $data['is_active']   = true;
        $data['capacity']    = $data['capacity'] ?? 8;
        \App\Models\Odp::create($data);
        return back()->with('success', 'ODP berhasil ditambahkan.');
    }

    public function infraOdpUpdate(Request $request, \App\Models\Odp $odp)
    {
        $r = $this->reseller();
        abort_unless($odp->reseller_id === $r->id, 403);
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'address'   => 'nullable|string',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'capacity'  => 'nullable|integer|min:1',
            'odc_id'    => ['nullable', Rule::exists('odcs', 'id')->where('reseller_id', $r->id)],
            'zone_id'   => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'notes'     => 'nullable|string',
            'photo'     => 'nullable|image|max:4096',
        ]);
        if ($request->hasFile('photo')) {
            if ($odp->photo) \Illuminate\Support\Facades\Storage::disk('public')->delete($odp->photo);
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odp');
        } elseif ($request->input('remove_photo') === '1') {
            if ($odp->photo) \Illuminate\Support\Facades\Storage::disk('public')->delete($odp->photo);
            $data['photo'] = null;
        } else {
            unset($data['photo']);
        }
        $data['is_active'] = $request->boolean('is_active', true);
        $odp->update($data);
        return back()->with('success', 'ODP berhasil diperbarui.');
    }

    public function infraOdpDestroy(\App\Models\Odp $odp)
    {
        $r = $this->reseller();
        abort_unless($odp->reseller_id === $r->id, 403);
        if ($odp->customers()->exists()) {
            return back()->with('error', 'ODP tidak bisa dihapus karena masih memiliki pelanggan.');
        }
        $odp->delete();
        return back()->with('success', 'ODP dihapus.');
    }

    public function infraZona()
    {
        $r     = $this->reseller();
        $zones = \App\Models\Zone::withCount('customers')->where('reseller_id', $r->id)->orderBy('name')->get();
        return view('reseller_portal.infra-zona', compact('r', 'zones'));
    }

    public function infraZonaStore(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'is_active'   => 'nullable|boolean',
        ]);
        $data['reseller_id'] = $r->id;
        $data['is_active']   = $request->boolean('is_active', true);
        \App\Models\Zone::create($data);
        return back()->with('success', 'Zona berhasil ditambahkan.');
    }

    public function infraZonaUpdate(Request $request, \App\Models\Zone $zone)
    {
        $r = $this->reseller();
        abort_unless($zone->reseller_id === $r->id, 403);
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'is_active'   => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $zone->update($data);
        return back()->with('success', 'Zona berhasil diperbarui.');
    }

    public function infraZonaDestroy(\App\Models\Zone $zone)
    {
        $r = $this->reseller();
        abort_unless($zone->reseller_id === $r->id, 403);
        if ($zone->customers()->exists()) {
            return back()->with('error', 'Zona tidak bisa dihapus karena masih digunakan pelanggan.');
        }
        $zone->delete();
        return back()->with('success', 'Zona dihapus.');
    }

    public function customerCekOnline()
    {
        $r       = $this->reseller();
        $service = new MikrotikService();
        $devices = MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->get();
        $online  = [];

        foreach ($devices as $device) {
            try {
                if ($service->connect($device)) {
                    foreach ($service->getActiveSessions() as $s) {
                        if (!empty($s['name']) && !in_array($s['name'], $online)) {
                            $online[] = $s['name'];
                        }
                    }
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }

        return response()->json(['online' => $online]);
    }

    public function customerImportTemplate()
    {
        return Excel::download(
            new \App\Exports\CustomerTemplateExport(forResellerPortal: true),
            'template-import-pelanggan.xlsx'
        );
    }

    public function customerImport(Request $request)
    {
        $r = $this->reseller();
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);

        if ($r->importRequests()->where('type', 'customer')->where('status', 'pending')->exists()) {
            return back()->with('error', 'Sudah ada permintaan import Pelanggan yang menunggu persetujuan admin.');
        }

        try {
            $parser = new ParseOnlyImport();
            Excel::import($parser, $request->file('file'));
            $rows = $parser->rows->map(fn($row) => array_map(
                fn($v) => is_string($v) ? trim($v) : $v,
                $row->toArray()
            ))->filter(fn($row) => !empty(array_filter($row, fn($v) => $v !== null && $v !== '')))->values()->toArray();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses file: ' . $e->getMessage());
        }

        if (empty($rows)) {
            return back()->with('error', 'File tidak mengandung data yang valid.');
        }

        $importReq = ResellerImportRequest::create([
            'reseller_id' => $r->id,
            'type'        => 'customer',
            'filename'    => $request->file('file')->getClientOriginalName(),
            'status'      => 'pending',
            'rows'        => $rows,
            'total_rows'  => count($rows),
        ]);

        app(AppNotificationService::class)->notifyAdminImportRequest(
            $r->name, 'Pelanggan', count($rows),
            route('kemitraan.import-requests.show', $importReq),
            $r->id
        );

        return back()->with('import_success', 'Permintaan import Pelanggan berhasil diajukan (' . count($rows) . ' baris). Menunggu persetujuan admin.');
    }

    public function laporanPelanggan()
    {
        $r = $this->reseller();
        $base = Customer::where('reseller_id', $r->id);

        $stats = [
            'total'        => (clone $base)->count(),
            'active'       => (clone $base)->where('status', 'active')->count(),
            'isolir'       => (clone $base)->where('service_status', 'isolir')->count(),
            'off_sementara'=> (clone $base)->where('status', 'off_sementara')->count(),
            'inactive'     => (clone $base)->where('status', 'inactive')->count(),
        ];

        // Monthly new customers (last 12 months)
        $monthly = [];
        for ($i = 11; $i >= 0; $i--) {
            $date  = now()->subMonths($i);
            $count = (clone $base)
                ->whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();
            $monthly[] = [
                'label' => $date->locale('id')->isoFormat('MMM YY'),
                'count' => $count,
            ];
        }

        return view('reseller_portal.laporan-pelanggan', compact('r', 'stats', 'monthly'));
    }

    public function laporanPendapatan(Request $request)
    {
        $r = $this->reseller();
        $r->load('deductions');

        // ── Resolve date range ──────────────────────────────────────────────
        $preset = $request->input('preset', 'semua');
        $from   = $request->input('from');  // Y-m
        $to     = $request->input('to');    // Y-m
        $month  = $request->input('month'); // Y-m (single month picker)

        if ($from || $to) {
            $preset = 'custom';
        }

        switch ($preset) {
            case 'bulan_ini':
                $start = now()->startOfMonth();
                $end   = now()->endOfMonth();
                break;
            case '3_bulan':
                $start = now()->subMonths(2)->startOfMonth();
                $end   = now()->endOfMonth();
                break;
            case 'tahun_ini':
                $start = now()->startOfYear();
                $end   = now()->endOfYear();
                break;
            case 'bulan':
                try { $start = \Carbon\Carbon::createFromFormat('Y-m', $month ?: now()->format('Y-m'))->startOfMonth(); } catch (\Throwable) { $start = now()->startOfMonth(); }
                $end = $start->copy()->endOfMonth();
                break;
            case 'custom':
                try { $start = \Carbon\Carbon::createFromFormat('Y-m', $from ?: now()->format('Y-m'))->startOfMonth(); } catch (\Throwable) { $start = now()->startOfMonth(); }
                try { $end   = \Carbon\Carbon::createFromFormat('Y-m', $to   ?: now()->format('Y-m'))->endOfMonth();   } catch (\Throwable) { $end   = now()->endOfMonth();   }
                if ($end < $start) $end = $start->copy()->endOfMonth();
                break;
            default: // semua
                $start = null;
                $end   = null;
                break;
        }

        // ── Revenue query (filtered) ─────────────────────────────────────────
        $allDeductions = CommissionDeduction::orderBy('sort_order')->orderBy('id')->get();
        $selectedIds   = $r->deductions->pluck('id')->all();

        $baseQ = Invoice::where('status', 'paid')
            ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id));

        if ($start && $end) {
            $baseQ->whereBetween('paid_at', [$start, $end]);
        }

        $totalRevenue  = (float) $baseQ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));

        $ppnPercent    = \App\Support\ResellerRevenue::PPN_PERCENT;
        $appliedDeds   = $allDeductions->whereIn('id', $selectedIds)->values();

        $bd            = \App\Support\ResellerRevenue::breakdown($totalRevenue, $appliedDeds);
        $totalPpn      = $bd['ppn'];
        $afterPpnFull  = $bd['after_ppn'];
        $govLines      = $bd['gov_lines'];
        $govTotal      = $bd['gov_total'];
        $afterGov      = $bd['after_gov'];
        $totalBeban    = $bd['beban_total'];
        $netRevenue    = $bd['net'];
        $deductions    = collect($bd['beban_lines']);

        // Withdrawn & withdrawals — filtered by same period
        $wdQ = ResellerWithdrawal::where('reseller_id', $r->id);
        if ($start && $end) {
            $wdQ->whereBetween('created_at', [$start, $end]);
        }
        $totalWithdrawn = (float) (clone $wdQ)->where('status', 'completed')->sum('amount');
        $withdrawals    = (clone $wdQ)->latest()->get();

        // Saldo always all-time. PPh 21 dipotong saat pencairan, jadi netRevenueAllTime di sini
        // = saldo komisi gross akumulasi (sebelum PPh 21).
        $pph21Percent = (float) setting('pph21_percent', 2.5);
        $netRevenueAllTime = (function () use ($r, $allDeductions, $selectedIds) {
            $rev = (float) $this->bagiHasilOnly(Invoice::where('status', 'paid')
                ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id)), $r)
                ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
            return \App\Support\ResellerRevenue::net($rev, $allDeductions->whereIn('id', $selectedIds));
        })();

        $totalWithdrawnAllTime = (float) ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')->sum('amount');

        // Saldo boleh minus (lihat saldo(): menandakan kelebihan pencairan bila ada invoice dibatalkan).
        $saldo = (int) floor($netRevenueAllTime - $totalWithdrawnAllTime);

        // Monthly chart data
        $chartQ = Invoice::where('status', 'paid')
            ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id));
        if ($start && $end) {
            $chartQ->whereBetween('paid_at', [$start, $end]);
        } else {
            $chartQ->where('paid_at', '>=', now()->subMonths(11)->startOfMonth());
        }
        $monthlyRaw = (clone $chartQ)
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as ym, COUNT(*) as cnt, SUM(total_amount - COALESCE(admin_fee, 0)) as rev")
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->keyBy('ym');

        // Fill all months in range so chart has no gaps
        $chartStart = $start ? $start->copy() : now()->subMonths(11)->startOfMonth();
        $chartEnd   = $end   ? $end->copy()   : now()->endOfMonth();
        $chartLabels  = [];
        $chartRevData = [];
        $chartCntData = [];
        $cur = $chartStart->copy()->startOfMonth();
        while ($cur->lte($chartEnd)) {
            $ym = $cur->format('Y-m');
            $chartLabels[]  = $cur->locale('id')->isoFormat('MMM YYYY');
            $chartRevData[] = (float) ($monthlyRaw[$ym]->rev ?? 0);
            $chartCntData[] = (int)   ($monthlyRaw[$ym]->cnt ?? 0);
            $cur->addMonth();
        }

        // Invoice count for the period
        $periodInvoiceCount = (int) (clone $baseQ)->count();

        $filterLabel = match ($preset) {
            'bulan_ini' => 'Bulan Ini (' . now()->locale('id')->isoFormat('MMMM YYYY') . ')',
            '3_bulan'   => '3 Bulan Terakhir',
            'tahun_ini' => 'Tahun ' . now()->year,
            'bulan'     => $start->locale('id')->isoFormat('MMMM YYYY'),
            'custom'    => ($start ? $start->locale('id')->isoFormat('MMMM YYYY') : '') . ($end && $end->format('Y-m') !== $start->format('Y-m') ? ' – ' . $end->locale('id')->isoFormat('MMMM YYYY') : ''),
            default     => 'Semua Waktu',
        };

        return view('reseller_portal.laporan-pendapatan', compact(
            'r', 'totalRevenue', 'ppnPercent', 'pph21Percent', 'totalPpn', 'afterPpnFull',
            'govLines', 'govTotal', 'afterGov',
            'deductions', 'totalBeban', 'netRevenue', 'totalWithdrawn', 'saldo',
            'preset', 'from', 'to', 'month', 'filterLabel', 'withdrawals',
            'chartLabels', 'chartRevData', 'chartCntData', 'periodInvoiceCount',
            'netRevenueAllTime', 'totalWithdrawnAllTime'
        ));
    }

    public function laporanInvoice(Request $request)
    {
        $r = $this->reseller();
        $month = $request->input('month', now()->format('Y-m'));
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $end   = (clone $start)->endOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $base = Invoice::with('customer')
            ->whereHas('customer', fn($c) => $c->where('reseller_id', $r->id))
            ->whereBetween('due_date', [$start, $end]);

        $invoices = (clone $base)->latest('due_date')->get();

        $stats = [
            'paid'        => (clone $base)->where('status', 'paid')->count(),
            'paid_amount' => (clone $base)->where('status', 'paid')->sum('total_amount'),
            'unpaid'      => (clone $base)->whereIn('status', ['unpaid', 'overdue', 'partial'])->where('due_date', '>=', today())->count(),
            'unpaid_amount' => (clone $base)->whereIn('status', ['unpaid', 'overdue', 'partial'])->where('due_date', '>=', today())->sum('total_amount'),
            'overdue'     => (clone $base)->whereIn('status', ['unpaid', 'overdue', 'partial'])->where('due_date', '<', today())->count(),
            'overdue_amount' => (clone $base)->whereIn('status', ['unpaid', 'overdue', 'partial'])->where('due_date', '<', today())->sum('total_amount'),
        ];

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $d = now()->subMonths($i);
            $months[$d->format('Y-m')] = $d->locale('id')->isoFormat('MMMM YYYY');
        }

        return view('reseller_portal.laporan-invoice', compact('r', 'invoices', 'stats', 'month', 'months', 'start'));
    }

    public function commissionReport(Request $request)
    {
        $r = $this->reseller();
        $month = $request->input('month', now()->format('Y-m'));
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $end   = (clone $start)->endOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $invoices = Invoice::with('customer')
            ->whereHas('customer', fn ($c) => $c->where('reseller_id', $r->id))
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->orderBy('paid_at')->get();

        $revenue    = (float) $invoices->sum('total_amount');
        $rate       = (float) $r->commission_percent;
        $commission = round($revenue * $rate / 100, 2);

        return view('reseller_portal.commission-report', compact('r', 'invoices', 'revenue', 'rate', 'commission', 'month', 'start', 'end'));
    }

    // ── Saldo & Pencairan ────────────────────────────────────────────────────

    public function saldo(Request $request)
    {
        $r = $this->reseller();
        $r->load('deductions');

        $defaultMonth = now()->format('Y-m');
        $monthFrom    = $request->input('month_from', $defaultMonth);
        $monthTo      = $request->input('month_to',   $defaultMonth);

        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $monthFrom)->startOfMonth();
            $end   = \Carbon\Carbon::createFromFormat('Y-m', $monthTo)->endOfMonth();
            if ($start->gt($end)) { [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()]; }
        } catch (\Throwable) {
            $monthFrom = $monthTo = $defaultMonth;
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $ppnPercent   = \App\Support\ResellerRevenue::PPN_PERCENT;
        $pph21Percent = (float) setting('pph21_percent', 2.5);
        $allDeductions = CommissionDeduction::active()->orderBy('sort_order')->orderBy('id')->get();
        $selectedIds   = $r->deductions->pluck('id')->all();
        $appliedDeds   = $allDeductions->whereIn('id', $selectedIds)->values();

        // --- Periode yang dipilih ---
        $invoiceBase = $this->bagiHasilOnly(Invoice::where('status', 'paid')
            ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id))
            ->whereBetween('paid_at', [$start, $end]), $r);

        $periodInvoices = (clone $invoiceBase)->count();
        $periodRevenue  = (float) (clone $invoiceBase)->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));

        $periodBd = \App\Support\ResellerRevenue::breakdown($periodRevenue, $appliedDeds);

        $periodPpn               = $periodBd['ppn'];
        $periodAfterPpn          = $periodBd['after_ppn'];
        $periodGovLines          = $periodBd['gov_lines'];
        $periodGovTotal          = $periodBd['gov_total'];
        $periodAfterGov          = $periodBd['after_gov'];
        $periodTotalDeduction    = $periodBd['beban_total'];
        $periodNetAfterDeduction = $periodBd['net'];

        // Bentuk lookup per-id agar view bisa render tiap deduction
        $deductionAmounts = [];
        $bebanById = collect($periodBd['beban_lines'])->keyBy('id');
        foreach ($allDeductions as $ded) {
            $deductionAmounts[$ded->id] = in_array($ded->id, $selectedIds)
                ? (float) ($bebanById[$ded->id]['amount'] ?? 0)
                : null;
        }

        $wdBase = ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')
            ->whereBetween('approved_at', [$start, $end]);

        $periodWithdrawn   = (float) (clone $wdBase)->sum('amount');
        $periodWithdrawals = (clone $wdBase)->orderBy('approved_at', 'desc')
            ->paginate(5)
            ->withQueryString();

        // --- Akumulasi semua waktu (untuk saldo yang bisa dicairkan) ---
        $allRevenue  = (float) $this->bagiHasilOnly(Invoice::where('status', 'paid')
            ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id)), $r)
            ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
        $allBd = \App\Support\ResellerRevenue::breakdown($allRevenue, $appliedDeds);
        $allNet      = $allBd['net'];
        $allWithdrawn = (float) ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')->sum('amount');
        $allPending   = (float) ResellerWithdrawal::where('reseller_id', $r->id)
            ->whereIn('status', ResellerWithdrawal::LOCKED_STATUSES)->sum('amount');
        // saldo = gross komisi (sebelum potong PPh 21). PPh 21 dipotong per-pencairan.
        // Yang masih MENUNGGU + DI PROSES dihitung "saldo tertahan" agar tidak ditarik 2x.
        // Saldo BOLEH minus: bila invoice dibatalkan setelah dana dicairkan, saldo negatif menandakan
        // kelebihan pencairan yang harus tertutup dulu oleh komisi berikutnya sebelum bisa cair lagi.
        $saldo = (int) floor($allNet - $allWithdrawn - $allPending);

        // Cek apakah masih ada pencairan terkunci (menunggu/diproses) — kalau ya, blokir form ajukan baru.
        $pendingWithdrawal = ResellerWithdrawal::where('reseller_id', $r->id)
            ->whereIn('status', ResellerWithdrawal::LOCKED_STATUSES)
            ->latest()
            ->first();

        return view('reseller_portal.saldo', compact(
            'r',
            'monthFrom', 'monthTo', 'start', 'end',
            'ppnPercent', 'pph21Percent',
            'allDeductions', 'deductionAmounts',
            'periodInvoices', 'periodRevenue', 'periodPpn', 'periodAfterPpn',
            'periodGovLines', 'periodGovTotal', 'periodAfterGov',
            'periodTotalDeduction', 'periodNetAfterDeduction',
            'periodWithdrawals', 'periodWithdrawn',
            'allNet', 'allWithdrawn', 'allPending', 'saldo', 'pendingWithdrawal'
        ));
    }

    public function saldoStore(Request $request)
    {
        $r = $this->reseller();

        // Proteksi double-submit: kunci per reseller via cache atomic lock.
        // Mencegah klik ganda / refresh ganda menghasilkan 2 record pending.
        $lock = \Illuminate\Support\Facades\Cache::lock("reseller-withdrawal:{$r->id}", 10);
        if (!$lock->get()) {
            return redirect()->route('reseller.withdrawals')
                ->with('error', 'Permintaan sedang diproses, mohon tunggu sebentar.');
        }

        try {
            $r->load('deductions');

            // Tolak jika sudah ada pencairan dalam status terkunci (menunggu atau diproses).
            // Reseller TIDAK bisa ajukan baru sampai yang lama selesai/ditolak/dibatalkan.
            $hasLocked = ResellerWithdrawal::where('reseller_id', $r->id)
                ->whereIn('status', ResellerWithdrawal::LOCKED_STATUSES)
                ->exists();
            if ($hasLocked) {
                return redirect()->route('reseller.withdrawals')
                    ->with('error', 'Anda masih punya pencairan yang belum selesai (menunggu / sedang diproses admin). Tunggu sampai selesai sebelum mengajukan pencairan baru.');
            }

            $pph21Percent   = (float) setting('pph21_percent', 2.5);
            $allDeductions  = CommissionDeduction::orderBy('sort_order')->orderBy('id')->get();
            $selectedIds    = $r->deductions->pluck('id')->all();
            $totalRevenue   = (float) $this->bagiHasilOnly(Invoice::where('status', 'paid')
                ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id)), $r)
                ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
            $appliedDeds    = $allDeductions->whereIn('id', $selectedIds);
            $allNet         = \App\Support\ResellerRevenue::net($totalRevenue, $appliedDeds);
            // Saldo aman = akumulasi net dikurangi pencairan yang sudah approved + yang masih pending,
            // supaya reseller tidak bisa overdraw via pengajuan berturut-turut sebelum admin proses.
            $totalReserved  = (float) ResellerWithdrawal::where('reseller_id', $r->id)
                ->whereIn('status', ['completed', 'pending', 'processing'])->sum('amount');
            $saldo          = (int) floor(max(0, $allNet - $totalReserved));

            $data = $request->validate([
                'amount' => 'required|integer|min:1|max:' . $saldo,
                'notes'  => 'nullable|string|max:500',
            ]);

            // pph21_amount & net_amount otomatis dihitung oleh model boot
            $wd = ResellerWithdrawal::create([
                'reseller_id'  => $r->id,
                'amount'       => $data['amount'],
                'notes'        => $data['notes'] ?? null,
                'status'       => 'pending',
                'created_by'   => auth()->id(),
            ]);

            app(AppNotificationService::class)->notifyAdminWithdrawalRequest(
                $r->name,
                (int) $data['amount'],
                route('kemitraan.pencairan', ['focus' => $wd->id]),
                $r->id
            );

            return redirect()->route('reseller.withdrawals')
                ->with('success', 'Permintaan pencairan berhasil diajukan. Cetak surat pengajuan dari kolom Aksi.');
        } finally {
            $lock->release();
        }
    }

    public function saldoCancel(ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);
        // Reseller hanya boleh cancel saat status masih MENUNGGU.
        // Saat status DI PROSES (processing), reseller terkunci — hanya admin yang bisa lanjut.
        abort_if(!$withdrawal->canResellerModify(), 422,
            'Pencairan ini tidak bisa dibatalkan karena sudah ' . $withdrawal->statusLabel() . ' oleh admin.');

        // Snapshot amount sebelum delete untuk notif
        $cancelledAmount = (int) $withdrawal->amount;

        $withdrawal->delete();

        app(AppNotificationService::class)->notifyAdminWithdrawalCancelled(
            $r->name,
            $cancelledAmount,
            route('kemitraan.pencairan'),
            $r->id
        );

        return redirect()->route('reseller.withdrawals')
            ->with('success', 'Permintaan pencairan berhasil dibatalkan. Saldo dikembalikan.');
    }

    public function withdrawalHistory(Request $request)
    {
        $r = $this->reseller();

        $perPage = in_array((int) $request->input('per_page'), [10, 20, 30, 50])
                    ? (int) $request->input('per_page') : 10;

        $q = ResellerWithdrawal::where('reseller_id', $r->id)->latest();

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        $withdrawals = $q->paginate($perPage)->withQueryString();

        $totalDicairkan = (int) round((float) ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')
            ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(net_amount, amount)')));

        return view('reseller_portal.riwayat-pencairan', compact('r', 'withdrawals', 'perPage', 'totalDicairkan'));
    }

    public function transactions(Request $request)
    {
        $r = $this->reseller();
        $r->load('deductions');

        $allDeductions = CommissionDeduction::active()->orderBy('sort_order')->orderBy('id')->get();
        $selectedIds   = $r->deductions->pluck('id')->all();
        $appliedDeds   = $allDeductions->whereIn('id', $selectedIds)->values();

        // ── Filter tanggal ──────────────────────────────────────────────────
        $defaultFrom = now()->startOfMonth()->format('Y-m-d');
        $defaultTo   = now()->endOfMonth()->format('Y-m-d');
        $dateFrom    = $request->input('date_from', $defaultFrom);
        $dateTo      = $request->input('date_to',   $defaultTo);

        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m-d', $dateFrom)->startOfDay();
            $end   = \Carbon\Carbon::createFromFormat('Y-m-d', $dateTo)->endOfDay();
            if ($start->gt($end)) [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        } catch (\Throwable) {
            $start    = now()->startOfMonth()->startOfDay();
            $end      = now()->endOfMonth()->endOfDay();
            $dateFrom = $start->format('Y-m-d');
            $dateTo   = $end->format('Y-m-d');
        }

        $typeFilter = $request->input('type'); // 'credit'|'debit'|null

        // ── Saldo awal periode: net setelah semua beban & pencairan sebelum $start
        $revenueBefore = (float) DB::table('invoices')
            ->join('customers', 'invoices.customer_id', '=', 'customers.id')
            ->where('customers.reseller_id', $r->id)
            ->where('invoices.status', 'paid')
            ->whereNotNull('invoices.paid_at')
            ->where('invoices.paid_at', '<', $start)
            ->tap(fn($q) => $this->bagiHasilOnly($q, $r))
            ->sum(DB::raw('invoices.total_amount - COALESCE(invoices.admin_fee, 0)'));

        $bdBefore    = \App\Support\ResellerRevenue::breakdown($revenueBefore, $appliedDeds);
        $netBefore   = (int) $bdBefore['net'];
        // Saldo awal: hanya kurangi dengan pencairan yang sudah APPROVED.
        // Pencairan pending bukan transaksi keluar — masih bisa ditolak admin.
        $wdBefore    = (int) round((float) ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')
            ->where('approved_at', '<', $start)
            ->sum('amount'));
        $saldoAwal   = $netBefore - $wdBefore;

        // ── Revenue periode (untuk breakdown beban) ─────────────────────────
        $periodRevenue = (float) DB::table('invoices')
            ->join('customers', 'invoices.customer_id', '=', 'customers.id')
            ->where('customers.reseller_id', $r->id)
            ->where('invoices.status', 'paid')
            ->whereBetween('invoices.paid_at', [$start, $end])
            ->tap(fn($q) => $this->bagiHasilOnly($q, $r))
            ->sum(DB::raw('invoices.total_amount - COALESCE(invoices.admin_fee, 0)'));

        $bd = \App\Support\ResellerRevenue::breakdown($periodRevenue, $appliedDeds);

        // ── Transaksi Masuk: pembayaran invoice pelanggan reseller ──────────
        $credits = collect();
        if (!$typeFilter || $typeFilter === 'credit') {
            $payments = \App\Models\Payment::with(['invoice', 'customer:id,name,customer_id'])
                ->whereHas('customer', fn($q) => $q->where('reseller_id', $r->id))
                ->whereHas('invoice', fn($q) => $this->bagiHasilOnly($q, $r))
                ->whereBetween('paid_at', [$start, $end])
                ->orderBy('paid_at')
                ->get();

            foreach ($payments as $p) {
                $inv    = $p->invoice;
                $amount = (int) round($inv
                    ? max(0, (float) $inv->total_amount - (float) ($inv->admin_fee ?? 0))
                    : (float) $p->amount);
                $credits->push([
                    'date'        => $p->paid_at,
                    'type'        => 'credit',
                    'kind'        => 'payment',
                    'description' => 'Pembayaran ' . ($p->customer->name ?? '-') . ' (' . ($inv->invoice_number ?? $p->payment_number) . ')',
                    'reference'   => $inv->invoice_number ?? $p->payment_number,
                    'credit'      => $amount,
                    'debit'       => 0,
                    'status'      => null,
                    'method'      => $p->method ?? '-',
                    'balance'     => 0,
                    'sort_key'    => 0,
                ]);
            }
        }

        // ── Kumpulkan template beban periode ────────────────────────────────
        $bebanTemplate = [];
        if ($bd['ppn'] > 0) {
            $bebanTemplate[] = [
                'description' => 'PPN ' . \App\Support\ResellerRevenue::PPN_PERCENT . '%',
                'reference'   => 'BEBAN-PPN',
                'total'       => $bd['ppn'],
            ];
        }
        if ($bd['gov_total'] > 0) {
            $govChildren = array_values(array_filter(
                array_map(fn($g) => $g['amount'] > 0 ? [
                    'name'    => $g['name'],
                    'percent' => $g['percent'],
                    'amount'  => $g['amount'],
                ] : null, $bd['gov_lines'])
            ));
            $bebanTemplate[] = [
                'description' => 'Beban Pemerintah ' . \App\Support\ResellerRevenue::govPercentTotal() . '%',
                'reference'   => 'BEBAN-GOV',
                'total'       => $bd['gov_total'],
                'children'    => $govChildren,
            ];
        }
        foreach ($bd['beban_lines'] as $bl) {
            if ($bl['amount'] > 0) {
                $label = ($bl['value_type'] ?? 'percent') === 'nominal'
                    ? 'Rp ' . number_format($bl['nominal'], 0, ',', '.')
                    : $bl['percent'] . '%';
                $bebanTemplate[] = [
                    'description' => $bl['name'] . ' (' . $label . ')',
                    'reference'   => 'BEBAN-' . $bl['id'],
                    'total'       => $bl['amount'],
                ];
            }
        }

        // ── Pencairan dana yang sudah APPROVED saja ─────────────────────────
        // Pencairan pending bukan transaksi keluar — belum ada uang yang keluar
        // dari reseller. Pakai approved_at sebagai tanggal transaksi (bukan created_at).
        $withdrawals = ResellerWithdrawal::where('reseller_id', $r->id)
            ->where('status', 'completed')
            ->whereNotNull('approved_at')
            ->whereBetween('approved_at', [$start, $end])
            ->orderBy('approved_at')
            ->get();

        // Hitung rasio tiap pencairan untuk distribusi beban proporsional
        $totalWdAmount = $withdrawals->sum('amount') ?: 0;

        // ── Transaksi Keluar: beban (proporsional per pencairan) + pencairan ─
        $debits = collect();
        if (!$typeFilter || $typeFilter === 'debit') {

            // Sisa pembulatan beban agar total tepat (diserap pencairan terakhir)
            $bebanAccum = array_fill(0, count($bebanTemplate), 0);

            $wdList    = $withdrawals->values();
            $wdCount   = $wdList->count();
            $fallbackDate = $end; // jika tidak ada pencairan, pakai akhir bulan

            if ($wdCount === 0 && !empty($bebanTemplate)) {
                // Tidak ada pencairan — tampilkan beban di akhir periode
                foreach ($bebanTemplate as $bi => $bt) {
                    $debits->push([
                        'date'        => $fallbackDate,
                        'type'        => 'debit',
                        'kind'        => 'beban',
                        'description' => $bt['description'],
                        'reference'   => $bt['reference'],
                        'credit'      => 0,
                        'debit'       => $bt['total'],
                        'status'      => null,
                        'method'      => null,
                        'balance'     => 0,
                        'sort_key'    => $bi + 1,
                        'children'    => $bt['children'] ?? [],
                    ]);
                }
            }

            foreach ($wdList as $idx => $w) {
                $wdDate = $w->approved_at ?? $w->created_at;
                $wdRef  = 'WD-' . str_pad($w->id, 6, '0', STR_PAD_LEFT);
                $pph21  = (int) round((float) ($w->pph21_amount ?? 0));
                $net    = (int) round((float) ($w->net_amount ?? $w->amount));
                $isLast = ($idx === $wdCount - 1);

                // Beban proporsional untuk pencairan ini
                foreach ($bebanTemplate as $bi => $bt) {
                    if ($isLast) {
                        // Pencairan terakhir menyerap sisa agar total beban tepat
                        $amt = $bt['total'] - $bebanAccum[$bi];
                    } else {
                        $ratio = $totalWdAmount > 0 ? ($w->amount / $totalWdAmount) : (1 / $wdCount);
                        $amt   = (int) round($bt['total'] * $ratio);
                        $bebanAccum[$bi] += $amt;
                    }
                    if ($amt > 0) {
                        // Scale children amounts proportionally to this withdrawal's share
                        $childrenScaled = [];
                        if (!empty($bt['children'])) {
                            $childAccum = 0;
                            $childCount = count($bt['children']);
                            foreach ($bt['children'] as $ci => $ch) {
                                $isLastChild = ($ci === $childCount - 1);
                                $chAmt = $isLastChild
                                    ? $amt - $childAccum
                                    : (int) round($amt * ($ch['amount'] / $bt['total']));
                                $childAccum += $chAmt;
                                $childrenScaled[] = ['name' => $ch['name'], 'percent' => $ch['percent'], 'amount' => $chAmt];
                            }
                        }
                        $debits->push([
                            'date'        => $wdDate,
                            'type'        => 'debit',
                            'kind'        => 'beban',
                            'description' => $bt['description'],
                            'reference'   => $bt['reference'] . '-' . $w->id,
                            'credit'      => 0,
                            'debit'       => $amt,
                            'status'      => null,
                            'method'      => null,
                            'balance'     => 0,
                            'sort_key'    => $bi + 1,
                            'display_key' => $bi + 1,
                            'children'    => $childrenScaled,
                            'group_id'    => $w->id,
                        ]);
                    }
                }

                $wdSortBase = count($bebanTemplate) + 10;

                // Baris pencairan
                $debits->push([
                    'date'        => $wdDate,
                    'type'        => 'debit',
                    'kind'        => 'withdrawal',
                    'description' => 'Pencairan Dana' . ($w->notes ? ' — ' . $w->notes : ''),
                    'reference'   => $wdRef,
                    'credit'      => 0,
                    'debit'       => $pph21 > 0 ? $net : (int) round((float) $w->amount),
                    'status'      => $w->status,
                    'method'      => null,
                    'balance'     => 0,
                    'sort_key'    => $wdSortBase,
                    'display_key' => $wdSortBase + 20,  // highest in group → first in desc display
                    'group_id'    => $w->id,
                ]);

                // PPh 21
                if ($pph21 > 0) {
                    $debits->push([
                        'date'        => $wdDate,
                        'type'        => 'debit',
                        'kind'        => 'pph21',
                        'description' => 'PPh 21 Pencairan (' . $wdRef . ')',
                        'reference'   => $wdRef . '-PPH21',
                        'credit'      => 0,
                        'debit'       => $pph21,
                        'status'      => $w->status,
                        'method'      => null,
                        'balance'     => 0,
                        'sort_key'    => $wdSortBase + 10,
                        'display_key' => $wdSortBase + 15,  // below withdrawal, above beban
                        'group_id'    => $w->id,
                    ]);
                }
            }
        }

        // ── Gabung, hitung saldo berjalan (ascending), lalu balik untuk tampilan
        // sort_key: payment=0, PPN=1, gov=2-4, custom=5+, withdrawal=N+10, pph21=N+20
        // Ascending: PPN dipotong duluan → pph21 terakhir (urutan alur kaskade)
        // Descending: pph21 paling atas → PPN paling bawah (sesuai urutan tampilan)
        $all     = $credits->concat($debits)->sortBy([['date', 'asc'], ['sort_key', 'asc']])->values();
        $running = $saldoAwal;
        $all     = $all->map(function ($row) use (&$running) {
            $running += $row['credit'] - $row['debit'];
            return array_merge($row, ['balance' => $running]);
        })->sortBy([['date', 'desc'], ['sort_key', 'desc']])->values();

        // ── Paginasi manual ─────────────────────────────────────────────────
        $perPage  = in_array((int) $request->input('per_page'), [10, 20, 30, 50])
                        ? (int) $request->input('per_page')
                        : 10;
        $page     = max(1, (int) $request->input('page', 1));
        $total    = $all->count();
        $items    = $all->slice(($page - 1) * $perPage, $perPage)->values();

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $items, $total, $perPage, $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );

        $totalCredit      = $credits->sum('credit');
        $totalDebit       = $debits->sum('debit');
        $totalWithdrawal  = $debits->where('kind', 'withdrawal')->sum('debit');
        $totalBebanPajak  = $debits->whereIn('kind', ['beban', 'pph21'])->sum('debit');
        $saldoAkhir       = $saldoAwal + $totalCredit - $totalDebit;

        return view('reseller_portal.transaksi', compact(
            'r', 'paginator', 'dateFrom', 'dateTo', 'typeFilter', 'perPage',
            'totalCredit', 'totalDebit', 'totalWithdrawal', 'totalBebanPajak', 'saldoAwal', 'saldoAkhir'
        ));
    }

    // ── Customer actions (ownership-scoped) ──────────────────────────────────

    private function ownsCustomer(Customer $customer): void
    {
        $r = $this->reseller();
        abort_if($customer->reseller_id !== $r->id, 403, 'Pelanggan ini bukan milik Anda.');
    }

    public function customerSuspend(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        return app(CustomerController::class)->suspend($request, $customer);
    }

    /** Kirim ulang notifikasi WA isolir (untuk pelanggan yang sudah berstatus isolir). */
    public function customerNotifySuspension(Customer $customer)
    {
        $this->ownsCustomer($customer);
        return app(CustomerController::class)->notifySuspension($customer);
    }

    public function customerUploadKtpPhoto(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        return app(CustomerController::class)->uploadKtpPhoto($request, $customer);
    }

    public function customerUploadHousePhoto(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        return app(CustomerController::class)->uploadHousePhoto($request, $customer);
    }

    /**
     * Atur password portal pelanggan (reseller hanya untuk pelanggannya sendiri).
     * Versi plain disimpan terenkripsi via cast 'encrypted' di Customer model
     * supaya bisa di-show ulang di halaman detail.
     */
    public function customerSetPortalPassword(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        $request->validate([
            'portal_password' => 'required|string|min:6|confirmed',
        ], [
            'portal_password.required'  => 'Password wajib diisi.',
            'portal_password.min'       => 'Password minimal 6 karakter.',
            'portal_password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);
        $customer->update(['portal_password' => $request->portal_password]);
        return back()->with('success', 'Password portal pelanggan berhasil diperbarui.');
    }

    public function customerActivate(Customer $customer)
    {
        $this->ownsCustomer($customer);
        return app(CustomerController::class)->activate($customer);
    }

    public function customerSetTemporarilyOff(Request $request, Customer $customer)
    {
        return $this->createStatusRequest($customer, 'set_off', $request->input('notes'));
    }

    public function customerUnsetTemporarilyOff(Request $request, Customer $customer)
    {
        return $this->createStatusRequest($customer, 'unset_off', $request->input('notes'));
    }

    public function customerSetInactive(Request $request, Customer $customer)
    {
        return $this->createStatusRequest($customer, 'set_inactive', $request->input('notes'));
    }

    public function customerSetActive(Request $request, Customer $customer)
    {
        return $this->createStatusRequest($customer, 'set_active', $request->input('notes'));
    }

    private function createStatusRequest(Customer $customer, string $type, ?string $notes = null)
    {
        $this->ownsCustomer($customer);
        $r = $this->reseller();

        // Cek apakah sudah ada request pending dengan tipe sama untuk customer ini
        $existing = \App\Models\CustomerChangeRequest::where('customer_id', $customer->id)
            ->where('status', 'pending')
            ->where('request_type', $type)
            ->first();

        if ($existing) {
            return back()->with('error', 'Sudah ada request yang menunggu persetujuan untuk pelanggan ini.');
        }

        $newStatus = match ($type) {
            'set_off'      => 'off_sementara',
            'unset_off'    => 'active',
            'set_inactive' => 'inactive',
            'set_active'   => 'active',
            default        => $customer->status,
        };

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => $customer->id,
            'request_type' => $type,
            'old_data'     => ['status' => $customer->status, 'service_status' => $customer->service_status],
            'new_data'     => ['status' => $newStatus],
            'notes'        => $notes,
            'status'       => 'pending',
        ]);

        app(AppNotificationService::class)->notifyAdminChangeRequest(
            $r->name,
            $customer->name,
            route('kemitraan.request-update.show', $cr),
            $r->id
        );

        return back()->with('success', 'Permintaan dikirim ke admin untuk disetujui.');
    }

    // ── Customer CRUD (via request approval) ────────────────────────────────

    public function customerCreate(Request $request)
    {
        $r           = $this->reseller();
        $packages    = $this->resellerPackages($r, 'price');
        $zones       = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get();
        // Scope semua perangkat ke reseller yang login — admin tidak boleh "bocor".
        $oltDevices  = \App\Models\OltDevice::where('reseller_id', $r->id)
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(['id','name','device_type']);
        $mikrotikDevices = \App\Models\MikrotikDevice::where('reseller_id', $r->id)
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get();
        $odps        = \App\Models\Odp::with('zone')
                        ->withCount('customers')
                        ->where('reseller_id', $r->id)
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get();
        // Hanya addon milik reseller ini.
        $addons      = \App\Models\Addon::active()->where('reseller_id', $r->id)->orderBy('sort_order')->orderBy('name')->get();
        $addonsList  = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();

        // Mode edit: jika ada ?edit={cr_id}, prefill dari change request yang sedang pending
        $editingRequest = null;
        $prospectData   = [];
        if ($editId = $request->query('edit')) {
            $editingRequest = \App\Models\CustomerChangeRequest::where('id', $editId)
                ->where('reseller_id', $r->id)
                ->where('request_type', 'create')
                ->where('status', 'pending')
                ->firstOrFail();
            $prospectData = (array) ($editingRequest->new_data ?? []);
        }

        $generatedId = $editingRequest ? '' : \App\Models\Customer::generateId();
        // PPPoE scope ke reseller ini → username boleh sama dengan reseller lain
        $pppoe       = \App\Models\Customer::generatePppoe($prospectData['customer_id_suggest'] ?? $generatedId ?? '', $r->id);

        return view('reseller_portal.customer-create', compact(
            'r', 'packages', 'zones', 'oltDevices', 'mikrotikDevices',
            'odps', 'generatedId', 'pppoe', 'addons', 'addonsList', 'prospectData', 'editingRequest'
        ));
    }

    public function customerEdit(Customer $customer)
    {
        $this->ownsCustomer($customer);
        $r        = $this->reseller();
        $packages = $this->resellerPackages($r, 'name');
        // Pastikan paket yang sedang dipakai customer tetap muncul, walau sudah di-hidden admin.
        if ($customer->package_id && !$packages->firstWhere('id', $customer->package_id)) {
            if ($currentPkg = \App\Models\Package::find($customer->package_id)) {
                $packages = $packages->push($currentPkg)->sortBy('name')->values();
            }
        }
        // Hanya addon milik reseller ini.
        $addons          = \App\Models\Addon::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name', 'price']);
        $zones           = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name']);
        $odps            = \App\Models\Odp::where('reseller_id', $r->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = \App\Models\MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'host']);
        // PPPoE default: pakai customer_id + domain default dari setting
        $pppoe = \App\Models\Customer::generatePppoe($customer->customer_id ?? '', $r->id);
        return view('reseller_portal.customer-form', compact('r', 'customer', 'packages', 'addons', 'zones', 'odps', 'mikrotikDevices', 'pppoe'));
    }

    public function customerShow(Customer $customer)
    {
        $this->ownsCustomer($customer);
        $r = $this->reseller();
        $customer->load(['package', 'zone', 'odp', 'oltDevice', 'mikrotikDevice', 'usage']);
        // customerAddons di halaman show pelanggan reseller — pelanggan mungkin masih
        // punya addon admin lama (legacy data). Tampilkan apapun yang ada di addon_ids,
        // tapi tag visual menandai milik reseller vs bukan dilakukan di view bila perlu.
        $customerAddons = !empty($customer->addon_ids)
            ? \App\Models\Addon::whereIn('id', $customer->addon_ids)->orderBy('sort_order')->orderBy('name')->get()
            : collect();
        $invoices        = $customer->invoices()->with('package')->latest()->limit(12)->get();
        $payments        = $customer->payments()->with('invoice')->latest()->limit(10)->get();
        $pointsHistory   = $customer->points()->with('invoice')->latest()->take(20)->get();
        $installationTicket = \App\Models\Ticket::where('type', 'pemasangan')
                                ->where('customer_id', $customer->id)
                                ->with(['technicians', 'prospect'])
                                ->latest()->first();
        $pendingRequests = \App\Models\CustomerChangeRequest::where('customer_id', $customer->id)
            ->where('status', 'pending')->latest()->get();
        $odps = \App\Models\Odp::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = MikrotikDevice::where('reseller_id', $r->id)
            ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'host']);
        $oltDevices = \App\Models\OltDevice::where('reseller_id', $r->id)
            ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'host', 'device_type']);
        return view('reseller_portal.customer-show', compact(
            'r', 'customer', 'pendingRequests',
            'customerAddons', 'invoices', 'payments', 'pointsHistory', 'installationTicket', 'odps',
            'mikrotikDevices', 'oltDevices'
        ));
    }

    /**
     * Cek power ONU pelanggan reseller via Telnet ke OLT milik reseller.
     */
    public function customerOnuPower(Customer $customer)
    {
        $this->ownsCustomer($customer);
        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['success' => false, 'message' => 'Port atau ONU ID belum diisi'], 422);
        }
        if (!$customer->olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Pelanggan belum di-assign ke OLT device'], 422);
        }

        $r   = $this->reseller();
        $olt = \App\Models\OltDevice::where('id', $customer->olt_device_id)
            ->where('reseller_id', $r->id)->first();
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT device tidak ditemukan / bukan milik reseller'], 403);
        }

        $telnetDev = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc = new \App\Services\OltService();
        if (!$svc->connect($telnetDev)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal koneksi Telnet ke OLT: ' . ($svc->getLastError() ?: 'unknown'),
            ]);
        }

        $result = $svc->getOnuPowerAttenuation($customer->olt_port, $customer->olt_ont_id);
        $svc->disconnect();

        return response()->json($result);
    }

    /**
     * Ambil detail ONU pelanggan reseller via Telnet — `show gpon onu detail-info`.
     */
    public function customerOnuDetail(\Illuminate\Http\Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['error' => 'Port dan ONU ID belum diisi'], 422);
        }
        if (!$customer->olt_device_id) {
            return response()->json(['error' => 'Pelanggan belum di-assign ke OLT device'], 422);
        }

        $r   = $this->reseller();
        $olt = \App\Models\OltDevice::where('id', $customer->olt_device_id)
            ->where('reseller_id', $r->id)->first();
        if (!$olt) {
            return response()->json(['error' => 'OLT device tidak ditemukan / bukan milik reseller'], 403);
        }

        $cacheKey = 'onu_detail_' . $customer->id . '_' . md5($customer->olt_port . '|' . $customer->olt_ont_id);
        $ttl      = 180;

        if (!$request->boolean('refresh')) {
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if ($cached) {
                return response()->json(array_merge($cached['detail'], [
                    '_cached'    => true,
                    '_cached_at' => $cached['at'],
                ]));
            }
        }

        $telnetDev = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc = new \App\Services\OltService();
        if (!$svc->connect($telnetDev)) {
            return response()->json(['error' => 'Gagal koneksi Telnet ke OLT: ' . ($svc->getLastError() ?: 'unknown')], 503);
        }

        try {
            $detail = $svc->getOntDetail($customer->olt_port, $customer->olt_ont_id);
        } finally {
            $svc->disconnect();
        }

        if (empty($detail)) {
            return response()->json(['error' => "ONU {$customer->olt_port}:{$customer->olt_ont_id} tidak ditemukan di OLT"], 404);
        }

        \Illuminate\Support\Facades\Cache::put($cacheKey, ['detail' => $detail, 'at' => now()->toDateTimeString()], $ttl);
        return response()->json(array_merge($detail, ['_cached' => false, '_cached_at' => null]));
    }

    /**
     * Reboot ONU pelanggan reseller via Telnet ke OLT milik reseller.
     */
    public function customerOnuReboot(Customer $customer)
    {
        $this->ownsCustomer($customer);
        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['success' => false, 'message' => 'Port atau ONU ID belum diisi'], 422);
        }
        if (!$customer->olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Pelanggan belum di-assign ke OLT device'], 422);
        }

        $r   = $this->reseller();
        $olt = \App\Models\OltDevice::where('id', $customer->olt_device_id)
            ->where('reseller_id', $r->id)->first();
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT device tidak ditemukan / bukan milik reseller'], 403);
        }

        $telnetDev = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc = new \App\Services\OltService();
        if (!$svc->connect($telnetDev)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal koneksi Telnet ke OLT: ' . ($svc->getLastError() ?: 'unknown'),
            ]);
        }

        $result = $svc->rebootOnu($customer->olt_port, $customer->olt_ont_id);
        $svc->disconnect();

        return response()->json($result);
    }

    /**
     * Ping pelanggan reseller via MikroTik dengan scope ownership.
     * Support PPPoE (cari IP dari sesi aktif) dan Static IP (ping IP langsung).
     */
    public function customerPing(Customer $customer)
    {
        $this->ownsCustomer($customer);

        // Deteksi mode koneksi
        $isStatic = $customer->connection_type === 'static'
                 || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        if (!$isStatic && !$customer->pppoe_username) {
            return response()->json(['success' => false, 'message' => 'Pelanggan tidak punya PPPoE username atau IP statis.'], 422);
        }
        if ($isStatic && !$customer->ip_address) {
            return response()->json(['success' => false, 'message' => 'Pelanggan static tapi IP address belum diatur.'], 422);
        }

        $r       = $this->reseller();
        $service = new MikrotikService();
        $devices = $customer->mikrotik_device_id
            ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('reseller_id', $r->id)->where('is_active', true)->get()
            : MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->get();

        if ($devices->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada MikroTik aktif untuk reseller ini.'], 422);
        }

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;

                if ($isStatic) {
                    // Ping langsung ke IP statis pelanggan
                    $ip = $customer->ip_address;
                    $result = $service->ping($ip, 4);
                    $service->disconnect();
                    $result['ip']         = $ip;
                    $result['mikrotik']   = $device->name;
                    $result['pppoe_user'] = $customer->customer_id ?: $customer->name;
                    return response()->json($result);
                }

                // PPPoE: cari sesi aktif dulu, baru ping IP-nya
                $session = $service->getActivePppoeSession($customer->pppoe_username);
                $ip = $session['address'] ?? null;
                if (!$ip) {
                    $service->disconnect();
                    continue;
                }
                $result = $service->ping($ip, 4);
                $service->disconnect();

                $result['ip']         = $ip;
                $result['mikrotik']   = $device->name;
                $result['pppoe_user'] = $customer->pppoe_username;
                return response()->json($result);
            } catch (\Throwable) {
                try { $service->disconnect(); } catch (\Throwable) {}
            }
        }

        return response()->json([
            'success' => false,
            'message' => $isStatic
                ? 'Tidak bisa konek ke MikroTik untuk ping IP static.'
                : 'Pelanggan sedang offline atau tidak ada sesi PPPoE aktif.',
        ]);
    }

    /**
     * Sinkronkan ulang data pelanggan ke MikroTik (tulis ulang secret PPPoE /
     * simple queue agar sesuai data DB). Pakai profile ISOLIR kalau status isolir.
     */
    public function customerResync(Customer $customer)
    {
        $this->ownsCustomer($customer);
        $customer->load(['package', 'mikrotikDevice']);

        $r       = $this->reseller();
        $device  = $customer->mikrotikDevice;
        // Hanya device milik reseller ini yang boleh dipakai
        if ($device && $device->reseller_id !== $r->id) $device = null;

        $devices = $device
            ? collect([$device])
            : MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->get();

        if ($devices->isEmpty()) {
            return back()->with('error', 'Tidak ada MikroTik aktif milik Anda untuk sinkronisasi.');
        }

        $isIsolir = $customer->service_status === 'isolir'
            || in_array($customer->status, ['suspended', 'temporarily_off', 'off_sementara'], true);

        $svc = new MikrotikService();
        $okMsg = []; $failMsg = [];

        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $failMsg[] = "{$dev->name}: " . ($svc->getLastError() ?: 'gagal konek');
                    continue;
                }

                if ($customer->pppoe_username) {
                    // PPPoE: tulis ulang secret (username/password/profile) sesuai data DB
                    $profile = $isIsolir ? 'ISOLIR' : ($customer->package?->mikrotik_profile ?? 'default');
                    $ok = $svc->addPPPoEUser(
                        $customer->pppoe_username,
                        (string) $customer->pppoe_password,
                        $profile,
                        'pppoe',
                        $customer->pppoeComment()
                    );
                    $ok ? $okMsg[] = "{$dev->name} (PPPoE \"{$customer->pppoe_username}\" → {$profile})"
                        : $failMsg[] = "{$dev->name}: " . ($svc->getLastError() ?: 'gagal tulis secret');
                } elseif ($customer->ip_address) {
                    // Static: re-push simple queue + address-list sesuai status
                    $name = $customer->customer_id ?: ('static-' . $customer->id);
                    $pkg  = $customer->package;
                    if ($pkg) {
                        $qd = MikrotikService::buildQueueDataForPackage($pkg);
                        $svc->upsertSimpleQueue($name, $customer->ip_address, $qd['max_limit'], $customer->name, $qd['opts']);
                    }
                    $svc->applyStaticAddressList($customer->ip_address, !$isIsolir, $customer->name);
                    $okMsg[] = "{$dev->name} (Static IP {$customer->ip_address})";
                } else {
                    $failMsg[] = "{$dev->name}: pelanggan tidak punya PPPoE username / IP statis";
                }

                $svc->disconnect();
            } catch (\Throwable $e) {
                $failMsg[] = "{$dev->name}: " . $e->getMessage();
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        if ($okMsg && !$failMsg) {
            return back()->with('success', 'Sinkronisasi berhasil ke: ' . implode(', ', $okMsg) . '.');
        }
        if ($okMsg && $failMsg) {
            return back()->with('success', 'Sebagian sinkron: ' . implode(', ', $okMsg)
                . '. Gagal: ' . implode(' | ', $failMsg));
        }
        return back()->with('error', 'Sinkronisasi gagal: ' . implode(' | ', $failMsg));
    }

    public function customerPppoeSession(Customer $customer)
    {
        $this->ownsCustomer($customer);
        if (!$customer->pppoe_username) {
            return response()->json(['online' => false]);
        }
        $service = new MikrotikService();
        $devices = $customer->mikrotik_device_id
            ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
            : MikrotikDevice::where('reseller_id', $this->reseller()->id)->where('is_active', true)->get();

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;
                $s = $service->getActivePppoeSession($customer->pppoe_username);
                $service->disconnect();
                if ($s) {
                    $bytesIn  = (int) ($s['bytes-in']  ?? 0);
                    $bytesOut = (int) ($s['bytes-out'] ?? 0);
                    // Akumulasi bulanan (tahan reconnect); tampilkan total akumulasi.
                    $usage = \App\Models\CustomerUsage::accumulate($customer->id, $bytesIn, $bytesOut, [
                        'uptime'     => $s['uptime']    ?? null,
                        'ip_address' => $s['address']   ?? null,
                        'caller_id'  => $s['caller-id'] ?? null,
                    ]);
                    return response()->json([
                        'online'    => true,
                        'address'   => $s['address']   ?? null,
                        'uptime'    => $s['uptime']    ?? null,
                        'bytes_in'  => $usage->bytes_in,
                        'bytes_out' => $usage->bytes_out,
                    ]);
                }
            } catch (\Throwable) {}
        }
        return response()->json(['online' => false]);
    }

    /**
     * Endpoint polling untuk grafik traffic PPPoE pelanggan reseller.
     * Selalu return JSON walaupun ada exception, agar JS tidak salah parse.
     */
    public function customerPppoeTraffic(Customer $customer)
    {
        try {
            $this->ownsCustomer($customer);
            if (!$customer->pppoe_username) {
                return response()->json(['online' => false, 'rx_bps' => 0, 'tx_bps' => 0]);
            }

            // Cache 8 dtk: banyak viewer/poll pelanggan yang sama berbagi 1 login ke router
            // → cegah flood login yang bikin MikroTik overload. Traffik ~real-time cukup.
            $payload = \Cache::remember("pppoe_traffic_{$customer->id}", 8, function () use ($customer) {
                $service = new MikrotikService();
                $devices = $customer->mikrotik_device_id
                    ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
                    : MikrotikDevice::where('reseller_id', $this->reseller()->id)->where('is_active', true)->get();

                foreach ($devices as $device) {
                    try {
                        if (!$service->connect($device)) continue;
                        $ifName = $service->findPppoeInterfaceName($customer->pppoe_username);
                        if (!$ifName) { $service->disconnect(); continue; }
                        $traffic = $service->getInterfaceTraffic($ifName);
                        $session = $service->getActivePppoeSession($customer->pppoe_username);
                        $service->disconnect();
                        return [
                            'online'     => true,
                            'interface'  => $ifName,
                            'mikrotik'   => $device->name,
                            'rx_bps'     => (int) ($traffic['rx-bits-per-second'] ?? 0),
                            'tx_bps'     => (int) ($traffic['tx-bits-per-second'] ?? 0),
                            'session_ip' => $session['address'] ?? null,
                        ];
                    } catch (\Throwable $e) {
                        \Log::warning('customerPppoeTraffic device error: ' . $e->getMessage(), ['device' => $device->name]);
                        try { $service->disconnect(); } catch (\Throwable) {}
                    }
                }
                return ['online' => false, 'rx_bps' => 0, 'tx_bps' => 0];
            });

            return response()->json($payload);
        } catch (\Throwable $e) {
            \Log::error('customerPppoeTraffic fatal: ' . $e->getMessage(), ['customer_id' => $customer->id]);
            return response()->json([
                'online' => false, 'rx_bps' => 0, 'tx_bps' => 0,
                'error'  => $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Redirect ke IP sesi PPPoE pelanggan (tombol Remote Modem).
     */
    public function customerRemoteModem(Customer $customer)
    {
        $this->ownsCustomer($customer);
        if (!$customer->pppoe_username) {
            abort(404, 'Pelanggan tidak memiliki PPPoE username.');
        }
        $service = new MikrotikService();
        $devices = $customer->mikrotik_device_id
            ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
            : MikrotikDevice::where('reseller_id', $this->reseller()->id)->where('is_active', true)->get();

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;
                $s = $service->getActivePppoeSession($customer->pppoe_username);
                $service->disconnect();
                if ($s && !empty($s['address'])) {
                    return redirect()->away('http://' . $s['address']);
                }
            } catch (\Throwable) {}
        }
        abort(404, 'Sesi PPPoE pelanggan tidak aktif. Modem tidak bisa diakses.');
    }

    public function customerAutoLinkTr069(Customer $customer)
    {
        $this->ownsCustomer($customer);

        if (!$customer->pppoe_username) {
            return response()->json(['ok' => false, 'message' => 'Pelanggan tidak memiliki PPPoE username.']);
        }

        try {
            $svc    = new \App\Services\GenieacsService();
            $device = $svc->findDeviceByPppoeUsername($customer->pppoe_username);
        } catch (\Throwable) {
            return response()->json(['ok' => false, 'message' => 'Gagal terhubung ke GenieACS.']);
        }

        if (!$device) {
            return response()->json(['ok' => false, 'message' => 'Tidak ada perangkat GenieACS dengan PPPoE "' . $customer->pppoe_username . '".']);
        }

        $deviceId = $device['_id'];
        Customer::where('genieacs_device_id', $deviceId)->where('id', '!=', $customer->id)->update(['genieacs_device_id' => null]);
        $customer->update(['genieacs_device_id' => $deviceId]);
        \Illuminate\Support\Facades\Cache::forget('genieacs_device_' . md5($deviceId));

        return response()->json([
            'ok'        => true,
            'device_id' => $deviceId,
            'message'   => 'Perangkat TR-069 berhasil ditautkan otomatis.',
        ]);
    }

    /**
     * Reseller mengajukan PERMINTAAN edit data teknis pelanggan.
     * Dibuat sebagai CustomerChangeRequest type='technical' — admin perlu
     * approve, lalu admin yang akan apply perubahan + sync MikroTik.
     *
     * Field yang termasuk teknis:
     *   - Koneksi: mikrotik_device_id, pppoe_username, pppoe_password, ip_address
     *   - GPON:    olt_device_id, odp_id, olt_port, olt_ont_id, olt_sn, modem_sn
     */
    public function customerUpdateTechnical(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        $r = $this->reseller();
        $data = $request->validate([
            // Koneksi & MikroTik
            'connection_type'    => 'nullable|in:pppoe,static',
            'mikrotik_device_id' => ['nullable', Rule::exists('mikrotik_devices', 'id')->where('reseller_id', $r->id)],
            'pppoe_username'     => ['nullable', 'string', 'max:100', Rule::unique('customers', 'pppoe_username')->ignore($customer->id)],
            'pppoe_password'     => 'nullable|string|max:100',
            'ip_address'         => 'nullable|ip',
            'netmask'            => 'nullable|string|max:45',
            'gateway'            => 'nullable|string|max:45',
            'dns'                => 'nullable|string|max:255',
            // GPON / Perangkat lapangan
            'olt_device_id' => ['nullable', Rule::exists('olt_devices', 'id')->where('reseller_id', $r->id)],
            'odp_id'        => ['nullable', Rule::exists('odps', 'id')->where('reseller_id', $r->id)],
            'olt_port'      => 'nullable|string|max:50',
            'olt_ont_id'    => 'nullable|string|max:50',
            'olt_sn'        => 'nullable|string|max:100',
            'modem_sn'      => 'nullable|string|max:100',
            'admin_notes'   => 'nullable|string|max:500',
        ]);

        // Saat ganti ke static: kosongkan kredensial PPPoE agar tidak ambigu
        if (($data['connection_type'] ?? null) === 'static') {
            $data['pppoe_username'] = null;
            $data['pppoe_password'] = null;
        }

        $adminNotes = $data['admin_notes'] ?? null;
        unset($data['admin_notes']);

        // Filter hanya field yang DIUBAH (beda dari current value) untuk request yang ringkas
        $newData = [];
        $oldData = [];
        foreach ($data as $key => $newVal) {
            $oldVal = $customer->{$key};
            // Normalize comparison: cast ke string supaya null vs '' vs 0 dianggap sama saat user kosongkan
            $oldStr = $oldVal === null ? '' : (string) $oldVal;
            $newStr = $newVal === null ? '' : (string) $newVal;
            if ($oldStr !== $newStr) {
                $newData[$key] = $newVal;
                $oldData[$key] = $oldVal;
            }
        }

        if (empty($newData)) {
            return back()->with('error', 'Tidak ada perubahan data teknis yang dideteksi.');
        }

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => $customer->id,
            'request_type' => 'technical',
            'old_data'     => $oldData,
            'new_data'     => $newData,
            'notes'        => $adminNotes,
            'status'       => 'pending',
        ]);

        app(AppNotificationService::class)->notifyAdminChangeRequest(
            $r->name,
            $customer->name,
            route('kemitraan.request-update.show', $cr),
            $r->id
        );

        return back()->with('success', 'Permintaan edit data teknis dikirim ke admin untuk disetujui. Perubahan akan diterapkan + sync ke MikroTik setelah approval.');
    }

    /**
     * @deprecated Method lama yang langsung apply perubahan teknis.
     * Disisakan untuk backward compat & internal use saat admin approve request.
     * Caller eksternal sebaiknya pakai customerUpdateTechnical (request workflow).
     */
    private function applyTechnicalChanges(Customer $customer, array $data): string
    {
        // Snapshot perubahan PPPoE/MikroTik untuk sync ke router
        $oldUsername  = $customer->pppoe_username;
        $oldPassword  = $customer->pppoe_password;
        $oldDeviceId  = $customer->mikrotik_device_id;
        $oldIp        = $customer->ip_address;

        $customer->update($data);

        // Sync ke MikroTik kalau PPPoE / device berubah dan customer aktif
        $extraMsg = '';
        $usernameChanged = $oldUsername !== $customer->pppoe_username;
        $passwordChanged = $oldPassword !== $customer->pppoe_password;
        $deviceChanged   = (int) $oldDeviceId !== (int) $customer->mikrotik_device_id;
        $ipChanged       = $oldIp !== $customer->ip_address;

        if (($usernameChanged || $passwordChanged || $deviceChanged) && $customer->pppoe_username && $customer->mikrotik_device_id) {
            $customer->load(['package', 'mikrotikDevice']);
            $service = new MikrotikService();
            $device  = $customer->mikrotikDevice;

            try {
                // Kalau username/device berubah, hapus secret lama dari device lama
                if ($oldUsername && ($usernameChanged || $deviceChanged) && $oldDeviceId) {
                    $oldDevice = MikrotikDevice::find($oldDeviceId);
                    if ($oldDevice && $service->connect($oldDevice)) {
                        $service->deleteUser($oldUsername);
                        $service->disconnect();
                    }
                }

                // Tambah/update secret di device baru dengan profile sesuai paket atau ISOLIR
                if ($device && $service->connect($device)) {
                    $isIsolir = $customer->service_status === 'isolir'
                        || in_array($customer->status, ['suspended', 'temporarily_off'], true);
                    $profile  = $isIsolir ? 'ISOLIR' : ($customer->package?->mikrotik_profile ?? 'default');
                    $ok = $service->addPPPoEUser(
                        $customer->pppoe_username,
                        (string) $customer->pppoe_password,
                        $profile,
                        'pppoe',
                        $customer->pppoeComment()
                    );
                    $service->disconnect();
                    $extraMsg = $ok
                        ? " PPPoE \"{$customer->pppoe_username}\" disinkronkan ke MikroTik {$device->name}."
                        : " Peringatan: gagal sinkron ke MikroTik {$device->name} — cek koneksi.";
                }
            } catch (\Throwable $e) {
                \Log::warning("Reseller updateTechnical sync MikroTik gagal: " . $e->getMessage());
                $extraMsg = " Peringatan: gagal sinkron ke MikroTik.";
            }
        }

        // Sync simple queue kalau IP statis berubah (tanpa pppoe)
        if ($ipChanged && !$customer->pppoe_username && $customer->ip_address && $customer->mikrotik_device_id) {
            $customer->load(['package', 'mikrotikDevice']);
            try {
                $pkg = $customer->package;
                if ($pkg) {
                    $qd      = MikrotikService::buildQueueDataForPackage($pkg);
                    $name    = $customer->customer_id ?: ('static-' . $customer->id);
                    $service = new MikrotikService();
                    if ($service->connect($customer->mikrotikDevice)) {
                        $service->upsertSimpleQueue($name, $customer->ip_address, $qd['max_limit'], $customer->name, $qd['opts']);
                        $service->disconnect();
                        $extraMsg = " Simple queue di MikroTik diperbarui.";
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning("Reseller updateTechnical sync queue gagal: " . $e->getMessage());
            }
        }

        return $extraMsg;
    }

    public function customerUploadFieldPhotos(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        $r = $this->reseller();

        $photoFields = ['photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'];
        if ($msg = $this->detectFileUploadError($request, $photoFields)) {
            return back()->withInput()->with('error', $msg);
        }

        $request->validate([
            'photo_house'     => 'nullable|image|max:5120',
            'photo_modem'     => 'nullable|image|max:5120',
            'photo_odp'       => 'nullable|image|max:5120',
            'photo_fo_power'  => 'nullable|image|max:5120',
            'photo_speedtest' => 'nullable|image|max:5120',
            'notes'           => 'nullable|string|max:500',
        ]);

        $fields = ['photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'];
        $newData = [];
        $oldData = [];

        foreach ($fields as $field) {
            if ($request->hasFile($field)) {
                $oldData[$field] = $customer->$field;
                $newData[$field] = $this->storeUpload($request->file($field), 'customer-requests/field-photos');
            }
        }

        if (empty($newData)) {
            return back()->with('error', 'Tidak ada foto yang dipilih.');
        }

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => $customer->id,
            'request_type' => 'field_photos',
            'old_data'     => $oldData,
            'new_data'     => $newData,
            'notes'        => $request->input('notes'),
            'status'       => 'pending',
        ]);

        app(AppNotificationService::class)->notifyAdminChangeRequest(
            $r->name,
            $customer->name,
            route('kemitraan.request-update.show', $cr),
            $r->id
        );

        return back()->with('success', 'Foto data lapangan dikirim ke admin untuk disetujui.');
    }

    public function customerStoreRequest(Request $request)
    {
        $r = $this->reseller();

        // Deteksi upload yang gagal di level PHP (sebelum validate).
        if ($msg = $this->detectFileUploadError($request, ['ktp_photo', 'photo_house'])) {
            return back()->withInput()->with('error', $msg);
        }

        // Edit mode: hidden field `edit_request_id` menandakan update request yang ada
        $editingRequest = null;
        if ($editId = $request->input('edit_request_id')) {
            $editingRequest = \App\Models\CustomerChangeRequest::where('id', $editId)
                ->where('reseller_id', $r->id)
                ->where('request_type', 'create')
                ->where('status', 'pending')
                ->firstOrFail();
        }

        // No. KTP & Foto KTP TIDAK wajib (boleh dilengkapi nanti oleh admin).
        $ktpRule = 'nullable|image|max:10240';

        $data = $request->validate([
            'name'                 => 'required|string|max:150',
            'whatsapp'             => 'required|string|max:20|regex:/^[0-9+\-\s]{8,}$/',
            'email'                => 'nullable|email',
            'id_card'              => 'nullable|string|max:30|regex:/^[0-9]{6,20}$/',
            'address'              => 'required|string',
            'zone_id'              => ['required', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'package_id'           => ['required', Rule::in($this->resellerPackageIds($r))],
            'addon_ids'            => 'nullable|array',
            'addon_ids.*'          => ['integer', Rule::exists('addons', 'id')->where('reseller_id', $r->id)],
            'join_date'            => 'required|date',
            'notes'                => 'nullable|string',
            'latitude'             => 'nullable|numeric|between:-90,90',
            'longitude'            => 'nullable|numeric|between:-180,180',
            'maps_url'             => 'nullable|string|max:2048',
            'ktp_photo'            => $ktpRule,
            'photo_house'          => 'nullable|image|max:5120',
            // Data teknis
            'connection_type'      => 'required|in:pppoe,static',
            'pppoe_username'       => 'nullable|string|max:100|required_if:connection_type,pppoe',
            'pppoe_password'       => 'nullable|string|max:100|required_if:connection_type,pppoe',
            'ip_address'           => 'nullable|ip|required_if:connection_type,static',
            'netmask'              => 'nullable|string|max:45|required_if:connection_type,static',
            'gateway'              => 'nullable|string|max:45|required_if:connection_type,static',
            'dns'                  => 'nullable|string|max:255|required_if:connection_type,static',
            'mikrotik_device_id'   => ['required', Rule::exists('mikrotik_devices', 'id')->where('reseller_id', $r->id)],
            // OLT/ONU hanya divalidasi & disimpan kalau checkbox sinkronisasi OLT dicentang
            'olt_sync'             => 'nullable|in:0,1',
            'olt_type'             => 'nullable|in:gpon,epon',
            'olt_device_id'        => ['nullable', Rule::exists('olt_devices', 'id')->where('reseller_id', $r->id)],
            'odp_id'               => ['nullable', Rule::exists('odps', 'id')->where('reseller_id', $r->id)],
            'olt_port'             => 'nullable|string|max:50',
            'olt_ont_id'           => 'nullable|string|max:50',
            'olt_sn'               => 'nullable|string|max:100',
            'modem_sn'             => 'nullable|string|max:100',
            'invoice_due_days'     => 'nullable|integer|min:1|max:60',
            // ID pelanggan sementara dari form — dipakai saat approve untuk mendeteksi
            // apakah reseller mengubah PPPoE dari default (lihat requestUpdateApprove).
            'customer_id_suggest'  => 'nullable|string|max:50',
        ], [
            'whatsapp.required'          => 'No. WhatsApp wajib diisi.',
            'whatsapp.regex'             => 'No. WhatsApp harus berisi minimal 8 digit (boleh +/spasi).',
            'id_card.required'           => 'No. KTP wajib diisi.',
            'id_card.regex'              => 'No. KTP harus berupa 6-20 digit angka.',
            'ktp_photo.required'         => 'Foto KTP wajib diunggah.',
            'ktp_photo.image'            => 'File Foto KTP harus berupa gambar.',
            'ktp_photo.max'              => 'Foto KTP maksimal 10 MB.',
            'pppoe_username.required_if' => 'PPPoE Username wajib diisi untuk tipe koneksi PPPoE.',
            'pppoe_password.required_if' => 'PPPoE Password wajib diisi untuk tipe koneksi PPPoE.',
            'ip_address.required_if'     => 'IP Address wajib diisi untuk tipe koneksi IP Static.',
            'ip_address.ip'              => 'Format IP Address tidak valid.',
            'netmask.required_if'        => 'Netmask wajib diisi untuk koneksi IP Static.',
            'gateway.required_if'        => 'Gateway wajib diisi untuk koneksi IP Static.',
            'dns.required_if'            => 'DNS wajib diisi untuk koneksi IP Static.',
            'mikrotik_device_id.required'=> 'MikroTik wajib dipilih.',
            'mikrotik_device_id.exists'  => 'MikroTik yang dipilih tidak terdaftar untuk akun reseller Anda.',
            'olt_device_id.exists'       => 'OLT yang dipilih tidak terdaftar untuk akun reseller Anda.',
            'odp_id.exists'              => 'ODP yang dipilih tidak terdaftar untuk akun reseller Anda.',
        ]);

        // Kalau sinkronisasi OLT tidak dicentang, kosongkan field OLT/Modem agar tidak ikut tersimpan.
        // ODP TIDAK ikut dikosongkan — kolomnya terpisah dari sinkronisasi OLT.
        if (($data['olt_sync'] ?? '0') !== '1') {
            $data['olt_type']      = null;
            $data['olt_device_id'] = null;
            $data['olt_port']      = null;
            $data['olt_ont_id']    = null;
            $data['olt_sn']        = null;
            $data['modem_sn']      = null;
        }
        unset($data['olt_sync']);

        // Normalisasi WA: 08xxx/8xxx/lainnya → 628xxx (pakai single source of truth Customer::normalizePhoneNumber)
        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = Customer::normalizePhoneNumber($data['whatsapp']);
        }

        // Bersihkan field yang tidak relevan dengan tipe koneksi terpilih
        if ($data['connection_type'] === 'pppoe') {
            $data['ip_address'] = null;
            $data['netmask']    = null;
            $data['gateway']    = null;
            $data['dns']        = null;
        } else {
            $data['pppoe_username'] = null;
            $data['pppoe_password'] = null;
        }

        // Tanggal tagihan otomatis dari setting global (default_billing_date)
        $data['billing_date'] = (int) \App\Models\Setting::get('default_billing_date', 1);

        // PPN dikontrol admin — pelanggan baru dari reseller default tanpa PPN.
        $data['tax_enabled']      = false;
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;

        // File: kalau edit & tidak upload baru, pertahankan path lama dari new_data
        $existingData = (array) ($editingRequest->new_data ?? []);
        if ($request->hasFile('ktp_photo')) {
            // Hapus file lama saat replace
            if (!empty($existingData['ktp_photo'])) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($existingData['ktp_photo']);
            }
            $data['ktp_photo'] = $this->storeUpload($request->file('ktp_photo'), 'customer-requests/ktp');
        } elseif (!empty($existingData['ktp_photo'])) {
            $data['ktp_photo'] = $existingData['ktp_photo'];
        }
        if ($request->hasFile('photo_house')) {
            if (!empty($existingData['photo_house'])) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($existingData['photo_house']);
            }
            $data['photo_house'] = $this->storeUpload($request->file('photo_house'), 'customer-requests/house');
        } elseif (!empty($existingData['photo_house'])) {
            $data['photo_house'] = $existingData['photo_house'];
        }

        if ($editingRequest) {
            $editingRequest->update([
                'new_data' => $data,
                'notes'    => $request->input('admin_notes'),
            ]);

            return redirect()->route('reseller.requests')->with('success', 'Request berhasil diperbarui.');
        }

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => null,
            'request_type' => 'create',
            'old_data'     => null,
            'new_data'     => $data,
            'notes'        => $request->input('admin_notes'),
            'status'       => 'pending',
        ]);

        app(AppNotificationService::class)->notifyAdminChangeRequest(
            $r->name,
            $data['name'] ?? 'pelanggan baru',
            route('kemitraan.request-update.show', $cr)
        );

        return redirect()->route('reseller.requests')->with('success', 'Permintaan tambah pelanggan dikirim ke admin untuk disetujui.');
    }

    public function customerUpdateRequest(Request $request, Customer $customer)
    {
        $this->ownsCustomer($customer);
        $r = $this->reseller();

        if ($msg = $this->detectFileUploadError($request, ['ktp_photo', 'photo_house'])) {
            return back()->withInput()->with('error', $msg);
        }

        // Saat edit, izinkan paket existing customer walau sudah di-hidden admin
        $allowedPkgIds = $this->resellerPackageIds($r);
        if ($customer->package_id && !in_array($customer->package_id, $allowedPkgIds, true)) {
            $allowedPkgIds[] = $customer->package_id;
        }

        $data = $request->validate([
            'name'                 => 'required|string|max:150',
            'whatsapp'             => 'required|string|max:20',
            'email'                => 'nullable|email',
            'id_card'              => 'nullable|string|max:30',
            'address'              => 'required|string',
            'zone_id'              => ['required', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'odp_id'               => ['nullable', Rule::exists('odps', 'id')->where('reseller_id', $r->id)],
            'package_id'           => ['required', Rule::in($allowedPkgIds)],
            'notes'                => 'nullable|string',
            'latitude'             => 'nullable|numeric',
            'longitude'            => 'nullable|numeric',
            'maps_url'             => 'nullable|string|max:2048',
            'ktp_photo'            => 'nullable|image|max:10240',
            'photo_house'          => 'nullable|image|max:5120',
            'invoice_due_days'     => 'nullable|integer|min:1|max:60',
            // Data teknis
            'connection_type'      => 'nullable|in:pppoe,static',
            'mikrotik_device_id'   => ['nullable', Rule::exists('mikrotik_devices', 'id')->where('reseller_id', $r->id)],
            'pppoe_username'       => 'nullable|string|max:100',
            'pppoe_password'       => 'nullable|string|max:100',
            'ip_address'           => 'nullable|ip',
            'netmask'              => 'nullable|string|max:45',
            'gateway'              => 'nullable|string|max:45',
            'dns'                  => 'nullable|string|max:255',
        ], [
            'odp_id.exists'              => 'ODP yang dipilih tidak terdaftar untuk akun reseller Anda.',
            'mikrotik_device_id.exists'  => 'MikroTik yang dipilih tidak terdaftar untuk akun reseller Anda.',
            'ip_address.ip'              => 'Format IP Address tidak valid.',
        ]);

        // Bersihkan field yang tidak relevan dengan tipe koneksi terpilih
        if (($data['connection_type'] ?? null) === 'pppoe') {
            $data['ip_address'] = null;
            $data['netmask']    = null;
            $data['gateway']    = null;
            $data['dns']        = null;
        } elseif (($data['connection_type'] ?? null) === 'static') {
            $data['pppoe_username'] = null;
            $data['pppoe_password'] = null;
        }
        // tax_enabled tidak boleh diubah dari portal reseller — pertahankan nilai existing.
        $data['tax_enabled']      = (bool) ($customer->tax_enabled ?? false);
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;

        if ($request->hasFile('ktp_photo')) {
            $data['ktp_photo'] = $this->storeUpload($request->file('ktp_photo'), 'customer-requests/ktp');
        }
        if ($request->hasFile('photo_house')) {
            $data['photo_house'] = $this->storeUpload($request->file('photo_house'), 'customer-requests/house');
        }

        $oldData = [];
        foreach ($data as $key => $_) {
            $oldData[$key] = $customer->{$key};
        }

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => $customer->id,
            'request_type' => 'update',
            'old_data'     => $oldData,
            'new_data'     => $data,
            'notes'        => $request->input('admin_notes'),
            'status'       => 'pending',
        ]);

        app(AppNotificationService::class)->notifyAdminChangeRequest(
            $r->name,
            $customer->name,
            route('kemitraan.request-update.show', $cr),
            $r->id
        );

        return redirect()->route('reseller.requests')->with('success', 'Permintaan edit pelanggan dikirim ke admin untuk disetujui.');
    }

    public function changeRequests(Request $request)
    {
        $r = $this->reseller();
        $q = \App\Models\CustomerChangeRequest::with(['customer', 'reviewer'])
            ->where('reseller_id', $r->id)->latest();

        // Filter status
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        // Filter jenis request
        if ($type = $request->input('type')) {
            $q->where('request_type', $type);
        }
        // Cari nama / id pelanggan (juga prospek di new_data.name / prospect_name)
        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('customer', function ($c) use ($search) {
                    $c->where('name', 'like', "%{$search}%")
                      ->orWhere('customer_id', 'like', "%{$search}%");
                })
                ->orWhere('new_data', 'like', "%{$search}%");
            });
        }

        $perPage  = in_array((int) $request->input('per_page'), [10, 25, 50, 100], true)
                  ? (int) $request->input('per_page') : 10;
        $requests = $q->paginate($perPage)->withQueryString();

        $stats = [
            'pending'  => \App\Models\CustomerChangeRequest::where('reseller_id', $r->id)->where('status', 'pending')->count(),
            'approved' => \App\Models\CustomerChangeRequest::where('reseller_id', $r->id)->where('status', 'approved')->count(),
            'rejected' => \App\Models\CustomerChangeRequest::where('reseller_id', $r->id)->where('status', 'rejected')->count(),
        ];

        // Daftar tipe request untuk dropdown filter
        $typeOptions = [
            'create'         => 'Tambah Pelanggan',
            'update'         => 'Edit Data',
            'technical'      => 'Edit Data Teknis',
            'field_photos'   => 'Upload Foto Lapangan',
            'set_off'        => 'Set Off Sementara',
            'unset_off'      => 'Aktifkan dari Off',
            'set_inactive'   => 'Nonaktifkan Permanen',
            'set_active'     => 'Aktifkan dari Nonaktif',
            'install_ticket' => 'Tiket Pemasangan',
        ];

        return view('reseller_portal.change-requests', compact('r', 'requests', 'stats', 'typeOptions'));
    }

    /**
     * Update catatan reseller pada request — hanya status pending.
     * Untuk request type 'create', full edit via form customer-create (lihat customerCreate dengan ?edit=).
     */
    public function changeRequestUpdateNotes(Request $request, \App\Models\CustomerChangeRequest $changeRequest)
    {
        $r = $this->reseller();
        abort_if($changeRequest->reseller_id !== $r->id, 403);
        abort_if($changeRequest->status !== 'pending', 422, 'Hanya request yang masih pending yang bisa diedit.');

        $data = $request->validate(['notes' => 'nullable|string|max:500']);
        $changeRequest->update(['notes' => $data['notes'] ?? null]);

        return back()->with('success', 'Catatan request berhasil diperbarui.');
    }

    /**
     * Hapus request — reseller hanya boleh hapus yang belum approved.
     */
    public function changeRequestDestroy(\App\Models\CustomerChangeRequest $changeRequest)
    {
        $r = $this->reseller();
        abort_if($changeRequest->reseller_id !== $r->id, 403);
        abort_if($changeRequest->status === 'approved', 422, 'Request yang sudah disetujui tidak bisa dihapus.');

        // Bersihkan file yang tersimpan di new_data untuk hindari sampah di storage
        $newData = (array) $changeRequest->new_data;
        foreach (['ktp_photo', 'photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'] as $f) {
            if (!empty($newData[$f]) && \Illuminate\Support\Facades\Storage::disk('public')->exists($newData[$f])) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($newData[$f]);
            }
        }

        $changeRequest->delete();
        return redirect()->route('reseller.requests')->with('success', 'Request berhasil dihapus.');
    }

    // ── Invoice actions ─────────────────────────────────────────────────────

    private function ownsInvoice(\App\Models\Invoice $invoice): void
    {
        $r = $this->reseller();
        abort_if(!$invoice->customer || $invoice->customer->reseller_id !== $r->id, 403);
    }

    public function invoiceShow(\App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $invoice->load(['customer', 'package', 'items', 'payments.receivedBy']);
        return view('reseller_portal.invoice-show', compact('invoice'));
    }

    /**
     * Cetak invoice (HTML siap-print) — reseller scope.
     * Reuse view & data prep yg sama dengan admin, hanya tambah ownsInvoice() guard.
     */
    public function invoicePrint(\App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $invoice->load(['customer', 'package', 'items', 'payments']);

        $themeColor       = setting('invoice_theme_color', '#1e40af');
        $showLogo         = setting('invoice_show_logo', '1') === '1';
        $logoPath         = setting('invoice_logo') ?: ($showLogo ? setting('company_logo') : null);
        $sigPath          = setting('invoice_show_signature', '1') === '1' ? setting('invoice_signature') : null;
        $stempelPath      = setting('invoice_show_stempel', '1') === '1' ? setting('invoice_stempel') : null;
        $stempelLunasPath = $invoice->status === 'paid' ? setting('invoice_stempel_lunas') : null;
        $sigName          = setting('invoice_signature_name', '');
        $headerText       = setting('invoice_header_text', '');
        $footerText       = setting('invoice_footer_text', '');

        $toBase64 = function (?string $path): ?string {
            if (!$path) return null;
            $file = \Illuminate\Support\Facades\Storage::disk('public')->path($path);
            if (!file_exists($file)) return null;
            $mime = mime_content_type($file) ?: 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file));
        };
        $logoSrc         = $toBase64($logoPath);
        $sigSrc          = $toBase64($sigPath);
        $stempelSrc      = $toBase64($stempelPath);
        $stempelLunasSrc = $toBase64($stempelLunasPath);

        return view('invoices.print', compact(
            'invoice', 'themeColor', 'logoPath', 'sigPath',
            'stempelPath', 'stempelLunasPath', 'sigName', 'headerText', 'footerText',
            'logoSrc', 'sigSrc', 'stempelSrc', 'stempelLunasSrc'
        ));
    }

    /**
     * Download PDF invoice — reseller scope.
     */
    public function invoicePdf(\App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $invoice->load(['customer', 'package', 'items', 'payments']);
        $docTitle = $invoice->status === 'paid' ? 'Kwitansi' : 'Invoice';

        try {
            $qrCode = (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions([
                'outputType'    => \chillerlan\QRCode\Output\QRGdImagePNG::class,
                'outputBase64'  => true,
                'scale'         => 4,
                'quietzoneSize' => 2,
            ])))->render($invoice->publicUrl());
        } catch (\Throwable $e) {
            $qrCode = null;
        }

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice', 'qrCode'))->setPaper('a4', 'portrait');
        return $pdf->download("{$docTitle}-{$invoice->invoice_number}.pdf");
    }

    public function payWithDoku(\App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);

        if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
            return back()->with('error', 'Invoice ini sudah lunas atau dibatalkan.');
        }

        $doku = app(\App\Services\DokuService::class);

        if (!$doku->isEnabled()) {
            return back()->with('error', 'DOKU payment gateway belum dikonfigurasi.');
        }

        // SELALU regenerate link saat tombol diklik — user explicit action,
        // hasil link ditampilkan di halaman dengan tombol Salin.

        try {
            $invoice->load('customer');
            $showUrl = route('reseller.invoices.show', $invoice);
            $response = $doku->createPayment($invoice, [], $showUrl, route('reseller.invoices.doku-callback', $invoice));

            $paymentUrl = $response['response']['payment']['url'] ?? null;
            $tokenId    = $response['response']['payment']['token_id'] ?? null;
            $sessionId  = $response['response']['order']['session_id'] ?? null;

            if (!$paymentUrl) {
                throw new \RuntimeException('URL pembayaran tidak ditemukan dalam respons DOKU.');
            }

            $updates = [
                'payment_method'         => 'doku',
                'payment_gateway'        => 'doku',
                'gateway_payment_url'    => $paymentUrl,
                'gateway_transaction_id' => $tokenId ?? $sessionId,
            ];
            // Reuse → pertahankan expiry asli. Link baru → set expiry baru.
            if (empty($response['_reused'])) {
                $updates['gateway_expires_at'] = now()->addMinutes($doku->expiryMinutes());
            }
            $invoice->update($updates);

            return back()->with('success', 'Link pembayaran DOKU berhasil dibuat. Salin dan bagikan ke pelanggan.');

        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat link pembayaran DOKU: ' . $e->getMessage());
        }
    }

    public function dokuCallback(\App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $redirectUrl = route('reseller.invoices.show', $invoice);

        if ($invoice->status === 'paid') {
            return redirect($redirectUrl)->with('success', 'Invoice sudah lunas.');
        }

        $doku = app(\App\Services\DokuService::class);
        try {
            $result = $doku->checkStatus($invoice);
            if ($doku->isPaidStatus($result)) {
                $extracted = $doku->extractTransactionData($result);
                $txnId     = $extracted['txn_id'];
                $amount    = $extracted['amount'];
                $acquirer  = $extracted['acquirer'];

                if ($txnId && !$invoice->payments()->where('gateway_transaction_id', $txnId)->exists()) {
                    $notes    = $doku->formatPaymentNotes($extracted, '(reseller portal)');
                    $payerRef = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));
                    app(\App\Services\InvoiceService::class)->pay($invoice, $amount ?: $invoice->total_amount, 'doku', $notes, $acquirer, $txnId, $payerRef, $result);
                }

                return redirect($redirectUrl)->with('success', 'Pembayaran berhasil! Invoice telah lunas.');
            }

            return redirect($redirectUrl)->with('info', 'Pembayaran sedang diproses. Silakan tunggu konfirmasi.');
        } catch (\Throwable $e) {
            return redirect($redirectUrl)->with('error', 'Tidak dapat memverifikasi status pembayaran: ' . $e->getMessage());
        }
    }

    public function invoiceMarkPaid(Request $request, \App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $remaining = (float) $invoice->total_amount - (float) $invoice->paid_amount;
        if ($remaining <= 0) return back()->with('info', 'Invoice sudah lunas.');
        try {
            // payments.method enum hanya cash/transfer/midtrans/xendit/doku — 'manual' ditolak DB
            // ("Data truncated"). Konfirmasi manual reseller = tunai (laporan memperlakukan
            // metode kosong/tak dikenal sebagai 'cash' juga); keterangan manual ada di notes.
            app(\App\Services\InvoiceService::class)->pay(
                $invoice, $remaining, 'cash',
                'Dikonfirmasi manual oleh reseller ' . $this->reseller()->name
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }
        return back()->with('success', "Invoice {$invoice->invoice_number} ditandai lunas.");
    }

    public function invoiceSendWa(\App\Models\Invoice $invoice)
    {
        $this->ownsInvoice($invoice);
        $reseller = $invoice->customer?->reseller ?? $this->reseller();
        $wa = app(\App\Services\WhatsappService::class);

        try {
            if ($invoice->status === 'paid') {
                // Kirim konfirmasi pembayaran untuk invoice yang sudah lunas
                $wa->sendPaymentConfirmation($invoice);
                $invoice->update(['wa_notified_at' => now()]);
                return back()->with('success', "Konfirmasi pembayaran WA berhasil dikirim ke {$invoice->customer->name}.");
            } else {
                $wa->sendInvoiceNotification($invoice, $reseller);
                $invoice->update(['wa_notified_at' => now()]);
                return back()->with('success', "Notifikasi tagihan WA dikirim ke {$invoice->customer->name}.");
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal kirim WA: ' . $e->getMessage());
        }
    }

    // ── Konfigurasi (Mikrotik / Payment Gateway / WhatsApp Gateway) ──────────

    public function mikrotikConfig()
    {
        $r = $this->reseller();
        $devices = \App\Models\MikrotikDevice::where('reseller_id', $r->id)->orderBy('name')->get();
        return view('reseller_portal.config-mikrotik', compact('r', 'devices'));
    }

    public function mikrotikStore(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'host'        => 'required|string|max:100',
            'port'        => 'nullable|integer|min:1|max:65535',
            'username'    => 'required|string|max:100',
            'password'    => 'required|string|max:200',
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
        ]);
        $data['reseller_id'] = $r->id;
        $data['port']        = $data['port'] ?? 8728;
        $data['is_active']   = $request->boolean('is_active', true);

        \App\Models\MikrotikDevice::create($data);
        return redirect()->route('reseller.mikrotik')->with('success', "Router \"{$data['name']}\" berhasil ditambahkan.");
    }

    public function mikrotikUpdate(Request $request, \App\Models\MikrotikDevice $device)
    {
        $r = $this->reseller();
        abort_if($device->reseller_id !== $r->id, 403);

        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'host'        => 'required|string|max:100',
            'port'        => 'nullable|integer|min:1|max:65535',
            'username'    => 'required|string|max:100',
            'password'    => 'nullable|string|max:200',
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
        ]);
        if (empty($data['password'])) unset($data['password']); // keep existing
        $data['port']      = $data['port'] ?? 8728;
        $data['is_active'] = $request->boolean('is_active', true);

        $device->update($data);
        return redirect()->route('reseller.mikrotik')->with('success', "Router \"{$device->name}\" berhasil diperbarui.");
    }

    public function mikrotikDestroy(\App\Models\MikrotikDevice $device)
    {
        $r = $this->reseller();
        abort_if($device->reseller_id !== $r->id, 403);
        $name = $device->name;
        $device->delete();
        return back()->with('success', "Router \"{$name}\" dihapus.");
    }

    // ── OLT ─────────────────────────────────────────────────────────────────────

    public function oltIndex()
    {
        $r       = $this->reseller();
        $devices = \App\Models\OltDevice::with('zone')
                    ->where('reseller_id', $r->id)
                    ->orderBy('name')->get();
        $zones   = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name']);
        return view('reseller_portal.olt-index', compact('r', 'devices', 'zones'));
    }

    public function oltStore(Request $request)
    {
        $r    = $this->reseller();
        $data = $request->validate([
            'name'            => 'required|string|max:100',
            'device_type'     => 'required|in:olt,lainnya',
            'brand'           => 'required|string|max:50',
            'model'           => 'required|string|max:50',
            'host'            => 'nullable|string|max:100',
            'connection_type' => 'nullable|in:telnet,snmp',
            'port'            => 'nullable|integer|min:1|max:65535',
            'username'        => 'nullable|string|max:100',
            'password'        => 'nullable|string|max:200',
            'enable_password' => 'nullable|string|max:200',
            'snmp_port'       => 'nullable|integer|min:1|max:65535',
            'snmp_version'    => 'nullable|in:v1,v2c,v3',
            'snmp_community'  => 'nullable|string|max:100',
            'zone_id'         => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'description'     => 'nullable|string|max:500',
            'is_active'       => 'nullable|boolean',
        ]);
        $data['reseller_id']  = $r->id;
        $data['port']         = $data['port']      ?? 23;
        $data['snmp_port']    = $data['snmp_port'] ?? 161;
        $data['snmp_version'] = $data['snmp_version'] ?? 'v2c';
        $data['connection_type'] = $data['connection_type'] ?? 'telnet';
        $data['is_active']    = $request->boolean('is_active', true);
        \App\Models\OltDevice::create($data);
        return redirect()->route('reseller.olt.index')->with('success', "OLT \"{$data['name']}\" berhasil ditambahkan.");
    }

    public function oltShow(\App\Models\OltDevice $olt)
    {
        $r = $this->reseller();
        abort_if($olt->reseller_id !== $r->id, 403);

        $cardCacheKey = 'olt_cards_' . $olt->id;
        $portListKey  = 'olt_portlist_' . $olt->id;
        $cardCached   = \Illuminate\Support\Facades\Cache::get($cardCacheKey);
        $portCached   = \Illuminate\Support\Facades\Cache::get($portListKey);

        if ($cardCached && $portCached) {
            $cards        = $cardCached['cards'];
            $gponPorts    = $portCached['ports'];
            $connected    = true;
            $connectError = null;
            $fromCache    = true;
            $cachedAt     = $cardCached['at'];
        } else {
            $service      = new \App\Services\OltService();
            $connected    = $service->connect($olt);
            $cards        = $connected ? $service->getCards()    : [];
            $portNames    = $connected ? $service->getPortList() : [];
            $connectError = $service->getLastError();
            $service->disconnect();
            $fromCache    = false;
            $cachedAt     = null;

            $gponPorts = [];
            foreach ($portNames as $port) {
                $parts = explode('/', $port);
                $gponPorts[] = [
                    'port'  => $port,
                    'shelf' => (int) ($parts[0] ?? 1),
                    'slot'  => (int) ($parts[1] ?? 0),
                ];
            }

            if ($connected) {
                \Illuminate\Support\Facades\Cache::put($cardCacheKey, ['cards' => $cards, 'at' => now()->toDateTimeString()], 600);
                \Illuminate\Support\Facades\Cache::put($portListKey,  ['ports' => $gponPorts, 'at' => now()->toDateTimeString()], 600);
            }
        }

        $customersJs = $olt->customers()
            ->where('reseller_id', $r->id)
            ->with('package')
            ->orderBy('olt_port')->orderBy('olt_ont_id')->get()
            ->map(fn($c) => [
                'olt_sn'     => $c->olt_sn,
                'olt_ont_id' => $c->olt_ont_id,
                'name'       => $c->name,
                'id'         => $c->id,
                'package'    => optional($c->package)->name ?? '-',
            ])->values()->all();

        $vlans = \App\Models\Vlan::where('reseller_id', $r->id)->orderBy('vlan_id')->get();

        return view('reseller_portal.olt-show', compact(
            'r', 'olt', 'customersJs', 'cards', 'gponPorts',
            'connected', 'connectError', 'fromCache', 'cachedAt', 'vlans'
        ));
    }

    public function oltUpdate(Request $request, \App\Models\OltDevice $olt)
    {
        $r = $this->reseller();
        abort_if($olt->reseller_id !== $r->id, 403);
        $data = $request->validate([
            'name'            => 'required|string|max:100',
            'device_type'     => 'required|in:olt,lainnya',
            'brand'           => 'required|string|max:50',
            'model'           => 'required|string|max:50',
            'host'            => 'nullable|string|max:100',
            'connection_type' => 'nullable|in:telnet,snmp',
            'port'            => 'nullable|integer|min:1|max:65535',
            'username'        => 'nullable|string|max:100',
            'password'        => 'nullable|string|max:200',
            'enable_password' => 'nullable|string|max:200',
            'snmp_port'       => 'nullable|integer|min:1|max:65535',
            'snmp_version'    => 'nullable|in:v1,v2c,v3',
            'snmp_community'  => 'nullable|string|max:100',
            'zone_id'         => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'description'     => 'nullable|string|max:500',
            'is_active'       => 'nullable|boolean',
        ]);
        if (empty($data['password'])) unset($data['password']);
        if (empty($data['enable_password'])) unset($data['enable_password']);
        $data['is_active'] = $request->boolean('is_active', true);
        $olt->update($data);
        return redirect()->route('reseller.olt.index')->with('success', "OLT \"{$olt->name}\" berhasil diperbarui.");
    }

    public function oltDestroy(\App\Models\OltDevice $olt)
    {
        $r = $this->reseller();
        abort_if($olt->reseller_id !== $r->id, 403);
        $name = $olt->name;
        $olt->delete();
        return redirect()->route('reseller.olt.index')->with('success', "OLT \"{$name}\" berhasil dihapus.");
    }

    public function paymentGatewayConfig()
    {
        $r = $this->reseller();
        return view('reseller_portal.config-payment', compact('r'));
    }

    public function paymentGatewaySave(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'pg_provider' => 'nullable|string|max:50',
            'pg_api_key'  => 'nullable|string|max:255',
            'pg_secret'   => 'nullable|string|max:255',
        ]);
        $cfg = array_filter([
            'provider' => $data['pg_provider'] ?? null,
            'api_key'  => $data['pg_api_key']  ?? null,
            'secret'   => $data['pg_secret']   ?? null,
        ], fn($v) => $v !== null && $v !== '');
        $r->update(['payment_gateway_config' => empty($cfg) ? null : $cfg]);
        return back()->with('success', 'Konfigurasi payment gateway berhasil disimpan.');
    }

    public function whatsappGatewayConfig()
    {
        $r = $this->reseller();
        return view('reseller_portal.config-whatsapp', compact('r'));
    }

    /**
     * Sesi WhatsApp lokal milik reseller ini sendiri (session "reseller-{id}" di gateway),
     * BUKAN sesi "default" milik ISP. Lihat App\Services\ResellerWaSession.
     */
    public function whatsappLocalStatus()
    {
        $r   = $this->reseller();
        $cfg = (array) ($r->whatsapp_gateway_config ?? []);
        if (($cfg['provider'] ?? '') !== 'local') {
            return response()->json(['status' => 'disconnected', 'label' => 'Provider belum di-set ke Local.']);
        }

        // status() otomatis memanggil ensure() bila sesi reseller belum ada di gateway.
        $st = \App\Services\ResellerWaSession::status($r);

        // Logout dari HP → kredensial lama tidak valid. Reset sesi agar QR baru muncul.
        if ($st['status'] === 'auth_failure') {
            \App\Services\ResellerWaSession::reset($r);
            $st = \App\Services\ResellerWaSession::status($r);
        }

        $payload = [
            'status'    => $st['status'] === 'unreachable' ? 'error' : $st['status'],
            'label'     => $st['label'],
            'phone'     => $st['phone'],
            'connected' => $st['connected'],
        ];
        if ($st['status'] === 'unreachable') {
            $payload['error'] = 'Gateway WhatsApp sedang tidak bisa diakses. Coba lagi beberapa saat, atau hubungi admin ISP.';
        }
        if ($st['status'] === 'qr') {
            $qr = \App\Services\ResellerWaSession::qrDataUrl($r);
            if ($qr) $payload['qr'] = $qr;
            // Endpoint proxy gambar — fallback bila data URL tidak tersedia.
            $payload['qr_image_url'] = route('reseller.whatsapp.qr-image') . '?t=' . time();
        }
        return response()->json($payload);
    }

    public function whatsappLocalQrImage()
    {
        $r   = $this->reseller();
        $cfg = (array) ($r->whatsapp_gateway_config ?? []);
        if (($cfg['provider'] ?? '') !== 'local') {
            return response('', 404);
        }

        $qr = \App\Services\ResellerWaSession::qrDataUrl($r);
        if (!$qr) return response('', 503);

        $b64  = preg_replace('#^data:image/\w+;base64,#', '', $qr);
        $body = base64_decode((string) $b64, true);
        if ($body === false || $body === '') return response('', 503);

        return response($body, 200)
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function whatsappLocalLogout()
    {
        $r   = $this->reseller();
        $cfg = (array) ($r->whatsapp_gateway_config ?? []);
        if (($cfg['provider'] ?? '') !== 'local') return response()->json(['ok' => false]);

        $ok = \App\Services\ResellerWaSession::logout($r);
        return response()->json(['ok' => $ok]);
    }

    // ── WhatsApp Templates ──────────────────────────────────────────────────

    private function templateTypes(): array
    {
        return [
            'invoice' => [
                'label' => 'Tagihan Invoice',
                'desc'  => 'Dikirim ke pelanggan saat invoice baru di-generate.',
                'vars'  => ['nama_pelanggan', 'nomor_invoice', 'paket', 'total', 'jatuh_tempo', 'periode', 'link_invoice', 'nama_isp'],
                'default' => "Halo *{nama_pelanggan}*,\n\nTagihan internet Anda untuk paket *{paket}* periode *{periode}* sudah terbit.\n\n📄 Invoice: *{nomor_invoice}*\n💰 Total: *Rp {total}*\n📅 Jatuh tempo: *{jatuh_tempo}*\n\nBayar di: {link_invoice}\n\nTerima kasih,\n{nama_isp}",
            ],
            'payment_confirm' => [
                'label' => 'Konfirmasi Pembayaran',
                'desc'  => 'Dikirim ke pelanggan saat pembayaran terverifikasi.',
                'vars'  => ['nama_pelanggan', 'nomor_invoice', 'total', 'metode', 'tanggal_bayar', 'nama_isp'],
                'default' => "Halo *{nama_pelanggan}*,\n\nPembayaran Anda sudah kami terima ✅\n\n📄 Invoice: *{nomor_invoice}*\n💰 Total: *Rp {total}*\n💳 Metode: *{metode}*\n📅 Tanggal: *{tanggal_bayar}*\n\nTerima kasih,\n{nama_isp}",
            ],
            'payment_reminder' => [
                'label' => 'Pengingat Pembayaran',
                'desc'  => 'Pengingat ke pelanggan untuk invoice yang belum dibayar.',
                'vars'  => ['nama_pelanggan', 'nomor_invoice', 'total', 'jatuh_tempo', 'sisa_hari', 'link_invoice', 'nama_isp'],
                'default' => "Halo *{nama_pelanggan}*,\n\nKami ingatkan tagihan internet Anda *{nomor_invoice}* sebesar *Rp {total}* akan jatuh tempo dalam *{sisa_hari}* hari ({jatuh_tempo}).\n\nBayar di: {link_invoice}\n\nTerima kasih,\n{nama_isp}",
            ],
            'ticket_assigned' => [
                'label' => 'Tiket Gangguan — Notifikasi Teknisi',
                'desc'  => 'Dikirim ke teknisi saat ditugaskan pada tiket gangguan pelanggan.',
                'vars'  => ['nama_teknisi', 'nomor_tiket', 'judul_gangguan', 'prioritas', 'deskripsi', 'waktu_lapor', 'nama_pelanggan', 'no_hp_pelanggan', 'alamat_pelanggan', 'paket', 'pppoe_username', 'nama_reseller', 'link_maps', 'link_tiket'],
                'default' => "Halo *{nama_teknisi}*,\n\nAnda mendapat tugas baru dari *{nama_reseller}*.\n\n🎫 Tiket: *{nomor_tiket}*\n⚠️ Gangguan: *{judul_gangguan}*\n🔴 Prioritas: *{prioritas}*\n\n👤 Pelanggan: *{nama_pelanggan}*\n📞 No HP: {no_hp_pelanggan}\n📍 Alamat: {alamat_pelanggan}\n\n📝 Keterangan:\n{deskripsi}\n\n🔗 Detail tiket: {link_tiket}\n\nSegera ditangani. Terima kasih.",
            ],
            'ticket_install_tech' => [
                'label' => 'Tiket Pemasangan — Notifikasi Teknisi',
                'desc'  => 'Dikirim ke teknisi saat ditugaskan pada tiket pemasangan pelanggan baru.',
                'vars'  => ['nama_teknisi', 'nomor_tiket', 'nama_pelanggan', 'no_hp_pelanggan', 'alamat_pelanggan', 'paket', 'tanggal_pasang', 'nama_reseller', 'link_maps', 'link_tiket'],
                'default' => "Halo *{nama_teknisi}*,\n\nAda jadwal pemasangan baru dari *{nama_reseller}*.\n\n🎫 Tiket: *{nomor_tiket}*\n👤 Pelanggan: *{nama_pelanggan}*\n📞 No HP: {no_hp_pelanggan}\n📍 Alamat: {alamat_pelanggan}\n📦 Paket: {paket}\n\n🔗 Detail tiket: {link_tiket}\n\nSegera koordinasikan jadwal dengan pelanggan.\nTerima kasih.",
            ],
        ];
    }

    public function whatsappTemplates()
    {
        $r = $this->reseller();
        $types = $this->templateTypes();
        $stored = (array) ($r->whatsapp_templates ?? []);
        // Merge default ke stored
        $current = [];
        foreach ($types as $key => $meta) {
            $current[$key] = $stored[$key] ?? $meta['default'];
        }
        return view('reseller_portal.config-wa-templates', compact('r', 'types', 'current'));
    }

    public function whatsappTemplatesSave(Request $request)
    {
        $r = $this->reseller();
        $types = $this->templateTypes();
        $rules = [];
        foreach ($types as $k => $_) $rules["templates.$k"] = 'nullable|string|max:4000';
        $data = $request->validate($rules);

        $clean = [];
        foreach (($data['templates'] ?? []) as $k => $body) {
            if (!array_key_exists($k, $types)) continue;
            $body = trim((string) $body);
            if ($body !== '') $clean[$k] = $body;
        }
        $r->update(['whatsapp_templates' => empty($clean) ? null : $clean]);
        return back()->with('success', 'Template WhatsApp berhasil disimpan.');
    }

    public function whatsappGatewaySave(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'wa_provider' => 'nullable|in:fonnte,wablas,wablast,starsender,zenziva,ruangwa,local',
            'wa_token'    => 'nullable|string|max:255',
            'wa_sender'   => 'nullable|string|max:50',
            'customer_notif' => 'nullable|boolean',
        ]);

        // Pertahankan kunci lain yang mungkin sudah tersimpan (mis. dipakai fitur lain),
        // lalu timpa kunci yang dikelola form ini.
        $cfg = (array) ($r->whatsapp_gateway_config ?? []);
        foreach (['provider' => 'wa_provider', 'token' => 'wa_token', 'sender' => 'wa_sender'] as $key => $field) {
            $val = $data[$field] ?? null;
            if ($val === null || $val === '') {
                unset($cfg[$key]);
            } else {
                $cfg[$key] = $val;
            }
        }
        // Kirim notifikasi pelanggan milik reseller dari WA reseller sendiri (default mati).
        $cfg['customer_notif'] = $request->boolean('customer_notif');

        // Semua kosong/mati → simpan null seperti perilaku lama.
        $isEmpty = empty(array_filter($cfg, fn($v) => $v !== null && $v !== '' && $v !== false));
        $r->update(['whatsapp_gateway_config' => $isEmpty ? null : $cfg]);
        return back()->with('success', 'Konfigurasi WhatsApp gateway berhasil disimpan.');
    }

    // ── Pengaturan Reseller ──────────────────────────────────────────────────

    public function settings()
    {
        $r              = $this->reseller();
        $pendingRequest = $r->settingsRequests()->where('status', 'pending')->latest()->first();
        $lastRequest    = $r->settingsRequests()->latest()->first();
        return view('reseller_portal.settings', compact('r', 'pendingRequest', 'lastRequest'));
    }

    // ── Paket Internet (read-only, daftar paket yang di-assign ke reseller) ──
    public function packagesIndex()
    {
        $r = $this->reseller();
        // Paket yang admin assign ke reseller (via pivot reseller_packages).
        // Filter is_hidden=false: paket yang di-hidden admin tidak boleh muncul di portal reseller.
        $packages = $r->packages()
            ->where('packages.is_active', true)
            ->where('packages.is_hidden', false)
            ->orderBy('packages.price')
            ->get();
        // Paket yang dimiliki sendiri oleh reseller ini (reseller_id = r->id)
        $ownedPackages = \App\Models\Package::where('reseller_id', $r->id)
            ->orderBy('price')
            ->get();

        // Hitung jumlah pelanggan aktif per paket untuk reseller ini
        $allPkgIds      = $packages->pluck('id')->merge($ownedPackages->pluck('id'));
        $customerCounts = \App\Models\Customer::where('reseller_id', $r->id)
            ->whereIn('package_id', $allPkgIds)
            ->selectRaw('package_id, COUNT(*) as total')
            ->groupBy('package_id')
            ->pluck('total', 'package_id');

        return view('reseller_portal.packages', compact('r', 'packages', 'ownedPackages', 'customerCounts'));
    }

    /** Reseller: download template + data export paket miliknya. */
    public function packageTemplate()
    {
        $r = $this->reseller();
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\PackageTemplateExport('reseller', $r->id),
            'paket-internet-' . \Illuminate\Support\Str::slug($r->name) . '.xlsx'
        );
    }

    /** Reseller: import paket. Selalu di-scope ke reseller ini (forced). */
    public function packageImport(Request $request)
    {
        $r = $this->reseller();
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);

        $importer = new \App\Imports\PackageImport(
            forcedResellerId: $r->id,
            allowResellerColumn: false, // reseller hanya boleh assign ke dirinya
        );
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $msg = "{$importer->created} paket berhasil ditambahkan.";
        if ($importer->skipped > 0) {
            $msg .= " {$importer->skipped} dilewati: " . implode(' | ', array_slice($importer->errors, 0, 5));
        }
        return redirect()->route('reseller.packages.index')->with($importer->created > 0 ? 'success' : 'error', $msg);
    }

    // ── Import Data ─────────────────────────────────────────────────────────
    //
    // Import VLAN/Zona/Jenis Gangguan untuk reseller. Setiap importer otomatis
    // di-scope ke reseller_id agar tidak mencemari data reseller lain.

    private const IMPORT_TYPES = [
        'vlan'           => ['label' => 'VLAN',           'class' => \App\Imports\VlanImport::class],
        'zona'           => ['label' => 'Zona',           'class' => \App\Imports\ZoneImport::class],
        'jenis-gangguan' => ['label' => 'Jenis Gangguan', 'class' => \App\Imports\ComplaintTypeImport::class],
    ];

    public function importIndex()
    {
        $r = $this->reseller();
        $pendingRequests = ResellerImportRequest::where('reseller_id', $r->id)
            ->orderByDesc('created_at')->take(10)->get();
        return view('reseller_portal.import', compact('r', 'pendingRequests'));
    }

    public function importDo(Request $request, string $type)
    {
        $r = $this->reseller();
        abort_unless(isset(self::IMPORT_TYPES[$type]), 404);
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], ['file.required' => 'Pilih file terlebih dahulu.']);

        $cfg = self::IMPORT_TYPES[$type];

        if ($r->importRequests()->where('type', $type)->where('status', 'pending')->exists()) {
            return back()->with('error', 'Sudah ada permintaan import ' . $cfg['label'] . ' yang menunggu persetujuan admin.');
        }

        try {
            $parser = new ParseOnlyImport();
            \Maatwebsite\Excel\Facades\Excel::import($parser, $request->file('file'));
            $rows = $parser->rows->map(fn($row) => array_map(
                fn($v) => is_string($v) ? trim($v) : $v,
                $row->toArray()
            ))->filter(fn($row) => !empty(array_filter($row, fn($v) => $v !== null && $v !== '')))->values()->toArray();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses file: ' . $e->getMessage());
        }

        if (empty($rows)) {
            return back()->with('error', 'File tidak mengandung data yang valid.');
        }

        $importReq = ResellerImportRequest::create([
            'reseller_id' => $r->id,
            'type'        => $type,
            'filename'    => $request->file('file')->getClientOriginalName(),
            'status'      => 'pending',
            'rows'        => $rows,
            'total_rows'  => count($rows),
        ]);

        app(AppNotificationService::class)->notifyAdminImportRequest(
            $r->name, $cfg['label'], count($rows),
            route('kemitraan.import-requests.show', $importReq),
            $r->id
        );

        return back()->with('import_success',
            'Permintaan import ' . $cfg['label'] . ' berhasil diajukan (' . count($rows) . ' baris). Menunggu persetujuan admin.'
        );
    }

    public function importTemplate(string $type)
    {
        // Excel template bertabel + sheet petunjuk — sama dengan admin portal
        $excelTemplates = [
            'vlan'           => [new \App\Exports\VlanTemplateExport(),          'template-vlan.xlsx'],
            'zona'           => [new \App\Exports\ZoneTemplateExport(),          'template-zona.xlsx'],
            'jenis-gangguan' => [new \App\Exports\ComplaintTypeTemplateExport(), 'template-jenis-gangguan.xlsx'],
        ];
        abort_unless(isset($excelTemplates[$type]), 404);

        [$export, $filename] = $excelTemplates[$type];
        return \Maatwebsite\Excel\Facades\Excel::download($export, $filename);
    }

    // ── VLAN ────────────────────────────────────────────────────────────────

    public function vlanIndex(Request $request)
    {
        $r = $this->reseller();
        $query = \App\Models\Vlan::where('reseller_id', $r->id)->orderBy('vlan_id');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('vlan_id', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return view('reseller_portal.vlans', [
            'r'      => $r,
            'vlans'  => $query->paginate(15)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function vlanStore(Request $request)
    {
        $r = $this->reseller();

        $data = $request->validate([
            'vlan_id'     => ['required', 'integer', 'min:1', 'max:4094',
                              Rule::unique('vlans', 'vlan_id')->where('reseller_id', $r->id)],
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $data['is_active']   = true;
        $data['reseller_id'] = $r->id;

        \App\Models\Vlan::create($data);

        return redirect()->route('reseller.vlan.index')->with('success', 'VLAN berhasil ditambahkan.');
    }

    public function vlanUpdate(Request $request, \App\Models\Vlan $vlan)
    {
        $r = $this->reseller();
        abort_if($vlan->reseller_id !== $r->id, 403);

        $data = $request->validate([
            'vlan_id'     => ['required', 'integer', 'min:1', 'max:4094',
                              Rule::unique('vlans', 'vlan_id')->ignore($vlan->id)->where('reseller_id', $r->id)],
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'is_active'   => 'boolean',
        ]);

        $vlan->update($data);

        return redirect()->route('reseller.vlan.index')->with('success', 'VLAN berhasil diperbarui.');
    }

    public function vlanDestroy(\App\Models\Vlan $vlan)
    {
        $r = $this->reseller();
        abort_if($vlan->reseller_id !== $r->id, 403);
        $vlan->delete();
        return redirect()->route('reseller.vlan.index')->with('success', 'VLAN berhasil dihapus.');
    }

    public function vlanBulkAction(Request $request)
    {
        $r = $this->reseller();

        $request->validate([
            'action' => 'required|in:delete,disable,enable',
            'ids'    => 'required|array',
            'ids.*'  => 'integer|exists:vlans,id',
        ]);

        $ids = $request->input('ids');

        $q = \App\Models\Vlan::whereIn('id', $ids)->where('reseller_id', $r->id);

        match ($request->input('action')) {
            'delete'  => (clone $q)->delete(),
            'disable' => (clone $q)->update(['is_active' => false]),
            'enable'  => (clone $q)->update(['is_active' => true]),
        };

        $labels = ['delete' => 'dihapus', 'disable' => 'dinonaktifkan', 'enable' => 'diaktifkan'];
        return redirect()->route('reseller.vlan.index')
            ->with('success', count($ids) . ' VLAN berhasil ' . $labels[$request->input('action')] . '.');
    }

    // ── Jenis Gangguan Reseller ──────────────────────────────────────────────

    public function complaintTypeIndex()
    {
        $r = $this->reseller();
        $types = \App\Models\ComplaintType::where('reseller_id', $r->id)->orderBy('name')->get();
        return view('reseller_portal.complaint-types', compact('r', 'types'));
    }

    public function complaintTypeStore(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'color'       => 'nullable|string|max:20',
            'description' => 'nullable|string|max:255',
            'show_in_app' => 'nullable|boolean',
        ]);
        $data['reseller_id'] = $r->id;
        $data['is_active']   = true;
        $data['show_in_app'] = $request->boolean('show_in_app', true);
        \App\Models\ComplaintType::create($data);
        return back()->with('success', 'Jenis gangguan berhasil ditambahkan.');
    }

    public function complaintTypeUpdate(Request $request, \App\Models\ComplaintType $complaintType)
    {
        $r = $this->reseller();
        abort_if($complaintType->reseller_id !== $r->id, 403);
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'color'       => 'nullable|string|max:20',
            'description' => 'nullable|string|max:255',
            'is_active'   => 'nullable|boolean',
            'show_in_app' => 'nullable|boolean',
        ]);
        $data['is_active']   = $request->boolean('is_active', true);
        $data['show_in_app'] = $request->boolean('show_in_app', true);
        $complaintType->update($data);
        return back()->with('success', 'Jenis gangguan berhasil diperbarui.');
    }

    public function complaintTypeDestroy(\App\Models\ComplaintType $complaintType)
    {
        $r = $this->reseller();
        abort_if($complaintType->reseller_id !== $r->id, 403);
        $complaintType->delete();
        return back()->with('success', 'Jenis gangguan dihapus.');
    }

    public function settingsSave(Request $request)
    {
        $r = $this->reseller();

        $data = $request->validate([
            'name'         => 'required|string|max:255',
            'owner_name'   => 'nullable|string|max:255',
            'nik'          => 'nullable|string|max:20',
            'address'      => 'nullable|string|max:500',
            'whatsapp'     => 'nullable|string|max:30',
            'email'        => 'nullable|email|max:255',
            'bank_name'         => 'nullable|string|max:100',
            'bank_account'      => 'nullable|string|max:255',
            'bank_account_name' => 'nullable|string|max:255',
            'pks_file'          => 'nullable|file|mimes:pdf|max:5120',
            'logo_file'    => 'nullable|file|mimes:jpg,jpeg,png,webp,svg|max:2048',
        ]);

        // Batalkan jika sudah ada permintaan pending
        if ($r->settingsRequests()->where('status', 'pending')->exists()) {
            return back()->with('error', 'Masih ada permohonan pengaturan yang menunggu persetujuan admin. Tunggu hingga diproses.');
        }

        $oldData = $r->only(['name','owner_name','nik','address','whatsapp','email','bank_name','bank_account','bank_account_name']);
        $newData = \Arr::only($data, ['name','owner_name','nik','address','whatsapp','email','bank_name','bank_account','bank_account_name']);

        // Simpan file sementara di direktori pending
        $pendingFiles = [];
        if ($request->hasFile('pks_file')) {
            $pendingFiles['pks_file'] = $request->file('pks_file')->store('reseller-settings-pending', 'public');
        }
        if ($request->hasFile('logo_file')) {
            $pendingFiles['logo_file'] = $request->file('logo_file')->store('reseller-settings-pending', 'public');
        }

        $r->settingsRequests()->create([
            'old_data'      => $oldData,
            'new_data'      => $newData,
            'pending_files' => $pendingFiles ?: null,
            'status'        => 'pending',
        ]);

        // Notifikasi ke admin
        app(AppNotificationService::class)->notifyAdminSettingsRequest(
            $r->name,
            route('kemitraan.settings-requests'),
            $r->id
        );

        return back()->with('success', 'Permohonan pengaturan akun telah dikirim dan menunggu persetujuan admin.');
    }

    // ── Print: Surat Pengajuan Pencairan ─────────────────────────────────────

    public function suratPencairan(ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);

        // Jika reseller sudah upload surat ditandatangani → tampilkan file PDF tersebut
        if ($withdrawal->surat_signed_file && Storage::disk('public')->exists($withdrawal->surat_signed_file)) {
            return response()->file(Storage::disk('public')->path($withdrawal->surat_signed_file));
        }

        return view('reseller_portal.surat-pencairan', compact('r', 'withdrawal'));
    }

    public function suratPencairanPdf(ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);

        if ($withdrawal->surat_signed_file && Storage::disk('public')->exists($withdrawal->surat_signed_file)) {
            $filename = 'Surat-Pengajuan-WD-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-signed.pdf';
            return response()->download(Storage::disk('public')->path($withdrawal->surat_signed_file), $filename);
        }

        $pdf = Pdf::loadView('reseller_portal.surat-pencairan-pdf', compact('r', 'withdrawal'))
                  ->setPaper('a4', 'portrait');

        $filename = 'Surat-Pengajuan-WD-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $withdrawal->created_at->format('mY') . '.pdf';

        return $pdf->download($filename);
    }

    public function uploadSuratSigned(Request $request, ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);

        $request->validate([
            'surat_file' => 'required|file|mimes:pdf|max:5120',
        ]);

        // hapus file lama jika ada
        if ($withdrawal->surat_signed_file && Storage::disk('public')->exists($withdrawal->surat_signed_file)) {
            Storage::disk('public')->delete($withdrawal->surat_signed_file);
        }

        $path = $this->storeUpload($request->file('surat_file'), 'withdrawals/surat-signed');
        $withdrawal->update(['surat_signed_file' => $path]);

        return back()->with('success', 'Surat pengajuan yang sudah ditandatangani berhasil diunggah.');
    }

    // ── Print: Kwitansi Pencairan ─────────────────────────────────────────────

    public function kwitansiPencairan(ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);
        abort_if($withdrawal->status !== 'completed', 403, 'Kwitansi hanya tersedia untuk pencairan yang sudah selesai.');

        // Prioritas: kwitansi final (signed reseller) > kwitansi admin > generate dari blade
        $file = $withdrawal->kwitansi_signed_file ?: $withdrawal->kwitansi_admin_file;
        if ($file && Storage::disk('public')->exists($file)) {
            return response()->file(Storage::disk('public')->path($file));
        }

        return view('reseller_portal.kwitansi-pencairan', compact('r', 'withdrawal'));
    }

    public function kwitansiPencairanPdf(ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);
        abort_if($withdrawal->status !== 'completed', 403, 'Kwitansi hanya tersedia untuk pencairan yang sudah selesai.');

        $file = $withdrawal->kwitansi_signed_file ?: $withdrawal->kwitansi_admin_file;
        if ($file && Storage::disk('public')->exists($file)) {
            $suffix   = $withdrawal->kwitansi_signed_file ? 'final' : 'admin';
            $filename = 'Kwitansi-Pencairan-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $suffix . '.pdf';
            return response()->download(Storage::disk('public')->path($file), $filename);
        }

        $pdf = Pdf::loadView('reseller_portal.kwitansi-pencairan-pdf', compact('r', 'withdrawal'))
                  ->setPaper('a4', 'portrait');

        $tglApprove = $withdrawal->approved_at
            ? \Carbon\Carbon::parse($withdrawal->approved_at)->format('mY')
            : $withdrawal->updated_at->format('mY');

        $filename = 'Kwitansi-Pencairan-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $tglApprove . '.pdf';

        return $pdf->download($filename);
    }

    public function uploadKwitansiSigned(Request $request, ResellerWithdrawal $withdrawal)
    {
        $r = $this->reseller();
        abort_if($withdrawal->reseller_id !== $r->id, 403);
        abort_if($withdrawal->status !== 'completed', 403);
        abort_if(!$withdrawal->kwitansi_admin_file, 422, 'Admin belum mengunggah kwitansi yang ditandatangani.');

        $request->validate([
            'kwitansi_file' => 'required|file|mimes:pdf|max:5120',
        ]);

        if ($withdrawal->kwitansi_signed_file && Storage::disk('public')->exists($withdrawal->kwitansi_signed_file)) {
            Storage::disk('public')->delete($withdrawal->kwitansi_signed_file);
        }

        $path = $this->storeUpload($request->file('kwitansi_file'), 'withdrawals/kwitansi-signed');
        $withdrawal->update(['kwitansi_signed_file' => $path]);

        return back()->with('success', 'Kwitansi final berhasil diunggah. Proses pencairan selesai.');
    }

    // ── Tiket ────────────────────────────────────────────────────────────────

    public function tickets(Request $request)
    {
        return $this->listTickets($request, null);
    }

    public function ticketsInstallation(Request $request)
    {
        return $this->listTickets($request, 'pemasangan');
    }

    public function ticketsComplaint(Request $request)
    {
        return $this->listTickets($request, 'gangguan');
    }

    private function listTickets(Request $request, ?string $forceType)
    {
        $r = $this->reseller();
        $q = Ticket::with(['customer', 'complaintType', 'technicians'])
            ->where('reseller_id', $r->id)
            ->latest();

        $type = $forceType ?: $request->input('type');
        if ($type) $q->where('type', $type);

        if ($status = $request->input('status')) {
            if ($status === 'open')   $q->whereNull('closed_at');
            if ($status === 'closed') $q->whereNotNull('closed_at');
        }
        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        $tickets = $q->paginate(15)->withQueryString();

        $base = Ticket::where('reseller_id', $r->id);
        $stats = [
            'total'      => (clone $base)->count(),
            'open'       => (clone $base)->whereNull('closed_at')->count(),
            'closed'     => (clone $base)->whereNotNull('closed_at')->count(),
            'pemasangan' => (clone $base)->where('type', 'pemasangan')->count(),
            'gangguan'   => (clone $base)->where('type', 'gangguan')->count(),
        ];

        $pageTitle = match ($forceType) {
            'pemasangan' => 'Tiket Pemasangan',
            'gangguan'   => 'Tiket Gangguan',
            default      => 'Semua Tiket',
        };

        $complaintTypes = collect();
        $teknisi        = collect();
        $customers      = collect();
        if ($forceType === 'gangguan') {
            $complaintTypes = \App\Models\ComplaintType::where('is_active', true)
                ->where('reseller_id', $r->id)
                ->orderBy('name')->get();
            $teknisi        = $r->teknisi()->where('is_active', true)->orderBy('name')->get(['users.id', 'users.name']);
            $customers      = Customer::where('reseller_id', $r->id)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'customer_id']);
        }

        return view('reseller_portal.tickets', compact('r', 'tickets', 'stats', 'forceType', 'pageTitle', 'complaintTypes', 'teknisi', 'customers'));
    }

    public function showTicket(Ticket $ticket)
    {
        $r = $this->reseller();
        abort_if($ticket->reseller_id !== $r->id, 403);

        $ticket->load([
            'customer.package',
            'customer.zone',
            'customer.odp',
            'customer.oltDevice',
            'customer.mikrotikDevice',
            'complaintType',
            'repairType',
            'repairTypes',
            'technicians',
            'progresses',
            'createdBy',
            'resolvedBy',
        ]);

        // Perangkat aktif terpasang di pelanggan (inventory)
        $customerDevices = collect();
        $ticketItems     = collect();
        if ($ticket->customer_id) {
            $customerDevices = \App\Models\InventoryTransaction::with('item.category')
                ->where('type', 'out')
                ->where('related_type', \App\Models\Customer::class)
                ->where('related_id', $ticket->customer_id)
                ->whereNull('returned_at')
                ->latest()->get();

            $ticketItems = \App\Models\InventoryTransaction::with('item')
                ->where('related_type', \App\Models\Customer::class)
                ->where('related_id', $ticket->customer_id)
                ->where('notes', 'like', '%' . $ticket->ticket_number . '%')
                ->latest()->get();
        }

        $canManage = $ticket->type === 'gangguan' && $this->resellerCanManageTicket($ticket, $r);

        return view('reseller_portal.ticket-show', compact('r', 'ticket', 'customerDevices', 'ticketItems', 'canManage'));
    }

    public function ticketLiveStatus(Ticket $ticket)
    {
        $r = $this->reseller();
        abort_if($ticket->reseller_id !== $r->id, 403);

        $c = $ticket->customer()->with(['oltDevice', 'mikrotikDevice'])->first();
        if (!$c) {
            return response()->json(['error' => 'Tidak ada pelanggan terkait']);
        }

        return response()->json([
            'pppoe' => $this->fetchPppoeLive($c),
            'gpon'  => $this->fetchGponLive($c),
            'tr069' => $this->fetchTr069Live($c),
        ]);
    }

    private function fetchPppoeLive($c): array
    {
        $out = ['checked' => true, 'online' => false, 'ip' => null, 'uptime' => null, 'caller_id' => null, 'router' => null, 'error' => null];
        if (!$c->pppoe_username) {
            $out['error'] = 'PPPoE username belum di-set';
            return $out;
        }

        try {
            $svc     = new \App\Services\MikrotikService();
            $devices = $c->mikrotik_device_id
                ? \App\Models\MikrotikDevice::where('id', $c->mikrotik_device_id)->where('is_active', true)->get()
                : \App\Models\MikrotikDevice::where('is_active', true)->get();

            foreach ($devices as $device) {
                try {
                    if (!$svc->connect($device)) continue;
                    $sessions = $svc->getActiveSessions();
                    foreach ($sessions as $s) {
                        if (($s['name'] ?? '') === $c->pppoe_username) {
                            $out['online']    = true;
                            $out['ip']        = $s['address']   ?? null;
                            $out['uptime']    = $s['uptime']    ?? null;
                            $out['caller_id'] = $s['caller-id'] ?? null;
                            $out['router']    = $device->name;
                            $svc->disconnect();
                            return $out;
                        }
                    }
                    $svc->disconnect();
                } catch (\Throwable) {}
            }
        } catch (\Throwable $e) {
            $out['error'] = 'Gagal koneksi ke Mikrotik';
        }

        return $out;
    }

    private function fetchGponLive($c): array
    {
        $out = ['checked' => true, 'available' => false, 'status' => null, 'phase' => null,
                'rx_power' => null, 'tx_power' => null, 'olt_rx' => null, 'sn' => null,
                'olt_name' => null, 'port' => null, 'ont_id' => null, 'error' => null];

        if (!$c->oltDevice || !$c->olt_port || !$c->olt_ont_id) {
            $out['error'] = 'Data OLT/Port/ONT belum lengkap';
            return $out;
        }

        $out['olt_name'] = $c->oltDevice->name;
        $out['port']     = $c->olt_port;
        $out['ont_id']   = $c->olt_ont_id;

        try {
            $svc = new \App\Services\OltService();
            if (!$svc->connect($c->oltDevice)) {
                $out['error'] = 'Gagal koneksi ke OLT';
                return $out;
            }
            $onts = $svc->getOntsByPort($c->olt_port);
            $svc->disconnect();

            foreach ($onts as $ont) {
                if ((string) ($ont['id'] ?? '') === (string) $c->olt_ont_id) {
                    $out['available'] = true;
                    $out['status']    = $ont['status']    ?? null;
                    $out['phase']     = $ont['phase']     ?? null;
                    $out['rx_power']  = $ont['rx_power']  ?? null;
                    $out['tx_power']  = $ont['tx_power']  ?? null;
                    $out['olt_rx']    = $ont['olt_rx']    ?? null;
                    $out['sn']        = $ont['sn']        ?? null;
                    return $out;
                }
            }
            $out['error'] = 'ONT ID tidak ditemukan di port tersebut';
        } catch (\Throwable $e) {
            $out['error'] = 'Gagal query OLT';
        }

        return $out;
    }

    private function fetchTr069Live($c): array
    {
        $out = ['checked' => true, 'available' => false, 'error' => null];

        if (!$c->genieacs_device_id) {
            $out['error'] = 'Perangkat TR-069 belum di-set';
            return $out;
        }

        try {
            $svc = new \App\Services\GenieacsService();
            $d   = $svc->getDevice($c->genieacs_device_id);
            if (!$d) {
                $out['error'] = 'Perangkat tidak ditemukan di GenieACS';
                return $out;
            }

            $p = fn(...$paths) => collect($paths)
                ->map(fn($path) => \App\Services\GenieacsService::param($d, $path))
                ->first(fn($v) => $v !== null && $v !== '');

            $rxRaw = $p(
                'VirtualParameters.RXPower',
                'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower',
                'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPONLinkConfig.RXPower',
                'InternetGatewayDevice.X_ZTE-COM_PON.RXPower',
                'InternetGatewayDevice.X_CMCC_ONU.OpticalRxPower'
            );
            $rxPower = null;
            if ($rxRaw !== null && $rxRaw !== '') {
                $val = (float) $rxRaw;
                $rxPower = ($val > -100 && $val < 100) ? round($val, 2) : round($val * 0.1 - 30, 2);
            }

            $out['available']   = true;
            $out['manufacturer']= $p('InternetGatewayDevice.DeviceInfo.Manufacturer', 'Device.DeviceInfo.Manufacturer');
            $out['model']       = $p('InternetGatewayDevice.DeviceInfo.ModelName', 'Device.DeviceInfo.ModelName');
            $out['serial']      = $p('VirtualParameters.getSerialNumber', 'InternetGatewayDevice.DeviceInfo.SerialNumber', 'Device.DeviceInfo.SerialNumber');
            $out['firmware']    = $p('InternetGatewayDevice.DeviceInfo.SoftwareVersion', 'Device.DeviceInfo.SoftwareVersion');
            $out['ip_wan']      = $p('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.ExternalIPAddress', 'Device.IP.Interfaces.1.IPv4Addresses.1.IPAddress');
            $out['pppoe_ip']    = $p('VirtualParameters.pppoeIP', 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress', 'Device.PPP.Interface.1.IPCP.LocalIPAddress');
            $out['ssid']        = $p('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', 'Device.WiFi.SSID.1.SSID');
            $out['temperature'] = (($t = $p('VirtualParameters.gettemp')) !== null) ? $t . ' °C' : null;
            $out['rx_power']    = $rxPower !== null ? $rxPower . ' dBm' : null;
            $out['last_inform'] = isset($d['_lastInform']) ? date('d M Y H:i', strtotime($d['_lastInform'])) : null;
            $out['uptime']      = $p('InternetGatewayDevice.DeviceInfo.UpTime', 'Device.DeviceInfo.UpTime');

            // Hitung online berdasarkan last_inform (kurang dari 10 menit lalu)
            if (isset($d['_lastInform'])) {
                $diff = time() - strtotime($d['_lastInform']);
                $out['online'] = $diff < 600;
            }
        } catch (\Throwable $e) {
            $out['error'] = 'Gagal koneksi ke GenieACS';
        }

        return $out;
    }

    public function addTicketProgress(Request $request, Ticket $ticket)
    {
        $r = $this->reseller();
        abort_if($ticket->reseller_id !== $r->id, 403);

        $request->validate([
            'message' => 'required|string|max:1000',
        ], ['message.required' => 'Isi progress wajib diisi.']);

        TicketProgress::create([
            'ticket_id'  => $ticket->id,
            'actor_type' => 'reseller',
            'actor_id'   => Auth::id(),
            'actor_name' => $r->name,
            'message'    => $request->message,
        ]);
        $this->notifyTeknisiOfResellerNote($ticket, $r, $request->message);

        return back()->with('success', 'Progress berhasil ditambahkan.');
    }

    /**
     * Reseller boleh mengelola (update status / penugasan / tutup) tiket gangguan miliknya bila:
     * dibuat sendiri, atau semua teknisi yang ditugaskan adalah teknisi mitra reseller ini
     * (termasuk tiket dari pelanggan yang belum punya teknisi). Tiket yang admin tugaskan ke
     * teknisi ISP tetap read-only agar penugasan ISP tidak terhapus oleh sync teknisi reseller.
     */
    private function resellerCanManageTicket(Ticket $ticket, Reseller $r): bool
    {
        if ((int) $ticket->reseller_id !== (int) $r->id) return false;
        if ($ticket->created_by !== null && (int) $ticket->created_by === (int) Auth::id()) return true;

        $assigned = $ticket->technicians()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        if (empty($assigned)) return true;
        $mine = $r->teknisi()->whereIn('users.id', $assigned)->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        return count(array_diff($assigned, $mine)) === 0;
    }

    public function complaintStore(Request $request)
    {
        $r = $this->reseller();

        // Penugasan teknisi wajib hanya jika reseller punya teknisi terdaftar
        // (agar tiket tetap bisa dibuat saat belum ada teknisi sama sekali).
        $hasTeknisi = \DB::table('reseller_teknisi')->where('reseller_id', $r->id)->exists();

        $data = $request->validate([
            'customer_id'       => ['required', Rule::exists('customers', 'id')->where('reseller_id', $r->id)],
            'complaint_type_id' => ['required', Rule::exists('complaint_types', 'id')->where('reseller_id', $r->id)],
            'title'             => 'required|string|max:200',
            'description'       => 'required|string|max:2000',
            'priority'          => 'required|in:low,medium,high,critical',
            'technician_ids'    => $hasTeknisi ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'technician_ids.*'  => ['integer', Rule::exists('reseller_teknisi', 'user_id')->where('reseller_id', $r->id)],
        ], [
            'customer_id.required'       => 'Nama pelanggan wajib dipilih.',
            'customer_id.exists'         => 'Pelanggan tidak ditemukan. Pilih pelanggan terdaftar dari daftar.',
            'complaint_type_id.required' => 'Jenis gangguan wajib dipilih.',
            'complaint_type_id.exists'   => 'Jenis gangguan tidak valid.',
            'title.required'             => 'Judul tiket wajib diisi.',
            'description.required'       => 'Deskripsi / keluhan wajib diisi.',
            'priority.required'          => 'Prioritas wajib dipilih.',
            'priority.in'                => 'Prioritas tidak valid.',
            'technician_ids.required'    => 'Penugasan teknisi wajib diisi — pilih minimal satu teknisi.',
            'technician_ids.min'         => 'Penugasan teknisi wajib diisi — pilih minimal satu teknisi.',
        ]);

        $techIds = $data['technician_ids'] ?? [];
        unset($data['technician_ids']);

        $data['ticket_number'] = Ticket::generateNumber();
        $data['reseller_id']   = $r->id;
        $data['type']          = 'gangguan';
        $data['status']        = 'open';
        $data['created_by']    = Auth::id();

        $ticket = Ticket::create($data);
        if ($techIds) {
            $ticket->syncTechnicians($techIds);
        }

        // Notifikasi in-app ke admin.
        $ticketUrl = route('reseller.tickets.show', $ticket);
        $customerName = $ticket->customer?->name ?? '—';
        try {
            app(AppNotificationService::class)->notifyAdminResellerTicket($r->name, $ticket->ticket_number, $customerName, $ticketUrl, $r->id);
        } catch (\Throwable $e) {
            \Log::warning('Notif admin tiket reseller gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }

        // Teknisi yang ditugaskan: in-app/aplikasi (link portal TEKNISI, bukan portal reseller)
        // + WhatsApp memakai template reseller.
        if ($techIds) {
            \App\Support\ResellerTeknisiNotifier::assigned($ticket, $techIds, $r);
        }

        // Notifikasi WhatsApp ke pelanggan.
        if (setting('whatsapp_enabled')) {
            try {
                app(\App\Services\WhatsappService::class)->sendTicketCustomerNotification($ticket);
            } catch (\Throwable $e) {
                \Log::warning('Ticket WA notif (reseller) gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
            }
        }

        return redirect()->route('reseller.tickets.show', $ticket)->with('success', "Tiket {$ticket->ticket_number} berhasil dibuat.");
    }

    public function complaintUpdate(Request $request, Ticket $ticket)
    {
        $r = $this->reseller();
        abort_if($ticket->reseller_id !== $r->id, 403);
        abort_if($ticket->type !== 'gangguan', 403);
        abort_unless($this->resellerCanManageTicket($ticket, $r), 403, 'Tiket ini dikelola admin — Anda tidak bisa mengubahnya.');

        $data = $request->validate([
            'status'           => 'required|in:open,in_progress,resolved,closed',
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => ['integer', Rule::exists('reseller_teknisi', 'user_id')->where('reseller_id', $r->id)],
        ]);

        $techIds = array_map('intval', $data['technician_ids'] ?? []);
        unset($data['technician_ids']);

        if ($data['status'] === 'resolved' && !$ticket->resolved_at) {
            $data['resolved_at'] = now();
        }
        if ($data['status'] === 'closed' && !$ticket->closed_at) {
            $data['closed_at'] = now();
            $data['resolved_at'] = $ticket->resolved_at ?? now();
        }

        $ticket->update($data);

        // Sinkron teknisi HANYA bila form memang mengirim daftar teknisi (penanda
        // sync_technicians). BUG lama: form tanpa daftar teknisi (reseller belum punya
        // teknisi aktif) → sync([]) menghapus semua penugasan.
        if ($request->has('technician_ids') || $request->boolean('sync_technicians')) {
            $prevIds = $ticket->technicians()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
            $ticket->syncTechnicians($techIds);
            $newIds = array_values(array_diff($techIds, $prevIds));
            if ($newIds && $ticket->status !== 'closed') {
                $ticket->unsetRelation('technicians');
                \App\Support\ResellerTeknisiNotifier::assigned($ticket, $newIds, $r);
            }
        }

        return back()->with('success', 'Tiket berhasil diperbarui.');
    }

    public function complaintClose(Ticket $ticket)
    {
        $r = $this->reseller();
        abort_if($ticket->reseller_id !== $r->id, 403);
        abort_if($ticket->type !== 'gangguan', 403);
        abort_unless($this->resellerCanManageTicket($ticket, $r), 403, 'Tiket ini dikelola admin — Anda tidak bisa menutupnya.');

        $ticket->update(['status' => 'closed', 'closed_at' => now(), 'resolved_at' => $ticket->resolved_at ?? now()]);

        return back()->with('success', 'Tiket berhasil ditutup.');
    }

    // ── Teknisi ─────────────────────────────────────────────────────────────

    public function teknisiIndex()
    {
        $r = $this->reseller();
        $teknisi = $r->teknisi()->orderBy('name')->get();

        // Ringkasan kerja per teknisi (hanya tiket milik reseller ini).
        $summary = [];
        $ids = $teknisi->pluck('id')->all();
        if ($ids) {
            try {
                $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
                $monthStart = now()->startOfMonth()->toDateTimeString();
                $rows = DB::connection($conn)->table('ticket_technicians as tt')
                    ->join('tickets as t', 't.id', '=', 'tt.ticket_id')
                    ->where('t.reseller_id', $r->id)
                    ->whereIn('tt.user_id', $ids)
                    ->groupBy('tt.user_id')
                    ->selectRaw('tt.user_id,
                        SUM(CASE WHEN t.closed_at IS NULL AND t.resolved_at IS NULL THEN 1 ELSE 0 END) AS open_count,
                        SUM(CASE WHEN t.resolved_at IS NOT NULL AND t.closed_at IS NULL THEN 1 ELSE 0 END) AS waiting_count,
                        SUM(CASE WHEN COALESCE(t.resolved_at, t.closed_at) >= ? THEN 1 ELSE 0 END) AS done_month,
                        SUM(CASE WHEN COALESCE(t.resolved_at, t.closed_at) >= ? AND t.type = ? THEN 1 ELSE 0 END) AS done_install,
                        SUM(CASE WHEN COALESCE(t.resolved_at, t.closed_at) >= ? AND t.type = ? THEN 1 ELSE 0 END) AS done_complaint,
                        MAX(t.updated_at) AS last_activity', [$monthStart, $monthStart, 'pemasangan', $monthStart, 'gangguan'])
                    ->get();
                foreach ($rows as $row) $summary[(int) $row->user_id] = $row;
            } catch (\Throwable $e) {
                \Log::warning('Ringkasan teknisi mitra gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
            }
        }

        return view('reseller_portal.teknisi', compact('r', 'teknisi', 'summary'));
    }

    /** Rules form teknisi — unique dicek di koneksi tabel users (User di-pin ke 'mysql'). */
    private function teknisiRules(?\App\Models\User $user = null): array
    {
        $usersTable = ((new \App\Models\User)->getConnectionName() ?: config('database.default')) . '.users';
        return [
            'name'     => 'required|string|max:150',
            'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/', Rule::unique($usersTable, 'username')->ignore($user?->id)],
            'email'    => ['nullable', 'email', 'max:150', Rule::unique($usersTable, 'email')->ignore($user?->id)],
            'phone'    => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s().]+$/'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6', 'confirmed'],
            'is_active'=> 'nullable|boolean',
        ];
    }

    private function teknisiMessages(): array
    {
        return [
            'name.required'      => 'Nama teknisi wajib diisi.',
            'username.unique'    => 'Username sudah dipakai akun lain.',
            'username.regex'     => 'Username hanya boleh huruf, angka, titik, strip, atau garis bawah (tanpa spasi).',
            'username.min'       => 'Username minimal 3 karakter.',
            'email.unique'       => 'Email sudah dipakai akun lain.',
            'email.email'        => 'Format email tidak valid.',
            'phone.regex'        => 'Nomor HP/WA hanya boleh berisi angka.',
            'password.required'  => 'Password wajib diisi.',
            'password.min'       => 'Password minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }

    /** Normalisasi nomor HP/WA → 62xxx (dipakai notifikasi WhatsApp ke teknisi). */
    private function normalizeTeknisiPhone(?string $raw): ?string
    {
        $p = preg_replace('/\D+/', '', (string) $raw);
        if ($p === '') return null;
        if (str_starts_with($p, '0')) $p = '62' . substr($p, 1);
        elseif (str_starts_with($p, '8')) $p = '62' . $p;
        return $p;
    }

    public function teknisiStore(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate($this->teknisiRules(), $this->teknisiMessages());

        // Role teknisi yang benar-benar ada di DB (nama bisa 'Teknisi' / 'teknisi').
        $role = \App\Models\User::teknisiRole();
        if (!$role) {
            return back()->with('error', 'Role Teknisi belum tersedia di sistem. Hubungi admin.')->withInput();
        }

        // Username: pakai input; kalau kosong turunkan dari email / nama (dijamin unik).
        $username = strtolower(trim((string) ($data['username'] ?? '')));
        if ($username === '') {
            $seed = !empty($data['email']) ? explode('@', $data['email'])[0] : $data['name'];
            $base = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $seed)) ?: 'teknisi';
            $username = $base;
            $suffix = 1;
            while (\App\Models\User::where('username', $username)->exists()) {
                $username = $base . $suffix++;
            }
        }
        // Email opsional — login portal & aplikasi bisa pakai username.
        $email = !empty($data['email']) ? strtolower($data['email']) : $username . '@teknisi.local';
        if (empty($data['email']) && \App\Models\User::where('email', $email)->exists()) {
            $email = $username . '.' . $r->id . '.' . substr(md5(uniqid('', true)), 0, 4) . '@teknisi.local';
        }

        $userConn = (new \App\Models\User)->getConnectionName() ?: config('database.default');
        DB::connection($userConn)->beginTransaction();
        try {
            $user = \App\Models\User::create([
                'name'       => $data['name'],
                'username'   => $username,
                'email'      => $email,
                'phone'      => $this->normalizeTeknisiPhone($data['phone'] ?? null),
                'password'   => $data['password'], // di-hash oleh cast 'hashed' model User
                'is_active'  => $request->has('is_active') ? $request->boolean('is_active') : true,
                // Ikuti perusahaan akun reseller (reseller Perusahaan B → portal teknisi pakai DB B).
                'company_id' => Auth::user()?->company_id,
            ]);
            $user->assignRole($role);
            $r->attachTeknisi($user->id); // pivot ditulis ke koneksi parent (mysql_b utk reseller B)
            DB::connection($userConn)->commit();
        } catch (\Throwable $e) {
            DB::connection($userConn)->rollBack();
            \Log::warning('Tambah teknisi mitra gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
            return back()->with('error', 'Gagal menyimpan teknisi: ' . $e->getMessage())->withInput();
        }

        return back()->with('success', "Teknisi {$user->name} ditambahkan. Login portal teknisi / aplikasi dengan username \"{$username}\" dan password yang dibuat.");
    }

    public function teknisiUpdate(Request $request, \App\Models\User $user)
    {
        $r = $this->reseller();
        abort_unless($r->teknisi()->where('user_id', $user->id)->exists(), 403);

        $data = $request->validate($this->teknisiRules($user), $this->teknisiMessages());

        $update = [
            'name'      => $data['name'],
            'phone'     => $this->normalizeTeknisiPhone($data['phone'] ?? null),
            // Field tidak dikirim (mis. form aplikasi lama) → status aktif TIDAK berubah.
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : (bool) $user->is_active,
        ];
        if (!empty($data['username'])) $update['username'] = strtolower($data['username']);
        if (!empty($data['email']))    $update['email']    = strtolower($data['email']);
        if (!empty($data['password'])) $update['password'] = $data['password']; // cast 'hashed'
        $user->update($update);

        // Nonaktif / reset password → putuskan sesi aplikasi (token API) yang masih login.
        if (!$update['is_active'] || !empty($data['password'])) {
            try { $user->tokens()->delete(); } catch (\Throwable) {}
        }
        // Akun lama yang kehilangan role teknisi → pulihkan supaya tetap bisa login portal teknisi.
        if (!$user->isTeknisiRole() && ($role = \App\Models\User::teknisiRole())) {
            try { $user->assignRole($role); } catch (\Throwable) {}
        }

        return back()->with('success', 'Data teknisi berhasil diperbarui.');
    }

    public function teknisiDestroy(\App\Models\User $user)
    {
        $r = $this->reseller();
        abort_unless($r->teknisi()->where('user_id', $user->id)->exists(), 403);
        $r->detachTeknisi($user->id);

        // Akun teknisi mitra yang tidak lagi terhubung ke reseller mana pun WAJIB dinonaktifkan:
        // tanpa link reseller_teknisi, portal teknisi menganggapnya teknisi ISP (bisa lihat data ISP).
        try {
            $stillLinked = \App\Services\CompanyMerge::sum(fn ($conn) =>
                DB::connection($conn)->table('reseller_teknisi')->where('user_id', $user->id)->count());
        } catch (\Throwable) {
            $stillLinked = DB::table('reseller_teknisi')->where('user_id', $user->id)->count();
        }
        $deactivated = false;
        if (!$stillLinked && $user->isTeknisiRole() && $user->getRoleNames()->count() <= 1) {
            $user->update(['is_active' => false]);
            try { $user->tokens()->delete(); } catch (\Throwable) {}
            $deactivated = true;
        }

        return back()->with('success', $deactivated
            ? 'Teknisi dihapus dari daftar Anda dan akun loginnya dinonaktifkan.'
            : 'Teknisi berhasil dihapus dari daftar Anda.');
    }

    // ── Calon Pelanggan (Prospects) ─────────────────────────────────────────

    private function ownsProspect(\App\Models\ProspectCustomer $prospect): void
    {
        abort_unless($prospect->reseller_id === $this->reseller()->id, 403);
    }

    public function prospectIndex(Request $request)
    {
        $r = $this->reseller();
        $q = \App\Models\ProspectCustomer::where('reseller_id', $r->id)
            ->where('status', 'pending')
            ->with(['package', 'zone'])
            ->latest();
        if ($s = $request->search) $q->where('name', 'like', "%$s%")->orWhere('whatsapp', 'like', "%$s%");
        $prospects = $q->paginate(15)->withQueryString();
        return view('reseller_portal.prospects', compact('r', 'prospects'));
    }

    private function prospectValidationRules(\App\Models\Reseller $r): array
    {
        return [
            'name'             => 'required|string|max:150',
            'whatsapp'         => 'required|string|max:20',
            'email'            => 'nullable|email|max:100',
            'id_card'          => 'nullable|string|max:30',
            'address'          => 'required|string',
            'zone_id'          => ['nullable', Rule::exists('zones', 'id')->where('reseller_id', $r->id)],
            'package_id'       => ['required', Rule::in($this->resellerPackageIds($r))],
            'billing_date'     => 'nullable|integer|min:1|max:28',
            'invoice_due_days' => 'nullable|integer|min:1|max:60',
            'tax_enabled'      => 'nullable|boolean',
            'notes'            => 'nullable|string',
            'latitude'         => 'nullable|numeric|between:-90,90',
            'longitude'        => 'nullable|numeric|between:-180,180',
            'maps_url'         => 'nullable|string|max:2048',
            'id_card_photo'    => 'nullable|image|max:5120',
            'house_photo'      => 'nullable|image|max:5120',
        ];
    }

    private function storeProspectPhoto(\Illuminate\Http\UploadedFile $file, string $folder): string
    {
        return $this->compressAndStore($file, $folder, 1200, 75, 'public');
    }

    /**
     * Deteksi upload yang gagal di tingkat PHP (sebelum sampai ke $request->file()).
     * Penyebab umum: file > upload_max_filesize atau total POST > post_max_size.
     *
     * @param  string[] $fields Nama-nama field file yang ada di form
     * @return string|null Pesan error untuk user, null kalau tidak ada masalah.
     */
    private function detectFileUploadError(Request $request, array $fields): ?string
    {
        // Total POST exceeded → semua isi POST kosong / hilang
        if (
            empty($_POST)
            && empty($_FILES)
            && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        ) {
            $max = ini_get('post_max_size');
            return "Total ukuran data yang dikirim melebihi batas server (post_max_size = {$max}). Kompres atau kurangi jumlah foto sebelum simpan.";
        }
        foreach ($fields as $field) {
            $errCode = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($errCode === UPLOAD_ERR_NO_FILE || $errCode === UPLOAD_ERR_OK) continue;
            $limit = ini_get('upload_max_filesize');
            return match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE
                    => "Ukuran file '{$field}' melebihi batas server (upload_max_filesize = {$limit}). Kompres foto lalu coba lagi.",
                UPLOAD_ERR_PARTIAL => "Upload '{$field}' terhenti di tengah jalan. Coba ulangi.",
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION
                    => "Server gagal menyimpan file '{$field}'. Hubungi admin.",
                default => "Upload '{$field}' gagal (kode error {$errCode}).",
            };
        }
        return null;
    }

    public function prospectCreate()
    {
        $r          = $this->reseller();
        $packages   = $this->resellerPackages($r, 'price');
        $zones      = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get();
        $addons     = \App\Models\Addon::active()->where('reseller_id', $r->id)->orderBy('sort_order')->orderBy('name')->get();
        $addonsList = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format((float)$a->price, 0, ',', '.'),
        ])->values();
        return view('reseller_portal.prospect-form', compact('r', 'packages', 'zones', 'addons', 'addonsList'));
    }

    public function prospectStore(Request $request)
    {
        $r = $this->reseller();

        // Deteksi upload yang gagal di tingkat PHP (post_max_size / upload_max_filesize)
        // sebelum validate(). Kalau dibiarkan, validate() akan anggap "no file" karena
        // nullable, lalu prospect tersimpan tanpa foto secara senyap.
        if ($msg = $this->detectFileUploadError($request, ['id_card_photo', 'house_photo'])) {
            return back()->withInput()->with('error', $msg);
        }

        $data = $request->validate($this->prospectValidationRules($r), [
            'package_id.required' => 'Paket internet wajib dipilih.',
            'latitude.between'    => 'Lokasi instalasi wajib ditentukan di peta.',
            'longitude.between'   => 'Lokasi instalasi wajib ditentukan di peta.',
        ]);

        $data['whatsapp']         = Customer::normalizePhoneNumber($data['whatsapp']);
        $data['billing_date']     = $data['billing_date'] ?? 1;
        $data['tax_enabled']      = (bool) ($data['tax_enabled'] ?? false);
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;

        if ($request->hasFile('id_card_photo')) {
            $data['id_card_photo'] = $this->storeProspectPhoto($request->file('id_card_photo'), 'prospects/ktp');
        } else {
            unset($data['id_card_photo']);
        }
        if ($request->hasFile('house_photo')) {
            $data['house_photo'] = $this->storeProspectPhoto($request->file('house_photo'), 'prospects/rumah');
        } else {
            unset($data['house_photo']);
        }

        $data['reseller_id'] = $r->id;
        $data['status']      = 'pending';
        $data['created_by']  = Auth::id();

        \App\Models\ProspectCustomer::create($data);
        return redirect()->route('reseller.prospects.index')->with('success', 'Calon pelanggan berhasil ditambahkan.');
    }

    public function prospectShow(\App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        $r = $this->reseller();
        $prospect->load(['package', 'zone', 'odp', 'createdBy', 'approvedBy', 'sales', 'technician']);
        $odps = \App\Models\Odp::active()
            ->where('reseller_id', $r->id)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id' => $o->id, 'name' => $o->name,
                'lat' => $o->latitude, 'lng' => $o->longitude,
                'capacity' => $o->capacity, 'used' => $o->customers_count,
            ]);
        return view('reseller_portal.prospect-show', compact('prospect', 'odps'));
    }

    public function prospectEdit(\App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        abort_unless($prospect->status === 'pending', 403, 'Hanya calon pelanggan berstatus pending yang dapat diedit.');
        $r          = $this->reseller();
        $packages   = $this->resellerPackages($r, 'price');
        $zones      = \App\Models\Zone::where('reseller_id', $r->id)->orderBy('name')->get();
        $addons     = \App\Models\Addon::active()->where('reseller_id', $r->id)->orderBy('sort_order')->orderBy('name')->get();
        $addonsList = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format((float)$a->price, 0, ',', '.'),
        ])->values();
        return view('reseller_portal.prospect-form', compact('r', 'prospect', 'packages', 'zones', 'addons', 'addonsList'));
    }

    public function prospectUpdate(Request $request, \App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        abort_unless($prospect->status === 'pending', 403);
        $r = $this->reseller();

        if ($msg = $this->detectFileUploadError($request, ['id_card_photo', 'house_photo'])) {
            return back()->withInput()->with('error', $msg);
        }

        $data = $request->validate($this->prospectValidationRules($r));

        $data['whatsapp']         = Customer::normalizePhoneNumber($data['whatsapp']);
        $data['billing_date']     = $data['billing_date'] ?? $prospect->billing_date ?? 1;
        $data['tax_enabled']      = (bool) ($data['tax_enabled'] ?? false);
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;

        if ($request->hasFile('id_card_photo')) {
            if ($prospect->id_card_photo) Storage::disk('public')->delete($prospect->id_card_photo);
            $data['id_card_photo'] = $this->storeProspectPhoto($request->file('id_card_photo'), 'prospects/ktp');
        } else {
            unset($data['id_card_photo']);
        }
        if ($request->hasFile('house_photo')) {
            if ($prospect->house_photo) Storage::disk('public')->delete($prospect->house_photo);
            $data['house_photo'] = $this->storeProspectPhoto($request->file('house_photo'), 'prospects/rumah');
        } else {
            unset($data['house_photo']);
        }

        $prospect->update($data);
        return redirect()->route('reseller.prospects.show', $prospect)->with('success', 'Data calon pelanggan diperbarui.');
    }

    public function prospectApprove(Request $request, \App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        // Persetujuan calon pelanggan sekarang khusus admin (portal Kemitraan).
        // Reseller hanya menambah; admin yang approve lalu melanjutkan ke antrian.
        return redirect()->route('reseller.prospects.show', $prospect)
            ->with('error', 'Persetujuan calon pelanggan dilakukan oleh admin. Silakan tunggu admin menyetujui.');
        abort_unless($prospect->status === 'pending', 422, 'Hanya status pending yang bisa disetujui.');

        $data = $request->validate([
            'connection_type' => 'required|in:pppoe,static',
        ]);

        $updateData = [
            'status'          => 'approved',
            'connection_type' => $data['connection_type'],
            'approved_by'     => Auth::id(),
            'approved_at'     => now(),
        ];

        if (!$prospect->suggested_customer_id) {
            $updateData['suggested_customer_id'] = \App\Models\Customer::generateId();
        }
        $customerId = $updateData['suggested_customer_id'] ?? $prospect->suggested_customer_id;

        if ($data['connection_type'] === 'pppoe') {
            if (!$prospect->pppoe_username) {
                // Scope ke reseller_id supaya username boleh sama dengan reseller lain
                $pppoe = \App\Models\Customer::generatePppoe($customerId, $prospect->reseller_id);
                $updateData['pppoe_username'] = $pppoe['username'];
                $updateData['pppoe_password'] = $pppoe['password'];
            }
            $updateData['ip_address'] = null;
        } else {
            $updateData['pppoe_username'] = null;
            $updateData['pppoe_password'] = null;
        }

        $prospect->update($updateData);
        $modeLabel = $data['connection_type'] === 'pppoe' ? 'PPPoE' : 'Static IP';
        return redirect()->route('reseller.queue.index')
            ->with('success', "{$prospect->name} berhasil disetujui sebagai pelanggan {$modeLabel}.");
    }

    public function prospectDestroy(\App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        abort_unless($prospect->status === 'pending', 403, 'Hanya status pending yang dapat dihapus.');
        $prospect->delete();
        return redirect()->route('reseller.prospects.index')->with('success', 'Calon pelanggan dihapus.');
    }

    // ── Antrian Pelanggan Baru ───────────────────────────────────────────────

    public function queueIndex(Request $request)
    {
        $r = $this->reseller();
        $q = \App\Models\ProspectCustomer::where('reseller_id', $r->id)
            ->where('status', 'approved')
            ->with(['package', 'zone', 'approvedBy'])
            ->latest('approved_at');
        if ($s = $request->search) $q->where('name', 'like', "%$s%");
        $prospects = $q->paginate(15)->withQueryString();
        $teknisi   = $r->teknisi()->where('is_active', true)->orderBy('name')->get(['users.id', 'users.name']);
        return view('reseller_portal.queue', compact('r', 'prospects', 'teknisi'));
    }

    public function queueShow(\App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        abort_unless($prospect->status === 'approved', 403);
        $r = $this->reseller();
        $prospect->load(['package', 'zone', 'odp', 'createdBy', 'approvedBy', 'sales', 'technician']);
        $teknisi = $r->teknisi()->where('is_active', true)->orderBy('name')->get(['users.id', 'users.name']);
        $odps = \App\Models\Odp::active()
            ->where('reseller_id', $r->id)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id' => $o->id, 'name' => $o->name,
                'lat' => $o->latitude, 'lng' => $o->longitude,
                'capacity' => $o->capacity, 'used' => $o->customers_count,
            ]);
        return view('reseller_portal.queue-show', compact('prospect', 'teknisi', 'r', 'odps'));
    }

    public function queueStoreTicket(Request $request, \App\Models\ProspectCustomer $prospect)
    {
        $this->ownsProspect($prospect);
        abort_unless($prospect->status === 'approved', 422);
        $r = $this->reseller();

        $data = $request->validate([
            'title'        => 'required|string|max:200',
            'description'  => 'nullable|string',
            'priority'     => 'required|in:low,medium,high',
            'teknisi_ids'  => 'nullable|array',
            'teknisi_ids.*'=> ['integer', Rule::exists('reseller_teknisi', 'user_id')->where('reseller_id', $r->id)],
        ]);

        // Cegah duplikat: kalau sudah ada request install_ticket pending untuk prospect ini, tolak.
        $existing = \App\Models\CustomerChangeRequest::where('reseller_id', $r->id)
            ->where('request_type', 'install_ticket')
            ->where('status', 'pending')
            ->whereJsonContains('new_data->prospect_id', $prospect->id)
            ->exists();
        if ($existing) {
            return back()->with('error', 'Sudah ada permintaan tiket pemasangan untuk calon pelanggan ini yang menunggu persetujuan admin.');
        }

        $newData = [
            'prospect_id'   => $prospect->id,
            'prospect_name' => $prospect->name,
            'title'         => $data['title'],
            'description'   => $data['description'] ?? null,
            'priority'      => $data['priority'],
            'teknisi_ids'   => array_map('intval', $data['teknisi_ids'] ?? []),
        ];

        $cr = \App\Models\CustomerChangeRequest::create([
            'reseller_id'  => $r->id,
            'customer_id'  => null,
            'request_type' => 'install_ticket',
            'old_data'     => null,
            'new_data'     => $newData,
            'status'       => 'pending',
            'notes'        => 'Permintaan tiket pemasangan untuk ' . $prospect->name,
        ]);

        // Notif ke admin
        try {
            app(\App\Services\AppNotificationService::class)->notifyAdminChangeRequest(
                $r->name,
                $prospect->name,
                route('kemitraan.request-update.show', $cr),
                $r->id
            );
        } catch (\Throwable $e) {
            \Log::warning('Notif admin install_ticket request gagal: ' . $e->getMessage());
        }

        return redirect()->route('reseller.queue.show', $prospect)
            ->with('success', 'Permintaan tiket pemasangan dikirim. Menunggu persetujuan admin.');
    }

    // ── Tiket Pemasangan ────────────────────────────────────────────────────

    private function ownsInstallationTicket(Ticket $ticket): void
    {
        abort_unless($ticket->reseller_id === $this->reseller()->id && $ticket->type === 'pemasangan', 403);
    }

    public function installationIndex(Request $request)
    {
        $r = $this->reseller();
        $q = Ticket::where('reseller_id', $r->id)
            ->where('type', 'pemasangan')
            ->with(['prospect.package', 'technicians'])
            ->latest();
        if ($s = $request->search) {
            $q->where(function ($q2) use ($s) {
                $q2->where('ticket_number', 'like', "%$s%")
                   ->orWhere('title', 'like', "%$s%")
                   ->orWhereHas('prospect', fn($q3) => $q3->where('name', 'like', "%$s%"));
            });
        }
        if ($status = $request->status) $q->where('status', $status);
        $tickets = $q->paginate(15)->withQueryString();
        return view('reseller_portal.installation-tickets', compact('r', 'tickets'));
    }

    public function installationShow(Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        $r = $this->reseller();
        $ticket->load(['prospect.package', 'prospect.zone', 'prospect.odp', 'technicians', 'progresses', 'resolvedBy', 'odp']);
        $teknisi         = $r->teknisi()->where('is_active', true)->orderBy('name')->get(['users.id', 'users.name']);
        $odps            = \App\Models\Odp::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = \App\Models\MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $oltDevices      = \App\Models\OltDevice::where('reseller_id', $r->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);
        $vlans           = \App\Models\Vlan::where('reseller_id', $r->id)->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        return view('reseller_portal.installation-ticket-show', compact('ticket', 'teknisi', 'odps', 'r', 'mikrotikDevices', 'oltDevices', 'vlans'));
    }

    public function installationUpdateTechnicians(Request $request, Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        $r = $this->reseller();
        $request->validate([
            'teknisi_ids'  => 'nullable|array',
            'teknisi_ids.*'=> ['integer', Rule::exists('reseller_teknisi', 'user_id')->where('reseller_id', $r->id)],
        ]);
        $techIds = array_map('intval', $request->input('teknisi_ids', []));
        $prevIds = $ticket->technicians()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        $ticket->syncTechnicians($techIds);
        if ($ticket->prospect && $techIds && !in_array((int) $ticket->prospect->technician_id, $techIds, true)) {
            $ticket->prospect->update(['technician_id' => $techIds[0]]);
        }

        // Kabari teknisi yang BARU ditugaskan (in-app/aplikasi + WhatsApp).
        $newIds = array_values(array_diff($techIds, $prevIds));
        if ($newIds && $ticket->status !== 'closed') {
            $ticket->unsetRelation('technicians');
            \App\Support\ResellerTeknisiNotifier::assigned($ticket, $newIds, $r);
        }
        return back()->with('success', 'Penugasan teknisi diperbarui.' . ($newIds ? ' Teknisi yang baru ditugaskan sudah dikirimi notifikasi.' : ''));
    }

    public function installationUpdateProspect(Request $request, Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        $r = $this->reseller();
        abort_unless($ticket->prospect, 404);

        $data = $request->validate([
            'odp_id'     => ['nullable', Rule::exists('odps', 'id')->where('reseller_id', $r->id)],
            'olt_port'   => 'nullable|string|max:50',
            'olt_ont_id' => 'nullable|string|max:50',
            'olt_sn'     => 'nullable|string|max:100',
            'modem_sn'   => 'nullable|string|max:100',
            'pppoe_username' => 'nullable|string|max:100',
            'pppoe_password' => 'nullable|string|max:100',
        ]);
        // prospect_customers TIDAK punya kolom olt_sn — SN ONT prospek disimpan di modem_sn
        // (sama seperti TicketController & konversi prospek→pelanggan). Jangan dibuang diam-diam.
        if (array_key_exists('olt_sn', $data)) {
            if (empty($data['modem_sn']) && !empty($data['olt_sn'])) {
                $data['modem_sn'] = $data['olt_sn'];
            }
            unset($data['olt_sn']);
        }
        $ticket->prospect->update($data);
        return back()->with('success', 'Data teknis diperbarui.');
    }

    public function installationUploadPhotos(Request $request, Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        $request->validate([
            'photo_modem'     => 'nullable|image|max:5120',
            'photo_odp'       => 'nullable|image|max:5120',
            'photo_fo_power'  => 'nullable|image|max:5120',
            'photo_speedtest' => 'nullable|image|max:5120',
        ]);
        $fields = ['photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'];
        $update = [];
        foreach ($fields as $field) {
            if ($request->hasFile($field)) {
                if ($ticket->$field) Storage::disk('public')->delete($ticket->$field);
                $update[$field] = $this->storeUpload($request->file($field), 'tickets/installation');
            }
        }
        if ($update) $ticket->update($update);
        return back()->with('success', 'Foto berhasil diunggah.');
    }

    // ── Step 1: Aktivasi Layanan (provision OLT + MikroTik, set activated_at) ──

    public function installationActivateService(Request $request, Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        abort_unless(!$ticket->activated_at, 422, 'Layanan sudah diaktivasi.');
        abort_unless($ticket->prospect, 404);

        $r        = $this->reseller();
        $prospect = $ticket->prospect;

        $data = $request->validate([
            'pppoe_username'     => 'nullable|string|max:100',
            'pppoe_password'     => 'nullable|string|max:100',
            'ip_address'         => 'nullable|string|max:45',
            'netmask'            => 'nullable|string|max:45',
            'gateway'            => 'nullable|string|max:45',
            'dns'                => 'nullable|string|max:255',
            'use_pppoe_olt'      => 'nullable|in:0,1',
            'odp_id'             => ['nullable', Rule::exists('odps', 'id')->where('reseller_id', $r->id)],
            'mikrotik_device_id' => ['required', Rule::exists('mikrotik_devices', 'id')->where('reseller_id', $r->id)],
            'olt_device_id'      => ['nullable', Rule::exists('olt_devices', 'id')->where('reseller_id', $r->id)],
            'olt_port'           => 'nullable|string|max:50',
            'olt_ont_id'         => 'nullable|string|max:50',
            'onu_type'           => 'nullable|string|max:100',
            'onu_name'           => 'nullable|string|max:64',
            'modem_sn'           => 'nullable|string|max:100',
            'olt_profile'        => 'nullable|string|max:64',
            'gemport'            => 'nullable|integer|min:0',
            'tcont'              => 'nullable|integer|min:0',
            'service_port'       => 'nullable|integer|min:0',
            'vport'              => 'nullable|integer|min:0',
            'service'            => 'nullable|integer|min:0',
            'vlan'               => 'nullable|integer',
            'user_vlan'          => 'nullable|integer',
        ]);

        // Flag: apakah PPPoE di-dial dari sisi ONU (config di OLT)?
        // MikroTik selalu dipush apapun nilainya — checkbox hanya mengontrol konfigurasi PPPoE di OLT.
        $usePppoeOlt = ($data['use_pppoe_olt'] ?? '1') === '1';

        // Save technical data back to prospect
        $prospectUpdate = array_filter([
            'pppoe_username'     => $data['pppoe_username']     ?? null,
            'pppoe_password'     => $data['pppoe_password']     ?? null,
            'ip_address'         => $data['ip_address']         ?? null,
            'netmask'            => $data['netmask']            ?? null,
            'gateway'            => $data['gateway']            ?? null,
            'dns'                => $data['dns']                ?? null,
            'odp_id'             => $data['odp_id']             ?? null,
            'mikrotik_device_id' => $data['mikrotik_device_id'] ?? null,
            'olt_device_id'      => $data['olt_device_id']      ?? null,
            'olt_port'           => $data['olt_port']           ?? null,
            'olt_ont_id'         => $data['olt_ont_id']         ?? null,
            'modem_sn'           => $data['modem_sn']           ?? null,
            'vlan'               => isset($data['vlan'])        ? (int)$data['vlan']      : null,
            'user_vlan'          => isset($data['user_vlan'])   ? (int)$data['user_vlan'] : null,
        ], fn($v) => $v !== null);
        if ($prospectUpdate) $prospect->update($prospectUpdate);

        $ticket->update(['activated_at' => now(), 'status' => 'in_progress']);

        $messages = ['Layanan berhasil diaktivasi.'];
        $errors   = [];

        $onuType    = $data['onu_type'] ?? null;
        $onuName    = $data['onu_name'] ?? ($prospect->name ?? '');
        $gemport    = isset($data['gemport'])      ? (int)$data['gemport']      : null;
        $tcont      = isset($data['tcont'])        ? (int)$data['tcont']        : null;
        $servicePort= isset($data['service_port']) ? (int)$data['service_port'] : null;
        $vport      = isset($data['vport'])        ? (int)$data['vport']        : null;
        $vlan       = isset($data['vlan'])         ? (int)$data['vlan']         : null;
        $userVlan   = isset($data['user_vlan'])    ? (int)$data['user_vlan']    : null;
        $service    = isset($data['service'])      ? (int)$data['service']      : null;
        $oltProfile = $data['olt_profile'] ?? '';

        // ── Push ke MikroTik ────────────────────────────────────────────────
        $isStatic   = ($prospect->connection_type ?? '') === 'static';
        $mikrotikId = $data['mikrotik_device_id'] ?? $prospect->mikrotik_device_id;
        $pppoeUser  = $data['pppoe_username']     ?? $prospect->pppoe_username;
        $ipAddress  = $data['ip_address']         ?? $prospect->ip_address;

        if ($mikrotikId && ($isStatic ? !empty($ipAddress) : !empty($pppoeUser))) {
            $mkDevice = \App\Models\MikrotikDevice::find($mikrotikId);
            if ($mkDevice) {
                $mkSvc = new MikrotikService();
                if ($mkSvc->connect($mkDevice)) {
                    if ($isStatic) {
                        // Static IP → upsert Simple Queue dengan IP + limit + opsi burst/limit-at dari profile
                        $pkg       = $prospect->package;
                        $qd        = MikrotikService::buildQueueDataForPackage($pkg);
                        $maxLimit  = $qd['max_limit'];
                        $queueName = $prospect->suggested_customer_id ?: ('static-' . $prospect->id);
                        $ok = $mkSvc->upsertSimpleQueue(
                            $queueName,
                            $ipAddress,
                            $maxLimit,
                            ($prospect->name ?? '') . ' · ' . ($pkg?->name ?? ''),
                            $qd['opts']
                        );
                        $mkSvc->disconnect();
                        $ok ? $messages[] = "Simple Queue '{$queueName}' ditambahkan ke MikroTik ({$mkDevice->name}) — IP {$ipAddress}, limit {$maxLimit}."
                            : $errors[]   = "Gagal tambah Simple Queue ke MikroTik ({$mkDevice->name}).";
                    } else {
                        // Pastikan relasi paket ter-load supaya mikrotik_profile bisa dibaca
                        $prospect->loadMissing('package');
                        $pkg     = $prospect->package;
                        $profile = $pkg?->mikrotik_profile ?: null;

                        if (!$profile) {
                            $errors[] = "Paket '" . ($pkg?->name ?? '?') . "' belum punya Mikrotik Profile. Set field 'mikrotik_profile' di pengaturan paket — secret terbuat dengan profile 'default'.";
                            $profile  = 'default';
                            \Log::warning("[Reseller Activate] Paket #{$pkg?->id} '{$pkg?->name}' tanpa mikrotik_profile — fallback ke 'default'.");
                        }

                        $ok = $mkSvc->addPPPoEUser(
                            $pppoeUser,
                            $data['pppoe_password'] ?? $prospect->pppoe_password ?? '',
                            $profile, 'pppoe', $prospect->name ?? ''
                        );
                        $mkSvc->disconnect();
                        $ok ? $messages[] = "User PPPoE '{$pppoeUser}' ditambahkan ke MikroTik ({$mkDevice->name}) dengan profile '{$profile}'."
                            : $errors[]   = "Gagal tambah PPPoE user ke MikroTik ({$mkDevice->name}).";
                    }
                } else {
                    $errors[] = "Tidak bisa konek ke MikroTik ({$mkDevice->name}).";
                }
            }
        }

        // ── Push ke OLT ─────────────────────────────────────────────────────
        // Static IP skip OLT push (langsung via MikroTik queue)
        $oltId    = $data['olt_device_id'] ?? $prospect->olt_device_id;
        $oltPort  = $data['olt_port']      ?? $prospect->olt_port;
        $oltOntId = $data['olt_ont_id']    ?? $prospect->olt_ont_id;
        if (!$isStatic && $oltId && $oltPort && $oltOntId && $onuType) {
            $oltDevice = \App\Models\OltDevice::find($oltId);
            if ($oltDevice) {
                $telnetDev = $oltDevice->replicate(['id']);
                $telnetDev->id = $oltDevice->id;
                $telnetDev->connection_type = 'telnet';
                $oltSvc = new \App\Services\OltService();
                if ($oltSvc->connect($telnetDev)) {
                    // OLT: hanya isi PPPoE creds kalau reseller centang "Aktifkan WAN PPPoE di ONU".
                    // Saat tidak dicentang, ONU diregister tanpa konfigurasi PPPoE dial.
                    $oltPppoeUser = $usePppoeOlt ? ($data['pppoe_username'] ?? $prospect->pppoe_username ?? '') : '';
                    $oltPppoePass = $usePppoeOlt ? ($data['pppoe_password'] ?? $prospect->pppoe_password ?? '') : '';
                    $result = $oltSvc->registerOnt(
                        $oltPort, $oltOntId,
                        $data['modem_sn'] ?? $prospect->modem_sn ?? '',
                        $onuType, $onuName,
                        $gemport, $servicePort, $vport, $vlan, $userVlan, $tcont, $oltProfile, $service,
                        $oltPppoeUser, $oltPppoePass,
                    );
                    $oltSvc->disconnect();
                    $result['success']
                        ? $messages[] = "ONU berhasil didaftarkan ke OLT ({$oltDevice->name})."
                        : $errors[]   = "OLT: " . ($result['message'] ?? 'Gagal mendaftarkan ONU.');
                } else {
                    $errors[] = "Tidak bisa konek ke OLT ({$oltDevice->name}): " . $oltSvc->getLastError();
                }
            }
        }

        $back = back()->with('success', implode(' ', $messages));
        return $errors ? $back->with('warning', 'Perangkat: ' . implode(' | ', $errors)) : $back;
    }

    // ── Step 2: Aktifkan Pelanggan (create customer record + invoice) ────────

    public function installationConvertCustomer(Request $request, Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        abort_unless($ticket->activated_at, 422, 'Layanan belum diaktivasi. Lakukan Aktivasi Layanan terlebih dahulu.');
        abort_unless($ticket->prospect, 404);
        abort_if($ticket->prospect->status === 'activated', 422, 'Pelanggan sudah pernah diaktifkan.');

        $r        = $this->reseller();
        $prospect = $ticket->prospect;

        $data = $request->validate([
            'join_date' => 'required|date',
        ]);

        // Tanggal tagihan otomatis ambil dari setting global admin (default_billing_date)
        $globalBillingDate = (int) \App\Models\Setting::get('default_billing_date', 1);

        // Anti klik-ganda + idempoten — lihat penjelasan di TicketController::convertToCustomer.
        $lock = \Illuminate\Support\Facades\Cache::lock('ticket:convert-customer:' . $ticket->id, 60);
        if (!$lock->get()) {
            return back()->with('error', 'Aktivasi pelanggan ini sedang diproses. Tunggu sebentar, lalu muat ulang halaman.');
        }

        DB::beginTransaction();
        try {
            // Kunci baris prospek & cek ulang status di dalam transaksi.
            $prospect = \App\Models\ProspectCustomer::whereKey($prospect->id)->lockForUpdate()->firstOrFail();
            if ($prospect->status === 'activated') {
                DB::rollBack();
                $lock->release();
                return back()->with('error', 'Pelanggan sudah pernah diaktifkan.');
            }

            $customerId = $prospect->suggested_customer_id ?? \App\Models\Customer::generateId();
            // Pelanggan dgn ID ini sudah ada (percobaan sebelumnya terputus) → pakai yang ada.
            $existing = \App\Models\Customer::where('customer_id', $customerId)->first();
            if ($existing && ((int) $existing->reseller_id !== (int) $r->id || !$existing->matchesProspect($prospect))) {
                throw new \RuntimeException("ID pelanggan {$customerId} sudah dipakai pelanggan lain. Hubungi admin untuk mengubah ID usulan.");
            }
            $customer = $existing
                ?: \App\Models\Customer::create([
                'customer_id'        => $customerId,
                'reseller_id'        => $r->id,
                'name'               => $prospect->name,
                'email'              => $prospect->email,
                'whatsapp'           => $prospect->whatsapp,
                'id_card'            => $prospect->id_card,
                'address'            => $prospect->address,
                'zone_id'            => $prospect->zone_id,
                'regional_id'        => $prospect->regional_id,
                'package_id'         => $prospect->package_id,
                'addon_ids'          => $prospect->addon_ids,
                'billing_date'       => $globalBillingDate,
                'join_date'          => $data['join_date'],
                'latitude'           => $prospect->latitude,
                'longitude'          => $prospect->longitude,
                'maps_url'           => $prospect->maps_url,
                'notes'               => $prospect->notes,
                'status'             => 'active',
                'pppoe_username'     => $prospect->pppoe_username,
                'pppoe_password'     => $prospect->pppoe_password,
                'ip_address'         => $prospect->ip_address,
                'netmask'            => $prospect->netmask,
                'gateway'            => $prospect->gateway,
                'dns'                => $prospect->dns,
                'odp_id'             => $prospect->odp_id,
                'olt_device_id'      => $prospect->olt_device_id,
                'olt_port'           => $prospect->olt_port,
                'olt_ont_id'         => $prospect->olt_ont_id,
                'modem_sn'           => $prospect->modem_sn,
                'vlan'               => $prospect->vlan,
                'mikrotik_device_id' => $prospect->mikrotik_device_id,
                'tax_enabled'        => (bool) $prospect->tax_enabled,
                'invoice_due_days'   => $prospect->invoice_due_days,
                'created_by'         => Auth::id(),
            ]);

            // Invoice TIDAK dibuat saat aktivasi pelanggan reseller.
            // Invoice pertama akan ter-generate otomatis pada bulan berikutnya saat tanggal_tagihan
            // (default_billing_date) tercapai — via cron InvoiceService::generateMonthlyForActiveCustomers().

            $prospect->update(['status' => 'activated']);
            $ticket->update([
                'status'      => 'closed',
                'customer_id' => $customer->id,
                'closed_at'   => now(),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $lock->release();
            return back()->with('error', 'Gagal mengaktifkan pelanggan: ' . \App\Models\Customer::friendlyWriteError($e));
        }
        $lock->release();

        return redirect()->route('reseller.customers.show', $customer)
            ->with('success', "Pelanggan berhasil diaktifkan. Invoice pertama akan dibuat otomatis pada tanggal {$globalBillingDate} bulan berikutnya.");
    }

    public function installationOltPorts(Request $request)
    {
        $r           = $this->reseller();
        $oltDeviceId = $request->input('olt_device_id');
        if (!$oltDeviceId || !\App\Models\OltDevice::where('id', $oltDeviceId)->where('reseller_id', $r->id)->exists()) {
            return response()->json(['used_ports' => []]);
        }
        $usedPorts = \App\Models\Customer::where('reseller_id', $r->id)
            ->where('olt_device_id', $oltDeviceId)
            ->whereNotNull('olt_port')
            ->whereIn('service_status', ['aktif', 'off_sementara'])
            ->pluck('olt_port')
            ->unique()->sort()->values();
        return response()->json(['used_ports' => $usedPorts]);
    }

    public function installationOltPortOnts(Request $request)
    {
        $r           = $this->reseller();
        $oltDeviceId = $request->input('olt_device_id');
        $port        = $request->input('port');
        $oltDevice   = \App\Models\OltDevice::where('id', $oltDeviceId)->where('reseller_id', $r->id)->first();
        if (!$oltDevice || !$port) {
            return response()->json(['success' => false, 'message' => 'Parameter tidak valid.']);
        }
        try {
            $telnetDev = $oltDevice->replicate(['id']);
            $telnetDev->id = $oltDevice->id;
            $telnetDev->connection_type = 'telnet';
            $oltSvc = new \App\Services\OltService();
            if (!$oltSvc->connect($telnetDev)) {
                return response()->json(['success' => false, 'message' => 'Tidak bisa konek ke OLT: ' . $oltSvc->getLastError()]);
            }
            $onts = $oltSvc->getOntsByPort($port);
            $oltSvc->disconnect();
            return response()->json(['success' => true, 'onts' => $onts]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function installationOltUnconfig(Request $request)
    {
        $r           = $this->reseller();
        $oltDeviceId = $request->input('olt_device_id');
        $oltDevice   = \App\Models\OltDevice::where('id', $oltDeviceId)->where('reseller_id', $r->id)->first();
        if (!$oltDevice) {
            return response()->json(['success' => false, 'message' => 'Perangkat OLT tidak ditemukan.']);
        }
        $cacheKey     = 'olt_unconfig_' . $oltDevice->id;
        $forceRefresh = $request->boolean('refresh');
        if (!$forceRefresh) {
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if ($cached) {
                return response()->json(['success' => true, 'onts' => $cached['onts'], 'cached' => true, 'cached_at' => $cached['at']]);
            }
        }
        try {
            $telnetDev = $oltDevice->replicate(['id']);
            $telnetDev->id = $oltDevice->id;
            $telnetDev->connection_type = 'telnet';
            $oltSvc = new \App\Services\OltService();
            if (!$oltSvc->connect($telnetDev)) {
                return response()->json(['success' => false, 'message' => 'Gagal konek ke OLT: ' . $oltSvc->getLastError()]);
            }
            $result = $oltSvc->getUnconfigOntList();
            $oltSvc->disconnect();
            \Illuminate\Support\Facades\Cache::put($cacheKey, ['onts' => $result['onts'], 'raw' => $result['raw'], 'at' => now()->toDateTimeString()], 300);
            return response()->json(['success' => true, 'onts' => $result['onts'], 'cached' => false]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function installationAddProgress(Request $request, Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        $r = $this->reseller();
        $request->validate(['message' => 'required|string|max:1000']);
        if ($ticket->status === 'closed') {
            return back()->with('error', 'Tiket sudah ditutup — progress tidak bisa ditambah.');
        }
        // Jangan mundurkan status "resolved" (sudah diselesaikan teknisi) jadi in_progress.
        if ($ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
        }
        TicketProgress::create([
            'ticket_id'  => $ticket->id,
            'actor_type' => 'reseller',
            'actor_id'   => Auth::id(),
            'actor_name' => $r->name,
            'message'    => $request->message,
        ]);
        $this->notifyTeknisiOfResellerNote($ticket, $r, $request->message);
        return back()->with('success', 'Progress ditambahkan.');
    }

    /** Catatan progress dari reseller → kabari teknisi yang ditugaskan (in-app saja, tanpa WA). */
    private function notifyTeknisiOfResellerNote(Ticket $ticket, Reseller $r, string $message): void
    {
        try {
            $ids = $ticket->technicians()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
            if (!$ids) return;
            app(AppNotificationService::class)->notifyTechnicians(
                $ids,
                'progress_added',
                'Catatan Baru ' . $ticket->ticket_number,
                "{$r->name}: " . mb_strimwidth(trim($message), 0, 160, '…'),
                \App\Support\ResellerTeknisiNotifier::teknisiUrl($ticket)
            );
        } catch (\Throwable $e) {
            \Log::warning('Notif catatan reseller ke teknisi gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }
    }

    public function installationClose(Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        if ($msg = \App\Http\Controllers\TicketController::installationCloseBlockedReason($ticket)) {
            return back()->with('error', $msg);
        }
        $ticket->update(['status' => 'closed', 'closed_at' => now(), 'resolved_at' => $ticket->resolved_at ?? now()]);
        return back()->with('success', 'Tiket ditutup.');
    }

    // ── Monitoring (PPPoE active) ───────────────────────────────────────────

    public function monitoringPppoe(Request $request)
    {
        $r = $this->reseller();

        $devices = MikrotikDevice::where('reseller_id', $r->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'host', 'port', 'username', 'password']);

        $filterDeviceId = (int) $request->input('mikrotik_id');
        $iter = $filterDeviceId ? $devices->where('id', $filterDeviceId) : $devices;

        $sessions = [];
        $deviceErrors = [];

        foreach ($iter as $d) {
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($d)) {
                    $deviceErrors[] = $d->name . ' (gagal connect)';
                    continue;
                }
                foreach ($svc->getActiveSessions() as $s) {
                    $sessions[] = [
                        'mikrotik_id'   => $d->id,
                        'mikrotik_name' => $d->name,
                        'username'      => $s['name']       ?? '',
                        'ip'            => $s['address']    ?? '',
                        'mac'           => $s['caller-id']  ?? '',
                        'service'       => $s['service']    ?? '',
                        'uptime'        => $s['uptime']     ?? '',
                        'session_id'    => $s['session-id'] ?? '',
                        'encoding'      => $s['encoding']   ?? '',
                        'comment'       => $s['comment']    ?? '',
                    ];
                }
            } catch (\Throwable $e) {
                $deviceErrors[] = $d->name . ' (' . $e->getMessage() . ')';
            } finally {
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        // Match dengan customer reseller untuk tampilkan nama
        $usernames = collect($sessions)->pluck('username')->filter()->unique()->values()->all();
        $byUser = Customer::where('reseller_id', $r->id)
            ->whereIn('pppoe_username', $usernames)
            ->get(['id', 'customer_id', 'name', 'pppoe_username'])
            ->keyBy('pppoe_username');

        $sessions = array_map(function ($s) use ($byUser) {
            $c = $byUser->get($s['username']);
            $s['customer_id']   = $c?->customer_id;
            $s['customer_name'] = $c?->name;
            $s['online']        = !empty($s['ip']);
            return $s;
        }, $sessions);

        // Filter cari
        if ($q = trim((string) $request->input('q', ''))) {
            $needle = strtolower($q);
            $sessions = array_values(array_filter($sessions, fn ($s) =>
                str_contains(strtolower((string) ($s['username']      ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['ip']            ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['mac']           ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['customer_name'] ?? '')), $needle)
            ));
        }

        // Statistik dihitung dari hasil scan (setelah filter cari) sebelum filter "cocok"
        // supaya kartu ringkasan tetap menampilkan total keseluruhan.
        $matchedCount = collect($sessions)->whereNotNull('customer_id')->count();
        $stats = [
            'total_sessions' => count($sessions),
            'devices_total'  => $devices->count(),
            'devices_scanned'=> $iter->count(),
            'matched'        => $matchedCount,
            'unmatched'      => count($sessions) - $matchedCount,
        ];

        // Filter status kecocokan: matched = sudah cocok pelanggan, unmatched = belum cocok
        $matchFilter = (string) $request->input('match', '');
        if ($matchFilter === 'matched') {
            $sessions = array_values(array_filter($sessions, fn ($s) => !empty($s['customer_id'])));
        } elseif ($matchFilter === 'unmatched') {
            $sessions = array_values(array_filter($sessions, fn ($s) => empty($s['customer_id'])));
        }

        // Manual pagination — default 20
        $perPage = in_array((int) $request->input('per_page'), [20, 50, 100, 200]) ? (int) $request->input('per_page') : 20;
        $page    = max(1, (int) $request->input('page', 1));
        $total   = count($sessions);
        $items   = array_slice($sessions, ($page - 1) * $perPage, $perPage);

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $items, $total, $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('reseller_portal.monitoring-pppoe', [
            'r'           => $r,
            'devices'     => $devices,
            'sessions'    => $paginator,
            'stats'       => $stats,
            'deviceErrors'=> $deviceErrors,
        ]);
    }

    /**
     * Monitoring Invoice (read-only): daftar pelanggan AKTIF milik reseller ini yang
     * BELUM memiliki invoice di periode (bulan/tahun) terpilih.
     *
     * Deteksi "sudah ada invoice" konsisten dgn InvoiceService::bulkGenerate:
     * berdasarkan tumpang-tindih periode tagihan (period_start/period_end), bukan
     * invoice_date (yg bisa jatuh di bulan lain), dan status bukan cancelled.
     * Reseller tidak bisa generate sendiri — invoice dibuat admin/cron.
     */
    public function monitoringInvoice(Request $request)
    {
        $r = $this->reseller();

        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year',  now()->year);
        if ($month < 1 || $month > 12) $month = now()->month;
        if ($year  < 2020 || $year > now()->year + 1) $year = now()->year;

        $search = trim((string) $request->input('search', ''));

        $periodStart = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd   = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();

        $q = Customer::where('reseller_id', $r->id)
            ->where('status', 'active')
            ->whereDoesntHave('invoices', function ($w) use ($periodStart, $periodEnd) {
                $w->whereNotIn('status', ['cancelled'])
                  ->where('period_start', '<=', $periodEnd)
                  ->where('period_end', '>=', $periodStart);
            })
            ->with(['package:id,name,price', 'zone:id,name']);

        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name',         'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('whatsapp',    'like', "%{$search}%");
            });
        }

        $perPage = in_array((int) $request->input('per_page'), [10, 25, 50, 100], true)
            ? (int) $request->input('per_page') : 25;

        $customers = $q->orderBy('name')->paginate($perPage)->withQueryString();

        $stats = [
            'total'  => $customers->total(),
            'period' => $periodStart->locale('id')->isoFormat('MMMM YYYY'),
        ];

        $years = range(now()->year - 2, now()->year + 1);

        return view('reseller_portal.monitoring-invoice', [
            'r'         => $r,
            'customers' => $customers,
            'stats'     => $stats,
            'years'     => $years,
            'month'     => $month,
            'year'      => $year,
            'perPage'   => $perPage,
        ]);
    }

    public function installationBeritaAcaraPdf(Ticket $ticket)
    {
        $this->ownsInstallationTicket($ticket);
        $r = $this->reseller();
        $ticket->load(['prospect.package', 'prospect.zone', 'prospect.odp', 'prospect.oltDevice', 'prospect.mikrotikDevice', 'technicians', 'reseller']);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reseller_portal.berita-acara-pemasangan-pdf', compact('ticket', 'r'))
            ->setPaper('a4', 'portrait');

        $name = $ticket->prospect?->name ?: 'pelanggan';
        $safeName = \Illuminate\Support\Str::slug($name);
        $filename = 'Berita-Acara-Pemasangan-' . $ticket->ticket_number . '-' . $safeName . '.pdf';
        return $pdf->download($filename);
    }
}
