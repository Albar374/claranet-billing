<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\FixedAsset\Asset;
use App\Support\Features\FixedAsset\Depreciation;
use App\Support\Features\FixedAsset\FixedAsset;
use App\Support\Features\FixedAsset\FixedAssetException;
use App\Support\Features\FixedAsset\FixedAssetJournal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Aset Tetap & Penyusutan — register aset, jadwal penyusutan, pelepasan (jual/hapus), pembukuan penyusutan
 * bulanan manual, laporan (nilai buku per tanggal, penyusutan per bulan, per POP/lokasi) + ekspor Excel, pengaturan jurnal.
 * Permission: fixed-assets.index (lihat & ekspor); tulis = fixed-assets.index.edit (dicek ulang di sini).
 */
class FixedAssetController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, FixedAsset::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Aset Tetap.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Aset Tetap belum ada. Jalankan php artisan migrate.');
    }

    private function filters(Request $request): array
    {
        return [
            'q'             => trim((string) $request->input('q', '')),
            'category'      => (string) $request->input('category', ''),
            'status'        => (string) $request->input('status', ''),
            'location_type' => (string) $request->input('location_type', ''),
            'location_id'   => (int) $request->input('location_id', 0),
        ];
    }

    /** Input form → data FixedAsset::save (select lokasi per jenis: location_ids[pop|zone|office]). */
    private function formData(Request $request): array
    {
        $data = $request->except(['_token', '_method']);
        if (is_array($data['location_ids'] ?? null)) {
            $data['location_id'] = $data['location_ids'][(string) ($data['location_type'] ?? '')] ?? null;
        }
        unset($data['location_ids']);
        return $data;
    }

    private function asOf(Request $request): Carbon
    {
        try {
            return $request->filled('as_of') ? Carbon::parse((string) $request->input('as_of'))->endOfDay() : now()->endOfDay();
        } catch (\Throwable) {
            return now()->endOfDay();
        }
    }

    // ── Register ─────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $filters = $this->filters($request);
        $assets = FixedAsset::filtered($filters)->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('code')
            ->paginate(25)->withQueryString();
        $today = now();
        $positions = [];
        foreach ($assets as $a) $positions[$a->id] = FixedAsset::positionAt($a, $today);

        return view('features.fixed-assets.index', [
            'assets'         => $assets,
            'positions'      => $positions,
            'filters'        => $filters,
            'summary'        => FixedAsset::summary(),
            'settings'       => FixedAsset::settings(),
            'accountOptions' => $this->canManage() ? FixedAssetJournal::accountOptions() : [],
            'locations'      => FixedAsset::locationOptions(),
            'canManage'      => $this->canManage(),
            'defaultPeriod'  => FixedAsset::previousPeriod(),
        ]);
    }

    public function create()
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        $asset = new Asset([
            'category' => 'lainnya', 'method' => 'straight_line', 'useful_life_months' => 60, 'residual_value' => 0,
            'acquisition_date' => now()->toDateString(),
        ]);
        return $this->form($asset);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        try {
            $asset = FixedAsset::save($this->formData($request), null, $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return redirect()->route('fixed-assets.show', $asset->id)->with('success', "Aset {$asset->code} ditambahkan.");
    }

    public function show(int $asset)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $a = Asset::query()->findOrFail($asset);
        $posted = Depreciation::query()->where('fixed_asset_id', $a->id)->get()->keyBy('period');
        return view('features.fixed-assets.show', [
            'asset'      => $a,
            'schedule'   => FixedAsset::schedule($a),
            'posted'     => $posted,
            'position'   => FixedAsset::positionAt($a, now()),
            'inventory'  => FixedAsset::inventoryLabel($a->inventory_item_id),
            'canManage'  => $this->canManage(),
            'locked'     => $posted->isNotEmpty(),
        ]);
    }

    public function edit(int $asset)
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        return $this->form(Asset::query()->findOrFail($asset));
    }

    public function update(Request $request, int $asset)
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        $a = Asset::query()->findOrFail($asset);
        try {
            FixedAsset::save($this->formData($request), $a, $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return redirect()->route('fixed-assets.show', $a->id)->with('success', "Aset {$a->code} diperbarui.");
    }

    public function destroy(int $asset)
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        $a = Asset::query()->findOrFail($asset);
        try {
            FixedAsset::delete($a);
        } catch (FixedAssetException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('fixed-assets.index')->with('success', "Aset {$a->code} dihapus.");
    }

    public function dispose(Request $request, int $asset)
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        $a = Asset::query()->findOrFail($asset);
        try {
            $a = FixedAsset::dispose($a, $request->only(['disposal_type', 'disposed_at', 'disposal_price', 'disposal_note']), $request->user());
        } catch (FixedAssetException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $gain = (float) $a->disposal_gain;
        return redirect()->route('fixed-assets.show', $a->id)->with('success', "Aset {$a->code} dilepas ({$a->disposalLabel()}). "
            . ($gain >= 0 ? 'Laba ' : 'Rugi ') . 'pelepasan ' . FixedAsset::rp(abs($gain)) . '.'
            . ($a->disposal_journal_id ? ' Jurnal pelepasan dibuat.' : ''));
    }

    private function form(Asset $asset)
    {
        return view('features.fixed-assets.form', [
            'asset'     => $asset,
            'locations' => FixedAsset::locationOptions(),
            'inventory' => FixedAsset::inventoryOptions(),
            'locked'    => $asset->exists && $asset->depreciations()->exists(),
        ]);
    }

    // ── Penyusutan & pengaturan ──────────────────────────────────────────────

    public function run(Request $request)
    {
        $this->authorizeManage();
        if (!FixedAsset::ready()) return $this->notReady();
        if (!FixedAsset::enabled()) {
            return back()->with('error', 'Aktifkan fitur Aset Tetap & Penyusutan di Pengaturan sebelum membukukan penyusutan.');
        }
        try {
            $period = FixedAsset::normalizePeriod((string) $request->input('period'));
        } catch (FixedAssetException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($period > now()->format('Y-m')) return back()->with('error', 'Periode tidak boleh di masa depan.');
        $r = FixedAsset::depreciateUpTo($period);
        FixedAsset::log('run', "Penyusutan dibukukan s.d. {$period}: {$r['created']} baris (" . FixedAsset::rp($r['amount']) . "), {$r['journaled']} jurnal");
        return back()->with($r['failed'] ? 'warning' : 'success', "Penyusutan s.d. " . FixedAsset::periodLabel($period) . ": {$r['created']} baris baru ("
            . FixedAsset::rp($r['amount']) . "), {$r['journaled']} jurnal" . ($r['failed'] ? ", {$r['failed']} aset gagal" : '') . '.');
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        try {
            FixedAsset::saveSettings($request->all());
        } catch (FixedAssetException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Pengaturan Aset Tetap & Penyusutan disimpan.');
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    public function reports(Request $request)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $tab = in_array($request->input('tab'), ['register', 'monthly', 'location'], true) ? $request->input('tab') : 'register';
        $asOf = $this->asOf($request);
        $year = max(1990, min(2200, (int) $request->input('year', now()->year)));
        $period = FixedAsset::periodOrDefault($request->input('period'), now()->format('Y-m'));
        $locType = (string) $request->input('location_type', '');
        $locType = isset(FixedAsset::LOCATION_TYPES[$locType]) || $locType === 'none' ? $locType : '';
        $filters = $this->filters($request);

        return view('features.fixed-assets.reports', [
            'tab'      => $tab,
            'asOf'     => $asOf,
            'year'     => $year,
            'period'   => $period,
            'locType'  => $locType,
            'filters'  => $filters,
            'register' => $tab === 'register' ? FixedAsset::register($asOf, $filters) : null,
            'monthly'  => $tab === 'monthly' ? FixedAsset::monthly($year, $filters) : null,
            'location' => $tab === 'location' ? FixedAsset::byLocation($period, $locType ?: null) : null,
            'periods'  => FixedAsset::periodOptions(24),
        ]);
    }

    /** Excel daftar aset + nilai buku per tanggal (?as_of=, filter sama dengan halaman). */
    public function export(Request $request)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $asOf = $this->asOf($request);
        $reg = FixedAsset::register($asOf, $this->filters($request));
        $headings = ['Kode', 'Nama', 'Kategori', 'Tanggal Perolehan', 'Harga Perolehan', 'Nilai Residu', 'Umur (bulan)', 'Metode',
            'Lokasi', 'Nomor Seri', 'Status', 'Akumulasi Penyusutan', 'Nilai Buku', 'Penyusutan Tahun Berjalan', 'Tanggal Pelepasan', 'Harga Jual', 'Laba/Rugi Pelepasan'];
        $rows = [];
        foreach ($reg['rows'] as $r) {
            $a = $r['asset'];
            $rows[] = [$a->code, $a->name, $a->categoryLabel(), $a->acquisition_date, (float) $a->cost, (float) $a->residual_value,
                (int) $a->useful_life_months, $a->methodLabel(), $a->locationLabel(), $a->serial_number,
                $r['disposed'] ? $a->statusLabel() : 'Aktif', $r['accumulated'], $r['book_value'], $r['depreciation_ytd'],
                $r['disposed'] ? $a->disposed_at : null, $r['disposed'] ? (float) $a->disposal_price : null, $r['disposed'] ? (float) $a->disposal_gain : null];
        }
        $t = $reg['totals'];
        $rows[] = ['TOTAL', '', '', '', $t['cost'], '', '', '', '', '', '', $t['accumulated'], $t['book_value'], $t['depreciation_ytd'], '', '', ''];
        return Excel::download(new RowsExport('Aset Tetap ' . $asOf->format('Y-m-d'), $headings, $rows),
            'aset-tetap-' . $asOf->format('Ymd') . '-' . now()->format('His') . '.xlsx');
    }

    /** Excel penyusutan per bulan per kategori (?year=). */
    public function exportMonthly(Request $request)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $year = max(1990, min(2200, (int) $request->input('year', now()->year)));
        $m = FixedAsset::monthly($year, $this->filters($request));
        $headings = array_merge(['Kategori'], array_map(fn ($p) => FixedAsset::periodLabel($p), $m['months']), ['Total']);
        $rows = [];
        foreach ($m['rows'] as $r) $rows[] = array_merge([$r['label']], array_values($r['months']), [$r['total']]);
        $rows[] = array_merge(['TOTAL'], array_values($m['totals']), [$m['total']]);
        return Excel::download(new RowsExport('Penyusutan ' . $year, $headings, $rows), 'penyusutan-aset-' . $year . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Excel per POP / lokasi untuk periode (?period=YYYY-MM&location_type=). */
    public function exportLocation(Request $request)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $period = FixedAsset::periodOrDefault($request->input('period'), now()->format('Y-m'));
        $locType = (string) $request->input('location_type', '');
        $locType = isset(FixedAsset::LOCATION_TYPES[$locType]) || $locType === 'none' ? $locType : null;
        $r = FixedAsset::byLocation($period, $locType);
        $headings = ['Jenis Lokasi', 'Lokasi', 'Jumlah Aset', 'Harga Perolehan', 'Penyusutan ' . FixedAsset::periodLabel($period), 'Akumulasi Penyusutan', 'Nilai Buku'];
        $rows = [];
        foreach ($r['rows'] as $x) {
            $rows[] = [FixedAsset::LOCATION_TYPES[$x['type']] ?? '-', $x['name'], $x['count'], $x['cost'], $x['depreciation'], $x['accumulated'], $x['book_value']];
        }
        $t = $r['totals'];
        $rows[] = ['TOTAL', '', $t['count'], $t['cost'], $t['depreciation'], $t['accumulated'], $t['book_value']];
        return Excel::download(new RowsExport('Aset per Lokasi ' . $period, $headings, $rows), 'aset-per-lokasi-' . $period . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Excel jadwal penyusutan satu aset. */
    public function exportSchedule(int $asset)
    {
        if (!FixedAsset::ready()) return $this->notReady();
        $a = Asset::query()->findOrFail($asset);
        $posted = Depreciation::query()->where('fixed_asset_id', $a->id)->get()->keyBy('period');
        $rows = [];
        foreach (FixedAsset::schedule($a) as $p => $s) {
            $d = $posted[$p] ?? null;
            $rows[] = [FixedAsset::periodLabel($p), $p, $s['amount'], $s['accumulated'], $s['book_value'], $d ? 'ya' : 'tidak', $d?->journal_id ? 'ya' : 'tidak'];
        }
        return Excel::download(new RowsExport('Jadwal ' . mb_substr($a->code, 0, 20),
            ['Bulan', 'Periode', 'Penyusutan', 'Akumulasi', 'Nilai Buku', 'Dibukukan', 'Dijurnal'], $rows),
            'jadwal-penyusutan-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $a->code) . '.xlsx');
    }
}
