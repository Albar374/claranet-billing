<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Perhitungan gaji MURNI (tanpa database) untuk satu karyawan pada satu periode.
 * Semua data (profil, jadwal per tanggal, absensi, izin, penyesuaian, kasbon, reimburse, komisi,
 * konteks pajak tahun berjalan) disiapkan oleh PayrollService lalu dihitung di sini sesuai rumus
 * kontrak penggajian (docs/payroll-contract.md + docs/hr-finance-v2-contract.md §2–§5) — sehingga
 * bisa diuji unit dan hasil web / aplikasi / laporan selalu sama.
 */
class PayrollCalculator
{
    /** Jenis izin yang bukan "hari tidak masuk" (tidak dihitung paid/unpaid leave). */
    public const NON_DAY_LEAVE_TYPES = ['LEMBURAN_JAM', 'REIMBURSE', 'REQUEST_OPS'];

    public const OVERTIME_TYPE = 'LEMBURAN_JAM';

    /** Status CHECK_IN yang dihitung hadir. */
    public const PRESENT_STATUSES = ['PRESENT', 'LATE'];

    /** Jenis periode. */
    public const TYPES = ['REGULAR', 'THR', 'BONUS'];

    /** Pengali upah harian → upah sebulan (THR/BONUS karyawan harian). */
    public const DAILY_TO_MONTHLY = 25;

