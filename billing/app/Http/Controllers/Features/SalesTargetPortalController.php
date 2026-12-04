<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\SalesTarget\SalesPerformance;
use Illuminate\Http\Request;

/**
 * Portal sales → "Target Saya": capaian bulan pilihan vs target milik sales login (master Sales lewat user_id / nama),
 * funnel lead, tren 6 bulan, daftar pelanggan baru. Hanya baca. Saklar sales_target_enabled.
 */
class SalesTargetPortalController extends Controller
{
    public function index(Request $request)
    {
        $enabled = SalesPerformance::available();
        $period = SalesPerformance::normalizePeriod((string) $request->input('period', ''));
        $sales = $enabled ? SalesPerformance::salesForUser($request->user()) : null;
        $detail = $sales ? SalesPerformance::salesDetail($sales, $period) : null;
        $periods = SalesPerformance::periodOptions(12, 0);
        if (!isset($periods[$period])) $periods = [$period => SalesPerformance::periodLabel($period)] + $periods;

        return view('features.sales_target.portal', compact('enabled', 'period', 'sales', 'detail', 'periods'));
    }
}
