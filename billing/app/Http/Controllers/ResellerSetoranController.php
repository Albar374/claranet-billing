<?php
namespace App\Http\Controllers;

use App\Models\Reseller;
use App\Models\ResellerDeposit;
use App\Support\ResellerSetoran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Portal Reseller — Setoran ke ISP.
 *
 * Berlaku untuk reseller mode "setoran": mitra menagih & menyimpan pembayaran pelanggan,
 * lalu wajib menyetorkan bagian ISP per bulan. Reseller mengajukan setoran + bukti,
 * admin memverifikasi (approve / reject) dari menu Kemitraan.
 */
class ResellerSetoranController extends Controller
{
    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    /** Reseller pernah (atau sedang) berada di mode setoran? */
    private function everSetoran(Reseller $r): bool
    {
        if ($r->isSetoran()) {
            return true;
        }
        return $r->modeHistories()->where('to_mode', Reseller::MODE_SETORAN)->exists();
    }

    public function index(Request $request)
    {
        $r = $this->reseller();
        $isSetoran   = $r->isSetoran();
        $everSetoran = $this->everSetoran($r);

        $periods      = [];
        $current      = null;
        $outstanding  = 0;
        $pendingTotal = 0;
        $nextDue      = null;
        $defaultPeriod = now()->format('Y-m');
        $deposits     = collect();

        if ($everSetoran) {
            $periods      = ResellerSetoran::periods($r, 12);
            $current      = ResellerSetoran::periodSummary($r, now()->format('Y-m'));
            $outstanding  = ResellerSetoran::outstandingTotal($r);
            $pendingTotal = ResellerSetoran::pendingTotal($r);

            // Periode tertua yang masih punya sisa → default form & jatuh tempo berikutnya.
            $withOutstanding = collect($periods)->filter(fn ($p) => ($p['outstanding'] ?? 0) > 0);
            if ($withOutstanding->isNotEmpty()) {
                $oldest        = $withOutstanding->last();
                $defaultPeriod = $oldest['period'];
                $nextDue       = $oldest['due_date'];
            } elseif ($current) {
                $nextDue = $current['due_date'];
            }

            $deposits = ResellerDeposit::where('reseller_id', $r->id)
                ->latest()
                ->paginate(10)
                ->withQueryString();
        }

        // Opsi periode untuk form: semua periode yang tercatat (terbaru dulu).
        $periodOptions = collect($periods)->map(fn ($p) => [
            'value'       => $p['period'],
            'label'       => $p['label'],
            'outstanding' => (int) ($p['outstanding'] ?? 0),
        ])->values()->all();

        // Penjelasan dasar perhitungan kewajiban setor.
        if (($r->setoran_basis ?? Reseller::BASIS_PERCENT) === Reseller::BASIS_PER_INVOICE) {
            $basisLabel = 'Rp ' . number_format((float) $r->setoran_flat_amount, 0, ',', '.') . ' per invoice lunas';
            $basisDesc  = 'Kewajiban setor = jumlah invoice pelanggan yang lunas di bulan tersebut × Rp '
                        . number_format((float) $r->setoran_flat_amount, 0, ',', '.') . '.';
        } else {
            $pct = rtrim(rtrim(number_format((float) $r->setoran_percent, 2, ',', '.'), '0'), ',');
            $basisLabel = 'Bagian ISP ' . $pct . '% dari pendapatan';
            $basisDesc  = 'Kewajiban setor = ' . $pct . '% × pendapatan bersih (total invoice lunas dikurangi biaya admin) di bulan tersebut.';
        }
        $dueDay = (int) ($r->setoran_due_day ?: 10);

        $modeSince = $r->revenue_mode_changed_at;

        return view('reseller_portal.setoran', compact(
            'r', 'isSetoran', 'everSetoran', 'periods', 'current', 'outstanding', 'pendingTotal',
            'nextDue', 'defaultPeriod', 'deposits', 'periodOptions', 'basisLabel', 'basisDesc',
            'dueDay', 'modeSince'
        ));
    }

