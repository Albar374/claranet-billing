<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PrepaidPeriod;
use App\Support\Features\Prepaid\Prepaid;
use App\Support\Features\Prepaid\PrepaidException;
use App\Support\Features\Wallet;

/** Portal pelanggan: Paket Prabayar (masa aktif, beli dengan saldo, riwayat). Hanya untuk pelanggan prabayar. */
class PrepaidPortalController extends Controller
{
    private function customer(): Customer
    {
        $c = Customer::with('package')->findOrFail(session('customer_portal_id'));
        // Fitur mati / tabel belum ada / bukan pelanggan prabayar → halaman dianggap tidak ada.
        abort_unless(Prepaid::available(Prepaid::conn($c)) && Prepaid::isPrepaid($c), 404);
        return $c;
    }

    public function index()
    {
        $customer = $this->customer();
        $products = Prepaid::products($customer);
        $history  = PrepaidPeriod::on(Prepaid::conn($customer))->where('customer_id', $customer->id)
            ->latest('id')->limit(15)->get();
        $balance = 0.0;
        try { $balance = Wallet::ready(Prepaid::conn($customer)) ? Wallet::balance($customer) : 0.0; } catch (\Throwable) {}

        return view('features.prepaid.portal.index', [
            'customer' => $customer,
            'active'   => Prepaid::activeSummary($customer),
            'products' => $products,
            'history'  => $history,
            'balance'  => $balance,
        ]);
    }

    /** $id bukan route-model binding: guard fitur dulu sebelum menyentuh tabel. */
    public function buy(string $id)
    {
        $customer = $this->customer();
        $product = Prepaid::offered($customer, $id);
        if (!$product) {
            return redirect()->route('pelanggan.prepaid')->with('error', 'Paket prabayar tidak tersedia untuk akun Anda.');
        }
        try {
            Prepaid::purchase($customer, $product, 'portal');
        } catch (PrepaidException $e) {
            return redirect()->route('pelanggan.prepaid')->with('error', $e->getMessage() . ($e->shortfall > 0 ? '. Silakan top up saldo terlebih dahulu.' : ''));
        }
        $active = Prepaid::activeSummary($customer);
        $until = $active ? \Carbon\Carbon::parse($active['expires_at'])->format('d/m/Y H:i') : '-';
        return redirect()->route('pelanggan.prepaid')->with('success', "Paket {$product->name} berhasil dibeli. Layanan aktif sampai {$until}.");
    }
}
