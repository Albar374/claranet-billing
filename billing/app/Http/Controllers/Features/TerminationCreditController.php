<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\TerminationCredit as CreditModel;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Churn\TerminationCredit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