    /**
     * @param array{
     *   start:string, end:string, joined_at?:?string, contract_end_date?:?string,
     *   profile:array, components?:array<int,array{id:int,name:string,type:string,amount:float|int|string,is_active?:bool}>,
     *   plans?:array<string,array{off:bool,source:string,start_time?:?string}>,
     *   records?:array<int,array{type:string,status:string,captured_at:string,start_time?:?string}>,
     *   leaves?:array<int,array{type:string,date_start:string,date_end:string,target_date?:?string,hours?:float|int|string|null}>,
     *   adjustments?:array<int,array{label:string,amount:float|int|string}>,
     *   paid_leave_types?:array<int,string>, default_working_days?:array<int,int>,
     *   period?:string, period_type?:string,
     *   loans?:array<int,array{id:int,loan_number?:string,amount:float|int|string}>,
     *   reimbursements?:array<int,array{id:int,request_number?:string,category?:string,amount:float|int|string}>,
     *   commissions?:array<int,array{id:int,amount:float|int|string}>,
     *   tax_context?:array{ytd_taxable_gross?:float, ytd_pension?:float, ytd_tax?:float, ytd_months?:int, final?:bool,
     *                      regular_taxable_gross?:?float, regular_tax?:?float},
     *   pay_date?:?string, bonus_multiplier?:float|int|string|null, thr_wage?:float|int|null
     * } $in
     * plans: [Y-m-d => rencana jadwal HrScheduleService::forDate] (shift → start_time 'H:i[:s]').
     * Tanggal tanpa plan dianggap 'free' (tanpa shift, bukan libur).
     * period: 'YYYY-MM' (default bulan dari end) — Desember / tax_context.final → pajak tahunan Pasal 17 (TER).
     * loans: cicilan kasbon (sudah = min(installment, remaining)); dipotong paling akhir, dibatasi sisa gaji.
     * Profil: mode lama (tax_method/bpjs_mode tidak diisi) = PERCENT → perilaku v1 kompatibel.
     */
    public static function calculate(array $in): array
    {
        $periodType = strtoupper((string) ($in['period_type'] ?? 'REGULAR'));
        if ($periodType === 'THR' || $periodType === 'BONUS') {
            return self::calculateSpecial($in, $periodType);
        }

        $profile     = $in['profile'] ?? [];
        $type        = strtoupper((string) ($profile['salary_type'] ?? 'MONTHLY')) === 'DAILY' ? 'DAILY' : 'MONTHLY';
        $paidTypes   = array_map('strtoupper', array_map('trim', $in['paid_leave_types'] ?? []));
        $workDays    = array_map('intval', $in['default_working_days'] ?? [1, 2, 3, 4, 5, 6]);
        $plans       = $in['plans'] ?? [];

        $periodStart = CarbonImmutable::parse($in['start'])->startOfDay();
        $periodEnd   = CarbonImmutable::parse($in['end'])->startOfDay();

        // Rentang efektif = [max(start, joined_at), min(end, contract_end_date)].
        $from = $periodStart;
        $to   = $periodEnd;
        if (!empty($in['joined_at'])) {
            $j = CarbonImmutable::parse($in['joined_at'])->startOfDay();
            if ($j->gt($from)) $from = $j;
        }
        if (!empty($in['contract_end_date'])) {
            $c = CarbonImmutable::parse($in['contract_end_date'])->startOfDay();
            if ($c->lt($to)) $to = $c;
        }
        $inRange = fn (string $d) => $d >= $from->toDateString() && $d <= $to->toDateString();

        // ── Hari kerja terjadwal ─────────────────────────────────────────────
        $scheduled = [];
        if ($from->lte($to)) {
            for ($d = $from; $d->lte($to); $d = $d->addDay()) {
                $key  = $d->toDateString();
                $plan = $plans[$key] ?? ['off' => false, 'source' => 'free'];
                if (!empty($plan['off'])) continue;
                if (($plan['source'] ?? 'free') !== 'free' || in_array($d->isoWeekday(), $workDays, true)) {
                    $scheduled[$key] = true;
                }
            }
        }

        // ── Absensi ──────────────────────────────────────────────────────────
        $presentDates = [];
        $lateCount = 0;
        $lateMinutes = 0;
        $earlyCount = 0;
        foreach ($in['records'] ?? [] as $r) {
            $at  = CarbonImmutable::parse($r['captured_at']);
            $key = $at->toDateString();
            if (!$inRange($key)) continue;
            $status = strtoupper((string) ($r['status'] ?? ''));
            $rtype  = strtoupper((string) ($r['type'] ?? ''));

            if ($rtype === 'CHECK_IN' && in_array($status, self::PRESENT_STATUSES, true)) {
                $presentDates[$key] = true;
                if ($status === 'LATE') {
                    $lateCount++;
                    $start = $r['start_time'] ?? ($plans[$key]['start_time'] ?? null);
                    if ($start) {
                        $diff = (int) floor(($at->getTimestamp() - CarbonImmutable::parse($key . ' ' . $start, $at->getTimezone())->getTimestamp()) / 60);
                        // Shift malam: masuk lewat tengah malam dibanding jam mulai hari sebelumnya.
                        if ($diff < -720) $diff += 1440;
                        $lateMinutes += max(0, $diff);
                    }
                }
            } elseif ($rtype === 'CHECK_OUT' && $status === 'EARLY_LEAVE') {
                $earlyCount++;
            }
        }
        $presentDays = count($presentDates);
        $presentOnScheduled = count(array_intersect_key($presentDates, $scheduled));

        // ── Izin / cuti & lembur ─────────────────────────────────────────────
        $leaveDay = []; // Y-m-d => 'PAID'|'UNPAID' (PAID menang bila tumpang tindih)
        $overtime = 0.0;
        foreach ($in['leaves'] ?? [] as $l) {
            $ltype = strtoupper((string) ($l['type'] ?? ''));
            if ($ltype === self::OVERTIME_TYPE) {
                $d = CarbonImmutable::parse(!empty($l['target_date']) ? $l['target_date'] : $l['date_start'])->toDateString();
                if ($d >= $periodStart->toDateString() && $d <= $periodEnd->toDateString()) {
                    $overtime += (float) ($l['hours'] ?? 0);
                }
                continue;
            }
            if (in_array($ltype, self::NON_DAY_LEAVE_TYPES, true)) continue;

            $kind = in_array($ltype, $paidTypes, true) ? 'PAID' : 'UNPAID';
            $ls = CarbonImmutable::parse($l['date_start'])->startOfDay();
            $le = CarbonImmutable::parse($l['date_end'] ?? $l['date_start'])->startOfDay();
            for ($d = $ls; $d->lte($le); $d = $d->addDay()) {
                $key = $d->toDateString();
                if (!isset($scheduled[$key]) || isset($presentDates[$key])) continue;
                if (($leaveDay[$key] ?? null) !== 'PAID') $leaveDay[$key] = $kind;
            }
        }
        $paidLeave   = count(array_filter($leaveDay, fn ($k) => $k === 'PAID'));
        $unpaidLeave = count(array_filter($leaveDay, fn ($k) => $k === 'UNPAID'));
        $scheduledDays = count($scheduled);
        $absentDays = max(0, $scheduledDays - $presentOnScheduled - $paidLeave - $unpaidLeave);
        $overtime = round($overtime, 2);

        // ── Pendapatan ───────────────────────────────────────────────────────
        $num = fn ($k) => (float) ($profile[$k] ?? 0);
        $earnings = [];
        if ($type === 'MONTHLY') {
            $base = round($num('base_salary'));
            self::push($earnings, 'BASE', 'Gaji Pokok', $base);
        } else {
            $paidDays = $presentDays + $paidLeave;
            $base = round($num('daily_rate') * $paidDays);
            self::push($earnings, 'BASE', "Upah Harian ({$paidDays} hari)", $base);
        }
        self::push($earnings, 'FIXED', 'Tunjangan Tetap', round($num('fixed_allowance')));
        self::push($earnings, 'TRANSPORT', "Uang Transport ({$presentDays} hari)", round($num('transport_per_day') * $presentDays));
        self::push($earnings, 'MEAL', "Uang Makan ({$presentDays} hari)", round($num('meal_per_day') * $presentDays));
        self::push($earnings, 'OVERTIME', 'Lembur (' . self::fmt($overtime) . ' jam)', round($overtime * $num('overtime_rate_per_hour')));

        $components = $in['components'] ?? [];
        foreach ($components as $c) {
            if (array_key_exists('is_active', $c) && !$c['is_active']) continue;
            if (strtoupper((string) $c['type']) === 'EARNING') {
                self::push($earnings, 'COMP_' . $c['id'], (string) $c['name'], round((float) $c['amount']));
            }
        }

        // Komisi (kena pajak) — satu baris gabungan.
        $commissions = array_values(array_filter($in['commissions'] ?? [], fn ($c) => round((float) ($c['amount'] ?? 0)) != 0));
        if ($commissions) {
            $n = count($commissions);
            self::push($earnings, 'COMMISSION', "Komisi ({$n} item)", round(array_sum(array_map(fn ($c) => round((float) $c['amount']), $commissions))));
        }

        // Reimburse dibayar bersama gaji (TIDAK kena pajak/BPJS).
        $reimbTotal = 0.0;
        foreach ($in['reimbursements'] ?? [] as $r) {
            $amt = round((float) ($r['amount'] ?? 0));
            if ($amt <= 0) continue;
            $label = 'Reimburse ' . trim(($r['request_number'] ?? '') . (!empty($r['category']) ? " ({$r['category']})" : ''));
            self::push($earnings, 'REIMB_' . $r['id'], $label, $amt);
            $reimbTotal += $amt;
        }

        // ── Penyesuaian manual ───────────────────────────────────────────────
        $adjustments = self::normalizeAdjustments($in['adjustments'] ?? []);
        $adjPlus  = array_sum(array_map(fn ($a) => max(0, $a['amount']), $adjustments));
        $adjMinus = array_sum(array_map(fn ($a) => max(0, -$a['amount']), $adjustments));

        $gross = array_sum(array_column($earnings, 'amount')) + $adjPlus;

        // ── Potongan ─────────────────────────────────────────────────────────
        $deductions = [];
        if ($type === 'MONTHLY') {
            $missing = $absentDays + $unpaidLeave;
            $absent = ($profile['absent_deduction_mode'] ?? 'PRORATE') === 'FIXED'
                ? $num('absent_deduction_amount') * $missing
                : ($scheduledDays > 0 ? $base / $scheduledDays * $missing : 0);
            self::push($deductions, 'ABSENT', "Potongan Tidak Hadir ({$missing} hari)", round($absent));
        }
        self::push($deductions, 'LATE', "Potongan Terlambat ({$lateCount}x, {$lateMinutes} menit)",
            round($lateCount * $num('late_deduction_per_occurrence') + $lateMinutes * $num('late_deduction_per_minute')));
        // BPJS: PERCENT (lama) = % gaji pokok; OFFICIAL = tarif resmi per program + iuran perusahaan.
        $employer = [];
        $bpjsMode = self::mode($profile, 'bpjs_mode', ['NONE', 'PERCENT', 'OFFICIAL'], 'PERCENT');
        if ($bpjsMode === 'PERCENT') {
            self::push($deductions, 'BPJS', 'BPJS Karyawan (' . self::fmt($num('bpjs_percent')) . '%)', round($base * $num('bpjs_percent') / 100));
        } elseif ($bpjsMode === 'OFFICIAL') {
            $wageBase = $num('bpjs_wage_base') > 0
                ? $num('bpjs_wage_base')
                : ($type === 'MONTHLY' ? $num('base_salary') : $base) + $num('fixed_allowance');
            $bpjs = PayrollTax::bpjs($profile, $wageBase);
            foreach ($bpjs['employee'] as $i) self::push($deductions, $i['code'], $i['label'], $i['amount']);
            foreach ($bpjs['employer'] as $i) self::push($employer, $i['code'], $i['label'], $i['amount']);
        }
        foreach ($components as $c) {
            if (array_key_exists('is_active', $c) && !$c['is_active']) continue;
            if (strtoupper((string) $c['type']) === 'DEDUCTION') {
                self::push($deductions, 'COMP_' . $c['id'], (string) $c['name'], round((float) $c['amount']));
            }
        }

        // ── PPh 21 ───────────────────────────────────────────────────────────
        // Bruto pajak = Σ earnings kecuali reimburse + adjustments positif + iuran JKK/JKM/Kesehatan perusahaan
        // − potongan tidak hadir/terlambat (upah yang tidak dibayarkan bukan penghasilan).
        $taxableGross = round(max(0, $gross - $reimbTotal - PayrollTax::sumCodes($deductions, ['ABSENT', 'LATE']))
            + PayrollTax::sumCodes($employer, PayrollTax::TAXABLE_EMPLOYER_CODES));
        $period = (string) ($in['period'] ?? $periodEnd->format('Y-m'));
        $ctx = $in['tax_context'] ?? [];
        $final = str_ends_with($period, '-12') || !empty($ctx['final']);
        $taxMethod = self::mode($profile, 'tax_method', ['NONE', 'PERCENT', 'TER'], 'PERCENT');
        $pension = PayrollTax::sumCodes($deductions, PayrollTax::PENSION_CODES);

        $ptkp = PayrollTax::normalizePtkp($profile['ptkp_status'] ?? 'TK/0');
        $taxDetails = ['method' => $taxMethod, 'ptkp' => $ptkp, 'category' => null, 'rate' => 0.0, 'taxable_gross' => (float) $taxableGross];
        $tax = 0.0;
        $taxLabel = 'PPh 21';
        if ($taxMethod === 'PERCENT') {
            // Perilaku lama: % × bruto (tanpa reimburse).
            $tax = round(($gross - $reimbTotal) * $num('tax_percent') / 100);
            $taxDetails['rate'] = $num('tax_percent');
            $taxLabel = 'PPh 21 (' . self::fmt($num('tax_percent')) . '%)';
        } elseif ($taxMethod === 'TER') {
            $taxDetails['category'] = PayrollTax::terCategory($ptkp);
            if ($final) {
                $months = (int) ($ctx['ytd_months'] ?? 0) + 1;
                $annual = PayrollTax::annualTax((float) ($ctx['ytd_taxable_gross'] ?? 0) + $taxableGross,
                    (float) ($ctx['ytd_pension'] ?? 0) + $pension, $ptkp, $months);
                $tax = max(0, round($annual['pph_terutang'] - (float) ($ctx['ytd_tax'] ?? 0)));
                $taxDetails['annual'] = $annual + ['ytd_tax' => (float) ($ctx['ytd_tax'] ?? 0)];
                $taxLabel = 'PPh 21 (Pasal 17 — masa pajak terakhir)';
            } else {
                $taxDetails['rate'] = PayrollTax::terRate($ptkp, $taxableGross);
                $tax = PayrollTax::terTax($ptkp, $taxableGross);
                $taxLabel = 'PPh 21 (TER ' . $taxDetails['category'] . ' ' . self::fmt($taxDetails['rate']) . '%)';
            }
        }
        self::applyTax($tax, $taxLabel, $profile, $deductions, $employer, $taxDetails);

        // ── Cicilan kasbon (paling akhir, tidak melebihi sisa gaji) ──────────
        $available = $gross - array_sum(array_column($deductions, 'amount')) - $adjMinus;
        foreach ($in['loans'] ?? [] as $l) {
            $amt = min(round((float) ($l['amount'] ?? 0)), max(0, round($available)));
            if ($amt <= 0) continue;
            self::push($deductions, 'LOAN_' . $l['id'], 'Cicilan Kasbon ' . ($l['loan_number'] ?? ('#' . $l['id'])), $amt);
            $available -= $amt;
        }

        $totalDeductions = array_sum(array_column($deductions, 'amount')) + $adjMinus;
        $gross = round($gross);
        $totalDeductions = round($totalDeductions);

        return [
            'salary_type'       => $type,
            'base_salary'       => (float) $base,
            'scheduled_days'    => $scheduledDays,
            'present_days'      => $presentDays,
            'late_count'        => $lateCount,
            'late_minutes'      => $lateMinutes,
            'early_leave_count' => $earlyCount,
            'paid_leave_days'   => $paidLeave,
            'unpaid_leave_days' => $unpaidLeave,
            'absent_days'       => $absentDays,
            'overtime_hours'    => $overtime,
            'earnings'          => $earnings,
            'deductions'        => $deductions,
            'adjustments'       => $adjustments,
            'gross'             => (float) $gross,
            'total_deductions'  => (float) $totalDeductions,
            'net'               => (float) max(0, $gross - $totalDeductions),
            'employer_contributions' => $employer,
            'tax_details'       => $taxDetails,
            'tenure_months'     => null,
            'effective_start'   => $from->toDateString(),
            'effective_end'     => $to->toDateString(),
        ];
    }

