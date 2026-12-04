<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Api\StaffApiController;
use App\Http\Controllers\Controller;
use App\Models\Pop;
use App\Support\Features\Traffic\UplinkTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Facades\Excel;

/**
 * MONITORING TRAFIK UPLINK — dashboard baca-saja (menu MONITORING, permission traffic.index).
 * Data & perhitungan dari App\Support\Features\Traffic\UplinkTraffic (CONTRACT T, dikelola modul setup
 * traffic-setup.*); controller ini hanya menampilkan: ringkasan semua uplink, grafik per interface,
 * tampilan per POP, panel "Saran upgrade" dan ekspor Excel. Fitur mati → halaman info saja.
 */
class TrafficDashboardController extends Controller
{
    public const MENU = 'traffic.index';

    /** Rentang grafik: key => [jam, label, hari ringkasan]. */
    public const RANGES = [
        '24h' => [24, '24 Jam', 1],
        '7d'  => [168, '7 Hari', 7],
        '30d' => [720, '30 Hari', 30],
        '90d' => [2160, '90 Hari', 90],
    ];

    public const STATUS = [
        'ok'       => ['label' => 'Normal', 'cls' => 'bg-green-100 text-green-700', 'tone' => 'success', 'rank' => 1],
        'warn'     => ['label' => 'Waspada', 'cls' => 'bg-amber-100 text-amber-700', 'tone' => 'warning', 'rank' => 2],
        'critical' => ['label' => 'Kritis', 'cls' => 'bg-red-100 text-red-700', 'tone' => 'danger', 'rank' => 3],
        'unknown'  => ['label' => 'Belum ada data', 'cls' => 'bg-gray-100 text-gray-600', 'tone' => 'neutral', 'rank' => 0],
    ];

    /** Kapasitas uplink yang lazim dijual upstream (Mbps) — dasar saran upgrade. */
    public const CAPACITY_STEPS = [10, 20, 50, 100, 150, 200, 300, 400, 500, 750, 1000, 1500, 2000, 2500, 3000, 5000, 10000, 20000, 40000, 100000];

    /** Target utilisasi p95 setelah upgrade (%). */
    public const TARGET_PCT = 70;

    private const SUMMARY_DAYS = 30;
    private const EXPORT_CAP = 5000;

    // ── Helper publik (dipakai view, partial Laba per POP & modul aplikasi staf) ──

    public static function canView(): bool
    {
        $u = auth()->user();
        return $u && StaffApiController::canMenu($u, self::MENU);
    }

    public static function status(?string $s): array
    {
        return self::STATUS[$s] ?? self::STATUS['unknown'];
    }

    /** Format Mbps → "850,0 Mbps" / "1,25 Gbps". */
    public static function mbps(?float $v): string
    {
        if ($v === null) return '-';
        if (abs($v) >= 1000) return number_format($v / 1000, 2, ',', '.') . ' Gbps';
        return number_format($v, 1, ',', '.') . ' Mbps';
    }

    public static function pct(?float $v): string
    {
        return $v === null ? '-' : number_format($v, 1, ',', '.') . '%';
    }

