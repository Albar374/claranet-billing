<?php

namespace App\Services;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\HrAttendanceRecord;
use App\Models\HrCommission;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayslip;
use App\Models\HrReimbursement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Penggajian dari absensi:
 *   HR buat periode → hitung slip DRAFT (otomatis dihitung ulang saat absensi/izin/koreksi/jadwal/profil
 *   gaji berubah) → HR setujui (periode REGULAR TERKUNCI) → Finance bayar → slip PAID + notifikasi karyawan.
 * v2 (docs/hr-finance-v2-contract.md): periode THR/BONUS, PPh21 TER & BPJS resmi, potongan kasbon,
 *   reimburse dibayar bersama gaji, komisi; pembayaran REGULAR membuat 1–3 transaksi kas (§8).
 * Rumus ada di PayrollCalculator / PayrollTax (murni); kelas ini menyiapkan data & mengelola status.
 */
class PayrollService
{
    /** Pengaturan modul + default (tabel settings, group "payroll"). */
    public const SETTINGS = [
        'payroll_cutoff_day'           => ['0', 'Tanggal cutoff periode gaji (0 = bulan kalender; 1–28 = tgl N+1 bulan lalu s/d tgl N)'],
        'payroll_paid_leave_types'     => ['TAHUNAN,SAKIT,DARURAT,KEPERLUAN_KELUARGA,TUKAR_LIBUR', 'Jenis izin yang tetap dibayar (pisahkan koma)'],
        'payroll_default_working_days' => ['1,2,3,4,5,6', 'Hari kerja default karyawan tanpa shift (1 = Senin … 7 = Minggu, pisahkan koma)'],
        'payroll_finance_category'     => ['Gaji & Upah', 'Kategori pengeluaran Finance untuk pembayaran gaji'],
        'payroll_thr_category'         => ['THR & Bonus', 'Kategori pengeluaran Finance untuk pembayaran THR & bonus'],
        'payroll_jp_wage_cap'          => ['10547400', 'Batas atas upah iuran BPJS Jaminan Pensiun (Rp)'],
    ];

    public const SETTINGS_GROUP = 'payroll';

    /** Kategori pemasukan potongan cicilan kasbon (exclude_from_pl) — sama dengan HrLoanService. */
    public const LOAN_REPAY_CATEGORY = 'Pelunasan Kasbon';

    /** Prefix nomor slip per jenis periode. */
    public const SLIP_PREFIX = ['REGULAR' => 'SLIP', 'THR' => 'THR', 'BONUS' => 'BON'];

    /** Prefix referensi transaksi kas per jenis periode. */
    public const REFERENCE_PREFIX = ['REGULAR' => 'GAJI', 'THR' => 'THR', 'BONUS' => 'BONUS'];

    public function __construct(private AbsensiService $absensi, private HrNotifier $notifier)
    {
    }

    public static function setting(string $key): string
    {
        return (string) setting($key, self::SETTINGS[$key][0] ?? '');
    }

    public static function cutoffDay(): int
    {
        return max(0, min(28, (int) self::setting('payroll_cutoff_day')));
    }

    /** @return string[] kode jenis izin yang dibayar */
    public static function paidLeaveTypes(): array
    {
        return array_values(array_filter(array_map(fn ($v) => strtoupper(trim($v)), explode(',', self::setting('payroll_paid_leave_types')))));
    }

    /** @return int[] ISO weekday */
    public static function defaultWorkingDays(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', self::setting('payroll_default_working_days'))), fn ($d) => $d >= 1 && $d <= 7));
    }

    public static function rupiah(float $n): string
    {
        return 'Rp ' . number_format($n, 0, ',', '.');
    }

