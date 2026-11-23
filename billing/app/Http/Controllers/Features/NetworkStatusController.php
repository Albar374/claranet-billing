<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\NetworkStatus;
use Illuminate\Http\Request;

/**
 * STATUS LIVE Peta Jaringan — status online/offline massal pelanggan, agregat ODP
 * (suspect gangguan) & insiden aktif. Kontrak JSON: lihat App\Support\Features\NetworkStatus.
 * Permission: sama dengan Peta Jaringan (network-map.* → menu.access).
 */
class NetworkStatusController extends Controller
{
    public function status(Request $request)
    {
        return response()
            ->json(NetworkStatus::snapshot($request->boolean('fresh')))
            ->header('Cache-Control', 'no-store, private');
    }
}