    /**
     * Saran upgrade dari ringkasan CONTRACT T.
     * Proyeksi 6 bulan = p95 + max(0, tren/bulan) × 6; kapasitas saran = langkah standar terkecil yang membuat
     * proyeksi ≤ TARGET_PCT. Perlu upgrade bila status warn/critical, utilisasi p95 ≥ TARGET_PCT, atau penuh ≤ 180 hari.
     *
     * @return array{needed:bool, recommended_mbps:?int, projected_mbps:float, reasons:string[]}|null null = kapasitas belum diisi
     */
    public static function advice(array $s): ?array
    {
        $cap = isset($s['capacity_mbps']) && $s['capacity_mbps'] > 0 ? (float) $s['capacity_mbps'] : null;
        if ($cap === null) return null;
        $p95 = (float) ($s['p95_mbps'] ?? 0);
        $trend = (float) ($s['trend_mbps_per_month'] ?? 0);
        $util = $s['utilization_p95_pct'] ?? ($cap > 0 ? $p95 / $cap * 100 : null);
        $days = $s['days_to_full'] ?? null;
        $projected = round($p95 + max(0.0, $trend) * 6, 1);

        $reasons = [];
        if (in_array($s['status'] ?? null, ['warn', 'critical'], true)) $reasons[] = 'Status ' . self::status($s['status'])['label'];
        if ($util !== null && $util >= self::TARGET_PCT) $reasons[] = 'p95 ' . self::pct((float) $util) . ' dari kapasitas';
        if ($days !== null && $days <= 180) $reasons[] = $days <= 0 ? 'Sudah menyentuh kapasitas' : 'Diperkirakan penuh ±' . $days . ' hari lagi';
        $needed = $reasons !== [];

        $need = max($projected, $p95) * 100 / self::TARGET_PCT;
        $rec = null;
        if ($needed) {
            foreach (self::CAPACITY_STEPS as $step) {
                if ($step > $cap && $step >= $need) { $rec = $step; break; }
            }
            $rec ??= (int) (ceil(max($need, $cap + 1) / 100) * 100);
        }

        return ['needed' => $needed, 'recommended_mbps' => $rec, 'projected_mbps' => $projected, 'reasons' => $reasons];
    }

    /** Laju terakhir (15 menit terakhir) dari series raw. */
    public static function current(int $interfaceId): ?array
    {
        try {
            $pts = UplinkTraffic::series($interfaceId, now()->subMinutes(15), now());
        } catch (\Throwable) {
            return null;
        }
        $last = $pts ? end($pts) : null;
        if (!$last) return null;
        return [
            't'       => $last['t'] ?? null,
            'rx_mbps' => round(((int) ($last['rx_bps'] ?? 0)) / 1e6, 1),
            'tx_mbps' => round(((int) ($last['tx_bps'] ?? 0)) / 1e6, 1),
        ];
    }

    /**
     * Baris ringkasan per interface (dipakai overview, POP, ekspor, partial Laba per POP).
     * @return array<int, array{iface:mixed, summary:array, current:?array, advice:?array}>
     */
    public static function rows(?int $popId = null, int $days = self::SUMMARY_DAYS, bool $withCurrent = true): array
    {
        $rows = [];
        foreach (UplinkTraffic::interfaces($popId) as $iface) {
            try {
                $s = UplinkTraffic::summary((int) $iface->id, $days);
            } catch (\Throwable) {
                $s = [];
            }
            $s += ['capacity_mbps' => $iface->capacity_mbps ?? null, 'peak_mbps' => 0.0, 'p95_mbps' => 0.0, 'avg_mbps' => 0.0,
                'utilization_p95_pct' => null, 'trend_mbps_per_month' => 0.0, 'days_to_full' => null, 'status' => 'unknown'];
            $rows[] = [
                'iface'   => $iface,
                'summary' => $s,
                'current' => $withCurrent ? self::current((int) $iface->id) : null,
                'advice'  => self::advice($s),
            ];
        }
        return $rows;
    }