    // ── Periode ──────────────────────────────────────────────────────────────
    /** @return array{0: Carbon, 1: Carbon} [awal, akhir] (tanggal, jam 00:00) */
    public static function periodRange(string $period): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw ValidationException::withMessages(['period' => 'Format periode harus YYYY-MM.']);
        }
        $month = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
        $n = self::cutoffDay();
        if ($n === 0) {
            return [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()->startOfDay()];
        }
        $end   = $month->copy()->day($n);
        $start = $month->copy()->subMonthNoOverflow()->day($n)->addDay();
        return [$start, $end];
    }

    /** Kunci 'YYYY-MM' periode gaji REGULAR yang menutupi tanggal (mengikuti cutoff). */
    public static function periodKeyFor(Carbon|string $date): string
    {
        $d = Carbon::parse($date)->startOfDay();
        $n = self::cutoffDay();
        if ($n > 0 && $d->day > $n) {
            return $d->copy()->startOfMonth()->addMonthNoOverflow()->format('Y-m');
        }
        return $d->format('Y-m');
    }

    /** Periode gaji REGULAR yang menutupi tanggal tsb (status apa pun). THR/BONUS tidak dihitung. */
    public static function periodFor(Carbon|string $date): ?HrPayrollPeriod
    {
        $d = Carbon::parse($date)->toDateString();
        return HrPayrollPeriod::regular()->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->orderByDesc('id')->first();
    }

    /** true bila tanggal masuk periode gaji REGULAR yang sudah APPROVED/PAID. Aman bila tabel belum ada. */
    public static function isLocked(Carbon|string $date): bool
    {
        return self::lockedPeriodBetween($date) !== null;
    }

    /** Periode REGULAR APPROVED/PAID pertama yang beririsan dengan rentang [from, to]. */
    public static function lockedPeriodBetween(Carbon|string $from, Carbon|string|null $to = null): ?HrPayrollPeriod
    {
        try {
            $f = Carbon::parse($from)->toDateString();
            $t = $to ? Carbon::parse($to)->toDateString() : $f;
            if ($t < $f) [$f, $t] = [$t, $f];
            return HrPayrollPeriod::regular()->whereIn('status', HrPayrollPeriod::LOCKED_STATUSES)
                ->whereDate('start_date', '<=', $t)->whereDate('end_date', '>=', $f)
                ->orderBy('start_date')->first();
        } catch (\Throwable $e) {
            // Tabel penggajian belum dimigrasi / error DB → jangan blokir alur absensi.
            return null;
        }
    }

    /** Tolak perubahan absensi/izin/koreksi pada tanggal dalam periode yang terkunci. */
    public static function assertUnlocked(Carbon|string $from, Carbon|string|null $to = null, string $field = 'status'): void
    {
        if ($p = self::lockedPeriodBetween($from, $to)) {
            throw ValidationException::withMessages([$field => self::lockedMessage($p)]);
        }
    }

    public static function lockedMessage(HrPayrollPeriod $p): string
    {
        return "Periode gaji {$p->period_label} sudah disetujui/dibayar — buka kembali (reopen) periode dulu.";
    }

    /**
     * Buat periode lalu langsung hitung.
     * @param string $type REGULAR | THR | BONUS
     * @param array{label?:?string, pay_date?:?string, bonus_multiplier?:float|int|string|null} $opts
     */
    public function createPeriod(string $period, User $by, string $type = 'REGULAR', array $opts = []): HrPayrollPeriod
    {
        $type = strtoupper(trim($type)) ?: 'REGULAR';
        if (!array_key_exists($type, HrPayrollPeriod::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Jenis periode tidak dikenal (REGULAR, THR, atau BONUS).']);
        }
        if ($type !== 'REGULAR' && !HrPayrollPeriod::hasTypeColumn()) {
            throw ValidationException::withMessages(['type' => 'Periode THR/Bonus belum tersedia — jalankan migrasi penggajian v2 dulu.']);
        }

        [$start, $end] = self::periodRange($period); // validasi format sekaligus
        if ($type !== 'REGULAR') {
            // THR/BONUS: rentang bulan kalender (untuk laporan) — tidak mengunci absensi.
            $month = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
            $start = $month->copy()->startOfMonth();
            $end   = $month->copy()->endOfMonth()->startOfDay();
        }

        $typeLabel = HrPayrollPeriod::TYPES[$type];
        if (HrPayrollPeriod::ofType($type)->where('period', $period)->exists()) {
            throw ValidationException::withMessages(['period' => ($type === 'REGULAR' ? 'Periode ' : "Periode {$typeLabel} ")
                . HrPayrollPeriod::labelFor($period) . ' sudah ada.']);
        }
        if ($type === 'REGULAR') {
            $overlap = HrPayrollPeriod::regular()->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())->first();
            if ($overlap) {
                throw ValidationException::withMessages(['period' => "Rentang tanggal bertumpuk dengan periode {$overlap->period_label} ("
                    . $overlap->start_date->format('d/m/Y') . ' – ' . $overlap->end_date->format('d/m/Y') . ').']);
            }
        }

        $attrs = [
            'period'     => $period,
            'start_date' => $start->toDateString(),
            'end_date'   => $end->toDateString(),
            'status'     => 'DRAFT',
            'created_by' => $by->id,
        ];
        if (HrPayrollPeriod::hasTypeColumn()) {
            $label = trim((string) ($opts['label'] ?? ''));
            $attrs['type']  = $type;
            $attrs['label'] = $label !== '' ? mb_substr($label, 0, 100) : null;
            if ($type === 'THR') {
                try {
                    $attrs['pay_date'] = !empty($opts['pay_date']) ? Carbon::parse($opts['pay_date'])->toDateString() : $end->toDateString();
                } catch (\Throwable $e) {
                    throw ValidationException::withMessages(['pay_date' => 'Tanggal acuan THR tidak valid.']);
                }
            } elseif (!empty($opts['pay_date'])) {
                $attrs['pay_date'] = Carbon::parse($opts['pay_date'])->toDateString();
            }
            if ($type === 'BONUS') {
                $mult = (float) ($opts['bonus_multiplier'] ?? 0);
                if ($mult < 0 || $mult > 1000) {
                    throw ValidationException::withMessages(['bonus_multiplier' => 'Pengali bonus harus antara 0 dan 1000.']);
                }
                $attrs['bonus_multiplier'] = $mult;
            }
        }

        $p = HrPayrollPeriod::create($attrs);
        $this->log('CREATE_PAYROLL_PERIOD', $p, "Periode {$p->display_label} dibuat", ['start' => $p->start_date->toDateString(), 'end' => $p->end_date->toDateString()]);

        return $this->calculate($p);
    }

    /** Hitung (ulang) semua slip periode DRAFT. Penyesuaian manual HR dipertahankan. */
    public function calculate(HrPayrollPeriod $p): HrPayrollPeriod
    {
        $p->refresh();
        if ($p->status !== 'DRAFT') {
            throw ValidationException::withMessages(['status' => 'Hanya periode berstatus Draf yang bisa dihitung ulang.']);
        }

        // Komisi periode REGULAR disinkronkan dulu dari data pelanggan/tiket (tidak pernah menggagalkan hitung).
        if ($p->isRegular()) {
            try {
                app(CommissionService::class)->sync($p->start_date->copy(), $p->end_date->copy());
            } catch (\Throwable $e) {
                Log::warning("Payroll: sinkron komisi periode {$p->period} gagal: " . $e->getMessage());
            }
        }

        DB::transaction(function () use ($p) {
            $employees = $this->eligibleEmployees($p);
            $this->computeSlips($p, $employees);
            $this->deleteSlips(HrPayslip::where('payroll_period_id', $p->id)->whereNotIn('employee_id', $employees->pluck('id')->all() ?: [0])->pluck('id')->all());
            $this->refreshTotals($p);
        });

        return $p->refresh();
    }

    /** Hitung ulang slip DRAFT yang menutupi tanggal tsb (dipakai observer). */
    public function recalculateEmployee(HrEmployee $e, Carbon|string $date): void
    {
        $this->recalculateEmployeeRange($e, $date, $date);
    }

    /** Hitung ulang slip karyawan di semua periode REGULAR DRAFT yang beririsan dengan rentang tanggal. */
    public function recalculateEmployeeRange(HrEmployee $e, Carbon|string $from, Carbon|string $to): void
    {
        $f = Carbon::parse($from)->toDateString();
        $t = Carbon::parse($to)->toDateString();
        if ($t < $f) [$f, $t] = [$t, $f];
        HrPayrollPeriod::regular()->where('status', 'DRAFT')->whereDate('start_date', '<=', $t)->whereDate('end_date', '>=', $f)
            ->get()->each(fn (HrPayrollPeriod $p) => $this->recalculateEmployeeInPeriod($e, $p));
    }

    /** Hitung ulang slip karyawan di semua periode DRAFT (semua jenis — profil gaji / pola shift / kasbon berubah). */
    public function recalculateEmployeeDrafts(HrEmployee $e): void
    {
        HrPayrollPeriod::where('status', 'DRAFT')->get()
            ->each(fn (HrPayrollPeriod $p) => $this->recalculateEmployeeInPeriod($e, $p));
    }

    private function recalculateEmployeeInPeriod(HrEmployee $e, HrPayrollPeriod $p): void
    {
        if ($p->status !== 'DRAFT') return;
        DB::transaction(function () use ($e, $p) {
            $employees = $this->eligibleEmployees($p, [$e->id]);
            if ($employees->isEmpty()) {
                $this->deleteSlips(HrPayslip::where('payroll_period_id', $p->id)->where('employee_id', $e->id)->pluck('id')->all());
            } else {
                $this->computeSlips($p, $employees);
            }
            $this->refreshTotals($p);
        });
    }

    /**
     * Pratinjau gaji REGULAR karyawan untuk rentang [start, end] tanpa menyimpan apa pun
     * (dipakai offboarding: gaji terakhir). Hasil = PayrollCalculator::calculate; [] bila tanpa profil gaji.
     */
    public function previewEmployee(HrEmployee $e, string $start, string $end): array
    {
        $e->loadMissing(['salaryProfile', 'salaryComponents', 'shift']);
        if (!$e->salaryProfile) return [];

        $p = new HrPayrollPeriod();
        $p->forceFill([
            'period'     => self::periodKeyFor($end),
            'start_date' => Carbon::parse($start)->toDateString(),
            'end_date'   => Carbon::parse($end)->toDateString(),
            'status'     => 'DRAFT',
            'type'       => 'REGULAR',
        ]);

        $inputs = $this->buildInputs($p, collect([$e]), collect(), true);
        return isset($inputs[$e->id]) ? PayrollCalculator::calculate($inputs[$e->id]['input']) : [];
    }

    /** Penyesuaian manual HR ([{label, amount}], + tambahan / − potongan) — hanya slip DRAFT. */
    public function setAdjustments(HrPayslip $s, array $adjustments, User $by): HrPayslip
    {
        $s->refresh();
        $p = $s->period;
        if (!$p || $p->status !== 'DRAFT') {
            throw ValidationException::withMessages(['adjustments' => 'Penyesuaian hanya bisa diubah saat periode berstatus Draf.']);
        }
        $employees = $this->eligibleEmployees($p, [$s->employee_id]);
        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['adjustments' => 'Karyawan ini tidak lagi memenuhi syarat penggajian (profil gaji nonaktif / karyawan nonaktif).']);
        }

        $clean = PayrollCalculator::normalizeAdjustments($adjustments);
        DB::transaction(function () use ($s, $p, $employees, $clean) {
            $s->update(['adjustments' => $clean ?: null]);
            $this->computeSlips($p, $employees);
            $this->refreshTotals($p);
        });

        $s->refresh();
        $this->log('SET_PAYSLIP_ADJUSTMENT', $p, "Penyesuaian slip {$s->slip_number} diubah oleh {$by->name}", ['payslip_id' => $s->id, 'adjustments' => $clean], 'PAYSLIP', $s->id);
        return $s;
    }

    public function approve(HrPayrollPeriod $p, User $by): HrPayrollPeriod
    {
        // Hitung ulang dulu agar yang disetujui adalah data terbaru.
        $this->calculate($p);

        $row = DB::transaction(function () use ($p, $by) {
            $row = HrPayrollPeriod::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'DRAFT') {
                throw ValidationException::withMessages(['status' => 'Periode ini sudah diproses sebelumnya.']);
            }
            if ($row->employee_count < 1) {
                throw ValidationException::withMessages(['status' => 'Belum ada slip gaji pada periode ini. Atur profil gaji karyawan lalu hitung ulang.']);
            }
            $row->update(['status' => 'APPROVED', 'approved_by' => $by->id, 'approved_at' => now()]);
            HrPayslip::where('payroll_period_id', $row->id)->update(['status' => 'APPROVED']);
            return $row;
        });

        $locked = $row->isRegular() ? ' (terkunci)' : '';
        $this->log('APPROVE_PAYROLL_PERIOD', $row, "Periode {$row->display_label} disetujui oleh {$by->name}{$locked}", ['total_net' => $row->total_net]);
        return $row->refresh();
    }

    public function reopen(HrPayrollPeriod $p, User $by): HrPayrollPeriod
    {
        $row = DB::transaction(function () use ($p) {
            $row = HrPayrollPeriod::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($row->status === 'PAID') {
                throw ValidationException::withMessages(['status' => 'Periode yang sudah dibayar tidak bisa dibuka kembali.']);
            }
            if ($row->status !== 'APPROVED') {
                throw ValidationException::withMessages(['status' => 'Periode ini masih berstatus Draf.']);
            }
            $row->update(['status' => 'DRAFT', 'approved_by' => null, 'approved_at' => null]);
            HrPayslip::where('payroll_period_id', $row->id)->update(['status' => 'DRAFT']);
            return $row;
        });

        $this->log('REOPEN_PAYROLL_PERIOD', $row, "Periode {$row->display_label} dibuka kembali oleh {$by->name}");
        // Absen yang masuk selama periode terkunci ikut terhitung.
        return $this->calculate($row);
    }

    /**
     * Finance membayar (§8). REGULAR — dalam satu transaksi DB, akun & tanggal sama:
     *   1. expense "Gaji & Upah" GAJI-YYYYMM = total_net − total_reimburse + total_loan_deduction
     *   2. expense "Reimbursement Karyawan" GAJI-YYYYMM-RB (bila ada reimburse via gaji)
     *   3. income "Pelunasan Kasbon" GAJI-YYYYMM-KB (bila ada cicilan kasbon)
     *   → efek kas bersih = −total_net. Lalu repayment kasbon, reimburse TRANSFERRED, komisi PAID.
     * THR/BONUS: 1 expense kategori payroll_thr_category, reference THR-/BONUS-YYYYMM.
     */
    public function pay(HrPayrollPeriod $p, int $financeAccountId, User $by, ?string $paidAt = null): HrPayrollPeriod
    {
        $paidAt = $paidAt ? Carbon::parse($paidAt) : now();
        // Input hanya tanggal (form "Tanggal bayar") → pakai jam sekarang.
        if ($paidAt->format('H:i:s') === '00:00:00') {
            $paidAt->setTimeFrom(now());
        }

        $after = ['reimbursements' => [], 'paid_off_loans' => []];
        $row = DB::transaction(function () use ($p, $financeAccountId, $by, $paidAt, &$after) {
            $row = HrPayrollPeriod::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($row->status === 'PAID') {
                throw ValidationException::withMessages(['status' => 'Periode ini sudah dibayar.']);
            }
            if ($row->status !== 'APPROVED') {
                throw ValidationException::withMessages(['status' => 'Periode harus disetujui HR sebelum dibayar.']);
            }
            $account = FinanceAccount::where('is_active', true)->find($financeAccountId);
            if (!$account) {
                throw ValidationException::withMessages(['account_id' => 'Pilih akun kas/bank sumber dana.']);
            }
            if ($row->total_net <= 0) {
                throw ValidationException::withMessages(['status' => 'Total gaji bersih periode ini Rp 0 — tidak ada yang dibayar.']);
            }

            $slips = HrPayslip::with('employee')->where('payroll_period_id', $row->id)->get();
            $ref = self::reference($row);
            $date = $paidAt->toDateString();
            $trx = fn (string $type, FinanceCategory $cat, float $amount, string $desc, string $reference) => FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => $type,
                'account_id'  => $account->id,
                'category_id' => $cat->id,
                'amount'      => $amount,
                'trx_date'    => $date,
                'description' => $desc,
                'reference'   => $reference,
                'created_by'  => $by->id,
            ]);

            $mainTrx = null;
            if (!$row->isRegular()) {
                $category = FinanceCategory::firstOrCreate(
                    ['name' => self::setting('payroll_thr_category') ?: self::SETTINGS['payroll_thr_category'][0], 'type' => 'expense'],
                    ['is_active' => true, 'sort_order' => 99],
                );
                $mainTrx = $trx('expense', $category, (float) $row->total_net, "{$row->display_label} karyawan", $ref);
            } else {
                // Rincian dari slip (sumber kebenaran sama dengan refreshTotals).
                $reimbItems = [];   // id => amount
                $loanItems  = [];   // [loan_id, amount, slip]
                foreach ($slips as $s) {
                    foreach ($s->earnings ?? [] as $i) {
                        if (preg_match('/^REIMB_(\d+)$/', (string) ($i['code'] ?? ''), $m)) {
                            $reimbItems[(int) $m[1]] = ($reimbItems[(int) $m[1]] ?? 0) + (float) $i['amount'];
                        }
                    }
                    foreach ($s->deductions ?? [] as $i) {
                        if (preg_match('/^LOAN_(\d+)$/', (string) ($i['code'] ?? ''), $m)) {
                            $loanItems[] = [(int) $m[1], (float) $i['amount'], $s];
                        }
                    }
                }
                $reimbTotal = round(array_sum($reimbItems));
                $loanTotal  = round(array_sum(array_column($loanItems, 1)));
                $salaryAmount = round((float) $row->total_net - $reimbTotal + $loanTotal);

                if ($salaryAmount > 0) {
                    $category = FinanceCategory::firstOrCreate(
                        ['name' => self::setting('payroll_finance_category') ?: self::SETTINGS['payroll_finance_category'][0], 'type' => 'expense'],
                        ['is_active' => true, 'sort_order' => 99],
                    );
                    $mainTrx = $trx('expense', $category, $salaryAmount, "Gaji karyawan periode {$row->period_label}", $ref);
                }

                $reimbTrx = null;
                if ($reimbTotal > 0) {
                    $catName = defined(HrReimbursementService::class . '::LEDGER_CATEGORY') ? HrReimbursementService::LEDGER_CATEGORY : 'Reimbursement Karyawan';
                    $category = FinanceCategory::firstOrCreate(['name' => $catName, 'type' => 'expense'], ['is_active' => true, 'sort_order' => 99]);
                    $reimbTrx = $trx('expense', $category, $reimbTotal, "Reimbursement karyawan dibayar bersama gaji {$row->period_label}", $ref . '-RB');
                }

                $loanTrx = null;
                if ($loanTotal > 0) {
                    $loanTrx = $trx('income', $this->loanRepayCategory(), $loanTotal, "Potongan cicilan kasbon gaji {$row->period_label}", $ref . '-KB');
                }
                $mainTrx = $mainTrx ?? $reimbTrx ?? $loanTrx;

                // Reimburse → TRANSFERRED.
                if ($reimbItems) {
                    foreach (HrReimbursement::with('employee')->whereIn('id', array_keys($reimbItems))->get() as $r) {
                        $r->forceFill([
                            'status'                 => 'TRANSFERRED',
                            'approved_amount'        => $reimbItems[$r->id],
                            'transferred_at'         => $paidAt,
                            'finance_account_id'     => $account->id,
                            'finance_transaction_id' => $reimbTrx?->id,
                        ])->save();
                        $after['reimbursements'][] = $r;
                    }
                }

                // Cicilan kasbon → hr_loan_repayments (PAYROLL) + hitung ulang sisa.
                if ($loanItems && Schema::hasTable('hr_loan_repayments')) {
                    $now = now();
                    foreach ($loanItems as [$loanId, $amount, $slip]) {
                        DB::table('hr_loan_repayments')->updateOrInsert(
                            ['loan_id' => $loanId, 'payslip_id' => $slip->id],
                            [
                                'amount'                 => $amount,
                                'paid_date'              => $date,
                                'source'                 => 'PAYROLL',
                                'finance_transaction_id' => $loanTrx?->id,
                                'notes'                  => mb_substr("Potong gaji {$row->period_label} ({$slip->slip_number})", 0, 255),
                                'created_by'             => $by->id,
                                'created_at'             => $now,
                                'updated_at'             => $now,
                            ],
                        );
                    }
                    foreach (array_unique(array_column($loanItems, 0)) as $loanId) {
                        if ($this->refreshLoan($loanId)) $after['paid_off_loans'][] = $loanId;
                    }
                }

                // Komisi terklaim → PAID.
                if (Schema::hasTable('hr_commissions')) {
                    HrCommission::whereIn('payslip_id', $slips->pluck('id')->all() ?: [0])->where('status', 'PENDING')->update(['status' => 'PAID']);
                }
            }

            $row->update([
                'status'                 => 'PAID',
                'paid_by'                => $by->id,
                'paid_at'                => $paidAt,
                'finance_account_id'     => $account->id,
                'finance_transaction_id' => $mainTrx?->id,
            ]);
            HrPayslip::where('payroll_period_id', $row->id)->update(['status' => 'PAID']);
            return $row;
        });

        $this->log('PAY_PAYROLL_PERIOD', $row, "{$row->display_label} dibayar oleh {$by->name} (" . self::rupiah($row->total_net) . ')',
            ['finance_transaction_id' => $row->finance_transaction_id, 'finance_account_id' => $row->finance_account_id,
             'transactions' => self::transactions($row)->pluck('reference', 'id')->all()]);
        $this->notifyPaid($row);
        $this->notifyReimbursements($after['reimbursements'], $row);
        $this->notifyPaidOffLoans($after['paid_off_loans']);

        return $row->refresh();
    }

    /** Referensi transaksi kas: GAJI-YYYYMM / THR-YYYYMM / BONUS-YYYYMM. */
    public static function reference(HrPayrollPeriod $p): string
    {
        $prefix = self::REFERENCE_PREFIX[$p->type ?? 'REGULAR'] ?? 'GAJI';
        return $prefix . '-' . str_replace('-', '', (string) $p->period);
    }

    /** Semua transaksi kas pembayaran periode (reference REF, REF-RB, REF-KB). */
    public static function transactions(HrPayrollPeriod $p): Collection
    {
        $ref = self::reference($p);
        return FinanceTransaction::where(fn ($q) => $q->where('reference', $ref)->orWhere('reference', 'like', $ref . '-%'))
            ->orderBy('id')->get();
    }

    /**
     * Baris slip siap tampil: earnings, deductions, employer ({code,label,amount,display}),
     * adjustments ({label,amount,display}) & tax (tax_details mentah atau null).
     */
    public static function payslipLines(HrPayslip $s): array
    {
        $map = fn (array $items) => array_values(array_map(fn ($i) => [
            'code'    => (string) ($i['code'] ?? ''),
            'label'   => (string) ($i['label'] ?? ''),
            'amount'  => (float) ($i['amount'] ?? 0),
            'display' => self::rupiah((float) ($i['amount'] ?? 0)),
        ], $items));

        return [
            'earnings'    => $map($s->earnings ?? []),
            'deductions'  => $map($s->deductions ?? []),
            'adjustments' => array_values(array_map(fn ($a) => [
                'label'   => (string) ($a['label'] ?? ''),
                'amount'  => (float) ($a['amount'] ?? 0),
                'display' => ((float) ($a['amount'] ?? 0) < 0 ? '−' : '+') . self::rupiah(abs((float) ($a['amount'] ?? 0))),
            ], $s->adjustments ?? [])),
            'employer'    => $map($s->employer_contributions ?? []),
            'tax'         => $s->tax_details ?: null,
        ];
    }

    // ── Internal ─────────────────────────────────────────────────────────────
    /**
     * Karyawan yang dihitung pada periode:
     * - REGULAR: karyawan aktif (akun user aktif) ATAU nonaktif dengan resigned_at ≥ awal periode (gaji terakhir),
     *   ber-profil gaji aktif, masa kerja beririsan dengan periode.
     * - THR: karyawan aktif ber-profil aktif dengan masa kerja ≥ 1 bulan per pay_date (< 1 bulan → tidak dibuat slip).
     * - BONUS: karyawan aktif ber-profil aktif yang sudah bergabung ≤ akhir periode.
     */
    private function eligibleEmployees(HrPayrollPeriod $p, ?array $ids = null): Collection
    {
        $start = $p->start_date->toDateString();
        $end   = $p->end_date->toDateString();
        $regular = $p->isRegular();
        $hasResigned = $regular && self::hasColumn('hr_employees', 'resigned_at');
        $activeUser = fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->where('is_active', true));

        $rows = HrEmployee::with(['salaryProfile', 'salaryComponents', 'shift'])
            ->where(function ($q) use ($activeUser, $hasResigned, $start) {
                $q->where(fn ($a) => $a->where('is_active', true)->where($activeUser));
                if ($hasResigned) {
                    // Karyawan resign/offboarding: tetap dapat slip gaji terakhir.
                    $q->orWhere(fn ($b) => $b->whereNotNull('resigned_at')->whereDate('resigned_at', '>=', $start));
                }
            })
            ->whereHas('salaryProfile', fn ($q) => $q->where('is_active', true))
            ->where(fn ($q) => $q->whereNull('joined_at')->orWhereDate('joined_at', '<=', $end))
            ->where(fn ($q) => $q->whereNull('contract_end_date')->orWhereDate('contract_end_date', '>=', $start))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->get();

        if (($p->type ?? 'REGULAR') === 'THR') {
            $asOf = ($p->pay_date ?? $p->end_date)->toDateString();
            $rows = $rows->filter(fn (HrEmployee $e) => PayrollCalculator::tenureMonths($e->joined_at?->toDateString(), $asOf) >= 1)->values();
        }
        return $rows;
    }

    /** Hitung & simpan (upsert) slip untuk karyawan yang diberikan, lalu klaim reimburse & komisi. */
    private function computeSlips(HrPayrollPeriod $p, Collection $employees): void
    {
        if ($employees->isEmpty()) return;

        $existing = HrPayslip::where('payroll_period_id', $p->id)->whereIn('employee_id', $employees->pluck('id')->all())->get()->keyBy('employee_id');
        $inputs = $this->buildInputs($p, $employees, $existing);
        $hasV2 = self::hasColumn('hr_payslips', 'tax_details');
        $now = now();

        foreach ($employees as $e) {
            if (!isset($inputs[$e->id])) continue;
            $slip = $existing->get($e->id);

            $result = PayrollCalculator::calculate($inputs[$e->id]['input']);
            unset($result['effective_start'], $result['effective_end']);
            $result['adjustments'] = $result['adjustments'] ?: null;
            $result['employer_contributions'] = $result['employer_contributions'] ?: null;
            if (!$hasV2) {
                unset($result['employer_contributions'], $result['tax_details'], $result['tenure_months']);
            }

            $attrs = $result + [
                'status'              => 'DRAFT',
                'bank_name'           => $e->bank_name,
                'bank_account_number' => $e->bank_account_number,
                'bank_account_holder' => $e->bank_account_holder,
                'calculated_at'       => $now,
            ];

            if ($slip) {
                $slip->update($attrs);
            } else {
                $slip = HrPayslip::create($attrs + [
                    'payroll_period_id' => $p->id,
                    'employee_id'       => $e->id,
                    'slip_number'       => $this->slipNumber($p, $e),
                ]);
            }

            if ($p->isRegular()) {
                $this->claim($slip, $inputs[$e->id]['reimbursement_ids'], $inputs[$e->id]['commission_ids']);
            }
        }
    }

    /**
     * Siapkan input PayrollCalculator per karyawan.
     * @return array<int, array{input: array, reimbursement_ids: int[], commission_ids: int[]}>
     */
    private function buildInputs(HrPayrollPeriod $p, Collection $employees, Collection $existing, bool $preview = false): array
    {
        $start = $p->start_date->copy()->startOfDay();
        $end   = $p->end_date->copy()->startOfDay();
        $ids   = $employees->pluck('id')->all();
        $type  = $p->type ?? 'REGULAR';
        $jpCap = PayrollTax::jpWageCap();
        $out   = [];

        $profileOf = fn (HrEmployee $e) => $e->salaryProfile->toArray() + ['jp_wage_cap' => $jpCap];

        // ── THR / BONUS ──────────────────────────────────────────────────────
        if ($type !== 'REGULAR') {
            $regular = $this->regularSlipsSameMonth((string) $p->period, $ids);
            foreach ($employees as $e) {
                if (!$e->salaryProfile) continue;
                $slip = $existing->get($e->id);
                $reg = $regular->get($e->id);
                $thrWage = null;
                if ($type === 'THR' && $e->salaryProfile->salary_type === 'DAILY') {
                    $thrWage = $this->dailyThrWage($e, (string) $p->period);
                }
                $out[$e->id] = [
                    'input' => [
                        'period_type'      => $type,
                        'period'           => (string) $p->period,
                        'start'            => $start->toDateString(),
                        'end'              => $end->toDateString(),
                        'joined_at'        => $e->joined_at?->toDateString(),
                        'profile'          => $profileOf($e),
                        'adjustments'      => $slip?->adjustments ?? [],
                        'pay_date'         => $p->pay_date?->toDateString(),
                        'bonus_multiplier' => $p->bonus_multiplier,
                        'thr_wage'         => $thrWage,
                        'tax_context'      => [
                            'regular_taxable_gross' => $reg ? PayrollTax::slipTaxableGross($reg) : null,
                            'regular_tax'           => $reg ? PayrollTax::slipTax($reg) : null,
                        ],
                    ],
                    'reimbursement_ids' => [],
                    'commission_ids'    => [],
                ];
            }
            return $out;
        }

        // ── REGULAR ──────────────────────────────────────────────────────────
        $plans = HrScheduleService::range($employees, $start, $end);

        $records = HrAttendanceRecord::with('shift:id,start_time')
            ->whereIn('employee_id', $ids)
            ->whereBetween('captured_at', [$start, $end->copy()->endOfDay()])
            ->get(['id', 'employee_id', 'shift_id', 'attendance_type', 'status', 'captured_at'])
            ->groupBy('employee_id');

        $leaves = HrLeaveRequest::whereIn('employee_id', $ids)->where('status', 'APPROVED')
            ->where(fn ($q) => $q
                ->where(fn ($x) => $x->whereDate('date_start', '<=', $end->toDateString())->whereDate('date_end', '>=', $start->toDateString()))
                ->orWhere(fn ($x) => $x->whereNotNull('target_date')->whereDate('target_date', '>=', $start->toDateString())->whereDate('target_date', '<=', $end->toDateString())))
            ->get()->groupBy('employee_id');

        $slipIds = $existing->pluck('id')->all();
        $loans = $this->loansFor($ids, $p);
        $reimbs = $this->reimbursementsFor($ids, $end, $slipIds);
        $commissions = $this->commissionsFor($ids, $end, $slipIds);
        $ytd = $this->taxContexts($p, $ids);
        $hasResigned = self::hasColumn('hr_employees', 'resigned_at');

        $paidTypes = self::paidLeaveTypes();
        $workDays  = self::defaultWorkingDays();

        foreach ($employees as $e) {
            $profile = $e->salaryProfile;
            if (!$profile) continue;
            $slip = $existing->get($e->id);

            // Resign: tanggal resign membatasi rentang efektif & menjadikan masa pajak terakhir.
            $contractEnd = $e->contract_end_date?->toDateString();
            $final = false;
            if ($hasResigned && !empty($e->resigned_at)) {
                $resigned = Carbon::parse($e->resigned_at)->toDateString();
                if (!$contractEnd || $resigned < $contractEnd) $contractEnd = $resigned;
                $final = $resigned >= $start->toDateString() && $resigned <= $end->toDateString();
            }
            if ($preview) $final = $final || $contractEnd === $end->toDateString();

            $empReimbs = $reimbs->get($e->id, collect());
            $empComms  = $commissions->get($e->id, collect());

            $out[$e->id] = [
                'input' => [
                    'period_type'       => 'REGULAR',
                    'period'            => (string) $p->period,
                    'start'             => $start->toDateString(),
                    'end'               => $end->toDateString(),
                    'joined_at'         => $e->joined_at?->toDateString(),
                    'contract_end_date' => $contractEnd,
                    'profile'           => $profileOf($e),
                    'components'        => $e->salaryComponents->map(fn ($c) => [
                        'id' => $c->id, 'name' => $c->name, 'type' => $c->type, 'amount' => $c->amount, 'is_active' => $c->is_active,
                    ])->all(),
                    'plans'             => collect($plans[$e->id] ?? [])->map(fn ($plan) => [
                        'off'        => (bool) $plan['off'],
                        'source'     => $plan['source'],
                        'start_time' => $plan['shift'] ? (string) $plan['shift']->start_time : null,
                    ])->all(),
                    'records'           => $records->get($e->id, collect())->map(fn ($r) => [
                        'type'        => $r->attendance_type,
                        'status'      => $r->status,
                        'captured_at' => $r->captured_at->format('Y-m-d H:i:s'),
                        'start_time'  => $r->shift ? (string) $r->shift->start_time : null,
                    ])->all(),
                    'leaves'            => $leaves->get($e->id, collect())->map(fn ($l) => [
                        'type'        => $l->leave_type,
                        'date_start'  => $l->date_start->toDateString(),
                        'date_end'    => ($l->date_end ?? $l->date_start)->toDateString(),
                        'target_date' => $l->target_date?->toDateString(),
                        'hours'       => (float) $l->request_hours,
                    ])->all(),
                    'adjustments'          => $slip?->adjustments ?? [],
                    'paid_leave_types'     => $paidTypes,
                    'default_working_days' => $workDays,
                    'loans'                => $loans->get($e->id, collect())->map(fn ($l) => [
                        'id'          => (int) $l->id,
                        'loan_number' => (string) $l->loan_number,
                        'amount'      => min((float) $l->installment_amount > 0 ? (float) $l->installment_amount : (float) $l->remaining, (float) $l->remaining),
                    ])->values()->all(),
                    'reimbursements'       => $empReimbs->map(fn ($r) => [
                        'id'             => (int) $r->id,
                        'request_number' => (string) $r->request_number,
                        'category'       => (string) $r->category,
                        'amount'         => (float) ($r->approved_amount ?? $r->amount),
                    ])->values()->all(),
                    'commissions'          => $empComms->map(fn ($c) => ['id' => (int) $c->id, 'amount' => (float) $c->amount])->values()->all(),
                    'tax_context'          => ($ytd[$e->id] ?? ['ytd_taxable_gross' => 0, 'ytd_pension' => 0, 'ytd_tax' => 0, 'ytd_months' => 0]) + ['final' => $final],
                ],
                'reimbursement_ids' => $empReimbs->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'commission_ids'    => $empComms->pluck('id')->map(fn ($v) => (int) $v)->all(),
            ];
        }

        return $out;
    }

    /** Kasbon ACTIVE yang dipotong pada periode REGULAR ini (start_period ≤ period, sisa > 0), per karyawan. */
    private function loansFor(array $ids, HrPayrollPeriod $p): Collection
    {
        if (!$ids || !self::hasTable('hr_loans')) return collect();
        return DB::table('hr_loans')
            ->whereIn('employee_id', $ids)
            ->where('status', 'ACTIVE')
            ->where('remaining', '>', 0)
            ->where(fn ($q) => $q->whereNull('start_period')->orWhere('start_period', '<=', (string) $p->period))
            ->orderBy('id')
            ->get(['id', 'employee_id', 'loan_number', 'installment_amount', 'remaining'])
            ->groupBy('employee_id');
    }

    /** Reimburse "dibayar bersama gaji" yang sudah disetujui Finance ≤ akhir periode & belum diklaim slip lain. */
    private function reimbursementsFor(array $ids, Carbon $end, array $slipIds): Collection
    {
        if (!$ids || !self::hasColumn('hr_reimbursements', 'payout_method') || !self::hasColumn('hr_reimbursements', 'payslip_id')) return collect();
        return HrReimbursement::whereIn('employee_id', $ids)
            ->where('payout_method', 'PAYROLL')
            ->where('status', 'APPROVED_FINANCE')
            ->whereNotNull('finance_at')->whereDate('finance_at', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('payslip_id')->when($slipIds, fn ($x) => $x->orWhereIn('payslip_id', $slipIds)))
            ->orderBy('id')
            ->get()->groupBy('employee_id');
    }

    /** Komisi PENDING ≤ akhir periode yang belum diklaim slip lain (batch CommissionService::forSlip). */
    private function commissionsFor(array $ids, Carbon $end, array $slipIds): Collection
    {
        if (!$ids || !self::hasTable('hr_commissions')) return collect();
        return HrCommission::whereIn('employee_id', $ids)
            ->where('status', 'PENDING')
            ->whereDate('earned_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('payslip_id')->when($slipIds, fn ($x) => $x->orWhereIn('payslip_id', $slipIds)))
            ->orderBy('earned_date')
            ->get()->groupBy('employee_id');
    }

    /**
     * Konteks pajak tahun berjalan per karyawan: slip tahun yang sama sebelum periode ini (semua jenis)
     * + slip THR/BONUS bulan yang sama. @return array<int, array{ytd_taxable_gross:float, ytd_pension:float, ytd_tax:float, ytd_months:int}>
     */
    private function taxContexts(HrPayrollPeriod $p, array $ids): array
    {
        if (!$ids) return [];
        $period = (string) $p->period;
        $year = substr($period, 0, 4);
        $hasType = HrPayrollPeriod::hasTypeColumn();

        $slips = HrPayslip::query()
            ->join('hr_payroll_periods as pp', 'pp.id', '=', 'hr_payslips.payroll_period_id')
            ->whereIn('hr_payslips.employee_id', $ids)
            ->where('pp.period', 'like', $year . '-%')
            ->when($p->id, fn ($q) => $q->where('hr_payslips.payroll_period_id', '!=', $p->id))
            ->where(function ($q) use ($period, $hasType) {
                $q->where('pp.period', '<', $period);
                if ($hasType) {
                    $q->orWhere(fn ($x) => $x->where('pp.period', $period)->where('pp.type', '!=', 'REGULAR'));
                }
            })
            ->select(array_merge(['hr_payslips.*', 'pp.period as pp_period'], $hasType ? ['pp.type as pp_type'] : []))
            ->get();

        $out = [];
        foreach ($slips as $s) {
            $id = (int) $s->employee_id;
            $out[$id] ??= ['ytd_taxable_gross' => 0.0, 'ytd_pension' => 0.0, 'ytd_tax' => 0.0, 'ytd_months' => 0, 'months' => []];
            $out[$id]['ytd_taxable_gross'] += PayrollTax::slipTaxableGross($s);
            $out[$id]['ytd_pension'] += PayrollTax::slipPension($s);
            $out[$id]['ytd_tax'] += PayrollTax::slipTax($s);
            if (($s->pp_type ?? 'REGULAR') === 'REGULAR') $out[$id]['months'][$s->pp_period] = true;
        }
        foreach ($out as $id => $c) {
            $out[$id]['ytd_months'] = count($c['months']);
            unset($out[$id]['months']);
        }
        return $out;
    }

    /** Slip REGULAR bulan yang sama (untuk pajak THR/BONUS), per karyawan. */
    private function regularSlipsSameMonth(string $period, array $ids): Collection
    {
        if (!$ids) return collect();
        return HrPayslip::whereIn('employee_id', $ids)
            ->whereHas('period', fn ($q) => $q->regular()->where('period', $period))
            ->get()->keyBy('employee_id');
    }

    /** Upah THR karyawan harian: rata-rata BASE slip REGULAR PAID 12 bulan terakhir (0 slip → null = daily_rate × 25). */
    private function dailyThrWage(HrEmployee $e, string $period): ?float
    {
        $slips = HrPayslip::query()
            ->join('hr_payroll_periods as pp', 'pp.id', '=', 'hr_payslips.payroll_period_id')
            ->where('hr_payslips.employee_id', $e->id)
            ->where('hr_payslips.status', 'PAID')
            ->where('pp.period', '<=', $period)
            ->when(HrPayrollPeriod::hasTypeColumn(), fn ($q) => $q->where('pp.type', 'REGULAR'))
            ->orderByDesc('pp.period')
            ->limit(12)
            ->get(['hr_payslips.id', 'hr_payslips.earnings', 'hr_payslips.base_salary']);
        if ($slips->isEmpty()) return null;
        $bases = $slips->map(function (HrPayslip $s) {
            $base = PayrollTax::sumCodes($s->earnings ?? [], ['BASE']);
            return $base > 0 ? $base : (float) $s->base_salary;
        });
        return (float) round($bases->avg());
    }

    /** Klaim reimburse & komisi ke slip; lepas klaim lama yang tidak lagi termasuk. */
    private function claim(HrPayslip $slip, array $reimbIds, array $commissionIds): void
    {
        if (self::hasColumn('hr_reimbursements', 'payslip_id')) {
            HrReimbursement::where('payslip_id', $slip->id)->where('status', 'APPROVED_FINANCE')
                ->whereNotIn('id', $reimbIds ?: [0])->update(['payslip_id' => null]);
            if ($reimbIds) {
                HrReimbursement::whereIn('id', $reimbIds)->update(['payslip_id' => $slip->id]);
            }
        }
        if (self::hasTable('hr_commissions')) {
            HrCommission::where('payslip_id', $slip->id)->where('status', 'PENDING')
                ->whereNotIn('id', $commissionIds ?: [0])->update(['payslip_id' => null]);
            if ($commissionIds) {
                HrCommission::whereIn('id', $commissionIds)->update(['payslip_id' => $slip->id]);
            }
        }
    }

    /** Hapus slip (karyawan tak lagi eligible) — klaim reimburse/komisi dilepas dulu. */
    private function deleteSlips(array $slipIds): void
    {
        if (!$slipIds) return;
        if (self::hasColumn('hr_reimbursements', 'payslip_id')) {
            HrReimbursement::whereIn('payslip_id', $slipIds)->where('status', 'APPROVED_FINANCE')->update(['payslip_id' => null]);
        }
        if (self::hasTable('hr_commissions')) {
            HrCommission::whereIn('payslip_id', $slipIds)->where('status', 'PENDING')->update(['payslip_id' => null]);
        }
        HrPayslip::whereIn('id', $slipIds)->delete();
    }

    /** Hitung ulang paid/remaining/status kasbon setelah repayment. @return bool true bila baru saja LUNAS */
    private function refreshLoan(int $loanId): bool
    {
        $before = DB::table('hr_loans')->where('id', $loanId)->value('status');
        if (class_exists(\App\Models\HrLoan::class) && method_exists(HrLoanService::class, 'refreshTotals')) {
            $loan = \App\Models\HrLoan::find($loanId);
            if ($loan) HrLoanService::refreshTotals($loan);
        } else {
            $loan = DB::table('hr_loans')->where('id', $loanId)->first();
            if ($loan) {
                $paid = round((float) DB::table('hr_loan_repayments')->where('loan_id', $loanId)->sum('amount'));
                $remaining = max(0, round((float) ($loan->approved_amount ?? $loan->amount)) - $paid);
                DB::table('hr_loans')->where('id', $loanId)->update([
                    'paid_amount' => $paid,
                    'remaining'   => $remaining,
                    'status'      => $remaining <= 0 && $loan->status === 'ACTIVE' ? 'PAID_OFF' : $loan->status,
                    'updated_at'  => now(),
                ]);
            }
        }
        $after = DB::table('hr_loans')->where('id', $loanId)->value('status');
        return $before !== 'PAID_OFF' && $after === 'PAID_OFF';
    }

    private function loanRepayCategory(): FinanceCategory
    {
        if (method_exists(HrLoanService::class, 'category')) {
            $name = defined(HrLoanService::class . '::REPAY_CATEGORY') ? HrLoanService::REPAY_CATEGORY : self::LOAN_REPAY_CATEGORY;
            return HrLoanService::category($name, 'income');
        }
        $hasFlag = self::hasColumn('finance_categories', 'exclude_from_pl');
        return FinanceCategory::firstOrCreate(
            ['name' => self::LOAN_REPAY_CATEGORY, 'type' => 'income'],
            ['is_active' => true, 'sort_order' => 99] + ($hasFlag ? ['exclude_from_pl' => true] : []),
        );
    }

    /** SLIP-/THR-/BON-YYYYMM-<kode karyawan atau id>, maks 30 karakter & unik. */
    private function slipNumber(HrPayrollPeriod $p, HrEmployee $e): string
    {
        $prefix = (self::SLIP_PREFIX[$p->type ?? 'REGULAR'] ?? 'SLIP') . '-' . str_replace('-', '', (string) $p->period) . '-';
        $code = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $e->employee_code) ?: (string) $e->id;
        $number = mb_substr($prefix . $code, 0, 30);
        if (HrPayslip::where('slip_number', $number)->exists()) {
            $number = $prefix . $e->id;
        }
        return $number;
    }

    private function refreshTotals(HrPayrollPeriod $p): void
    {
        $hasV2 = self::hasColumn('hr_payroll_periods', 'total_reimburse');
        $cols = ['id', 'gross', 'total_deductions', 'net', 'earnings', 'deductions'];
        if (self::hasColumn('hr_payslips', 'employer_contributions')) $cols[] = 'employer_contributions';
        $slips = HrPayslip::where('payroll_period_id', $p->id)->get($cols);

        $attrs = [
            'employee_count'   => $slips->count(),
            'total_gross'      => (float) $slips->sum('gross'),
            'total_deductions' => (float) $slips->sum('total_deductions'),
            'total_net'        => (float) $slips->sum('net'),
            'calculated_at'    => now(),
        ];
        if ($hasV2) {
            $attrs['total_reimburse']      = (float) $slips->sum(fn ($s) => self::sumPrefix($s->earnings ?? [], 'REIMB_'));
            $attrs['total_loan_deduction'] = (float) $slips->sum(fn ($s) => self::sumPrefix($s->deductions ?? [], 'LOAN_'));
            $attrs['total_employer_cost']  = (float) $slips->sum(fn ($s) => array_sum(array_map(fn ($i) => (float) ($i['amount'] ?? 0), $s->employer_contributions ?? [])));
        }
        $p->update($attrs);
    }

    private static function sumPrefix(array $items, string $prefix): float
    {
        $t = 0.0;
        foreach ($items as $i) {
            if (str_starts_with((string) ($i['code'] ?? ''), $prefix)) $t += (float) ($i['amount'] ?? 0);
        }
        return $t;
    }

    /** Cache Schema::hasTable/hasColumn per request (fitur v2 aman sebelum migrasi B1/B2/B4). */
    private static array $schemaCache = [];

    private static function hasTable(string $table): bool
    {
        return self::$schemaCache["t:{$table}"] ??= Schema::hasTable($table);
    }

    private static function hasColumn(string $table, string $column): bool
    {
        return self::$schemaCache["c:{$table}.{$column}"] ??= Schema::hasColumn($table, $column);
    }

    private function notifyPaid(HrPayrollPeriod $p): void
    {
        try {
            $url = route('absensi.my-payslips');
        } catch (\Throwable $e) {
            $url = null;
        }

        $title = $p->isRegular() ? "Gaji {$p->period_label} sudah dibayar" : "{$p->display_label} sudah dibayar";
        $what  = $p->isRegular() ? "Gaji periode {$p->period_label}" : $p->display_label;

        HrPayslip::with('employee.user')->where('payroll_period_id', $p->id)->get()->each(function (HrPayslip $s) use ($url, $title, $what) {
            if (!$s->employee) return;
            try {
                $bank = $s->bank_name && $s->bank_account_number ? " ke {$s->bank_name} {$s->bank_account_number}" : '';
                $this->notifier->send($s->employee, 'payslip.paid', $title,
                    "{$what} sebesar " . self::rupiah($s->net) . " telah dibayarkan{$bank}. Lihat rincian di menu Slip Gaji ({$s->slip_number}).", $url);
            } catch (\Throwable $e) {
                Log::warning("Payroll: notifikasi slip {$s->slip_number} gagal: " . $e->getMessage());
            }
        });
    }

    /** @param HrReimbursement[] $rows */
    private function notifyReimbursements(array $rows, HrPayrollPeriod $p): void
    {
        foreach ($rows as $r) {
            try {
                if (!$r->employee) continue;
                $this->notifier->send($r->employee, 'reimbursement.transferred', 'Reimbursement dibayar bersama gaji',
                    "{$r->request_number} sebesar " . self::rupiah((float) $r->approved_amount) . " dibayarkan bersama gaji {$p->period_label}.");
            } catch (\Throwable $e) {
                Log::warning("Payroll: notifikasi reimburse {$r->request_number} gagal: " . $e->getMessage());
            }
        }
    }

    /** @param int[] $loanIds */
    private function notifyPaidOffLoans(array $loanIds): void
    {
        foreach ($loanIds as $id) {
            try {
                $loan = DB::table('hr_loans')->where('id', $id)->first();
                $emp = $loan ? HrEmployee::with('user')->find($loan->employee_id) : null;
                if (!$emp) continue;
                try {
                    $url = route('absensi.my-loans');
                } catch (\Throwable $e) {
                    $url = null;
                }
                $this->notifier->send($emp, 'loan.paid_off', 'Kasbon lunas',
                    "Kasbon {$loan->loan_number} sudah lunas melalui potongan gaji. Terima kasih.", $url);
            } catch (\Throwable $e) {
                Log::warning("Payroll: notifikasi kasbon lunas #{$id} gagal: " . $e->getMessage());
            }
        }
    }

    /** Audit HRIS + log aktivitas sistem. */
    private function log(string $action, HrPayrollPeriod $p, string $description, array $meta = [], string $entity = 'PAYROLL_PERIOD', $entityId = null): void
    {
        $meta += ['period' => $p->period, 'type' => $p->type ?? 'REGULAR', 'status' => $p->status];
        try {
            $this->absensi->audit($action, $entity, $entityId ?? $p->id, $meta);
        } catch (\Throwable $e) {
            Log::warning('Payroll audit gagal: ' . $e->getMessage());
        }
        ActivityLogger::log('payroll', strtolower($action), $description, [
            'subject_type' => HrPayrollPeriod::class,
            'subject_id'   => $p->id,
            'metadata'     => $meta,
        ]);
    }
}