    public function store(Request $request)
    {
        $r = $this->reseller();
        abort_unless($this->everSetoran($r), 403, 'Akun Anda tidak dalam mode Setoran ke ISP.');

        $lock = Cache::lock("reseller-deposit:{$r->id}", 10);
        if (!$lock->get()) {
            return redirect()->route('reseller.setoran')
                ->with('error', 'Permintaan sedang diproses, mohon tunggu sebentar.');
        }

        try {
            $data = $request->validate([
                'amount'    => 'required|numeric|min:1',
                'period'    => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
                'method'    => 'required|in:' . implode(',', ResellerDeposit::METHODS),
                'bank_name' => 'nullable|string|max:100',
                'reference' => 'nullable|string|max:150',
                'notes'     => 'nullable|string|max:500',
                'proof'     => 'required|file|mimes:jpg,jpeg,png,webp,gif,heic,heif,pdf|max:10240',
            ], [
                'amount.min'     => 'Nominal setoran harus lebih dari 0.',
                'proof.required' => 'Bukti setoran wajib diunggah.',
                'proof.mimes'    => 'Bukti setoran harus berupa gambar (JPG, PNG, WEBP, GIF, HEIC) atau PDF.',
                'proof.max'      => 'Ukuran bukti setoran maksimal 10 MB.',
                'period.regex'   => 'Format periode tidak valid.',
            ]);

            $period = $data['period'] ?? null;
            if (!$period) {
                $oldest = collect(ResellerSetoran::periods($r, 24))
                    ->filter(fn ($p) => ($p['outstanding'] ?? 0) > 0)
                    ->last();
                $period = $oldest['period'] ?? now()->format('Y-m');
            }
            if ($period > now()->format('Y-m')) {
                return back()->withInput()->with('error', 'Periode setoran tidak boleh melebihi bulan berjalan.');
            }

            $path = ResellerSetoran::storeProof($request->file('proof'), $r);

            $deposit = ResellerDeposit::create([
                'reseller_id'  => $r->id,
                'period'       => $period,
                'amount'       => round((float) $data['amount']),
                'method'       => $data['method'],
                'bank_name'    => $data['bank_name'] ?? null,
                'reference'    => $data['reference'] ?? null,
                'notes'        => $data['notes'] ?? null,
                'proof_path'   => $path,
                'status'       => ResellerDeposit::STATUS_PENDING,
                'submitted_by' => Auth::id(),
            ]);

            // Notifikasi admin (guard class_exists + try/catch ada di dalam notify()).
            ResellerSetoran::notify('submitted', $deposit);

            return redirect()->route('reseller.setoran')
                ->with('success', 'Setoran berhasil diajukan dan menunggu verifikasi admin.');
        } finally {
            $lock->release();
        }
    }

    public function cancel(ResellerDeposit $deposit)
    {
        $r = $this->reseller();
        abort_if((int) $deposit->reseller_id !== (int) $r->id, 403);
        abort_if($deposit->status !== ResellerDeposit::STATUS_PENDING, 422, 'Setoran ini tidak bisa dibatalkan karena sudah diverifikasi admin.');

        if ($deposit->proof_path) {
            try {
                Storage::disk(ResellerSetoran::PROOF_DISK)->delete($deposit->proof_path);
            } catch (\Throwable) {
                // file bukti gagal dihapus — tidak menghalangi pembatalan
            }
        }

        $deposit->delete();

        return redirect()->route('reseller.setoran')
            ->with('success', 'Pengajuan setoran berhasil dibatalkan.');
    }

    public function proof(ResellerDeposit $deposit)
    {
        $r = $this->reseller();
        abort_if((int) $deposit->reseller_id !== (int) $r->id, 403);

        return ResellerSetoran::proofResponse($deposit);
    }
}
