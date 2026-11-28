<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Ipam\Ipam;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Halaman admin "IPAM" (MIKROTIK). Baca-saja: pemakaian IP Pool, daftar IP statis, konflik.
 * Permission: ipam.index (+ .edit untuk pengaturan). Data per perusahaan aktif (koneksi default).
 */
class IpamController extends Controller
{
    private const MENU = 'ipam.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        $enabled = Ipam::enabled();
        $data = ['enabled' => $enabled, 'settings' => Ipam::settings(), 'canEdit' => $this->canEdit()];
        if (!$enabled) return view('features.ipam.index', $data);

        Ipam::flush();
        $tab = in_array($request->input('tab'), ['pools', 'static', 'conflicts', 'outside'], true) ? $request->input('tab') : 'pools';
        $type = in_array($request->input('type'), ['static', 'pppoe'], true) ? $request->input('type') : null;

        $conflicts = Ipam::conflicts();
        $outside = Ipam::outsidePool();
        $mismatch = Ipam::poolMismatch();

        $static = null;
        if ($tab === 'static') {
            $all = Ipam::staticList(null, $request->input('q'), $type);
            $page = max(1, (int) $request->input('page', 1));
            $static = new LengthAwarePaginator(array_slice($all, ($page - 1) * 50, 50), count($all), 50, $page,
                ['path' => $request->url(), 'query' => $request->query()]);
        }

        return view('features.ipam.index', $data + [
            'tab'       => $tab,
            'type'      => $type,
            'summary'   => Ipam::summary(),
            'pools'     => Ipam::poolUsage(),
            'static'    => $static,
            'conflicts' => $conflicts,
            'outside'   => $outside,
            'mismatch'  => $mismatch,
            'radius'    => Ipam::radiusEnabled(),
        ]);
    }

    public function pool(Request $request, int $pool)
    {
        abort_unless(Ipam::enabled(), 404);
        Ipam::flush();
        $map = Ipam::poolMap($pool);
        abort_unless($map['pool'], 404);
        $filter = in_array($request->input('status'), ['static', 'live', 'free', 'conflict'], true) ? $request->input('status') : null;
        $rows = $map['rows'];
        if ($filter === 'conflict') {
            $rows = array_values(array_filter($rows, fn ($r) => $r['conflict']));
        } elseif ($filter) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['status'] === $filter));
        }
        $usage = collect(Ipam::poolUsage())->firstWhere('id', $pool);

        return view('features.ipam.pool', [
            'pool'      => $map['pool'],
            'usage'     => $usage,
            'rows'      => $rows,
            'counts'    => $map['counts'],
            'truncated' => $map['truncated'],
            'filter'    => $filter,
            'radius'    => Ipam::radiusEnabled(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'ipam_enabled'  => 'nullable|boolean',
            'ipam_warn_pct' => 'required|integer|min:1|max:100',
        ]);
        Ipam::saveSettings($data);
        return back()->with('success', 'Pengaturan IPAM disimpan.');
    }
}
