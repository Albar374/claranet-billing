<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Ipam\Ipam;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Halaman admin "IPAM" (MIKROTIK). Baca-saja: pemakaian IP Pool, daftar IP statis, konflik.
 * Permission: ipam.index (+ .edit untuk pengaturan). Data per perusahaan aktif (koneksi default).
 */
class IpamController extends Controller
{
    private const MENU = 'ipam.index';
    private const EXPORT_CAP = 50000;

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

    /**
     * Ekspor Excel tab yang sedang dibuka (filter sama dengan halaman: tab, q & type untuk IP tetap).
     * Route ipam.export → permission ipam.index (menu.access); diblokir GuardNominalExport untuk user bersensor.
     */
    public function export(Request $request)
    {
        if (!Ipam::enabled()) return back()->with('error', 'Fitur IPAM sedang nonaktif.');
        @set_time_limit(300);
        Ipam::flush();
        $tab = in_array($request->input('tab'), ['pools', 'static', 'conflicts', 'outside'], true) ? $request->input('tab') : 'pools';
        $type = in_array($request->input('type'), ['static', 'pppoe'], true) ? $request->input('type') : null;
        $types = ['static' => 'IP Statis', 'pppoe' => 'PPPoE (IP tetap)'];
        $radius = Ipam::radiusEnabled();

        switch ($tab) {
            case 'static':
                $title = 'IP Tetap';
                $headings = ['IP', 'ID Pelanggan', 'Nama', 'Jenis', 'Status', 'Username PPPoE', 'Pool', 'Format IP Valid'];
                $rows = array_map(fn ($s) => [$s['ip'], $s['customer_id'], $s['name'], $types[$s['type']] ?? $s['type'],
                    $s['status'], $s['username'], $s['pool'], (bool) $s['valid']],
                    array_slice(Ipam::staticList(null, $request->input('q'), $type), 0, self::EXPORT_CAP));
                break;
            case 'conflicts':
                $title = 'Konflik IP';
                $headings = ['Jenis', 'IP', 'Rincian', 'Pelanggan'];
                $rows = array_map(fn ($c) => [$c['label'], $c['ip'], $c['detail'],
                    implode('; ', array_map(fn ($cu) => trim(($cu['customer_id'] ?? '') . ' ' . ($cu['name'] ?? '')), $c['customers']))],
                    array_slice(Ipam::conflicts(), 0, self::EXPORT_CAP));
                break;
            case 'outside':
                $title = 'Di Luar Pool';
                $headings = ['IP', 'ID Pelanggan', 'Nama', 'Jenis', 'Status', 'Username PPPoE'];
                $rows = array_map(fn ($o) => [$o['ip'], $o['customer_id'], $o['name'], $types[$o['type']] ?? $o['type'], $o['status'], $o['username']],
                    array_slice(Ipam::outsidePool(), 0, self::EXPORT_CAP));
                break;
            default:
                $title = 'Pemakaian IP Pool';
                $levels = ['ok' => 'Aman', 'warn' => 'Hampir penuh', 'full' => 'Penuh', 'invalid' => 'Rentang tidak valid'];
                $headings = ['Pool', 'Rentang', 'Pemilik', 'Komentar', 'Pool Sistem (isolir)', 'Ukuran', 'IP Tetap', 'Sesi Aktif',
                    'Terpakai', 'Kosong', 'Terpakai (%)', 'Status'];
                $rows = array_map(fn ($p) => [$p['name'], $p['ranges'], $p['reseller'] ? 'Mitra: ' . $p['reseller'] : 'Admin', $p['comment'],
                    (bool) $p['isolir'], $p['size'], $p['assigned'], $radius ? $p['live'] : null, $p['used'], $p['free'], $p['pct'],
                    $levels[$p['level']] ?? $p['level']], Ipam::poolUsage());
        }

        return Excel::download(new RowsExport($title, $headings, $rows), 'ipam-' . $tab . '-' . now()->format('Ymd-His') . '.xlsx');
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
