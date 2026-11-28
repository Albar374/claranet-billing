<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyException;
use Illuminate\Http\Request;

/**
 * API aplikasi pelanggan (Sanctum): Poin Loyalitas — kontrak C2.
 *   GET  /api/pelanggan/poin        → {success, enabled, balance, expiring, history[], rewards[], rules[]}
 *                                     fitur mati → {success:true, enabled:false}
 *   POST /api/pelanggan/poin/tukar  {reward_id} → {success, message, balance}
 *        poin kurang → 422 {success:false, message:"Poin kurang X"}
 * Route: routes/features/loyalty_api.php.
 */
class CustomerLoyaltyApiController extends Controller
{
    private function me(Request $request): ?Customer
    {
        $c = $request->user('customer');
        return $c instanceof Customer ? $c : null;
    }

    private function on(Customer $c): bool
    {
        return Loyalty::available(Loyalty::conn($c)) && Loyalty::eligible($c);
    }

    public function show(Request $request)
    {
        if (!$c = $this->me($request)) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        if (!$this->on($c)) return response()->json(['success' => true, 'enabled' => false]);
        return response()->json(Loyalty::summary($c));
    }

    public function redeem(Request $request)
    {
        if (!$c = $this->me($request)) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        if (!$this->on($c)) {
            return response()->json(['success' => false, 'enabled' => false, 'message' => 'Fitur Poin Loyalitas belum tersedia.'], 404);
        }
        $data = $request->validate(['reward_id' => 'required|integer']);

        try {
            $res = Loyalty::redeem($c, (int) $data['reward_id'], 'app');
        } catch (LoyaltyException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $res['message'],
            'balance' => (int) $res['balance'],
        ]);
    }
}
