<?php

namespace App\Support;

use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\ResellerDeposit;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Logika mode reseller "Setoran ke ISP".
 *
 * - Mode berlaku per interval waktu (riwayat di reseller_mode_histories). Semua
 *   perhitungan memakai mode yang aktif pada `invoices.paid_at`, sehingga
 *   berpindah mode tidak pernah menghitung invoice dua kali:
 *     bagi_hasil → saldo komisi hanya dari invoice yang dibayar saat bagi_hasil,
 *     setoran    → kewajiban setor hanya dari invoice yang dibayar saat setoran.
 * - Reseller tanpa riwayat = resellers.revenue_mode untuk seluruh waktu.
 * - Periode = bulan kalender (Y-m) berdasarkan paid_at. Jatuh tempo = tanggal
 *   setoran_due_day pada bulan berikutnya.
 */
class ResellerSetoran
{
    public const PROOF_DISK   = 'public';         // sama dengan bukti pencairan (withdrawals/proof)
    public const PROOF_FOLDER = 'setoran/proof';

    private const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    // ─── Mode & interval ────────────────────────────────────────────────────

    /**
     * Daftar interval mode yang menutup seluruh waktu, urut kronologis.
     * from null = -∞, to null = +∞. Interval berurutan dengan mode sama digabung.
     *
     * @return array<int, array{mode:string, from:?Carbon, to:?Carbon}>
     */
    public static function modeIntervals(Reseller $r): array
    {
        $current = $r->currentMode();
        $rows = $r->modeHistories()->orderBy('effective_at')->orderBy('id')->get();

        if ($rows->isEmpty()) {
            return [['mode' => $current, 'from' => null, 'to' => null]];
        }

        $norm = fn ($m) => $m === Reseller::MODE_SETORAN ? Reseller::MODE_SETORAN : Reseller::MODE_BAGI_HASIL;

        // Titik perpindahan: [waktu, mode baru]
        $points = [];
        foreach ($rows as $h) {
            $points[] = [Carbon::parse($h->effective_at), $norm($h->to_mode)];
        }
        // Kolom revenue_mode berubah tanpa riwayat (mis. diubah manual) → anggap
        // berlaku sejak revenue_mode_changed_at (atau sejak perpindahan terakhir).
        $lastMode = end($points)[1];
        if ($lastMode !== $current) {
            $lastAt = end($points)[0];
            $at = $r->revenue_mode_changed_at ? Carbon::parse($r->revenue_mode_changed_at) : $lastAt;
            $points[] = [$at->lt($lastAt) ? $lastAt->copy() : $at, $current];
        }

        $raw = [['mode' => $norm($rows->first()->from_mode), 'from' => null, 'to' => null]];
        foreach ($points as [$at, $mode]) {
            $raw[count($raw) - 1]['to'] = $at->copy();
            $raw[] = ['mode' => $mode, 'from' => $at->copy(), 'to' => null];
        }

        // Buang interval nol-durasi & gabungkan yang bersebelahan dengan mode sama
        $out = [];
        foreach ($raw as $iv) {
            if ($iv['from'] && $iv['to'] && $iv['to']->lte($iv['from'])) continue;
            $n = count($out);
            if ($n && $out[$n - 1]['mode'] === $iv['mode']) {
                $out[$n - 1]['to'] = $iv['to'];
                continue;
            }
            if ($n) {
                // Jaga kontinuitas setelah interval nol-durasi dibuang
                $out[$n - 1]['to'] = $iv['from'];
            }
            $out[] = $iv;
        }
        return $out ?: [['mode' => $current, 'from' => null, 'to' => null]];
    }

    /** Mode yang berlaku pada waktu $at. */
    public static function modeAt(Reseller $r, $at): string
    {
        $at = $at instanceof Carbon ? $at : Carbon::parse($at);
        foreach (self::modeIntervals($r) as $iv) {
            if (($iv['from'] === null || $at->gte($iv['from'])) && ($iv['to'] === null || $at->lt($iv['to']))) {
                return $iv['mode'];
            }
        }
        return $r->currentMode();
    }

