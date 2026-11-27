<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Support\Features\Autopay;
use App\Support\Features\Wallet;
use Illuminate\Http\Request;

/** Portal pelanggan: Saldo saya (riwayat, top up via gateway, toggle auto-bayar, bayar tagihan dari saldo). */
class WalletPortalController extends Controller
{
    private function customer(): Customer
    {
        return Customer::findOrFail(session('customer_portal_id'));
    }

    public function index()
    {
        abort_unless(Wallet::enabled(), 404);
        $customer = $this->customer();
        $wallet   = Wallet::account($customer);

        // Kembali dari halaman gateway → cek status top up pending terbaru (maks 3, ringan).
        WalletTopup::where('customer_id', $customer->id)->where('status', 'pending')
            ->where('created_at', '>=', now()->subDay())->latest('id')->limit(3)->get()
            ->each(function ($t) { try { Wallet::syncTopup($t); } catch (\Throwable) {} });
        $wallet->refresh();

        $history = WalletTransaction::where('customer_id', $customer->id)->latest('id')->paginate(15);
        $pendingTopups = WalletTopup::where('customer_id', $customer->id)->where('status', 'pending')
            ->whereNotNull('payment_url')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('id')->limit(3)->get();
        $unpaid = Invoice::where('customer_id', $customer->id)->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->orderBy('due_date')->get();

        // Kartu "Bayar Otomatis": tagihan berikut / perkiraan + kekurangan saldo.
        try {
            $autopay = Autopay::summary($customer);
        } catch (\Throwable $e) {
            report($e);
            $autopay = null;
        }

        return view('features.wallet.portal.index', [
            'customer'      => $customer,
            'wallet'        => $wallet,
            'history'       => $history,
            'pendingTopups' => $pendingTopups,
            'unpaid'        => $unpaid,
            'gateway'       => Wallet::gatewayAvailable(),
            'min'           => Wallet::minTopup(),
            'max'           => Wallet::maxTopup(),
            'autopay'       => $autopay,
        ]);
    }

    public function topup(Request $request)
    {
        abort_unless(Wallet::enabled(), 404);
        $data = $request->validate(['amount' => 'required|integer|min:' . Wallet::minTopup() . '|max:' . Wallet::maxTopup()]);
        if (!Wallet::gatewayAvailable()) {
            return back()->with('error', 'Top up online belum tersedia. Silakan top up melalui kasir/admin.');
        }
        try {
            $t = Wallet::createTopup($this->customer(), (float) $data['amount']);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat top up: ' . $e->getMessage());
        }
        return redirect()->away($t->payment_url);
    }

    public function autopay(Request $request)
    {
        abort_unless(Wallet::enabled(), 404);
        Wallet::setAutoPay($this->customer(), $request->boolean('auto_pay'));
        return back()->with('success', $request->boolean('auto_pay')
            ? 'Auto-bayar aktif: tagihan akan dibayar otomatis dari saldo bila saldo cukup.'
            : 'Auto-bayar dinonaktifkan.');
    }

    public function payInvoice(Invoice $invoice)
    {
        abort_unless(Wallet::enabled(), 404);
        $customer = $this->customer();
        abort_unless((int) $invoice->customer_id === (int) $customer->id, 404);
        try {
            $p = Wallet::payInvoice($invoice);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', $p ? "Tagihan {$invoice->invoice_number} berhasil dibayar dari saldo." : 'Tagihan sudah lunas.');
    }
}
