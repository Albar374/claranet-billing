<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Capacity\Capacity;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Halaman admin "Kapasitas Jaringan" (INFRASTRUKTUR): keterisian port ODP/ODC + permintaan belum tercover.
 * Permission: capacity.index (+ .edit untuk pengaturan). ODP/ODC bersama (mysql), pelanggan dijumlah A+B.
 */
class CapacityController extends Controller
{
    private const MENU = 'capacity.index';
    private const EXPORT_CAP = 50000;

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        $enabled = Capacity::enabled();
        $data = ['enabled' => $enabled, 'settings' => Capacity::settings(), 'canEdit' => $this->canEdit(), 'ready' => Capacity::ready()];
        if (!$enabled) return view('features.capacity.index', $data);

        Capacity::flush();
        $tab = in_array($request->input('tab'), ['odp', 'odc', 'demand'], true) ? $request->input('tab') : 'odp';
        $level = in_array($request->input('level'), array_keys(Capacity::LEVELS), true) ? $request->input('level') : null;
        $q = mb_strtolower(trim((string) $request->input('q')));

        $odps = Capacity::odps();
        $odcs = Capacity::odcs();
        $summary = Capacity::summary($odps, $odcs);

        $filter = function (array $list) use ($level, $q) {
            return array_values(array_filter($list, function ($r) use ($level, $q) {
                if ($level && $r['level'] !== $level) return false;
                if ($q !== '' && !str_contains(mb_strtolower($r['name'] . ' ' . ($r['address'] ?? '') . ' ' . ($r['odc'] ?? '')), $q)) return false;
                return true;
            }));
        };

        $uncovered = $tab === 'demand' ? Capacity::uncoveredDemand($odps) : [];

        return view('features.capacity.index', $data + [
            'tab'       => $tab,
            'level'     => $level,
            'q'         => $request->input('q'),
            'summary'   => $summary,
            'odps'      => $tab === 'odp' ? array_slice($filter($odps), 0, 500) : [],
            'odcs'      => $tab === 'odc' ? $filter($odcs) : [],
            'uncovered' => $uncovered,
            'hints'     => $tab === 'demand' ? Capacity::expansionHints($uncovered) : [],
        ]);
    }

    /**
     * Ekspor Excel tab yang sedang dibuka — filter sama dengan halaman (tab, level, q), tanpa batas 500 baris tampilan.
     * tab=demand → 2 sheet: "Area Ekspansi" (petunjuk per area ±500 m) + "Permintaan Belum Tercover".
     * Route capacity.export → permission capacity.index; diblokir GuardNominalExport untuk user bersensor.
     */
    public function export(Request $request)
    {
        if (!Capacity::enabled()) return back()->with('error', 'Kapasitas Jaringan sedang nonaktif.');
        @set_time_limit(300);
        Capacity::flush();
        $tab = in_array($request->input('tab'), ['odp', 'odc', 'demand'], true) ? $request->input('tab') : 'odp';
        $level = in_array($request->input('level'), array_keys(Capacity::LEVELS), true) ? $request->input('level') : null;
        $q = mb_strtolower(trim((string) $request->input('q')));
        $label = fn ($lv) => Capacity::LEVELS[$lv]['label'] ?? $lv;
        $filter = fn (array $list) => array_slice(array_values(array_filter($list, function ($r) use ($level, $q) {
            if ($level && $r['level'] !== $level) return false;
            if ($q !== '' && !str_contains(mb_strtolower($r['name'] . ' ' . ($r['address'] ?? '') . ' ' . ($r['odc'] ?? '')), $q)) return false;
            return true;
        })), 0, self::EXPORT_CAP);
        $file = 'kapasitas-' . $tab . '-' . now()->format('Ymd-His') . '.xlsx';

        if ($tab === 'odc') {
            $rows = array_map(fn ($c) => [$c['name'], $c['address'], $c['capacity'], $c['used'], $c['free'], $c['pct'],
                $label($c['level']), $c['odp_ports'], $c['customers']], $filter(Capacity::odcs()));
            return Excel::download(new RowsExport('Kapasitas ODC', ['ODC', 'Alamat', 'Kapasitas Port', 'Port Terpakai (ODP)',
                'Port Kosong', 'Terpakai (%)', 'Status', 'Total Port ODP', 'Pelanggan'], $rows), $file);
        }

        if ($tab === 'demand') {
            $odps = Capacity::odps();
            $uncovered = Capacity::uncoveredDemand($odps);
            $reasons = ['full' => 'ODP terdekat penuh', 'far' => 'Jauh dari ODP'];
            $hints = array_map(fn ($h) => [$h['lat'], $h['lng'], $h['count'], $h['full'], $h['far'],
                $h['nearest']['name'] ?? null, isset($h['nearest']['distance']) ? (int) $h['nearest']['distance'] : null,
                $h['hint'], $h['maps']], Capacity::expansionHints($uncovered, 1000));
            $points = array_map(fn ($p) => [$p['source'] === 'request' ? 'Request pemasangan' : 'Calon pelanggan', $p['name'],
                $p['date'] ? \Illuminate\Support\Carbon::parse($p['date'])->format('Y-m-d H:i') : null, $p['lat'], $p['lng'],
                $reasons[$p['reason']] ?? $p['reason'], $p['nearest']['name'] ?? null, $p['nearest']['distance'] ?? null,
                $p['nearest_free']['name'] ?? null, $p['nearest_free']['distance'] ?? null],
                array_slice($uncovered, 0, self::EXPORT_CAP));
            $sheets = [
                new RowsExport('Area Ekspansi', ['Latitude', 'Longitude', 'Jumlah Permintaan', 'Dekat ODP Penuh', 'Jauh dari ODP',
                    'ODP Terdekat', 'Jarak ODP Terdekat (m)', 'Petunjuk', 'Google Maps'], $hints),
                new RowsExport('Belum Tercover', ['Sumber', 'Nama', 'Tanggal', 'Latitude', 'Longitude', 'Alasan',
                    'ODP Terdekat', 'Jarak (m)', 'ODP Ber-port Kosong Terdekat', 'Jarak Port Kosong (m)'], $points),
            ];
            return Excel::download(new class($sheets) implements WithMultipleSheets {
                public function __construct(private array $sheets) {}
                public function sheets(): array { return $this->sheets; }
            }, $file);
        }

        $rows = array_map(fn ($o) => [$o['name'], $o['address'], $o['odc'], $o['zone'], $o['lat'], $o['lng'], $o['capacity'],
            $o['used'], $o['free'], $o['pct'], $label($o['level'])], $filter(Capacity::odps()));
        return Excel::download(new RowsExport('Kapasitas ODP', ['ODP', 'Alamat', 'ODC', 'Zona', 'Latitude', 'Longitude',
            'Kapasitas Port', 'Port Terpakai', 'Port Kosong', 'Terpakai (%)', 'Status'], $rows), $file);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'capacity_enabled'        => 'nullable|boolean',
            'capacity_notify_enabled' => 'nullable|boolean',
            'capacity_warn_pct'       => 'required|integer|min:1|max:100',
            'capacity_demand_days'    => 'required|integer|min:1|max:3650',
        ]);
        Capacity::saveSettings($data);
        return back()->with('success', 'Pengaturan Kapasitas Jaringan disimpan.');
    }
}
