<?php
namespace App\Http\Controllers;

use App\Models\Reseller;
use App\Models\ResellerDeposit;
use App\Support\ResellerSetoran;
use Illuminate\Http\Request;

/**
 * Admin: mode reseller "Bagi Hasil" ⇄ "Setoran ke ISP" + verifikasi setoran (deposit) mitra.
 */
class KemitraanSetoranController extends Controller
{
    private function guardReseller(int $resellerId): void
    {
        $sr = safe_reseller_ids();
        abort_if($sr !== null && !in_array($resellerId, $sr), 404);
    }

    /** Aksi tulis: Developer/Administrator selalu boleh; role lain butuh permission "{menu}.edit". */
    private function guardEdit(string $menu): void
    {
        abort_unless((bool) auth()->user()?->canEditMenu($menu), 403, 'Anda hanya memiliki akses lihat.');
    }

    /** Reseller yang pernah / sedang memakai mode setoran. */
    private function setoranResellers()
    {
        return Reseller::safeMode()
            ->where(function ($q) {
                $q->where('revenue_mode', Reseller::MODE_SETORAN)
                  ->orWhereHas('modeHistories', fn($h) => $h->where('to_mode', Reseller::MODE_SETORAN));
            })
            ->orderBy('name')
            ->get();
    }

    public function switchMode(Request $request, Reseller $reseller)
    {
        $this->guardReseller($reseller->id);
        $this->guardEdit('kemitraan.resellers');
        $data = $request->validate([
            'mode' => 'required|in:' . Reseller::MODE_BAGI_HASIL . ',' . Reseller::MODE_SETORAN,
            'note' => 'nullable|string|max:255',
        ]);

        $res = ResellerSetoran::switchMode($reseller, $data['mode'], auth()->id(), $data['note'] ?? null);
        $reseller->refresh();

        if (empty($res['changed'])) {
            return back()->with('success', "Reseller {$reseller->name} sudah memakai sistem {$reseller->modeLabel()}.");
        }

        $redirect = back()->with('success', "Sistem reseller {$reseller->name} berhasil diubah ke {$reseller->modeLabel()}.");
        if (!empty($res['warning'])) {
            $redirect->with('warning', $res['warning']);
        }
        return $redirect;
    }