    /**
     * Batasi query invoice ke invoice yang dibayar (invoices.paid_at) saat mode $mode aktif.
     * - Tanpa riwayat & mode sekarang == $mode → no-op (query lama tidak berubah).
     * - Mode tidak pernah berlaku → whereRaw('1=0').
     * - Selain itu → where( (paid_at >= from AND paid_at < to) OR ... ).
     *   Interval pertama (from = -∞) juga mencakup paid_at NULL (data lama).
     */
    public static function scopePaidInMode($invoiceQuery, Reseller $r, string $mode)
    {
        $intervals = self::modeIntervals($r);

        $mine = array_values(array_filter($intervals, fn ($iv) => $iv['mode'] === $mode));
        if (!$mine) {
            return $invoiceQuery->whereRaw('1 = 0');
        }
        foreach ($mine as $iv) {
            if ($iv['from'] === null && $iv['to'] === null) {
                return $invoiceQuery; // berlaku sepanjang waktu
            }
        }

        $col = 'invoices.paid_at';
        return $invoiceQuery->where(function ($q) use ($mine, $col) {
            foreach ($mine as $iv) {
                $q->orWhere(function ($w) use ($iv, $col) {
                    if ($iv['from'] === null) {
                        $w->where(function ($x) use ($iv, $col) {
                            $x->whereNull($col)->orWhere($col, '<', $iv['to']->toDateTimeString());
                        });
                        return;
                    }
                    $w->where($col, '>=', $iv['from']->toDateTimeString());
                    if ($iv['to'] !== null) {
                        $w->where($col, '<', $iv['to']->toDateTimeString());
                    }
                });
            }
        });
    }

    // ─── Kewajiban setoran ──────────────────────────────────────────────────

    /**
     * Kewajiban setor untuk invoice lunas yang dibayar di [$start, $end] saat mode setoran.
     *
     * @return array{revenue:int, invoice_count:int, basis:string, percent:?float, flat:?float, amount:int}
     */
    public static function obligation(Reseller $r, $start, $end): array
    {
        $start = $start instanceof Carbon ? $start : Carbon::parse($start);
        $end   = $end instanceof Carbon ? $end : Carbon::parse($end);

        $q = Invoice::query()
            ->where('invoices.status', 'paid')
            ->whereHas('customer', fn ($c) => $c->where('reseller_id', $r->id))
            ->whereBetween('invoices.paid_at', [$start->toDateTimeString(), $end->toDateTimeString()]);
        self::scopePaidInMode($q, $r, Reseller::MODE_SETORAN);

        $revenue = (int) round((float) (clone $q)->sum(DB::raw('invoices.total_amount - COALESCE(invoices.admin_fee, 0)')));
        $count   = (int) (clone $q)->count();

        $basis   = $r->setoran_basis === Reseller::BASIS_PER_INVOICE ? Reseller::BASIS_PER_INVOICE : Reseller::BASIS_PERCENT;
        $percent = $r->setoran_percent !== null ? (float) $r->setoran_percent : null;
        $flat    = $r->setoran_flat_amount !== null ? (float) $r->setoran_flat_amount : null;

        $amount = $basis === Reseller::BASIS_PER_INVOICE
            ? (int) round($count * (float) ($flat ?? 0))
            : (int) round(max(0, $revenue) * (float) ($percent ?? 0) / 100);

        return [
            'revenue'       => max(0, $revenue),
            'invoice_count' => $count,
            'basis'         => $basis,
            'percent'       => $percent,
            'flat'          => $flat,
            'amount'        => max(0, $amount),
        ];
    }

    /** Label periode Indonesia, mis. "November 2026". */
    public static function periodLabel(string $period): string
    {
        $d = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
        return self::MONTHS[(int) $d->month] . ' ' . $d->year;
    }

    /** Jatuh tempo periode: tanggal setoran_due_day (di-clamp) bulan berikutnya. */
    public static function dueDate(Reseller $r, string $period): Carbon
    {
        $next = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay()->addMonthNoOverflow();
        $day  = (int) ($r->setoran_due_day ?: 10);
        $day  = max(1, min($day, $next->daysInMonth));
        return $next->day($day)->endOfDay();
    }

