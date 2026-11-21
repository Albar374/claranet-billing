<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\SpeedBoost;
use App\Support\Features\Boost;
use App\Support\Features\BoostView;

/** Portal pelanggan: Speed Boost (daftar produk, beli dari saldo, boost aktif + sisa waktu, riwayat). */
class BoostPortalController extends Controller
{
    private function customer(): Customer
    {
        return Customer::with('package')->findOrFail(session('customer_portal_id'));
    }

    public function index()
    {
        // Fitur mati / tabel belum ada → halaman dianggap tidak ada (seperti Saldo).
        abort_unless(BoostView::available(), 404);
        $customer = $this->customer();

        $active   = Boost::active($customer);
        $products = Boost::products($customer)->map(fn (SpeedBoost $b) => [
            'boost'  => $b,
            // Saat boost aktif, alasan ditampilkan sekali di kartu boost aktif (bukan per produk).
            'reason' => $active ? 'Masih ada boost aktif.' : Boost::canBuy($customer, $b),
        ])->values();
        $history = CustomerBoost::with('boost')->where('customer_id', $customer->id)->latest('id')->limit(15)->get();

        return view('features.boost.portal.index', [
            'customer' => $customer,
            'active'   => $active?->loadMissing('boost'),
            'products' => $products,
            'history'  => $history,
            'balance'  => BoostView::balance($customer),
        ]);
    }

    /** $id bukan route-model binding: guard fitur dulu sebelum menyentuh tabel. */
    public function buy(string $id)
    {
        abort_unless(BoostView::available(), 404);
        $customer = $this->customer();

        $boost = BoostView::offered($customer, $id);
        if (!$boost) {
            return redirect()->route('pelanggan.boost')->with('error', 'Paket boost tidak tersedia untuk akun Anda.');
        }

        [$ok, $message] = BoostView::buy($customer, $boost, 'portal');

        return redirect()->route('pelanggan.boost')->with($ok ? 'success' : 'error', $message);
    }
}
