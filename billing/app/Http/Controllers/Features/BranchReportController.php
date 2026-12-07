<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Branch\BranchReport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/**
 * LAPORAN PER CABANG (/laporan-cabang) — baca-saja, permission branch-reports.index.
 * ?branch=<id> (0 = tanpa cabang) = drill-down: per area + tunggakan teratas.
 * Cakupan cabang mengikuti BranchAccess::effectiveIds (user terbatas hanya melihat cabangnya).
 * Ekspor (branch-reports.export) diblokir GuardNominalExport untuk user bersensor nominal.
 */
class BranchReportController extends Controller
{
    public function index(Request $request)
    {
        @set_time_limit(120);
        $user = $request->user();
        $enabled = BranchReport::enabled();
        $f = BranchReport::filters($request->all());
        $base = [
            'enabled'   => $enabled,
            'f'         => $f,
            'label'     => BranchReport::label($f),
            'periods'   => BranchReport::periodOptions(),
            'hideMoney' => BranchReport::hidesMoney($user),
        ];
        if (!$enabled) {
            return view('features.branch-report.index', $base);
        }

        $ids = BranchReport::scopeIds($user);
        if ($f['branch'] !== null) {
            abort_unless(BranchReport::canSeeBranch($ids, $f['branch']), 404);
        }

        $overview = $f['branch'] === null ? $f : array_merge($f, ['branch' => null]);
        $data = BranchReport::build($overview, $ids, 'branch');
        $drill = null;
        if ($f['branch'] !== null) {
            $canCustomers = BranchReport::canSeeCustomers($user);
            $drill = [
                'key'          => $f['branch'],
                'name'         => BranchReport::branchName($f['branch'], $ids),
                'zones'        => BranchReport::build($f, $ids, 'zone'),
                'canCustomers' => $canCustomers,
                'top'          => $canCustomers ? BranchReport::topUnpaid($f, $ids) : [],
            ];
        }

        $trend = BranchReport::trend($f, $ids);
        if ($base['hideMoney']) {
            // Sensor Nominal: seri uang tidak dikirim ke browser sama sekali (bukan sekadar disembunyikan).
            foreach ($trend['series'] as &$s) {
                foreach (BranchReport::MONEY_METRICS as $m) unset($s[$m]);
            }
            unset($s);
        }

        return view('features.branch-report.index', $base + [
            'rows'   => $data['rows'],
            'totals' => $data['totals'],
            'trend'  => $trend,
            'drill'  => $drill,
        ]);
    }

    /** Ekspor Excel: Per Cabang + Tren 12 Bulan (+ Per Area & Tunggakan Teratas bila ?branch=). */
    public function export(Request $request)
    {
        @set_time_limit(300);
        abort_unless(BranchReport::enabled(), 404);
        $user = $request->user();
        $f = BranchReport::filters($request->all());
        $ids = BranchReport::scopeIds($user);
        if ($f['branch'] !== null) {
            abort_unless(BranchReport::canSeeBranch($ids, $f['branch']), 404);
        }
        $hide = BranchReport::hidesMoney($user);
        $money = fn ($v) => $hide ? null : $v;

        $headings = ['Pelanggan Aktif', 'Pelanggan Baru', 'Berhenti', 'MRC', 'Tagihan Terbit (jml)', 'Tagihan Terbit (Rp)',
            'Terbayar (Rp)', 'Collection Rate (%)', 'Tunggakan (Rp)', 'Pelanggan Menunggak', 'Pelanggan Aktif Menunggak (%)',
            'Tiket Gangguan', 'Rata-rata Selesai (jam)'];
        $line = fn (array $r) => [$r['name'], $r['active'], $r['new'], $r['stopped'], $money($r['mrc']), $r['issued_count'],
            $money($r['issued_amount']), $money($r['paid_amount']), $r['collection_rate'], $money($r['arrears']),
            $r['arrears_customers'], $r['arrears_pct'], $r['tickets'], $r['avg_resolve_hours']];

        $overview = BranchReport::build(array_merge($f, ['branch' => null]), $ids, 'branch');
        $sheets = [new RowsExport('Per Cabang', array_merge(['Cabang'], $headings),
            array_map($line, array_merge($overview['rows'], [$overview['totals']])))];

        $trend = BranchReport::trend($f, $ids);
        $trendRows = [];
        foreach ($trend['series'] as $s) {
            foreach ($trend['months'] as $i => $m) {
                $trendRows[] = [$s['name'], $m, $money($s['issued'][$i]), $money($s['paid'][$i]), $s['collection'][$i], $s['new'][$i], $s['tickets'][$i]];
            }
        }
        $sheets[] = new RowsExport('Tren ' . BranchReport::TREND_MONTHS . ' Bulan',
            ['Cabang', 'Bulan', 'Tagihan Terbit (Rp)', 'Terbayar (Rp)', 'Collection Rate (%)', 'Pelanggan Baru', 'Tiket Gangguan'], $trendRows);

        if ($f['branch'] !== null) {
            $zones = BranchReport::build($f, $ids, 'zone');
            $sheets[] = new RowsExport('Per Area', array_merge(['Area'], $headings),
                array_map($line, array_merge($zones['rows'], [$zones['totals']])));
            if (BranchReport::canSeeCustomers($user)) {
                $sheets[] = new RowsExport('Tunggakan Teratas', ['ID Pelanggan', 'Nama', 'Area', 'Status', 'Tunggakan (Rp)', 'Jumlah Tagihan', 'Jatuh Tempo Terlama'],
                    array_map(fn ($c) => [$c['code'], $c['name'], $c['zone'], $c['status'], $money($c['amount']), $c['invoices'], $c['oldest_due']],
                        BranchReport::topUnpaid($f, $ids)));
            }
        }

        $file = 'laporan-cabang-' . preg_replace('/[^0-9A-Za-z-]+/', '', $f['from'] . '_' . $f['to'])
            . ($f['branch'] !== null ? '-cabang' . $f['branch'] : '') . '-' . now()->format('Ymd-His') . '.xlsx';
        return Excel::download(new class($sheets) implements WithMultipleSheets {
            public function __construct(private array $sheets) {}
            public function sheets(): array { return $this->sheets; }
        }, $file);
    }
}