    /** Agregat per POP dari rows(). */
    public static function popGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $pop = $r['iface']->pop ?? null;
            $key = $pop ? (int) $pop->id : 0;
            $g = $groups[$key] ?? ['pop_id' => $pop?->id, 'name' => $pop?->name ?? 'Tanpa POP', 'count' => 0,
                'capacity' => 0.0, 'p95' => 0.0, 'peak' => 0.0, 'status' => 'unknown', 'min_days' => null];
            $s = $r['summary'];
            $g['count']++;
            $g['capacity'] += (float) ($s['capacity_mbps'] ?? 0);
            $g['p95'] += (float) ($s['p95_mbps'] ?? 0);
            $g['peak'] = max($g['peak'], (float) ($s['peak_mbps'] ?? 0));
            if (self::status($s['status'])['rank'] > self::status($g['status'])['rank']) $g['status'] = $s['status'];
            if (($s['days_to_full'] ?? null) !== null) $g['min_days'] = $g['min_days'] === null ? (int) $s['days_to_full'] : min($g['min_days'], (int) $s['days_to_full']);
            $groups[$key] = $g;
        }
        uasort($groups, fn ($a, $b) => [self::status($b['status'])['rank'], $a['name']] <=> [self::status($a['status'])['rank'], $b['name']]);
        return array_values($groups);
    }

    // ── Halaman ──────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $enabled = UplinkTraffic::enabled();
        $data = ['enabled' => $enabled, 'setupUrl' => Route::has('traffic-setup.index') ? route('traffic-setup.index') : null];
        if (!$enabled) return view('features.traffic.dashboard.index', $data);

        $popId = $request->filled('pop') ? (int) $request->input('pop') : null;
        $statusFilter = array_key_exists((string) $request->input('status'), self::STATUS) ? (string) $request->input('status') : null;

        $all = self::rows($popId);
        $rows = $statusFilter ? array_values(array_filter($all, fn ($r) => ($r['summary']['status'] ?? 'unknown') === $statusFilter)) : $all;
        usort($rows, fn ($a, $b) => [self::status($b['summary']['status'])['rank'], (float) ($b['summary']['utilization_p95_pct'] ?? -1)]
            <=> [self::status($a['summary']['status'])['rank'], (float) ($a['summary']['utilization_p95_pct'] ?? -1)]);

        $upgrades = array_values(array_filter($all, fn ($r) => $r['advice']['needed'] ?? false));
        usort($upgrades, fn ($a, $b) => ($a['summary']['days_to_full'] ?? PHP_INT_MAX) <=> ($b['summary']['days_to_full'] ?? PHP_INT_MAX));

        $counts = ['total' => count($all)];
        foreach (array_keys(self::STATUS) as $k) $counts[$k] = count(array_filter($all, fn ($r) => ($r['summary']['status'] ?? 'unknown') === $k));

        return view('features.traffic.dashboard.index', $data + [
            'rows'         => $rows,
            'upgrades'     => $upgrades,
            'pops'         => self::popGroups($all),
            'counts'       => $counts,
            'capacity'     => array_sum(array_map(fn ($r) => (float) ($r['summary']['capacity_mbps'] ?? 0), $all)),
            'currentRx'    => array_sum(array_map(fn ($r) => (float) ($r['current']['rx_mbps'] ?? 0), $all)),
            'currentTx'    => array_sum(array_map(fn ($r) => (float) ($r['current']['tx_mbps'] ?? 0), $all)),
            'popOptions'   => Pop::query()->orderBy('name')->get(['id', 'name']),
            'popId'        => $popId,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function show(Request $request, int $interface)
    {
        if (!UplinkTraffic::enabled()) return redirect()->route('traffic.index');
        $iface = UplinkTraffic::interfaces()->firstWhere('id', $interface);
        abort_unless($iface, 404);

        $range = array_key_exists((string) $request->input('range'), self::RANGES) ? (string) $request->input('range') : '24h';
        [$hours, , $days] = self::RANGES[$range];
        $to = Carbon::now();
        $from = $to->copy()->subHours($hours);

        $series = UplinkTraffic::series((int) $iface->id, $from, $to);
        $summary = UplinkTraffic::summary((int) $iface->id, $days);
        $summary30 = $days === self::SUMMARY_DAYS ? $summary : UplinkTraffic::summary((int) $iface->id, self::SUMMARY_DAYS);

        return view('features.traffic.dashboard.show', [
            'iface'   => $iface,
            'range'   => $range,
            'series'  => $this->chartPoints($series),
            'summary' => $summary,
            'advice'  => self::advice($summary30),
            'summary30' => $summary30,
            'current' => self::current((int) $iface->id),
            'profitUrl' => $this->profitUrl($iface->pop_id ?? null),
        ]);
    }

    public function pop(Request $request, int $pop)
    {
        if (!UplinkTraffic::enabled()) return redirect()->route('traffic.index');
        $popModel = Pop::query()->findOrFail($pop);

        $range = array_key_exists((string) $request->input('range'), self::RANGES) ? (string) $request->input('range') : '7d';
        [$hours, , $days] = self::RANGES[$range];
        $to = Carbon::now();
        $from = $to->copy()->subHours($hours);

        $rows = self::rows($popModel->id, $days);
        // Grafik gabungan: jumlahkan rx/tx semua uplink POP per titik waktu (raw ≤48 jam / per jam di atasnya).
        $sum = [];
        foreach ($rows as $r) {
            foreach (UplinkTraffic::series((int) $r['iface']->id, $from, $to) as $p) {
                $t = (string) ($p['t'] ?? '');
                if ($t === '') continue;
                $sum[$t] ??= ['t' => $t, 'rx_bps' => 0, 'tx_bps' => 0];
                $sum[$t]['rx_bps'] += (int) ($p['rx_bps'] ?? 0);
                $sum[$t]['tx_bps'] += (int) ($p['tx_bps'] ?? 0);
            }
        }
        ksort($sum);

        return view('features.traffic.dashboard.pop', [
            'pop'       => $popModel,
            'range'     => $range,
            'rows'      => $rows,
            'series'    => $this->chartPoints(array_values($sum)),
            'capacity'  => array_sum(array_map(fn ($r) => (float) ($r['summary']['capacity_mbps'] ?? 0), $rows)),
            'profitUrl' => $this->profitUrl($popModel->id),
        ]);
    }

    /**
     * Ekspor Excel ringkasan 30 hari semua uplink (filter POP/status sama dengan halaman).
     * Route traffic.export → permission traffic.index (GuardNominalExport tetap berlaku untuk user bersensor).
     */
    public function export(Request $request)
    {
        if (!UplinkTraffic::enabled()) return back()->with('error', 'Monitoring Trafik Uplink sedang nonaktif.');
        @set_time_limit(300);
        $popId = $request->filled('pop') ? (int) $request->input('pop') : null;
        $statusFilter = array_key_exists((string) $request->input('status'), self::STATUS) ? (string) $request->input('status') : null;

        $out = [];
        foreach (self::rows($popId, self::SUMMARY_DAYS, false) as $r) {
            $s = $r['summary'];
            if ($statusFilter && ($s['status'] ?? 'unknown') !== $statusFilter) continue;
            $i = $r['iface'];
            $a = $r['advice'];
            $out[] = [
                $i->label ?: $i->interface_name, $i->router->name ?? null, $i->interface_name, $i->pop->name ?? null,
                $s['capacity_mbps'] ?? null, round((float) $s['avg_mbps'], 1), round((float) $s['p95_mbps'], 1), round((float) $s['peak_mbps'], 1),
                $s['utilization_p95_pct'] !== null ? round((float) $s['utilization_p95_pct'], 1) : null,
                round((float) $s['trend_mbps_per_month'], 1), $s['days_to_full'],
                self::status($s['status'])['label'],
                $a === null ? 'Kapasitas belum diisi' : ($a['needed'] ? 'Upgrade ke ' . $a['recommended_mbps'] . ' Mbps' : 'Belum perlu'),
                $a ? implode('; ', $a['reasons']) : null,
            ];
            if (count($out) >= self::EXPORT_CAP) break;
        }

        return Excel::download(new RowsExport('Trafik Uplink 30 Hari', ['Uplink', 'Router', 'Interface', 'POP', 'Kapasitas (Mbps)',
            'Rata-rata (Mbps)', 'p95 (Mbps)', 'Puncak (Mbps)', 'Utilisasi p95 (%)', 'Tren (Mbps/bulan)', 'Perkiraan Penuh (hari)',
            'Status', 'Saran', 'Alasan'], $out), 'trafik-uplink-' . now()->format('Ymd-His') . '.xlsx');
    }

    // ── Internal ─────────────────────────────────────────────────────────────

    /** Series CONTRACT T → titik grafik dalam Mbps (label waktu diformat di JS). */
    private function chartPoints(array $series): array
    {
        return array_map(fn ($p) => [
            't'  => (string) ($p['t'] ?? ''),
            'rx' => round(((int) ($p['rx_bps'] ?? 0)) / 1e6, 2),
            'tx' => round(((int) ($p['tx_bps'] ?? 0)) / 1e6, 2),
        ], $series);
    }

    private function profitUrl(?int $popId): ?string
    {
        $u = auth()->user();
        if (!$popId || !Route::has('profit.show') || !$u || !StaffApiController::canMenu($u, 'profit.index')) return null;
        return route('profit.show', ['dimension' => 'pop', 'entity' => $popId]);
    }

}
