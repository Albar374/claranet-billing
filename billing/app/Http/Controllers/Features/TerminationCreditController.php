<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\TerminationCredit as CreditModel;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Churn\TerminationCredit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Kredit Berhenti Langganan — kredit sisa masa aktif pelanggan yang berhenti di tengah periode.
 * Permission termination-credits.index (lihat); keputusan & pengaturan wajib termination-credits.index.edit.
 */
class TerminationCreditController extends Controller
{
    private function canEdit(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'termination-credits.index.edit');
    }

    public function index(Request $request)
    {
        $conn = DB::getDefaultConnection();
        $base = ['enabled' => TerminationCredit::enabled(), 'minDays' => TerminationCredit::minDays(),
                 'canEdit' => $this->canEdit(), 'walletOn' => TerminationCredit::walletAvailable($conn)];
        if (!TerminationCredit::ready($conn)) {
            return view('features.churn.termination-credits', $base + ['notReady' => true]);
        }
        $status = array_key_exists((string) $request->input('status'), CreditModel::STATUS_LABELS) || $request->input('status') === 'semua'
            ? $request->input('status') : 'pending';

        $credits = CreditModel::on($conn)
            ->with(['customer:id,customer_id,name,whatsapp,status', 'invoice:id,invoice_number,period_start,period_end'])
            ->when($status !== 'semua', fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        $summary = CreditModel::on($conn)->selectRaw('status, COUNT(*) AS n, COALESCE(SUM(amount),0) AS total')
            ->groupBy('status')->get()->keyBy('status');

        return view('features.churn.termination-credits', $base + [
            'notReady' => false,
            'credits'  => $credits,
            'summary'  => $summary,
            'status'   => $status,
        ]);
    }

    /** Ekspor Excel kredit (filter status sama dengan halaman; bawaan "pending"). Maks. 50.000 baris, dibaca per 1.000. */
    public function export(Request $request)
    {
        $conn = DB::getDefaultConnection();
        if (!TerminationCredit::ready($conn)) return redirect()->route('termination-credits.index');
        @set_time_limit(300);
        $status = array_key_exists((string) $request->input('status'), CreditModel::STATUS_LABELS) || $request->input('status') === 'semua'
            ? $request->input('status') : 'pending';

        $rows = [];
        $max = 50000;
        CreditModel::on($conn)
            ->with(['customer:id,customer_id,name,whatsapp,status', 'invoice:id,invoice_number', 'decider:id,name'])
            ->when($status !== 'semua', fn ($q) => $q->where('status', $status))
            ->chunkById(1000, function ($chunk) use (&$rows, $max) {
                foreach ($chunk as $c) {
                    $rows[] = [
                        $c->id, $c->created_at, $c->customer?->customer_id, $c->customer?->name, $c->customer?->whatsapp,
                        $c->invoice?->invoice_number, $c->period_start, $c->period_end, $c->stop_date,
                        (int) $c->total_days, (int) $c->days_unused, (float) $c->base_amount, (float) $c->amount,
                        $c->statusLabel(), $c->decided_at, $c->decider?->name, $c->note,
                    ];
                    if (count($rows) >= $max) return false;
                }
            });

        $headings = ['ID Kredit', 'Dibuat', 'ID Pelanggan', 'Nama Pelanggan', 'No. WA', 'No. Invoice', 'Periode Mulai',
                     'Periode Selesai', 'Tanggal Berhenti', 'Total Hari', 'Sisa Hari', 'Nilai Invoice', 'Nilai Kredit',
                     'Status', 'Diputuskan', 'Diputuskan Oleh', 'Catatan'];
        return Excel::download(new RowsExport('Kredit Berhenti', $headings, $rows),
            'kredit-berhenti-' . ($status ?: 'semua') . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function update(Request $request, int $credit)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'decision' => 'required|in:credited,refunded_cash,rejected',
            'note'     => 'nullable|string|max:490',
        ]);
        $row = CreditModel::on(DB::getDefaultConnection())->findOrFail($credit);
        try {
            TerminationCredit::decide($row, $data['decision'], auth()->id(), $data['note'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $label = CreditModel::STATUS_LABELS[$data['decision']];
        return back()->with('success', "Kredit #{$row->id} (Rp " . number_format((float) $row->amount, 0, ',', '.') . ") diputuskan: {$label}.");
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'termination_credit_enabled'  => 'nullable',
            'termination_credit_min_days' => 'nullable|integer|min:0|max:31',
        ]);
        TerminationCredit::saveSettings($data);
        return back()->with('success', 'Pengaturan Kredit Berhenti Langganan disimpan.');
    }
}