    /**
     * THR (Permenaker 6/2016) & Bonus: tanpa absensi/BPJS/kasbon/reimburse/komisi.
     * THR: masa kerja (bulan penuh) joined_at → pay_date; ≥12 → 1× upah, 1–11 → n/12 × upah, <1 → 0.
     * Upah MONTHLY = base_salary + fixed_allowance; DAILY = thr_wage (rata-rata BASE 12 slip terakhir) ?? daily_rate × 25.
     * BONUS = bonus_multiplier × base_salary (MONTHLY) / daily_rate × 25 (DAILY).
     * Pajak TER: TER(bruto regular bulan itu + bruto ini) − pajak slip regular bulan itu (min 0); tanpa slip regular → TER(bruto ini).
     */
    private static function calculateSpecial(array $in, string $periodType): array
    {
        $profile = $in['profile'] ?? [];
        $type    = strtoupper((string) ($profile['salary_type'] ?? 'MONTHLY')) === 'DAILY' ? 'DAILY' : 'MONTHLY';
        $num     = fn ($k) => (float) ($profile[$k] ?? 0);
        $start   = CarbonImmutable::parse($in['start'])->startOfDay();
        $end     = CarbonImmutable::parse($in['end'])->startOfDay();
        $asOf    = !empty($in['pay_date']) ? (string) $in['pay_date'] : $end->toDateString();
        $tenure  = self::tenureMonths($in['joined_at'] ?? null, $asOf);

        $earnings = [];
        if ($periodType === 'THR') {
            $wage = $type === 'MONTHLY'
                ? $num('base_salary') + $num('fixed_allowance')
                : ((float) ($in['thr_wage'] ?? 0) > 0 ? (float) $in['thr_wage'] : $num('daily_rate') * self::DAILY_TO_MONTHLY);
            $n = min(12, $tenure);
            $amount = $tenure >= 12 ? round($wage) : ($tenure >= 1 ? round($wage * $tenure / 12) : 0);
            self::push($earnings, 'THR', "THR Keagamaan ({$n}/12)", $amount);
        } else {
            $mult = (float) ($in['bonus_multiplier'] ?? 0);
            $wage = $type === 'MONTHLY' ? $num('base_salary') : $num('daily_rate') * self::DAILY_TO_MONTHLY;
            self::push($earnings, 'BONUS', 'Bonus (' . self::fmt($mult) . '× gaji)', round($mult * $wage));
        }

        $adjustments = self::normalizeAdjustments($in['adjustments'] ?? []);
        $adjPlus  = array_sum(array_map(fn ($a) => max(0, $a['amount']), $adjustments));
        $adjMinus = array_sum(array_map(fn ($a) => max(0, -$a['amount']), $adjustments));
        $gross = round(array_sum(array_column($earnings, 'amount')) + $adjPlus);

        $deductions = [];
        $employer = [];
        $ctx = $in['tax_context'] ?? [];
        $taxMethod = self::mode($profile, 'tax_method', ['NONE', 'PERCENT', 'TER'], 'PERCENT');
        $ptkp = PayrollTax::normalizePtkp($profile['ptkp_status'] ?? 'TK/0');
        $taxDetails = ['method' => $taxMethod, 'ptkp' => $ptkp, 'category' => null, 'rate' => 0.0, 'taxable_gross' => (float) $gross];
        $tax = 0.0;
        $taxLabel = 'PPh 21';
        if ($taxMethod === 'PERCENT') {
            $tax = round($gross * $num('tax_percent') / 100);
            $taxDetails['rate'] = $num('tax_percent');
            $taxLabel = 'PPh 21 (' . self::fmt($num('tax_percent')) . '%)';
        } elseif ($taxMethod === 'TER') {
            $taxDetails['category'] = PayrollTax::terCategory($ptkp);
            $regGross = $ctx['regular_taxable_gross'] ?? null;
            if ($regGross !== null) {
                $combined = (float) $regGross + $gross;
                $taxDetails['rate'] = PayrollTax::terRate($ptkp, $combined);
                $taxDetails['regular_taxable_gross'] = (float) $regGross;
                $taxDetails['regular_tax'] = (float) ($ctx['regular_tax'] ?? 0);
                $tax = max(0, PayrollTax::terTax($ptkp, $combined) - round((float) ($ctx['regular_tax'] ?? 0)));
            } else {
                $taxDetails['rate'] = PayrollTax::terRate($ptkp, $gross);
                $tax = PayrollTax::terTax($ptkp, $gross);
            }
            $taxLabel = 'PPh 21 (TER ' . $taxDetails['category'] . ' ' . self::fmt($taxDetails['rate']) . '%)';
        }
        self::applyTax($tax, $taxLabel, $profile, $deductions, $employer, $taxDetails);

        $totalDeductions = round(array_sum(array_column($deductions, 'amount')) + $adjMinus);

        return [
            'salary_type'       => $type,
            'base_salary'       => (float) round($wage),
            'scheduled_days'    => 0,
            'present_days'      => 0,
            'late_count'        => 0,
            'late_minutes'      => 0,
            'early_leave_count' => 0,
            'paid_leave_days'   => 0,
            'unpaid_leave_days' => 0,
            'absent_days'       => 0,
            'overtime_hours'    => 0.0,
            'earnings'          => $earnings,
            'deductions'        => $deductions,
            'adjustments'       => $adjustments,
            'gross'             => (float) $gross,
            'total_deductions'  => (float) $totalDeductions,
            'net'               => (float) max(0, $gross - $totalDeductions),
            'employer_contributions' => $employer,
            'tax_details'       => $taxDetails,
            'tenure_months'     => $tenure,
            'effective_start'   => $start->toDateString(),
            'effective_end'     => $end->toDateString(),
        ];
    }

