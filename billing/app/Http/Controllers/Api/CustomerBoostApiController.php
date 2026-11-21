<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerBoost;
use App\Models\SpeedBoost;
use App\Support\Features\Boost;
use App\Support\Features\BoostView;
use Illuminate\Http\Request;

/** API aplikasi pelanggan (Sanctum): Speed Boost (fitur BOOST). Format JSON = BoostView::product/record. */
class CustomerBoostApiController extends Controller
{
    private function disabled()
    {
        return response()->json(['success' => false, 'enabled' => false, 'message' => 'Fitur Speed Boost belum tersedia.'], 404);
    }

    /** GET /api/pelanggan/boosts — saklar mati tetap 200 dengan enabled=false agar aplikasi cukup menyembunyikan menu. */
    public function index(Request $request)
    {
        $c = $request->user('customer');
        if (!BoostView::available($c->getConnectionName())) {
            return response()->json(['success' => true, 'enabled' => false, 'balance' => BoostView::balance($c), 'active' => null, 'products' => []]);
        }

        $active   = BoostView::activeFor($c);
        $products = Boost::products($c)->map(fn (SpeedBoost $b) => BoostView::product(
            $b, $active ? 'Masih ada boost aktif.' : Boost::canBuy($c, $b)
        ))->values();

        return response()->json([
            'success'  => true,
            'enabled'  => true,
            'balance'  => BoostView::balance($c),
            'active'   => $active ? BoostView::record($active) : null,
            'products' => $products,
        ]);
    }

    /** POST /api/pelanggan/boosts/{id}/buy */
    public function buy(Request $request, string $id)
    {
        $c = $request->user('customer');
        if (!BoostView::available($c->getConnectionName())) return $this->disabled();

        $boost = BoostView::offered($c, $id);
        if (!$boost) {
            return response()->json(['success' => false, 'message' => 'Paket boost tidak tersedia untuk akun Anda.'], 404);
        }

        [$ok, $message, $cb] = BoostView::buy($c, $boost, 'app');

        return response()->json([
            'success' => $ok,
            'message' => $message,
            'boost'   => $cb ? BoostView::record($cb->loadMissing('boost')) : null,
            'balance' => BoostView::balance($c),
        ], $ok ? 200 : 422);
    }

    /** GET /api/pelanggan/boosts/history?page= — 15 per halaman (meta paginasi sama dengan endpoint invoices). */
    public function history(Request $request)
    {
        $c = $request->user('customer');
        if (!BoostView::ready($c->getConnectionName())) {
            return response()->json(['success' => true, 'enabled' => false, 'data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 15]]);
        }

        $page = CustomerBoost::with('boost')->where('customer_id', $c->id)->latest('id')->paginate(15);

        return response()->json([
            'success' => true,
            'enabled' => BoostView::available($c->getConnectionName()),
            'data'    => collect($page->items())->map(fn (CustomerBoost $cb) => BoostView::record($cb))->values(),
            'meta'    => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
                'per_page'     => $page->perPage(),
            ],
        ]);
    }
}
