<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyException;

/** Portal pelanggan: Poin Loyalitas (saldo poin, akan hangus, aturan, hadiah + tukar, riwayat). */
class LoyaltyPortalController extends Controller
{
    private function customer(): Customer
    {
        $c = Customer::findOrFail(session('customer_portal_id'));
        // Fitur mati / tabel belum ada / pelanggan tidak ikut program → halaman dianggap tidak ada.
        abort_unless(Loyalty::available(Loyalty::conn($c)) && Loyalty::eligible($c), 404);
        return $c;
    }

    public function index()
    {
        $customer = $this->customer();
        $conn = Loyalty::conn($customer);
        return view('features.loyalty.portal.index', [
            'customer' => $customer,
            'balance'  => Loyalty::balance($customer),
            'expiring' => Loyalty::expiring($customer),
            'rewards'  => Loyalty::rewards($conn),
            'history'  => Loyalty::history($customer, 30),
            'rules'    => Loyalty::rules(),
        ]);
    }

    /** $id bukan route-model binding: guard fitur dulu sebelum menyentuh tabel. */
    public function redeem(string $id)
    {
        $customer = $this->customer();
        try {
            $res = Loyalty::redeem($customer, (int) $id, 'portal');
        } catch (LoyaltyException $e) {
            return redirect()->route('pelanggan.loyalty')->with('error', $e->getMessage());
        }
        return redirect()->route('pelanggan.loyalty')->with('success', $res['message'] . ' Sisa poin: ' . Loyalty::fmt((int) $res['balance']) . '.');
    }
}
