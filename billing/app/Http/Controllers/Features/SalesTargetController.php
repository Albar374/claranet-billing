<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Sales;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\SalesTarget\SalesPerformance;
use App\Support\Features\SalesTarget\SalesTarget;
use App\Support\Features\SalesTarget\SalesTargetException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Target Sales & Papan Peringkat — papan peringkat bulanan (filter area), capaian vs target per sales & per area,
 * funnel lead, detail per sales, ekspor Excel, kelola target + pengaturan.
 * Permission: sales-targets.index (lihat); aksi tulis wajib sales-targets.index.edit (menu.access + dicek ulang di sini).
 */
class SalesTargetController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, SalesPerformance::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Target Sales.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Target Sales belum ada. Jalankan php artisan migrate.');
    }

    private function filters(Request $request): array
    {
        $period = SalesPerformance::normalizePeriod((string) $request->input('period', ''));
        $zoneId = (int) $request->input('zone_id', 0) ?: null;
        $sort = (string) $request->input('sort', 'capaian');
        return [$period, $zoneId, array_key_exists($sort, SalesPerformance::SORTS) ? $sort : 'capaian'];
    }

    public function index(Request $request)
    {
        if (!SalesPerformance::ready()) return $this->notReady();
        [$period, $zoneId, $sort] = $this->filters($request);

        $board = SalesPerformance::leaderboard($period, $zoneId, $sort);
        $areaRows = SalesPerformance::areaBoard($period);
        $areas = SalesPerformance::areas();
        $salesPeople = SalesPerformance::salesPeople();
        $targets = SalesPerformance::targets($period)->sortBy(fn (SalesTarget $t) => $t->scope . '|' . mb_strtolower($t->targetName()))->values();
        $periods = SalesPerformance::periodOptions();
        if (!isset($periods[$period])) $periods = [$period => SalesPerformance::periodLabel($period)] + $periods;
        $settings = ['sales_target_enabled' => SalesPerformance::enabled()];
        $canManage = $this->canManage();

        return view('features.sales_target.index', compact(
            'period', 'zoneId', 'sort', 'board', 'areaRows', 'areas', 'salesPeople', 'targets', 'periods', 'settings', 'canManage'
        ));
    }

    public function show(Request $request, int $sales)
    {
        if (!SalesPerformance::ready()) return $this->notReady();
        $sales = Sales::findOrFail($sales);
        $period = SalesPerformance::normalizePeriod((string) $request->input('period', ''));
        $detail = SalesPerformance::salesDetail($sales, $period);
        $areas = SalesPerformance::areas();
        $periods = SalesPerformance::periodOptions();
        if (!isset($periods[$period])) $periods = [$period => SalesPerformance::periodLabel($period)] + $periods;
        $canManage = $this->canManage();

        return view('features.sales_target.show', compact('sales', 'period', 'detail', 'areas', 'periods', 'canManage'));
    }

    /** Ekspor Excel papan peringkat (filter sama dengan halaman). */
    public function export(Request $request)
    {
        if (!SalesPerformance::ready()) return $this->notReady();
        @set_time_limit(300);
        [$period, $zoneId, $sort] = $this->filters($request);
        $board = SalesPerformance::leaderboard($period, $zoneId, $sort);
        $areaName = $zoneId ? (SalesPerformance::areas()[$zoneId] ?? ('Area #' . $zoneId)) : 'Semua area';

        $rows = array_map(fn ($r) => [
            $r['rank'], $r['name'], $r['is_active'] ? 'Aktif' : 'Nonaktif', $period, $areaName,
            $r['customers'], $r['active'], $r['target_customers'] ?: null, $r['pct_customers'],
            $r['mrc'], $r['target_mrc'] ?: null, $r['pct_mrc'],
            $r['funnel']['leads'], $r['target_leads'] ?: null, $r['pct_leads'],
            $r['funnel']['followed'], $r['funnel']['requests'], $r['funnel']['cancelled'], $r['funnel']['conversion'], $r['score'],
        ], $board['rows']);
        $headings = ['Peringkat', 'Sales', 'Status Sales', 'Periode', 'Area', 'Pelanggan Baru', 'Pelanggan Baru Aktif', 'Target Pelanggan',
            'Capaian Pelanggan (%)', 'MRC Baru', 'Target MRC', 'Capaian MRC (%)', 'Lead', 'Target Lead', 'Capaian Lead (%)',
            'Lead Ditindaklanjuti', 'Lead → Request/Survei', 'Lead Batal', 'Konversi Lead → Pasang (%)', 'Skor Capaian (%)'];

        return Excel::download(new RowsExport('Papan Peringkat Sales', $headings, $rows),
            'target-sales-' . $period . '-' . now()->format('His') . '.xlsx');
    }

    /** Ekspor Excel capaian per area. */
    public function exportArea(Request $request)
    {
        if (!SalesPerformance::ready()) return $this->notReady();
        [$period] = $this->filters($request);
        $rows = array_map(fn ($r) => [
            $r['name'], $period, $r['customers'], $r['active'], $r['target_customers'] ?: null, $r['pct_customers'],
            $r['mrc'], $r['target_mrc'] ?: null, $r['pct_mrc'], $r['score'],
        ], SalesPerformance::areaBoard($period));
        $headings = ['Area', 'Periode', 'Pelanggan Baru', 'Pelanggan Baru Aktif', 'Target Pelanggan', 'Capaian Pelanggan (%)',
            'MRC Baru', 'Target MRC', 'Capaian MRC (%)', 'Skor Capaian (%)'];

        return Excel::download(new RowsExport('Capaian per Area', $headings, $rows),
            'target-sales-area-' . $period . '-' . now()->format('His') . '.xlsx');
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        Setting::set('sales_target_enabled', $request->boolean('sales_target_enabled') ? '1' : '0', 'Target Sales & Papan Peringkat aktif', 'boolean', 'sales_target');
        return back()->with('success', 'Pengaturan Target Sales disimpan.');
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!SalesPerformance::ready()) return $this->notReady();
        $data = $request->validate([
            'period'           => ['required', 'regex:/^\d{4}-\d{1,2}$/'],
            'scope'            => 'required|in:sales,area',
            'sales_id'         => 'nullable|required_if:scope,sales|integer',
            'zone_id'          => 'nullable|required_if:scope,area|integer',
            'target_customers' => 'nullable|integer|min:0|max:100000',
            'target_mrc'       => 'nullable|numeric|min:0|max:100000000000',
            'target_leads'     => 'nullable|integer|min:0|max:1000000',
            'notes'            => 'nullable|string|max:255',
        ], [
            'period.regex'         => 'Periode harus berformat YYYY-MM.',
            'sales_id.required_if' => 'Pilih sales.',
            'zone_id.required_if'  => 'Pilih area.',
        ]);

        try {
            $t = SalesPerformance::saveTarget($data, auth()->id());
        } catch (SalesTargetException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[SalesTarget] user=' . auth()->id() . " simpan target {$t->scope_key} periode {$t->period}");
        return back()->with('success', 'Target ' . $t->targetName() . ' untuk ' . SalesPerformance::periodLabel($t->period) . ' disimpan.');
    }

    /** Salin target bulan sebelumnya (atau periode asal pilihan) ke periode tujuan; target yang sudah ada tidak ditimpa. */
    public function copy(Request $request)
    {
        $this->authorizeManage();
        if (!SalesPerformance::ready()) return $this->notReady();
        $data = $request->validate([
            'from' => ['required', 'regex:/^\d{4}-\d{1,2}$/'],
            'to'   => ['required', 'regex:/^\d{4}-\d{1,2}$/'],
        ]);
        try {
            $n = SalesPerformance::copyTargets($data['from'], $data['to'], auth()->id());
        } catch (SalesTargetException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', $n > 0
            ? "{$n} target disalin ke " . SalesPerformance::periodLabel($data['to']) . '.'
            : 'Tidak ada target baru yang disalin (periode asal kosong atau target tujuan sudah ada).');
    }

    public function destroy(int $target)
    {
        $this->authorizeManage();
        if (!SalesPerformance::ready()) return $this->notReady();
        $t = SalesTarget::findOrFail($target);
        $label = $t->targetName() . ' (' . SalesPerformance::periodLabel($t->period) . ')';
        $t->delete();
        Log::info('[SalesTarget] user=' . auth()->id() . " hapus target {$t->scope_key} periode {$t->period}");
        return back()->with('success', "Target {$label} dihapus.");
    }
}
