<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\FupException;
use Illuminate\Http\Request;

/**
 * API aplikasi pelanggan (Sanctum): FUP & Night Boost — kontrak C1.
 *   GET  /api/pelanggan/fup         → {success, enabled, has_fup, period, quota_gb, used_gb, extra_gb, throttled,
 *                                      normal_speed, throttle_speed, night, topups[]}; mati → {success, enabled:false}
 *   POST /api/pelanggan/fup/topup   {topup_id} → {success, message, fup}
 *        saldo kurang → 422 {success:false, message:"Saldo kurang Rp X", shortfall}
 * Route: routes/features/fup_api.php.
 */
class CustomerFupApiController extends Controller
{
    private function me(Request $request): ?Customer
    {
        $c = $request->user('customer');
        return $c instanceof Customer ? $c : null;
    }

    public function show(Request $request)
    {
        if (!$c = $this->me($request)) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        return response()->json(['success' => true] + Fup::status($c));
    }

    public function topup(Request $request)
    {
        if (!$c = $this->me($request)) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        if (!Fup::available(Fup::conn($c))) {
            return response()->json(['success' => false, 'enabled' => false, 'message' => 'Fitur FUP belum tersedia.'], 404);
        }
        $data = $request->validate(['topup_id' => 'required|integer']);
        $topup = Fup::offered($c, $data['topup_id']);
        if (!$topup) {
            return response()->json(['success' => false, 'message' => 'Tambahan kuota tidak tersedia untuk paket Anda.'], 404);
        }

        try {
            $row = Fup::purchase($c, $topup, 'app');
        } catch (FupException $e) {
            $body = ['success' => false, 'message' => $e->getMessage()];
            if ($e->shortfall > 0) $body['shortfall'] = $e->shortfall;
            return response()->json($body, 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Tambahan kuota ' . Fup::gbLabel((float) $row->gb) . ' aktif sampai ' . $row->expires_at?->format('d/m/Y H:i') . '.',
            'fup'     => ['success' => true] + Fup::status($c->fresh() ?? $c),
        ]);
    }
}
