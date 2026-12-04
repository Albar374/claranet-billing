<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorException;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Investor\InvestorStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Bagi Hasil Investor — investor, kontrak (cakupan area, modal, % bagi hasil, dasar, potongan, balik modal),
 * laporan bulanan (buat / hitung ulang draft / PDF / kirim WA) dan alur setujui → bayar.
 * Permission: investor.index (lihat); kelola = investor.index.edit; setujui & bayar = investor.payout.
 * Semua dicek ulang di sini (menu.access juga menyaring).
 */
class InvestorAdminController extends Controller
{
    private function can(string $permission): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, $permission);
    }

    private function canManage(): bool { return $this->can('investor.index.edit'); }
    private function canPayout(): bool { return $this->can('investor.payout'); }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Bagi Hasil Investor.');
    }

    private function authorizePayout(): void
    {
        abort_unless($this->canPayout(), 403, 'Anda tidak memiliki akses menyetujui / membayar bagi hasil investor.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Bagi Hasil Investor belum ada. Jalankan php artisan migrate.');
    }

    // ── Dashboard ────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        if (!InvestorService::ready()) return $this->notReady();

        [$period, $status, $investorId] = $this->statementFilters($request);

        $investors = Investor::withCount('contracts')->orderBy('name')->get();
        $contracts = InvestorContract::with(['investor:id,name', 'areas'])->orderByRaw("status = 'active' DESC")->orderBy('name')->get();
        $paybacks = [];
        foreach ($contracts as $k) $paybacks[$k->id] = InvestorService::payback($k);

        $statements = $this->statementQuery($period, $status, $investorId)
            ->with(['investor:id,name', 'contract:id,name'])
            ->orderByDesc('period')->orderBy('id')
            ->paginate(25)->withQueryString();

        $summary = [
            'investors'  => $investors->where('is_active', true)->count(),
            'contracts'  => $contracts->where('status', 'active')->count(),
            'capital'    => (float) $contracts->whereIn('status', ['active', 'paused'])->sum(fn ($k) => (float) $k->capital_amount),
            'paid'       => (float) InvestorStatement::where('status', 'paid')->sum('net_amount'),
            'to_approve' => InvestorStatement::where('status', 'draft')->count(),
            'to_pay'     => (float) InvestorStatement::where('status', 'approved')->sum('net_amount'),
        ];
        $settings = [
            'investor_enabled'      => (string) setting('investor_enabled', '0') === '1',
            'investor_notify_staff' => InvestorService::notifyStaff(),
            'investor_wa_message'   => (string) setting('investor_wa_message', ''),
        ];

        return view('features.investor.admin.index', [
            'investors'      => $investors,
            'contracts'      => $contracts,
            'paybacks'       => $paybacks,
            'statements'     => $statements,
            'summary'        => $summary,
            'settings'       => $settings,
            'period'         => $period,
            'status'         => $status,
            'investorId'     => $investorId,
            'defaultPeriod'  => InvestorService::previousPeriod(),
            'canManage'      => $this->canManage(),
            'canPayout'      => $this->canPayout(),
        ]);
    }

    /** [periode YYYY-MM|'', status, investor_id] dari query string (filter daftar laporan). */
    private function statementFilters(Request $request): array
    {
        $period = (string) $request->input('period', '');
        try {
            $period = $period !== '' ? InvestorService::normalizePeriod($period) : '';
        } catch (InvestorException) {
            $period = '';
        }
        return [$period, (string) $request->input('status', ''), (int) $request->input('investor_id', 0)];
    }

    private function statementQuery(string $period, string $status, int $investorId): \Illuminate\Database\Eloquent\Builder
    {
        return InvestorStatement::query()
            ->when($period !== '', fn ($q) => $q->where('period', $period))
            ->when(array_key_exists($status, InvestorStatement::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($investorId > 0, fn ($q) => $q->where('investor_id', $investorId));
    }

    // ── Ekspor Excel ─────────────────────────────────────────────────────────

    private const EXPORT_LIMIT = 50000;

    /** Daftar laporan bagi hasil sesuai filter halaman (periode, status, investor). */
    public function statementsExport(Request $request)
    {
        if (!InvestorService::ready()) return $this->notReady();
        [$period, $status, $investorId] = $this->statementFilters($request);
        $headings = ['Nomor', 'Periode', 'Investor', 'Kontrak', 'Dasar', 'Bagi Hasil %', 'Pelanggan', 'Item', 'Nominal Kotor',
            'PPN Dikeluarkan', 'Dasar Bagi Hasil', 'Bagi Hasil', 'Potongan Biaya', 'Diterima (Bersih)', 'Dibatasi Sisa Modal',
            'Status', 'Dibuat', 'Disetujui', 'Dibayar', 'Metode Bayar', 'Referensi', 'Catatan'];
        $rows = [];
        foreach ($this->statementQuery($period, $status, $investorId)
            ->with(['investor:id,name', 'contract:id,name'])
            ->orderByDesc('period')->orderBy('id')->limit(self::EXPORT_LIMIT)->get() as $s) {
            $rows[] = [
                $s->number, $s->period, $s->investor?->name, $s->contract?->name,
                InvestorContract::BASIS[$s->basis] ?? $s->basis, (float) $s->share_percent,
                (int) $s->customers_count, (int) $s->items_count, (float) $s->gross_amount, (float) $s->tax_amount,
                (float) $s->base_amount, (float) $s->share_amount, (float) $s->cost_amount, (float) $s->net_amount,
                (bool) $s->capped, $s->statusLabel(), $s->generated_at?->format('Y-m-d H:i'), $s->approved_at?->format('Y-m-d H:i'),
                $s->paid_at?->format('Y-m-d'),
                $s->payout_method ? (InvestorStatement::PAYOUT_METHODS[$s->payout_method] ?? $s->payout_method) : null,
                $s->payout_reference, $s->notes,
            ];
        }
        $name = 'bagi-hasil-investor' . ($period !== '' ? '-' . $period : '') . '-' . now()->format('Ymd-His') . '.xlsx';
        return Excel::download(new RowsExport('Laporan Bagi Hasil', $headings, $rows), $name);
    }

    /** Rincian baris satu laporan (pelanggan / invoice / pembayaran yang dihitung). */
    public function statementLinesExport(int $statement)
    {
        if (!InvestorService::ready()) return $this->notReady();
        $s = InvestorStatement::with(['investor:id,name', 'contract:id,name'])->findOrFail($statement);
        $headings = ['Nomor Laporan', 'Periode', 'Investor', 'Kontrak', 'Pelanggan', 'Area', 'No. Invoice', 'ID Pembayaran',
            'Tanggal', 'Nominal', 'PPN', 'Dasar', 'Bagi Hasil'];
        $rows = [];
        foreach ($s->lines()->orderBy('customer_name')->orderBy('ref_date')->orderBy('id')->limit(self::EXPORT_LIMIT)->cursor() as $l) {
            $rows[] = [
                $s->number, $s->period, $s->investor?->name, $s->contract?->name, $l->customer_name, $l->area_name,
                $l->invoice_number, $l->payment_id, $l->ref_date?->format('Y-m-d'), (float) $l->amount, (float) $l->tax_amount,
                (float) $l->base_amount, (float) $l->share_amount,
            ];
        }
        $name = 'rincian-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $s->number) . '-' . now()->format('Ymd-His') . '.xlsx';
        return Excel::download(new RowsExport('Rincian ' . $s->period, $headings, $rows), $name);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate(['investor_wa_message' => 'nullable|string|max:2000']);
        $g = 'investor';
        Setting::set('investor_enabled', $request->boolean('investor_enabled') ? '1' : '0', 'Bagi Hasil Investor aktif', 'boolean', $g);
        Setting::set('investor_notify_staff', $request->boolean('investor_notify_staff') ? '1' : '0', 'Notifikasi staf laporan bagi hasil', 'boolean', $g);
        Setting::set('investor_wa_message', trim((string) $request->input('investor_wa_message', '')), 'Template WA laporan bagi hasil', 'textarea', $g);
        return back()->with('success', 'Pengaturan Bagi Hasil Investor disimpan.');
    }

    // ── Investor ─────────────────────────────────────────────────────────────

    public function investorCreate()
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        return view('features.investor.admin.investor-form', ['investor' => new Investor(['is_active' => true])]);
    }

    public function investorStore(Request $request)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $i = Investor::create($this->investorData($request) + ['created_by' => auth()->id()]);
        return redirect()->route('investor.index')->with('success', "Investor {$i->name} ditambahkan.");
    }

    public function investorEdit(int $investor)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        return view('features.investor.admin.investor-form', ['investor' => Investor::findOrFail($investor)]);
    }

    public function investorUpdate(Request $request, int $investor)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $i = Investor::findOrFail($investor);
        $i->update($this->investorData($request));
        return redirect()->route('investor.index')->with('success', "Investor {$i->name} diperbarui.");
    }

    public function investorDestroy(int $investor)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $i = Investor::findOrFail($investor);
        if ($i->contracts()->exists() || $i->statements()->exists()) {
            $i->update(['is_active' => false, 'share_enabled' => false]);
            return back()->with('success', "Investor {$i->name} sudah punya kontrak/laporan — dinonaktifkan (riwayat tetap tersimpan).");
        }
        $i->delete();
        return back()->with('success', 'Investor dihapus.');
    }

    /** Aktifkan / matikan / buat ulang link berbagi (tanpa login). action: enable | disable | regenerate. */
    public function shareLink(Request $request, int $investor)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $i = Investor::findOrFail($investor);
        $action = (string) $request->input('action', 'enable');
        if ($action === 'disable') {
            $i->forceFill(['share_enabled' => false])->save();
            return back()->with('success', "Link laporan {$i->name} dimatikan.");
        }
        InvestorService::shareToken($i, $action === 'regenerate');
        $i->forceFill(['share_enabled' => true])->save();
        $msg = $action === 'regenerate' ? 'Link laporan dibuat ulang — link lama tidak berlaku lagi.' : 'Link laporan aktif.';
        return back()->with('success', $msg . ' ' . InvestorService::shareUrl($i->fresh()));
    }

    private function investorData(Request $request): array
    {
        $d = $request->validate([
            'name'         => 'required|string|max:150',
            'phone'        => 'nullable|string|max:30',
            'bank_name'    => 'nullable|string|max:100',
            'bank_account' => 'nullable|string|max:60',
            'bank_holder'  => 'nullable|string|max:150',
            'notes'        => 'nullable|string|max:2000',
        ]);
        return [
            'name'         => trim($d['name']),
            'phone'        => ($p = trim((string) ($d['phone'] ?? ''))) !== '' ? $p : null,
            'bank_name'    => $d['bank_name'] ?? null,
            'bank_account' => $d['bank_account'] ?? null,
            'bank_holder'  => $d['bank_holder'] ?? null,
            'notes'        => $d['notes'] ?? null,
            'is_active'    => $request->boolean('is_active'),
        ];
    }

    // ── Kontrak ──────────────────────────────────────────────────────────────

    public function contractCreate(Request $request)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $k = new InvestorContract([
            'investor_id' => (int) $request->input('investor_id') ?: null, 'basis' => 'paid', 'exclude_tax' => true,
            'status' => 'active', 'start_date' => now()->startOfMonth(), 'share_percent' => 0, 'capital_amount' => 0, 'monthly_cost' => 0,
        ]);
        return $this->contractForm($k);
    }

    public function contractStore(Request $request)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        [$data, $scopes] = $this->contractData($request);
        $k = InvestorContract::create($data + ['created_by' => auth()->id()]);
        InvestorService::syncScopes($k, $scopes);
        return redirect()->route('investor.contracts.show', $k->id)->with('success', "Kontrak {$k->name} dibuat.");
    }

    public function contractShow(int $contract)
    {
        if (!InvestorService::ready()) return $this->notReady();
        $k = InvestorContract::with(['investor', 'areas'])->findOrFail($contract);
        $statements = $k->statements()->orderByDesc('period')->get();
        $customers = InvestorService::customerMap($k);
        return view('features.investor.admin.contract-show', [
            'contract'      => $k,
            'statements'    => $statements,
            'payback'       => InvestorService::payback($k),
            'customerCount' => count($customers),
            'customers'     => array_slice($customers, 0, 200, true),
            'canManage'     => $this->canManage(),
            'defaultPeriod' => InvestorService::previousPeriod(),
        ]);
    }

    public function contractEdit(int $contract)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        return $this->contractForm(InvestorContract::with('areas')->findOrFail($contract));
    }

    public function contractUpdate(Request $request, int $contract)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $k = InvestorContract::findOrFail($contract);
        [$data, $scopes] = $this->contractData($request);
        $k->update($data);
        InvestorService::syncScopes($k, $scopes);
        return redirect()->route('investor.contracts.show', $k->id)->with('success', "Kontrak {$k->name} diperbarui. Laporan draft dapat dihitung ulang agar mengikuti perubahan.");
    }

    public function contractDestroy(int $contract)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $k = InvestorContract::findOrFail($contract);
        if ($k->statements()->where('status', '!=', 'draft')->exists()) {
            $k->update(['status' => 'ended']);
            return redirect()->route('investor.index')->with('success', "Kontrak {$k->name} sudah punya laporan disetujui/dibayar — diakhiri (riwayat tetap tersimpan).");
        }
        foreach ($k->statements as $s) {
            $s->lines()->delete();
            $s->delete();
        }
        $k->areas()->delete();
        $k->delete();
        return redirect()->route('investor.index')->with('success', 'Kontrak dihapus.');
    }

    private function contractForm(InvestorContract $k)
    {
        $k->loadMissing('areas');
        $selected = [];
        foreach ($k->areas as $s) $selected[$s->scope_type][] = (int) $s->scope_id;
        return view('features.investor.admin.contract-form', [
            'contract'     => $k,
            'investors'    => Investor::orderBy('name')->get(['id', 'name', 'is_active']),
            'scopeOptions' => InvestorService::scopeOptions(),
            'selected'     => $selected,
        ]);
    }

    /** @return array{0: array, 1: array} [data kontrak, baris cakupan] */
    private function contractData(Request $request): array
    {
        $d = $request->validate([
            'investor_id'    => 'required|integer|exists:investors,id',
            'name'           => 'required|string|max:150',
            'capital_amount' => 'required|numeric|min:0|max:100000000000',
            'start_date'     => 'required|date',
            'end_date'       => 'nullable|date|after_or_equal:start_date',
            'share_percent'  => 'required|numeric|min:0|max:100',
            'basis'          => 'required|in:paid,billed',
            'monthly_cost'   => 'nullable|numeric|min:0|max:10000000000',
            'cost_note'      => 'nullable|string|max:150',
            'status'         => 'required|in:' . implode(',', array_keys(InvestorContract::STATUSES)),
            'notes'          => 'nullable|string|max:2000',
            'scopes'         => 'nullable|array',
            'scopes.*'       => 'nullable|array',
            'scopes.*.*'     => 'nullable|integer',
        ]);
        $scopes = InvestorService::resolveScopes((array) ($d['scopes'] ?? []));
        if (!$scopes) {
            throw \Illuminate\Validation\ValidationException::withMessages(['scopes' => 'Pilih minimal satu cakupan area (ODP, ODC, POP, Area atau Regional).']);
        }
        return [[
            'investor_id'     => (int) $d['investor_id'],
            'name'            => trim($d['name']),
            'capital_amount'  => round((float) $d['capital_amount'], 2),
            'start_date'      => $d['start_date'],
            'end_date'        => $d['end_date'] ?? null,
            'share_percent'   => round((float) $d['share_percent'], 2),
            'basis'           => $d['basis'],
            'exclude_tax'     => $request->boolean('exclude_tax'),
            'monthly_cost'    => round((float) ($d['monthly_cost'] ?? 0), 2),
            'cost_note'       => $d['cost_note'] ?? null,
            'stop_at_payback' => $request->boolean('stop_at_payback'),
            'status'          => $d['status'],
            'notes'           => $d['notes'] ?? null,
        ], $scopes];
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    /** Buat laporan draft periode (semua kontrak aktif, atau satu kontrak bila contract_id diisi). */
    public function generate(Request $request)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $d = $request->validate(['period' => 'required|string', 'contract_id' => 'nullable|integer']);
        try {
            $period = InvestorService::normalizePeriod($d['period']);
            if (!empty($d['contract_id'])) {
                $k = InvestorContract::findOrFail((int) $d['contract_id']);
                $s = InvestorService::generate($k, $period, auth()->id());
                if (!$s) return back()->with('error', 'Laporan kontrak ini untuk periode ' . InvestorService::periodLabel($period) . ' sudah ada — gunakan Hitung Ulang (draft).');
                InvestorService::notifyApprovers($period, 1);
                return redirect()->route('investor.statements.show', $s->id)->with('success', "Laporan {$s->number} dibuat (draft).");
            }
            $r = InvestorService::generatePeriod($period, auth()->id());
        } catch (InvestorException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('investor.index', ['period' => $period])
            ->with('success', 'Periode ' . InvestorService::periodLabel($period) . ": {$r['created']} laporan dibuat, {$r['skipped']} dilewati (sudah ada / kontrak tidak aktif)"
                . ($r['failed'] ? ", {$r['failed']} gagal (lihat log)" : '') . '.');
    }

    public function statementShow(int $statement)
    {
        if (!InvestorService::ready()) return $this->notReady();
        $s = InvestorStatement::with(['investor', 'contract.areas', 'approver:id,name', 'payer:id,name'])->findOrFail($statement);
        $lines = $s->lines()->orderBy('customer_name')->orderBy('ref_date')->paginate(100);
        $financeReady = Schema::hasTable('finance_transactions') && Schema::hasTable('finance_accounts');
        return view('features.investor.admin.statement-show', [
            'statement'    => $s,
            'lines'        => $lines,
            'payback'      => $s->contract ? InvestorService::payback($s->contract) : null,
            'shareUrl'     => $s->investor ? InvestorService::shareUrl($s->investor) : null,
            'waPreview'    => InvestorService::waMessage($s),
            'canManage'    => $this->canManage(),
            'canPayout'    => $this->canPayout(),
            'accounts'     => $financeReady ? FinanceAccount::active()->orderBy('name')->get(['id', 'name']) : collect(),
            'categories'   => $financeReady && Schema::hasTable('finance_categories') ? FinanceCategory::active()->expense()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function regenerate(int $statement)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $s = InvestorStatement::with('contract')->findOrFail($statement);
        if (!$s->contract) return back()->with('error', 'Kontrak laporan ini sudah tidak ada.');
        try {
            $s = InvestorService::generate($s->contract, $s->period, auth()->id(), true);
        } catch (InvestorException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('investor.statements.show', $s->id)->with('success', 'Laporan dihitung ulang: bersih ' . InvestorService::rp($s->net_amount) . '.');
    }

    public function statementPdf(int $statement)
    {
        if (!InvestorService::ready()) return $this->notReady();
        $s = InvestorStatement::findOrFail($statement);
        try {
            return InvestorService::pdf($s)->download(InvestorService::pdfFileName($s));
        } catch (\Throwable $e) {
            Log::error('[Investor] PDF gagal: ' . $e->getMessage());
            return back()->with('error', 'PDF laporan gagal dibuat.');
        }
    }

    public function statementProof(int $statement)
    {
        if (!InvestorService::ready()) return $this->notReady();
        $s = InvestorStatement::findOrFail($statement);
        $disk = Storage::disk(InvestorService::DISK);
        abort_unless($s->proof_path && $disk->exists($s->proof_path), 404);
        return $disk->response($s->proof_path, basename($s->proof_path), ['X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function sendWa(int $statement)
    {
        $this->authorizeManage();
        if (!InvestorService::ready()) return $this->notReady();
        $s = InvestorStatement::with('investor')->findOrFail($statement);
        try {
            $ok = InvestorService::sendWa($s);
        } catch (InvestorException $e) {
            return back()->with('error', $e->getMessage());
        }
        return $ok ? back()->with('success', 'Ringkasan laporan dikirim ke WA ' . $s->investor?->name . '.')
            : back()->with('error', 'WA gagal dikirim (cek gateway WhatsApp / log WA).');
    }

    // ── Setujui & bayar ──────────────────────────────────────────────────────

    public function approve(int $statement)
    {
        $this->authorizePayout();
        if (!InvestorService::ready()) return $this->notReady();
        try {
            $s = InvestorService::approve(InvestorStatement::findOrFail($statement), auth()->id());
        } catch (InvestorException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', "Laporan {$s->number} disetujui.");
    }

    public function revert(int $statement)
    {
        $this->authorizePayout();
        if (!InvestorService::ready()) return $this->notReady();
        try {
            $s = InvestorService::revert(InvestorStatement::findOrFail($statement));
        } catch (InvestorException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', "Persetujuan laporan {$s->number} dibatalkan — kembali ke draft.");
    }

    public function pay(Request $request, int $statement)
    {
        $this->authorizePayout();
        if (!InvestorService::ready()) return $this->notReady();
        $d = $request->validate([
            'paid_at'             => 'required|date',
            'payout_method'       => 'required|in:' . implode(',', array_keys(InvestorStatement::PAYOUT_METHODS)),
            'payout_reference'    => 'nullable|string|max:120',
            'notes'               => 'nullable|string|max:2000',
            'proof'               => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            'finance_account_id'  => 'nullable|integer',
            'finance_category_id' => 'nullable|integer',
        ]);
        $s = InvestorStatement::findOrFail($statement);
        try {
            $s = InvestorService::markPaid($s, $d, $request->file('proof'), auth()->id());
        } catch (InvestorException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return back()->with('success', "Laporan {$s->number} ditandai dibayar " . InvestorService::rp($s->net_amount)
            . ($s->finance_transaction_id ? ' dan dicatat di Transaksi Kas.' : '.'));
    }
}
