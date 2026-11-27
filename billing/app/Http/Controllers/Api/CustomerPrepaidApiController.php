<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PrepaidProduct;
use App\Support\Features\Prepaid\Prepaid;
use App\Support\Features\Prepaid\PrepaidException;
use App\Support\Features\Wallet;
use Illuminate\Http\Request;

/**
 * API aplikasi pelanggan (Sanctum): Paket Prabayar — kontrak C3.
 *   GET  /api/pelanggan/prabayar       → {success, enabled, is_prepaid, active, balance, products[]}
 *   POST /api/pelanggan/prabayar/beli  {product_id} → {success, message, active}
 *        saldo kurang → 422 {success:false, message:"Saldo kurang Rp X", shortfall}
 * Route: routes/features/prepaid_api.php.
 */
class CustomerPrepaidApiController extends Controller
{
    private function me(Request $request): ?Customer
    {
        $c = $request->user('customer');
        return $c instanceof Customer ? $c : null;
    }

    private function balance(Customer $c): int
    {
        try {
            return Wallet::ready(Prepaid::conn($c)) ? (int) round(Wallet::balance($c)) : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    public function show(Request $request)
    {
        if (!$c = $this->me($request)) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        $enabled = Prepaid::available(Prepaid::conn($c));
        $isPrepaid = $enabled && Prepaid::isPrepaid($c);
        $c->loadMissing('package');

        return response()->json([
            'success'    => true,
            'enabled'    => $enabled,
            'is_prepaid' => $isPrepaid,
            'active'     => $isPrepaid ? Prepaid::activeSummary($c) : null,
            'balance'    => $this->balance($c),
            'products'   => $isPrepaid
                ? Prepaid::products($c)->map(fn (PrepaidProduct $p) => Prepaid::productArray($p, $c))->values()
                : [],
        ]);
    }

    public function buy(Request $request)
    {
        if (!$c = $this->me($request)) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        if (!Prepaid::available(Prepaid::conn($c))) {
            return response()->json(['success' => false, 'enabled' => false, 'message' => 'Fitur Paket Prabayar belum tersedia.'], 404);
        }
        $data = $request->validate(['product_id' => 'required|integer']);
        if (!Prepaid::isPrepaid($c)) {
            return response()->json(['success' => false, 'message' => 'Akun Anda bukan pelanggan prabayar.'], 422);
        }
        $product = Prepaid::offered($c, $data['product_id']);
        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Paket prabayar tidak tersedia untuk akun Anda.'], 404);
        }

        try {
            Prepaid::purchase($c, $product, 'app');
        } catch (PrepaidException $e) {
            $body = ['success' => false, 'message' => $e->getMessage()];
            if ($e->shortfall > 0) $body['shortfall'] = $e->shortfall;
            return response()->json($body, 422);
        }

        $active = Prepaid::activeSummary($c);
        return response()->json([
            'success' => true,
            'message' => 'Paket ' . $product->name . ' aktif' . ($active ? ' sampai ' . \Carbon\Carbon::parse($active['expires_at'])->format('d/m/Y H:i') : '') . '.',
            'active'  => $active,
        ]);
    }
}
