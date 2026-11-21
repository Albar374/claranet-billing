<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Vendor;
use App\Models\VendorWithdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Portal Vendor untuk user teknisi yang ditandai sebagai Vendor. Menu tambahan
 * di portal teknisi: Daftar Pelanggan, Laporan Bagi Hasil, Keuangan (saldo +
 * pencairan). Konsep pencairan mirip reseller.
 */
class VendorPortalController extends Controller
{
    /** Vendor aktif milik user teknisi yang login (kanonik mysql), atau 403. */
    private function vendor(): Vendor
    {
        $vendor = Vendor::on('mysql')->where('user_id', Auth::id())->where('is_active', true)->first();
        abort_unless($vendor, 403, 'Akun Anda bukan Vendor aktif.');
        return $vendor;
    }

    /** ID pelanggan vendor lintas-DB (A & B) — vendor_id konsisten. */
    private function customerIdsAllDb(Vendor $vendor): array
    {
        $ids = [];
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try { $ids[$conn] = Customer::on($conn)->where('vendor_id', $vendor->id)->pluck('id')->all(); }
            catch (\Throwable) { $ids[$conn] = []; }
        }
        return $ids;
    }

    private function resolveMonth(Request $request): array
    {
        $month = $request->input('month', now()->format('Y-m'));
        try { $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth(); }
        catch (\Throwable) { $month = now()->format('Y-m'); $start = now()->startOfMonth(); }
        return [$month, $start, (clone $start)->endOfMonth()];
    }

    /** Daftar pelanggan vendor (lintas-DB A & B, paginasi manual). */
    public function customers(Request $request)
    {
        $vendor = $this->vendor();
        $search = trim((string) $request->input('q', ''));
        $all = collect();
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $q = Customer::on($conn)->with(['package', 'zone'])->where('vendor_id', $vendor->id);
                if ($search) $q->where(fn($w) => $w->where('name', 'like', "%{$search}%")
                    ->orWhere('customer_id', 'like', "%{$search}%")->orWhere('whatsapp', 'like', "%{$search}%"));
                $all = $all->concat($q->get());
            } catch (\Throwable) {}
        }
        $all = $all->sortBy('name')->values();
        $page = (int) $request->get('page', 1);
        $customers = new \Illuminate\Pagination\LengthAwarePaginator(
            $all->forPage($page, 15)->values(), $all->count(), 15, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        return view('teknisi.vendor.customers', compact('vendor', 'customers'));
    }

    /**
     * Detail satu pelanggan vendor (data administrasi + data invoice).
     * Pelanggan bisa ada di DB A atau B — tentukan lewat ?c=a|b (default a).
     * Wajib milik vendor yang login (vendor_id cocok) → abort 403 bila bukan.
     */
    public function customerShow(Request $request, $id)
    {
        $vendor = $this->vendor();
        $conn = $request->query('c') === 'b'
            ? \App\Services\CompanyContext::CONNECTION_B
            : \App\Services\CompanyContext::CONNECTION_A;

        $customer = Customer::on($conn)
            ->with(['package', 'zone', 'oltDevice', 'odp', 'mikrotikDevice'])
            ->where('id', $id)
            ->where('vendor_id', $vendor->id)
            ->first();
        abort_unless($customer, 404, 'Pelanggan tidak ditemukan pada vendor Anda.');

        $invoices = $customer->invoices()->latest('invoice_date')->limit(24)->get();
        $invoiceStats = [
            'total'        => $customer->invoices()->count(),
            'paid'         => $customer->invoices()->where('status', 'paid')->count(),
            'unpaid'       => $customer->invoices()->whereIn('status', ['unpaid', 'overdue', 'partial'])->count(),
            'unpaid_total' => (float) $customer->invoices()->whereIn('status', ['unpaid', 'overdue', 'partial'])
                                ->sum(\Illuminate\Support\Facades\DB::raw('total_amount - paid_amount')),
        ];

        return view('teknisi.vendor.customer-show', compact('vendor', 'customer', 'invoices', 'invoiceStats'));
    }

    /** Laporan bagi hasil dari invoice pelanggan yang TERBAYAR pada periode. */
    public function report(Request $request)
    {
        $vendor = $this->vendor();
        [$month, $start, $end] = $this->resolveMonth($request);
        $percent = (float) $vendor->profit_share_percent;

        // Rincian bagi hasil per pelanggan yang terbayar pada periode — LINTAS-DB.
        $rows = collect();
        foreach ($this->customerIdsAllDb($vendor) as $conn => $ids) {
            if (empty($ids)) continue;
            $paid = Invoice::on($conn)->where('status', 'paid')
                ->whereBetween('paid_at', [$start, $end])
                ->whereIn('customer_id', $ids)
                ->groupBy('customer_id')
                ->selectRaw('customer_id, SUM(total_amount) as paid_total, COUNT(*) as paid_count')
                ->get();
            if ($paid->isEmpty()) continue;
            $custs = Customer::on($conn)->with(['package', 'zone'])
                ->whereIn('id', $paid->pluck('customer_id'))->get()->keyBy('id');
            foreach ($paid as $p) {
                $c = $custs->get($p->customer_id);
                if (!$c) continue;
                $rows->push([
                    'customer'     => $c,
                    'paid_count'   => (int) $p->paid_count,
                    'paid_total'   => (float) $p->paid_total,
                    'profit_share' => round((float) $p->paid_total * $percent / 100, 2),
                ]);
            }
        }
        $rows = $rows->sortByDesc('paid_total')->values();

        $summary = [
            'percent'      => $percent,
            'paid_count'   => $rows->sum('paid_count'),
            'paid_total'   => $rows->sum('paid_total'),
            'profit_share' => $rows->sum('profit_share'),
        ];
        return view('teknisi.vendor.report', compact('vendor', 'rows', 'summary', 'month'));
    }

    /** Keuangan: saldo (pemasukan bagi hasil) + riwayat pencairan. */
    public function finance(Request $request)
    {
        $vendor = $this->vendor();
        $profitTotal = $vendor->profitShareTotal();
        $withdrawn   = $vendor->withdrawnTotal();
        $available   = $vendor->availableBalance();   // clamp ≥ 0
        $over        = $vendor->overWithdrawn();

        // Pemasukan bagi hasil per bulan (12 bulan terakhir) dari invoice lunas — lintas-DB.
        $since = now()->subMonths(12)->startOfMonth();
        $byMonth = [];
        foreach ($this->customerIdsAllDb($vendor) as $conn => $ids) {
            if (empty($ids)) continue;
            $rows = Invoice::on($conn)->where('status', 'paid')->whereNotNull('paid_at')
                ->whereIn('customer_id', $ids)->where('paid_at', '>=', $since)
                ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as ym, SUM(total_amount) as paid_total, COUNT(*) as cnt")
                ->groupBy('ym')->get();
            foreach ($rows as $r) {
                $byMonth[$r->ym] ??= ['cnt' => 0, 'paid' => 0.0];
                $byMonth[$r->ym]['cnt']  += (int) $r->cnt;
                $byMonth[$r->ym]['paid'] += (float) $r->paid_total;
            }
        }
        krsort($byMonth);
        $income = collect($byMonth)->map(fn($v, $ym) => [
            'ym'    => $ym,
            'cnt'   => $v['cnt'],
            'share' => round($v['paid'] * (float) $vendor->profit_share_percent / 100, 2),
        ])->values();

        $withdrawals = $vendor->withdrawals()->with('approver')->paginate(10);

        return view('teknisi.vendor.finance', compact('vendor', 'profitTotal', 'withdrawn', 'available', 'over', 'income', 'withdrawals'));
    }

    /** Ajukan pencairan. */
    public function withdrawStore(Request $request)
    {
        $vendor = $this->vendor();
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'notes'  => 'nullable|string|max:500',
        ]);

        // Fix 3: serialkan per-vendor (cegah double-submit lolos bersamaan).
        $lock = \Illuminate\Support\Facades\Cache::lock('vendor-withdraw:' . $vendor->id, 10);
        if (!$lock->get()) {
            return back()->with('error', 'Pengajuan sedang diproses, coba lagi sebentar.');
        }
        try {
            $available = $vendor->availableBalance();
            if ($data['amount'] > $available) {
                return back()->with('error', 'Jumlah pencairan melebihi saldo tersedia (Rp ' . number_format($available, 0, ',', '.') . ').');
            }

            VendorWithdrawal::create([
                'vendor_id'  => $vendor->id,
                'amount'     => $data['amount'],
                'status'     => VendorWithdrawal::STATUS_PENDING,
                'notes'      => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);
        } finally {
            $lock->release();
        }

        // Fix 5: notifikasi ke admin.
        try {
            app(\App\Services\AppNotificationService::class)->notifyAdminVendorWithdrawal(
                $vendor->name, (int) $data['amount'], route('vendor.withdrawals')
            );
        } catch (\Throwable) {}

        return back()->with('success', 'Pengajuan pencairan berhasil dikirim. Menunggu diproses admin.');
    }

    /** Batalkan pencairan (hanya saat status pending). */
    public function withdrawCancel(VendorWithdrawal $withdrawal)
    {
        $vendor = $this->vendor();
        abort_unless($withdrawal->vendor_id === $vendor->id, 403);
        if (!$withdrawal->isCancelable()) {
            return back()->with('error', 'Pencairan yang sedang diproses tidak dapat dibatalkan.');
        }
        $withdrawal->delete();
        return back()->with('success', 'Pengajuan pencairan dibatalkan.');
    }
}
