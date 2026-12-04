<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use App\Support\Features\Profit\ProfitException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Laba per POP/Area — laporan laba-rugi bulanan per POP / ODC / Area / Regional, peringkat, tren 6 bulan,
 * rincian per POP/area, ekspor CSV, dan item biaya per POP/area.
 * Permission: profit.index (lihat & ekspor); item biaya & pengaturan = profit.index.edit (dicek ulang di sini).
 */
class ProfitController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'profit.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola biaya Laba per POP/Area.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Laba per POP/Area belum ada. Jalankan php artisan migrate.');
    }

    /** [dimensi, periode, tanpa PPN] dari query string. */
    private function params(Request $request): array
    {
        $dim = Profit::normalizeDimension($request->input('dimension'));
        $period = Profit::periodOrDefault($request->input('period'));
        $exTax = $request->has('ex_tax') ? $request->boolean('ex_tax') : Profit::excludeTaxDefault();
        return [$dim, $period, $exTax];
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        if (!Profit::ready()) return $this->notReady();
        [$dim, $period, $exTax] = $this->params($request);

        $report = Profit::report($dim, $period, $exTax);
        $items = ProfitCostItem::where('scope_type', $dim)->orderBy('scope_name')->orderBy('category')->orderBy('name')->get();

        return view('features.profit.index', [
            'report'     => $report,
            'ranking'    => Profit::ranking($report),
            'trend'      => Profit::trend($dim, $period, $exTax),
            'costItems'  => $items,
            'dimension'  => $dim,
            'period'     => $period,
            'exTax'      => $exTax,
            'periods'    => Profit::periodOptions(),
            'settings'   => [
                'profit_enabled'        => (string) setting('profit_enabled', '0') === '1',
                'profit_exclude_tax'    => Profit::excludeTaxDefault(),
                'profit_tech_cost'      => Profit::techCost(),
                'profit_investor_draft' => Profit::investorIncludeDraft(),
            ],
            'canManage'  => $this->canManage(),
        ]);
    }

    public function show(Request $request, string $dimension, int $entity)
    {
        if (!Profit::ready()) return $this->notReady();
        abort_unless(array_key_exists($dimension, Profit::DIMENSIONS), 404);
        [, $period, $exTax] = $this->params($request);
        try {
            $d = Profit::drill($dimension, $entity, $period, $exTax);
        } catch (ProfitException $e) {
            return redirect()->route('profit.index', ['dimension' => $dimension, 'period' => $period])->with('error', $e->getMessage());
        }
        return view('features.profit.show', $d + [
            'dimension' => $dimension,
            'entityId'  => $entity,
            'period'    => $period,
            'exTax'     => $exTax,
            'periods'   => Profit::periodOptions(),
            'canManage' => $this->canManage(),
        ]);
    }

    /** [judul kolom, baris] laporan periode (semua POP/area dimensi + baris total) — dipakai CSV & Excel. */
    private static function exportTable(array $report, string $dim): array
    {
        $cols = Profit::COST_COLUMNS;
        $headings = array_merge([Profit::DIMENSIONS[$dim], 'Pelanggan Aktif', 'Pelanggan Bayar', 'ARPU', 'Pendapatan'],
            array_values($cols), ['Total Biaya', 'Laba', 'Margin %']);
        $rows = [];
        foreach (array_merge($report['rows'], [$report['totals']]) as $r) {
            $line = [$r['name'], $r['customers'], $r['paying'], $r['arpu'], $r['revenue']];
            foreach (array_keys($cols) as $k) $line[] = $r['costs'][$k] ?? 0;
            $line[] = $r['cost_total'];
            $line[] = $r['profit'];
            $line[] = $r['margin'] ?? '';
            $rows[] = $line;
        }
        return [$headings, $rows];
    }

    /** CSV laporan periode (semua POP/area dimensi + total). */
    public function export(Request $request)
    {
        if (!Profit::ready()) return $this->notReady();
        [$dim, $period, $exTax] = $this->params($request);
        $report = Profit::report($dim, $period, $exTax);
        $name = 'laba-' . $dim . '-' . $period . ($exTax ? '-tanpa-ppn' : '') . '.csv';
        [$headings, $rows] = self::exportTable($report, $dim);

        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings);
            foreach ($rows as $line) fputcsv($out, $line);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Excel laporan periode — filter (dimensi, periode, tanpa PPN) & kolom sama dengan CSV. */
    public function exportExcel(Request $request)
    {
        if (!Profit::ready()) return $this->notReady();
        [$dim, $period, $exTax] = $this->params($request);
        [$headings, $rows] = self::exportTable(Profit::report($dim, $period, $exTax), $dim);
        $name = 'laba-' . $dim . '-' . $period . ($exTax ? '-tanpa-ppn' : '') . '-' . now()->format('Ymd-His') . '.xlsx';
        return Excel::download(new RowsExport('Laba ' . Profit::DIMENSIONS[$dim] . ' ' . $period, $headings, $rows), $name);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate(['profit_tech_cost' => 'nullable|numeric|min:0|max:9999999999']);
        $g = 'profit';
        Setting::set('profit_enabled', $request->boolean('profit_enabled') ? '1' : '0', 'Laba per POP/Area aktif', 'boolean', $g);
        Setting::set('profit_exclude_tax', $request->boolean('profit_exclude_tax') ? '1' : '0', 'Laba per POP/Area: pendapatan tanpa PPN', 'boolean', $g);
        Setting::set('profit_investor_draft', $request->boolean('profit_investor_draft') ? '1' : '0', 'Laba per POP/Area: hitung laporan investor draft', 'boolean', $g);
        Setting::set('profit_tech_cost', (string) round((float) $request->input('profit_tech_cost', 0), 2), 'Laba per POP/Area: biaya teknisi / bulan', 'number', $g);
        Profit::flush();
        return back()->with('success', 'Pengaturan Laba per POP/Area disimpan.');
    }

    // ── Item biaya ───────────────────────────────────────────────────────────

    public function itemCreate(Request $request)
    {
        $this->authorizeManage();
        if (!Profit::ready()) return $this->notReady();
        $dim = Profit::normalizeDimension($request->input('dimension'));
        $item = new ProfitCostItem([
            'scope_type' => $dim, 'scope_id' => (int) $request->input('entity') ?: null, 'category' => 'bandwidth',
            'source' => 'fixed', 'amount' => 0, 'allocation_percent' => 100, 'is_active' => true,
        ]);
        return $this->itemForm($item);
    }

    public function itemStore(Request $request)
    {
        $this->authorizeManage();
        if (!Profit::ready()) return $this->notReady();
        $item = ProfitCostItem::create($this->itemData($request) + ['created_by' => auth()->id()]);
        Profit::flush();
        return redirect()->route('profit.index', ['dimension' => $item->scope_type])->with('success', "Biaya {$item->name} ditambahkan.");
    }

    public function itemEdit(int $item)
    {
        $this->authorizeManage();
        if (!Profit::ready()) return $this->notReady();
        return $this->itemForm(ProfitCostItem::findOrFail($item));
    }

    public function itemUpdate(Request $request, int $item)
    {
        $this->authorizeManage();
        if (!Profit::ready()) return $this->notReady();
        $row = ProfitCostItem::findOrFail($item);
        $row->update($this->itemData($request));
        Profit::flush();
        return redirect()->route('profit.index', ['dimension' => $row->scope_type])->with('success', "Biaya {$row->name} diperbarui.");
    }

    public function itemDestroy(int $item)
    {
        $this->authorizeManage();
        if (!Profit::ready()) return $this->notReady();
        $row = ProfitCostItem::findOrFail($item);
        $row->delete();
        Profit::flush();
        return back()->with('success', "Biaya {$row->name} dihapus.");
    }

    private function itemForm(ProfitCostItem $item)
    {
        $entities = [];
        foreach (array_keys(Profit::DIMENSIONS) as $d) $entities[$d] = Profit::entities($d);
        return view('features.profit.item-form', [
            'item'     => $item,
            'entities' => $entities,
            'sources'  => Profit::sourceOptions(),
        ]);
    }

    private function itemData(Request $request): array
    {
        $d = $request->validate([
            'scope_type'         => ['required', Rule::in(array_keys(Profit::DIMENSIONS))],
            'scope_id'           => 'required|integer|min:1',
            'category'           => ['required', Rule::in(array_keys(ProfitCostItem::CATEGORIES))],
            'name'               => 'required|string|max:150',
            'source'             => ['required', Rule::in(array_keys(ProfitCostItem::SOURCES))],
            'amount'             => 'nullable|numeric|min:0|max:9999999999999',
            'source_recurring'   => 'nullable|integer',
            'source_category'    => 'nullable|integer',
            'source_text'        => 'nullable|string|max:191',
            'allocation_percent' => 'required|numeric|min:0|max:100',
            'start_period'       => 'nullable|date_format:Y-m',
            'end_period'         => 'nullable|date_format:Y-m',
            'notes'              => 'nullable|string|max:2000',
        ]);

        $entities = Profit::entities($d['scope_type']);
        if (!isset($entities[(int) $d['scope_id']])) {
            throw ValidationException::withMessages(['scope_id' => Profit::DIMENSIONS[$d['scope_type']] . ' tidak ditemukan.']);
        }
        $start = $d['start_period'] ?? null;
        $end = $d['end_period'] ?? null;
        if ($start && $end && strcmp($end, $start) < 0) {
            throw ValidationException::withMessages(['end_period' => 'Periode akhir tidak boleh sebelum periode mulai.']);
        }

        $sourceId = null;
        $sourceText = null;
        $opts = Profit::sourceOptions();
        switch ($d['source']) {
            case 'finance_recurring':
                $sourceId = (int) ($d['source_recurring'] ?? 0);
                if (!isset($opts['recurrings'][$sourceId])) throw ValidationException::withMessages(['source_recurring' => 'Pilih Biaya Rutin (pengeluaran).']);
                break;
            case 'finance_category':
                $sourceId = (int) ($d['source_category'] ?? 0);
                if (!isset($opts['categories'][$sourceId])) throw ValidationException::withMessages(['source_category' => 'Pilih kategori pengeluaran.']);
                break;
            case 'finance_bill':
                $sourceText = trim((string) ($d['source_text'] ?? ''));
                if ($sourceText === '') throw ValidationException::withMessages(['source_text' => 'Isi nama supplier Hutang Vendor.']);
                break;
        }

        return [
            'scope_type'         => $d['scope_type'],
            'scope_id'           => (int) $d['scope_id'],
            'scope_name'         => mb_substr($entities[(int) $d['scope_id']], 0, 150),
            'category'           => $d['category'],
            'name'               => trim($d['name']),
            'source'             => $d['source'],
            'amount'             => $d['source'] === 'fixed' ? round((float) ($d['amount'] ?? 0), 2) : 0,
            'source_id'          => $sourceId,
            'source_text'        => $sourceText,
            'allocation_percent' => round((float) $d['allocation_percent'], 2),
            'start_period'       => $start,
            'end_period'         => $end,
            'is_active'          => $request->boolean('is_active'),
            'notes'              => $d['notes'] ?? null,
        ];
    }
}