    /** Masa kerja dalam bulan penuh dari tanggal masuk s/d tanggal acuan (tanpa tanggal masuk → 12). */
    public static function tenureMonths(?string $joinedAt, string $asOf): int
    {
        if (empty($joinedAt)) return 12;
        $j = CarbonImmutable::parse($joinedAt)->startOfDay();
        $a = CarbonImmutable::parse($asOf)->startOfDay();
        if ($a->lt($j)) return 0;
        $months = ($a->year - $j->year) * 12 + ($a->month - $j->month);
        // Bulan belum genap (tgl acuan < tgl masuk) — kecuali tgl acuan = akhir bulan.
        if ($a->day < $j->day && $a->day < $a->daysInMonth) $months--;
        return max(0, $months);
    }

    /** PPh 21 dipotong dari karyawan, atau dicatat sebagai biaya perusahaan (TAX_ER) bila ditanggung perusahaan. */
    private static function applyTax(float $tax, string $label, array $profile, array &$deductions, array &$employer, array &$details): void
    {
        $tax = (float) round(max(0, $tax));
        $borne = !empty($profile['tax_borne_by_company']);
        $details['amount'] = $tax;
        $details['borne_by_company'] = $borne;
        if ($borne) {
            self::push($employer, 'TAX_ER', 'PPh 21 ditanggung perusahaan', $tax);
        } else {
            self::push($deductions, 'TAX', $label, $tax);
        }
    }

    /** Nilai enum profil (huruf besar); kosong / tidak dikenal → default. */
    private static function mode(array $profile, string $key, array $allowed, string $default): string
    {
        $v = strtoupper(trim((string) ($profile[$key] ?? '')));
        return in_array($v, $allowed, true) ? $v : $default;
    }

    /** Bersihkan penyesuaian manual: label wajib, nominal ≠ 0, dibulatkan rupiah. */
    public static function normalizeAdjustments(?array $adjustments): array
    {
        $out = [];
        foreach ($adjustments ?? [] as $a) {
            $label  = trim((string) ($a['label'] ?? ''));
            $amount = round((float) ($a['amount'] ?? 0));
            if ($label === '' || $amount == 0) continue;
            $out[] = ['label' => mb_substr($label, 0, 100), 'amount' => (float) $amount];
        }
        return $out;
    }

    /** Item bernilai 0 tidak dimasukkan ke daftar. */
    private static function push(array &$list, string $code, string $label, float $amount): void
    {
        if ($amount == 0) return;
        $list[] = ['code' => $code, 'label' => $label, 'amount' => (float) $amount];
    }

    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}
