<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProspectCustomer;
use App\Services\DeveloperRoleContextService;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(private DeveloperRoleContextService $developerRoleContext)
    {
    }

    public function index()
    {
        $user = auth()->user();

        if ($this->developerRoleContext->hasRole($user, 'Teknisi')) {
            return $this->technicianDashboard($user);
        }

        return $this->buildIndexView('admin');
    }

    /**
     * Dashboard Kemitraan — sama persis dengan dashboard utama, tapi data
     * di-scope ke pelanggan reseller (customers.reseller_id NOT NULL).
     */
    public function kemitraanIndex()
    {
        $sr = safe_reseller_ids(); // null = no filter, array = scope reseller_ids
        return $this->buildIndexView('kemitraan', $sr);
    }

    /**
     * Broadcast pesan WA (template Qiscus 'isolir_broadcast') ke SEMUA pelanggan
     * yang sedang isolir sesuai scope. Dipicu dari tombol di popup card Isolir.
     */
    public function broadcastIsolir(\Illuminate\Http\Request $request)
    {
        @set_time_limit(0);

        $scope = $request->input('scope') === 'kemitraan' ? 'kemitraan' : 'admin';
        $sz = safe_zone_ids();
        $sr = $scope === 'kemitraan' ? safe_reseller_ids() : null;

        $q = Customer::query()->where('service_status', 'isolir');
        if ($scope === 'kemitraan') {
            $q->whereNotNull('reseller_id');
            if ($sr !== null) $q->whereIn('reseller_id', $sr);
        } else {
            $q->whereNull('reseller_id');
        }
        if ($sz !== null) $q->whereIn('zone_id', $sz);
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q); // MULTI CABANG

        $wa = app(\App\Services\WhatsappService::class);
        $sent = 0; $failed = 0; $skipped = 0;

        // Mode Aman (gateway tidak resmi): teks isolir masuk antrian, dikirim bertahap oleh wa:broadcast-run.
        // Pelanggan dengan gateway WA reseller / tanpa template lokal tetap dikirim langsung seperti biasa.
        $safeGw = \App\Models\NotificationChannel::gatewayFor('isolir_broadcast');
        $safe = $safeGw && \App\Support\Features\WaSafe\WaSafe::appliesTo($safeGw, false);
        $queue = [];

        $q->with(['package', 'zone'])->chunkById(100, function ($customers) use ($wa, $safe, $safeGw, &$queue, &$sent, &$failed, &$skipped) {
            foreach ($customers as $c) {
                if (empty($c->whatsapp_number)) { $skipped++; continue; }
                try {
                    if ($safe && ($text = $wa->isolirBroadcastQueueText($c, $safeGw)) !== null) {
                        $queue[] = ['customer_id' => $c->id, 'phone' => $c->whatsapp_number, 'name' => $c->name, 'message' => $text];
                        continue;
                    }
                    $wa->sendIsolirBroadcast($c) ? $sent++ : $failed++;
                } catch (\Throwable $e) {
                    $failed++;
                }
            }
        });

        if ($queue) {
            $b = \App\Support\Features\WaSafe\WaSafeBroadcast::queue('isolir', 'Broadcast Isolir', '', $queue, $safeGw, 'isolir_broadcast');
            $msg = \App\Support\Features\WaSafe\WaSafeBroadcast::queuedMessage($b);
            if ($sent || $failed) $msg .= " Dikirim langsung (gateway reseller / tanpa template): {$sent} terkirim" . ($failed ? ", {$failed} gagal" : '') . '.';
            if ($skipped) $msg .= " {$skipped} dilewati (tanpa nomor WA).";
            return back()->with('success', $msg)->with('wa_safe_link', route('whatsapp.safe.queue'));
        }

        if (($sent + $failed + $skipped) === 0) {
            return back()->with('info', 'Tidak ada pelanggan isolir untuk dikirimi pesan.');
        }
        $msg = "Broadcast isolir selesai: {$sent} terkirim";
        if ($failed)  $msg .= ", {$failed} gagal";
        if ($skipped) $msg .= ", {$skipped} dilewati (tanpa nomor WA)";
        $msg .= '.';
        return back()->with($sent > 0 ? 'success' : 'error', $msg);
    }

    /**
     * Build data dashboard. $scope = 'admin' (whereNull reseller_id) atau
     * 'kemitraan' (whereNotNull reseller_id). View blade sama untuk keduanya.
     */
    private function buildIndexView(string $scope, ?array $sr = null)
    {
        $kemitraanMode = $scope === 'kemitraan';

        // Factory closures: filter customer sesuai scope.
        $sz  = safe_zone_ids(); // null = no filter, array = safe mode filter
        $bids = \App\Support\Features\Branch\BranchAccess::effectiveIds(); // MULTI CABANG: null = semua cabang
        $custFilter = function ($q) use ($kemitraanMode, $sz, $sr, $bids) {
            if ($kemitraanMode) {
                $q->whereNotNull('reseller_id');
                if ($sr !== null) $q->whereIn('reseller_id', $sr);
            } else {
                $q->whereNull('reseller_id');
            }
            if ($sz !== null) $q->whereIn('zone_id', $sz);
            if ($bids !== null) $q->whereIn('customers.branch_id', $bids); // MULTI CABANG
        };
        // Invoice manual (pemasangan/aktivasi/lainnya) punya halaman sendiri &
        // tak masuk tagihan bulanan → dikeluarkan dari metrik dashboard agar
        // angka "Invoice Lunas/Belum Lunas" cocok dgn halaman Invoice Bulanan.
        $inv  = fn() => Invoice::where('is_manual', false)->whereHas('customer', $custFilter);
        $pay  = fn() => Payment::whereHas('customer', $custFilter);
        $cust = function () use ($custFilter) {
            $q = Customer::query();
            $custFilter($q);
            return $q;
        };

        $stats = [
            'total_customers'     => $cust()->count(),
            'active_customers'    => $cust()->where('status', 'active')->count(),
            'off_sementara'       => $cust()->where('status', 'off_sementara')->count(),
            'disconnected'        => $cust()->where('status', 'inactive')->count(),
            'free_customers'      => $cust()->whereHas('package', fn ($q) => $q->where('price', 0))->count(),
            'suspended'           => $cust()->where('service_status', 'isolir')->count(),
            'new_customers_month' => $cust()->whereMonth('join_date', now()->month)
                ->whereYear('join_date', now()->year)
                ->count(),
            'off_customers_month' => $cust()->whereIn('status', ['inactive', 'off_sementara'])
                ->whereMonth('updated_at', now()->month)
                ->whereYear('updated_at', now()->year)
                ->count(),
            'invoices_unpaid'     => $inv()->whereIn('status', ['unpaid', 'overdue'])
                ->whereMonth('period_start', now()->month)
                ->whereYear('period_start', now()->year)
                ->count(),
            'invoices_overdue'    => $inv()->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->where('due_date', '<', today())
                ->whereNull('pending_due_date')
                ->whereMonth('period_start', now()->month)
                ->whereYear('period_start', now()->year)
                ->count(),
            'invoices_pending'    => $inv()->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->whereNotNull('pending_due_date')
                ->where('pending_due_date', '>=', today())
                ->whereMonth('period_start', now()->month)
                ->whereYear('period_start', now()->year)
                ->count(),
            'invoices_temp_off'   => $inv()->where('status', 'temporarily_off')
                ->whereMonth('period_start', now()->month)
                ->whereYear('period_start', now()->year)
                ->count(),
            'invoices_paid_month' => $inv()->where('status', 'paid')
                ->whereMonth('paid_at', now()->month)
                ->whereYear('paid_at', now()->year)
                ->count(),
            'revenue_month'       => $pay()->whereMonth('paid_at', now()->month)
                ->whereYear('paid_at', now()->year)
                ->sum('amount'),
            'revenue_total'       => $pay()->sum('amount'),
            'outstanding'         => $inv()->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->whereMonth('period_start', now()->month)
                ->whereYear('period_start', now()->year)
                ->selectRaw('SUM(total_amount - paid_amount) as total')
                ->value('total') ?? 0,
            'invoice_total'        => $inv()->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->count(),
            'invoice_paid_total'   => $inv()->where('status', 'paid')->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->count(),
            'invoice_unpaid_total' => $inv()->whereIn('status', ['unpaid', 'overdue', 'partial'])->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->count(),
            'invoice_total_amount' => $inv()->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->sum('total_amount'),
            'invoice_paid_amount'  => $inv()->where('status', 'paid')->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->sum('total_amount'),
            'invoice_unpaid_amount'=> $inv()->whereIn('status', ['unpaid', 'overdue', 'partial'])->whereMonth('period_start', now()->month)->whereYear('period_start', now()->year)->selectRaw('SUM(total_amount - paid_amount) as total')->value('total') ?? 0,
        ];

        // Dashboard kemitraan: total pemasukan mitra hanya untuk Developer. Nominal tidak dikirim
        // ke browser untuk role lain (jumlah invoice/pelanggan & piutang tetap tampil).
        $hideMitraRevenue = $kemitraanMode && !can_see_mitra_revenue();
        if ($hideMitraRevenue) {
            foreach (['revenue_month', 'revenue_total', 'invoice_total_amount', 'invoice_paid_amount'] as $k) {
                $stats[$k] = null;
            }
        }

        // Pendapatan 12 bulan per metode pembayaran — 1 query
        $revenueStart = now()->subMonths(11)->startOfMonth();
        $rawRevenue   = $hideMitraRevenue ? collect() : $pay()->selectRaw(
                'YEAR(paid_at) as yr, MONTH(paid_at) as mo, method, SUM(amount) as total'
            )
            ->whereDate('paid_at', '>=', $revenueStart)
            ->groupBy('yr', 'mo', 'method')
            ->get();

        // Index: "YYYY-MM" => [ method => total ]
        $revenueByMonth = [];
        foreach ($rawRevenue as $row) {
            $key = $row->yr . '-' . str_pad($row->mo, 2, '0', STR_PAD_LEFT);
            $revenueByMonth[$key][$row->method ?? 'cash'] = (float) $row->total;
        }

        $monthlyRevenue = [];
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $key  = $date->format('Y') . '-' . str_pad($date->month, 2, '0', STR_PAD_LEFT);
            if ($hideMitraRevenue) continue;
            $monthlyRevenue[] = [
                'label'    => $date->locale('id')->isoFormat('MMM YY'),
                'cash'     => $revenueByMonth[$key]['cash']     ?? 0,
                'transfer' => $revenueByMonth[$key]['transfer'] ?? 0,
                'doku'     => $revenueByMonth[$key]['doku']     ?? 0,
            ];
        }

        // Pertumbuhan pelanggan 12 bulan terakhir
        $growthMonths = collect(range(11, 0))->map(fn($i) => now()->subMonths($i));
        $windowStart  = $growthMonths->first()->copy()->startOfMonth();
        $windowEnd    = now()->endOfMonth();

        $mkKey = fn($yr, $mo) => $yr . '-' . str_pad($mo, 2, '0', STR_PAD_LEFT);

        // Aktif baru per bulan (join_date) — hanya admin
        $activeNew = $cust()->selectRaw('YEAR(join_date) as yr, MONTH(join_date) as mo, COUNT(*) as cnt')
            ->where('status', 'active')
            ->whereDate('join_date', '>=', $windowStart)
            ->groupBy('yr', 'mo')->get()
            ->keyBy(fn($r) => $mkKey($r->yr, $r->mo));

        $baseCumulative = $cust()->where('status', 'active')
            ->whereDate('join_date', '<', $windowStart)->count();

        // Off permanen (inactive) per bulan (updated_at)
        $inactivePerMonth = $cust()->selectRaw('YEAR(updated_at) as yr, MONTH(updated_at) as mo, COUNT(*) as cnt')
            ->where('status', 'inactive')
            ->whereBetween('updated_at', [$windowStart, $windowEnd])
            ->groupBy('yr', 'mo')->get()
            ->keyBy(fn($r) => $mkKey($r->yr, $r->mo));

        // Off sementara per bulan (updated_at)
        $tempOffPerMonth = $cust()->selectRaw('YEAR(updated_at) as yr, MONTH(updated_at) as mo, COUNT(*) as cnt')
            ->where('status', 'off_sementara')
            ->whereBetween('updated_at', [$windowStart, $windowEnd])
            ->groupBy('yr', 'mo')->get()
            ->keyBy(fn($r) => $mkKey($r->yr, $r->mo));

        $customerGrowth = [];
        $cumulative = $baseCumulative;
        foreach ($growthMonths as $date) {
            $key = $mkKey($date->year, $date->month);
            $new = $activeNew->get($key)?->cnt ?? 0;
            $cumulative += $new;
            $customerGrowth[] = [
                'label'       => $date->locale('id')->isoFormat('MMM YY'),
                'new'         => (int) $new,
                'cumulative'  => $cumulative,
                'inactive'    => (int) ($inactivePerMonth->get($key)?->cnt ?? 0),
                'temp_off'    => (int) ($tempOffPerMonth->get($key)?->cnt ?? 0),
            ];
        }

        $customerByStatus = $cust()->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        // Rincian isolir PER BULAN (Opsi B): bulan isolir diturunkan dari tagihan
        // bulanan belum lunas TERTUA milik pelanggan (period_start). Contoh: pelanggan
        // belum bayar tagihan Agustus → dihitung "Isolir Agustus". Invoice manual
        // (pemasangan/lainnya) dikecualikan agar konsisten dgn metrik bulanan lain.
        $isolirPeriodRows = Invoice::where('is_manual', false)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->whereHas('customer', function ($q) use ($custFilter) {
                $custFilter($q);
                $q->where('service_status', 'isolir');
            })
            ->selectRaw('customer_id, MIN(period_start) as isolir_period')
            ->groupBy('customer_id')
            ->get();

        // Peta customer_id => "Y-m" (bulan tagihan tertua yg belum dibayar)
        $isolirMonthByCustomer = [];
        $suspendedByMonth      = [];
        foreach ($isolirPeriodRows as $row) {
            if (!$row->isolir_period) continue;
            $key = \Carbon\Carbon::parse($row->isolir_period)->format('Y-m');
            $isolirMonthByCustomer[$row->customer_id] = $key;
            $suspendedByMonth[$key] = ($suspendedByMonth[$key] ?? 0) + 1;
        }
        krsort($suspendedByMonth); // bulan terbaru dulu

        $suspendedMonths = [];
        foreach ($suspendedByMonth as $key => $count) {
            $suspendedMonths[] = [
                'key'   => $key,
                'label' => \Carbon\Carbon::createFromFormat('Y-m', $key)->locale('id')->isoFormat('MMMM YYYY'),
                'count' => $count,
            ];
        }
        // Pelanggan isolir tanpa tagihan bulanan belum lunas (mis. isolir manual /
        // tagihan sudah dibatalkan) — tidak masuk bucket bulan mana pun.
        $suspendedNoInvoice = max(0, (int) $stats['suspended'] - array_sum($suspendedByMonth));

        // Angka kartu = HANYA isolir bulan ini (bulan tagihan berjalan).
        $currentMonthKey = now()->format('Y-m');
        $stats['suspended_current_month'] = $suspendedByMonth[$currentMonthKey] ?? 0;

        // Filter bulan untuk modal detail — default bulan ini. Nilai khusus:
        // 'all' = semua bulan, 'none' = tanpa tagihan bulanan.
        $selectedMonth   = (string) request('isolir_month', $currentMonthKey);
        $openIsolirModal = request()->has('isolir_month');

        // List pelanggan untuk modal detail — hanya admin, difilter sesuai bulan terpilih.
        $listQuery = $cust()->with(['zone', 'package'])->where('service_status', 'isolir');
        if ($selectedMonth === 'all') {
            // tanpa filter tambahan
        } elseif ($selectedMonth === 'none') {
            $withInvoiceIds = array_keys($isolirMonthByCustomer);
            $listQuery->whereNotIn('id', $withInvoiceIds ?: [0]);
        } else {
            $idsForMonth = array_keys($isolirMonthByCustomer, $selectedMonth);
            $listQuery->whereIn('id', $idsForMonth ?: [0]);
        }
        $suspendedList = $listQuery->orderBy('updated_at', 'desc')->limit(50)->get();

        $newCustomersList = $cust()->with(['zone', 'package'])
            ->whereMonth('join_date', now()->month)
            ->whereYear('join_date', now()->year)
            ->orderBy('join_date', 'desc')
            ->limit(50)->get();

        $offCustomersList = $cust()->with(['zone', 'package'])
            ->whereIn('status', ['inactive', 'off_sementara'])
            ->whereMonth('updated_at', now()->month)
            ->whereYear('updated_at', now()->year)
            ->orderBy('updated_at', 'desc')
            ->limit(50)->get();

        return view('dashboard.index', compact(
            'stats',
            'monthlyRevenue',
            'customerByStatus',
            'customerGrowth',
            'suspendedList',
            'suspendedMonths',
            'suspendedNoInvoice',
            'selectedMonth',
            'openIsolirModal',
            'newCustomersList',
            'offCustomersList',
            'kemitraanMode',
            'hideMitraRevenue'
        ));
    }

    private function technicianDashboard($user)
    {
        $byTech = fn($q) => $q->whereHas('technicians', fn($t) => $t->where('users.id', $user->id));

        // Tiket gangguan aktif (milik teknisi ini)
        $myComplaintTickets = Ticket::with(['customer.package', 'complaintType', 'technicians'])
            ->where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereHas('technicians', fn($t) => $t->where('users.id', $user->id))
            ->whereNull('closed_at')
            ->whereIn('status', ['open', 'in_progress', 'resolved'])
            ->latest()
            ->get();

        // Tiket pemasangan aktif (milik teknisi ini)
        $myInstallTickets = Ticket::with(['prospect.package', 'prospect.zone', 'technicians'])
            ->where('type', 'pemasangan')
            ->whereHas('technicians', fn($t) => $t->where('users.id', $user->id))
            ->whereNull('closed_at')
            ->latest()
            ->get();

        // Tiket gangguan selesai bulan ini
        $myComplaintDone = Ticket::with(['customer', 'complaintType'])
            ->where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereHas('technicians', fn($t) => $t->where('users.id', $user->id))
            ->whereNotNull('closed_at')
            ->whereMonth('closed_at', now()->month)
            ->whereYear('closed_at', now()->year)
            ->latest('closed_at')
            ->get();

        // Tiket pemasangan selesai bulan ini
        $myInstallDone = Ticket::with(['prospect.package', 'prospect.zone'])
            ->where('type', 'pemasangan')
            ->whereHas('technicians', fn($t) => $t->where('users.id', $user->id))
            ->whereNotNull('closed_at')
            ->whereMonth('closed_at', now()->month)
            ->whereYear('closed_at', now()->year)
            ->latest('closed_at')
            ->get();

        $stats = [
            'complaint_active'  => $myComplaintTickets->count(),
            'install_active'    => $myInstallTickets->count(),
            'complaint_done'    => Ticket::where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
                                    ->whereHas('technicians', fn($t) => $t->where('users.id', $user->id))
                                    ->whereNotNull('closed_at')
                                    ->whereMonth('closed_at', now()->month)
                                    ->whereYear('closed_at', now()->year)
                                    ->count(),
            'install_done'      => Ticket::where('type', 'pemasangan')
                                    ->whereHas('technicians', fn($t) => $t->where('users.id', $user->id))
                                    ->whereNotNull('closed_at')
                                    ->whereMonth('closed_at', now()->month)
                                    ->whereYear('closed_at', now()->year)
                                    ->count(),
        ];

        return view('dashboard.technician', compact(
            'myComplaintTickets',
            'myInstallTickets',
            'myComplaintDone',
            'myInstallDone',
            'stats'
        ));
    }
}