    /**
     * Ringkasan satu periode (Y-m).
     *
     * @return array{period:string, label:string, obligation:array, approved:int, pending:int,
     *               outstanding:int, due_date:Carbon, status:string}
     */
    public static function periodSummary(Reseller $r, string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
        $end   = $start->copy()->endOfMonth();

        $obligation = self::obligation($r, $start, $end);

        $sums = $r->deposits()->where('period', $period)
            ->selectRaw('status, SUM(amount) as total')->groupBy('status')
            ->pluck('total', 'status');
        $approved = (int) round((float) ($sums[ResellerDeposit::STATUS_APPROVED] ?? 0));
        $pending  = (int) round((float) ($sums[ResellerDeposit::STATUS_PENDING] ?? 0));

        $outstanding = max(0, $obligation['amount'] - $approved);
        $due = self::dueDate($r, $period);

        if ($obligation['amount'] <= 0) {
            $status = 'nihil';
        } elseif ($outstanding <= 0) {
            $status = 'lunas';
        } elseif (now()->gt($due)) {
            $status = 'terlambat';
        } else {
            $status = 'belum';
        }

        return [
            'period'      => $period,
            'label'       => self::periodLabel($period),
            'obligation'  => $obligation,
            'approved'    => $approved,
            'pending'     => $pending,
            'outstanding' => $outstanding,
            'due_date'    => $due,
            'status'      => $status,
        ];
    }

    /**
     * Ringkasan per bulan dari bulan setoran pertama (atau bulan ini) s/d bulan ini,
     * terbaru dulu. $limit null = semua.
     */
    public static function periods(Reseller $r, ?int $limit = 12): array
    {
        $now   = now()->startOfMonth();
        $first = self::firstSetoranMonth($r) ?? $now->copy();
        if ($first->gt($now)) $first = $now->copy();

        $out = [];
        for ($m = $now->copy(); $m->gte($first); $m->subMonthNoOverflow()) {
            $out[] = self::periodSummary($r, $m->format('Y-m'));
            if ($limit !== null && count($out) >= $limit) break;
        }
        return $out;
    }

    /** Total kewajiban yang belum disetor (approved) dari semua periode. */
    public static function outstandingTotal(Reseller $r): int
    {
        return (int) array_sum(array_column(self::periods($r, null), 'outstanding'));
    }

    /** Total setoran yang masih menunggu verifikasi admin. */
    public static function pendingTotal(Reseller $r): int
    {
        return (int) round((float) $r->deposits()->where('status', ResellerDeposit::STATUS_PENDING)->sum('amount'));
    }

    /** Bulan pertama mode setoran berlaku / ada setoran tercatat. */
    private static function firstSetoranMonth(Reseller $r): ?Carbon
    {
        $cands = [];
        foreach (self::modeIntervals($r) as $iv) {
            if ($iv['mode'] !== Reseller::MODE_SETORAN) continue;
            if ($iv['from'] !== null) {
                $cands[] = $iv['from']->copy()->startOfMonth();
            } else {
                // Setoran sejak awal: mulai dari invoice lunas pertama / tanggal dibuat
                $firstPaid = Invoice::query()->where('invoices.status', 'paid')
                    ->whereHas('customer', fn ($c) => $c->where('reseller_id', $r->id))
                    ->whereNotNull('invoices.paid_at')->min('invoices.paid_at');
                $base = $firstPaid ?: $r->created_at;
                if ($base) $cands[] = Carbon::parse($base)->startOfMonth();
            }
            break; // interval setoran pertama sudah paling awal
        }
        $firstDeposit = $r->deposits()->min('period');
        if ($firstDeposit && preg_match('/^\d{4}-\d{2}$/', $firstDeposit)) {
            $cands[] = Carbon::createFromFormat('Y-m-d', $firstDeposit . '-01')->startOfDay();
        }
        if (!$cands) return null;
        usort($cands, fn ($a, $b) => $a <=> $b);
        return $cands[0];
    }

    // ─── Switch mode ────────────────────────────────────────────────────────

