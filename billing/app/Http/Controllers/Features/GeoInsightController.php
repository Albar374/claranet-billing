<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Regional;
use App\Support\Features\GeoInsight\GeoInsight;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/**
 * PETA SEBARAN & HEATMAP (/peta-sebaran) — baca-saja, permission geo-insight.index.
 * Lapisan peta dikirim sebagai sel grid teragregasi (lihat GeoInsight, privasi); marker pelanggan
 * individual hanya lewat customers() untuk user ber-izin customers.index.
 */
class GeoInsightController extends Controller
{
    private function options(): array
    {
        $safe = function (callable $fn) {
            try { return $fn(); } catch (\Throwable) { return []; }
        };
        return [
            'zones'     => GeoInsight::zoneNames(),
            'regionals' => $safe(fn () => Schema::hasTable('regionals') ? Regional::orderBy('name')->pluck('name', 'id')->all() : []),
            'packages'  => $safe(fn () => Package::orderBy('name')->pluck('name', 'id')->all()),
            'periods'   => GeoInsight::periodOptions(),
        ];
    }

    public function index(Request $request)
    {
        @set_time_limit(120);
        $user = $request->user();
        $f = GeoInsight::filters($request->all());
        $full = GeoInsight::canSeeCustomers($user);
        $hideMoney = GeoInsight::hidesMoney($user);
        $data = GeoInsight::build($f);

        return view('features.geo-insight.index', $this->options() + [
            'f'            => $f,
            'cells'        => GeoInsight::presentCells($data['cells'], $data['deg'], $full, $hideMoney),
            'areas'        => $data['areas'],
            'totals'       => $data['totals'],
            'odps'         => $data['odps'],
            'ticketWindow' => $data['ticket_window'],
            'canCustomers' => $full,
            'hideMoney'    => $hideMoney,
            'company'      => GeoInsight::companyLabel(),
            'layer'        => array_key_exists((string) $request->input('layer'), GeoInsight::LAYERS) ? (string) $request->input('layer') : 'customers',
        ]);
    }

    /** Marker pelanggan individual (JSON) — hanya user ber-izin customers.index. */
    public function customers(Request $request)
    {
        abort_unless(GeoInsight::canSeeCustomers($request->user()), 403, 'Butuh akses menu Pelanggan.');
        return response()->json(GeoInsight::customerPoints(GeoInsight::filters($request->all())));
    }

    /**
     * Ekspor Excel: sheet "Per Area" + "Sel Grid" (tanpa identitas pelanggan; sel kecil disamarkan sama dengan peta).
     * Route geo-insight.export → diblokir GuardNominalExport untuk user bersensor nominal.
     */
    public function export(Request $request)
    {
        @set_time_limit(300);
        $user = $request->user();
        $f = GeoInsight::filters($request->all());
        $data = GeoInsight::build($f);
        $hideMoney = GeoInsight::hidesMoney($user);
        $money = fn ($v) => $hideMoney || $v === null ? null : $v;

        $areaRows = array_map(fn ($a) => [$a['name'], $a['customers'], $a['customers_total'], $a['with_coords'], $a['odps'], $a['ports'],
            $a['penetration_pct'], $money($a['revenue']), $money($a['arrears']), $a['arrears_customers'], $a['arrears_pct'],
            $a['tickets'], $a['tickets_per_100']], array_merge($data['areas'], [$data['totals']]));

        $cells = GeoInsight::presentCells($data['cells'], $data['deg'], GeoInsight::canSeeCustomers($user), $hideMoney);
        $cellRows = array_map(fn ($c) => [$c['lat'], $c['lng'], $c['customers'], $c['revenue'], $c['arrears'], $c['arrears_customers'],
            $c['tickets'], $c['demand'], $c['masked'] ? 'disamarkan (< ' . GeoInsight::K_MIN . ' pelanggan)' : null], $cells);

        $sheets = [
            new RowsExport('Per Area', ['Area', 'Pelanggan Aktif', 'Pelanggan (selain off permanen)', 'Ber-koordinat', 'ODP', 'Port ODP',
                'Penetrasi Port (%)', 'Pendapatan ' . $f['period'], 'Tunggakan', 'Pelanggan Menunggak', 'Menunggak (%)',
                'Gangguan ' . GeoInsight::TICKET_DAYS . ' Hari', 'Gangguan / 100 Pelanggan'], $areaRows),
            new RowsExport('Sel Grid ' . $f['cell'] . ' m', ['Lat Tengah', 'Lng Tengah', 'Pelanggan Aktif', 'Pendapatan', 'Tunggakan',
                'Pelanggan Menunggak', 'Gangguan', 'Permintaan Belum Tercover', 'Catatan'], $cellRows),
        ];
        $file = 'peta-sebaran-' . $f['period'] . '-' . now()->format('Ymd-His') . '.xlsx';
        return Excel::download(new class($sheets) implements WithMultipleSheets {
            public function __construct(private array $sheets) {}
            public function sheets(): array { return $this->sheets; }
        }, $file);
    }
}
