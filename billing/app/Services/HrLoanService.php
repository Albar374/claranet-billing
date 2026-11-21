<?php

namespace App\Services;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\HrEmployee;
use App\Models\HrLoan;
use App\Models\HrLoanRepayment;
use App\Models\HrPayslip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Kasbon / pinjaman karyawan:
 *   karyawan ajukan (PENDING) → HR setujui (APPROVED: nominal, cicilan, periode mulai) / tolak
 *   → Finance cairkan (ACTIVE: transaksi kas expense "Kasbon Karyawan", reference = loan_number)
 *   → dipotong di slip gaji REGULAR (PayrollService/PayrollCalculator, potongan LOAN_<id>; repayment PAYROLL
 *     ditulis saat periode dibayar) atau dilunasi manual Finance (income "Pelunasan Kasbon" + repayment MANUAL)
 *   → PAID_OFF bila sisa 0.
 * Kategori kasbon ber-flag exclude_from_pl (perpindahan neraca: tidak masuk Laba Rugi; tampil sebagai
 * aset "Piutang Karyawan (Kasbon)" di Posisi Keuangan).
 */
class HrLoanService
{
    public const DISBURSE_CATEGORY = 'Kasbon Karyawan';
    public const REPAY_CATEGORY    = 'Pelunasan Kasbon';
    public const MAX_INSTALLMENTS  = 24;

    /** Pengaturan (tabel settings, group "payroll") + default. */
    public const SETTINGS = [
        'loan_max_amount'       => ['0', 'Maksimal nominal kasbon per pengajuan (0 = tanpa batas)'],
        'loan_max_installments' => ['12', 'Maksimal jumlah cicilan kasbon (bulan, 1–24)'],
        'loan_max_active'       => ['1', 'Maksimal kasbon aktif/menunggu per karyawan (0 = tanpa batas)'],
    ];

    public function __construct(private AbsensiService $absensi, private HrNotifier $notifier)
    {
    }

    // ── Pengaturan ───────────────────────────────────────────────────────────
    public static function setting(string $key): string
    {
        return (string) setting($key, self::SETTINGS[$key][0] ?? '');
    }

    public static function maxAmount(): float
    {
        return max(0, (float) self::setting('loan_max_amount'));
    }

    public static function maxInstallments(): int
    {
        $n = (int) self::setting('loan_max_installments');
        return $n >= 1 ? min(self::MAX_INSTALLMENTS, $n) : self::MAX_INSTALLMENTS;
    }

    public static function maxActive(): int
    {
        return max(0, (int) self::setting('loan_max_active'));
    }

    public static function rupiah(float $n): string
    {
        return 'Rp ' . number_format($n, 0, ',', '.');
    }

    /** Karyawan masih boleh mengajukan kasbon baru (batas loan_max_active)? */
    public static function canApply(HrEmployee $e): bool
    {
        $max = self::maxActive();
        return $max === 0 || HrLoan::where('employee_id', $e->id)->whereIn('status', HrLoan::OPEN)->count() < $max;
    }

    /** Cicilan per bulan = ceil(pokok / cicilan), dibulatkan rupiah. */
    public static function installmentFor(float $amount, int $installments): float
    {
        return (float) ceil(round($amount) / max(1, $installments));
    }

