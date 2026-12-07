<?php
namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $q = Payment::with(['customer', 'invoice'])->latest('paid_at');
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($q); // MULTI CABANG

        if ($request->search) {
            $q->where(function ($q) use ($request) {
                $q->where('payment_number', 'like', "%{$request->search}%")
                    ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$request->search}%"));
            });
        }
        if ($request->method) $q->where('method', $request->method);
        if ($request->filled('titip')) $q->where('is_titip', $request->titip === '1');
        if ($request->month) {
            $q->whereMonth('paid_at', substr($request->month, 5, 2))
                ->whereYear('paid_at', substr($request->month, 0, 4));
        }
        // Filter pemilik (opsional, dari widget dashboard): isp = pelanggan non-reseller
        // (ikut safe mode zona), reseller = pelanggan reseller (ikut scope reseller).
        if ($request->owner === 'isp') {
            $sz = safe_zone_ids();
            $q->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
                ->when($sz !== null, fn($c) => $c->whereIn('zone_id', $sz)));
        } elseif ($request->owner === 'reseller') {
            $sz = safe_zone_ids(); $sr = safe_reseller_ids();
            $q->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id')
                ->when($sr !== null, fn($c) => $c->whereIn('reseller_id', $sr))
                ->when($sz !== null, fn($c) => $c->whereIn('zone_id', $sz)));
        }

        $perPage    = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $payments   = $q->paginate($perPage)->withQueryString();
        // Total pemasukan mitra (pembayaran pelanggan reseller) hanya untuk Developer.
        // Role lain: filter owner=reseller → total disembunyikan; selain itu total hanya pelanggan ISP.
        $canSeeMitra = can_see_mitra_revenue();
        $totalScope  = $canSeeMitra ? 'all' : ($request->owner === 'reseller' ? 'hidden' : 'isp');
        $totalMonth  = $totalScope === 'hidden' ? null : \App\Support\Features\Branch\BranchAccess::applyViaCustomer(Payment::whereMonth('paid_at', now()->month)) // MULTI CABANG
            ->whereYear('paid_at', now()->year)
            ->when($totalScope === 'isp', fn($p) => $p->whereHas('customer', fn($c) => $c->whereNull('reseller_id')))
            ->sum('amount');

        return view('payments.index', compact('payments', 'totalMonth', 'totalScope'));
    }

    /**
     * Tandai pembayaran titip sebagai sudah diterima/disetor ke kantor.
     * Dipakai tombol "Terima Uang" di tabel invoice & laporan titip bayar.
     */
    public function terimaTitip(Request $request, Payment $payment)
    {
        if (!$payment->is_titip) {
            return back()->with('error', 'Pembayaran ini bukan titip bayar.');
        }
        if ($payment->titip_settled_at) {
            return back()->with('error', 'Titip bayar ini sudah disetor sebelumnya.');
        }

        // Metode saat uang titipan diterima/disetor (opsional → non-breaking utk
        // pemicu lama yang belum kirim field). Bank info hanya untuk transfer.
        $data = $request->validate([
            'settle_method'    => 'nullable|in:cash,transfer',
            'settle_bank_info' => 'nullable|string|max:255',
        ]);
        $method   = $data['settle_method'] ?? null;
        $bankInfo = ($method === 'transfer') ? ($data['settle_bank_info'] ?? null) : null;

        $payment->update([
            'titip_settled_at'        => now(),
            'titip_settled_by'        => auth()->id(),
            'titip_settled_method'    => $method,
            'titip_settled_bank_info' => $bankInfo,
        ]);

        $via = $method
            ? ' via ' . ($method === 'transfer' ? ('transfer' . ($bankInfo ? ' (' . $bankInfo . ')' : '')) : 'cash')
            : '';
        return back()->with('success', 'Uang titipan ' . ($payment->titip_by ? 'dari ' . $payment->titip_by . ' ' : '') . 'berhasil diterima/disetor' . $via . '.');
    }

    /**
     * Batalkan setoran titip — kembalikan ke status awal (belum disetor).
     * Dipakai tombol "Batalkan Terima Uang".
     */
    public function batalkanTitip(Payment $payment)
    {
        if (!$payment->is_titip) {
            return back()->with('error', 'Pembayaran ini bukan titip bayar.');
        }
        if (!$payment->titip_settled_at) {
            return back()->with('error', 'Titip bayar ini belum disetor.');
        }
        $payment->update([
            'titip_settled_at' => null,
            'titip_settled_by' => null,
        ]);
        return back()->with('success', 'Setoran titipan ' . ($payment->titip_by ? 'dari ' . $payment->titip_by . ' ' : '') . 'dibatalkan, kembali ke status belum disetor.');
    }

    public function bulkAction(Request $request)
    {
        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');
        if ($action === 'delete') {
            // Persetujuan Berjenjang (mati = tanpa efek): nilai ambang = total pembayaran terpilih.
            if (\App\Support\Features\Approval\Approval::enabled()
                && \App\Support\Features\Approval\ActionRegistry::needs('payment_delete', $gSum = (float) Payment::whereIn('id', (array) $ids)->sum('amount'))) {
                return \App\Support\Features\Approval\ActionRegistry::hold('payment_delete', count((array) $ids) === 1 ? Payment::find(array_values((array) $ids)[0]) : null,
                    'Hapus ' . count((array) $ids) . ' pembayaran (' . \App\Support\Features\Approval\ActionRegistry::rp($gSum) . ')',
                    ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'bulkAction'),
                     'details' => ['Jumlah pembayaran' => count((array) $ids), 'Total' => \App\Support\Features\Approval\ActionRegistry::rp($gSum),
                         'Nomor' => Payment::whereIn('id', (array) $ids)->limit(20)->pluck('payment_number')->implode(', ')]],
                    $gSum);
            }
            Payment::whereIn('id', $ids)->delete();
            return back()->with('success', count($ids) . ' pembayaran dihapus.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    public function show(Payment $payment)
    {
        $payment->load(['customer', 'invoice', 'receivedBy']);
        return view('payments.show', compact('payment'));
    }

    public function create(Invoice $invoice)
    {
        $invoice->load('customer');
        return view('payments.create', compact('invoice'));
    }

    public function store(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:1|max:' . $invoice->remaining,
            'method' => 'required|in:cash,transfer,midtrans,xendit,doku',
            'notes'  => 'nullable|string',
        ]);

        app(InvoiceService::class)->pay($invoice, $data['amount'], $data['method'], $data['notes'] ?? '');
        return redirect()->route('invoices.show', $invoice)->with('success', 'Pembayaran berhasil dicatat.');
    }

    /**
     * Edit nominal & metode pembayaran (untuk koreksi catatan pembayaran).
     * Setelah update, status invoice di-recalculate berdasarkan total pembayaran terbaru.
     */
    public function update(Request $request, Payment $payment)
    {
        $invoice = $payment->invoice;
        if (!$invoice) {
            return back()->with('error', 'Invoice terkait tidak ditemukan.');
        }

        // Sisa pembayaran maksimum yang boleh untuk payment ini =
        // sisa kekurangan invoice + amount payment saat ini (karena payment ini akan diganti).
        $otherPaid = $invoice->payments()->where('id', '!=', $payment->id)->sum('amount');
        $maxAmount = (float) $invoice->total_amount - $otherPaid;

        // Metode yang diizinkan: cash, transfer (rekening terdaftar), doku.
        // Metode lama payment ini tetap diizinkan agar edit data lama tidak gagal validasi.
        $allowedMethods = array_values(array_unique(['cash', 'transfer', 'doku', $payment->method]));

        $data = $request->validate([
            'amount'            => 'required|numeric|min:1|max:' . $maxAmount,
            'method'            => ['required', \Illuminate\Validation\Rule::in($allowedMethods)],
            'bank_account_info' => 'nullable|string|max:255',
            'paid_at'           => 'nullable|date',
            'notes'             => 'nullable|string|max:1000',
        ], [
            'amount.max' => "Nominal melebihi sisa tagihan. Maksimum: Rp " . number_format($maxAmount, 0, ',', '.'),
        ]);

        // Susun notes: kalau metode transfer ke rekening terdaftar, pastikan keterangan
        // rekening ada di depan. Prefix "Transfer <rekening>" lama dibuang dulu agar tidak
        // menumpuk saat ganti rekening.
        $notes = trim((string) ($data['notes'] ?? ''));
        $bankLabels = \App\Models\BankAccount::all()
            ->map(fn($b) => $b->bank_type . ' — ' . $b->account_number . ' a/n ' . $b->account_name);
        foreach ($bankLabels as $lbl) {
            $prefix = 'Transfer ' . $lbl;
            if (mb_stripos($notes, $prefix) === 0) {
                $notes = ltrim(mb_substr($notes, mb_strlen($prefix)));
                $notes = preg_replace('/^—\s*/u', '', $notes);
                break;
            }
        }
        if ($data['method'] === 'transfer' && !empty($data['bank_account_info'])) {
            $notes = trim('Transfer ' . $data['bank_account_info'] . ($notes !== '' ? ' — ' . $notes : ''));
        }

        $payment->update([
            'amount'  => $data['amount'],
            'method'  => $data['method'],
            'paid_at' => $data['paid_at'] ?? $payment->paid_at,
            'notes'   => $notes,
        ]);

        // Recalculate invoice: paid_amount = SUM(payments.amount); status sesuai.
        $totalPaid = $invoice->payments()->sum('amount');
        $invoice->paid_amount = $totalPaid;

        if ($totalPaid >= $invoice->total_amount) {
            $invoice->status = 'paid';
            $invoice->paid_at = $invoice->paid_at ?? now();
            // Method invoice = method payment terbaru (sort by paid_at desc)
            $invoice->payment_method = $invoice->payments()->latest('paid_at')->value('method') ?? $data['method'];
        } elseif ($totalPaid > 0) {
            $invoice->status = 'partial';
            // Tetap pakai method payment terbaru sebagai indikator
            $invoice->payment_method = $invoice->payments()->latest('paid_at')->value('method') ?? $data['method'];
        } else {
            $invoice->status = 'unpaid';
            $invoice->paid_at = null;
        }
        $invoice->save();

        return redirect()->back()->with('success', 'Pembayaran berhasil diperbarui. Status invoice ter-update.');
    }

    public function destroy(Payment $payment)
    {
        // Persetujuan Berjenjang (mati = tanpa efek).
        if (\App\Support\Features\Approval\ActionRegistry::needs('payment_delete', (float) $payment->amount)) {
            return \App\Support\Features\Approval\ActionRegistry::hold('payment_delete', $payment,
                'Hapus pembayaran ' . ($payment->payment_number ?: '#' . $payment->id) . ' (' . \App\Support\Features\Approval\ActionRegistry::rp((float) $payment->amount) . ')',
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload(request(), self::class, 'destroy',
                    [\App\Support\Features\Approval\Handlers\BaseHandler::modelArg($payment)]),
                 'details' => ['Pembayaran' => $payment->payment_number, 'Invoice' => $payment->invoice?->invoice_number,
                     'Pelanggan' => $payment->customer?->name, 'Nominal' => \App\Support\Features\Approval\ActionRegistry::rp((float) $payment->amount),
                     'Metode' => $payment->method, 'Tanggal bayar' => $payment->paid_at ? (string) $payment->paid_at : null]],
                (float) $payment->amount);
        }
        $invoice = $payment->invoice;
        $payment->delete();

        // Recalc juga setelah hapus, supaya status invoice konsisten
        if ($invoice) {
            $totalPaid = $invoice->payments()->sum('amount');
            $invoice->paid_amount = $totalPaid;
            if ($totalPaid >= $invoice->total_amount && $invoice->total_amount > 0) {
                $invoice->status = 'paid';
            } elseif ($totalPaid > 0) {
                $invoice->status = 'partial';
            } else {
                $invoice->status = 'unpaid';
                $invoice->paid_at = null;
            }
            $invoice->save();
        }
        return back()->with('success', 'Data pembayaran dihapus.');
    }
}
