<?php

namespace App\Http\Controllers\Features;

use App\Exports\ChurnRiskExport;
use App\Http\Controllers\Controller;
use App\Services\Analytics\AnalyticsQuery;
use App\Services\Analytics\ChurnService;
use App\Services\Analytics\RevenueForecastService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Laporan → Analitik Bisnis: prediksi churn (berbasis aturan) + proyeksi pendapatan.
 * Permission: analytics.index (menu.access). Konteks perusahaan = koneksi default request.
 * Sensor Nominal (User::hidesNominal): nominal TIDAK dikirim ke browser (bukan hanya disamarkan),
 * ekspor diblokir GuardNominalExport (nama route berakhiran .export).
 */
class BusinessAnalyticsController extends Controller
{
    private const PER_PAGE = 25;

    /** Cakupan yang boleh dipilih: pelanggan mitra hanya untuk yang boleh melihat pendapatan mitra. */
    private function scope(Request $request): string
    {
        $s = (string) $request->input('scope', 'isp');
        if (!array_key_exists($s, AnalyticsQuery::SCOPES)) return 'isp';
        if ($s !== 'isp' && !(function_exists('can_see_mitra_revenue') && can_see_mitra_revenue())) return 'isp';
        return $s;
    }

    private function level(Request $request): ?string
    {
        $l = (string) $request->input('level', '');
        return array_key_exists($l, ChurnService::LEVELS) ? $l : null;
    }

    public function index(Request $request)
    {
        $scope = $this->scope($request);
        $level = $this->level($request);
        $churn = new ChurnService(null, $scope);
        $revenue = new RevenueForecastService(null, $scope);

        if ($request->boolean('refresh')) {
            $churn->forget();
            $revenue->forget();
        }

        $data = $churn->compute();
        $report = $revenue->report();

        $rows = $churn->rows($level);
        $q = trim((string) $request->input('q', ''));
        $page = max(1, (int) $request->input('page', 1));

        if ($q !== '') {
            // Cari nama / ID pelanggan: cocokkan id di DB lalu saring baris (tetap 1 query).
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
            $ids = \Illuminate\Support\Facades\DB::table('customers')
                ->whereIn('id', array_column($rows, 'id') ?: [0])
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('customer_id', 'like', $like))
                ->pluck('id')->flip();
            $rows = array_values(array_filter($rows, fn ($r) => isset($ids[$r['id']])));
        }

        $slice = $churn->hydrate(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE));
        $paginator = new LengthAwarePaginator($slice, count($rows), self::PER_PAGE, $page, [
            'path' => $request->url(), 'query' => $request->except(['page', 'refresh']),
        ]);

        $user = $request->user();
        $hide = (bool) ($user && method_exists($user, 'hidesNominal') && $user->hidesNominal());

        return view('analytics.index', [
            'scope'       => $scope,
            'scopes'      => (function_exists('can_see_mitra_revenue') && can_see_mitra_revenue())
                                ? AnalyticsQuery::SCOPES : ['isp' => AnalyticsQuery::SCOPES['isp']],
            'level'       => $level,
            'q'           => $q,
            'churn'       => $data,
            'report'      => $report,
            'risky'       => $paginator,
            'hideNominal' => $hide,
        ]);
    }

    /** Ekspor Excel daftar pelanggan berisiko (filter level/cakupan sama dengan halaman). */
    public function export(Request $request)
    {
        $scope = $this->scope($request);
        $level = $this->level($request);
        $churn = new ChurnService(null, $scope);
        $rows = $churn->rows($level);
        // Ekspor dibatasi agar tetap ringan di data besar (urut skor tertinggi).
        $rows = $churn->hydrate(array_slice($rows, 0, 5000));

        $name = 'analitik-churn-' . ($level ?: 'semua') . '-' . now()->format('Ymd-His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(new ChurnRiskExport($rows), $name);
    }
}
