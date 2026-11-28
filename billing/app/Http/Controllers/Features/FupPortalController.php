<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\FupException;
use App\Support\Features\Fup\Models\CustomerFupTopup;
use App\Support\Features\Wallet;

/** Portal pelanggan: Kuota (FUP & Night Boost) — pemakaian periode, info malam, beli tambahan kuota dari saldo. */
class FupPortalController extends Controller
{
    private function customer(): Customer
    {
        $c = Customer::with('package')->findOrFail(session('customer_portal_id'));
        // Fitur mati / tabel belum ada / paket tanpa FUP → halaman dianggap tidak ada.
        abort_unless(Fup::appliesTo($c), 404);
        return $c;
    }

    public function index()
    {
        $customer = $this->customer();
        $balance = 0.0;
        try { $balance = Wallet::ready(Fup::conn($customer)) ? Wallet::balance($customer) : 0.0; } catch (\Throwable) {}
        $history = CustomerFupTopup::on(Fup::conn($customer))->where('customer_id', $customer->id)->latest('id')->limit(10)->get();

        return view('features.fup.portal.index', [
            'customer' => $customer,
            'fup'      => Fup::status($customer),
            'products' => Fup::topups($customer),
            'history'  => $history,
            'balance'  => $balance,
        ]);
    }

    /** $id bukan route-model binding: guard fitur dulu sebelum menyentuh tabel. */
    public function buy(string $id)
    {
        $customer = $this->customer();
        $topup = Fup::offered($customer, $id);
        if (!$topup) {
            return redirect()->route('pelanggan.fup')->with('error', 'Tambahan kuota tidak tersedia untuk paket Anda.');
        }
        try {
            $row = Fup::purchase($customer, $topup, 'portal');
        } catch (FupException $e) {
            return redirect()->route('pelanggan.fup')->with('error', $e->getMessage() . ($e->shortfall > 0 ? '. Silakan top up saldo terlebih dahulu.' : ''));
        }
        return redirect()->route('pelanggan.fup')->with('success', 'Tambahan kuota ' . Fup::gbLabel((float) $row->gb) . ' aktif sampai ' . $row->expires_at?->format('d/m/Y H:i') . '.');
    }
}
