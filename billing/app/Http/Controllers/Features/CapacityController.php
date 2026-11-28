<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Capacity\Capacity;
use Illuminate\Http\Request;

/**
 * Halaman admin "Kapasitas Jaringan" (INFRASTRUKTUR): keterisian port ODP/ODC + permintaan belum tercover.
 * Permission: capacity.index (+ .edit untuk pengaturan). ODP/ODC bersama (mysql), pelanggan dijumlah A+B.
 */
class CapacityController extends Controller
{
    private const MENU = 'capacity.index';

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
