<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerWallet;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Support\Features\Autopay;
use App\Support\Features\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Saldo / Deposit Pelanggan.
 * Permission: saldo.index (lihat) & saldo.index.edit (route *.store / *.update).
 */
class WalletAdminController extends Controller
{
    private const EXPORT_MAX = 50000;

    /** Dompet + data pelanggan sesuai filter halaman (search, filter) — dipakai index & ekspor. */
    private function walletsQuery(Request $request)
    {
        $q = CustomerWallet::query()
            ->join('customers', 'customers.id', '=', 'customer_wallets.customer_id')
            ->select('customer_wallets.*', 'customers.name as customer_name', 'customers.customer_id as customer_code', 'customers.whatsapp as customer_wa');

        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('customers.name', 'like', "%{$s}%")
                ->orWhere('customers.customer_id', 'like', "%{$s}%")
                ->orWhere('customers.whatsapp', 'like', "%{$s}%"));
        }
        if ($request->input('filter') === 'positive') $q->where('customer_wallets.balance', '>', 0);
        if ($request->input('filter') === 'autopay')  $q->where('customer_wallets.auto_pay', true);
        return $q;
    }

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(\App\Services\DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'saldo.index.edit');
    }

    /** Ekspor Excel daftar dompet (saldo + status auto-bayar) sesuai filter halaman. */
    public function export(Request $request)
    {
        @set_time_limit(300);
        $rows = $this->walletsQuery($request)->orderByDesc('customer_wallets.balance')->limit(self::EXPORT_MAX)->get()
            ->map(fn ($w) => [
                (string) $w->customer_code, $w->customer_name, $w->customer_wa, (float) $w->balance, (bool) $w->auto_pay, $w->updated_at,
            ])->all();

        return Excel::download(new RowsExport('Saldo Pelanggan', ['ID Pelanggan', 'Nama', 'WhatsApp', 'Saldo', 'Bayar Otomatis', 'Terakhir Berubah'], $rows),
            'saldo-pelanggan-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Ekspor Excel pelanggan Bayar Otomatis: saldo vs tagihan belum lunas (kekurangan, jatuh tempo terdekat). */
    public function exportAutopay(Request $request)
    {
        @set_time_limit(300);
        $today = today()->toDateString();
        $unpaid = DB::table('invoices')->whereIn('status', Autopay::UNPAID)->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as n, COALESCE(SUM(total_amount - paid_amount), 0) as due_total, MIN(due_date) as next_due,
                SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) as overdue_n', [$today]);

        $rows = CustomerWallet::query()
            ->join('customers', 'customers.id', '=', 'customer_wallets.customer_id')
            ->leftJoinSub($unpaid, 'u', 'u.customer_id', '=', 'customer_wallets.customer_id')
            ->where('customer_wallets.auto_pay', true)
            ->orderByRaw('u.next_due IS NULL')->orderBy('u.next_due')->orderBy('customers.name')
            ->limit(self::EXPORT_MAX)
            ->get(['customers.customer_id as code', 'customers.name as cname', 'customers.whatsapp as wa', 'customer_wallets.balance',
                'u.n', 'u.due_total', 'u.next_due', 'u.overdue_n'])
            ->map(function ($r) {
                $due = (float) ($r->due_total ?? 0);
                $short = max(0, round($due - (float) $r->balance, 2));
                return [
                    (string) $r->code, $r->cname, $r->wa, (float) $r->balance, (int) ($r->n ?? 0), $due, $short,
                    $r->next_due ? substr((string) $r->next_due, 0, 10) : null, (int) ($r->overdue_n ?? 0),
                    $due <= 0 ? 'Tidak ada tagihan' : ($short > 0 ? 'Saldo kurang' : 'Saldo cukup'),
                ];
            })->all();
        $headings = ['ID Pelanggan', 'Nama', 'WhatsApp', 'Saldo', 'Tagihan Belum Lunas', 'Total Tagihan', 'Kekurangan',
            'Jatuh Tempo Terdekat', 'Lewat Jatuh Tempo (gagal)', 'Status'];

        return Excel::download(new RowsExport('Bayar Otomatis', $headings, $rows), 'bayar-otomatis-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function index(Request $request)
    {
        $q = $this->walletsQuery($request);

        $wallets = $q->orderByDesc('customer_wallets.balance')->paginate((int) $request->input('per_page', 25))->withQueryString();

        $monthStart = now()->startOfMonth();
        $summary = [
            'total_balance' => (float) CustomerWallet::sum('balance'),
            'holders'       => CustomerWallet::where('balance', '>', 0)->count(),
            'autopay'       => CustomerWallet::where('auto_pay', true)->count(),
            'topup_month'   => (float) WalletTransaction::where('type', 'topup')->where('created_at', '>=', $monthStart)->sum('amount'),
            'paid_month'    => (float) -WalletTransaction::where('type', 'payment')->where('created_at', '>=', $monthStart)->sum('amount'),
        ];

        // Kartu "Bayar Otomatis" — tidak boleh menggagalkan halaman.
        try {
            $autopay = Autopay::adminStats();
        } catch (\Throwable $e) {
            report($e);
            $autopay = null;
        }

        $canManage = $this->canManage();

        return view('features.wallet.admin.index', compact('wallets', 'summary', 'autopay', 'canManage'));
    }

    /** Cari pelanggan (AJAX) untuk top up pelanggan yang belum punya dompet. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2) return response()->json([]);
        $rows = Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")
                ->orWhere('whatsapp', 'like', "%{$s}%"))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'customer_id', 'whatsapp']);
        return response()->json($rows->map(fn ($c) => [
            'id' => $c->id, 'label' => "{$c->name} ({$c->customer_id})", 'url' => route('saldo.show', $c->id),
        ]));
    }

    public function show(Customer $customer)
    {
        $wallet = Wallet::account($customer);
        $transactions = WalletTransaction::with('creator:id,name')->where('customer_id', $customer->id)
            ->latest('id')->paginate(25);
        $unpaid = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])->orderBy('due_date')->get();
        $topups = WalletTopup::where('customer_id', $customer->id)->latest('id')->limit(10)->get();

        return view('features.wallet.admin.show', compact('customer', 'wallet', 'transactions', 'unpaid', 'topups'));
    }

    /** Top up manual / penyesuaian / refund / penarikan oleh admin/kasir (dengan bukti). */
    public function store(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'kind'   => 'required|in:topup,adjustment_plus,adjustment_minus,refund,withdraw,compensation',
            'amount' => 'required|numeric|min:1|max:1000000000',
            'method' => 'nullable|in:cash,transfer',
            'note'   => 'nullable|string|max:400',
            'proof'  => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ]);
        if (in_array($data['kind'], ['topup'], true) && !$request->hasFile('proof') && ($data['method'] ?? 'cash') === 'transfer') {
            return back()->withInput()->with('error', 'Top up transfer wajib melampirkan bukti transfer.');
        }

        $proof = $request->hasFile('proof') ? $request->file('proof')->store('wallet-proofs', 'public') : null;
        $note  = trim((string) ($data['note'] ?? ''));
        $amt   = (float) $data['amount'];

        // Persetujuan Berjenjang (mati = tanpa efek): pengurangan/penarikan saldo manual ditahan.
        if (in_array($data['kind'], ['adjustment_minus', 'withdraw'], true) && \App\Support\Features\Approval\ActionRegistry::needs('wallet_debit', $amt)) {
            $dt = $data['kind'] === 'withdraw' ? 'withdraw' : 'adjustment';
            return \App\Support\Features\Approval\ActionRegistry::hold('wallet_debit', $customer,
                ($dt === 'withdraw' ? 'Penarikan saldo ' : 'Pengurangan saldo ') . Wallet::rp($amt) . ' — ' . $customer->name,
                ['customer_id' => $customer->id, 'amount' => $amt, 'type' => $dt, 'note' => $note ?: null, 'proof' => $proof,
                 'details' => ['Pelanggan' => "{$customer->name} ({$customer->customer_id})", 'Jenis' => WalletTransaction::TYPES[$dt] ?? $dt,
                     'Nominal' => Wallet::rp($amt), 'Saldo saat ini' => Wallet::rp(Wallet::balance($customer)), 'Catatan' => $note]],
                $amt, $note ?: null);
        }

        try {
            switch ($data['kind']) {
                case 'topup':
                    $label = 'Top up ' . (($data['method'] ?? 'cash') === 'transfer' ? 'transfer' : 'tunai') . ' oleh ' . (auth()->user()->name ?? 'admin');
                    $tx = Wallet::credit($customer, $amt, 'topup', trim($label . ($note ? " — {$note}" : '')), 'MANUAL-' . strtoupper($data['method'] ?? 'cash'), null, $proof);
                    break;
                case 'adjustment_plus':
                    $tx = Wallet::credit($customer, $amt, 'adjustment', $note ?: 'Penyesuaian (+)', 'ADMIN', null, $proof);
                    break;
                case 'compensation':
                    $tx = Wallet::credit($customer, $amt, 'compensation', $note ?: 'Kredit kompensasi', 'ADMIN', null, $proof);
                    break;
                case 'refund':
                    $tx = Wallet::credit($customer, $amt, 'refund', $note ?: 'Refund', 'ADMIN', null, $proof);
                    break;
                case 'adjustment_minus':
                    $tx = Wallet::debit($customer, $amt, 'adjustment', $note ?: 'Penyesuaian (-)', 'ADMIN', null, $proof);
                    break;
                case 'withdraw':
                    $tx = Wallet::debit($customer, $amt, 'withdraw', $note ?: 'Penarikan saldo', 'ADMIN', null, $proof);
                    break;
            }
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($data['kind'] === 'topup' && $request->boolean('notify', true)) {
            $bal = Wallet::balance($customer);
            Wallet::notifyCustomer($customer,
                "Halo {$customer->name},\n\nTop up saldo sebesar *" . Wallet::rp($amt) . "* telah diterima.\nSaldo Anda sekarang: *" . Wallet::rp($bal) . '*',
                'Top up saldo diterima', 'Top up ' . Wallet::rp($amt) . ' diterima. Saldo ' . Wallet::rp($bal) . '.');
        }

        $msg = WalletTransaction::TYPES[$tx->type] . ' ' . Wallet::rp(abs((float) $tx->amount)) . ' tercatat. Saldo: ' . Wallet::rp($tx->balance_after);

        // Top up + auto-bayar aktif → langsung lunasi tagihan menunggak.
        if ($data['kind'] === 'topup' && Wallet::account($customer)->auto_pay) {
            $ids = Invoice::where('customer_id', $customer->id)->whereIn('status', ['unpaid', 'overdue', 'partial'])->pluck('id')->all();
            if ($ids) {
                $r = Wallet::autopay(false, null, $ids);
                if ($r['paid']) $msg .= " · {$r['paid']} tagihan otomatis dibayar.";
            }
        }
        return back()->with('success', $msg);
    }

    public function payInvoice(Customer $customer, Invoice $invoice)
    {
        abort_unless((int) $invoice->customer_id === (int) $customer->id, 404);
        try {
            $p = Wallet::payInvoice($invoice);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', $p ? "Tagihan {$invoice->invoice_number} dibayar dari saldo ({$p->payment_number})." : 'Tagihan sudah lunas.');
    }

    public function toggleAutopay(Request $request, Customer $customer)
    {
        Wallet::setAutoPay($customer, $request->boolean('auto_pay'));
        return back()->with('success', 'Auto-bayar ' . ($request->boolean('auto_pay') ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function mutasi(Request $request)
    {
        $q = WalletTransaction::with(['customer:id,name,customer_id', 'creator:id,name'])->latest('id');
        if ($t = $request->input('type')) $q->where('type', $t);
        if ($m = $request->input('month')) {
            try {
                $d = \Carbon\Carbon::createFromFormat('Y-m', $m)->startOfMonth();
                $q->whereBetween('created_at', [$d, $d->copy()->endOfMonth()]);
            } catch (\Throwable) {}
        }
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('reference', 'like', "%{$s}%")->orWhere('note', 'like', "%{$s}%")
                ->orWhereIn('customer_id', Customer::where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")->pluck('id')));
        }

        if ($request->input('export') === 'csv') {
            $rows = $q->limit(20000)->get();
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Tanggal', 'ID Pelanggan', 'Nama', 'Jenis', 'Nominal', 'Saldo Akhir', 'Referensi', 'Catatan', 'Oleh']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r->created_at?->format('Y-m-d H:i'), $r->customer?->customer_id, $r->customer?->name, $r->typeLabel(),
                        (float) $r->amount, (float) $r->balance_after, $r->reference, $r->note, $r->creator?->name]);
                }
                fclose($out);
            }, 'mutasi-saldo-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv']);
        }

        $transactions = $q->paginate(30)->withQueryString();
        return view('features.wallet.admin.mutasi', compact('transactions'));
    }

    public function laporan(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        $driver = DB::connection()->getDriverName();
        $monthExpr = $driver === 'sqlite' ? "strftime('%m', created_at)" : 'MONTH(created_at)';
        $rows = WalletTransaction::selectRaw("{$monthExpr} as m, type, SUM(amount) as total, COUNT(*) as cnt")
            ->whereYear('created_at', $year)->groupBy('m', 'type')->get();

        $types = array_keys(WalletTransaction::TYPES);
        $table = [];
        for ($i = 1; $i <= 12; $i++) $table[$i] = array_fill_keys($types, 0.0);
        foreach ($rows as $r) {
            $table[(int) $r->m][$r->type] = (float) $r->total;
        }
        $topups = WalletTopup::with('customer:id,name,customer_id')->latest('id')->limit(30)->get();
        $settings = [
            'wallet_enabled'           => (bool) setting('wallet_enabled', '1'),
            'wallet_min_topup'         => Wallet::minTopup(),
            'wallet_max_topup'         => Wallet::maxTopup(),
            'wallet_notify_wa'         => (bool) setting('wallet_notify_wa', '1'),
            'wallet_autopay_on_issue'  => (bool) setting('wallet_autopay_on_issue', '1'),
            'wallet_autopay_default'   => (bool) setting('wallet_autopay_default', '0'),
            'wallet_autopay_reminder_enabled' => Autopay::reminderEnabled(),
            'wallet_autopay_reminder_time'    => Autopay::reminderTime(),
            'wallet_autopay_reminder_days'    => implode(',', Autopay::reminderDays()),
        ];
        $gateway = Wallet::gatewayAvailable();
        return view('features.wallet.admin.laporan', compact('year', 'table', 'types', 'topups', 'settings', 'gateway'));
    }

    public function syncTopup(WalletTopup $topup)
    {
        $st = Wallet::syncTopup($topup);
        return back()->with('success', "Status top up {$topup->order_id}: {$st}.");
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'wallet_min_topup' => 'required|integer|min:1000',
            'wallet_max_topup' => 'required|integer|gte:wallet_min_topup',
            'wallet_autopay_reminder_time' => 'nullable|date_format:H:i',
            'wallet_autopay_reminder_days' => ['nullable', 'string', 'max:50', 'regex:/^[\d\s,;]*$/'],
        ]);
        Setting::set('wallet_enabled', $request->boolean('wallet_enabled') ? '1' : '0', 'Saldo pelanggan aktif', 'boolean', 'wallet');
        Setting::set('wallet_notify_wa', $request->boolean('wallet_notify_wa') ? '1' : '0', 'Notifikasi WA saldo', 'boolean', 'wallet');
        Setting::set('wallet_autopay_on_issue', $request->boolean('wallet_autopay_on_issue') ? '1' : '0', 'Auto-bayar saat invoice terbit', 'boolean', 'wallet');
        Setting::set('wallet_autopay_default', $request->boolean('wallet_autopay_default') ? '1' : '0', 'Auto-bayar default dompet baru', 'boolean', 'wallet');
        Setting::set('wallet_min_topup', (string) $data['wallet_min_topup'], 'Minimal top up', 'text', 'wallet');
        Setting::set('wallet_max_topup', (string) $data['wallet_max_topup'], 'Maksimal top up', 'text', 'wallet');
        Setting::set('wallet_autopay_reminder_enabled', $request->boolean('wallet_autopay_reminder_enabled') ? '1' : '0', 'Pengingat saldo kurang bayar otomatis', 'boolean', 'wallet');
        Setting::set('wallet_autopay_reminder_time', (string) ($data['wallet_autopay_reminder_time'] ?? '') ?: '09:00', 'Jam pengingat saldo kurang', 'text', 'wallet');
        $days = Autopay::reminderDays((string) ($data['wallet_autopay_reminder_days'] ?? ''));
        Setting::set('wallet_autopay_reminder_days', $days ? implode(',', $days) : '3,1', 'Hari pengingat sebelum jatuh tempo', 'text', 'wallet');
        return back()->with('success', 'Pengaturan saldo disimpan.');
    }
}
