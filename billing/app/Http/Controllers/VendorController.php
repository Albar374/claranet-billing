<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Vendor;
use App\Models\VendorWithdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendorController extends Controller
{
    use CompressesImageUpload;

    // ── Pencairan Vendor (admin) ─────────────────────────────────────────────

    /** Daftar pengajuan pencairan vendor (semua vendor). Vendor kanonik di mysql. */
    public function withdrawals(Request $request)
    {
        $q = VendorWithdrawal::with('approver')->latest();
        if ($status = $request->input('status')) $q->where('status', $status);
        if ($vid = $request->input('vendor_id')) $q->where('vendor_id', $vid);

        $withdrawals = $q->paginate(20)->withQueryString();

        // Attach vendor dari mysql (kanonik) — hindari mismatch koneksi saat di Perusahaan B.
        $vids = collect($withdrawals->items())->pluck('vendor_id')->unique()->all();
        $vmap = Vendor::on('mysql')->whereIn('id', $vids)->get()->keyBy('id');
        foreach ($withdrawals->items() as $w) { $w->setRelation('vendor', $vmap->get($w->vendor_id)); }

        $vendors = Vendor::on('mysql')->orderBy('name')->get(['id', 'name']);
        $summary = [
            'pending'    => VendorWithdrawal::where('status', 'pending')->sum('amount'),
            'processing' => VendorWithdrawal::where('status', 'processing')->sum('amount'),
            'completed'  => VendorWithdrawal::where('status', 'completed')->sum('amount'),
        ];
        return view('vendor.withdrawals', compact('withdrawals', 'vendors', 'summary'));
    }

    /** Ubah status pencairan (proses / selesai / tolak). */
    public function withdrawalUpdate(Request $request, VendorWithdrawal $withdrawal)
    {
        $data = $request->validate([
            'status'      => 'required|in:processing,completed,rejected',
            'notes'       => 'nullable|string|max:500',
            'proof_image' => 'nullable|image|max:5120',
        ]);

        // Guard alur: pending→processing/rejected; processing→completed/rejected.
        $allowed = [
            'pending'    => ['processing', 'rejected'],
            'processing' => ['completed', 'rejected'],
        ];
        if (!in_array($data['status'], $allowed[$withdrawal->status] ?? [], true)) {
            return back()->with('error', 'Transisi status pencairan tidak valid.');
        }

        $update = [
            'status'      => $data['status'],
            'notes'       => $data['notes'] ?? $withdrawal->notes,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ];
        // Bukti transfer (opsional) saat menyelesaikan pencairan.
        if ($request->hasFile('proof_image')) {
            try { $update['proof_image'] = $this->storeUpload($request->file('proof_image'), 'vendor-withdrawals', 'public'); }
            catch (\Throwable) {}
        }
        $withdrawal->update($update);

        // Notif ke user vendor (kanonik mysql).
        try {
            $vendor = Vendor::on('mysql')->find($withdrawal->vendor_id);
            if ($vendor && $vendor->user_id) {
                app(\App\Services\AppNotificationService::class)->notifyVendorWithdrawalStatus(
                    (int) $vendor->user_id,
                    $withdrawal->statusLabel(),
                    (int) $withdrawal->amount,
                    route('teknisi.vendor.finance')
                );
            }
        } catch (\Throwable) {}

        $label = ['processing' => 'diproses', 'completed' => 'diselesaikan', 'rejected' => 'ditolak'][$data['status']];
        return back()->with('success', "Pencairan {$label}.");
    }

    /** Daftar Vendor: tabel vendor + total pelanggan. */
    public function index(Request $request)
    {
        $q = Vendor::withCount('customers');
        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('owner_name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if (($status = $request->input('status')) !== null && $status !== '') {
            $q->where('is_active', $status === 'active' ? 1 : 0);
        }
        $perPage = in_array((int) $request->input('per_page'), [10, 15, 25, 50, 100]) ? (int) $request->input('per_page') : 15;
        $vendors = $q->orderBy('name')->paginate($perPage)->withQueryString();

        return view('vendor.index', compact('vendors', 'search', 'perPage'));
    }

    public function create()
    {
        return view('vendor.form', ['vendor' => null]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $vendor = Vendor::create($data);

        return redirect()->route('vendor.index')
            ->with('success', "Vendor {$vendor->name} berhasil ditambahkan.");
    }

    public function edit(Vendor $vendor)
    {
        return view('vendor.form', compact('vendor'));
    }

    public function update(Request $request, Vendor $vendor)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $vendor->update($data);

        return redirect()->route('vendor.index')
            ->with('success', "Vendor {$vendor->name} berhasil diperbarui.");
    }

    public function destroy(Vendor $vendor)
    {
        // Lepas pelanggan dari vendor sebelum hapus (vendor_id jadi null).
        Customer::where('vendor_id', $vendor->id)->update(['vendor_id' => null]);
        $name = $vendor->name;
        $vendor->delete();

        return redirect()->route('vendor.index')
            ->with('success', "Vendor {$name} berhasil dihapus.");
    }

    /** Detail vendor: pelanggan terikat + bagi hasil dari invoice terbayar pada periode. */
    public function show(Request $request, Vendor $vendor)
    {
        [$month, $start, $end] = $this->resolveMonth($request);

        $vendor->loadCount('customers');
        $customers = $vendor->customers()
            ->with(['package', 'zone'])
            ->orderBy('name')
            ->get();

        // Pendapatan dari invoice yang TERBAYAR (paid_at dalam periode) per pelanggan.
        $paidByCustomer = Invoice::where('status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->whereIn('customer_id', $customers->pluck('id'))
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total_amount) as paid_total')
            ->pluck('paid_total', 'customer_id');

        $totalPaid   = (float) $paidByCustomer->sum();
        $profitShare = round($totalPaid * (float) $vendor->profit_share_percent / 100, 2);

        // Daftar zona (untuk fitur "masukkan semua pelanggan zona ke vendor") + jumlah pelanggannya.
        $zones = \App\Models\Zone::withCount('customers')->orderBy('name')->get(['id', 'name']);

        return view('vendor.show', compact('vendor', 'customers', 'totalPaid', 'profitShare', 'paidByCustomer', 'month', 'zones'));
    }

    /**
     * Masukkan SEMUA pelanggan di sebuah zona ke vendor ini (vendor_id → vendor->id).
     * Pelanggan yang sudah terikat vendor lain akan dipindahkan ke vendor ini.
     */
    public function attachZone(Request $request, Vendor $vendor)
    {
        $data = $request->validate([
            'zone_id' => 'required|exists:zones,id',
        ]);

        $zone  = \App\Models\Zone::find($data['zone_id']);
        $count = Customer::where('zone_id', $data['zone_id'])->update(['vendor_id' => $vendor->id]);

        $zoneName = $zone?->name ?? 'terpilih';
        if ($count === 0) {
            return back()->with('error', "Tidak ada pelanggan (baru) di zona \"{$zoneName}\" untuk dimasukkan ke vendor {$vendor->name}.");
        }

        return back()->with('success', "{$count} pelanggan di zona \"{$zoneName}\" dimasukkan ke vendor {$vendor->name}.");
    }

    /** Parse param ?month=Y-m → [labelBulan, awalBulan, akhirBulan]. */
    private function resolveMonth(Request $request): array
    {
        $month = $request->input('month', now()->format('Y-m'));
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $start = now()->startOfMonth();
        }
        return [$month, $start, (clone $start)->endOfMonth()];
    }

    /** Submenu Pelanggan: semua pelanggan yang sudah dimasukkan ke suatu vendor. */
    public function customers(Request $request)
    {
        $q = Customer::with(['vendor', 'package', 'zone'])
            ->whereNotNull('vendor_id')
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%");
            });
        }
        if ($vid = $request->input('vendor_id')) $q->where('vendor_id', $vid);

        $perPage   = in_array((int) $request->input('per_page'), [10, 15, 25, 50]) ? (int) $request->input('per_page') : 15;
        $customers = $q->paginate($perPage)->withQueryString();
        $vendors   = Vendor::orderBy('name')->get(['id', 'name']);

        return view('vendor.customers', compact('customers', 'vendors', 'search', 'perPage'));
    }

    /** Lepas massal pelanggan terpilih dari vendor (vendor_id → null). Data pelanggan tetap utuh. */
    public function bulkRemoveCustomers(Request $request)
    {
        $ids = (array) $request->input('ids', []);
        $count = Customer::whereIn('id', $ids)->whereNotNull('vendor_id')->update(['vendor_id' => null]);
        return back()->with('success', "$count pelanggan dilepas dari vendor.");
    }

    /** Detail pelanggan vendor: data pribadi, teknis, dan invoice. */
    public function customerShow(Customer $customer)
    {
        $customer->load(['vendor', 'package', 'zone', 'reseller', 'oltDevice', 'odp', 'mikrotikDevice']);
        $invoices = $customer->invoices()->latest('invoice_date')->limit(24)->get();

        $invoiceStats = [
            'total'        => $customer->invoices()->count(),
            'paid'         => $customer->invoices()->where('status', 'paid')->count(),
            'unpaid'       => $customer->invoices()->whereIn('status', ['unpaid', 'overdue', 'partial'])->count(),
            'unpaid_total' => (float) $customer->invoices()->whereIn('status', ['unpaid', 'overdue', 'partial'])
                                ->sum(DB::raw('total_amount - paid_amount')),
        ];

        return view('vendor.customer-show', compact('customer', 'invoices', 'invoiceStats'));
    }

    /** Laporan Bagi Hasil: per vendor, dari invoice terbayar pada periode. */
    public function commissionReport(Request $request)
    {
        [$month, $start, $end] = $this->resolveMonth($request);

        $vendors = Vendor::withCount('customers')->orderBy('name')->get();

        // Pendapatan & jumlah invoice terbayar per vendor (1 query, join customers).
        $paid = Invoice::where('invoices.status', 'paid')
            ->whereBetween('invoices.paid_at', [$start, $end])
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->whereNotNull('customers.vendor_id')
            ->groupBy('customers.vendor_id')
            ->selectRaw('customers.vendor_id as vendor_id, SUM(invoices.total_amount) as paid_total, COUNT(*) as paid_count')
            ->get()
            ->keyBy('vendor_id');

        $rows = $vendors->map(function (Vendor $v) use ($paid) {
            $paidTotal   = (float) ($paid[$v->id]->paid_total ?? 0);
            $profitShare = round($paidTotal * (float) $v->profit_share_percent / 100, 2);
            return [
                'vendor'         => $v,
                'customer_count' => $v->customers_count,
                'paid_count'     => (int) ($paid[$v->id]->paid_count ?? 0),
                'paid_total'     => $paidTotal,
                'percent'        => (float) $v->profit_share_percent,
                'profit_share'   => $profitShare,
            ];
        });

        $summary = [
            'vendor_count'   => $rows->count(),
            'customer_count' => $rows->sum('customer_count'),
            'paid_count'     => $rows->sum('paid_count'),
            'paid_total'     => $rows->sum('paid_total'),
            'profit_share'   => $rows->sum('profit_share'),
        ];

        return view('vendor.report-commission', compact('rows', 'summary', 'month'));
    }

    /**
     * Laporan Pencairan Dana Vendor: menjabarkan SEMUA pencairan dana ke vendor
     * (per status) pada periode terpilih + dana yang BELUM dicairkan (saldo
     * tersedia per vendor, all-time). Filter periode: mode = all|date|month|year.
     */
    public function withdrawalReport(Request $request)
    {
        $bulanID = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $mode = in_array($request->input('mode'), ['all', 'date', 'month', 'year'], true)
            ? $request->input('mode') : 'month';

        $q = VendorWithdrawal::query();
        $filters = ['mode' => $mode];
        $periodLabel = 'Semua Waktu';

        if ($mode === 'date') {
            $from = $request->input('date_from') ?: now()->toDateString();
            $to   = $request->input('date_to') ?: $from;
            try {
                $start = \Carbon\Carbon::parse($from)->startOfDay();
                $end   = \Carbon\Carbon::parse($to)->endOfDay();
            } catch (\Throwable) {
                $start = now()->startOfDay();
                $end   = now()->endOfDay();
            }
            if ($end->lt($start)) { [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()]; }
            $q->whereBetween('created_at', [$start, $end]);
            $filters['date_from'] = $start->toDateString();
            $filters['date_to']   = $end->toDateString();
            $periodLabel = $start->isSameDay($end)
                ? $start->format('d/m/Y')
                : $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y');
        } elseif ($mode === 'month') {
            $month = $request->input('month', now()->format('Y-m'));
            try { $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth(); }
            catch (\Throwable) { $month = now()->format('Y-m'); $start = now()->startOfMonth(); }
            $end = (clone $start)->endOfMonth();
            $q->whereBetween('created_at', [$start, $end]);
            $filters['month'] = $month;
            $periodLabel = ($bulanID[(int) $start->format('n')] ?? '') . ' ' . $start->format('Y');
        } elseif ($mode === 'year') {
            $year = (int) ($request->input('year') ?: now()->year);
            if ($year < 2000 || $year > 2100) $year = now()->year;
            $start = \Carbon\Carbon::create($year, 1, 1)->startOfYear();
            $end   = (clone $start)->endOfYear();
            $q->whereBetween('created_at', [$start, $end]);
            $filters['year'] = $year;
            $periodLabel = 'Tahun ' . $year;
        }

        if (($status = $request->input('status')) && in_array($status, ['pending', 'processing', 'completed', 'rejected'], true)) {
            $q->where('status', $status);
            $filters['status'] = $status;
        }
        if ($vid = $request->input('vendor_id')) {
            $q->where('vendor_id', $vid);
            $filters['vendor_id'] = $vid;
        }

        // Ringkasan pencairan pada periode (per status) — dihitung sebelum paginasi.
        $agg = (clone $q)->selectRaw('status, SUM(amount) as total, COUNT(*) as cnt')
            ->groupBy('status')->get()->keyBy('status');
        $disb = [];
        foreach (['pending', 'processing', 'completed', 'rejected'] as $st) {
            $disb[$st] = ['total' => (float) ($agg[$st]->total ?? 0), 'cnt' => (int) ($agg[$st]->cnt ?? 0)];
        }
        $disb['all'] = [
            'total' => array_sum(array_column($disb, 'total')),
            'cnt'   => array_sum(array_column($disb, 'cnt')),
        ];

        // Rincian pencairan (paginasi) + attach vendor kanonik mysql.
        $withdrawals = (clone $q)->latest()->paginate(25)->withQueryString();
        $vids = collect($withdrawals->items())->pluck('vendor_id')->unique()->all();
        $vmap = Vendor::on('mysql')->whereIn('id', $vids)->get()->keyBy('id');
        foreach ($withdrawals->items() as $w) { $w->setRelation('vendor', $vmap->get($w->vendor_id)); }

        // Dana yang BELUM dicairkan (saldo tersedia) per vendor — all-time (bukan periode).
        $vendorOptions = Vendor::on('mysql')->orderBy('name')->get();
        $balanceRows = $vendorOptions->map(function (Vendor $v) {
            $profit    = $v->profitShareTotal();
            $withdrawn = $v->withdrawnTotal();
            return [
                'vendor'    => $v,
                'profit'    => $profit,
                'withdrawn' => $withdrawn,
                'available' => max(0, round($profit - $withdrawn, 2)),
                'over'      => max(0, round($withdrawn - $profit, 2)),
            ];
        });
        $balanceSummary = [
            'profit'    => $balanceRows->sum('profit'),
            'withdrawn' => $balanceRows->sum('withdrawn'),
            'available' => $balanceRows->sum('available'),
        ];

        return view('vendor.report-withdrawals', compact(
            'withdrawals', 'disb', 'balanceRows', 'balanceSummary',
            'vendorOptions', 'mode', 'filters', 'periodLabel'
        ));
    }

    /**
     * Data rincian bagi hasil per PELANGGAN untuk satu vendor pada periode:
     * hanya pelanggan yang punya invoice TERBAYAR (paid_at dalam periode), dengan
     * total terbayar & nilai bagi hasil (= total × persen vendor). Dipakai bersama
     * halaman detail + export Excel/PDF.
     *
     * @return array{0:\Illuminate\Support\Collection,1:array}
     */
    private function commissionDetailData(Vendor $vendor, \Carbon\Carbon $start, \Carbon\Carbon $end): array
    {
        $percent = (float) $vendor->profit_share_percent;

        $paidByCustomer = Invoice::where('status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->whereHas('customer', fn ($c) => $c->where('vendor_id', $vendor->id))
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total_amount) as paid_total, COUNT(*) as paid_count')
            ->get()->keyBy('customer_id');

        $customers = Customer::with(['package', 'zone'])
            ->whereIn('id', $paidByCustomer->keys())
            ->orderBy('name')->get();

        $rows = $customers->map(function (Customer $c) use ($paidByCustomer, $percent) {
            $paid = (float) ($paidByCustomer[$c->id]->paid_total ?? 0);
            return [
                'customer'     => $c,
                'paid_count'   => (int) ($paidByCustomer[$c->id]->paid_count ?? 0),
                'paid_total'   => $paid,
                'profit_share' => round($paid * $percent / 100, 2),
            ];
        })->values();

        $summary = [
            'customer_count' => $rows->count(),
            'paid_count'     => $rows->sum('paid_count'),
            'paid_total'     => $rows->sum('paid_total'),
            'profit_share'   => $rows->sum('profit_share'),
            'percent'        => $percent,
        ];

        return [$rows, $summary];
    }

    /** Halaman detail: pelanggan yang sudah bayar dari vendor + nilai bagi hasilnya. */
    public function commissionDetail(Request $request, Vendor $vendor)
    {
        [$month, $start, $end] = $this->resolveMonth($request);
        [$rows, $summary] = $this->commissionDetailData($vendor, $start, $end);
        return view('vendor.report-commission-detail', compact('vendor', 'rows', 'summary', 'month'));
    }

    /** Export Excel detail bagi hasil vendor (periode aktif). */
    public function commissionDetailExcel(Request $request, Vendor $vendor)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        [$month, $start, $end] = $this->resolveMonth($request);
        [$rows, $summary] = $this->commissionDetailData($vendor, $start, $end);

        $periodLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY');
        $file = 'bagi-hasil-' . \Illuminate\Support\Str::slug($vendor->name) . '-' . $month . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\VendorCommissionDetailExport($rows, $summary, $vendor, $periodLabel),
            $file
        );
    }

    /** Export PDF detail bagi hasil vendor (periode aktif). */
    public function commissionDetailPdf(Request $request, Vendor $vendor)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        [$month, $start, $end] = $this->resolveMonth($request);
        [$rows, $summary] = $this->commissionDetailData($vendor, $start, $end);

        $periodLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY');
        $file = 'bagi-hasil-' . \Illuminate\Support\Str::slug($vendor->name) . '-' . $month . '.pdf';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendor.report-commission-detail-pdf', [
            'vendor'      => $vendor,
            'rows'        => $rows,
            'summary'     => $summary,
            'periodLabel' => $periodLabel,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download($file);
    }

    /** Cari pelanggan untuk dilampirkan ke vendor (JSON, dipakai modal di detail). */
    public function searchCustomers(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 1) return response()->json([]);

        $customers = Customer::with('package')
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                  ->orWhere('customer_id', 'like', "%{$q}%");
            })
            ->orderBy('name')->limit(30)->get();

        return response()->json($customers->map(fn($c) => [
            'id'        => $c->id,
            'name'      => $c->name,
            'sub'       => '(' . $c->customer_id . ') — ' . ($c->package->name ?? 'Tanpa Paket'),
            'vendor_id' => $c->vendor_id,
        ])->values());
    }

    /** Lampirkan pelanggan ke vendor. */
    public function attachCustomer(Request $request, Vendor $vendor)
    {
        $data = $request->validate([
            'customer_id' => 'required|integer',
        ]);
        $customer = Customer::findOrFail($data['customer_id']);
        $customer->update(['vendor_id' => $vendor->id]);

        return back()->with('success', "Pelanggan {$customer->name} ditambahkan ke vendor {$vendor->name}.");
    }

    /** Lepas pelanggan dari vendor. */
    public function detachCustomer(Vendor $vendor, Customer $customer)
    {
        if ($customer->vendor_id == $vendor->id) {
            $customer->update(['vendor_id' => null]);
        }

        return back()->with('success', "Pelanggan {$customer->name} dilepas dari vendor.");
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'name'                 => 'required|string|max:150',
            'owner_name'           => 'nullable|string|max:150',
            'phone'                => 'nullable|string|max:30',
            'email'                => 'nullable|email|max:150',
            'address'              => 'nullable|string|max:500',
            'bank_name'            => 'nullable|string|max:60',
            'bank_account'         => 'nullable|string|max:60',
            'bank_holder'          => 'nullable|string|max:150',
            'profit_share_percent' => 'nullable|numeric|min:0|max:100',
            'notes'                => 'nullable|string|max:1000',
            'is_active'            => 'nullable|boolean',
        ]);
    }
}