    public function index(Request $request)
    {
        $sr = safe_reseller_ids();
        $status     = $request->input('status');
        $resellerId = $request->input('reseller_id');
        $period     = $request->input('period');
        if ($period && !preg_match('/^\d{4}-\d{2}$/', $period)) $period = null;

        $base = ResellerDeposit::query()->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr));

        $deposits = (clone $base)->with(['reseller', 'submitter', 'approver'])
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn($q) => $q->where('status', $status))
            ->when($resellerId, fn($q) => $q->where('reseller_id', (int) $resellerId))
            ->when($period, fn($q) => $q->where('period', $period))
            ->latest()
            ->paginate(20)->withQueryString();

        $stats = [
            'pending'         => (clone $base)->where('status', ResellerDeposit::STATUS_PENDING)->count(),
            'pending_amount'  => (float) (clone $base)->where('status', ResellerDeposit::STATUS_PENDING)->sum('amount'),
            'approved_month'  => (float) (clone $base)->where('status', ResellerDeposit::STATUS_APPROVED)
                                    ->whereBetween('approved_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'),
            'rejected'        => (clone $base)->where('status', ResellerDeposit::STATUS_REJECTED)->count(),
        ];

        // Ringkasan kewajiban per reseller (mode setoran / pernah setoran)
        $summaries = [];
        $setoranResellers = $this->setoranResellers();
        foreach ($setoranResellers as $r) {
            if ($resellerId && (int) $resellerId !== $r->id) continue;
            $summaries[] = [
                'reseller'    => $r,
                'periods'     => ResellerSetoran::periods($r, 6),
                'outstanding' => ResellerSetoran::outstandingTotal($r),
                'pending'     => ResellerSetoran::pendingTotal($r),
            ];
        }
        $stats['outstanding'] = array_sum(array_column($summaries, 'outstanding'));

        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name', 'revenue_mode']);
        $canEdit   = (bool) auth()->user()?->canEditMenu('kemitraan.setoran.index');

        return view('kemitraan.setoran', compact(
            'deposits', 'stats', 'summaries', 'setoranResellers', 'resellers', 'status', 'resellerId', 'period', 'canEdit'
        ));
    }

    /** Admin mencatat setoran yang sudah diterima (tunai/transfer) — langsung disetujui. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'reseller_id' => 'required|integer|exists:resellers,id',
            'period'      => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'amount'      => 'required|numeric|min:1',
            'method'      => 'required|in:transfer,cash,gateway',
            'bank_name'   => 'nullable|string|max:100',
            'reference'   => 'nullable|string|max:100',
            'notes'       => 'nullable|string|max:1000',
            'proof'       => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif,pdf|max:10240',
        ], [
            'period.regex' => 'Format periode harus YYYY-MM.',
        ]);

        $reseller = Reseller::findOrFail($data['reseller_id']);
        $this->guardReseller($reseller->id);
        $this->guardEdit('kemitraan.setoran.index');

        $everSetoran = $reseller->isSetoran()
            || $reseller->modeHistories()->where('to_mode', Reseller::MODE_SETORAN)->exists();
        if (!$everSetoran) {
            return back()->withInput()->with('error', "Reseller {$reseller->name} tidak memakai sistem Setoran ke ISP.");
        }

        $proofPath = $request->hasFile('proof')
            ? ResellerSetoran::storeProof($request->file('proof'), $reseller)
            : null;

        \Illuminate\Support\Facades\DB::transaction(function () use ($reseller, $data, $proofPath) {
            $deposit = ResellerDeposit::create([
                'reseller_id'  => $reseller->id,
                'period'       => $data['period'],
                'amount'       => $data['amount'],
                'method'       => $data['method'],
                'bank_name'    => $data['bank_name'] ?? null,
                'reference'    => $data['reference'] ?? null,
                'proof_path'   => $proofPath,
                'notes'        => $data['notes'] ?? null,
                'status'       => ResellerDeposit::STATUS_PENDING,
                'submitted_by' => auth()->id(),
            ]);
            // Disetujui langsung via service (sekaligus kirim notifikasi 'approved' ke reseller).
            ResellerSetoran::approve($deposit, (int) auth()->id());
        });

        return back()->with('success', 'Setoran Rp ' . number_format($data['amount'], 0, ',', '.')
            . " dari {$reseller->name} berhasil dicatat & disetujui.");
    }

    public function approve(Request $request, ResellerDeposit $deposit)
    {
        $this->guardReseller($deposit->reseller_id);
        $this->guardEdit('kemitraan.setoran.index');
        if (!ResellerSetoran::approve($deposit, (int) auth()->id())) {
            return back()->with('error', 'Hanya setoran berstatus Menunggu yang dapat disetujui.');
        }

        return back()->with('success', 'Setoran Rp ' . number_format($deposit->amount, 0, ',', '.') . ' disetujui.');
    }

    public function reject(Request $request, ResellerDeposit $deposit)
    {
        $this->guardReseller($deposit->reseller_id);
        $this->guardEdit('kemitraan.setoran.index');
        $data = $request->validate([
            'reason' => 'required|string|max:255',
        ], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        if (!ResellerSetoran::reject($deposit, (int) auth()->id(), $data['reason'])) {
            return back()->with('error', 'Hanya setoran berstatus Menunggu yang dapat ditolak.');
        }

        return back()->with('success', 'Setoran ditolak.');
    }

    public function proof(ResellerDeposit $deposit)
    {
        $this->guardReseller($deposit->reseller_id);
        abort_if(!$deposit->proof_path, 404);
        return ResellerSetoran::proofResponse($deposit);
    }
}