    /**
     * Pindah mode (berlaku sekarang). Tidak melakukan apa-apa jika mode sama.
     *
     * @return array{changed:bool, warning:?string}
     */
    public static function switchMode(Reseller $r, string $to, ?int $userId = null, ?string $note = null): array
    {
        if (!in_array($to, Reseller::MODES, true)) {
            throw new \InvalidArgumentException("Mode reseller tidak dikenal: {$to}");
        }
        $from = $r->currentMode();
        if ($from === $to) {
            return ['changed' => false, 'warning' => null];
        }

        $warning = null;
        if ($from === Reseller::MODE_SETORAN) {
            $out = self::outstandingTotal($r);
            if ($out > 0) {
                $warning = 'Masih ada kewajiban setoran Rp ' . number_format($out, 0, ',', '.')
                    . ' yang belum dilunasi. Kewajiban tersebut tetap harus disetor.';
            }
        }

        $conn = $r->getConnectionName() ?: config('database.default');
        DB::connection($conn)->transaction(function () use ($r, $from, $to, $userId, $note) {
            $now = now();
            $r->modeHistories()->create([
                'from_mode'    => $from,
                'to_mode'      => $to,
                'effective_at' => $now,
                'changed_by'   => $userId,
                'note'         => $note !== null ? mb_substr($note, 0, 255) : null,
            ]);
            $r->forceFill(['revenue_mode' => $to, 'revenue_mode_changed_at' => $now])->save();
        });
        $r->unsetRelation('modeHistories');

        return ['changed' => true, 'warning' => $warning];
    }

    // ─── Bukti setoran ──────────────────────────────────────────────────────

    /** Simpan bukti setoran (gambar dikompres, PDF apa adanya) → path di disk public. */
    public static function storeProof(UploadedFile $file, Reseller $r): string
    {
        $folder = self::PROOF_FOLDER . '/' . $r->id;
        $isPdf  = strtolower($file->getClientOriginalExtension()) === 'pdf' || $file->getMimeType() === 'application/pdf';
        if ($isPdf) {
            return $file->store($folder, self::PROOF_DISK);
        }
        $uploader = new class {
            use CompressesImageUpload;
            public function put(UploadedFile $f, string $folder, string $disk): string
            {
                return $this->storeUpload($f, $folder, $disk);
            }
        };
        return $uploader->put($file, $folder, self::PROOF_DISK);
    }

    /** Stream file bukti setoran (404 jika tidak ada). */
    public static function proofResponse(ResellerDeposit $d)
    {
        $disk = Storage::disk(self::PROOF_DISK);
        abort_unless($d->proof_path && $disk->exists($d->proof_path), 404);
        return $disk->response($d->proof_path);
    }

    // ─── Verifikasi admin ───────────────────────────────────────────────────

    /** Setujui setoran pending. Return false jika status bukan pending. */
    public static function approve(ResellerDeposit $d, int $userId): bool
    {
        if ($d->status !== ResellerDeposit::STATUS_PENDING) return false;
        $d->update([
            'status'        => ResellerDeposit::STATUS_APPROVED,
            'approved_by'   => $userId,
            'approved_at'   => now(),
            'reject_reason' => null,
        ]);
        self::notify('approved', $d);
        return true;
    }

    /** Tolak setoran pending dengan alasan. Return false jika status bukan pending. */
    public static function reject(ResellerDeposit $d, int $userId, string $reason): bool
    {
        if ($d->status !== ResellerDeposit::STATUS_PENDING) return false;
        $d->update([
            'status'        => ResellerDeposit::STATUS_REJECTED,
            'approved_by'   => $userId,
            'approved_at'   => now(),
            'reject_reason' => mb_substr($reason, 0, 255),
        ]);
        self::notify('rejected', $d);
        return true;
    }

    /**
     * Kirim notifikasi via App\Support\ResellerSetoranNotifier (jika ada).
     * $event: submitted | approved | rejected. Kegagalan notifikasi tidak menggagalkan proses.
     */
    public static function notify(string $event, ResellerDeposit $d): void
    {
        $cls = 'App\\Support\\ResellerSetoranNotifier';
        if (!class_exists($cls) || !method_exists($cls, $event)) return;
        try {
            $m = new \ReflectionMethod($cls, $event);
            $m->isStatic() ? $cls::$event($d) : app($cls)->{$event}($d);
        } catch (\Throwable $e) {
            Log::warning("ResellerSetoran notify {$event} gagal: " . $e->getMessage());
        }
    }
}