    // ── Alur ─────────────────────────────────────────────────────────────────
    /** @param array{amount:numeric, installments:int, purpose:string} $data */
    public function submit(HrEmployee $e, array $data): HrLoan
    {
        $amount       = round((float) ($data['amount'] ?? 0));
        $installments = (int) ($data['installments'] ?? 0);
        $purpose      = trim((string) ($data['purpose'] ?? ''));

        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => 'Nominal kasbon harus lebih dari Rp 0.']);
        }
        if (($max = self::maxAmount()) > 0 && $amount > $max) {
            throw ValidationException::withMessages(['amount' => 'Nominal kasbon maksimal ' . self::rupiah($max) . '.']);
        }
        if ($installments < 1 || $installments > self::maxInstallments()) {
            throw ValidationException::withMessages(['installments' => 'Jumlah cicilan harus 1–' . self::maxInstallments() . ' bulan.']);
        }
        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'Tulis keperluan kasbon.']);
        }
        if (!$e->is_active) {
            throw ValidationException::withMessages(['employee' => 'Karyawan tidak aktif tidak bisa mengajukan kasbon.']);
        }

        $loan = DB::transaction(function () use ($e, $amount, $installments, $purpose) {
            // Kunci baris karyawan agar dua pengajuan bersamaan tidak melewati batas kasbon aktif.
            HrEmployee::whereKey($e->id)->lockForUpdate()->first();
            $max = self::maxActive();
            if ($max > 0 && HrLoan::where('employee_id', $e->id)->whereIn('status', HrLoan::OPEN)->count() >= $max) {
                throw ValidationException::withMessages(['amount' => "Anda masih memiliki {$max} kasbon yang berjalan/menunggu persetujuan. Lunasi atau batalkan dulu sebelum mengajukan lagi."]);
            }

            return HrLoan::create([
                'loan_number'        => self::nextNumber(),
                'employee_id'        => $e->id,
                'amount'             => $amount,
                'installments'       => $installments,
                'installment_amount' => self::installmentFor($amount, $installments),
                'paid_amount'        => 0,
                'remaining'          => 0,
                'purpose'            => mb_substr($purpose, 0, 255),
                'status'             => 'PENDING',
            ]);
        });

        $this->log('CREATE_LOAN', $loan, "{$e->full_name} mengajukan kasbon {$loan->loan_number} (" . self::rupiah($amount) . ", {$installments}x)",
            ['amount' => $amount, 'installments' => $installments], 'EMPLOYEE', $e);

        $this->safeNotifyMany(HrAccess::usersWithEdit('absensi.loans.index'), 'loan.submitted', 'Kasbon perlu persetujuan',
            "{$e->full_name} mengajukan kasbon {$loan->loan_number} sebesar " . self::rupiah($amount) . " ({$installments}x cicilan). Keperluan: {$loan->purpose}",
            self::url('absensi.loans.show', $loan), $e->user_id);

        return $loan;
    }

    public function approve(HrLoan $l, User $by, ?float $amount = null, ?int $installments = null, ?string $startPeriod = null): HrLoan
    {
        if ($startPeriod !== null && $startPeriod !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $startPeriod)) {
            throw ValidationException::withMessages(['start_period' => 'Format periode mulai potong harus YYYY-MM.']);
        }

        $loan = $this->locked($l, function (HrLoan $loan) use ($by, $amount, $installments, $startPeriod) {
            if ($loan->status !== 'PENDING') {
                throw ValidationException::withMessages(['status' => 'Kasbon ini sudah diproses (' . $loan->status_label . ').']);
            }
            $approved = round((float) ($amount ?? $loan->amount));
            $n        = (int) ($installments ?? $loan->installments);
            if ($approved < 1) {
                throw ValidationException::withMessages(['approved_amount' => 'Nominal disetujui harus lebih dari Rp 0.']);
            }
            if ($n < 1 || $n > self::MAX_INSTALLMENTS) {
                throw ValidationException::withMessages(['installments' => 'Jumlah cicilan harus 1–' . self::MAX_INSTALLMENTS . ' bulan.']);
            }

            $loan->update([
                'status'             => 'APPROVED',
                'approved_amount'    => $approved,
                'installments'       => $n,
                'installment_amount' => self::installmentFor($approved, $n),
                'paid_amount'        => 0,
                'remaining'          => $approved,
                'start_period'       => $startPeriod ?: null,
                'approved_by'        => $by->id,
                'approved_at'        => now(),
                'rejected_reason'    => null,
            ]);
            return $loan;
        });

        $this->log('APPROVE_LOAN', $loan, "Kasbon {$loan->loan_number} disetujui {$by->name} (" . self::rupiah($loan->principal) . ", {$loan->installments}x)",
            ['approved_amount' => $loan->approved_amount, 'installments' => $loan->installments, 'start_period' => $loan->start_period]);

        $this->safeNotify($loan->employee, 'loan.approved', 'Kasbon disetujui',
            "Kasbon {$loan->loan_number} disetujui sebesar " . self::rupiah($loan->principal) . " ({$loan->installments}x cicilan " . self::rupiah($loan->installment_amount) . '/bulan). Menunggu pencairan dari Finance.',
            self::url('absensi.my-loans.show', $loan));
        $this->safeNotifyMany(HrAccess::usersWithEdit('finance.loans.index'), 'loan.to_disburse', 'Kasbon siap dicairkan',
            "Kasbon {$loan->loan_number} {$loan->employee?->full_name} sebesar " . self::rupiah($loan->principal) . ' sudah disetujui HR — silakan cairkan.',
            self::url('finance.loans.index'), $by->id);

        return $loan;
    }

    public function reject(HrLoan $l, User $by, string $reason): HrLoan
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Tulis alasan penolakan.']);
        }

        $loan = $this->locked($l, function (HrLoan $loan) use ($reason) {
            if (!in_array($loan->status, ['PENDING', 'APPROVED'], true)) {
                throw ValidationException::withMessages(['status' => $loan->status === 'ACTIVE'
                    ? 'Kasbon sudah dicairkan — tidak bisa ditolak.' : 'Kasbon ini sudah diproses (' . $loan->status_label . ').']);
            }
            $loan->update(['status' => 'REJECTED', 'rejected_reason' => mb_substr($reason, 0, 255), 'remaining' => 0]);
            return $loan;
        });

        $this->log('REJECT_LOAN', $loan, "Kasbon {$loan->loan_number} ditolak {$by->name}", ['reason' => $reason]);
        $this->safeNotify($loan->employee, 'loan.rejected', 'Kasbon ditolak',
            "Kasbon {$loan->loan_number} ditolak oleh {$by->name}.\nAlasan: {$reason}", self::url('absensi.my-loans.show', $loan));

        return $loan;
    }

    /** Dibatalkan karyawan (miliknya sendiri) atau admin — hanya PENDING/APPROVED (belum cair). */
    public function cancel(HrLoan $l, HrEmployee|User $by): HrLoan
    {
        $loan = $this->locked($l, function (HrLoan $loan) use ($by) {
            if ($by instanceof HrEmployee && (int) $loan->employee_id !== (int) $by->id) {
                throw ValidationException::withMessages(['status' => 'Kasbon ini bukan milik Anda.']);
            }
            if (!in_array($loan->status, ['PENDING', 'APPROVED'], true)) {
                throw ValidationException::withMessages(['status' => $loan->status === 'ACTIVE'
                    ? 'Kasbon sudah dicairkan — tidak bisa dibatalkan.' : 'Kasbon ini sudah ' . mb_strtolower($loan->status_label) . '.']);
            }
            $loan->update(['status' => 'CANCELLED', 'remaining' => 0]);
            return $loan;
        });

        $name = $by instanceof HrEmployee ? $by->full_name : $by->name;
        $this->log('CANCEL_LOAN', $loan, "Kasbon {$loan->loan_number} dibatalkan oleh {$name}", [],
            $by instanceof HrEmployee ? 'EMPLOYEE' : null, $by instanceof HrEmployee ? $by : null);

        return $loan;
    }

    /** Finance mencairkan kasbon APPROVED dari akun kas → transaksi expense "Kasbon Karyawan". */
    public function disburse(HrLoan $l, int $financeAccountId, User $by, ?string $date = null): HrLoan
    {
        $date = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();

        $loan = $this->locked($l, function (HrLoan $loan) use ($financeAccountId, $by, $date) {
            if ($loan->status === 'ACTIVE' || $loan->status === 'PAID_OFF') {
                throw ValidationException::withMessages(['status' => 'Kasbon ini sudah dicairkan.']);
            }
            if ($loan->status !== 'APPROVED') {
                throw ValidationException::withMessages(['status' => 'Kasbon harus disetujui HR sebelum dicairkan.']);
            }
            $account = FinanceAccount::where('is_active', true)->find($financeAccountId);
            if (!$account) {
                throw ValidationException::withMessages(['account_id' => 'Pilih akun kas/bank sumber dana.']);
            }

            $principal = (float) $loan->principal;
            $trx = FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => 'expense',
                'account_id'  => $account->id,
                'category_id' => self::category(self::DISBURSE_CATEGORY, 'expense')->id,
                'amount'      => $principal,
                'trx_date'    => $date,
                'description' => "Pencairan kasbon {$loan->employee?->full_name} — {$loan->loan_number}",
                'reference'   => $loan->loan_number,
                'created_by'  => $by->id,
            ]);

            // Periode mulai potong: default bulan setelah pencairan; tidak boleh sebelum bulan pencairan.
            $disburseMonth = Carbon::parse($date)->format('Y-m');
            $start = $loan->start_period;
            if (!$start || $start < $disburseMonth) {
                $start = Carbon::parse($date)->startOfMonth()->addMonthNoOverflow()->format('Y-m');
            }

            $loan->update([
                'status'                 => 'ACTIVE',
                'start_period'           => $start,
                'disbursed_by'           => $by->id,
                'disbursed_at'           => Carbon::parse($date)->setTimeFrom(now()),
                'finance_account_id'     => $account->id,
                'finance_transaction_id' => $trx->id,
            ]);
            return self::refreshTotals($loan);
        });

        $this->log('DISBURSE_LOAN', $loan, "Kasbon {$loan->loan_number} dicairkan {$by->name} (" . self::rupiah($loan->principal) . ')',
            ['finance_transaction_id' => $loan->finance_transaction_id, 'finance_account_id' => $loan->finance_account_id, 'start_period' => $loan->start_period]);
        $this->safeNotify($loan->employee, 'loan.disbursed', 'Kasbon dicairkan',
            "Kasbon {$loan->loan_number} sebesar " . self::rupiah($loan->principal) . " telah dicairkan. Cicilan " . self::rupiah($loan->installment_amount)
            . "/bulan dipotong dari gaji mulai periode {$loan->start_period_label}.", self::url('absensi.my-loans.show', $loan));
        $this->recalculateDrafts($loan);

        return $loan;
    }

    /** Pelunasan manual oleh Finance (karyawan membayar tunai/transfer) → income "Pelunasan Kasbon" + repayment MANUAL. */
    public function repayManual(HrLoan $l, float $amount, int $financeAccountId, User $by, ?string $date = null, ?string $notes = null): HrLoan
    {
        $amount = round($amount);
        $date   = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();
        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => 'Nominal pelunasan harus lebih dari Rp 0.']);
        }

        $loan = $this->locked($l, function (HrLoan $loan) use ($amount, $financeAccountId, $by, $date, $notes) {
            if ($loan->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['status' => $loan->status === 'PAID_OFF' ? 'Kasbon ini sudah lunas.' : 'Hanya kasbon yang sudah dicairkan (berjalan) yang bisa dilunasi.']);
            }
            $loan = self::refreshTotals($loan);
            // Cicilan yang sudah terkunci di slip gaji disetujui (belum dibayar) tidak boleh ikut dilunasi manual.
            $reserved = self::reservedInApprovedSlips($loan);
            $max = max(0, (float) $loan->remaining - $reserved);
            if ($amount > $max) {
                throw ValidationException::withMessages(['amount' => 'Nominal pelunasan maksimal ' . self::rupiah($max)
                    . ($reserved > 0 ? ' (sisa ' . self::rupiah((float) $loan->remaining) . ' dikurangi cicilan ' . self::rupiah($reserved) . ' yang sudah masuk slip gaji disetujui).' : '.')]);
            }
            $account = FinanceAccount::where('is_active', true)->find($financeAccountId);
            if (!$account) {
                throw ValidationException::withMessages(['account_id' => 'Pilih akun kas/bank tujuan dana.']);
            }

            $trx = FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => 'income',
                'account_id'  => $account->id,
                'category_id' => self::category(self::REPAY_CATEGORY, 'income')->id,
                'amount'      => $amount,
                'trx_date'    => $date,
                'description' => "Pelunasan kasbon {$loan->employee?->full_name} — {$loan->loan_number}",
                'reference'   => $loan->loan_number,
                'created_by'  => $by->id,
            ]);
            HrLoanRepayment::create([
                'loan_id'                => $loan->id,
                'amount'                 => $amount,
                'paid_date'              => $date,
                'source'                 => 'MANUAL',
                'finance_transaction_id' => $trx->id,
                'notes'                  => $notes ? mb_substr($notes, 0, 255) : null,
                'created_by'             => $by->id,
            ]);
            return self::refreshTotals($loan);
        });

        $this->log('REPAY_LOAN', $loan, "Pelunasan kasbon {$loan->loan_number} " . self::rupiah($amount) . " dicatat {$by->name}",
            ['amount' => $amount, 'remaining' => $loan->remaining, 'status' => $loan->status]);
        if ($loan->status === 'PAID_OFF') {
            $this->safeNotify($loan->employee, 'loan.paid_off', 'Kasbon lunas',
                "Kasbon {$loan->loan_number} sebesar " . self::rupiah($loan->principal) . ' sudah lunas. Terima kasih.', self::url('absensi.my-loans.show', $loan));
        } else {
            $this->safeNotify($loan->employee, 'loan.repaid', 'Pembayaran kasbon diterima',
                "Pembayaran kasbon {$loan->loan_number} sebesar " . self::rupiah($amount) . ' diterima. Sisa ' . self::rupiah((float) $loan->remaining) . '.',
                self::url('absensi.my-loans.show', $loan));
        }
        $this->recalculateDrafts($loan);

        return $loan;
    }

    // ── Helper statis (dipakai PayrollService, laporan, API) ────────────────
    /** Σ sisa kasbon ACTIVE karyawan. */
    public static function outstanding(HrEmployee $e): float
    {
        try {
            return (float) HrLoan::where('employee_id', $e->id)->where('status', 'ACTIVE')->sum('remaining');
        } catch (\Throwable $ex) {
            return 0.0;
        }
    }

    /** Hitung ulang paid_amount / remaining / status (ACTIVE ⇄ PAID_OFF) dari hr_loan_repayments. */
    public static function refreshTotals(HrLoan $l): HrLoan
    {
        $paid = round((float) HrLoanRepayment::where('loan_id', $l->id)->sum('amount'));
        $attrs = ['paid_amount' => $paid];

        if (in_array($l->status, ['ACTIVE', 'PAID_OFF'], true)) {
            $remaining = max(0, round((float) $l->principal) - $paid);
            $attrs['remaining'] = $remaining;
            $attrs['status'] = $remaining <= 0 ? 'PAID_OFF' : 'ACTIVE';
        } elseif ($l->status === 'APPROVED') {
            $attrs['remaining'] = max(0, round((float) $l->principal) - $paid);
        }

        $l->forceFill($attrs)->save();
        return $l;
    }

    /**
     * Piutang karyawan per tanggal acuan: kasbon yang sudah dicairkan ≤ tanggal tsb dikurangi cicilan
     * yang dibayar ≤ tanggal tsb. null = tabel kasbon belum ada (fitur belum dimigrasi).
     * @return array{total:float, cnt:int}|null
     */
    public static function receivableAsOf(Carbon $asOf): ?array
    {
        try {
            if (!Schema::hasTable('hr_loans')) {
                return null;
            }
            $d = $asOf->toDateString();
            $loans = HrLoan::whereIn('status', ['ACTIVE', 'PAID_OFF'])
                ->whereNotNull('disbursed_at')->whereDate('disbursed_at', '<=', $d)
                ->withSum(['repayments as repaid_asof' => fn ($q) => $q->whereDate('paid_date', '<=', $d)], 'amount')
                ->get();

            $total = 0.0; $cnt = 0;
            foreach ($loans as $loan) {
                $sisa = max(0, (float) $loan->principal - (float) ($loan->repaid_asof ?? 0));
                if ($sisa > 0) {
                    $total += $sisa;
                    $cnt++;
                }
            }
            return ['total' => $total, 'cnt' => $cnt];
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /** Σ potongan LOAN_<id> pada slip gaji APPROVED (periode disetujui, belum dibayar). */
    public static function reservedInApprovedSlips(HrLoan $l): float
    {
        try {
            $code = 'LOAN_' . $l->id;
            return (float) HrPayslip::where('employee_id', $l->employee_id)->where('status', 'APPROVED')->get(['id', 'deductions'])
                ->sum(fn ($s) => collect($s->deductions ?? [])->where('code', $code)->sum('amount'));
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /** Kategori kas kasbon (dibuat bila belum ada) — selalu exclude_from_pl. */
    public static function category(string $name, string $type): FinanceCategory
    {
        $hasFlag = Schema::hasColumn('finance_categories', 'exclude_from_pl');
        $category = FinanceCategory::firstOrCreate(
            ['name' => $name, 'type' => $type],
            ['is_active' => true, 'sort_order' => 99] + ($hasFlag ? ['exclude_from_pl' => true] : []),
        );
        if ($hasFlag && !$category->exclude_from_pl) {
            $category->forceFill(['exclude_from_pl' => true])->save();
        }
        return $category;
    }

    /** Nomor kasbon unik KSB-YYYYMM-#### (dipanggil di dalam transaksi). */
    public static function nextNumber(): string
    {
        $prefix = 'KSB-' . now()->format('Ym') . '-';
        $last = HrLoan::where('loan_number', 'like', $prefix . '%')->lockForUpdate()->orderByDesc('loan_number')->value('loan_number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
        while (HrLoan::where('loan_number', $candidate = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }
        return $candidate;
    }

    // ── Internal ─────────────────────────────────────────────────────────────
    private function locked(HrLoan $l, callable $fn): HrLoan
    {
        return DB::transaction(function () use ($l, $fn) {
            $row = HrLoan::with('employee.user')->whereKey($l->id)->lockForUpdate()->firstOrFail();
            return $fn($row);
        });
    }

    /** Slip DRAFT karyawan dihitung ulang agar potongan kasbon terbaru ikut (tidak pernah menggagalkan aksi). */
    private function recalculateDrafts(HrLoan $loan): void
    {
        try {
            if ($loan->employee && method_exists(PayrollService::class, 'recalculateEmployeeDrafts')) {
                app(PayrollService::class)->recalculateEmployeeDrafts($loan->employee);
            }
        } catch (\Throwable $e) {
            Log::warning("Kasbon {$loan->loan_number}: hitung ulang slip draf gagal: " . $e->getMessage());
        }
    }

    private static function url(string $route, $param = null): ?string
    {
        try {
            return $param !== null ? route($route, $param) : route($route);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function safeNotify($to, string $type, string $title, string $body, ?string $url = null): void
    {
        if (!$to) return;
        try {
            $this->notifier->send($to, $type, $title, $body, $url);
        } catch (\Throwable $e) {
            Log::warning("Kasbon: notifikasi {$type} gagal: " . $e->getMessage());
        }
    }

    private function safeNotifyMany($users, string $type, string $title, string $body, ?string $url = null, ?int $exceptUserId = null): void
    {
        try {
            $this->notifier->sendMany($users, $type, $title, $body, $url, $exceptUserId);
        } catch (\Throwable $e) {
            Log::warning("Kasbon: notifikasi {$type} gagal: " . $e->getMessage());
        }
    }

    /** Audit HRIS + log aktivitas sistem. */
    private function log(string $action, HrLoan $l, string $description, array $meta = [], ?string $actorType = null, ?HrEmployee $employee = null): void
    {
        $meta += ['loan_number' => $l->loan_number, 'status' => $l->status];
        try {
            $this->absensi->audit($action, 'LOAN', $l->id, $meta, $actorType, $employee);
        } catch (\Throwable $e) {
            Log::warning('Kasbon audit gagal: ' . $e->getMessage());
        }
        ActivityLogger::log('kasbon', strtolower($action), $description, [
            'subject_type' => HrLoan::class,
            'subject_id'   => $l->id,
            'metadata'     => $meta,
        ]);
    }
}
