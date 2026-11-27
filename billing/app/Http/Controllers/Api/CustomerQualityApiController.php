<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Features\Quality\ConnectionQuality;
use Illuminate\Http\Request;

/**
 * API aplikasi pelanggan: Kualitas Koneksi (kontrak C1).
 *   GET /api/pelanggan/kualitas — status, skor, putus 7 hari, uptime, pemakaian 7 hari, tips, insiden.
 * Route: routes/features/quality_api.php. Fitur mati → {"success":true,"enabled":false}.
 */
class CustomerQualityApiController extends Controller
{
    public function show(Request $request)
    {
        $c = $request->user('customer');
        if (!$c instanceof Customer) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        try {
            return response()->json(ConnectionQuality::apiPayload($c));
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['success' => true, 'enabled' => false]);
        }
    }
}
