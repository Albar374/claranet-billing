<?php

namespace Tests\Unit;

use App\Services\PayrollCalculator;
use App\Services\PayrollTax;
use PHPUnit\Framework\TestCase;

/** Rumus penggajian (kontrak docs/payroll-contract.md) — murni, tanpa database. */
class PayrollCalculatorTest extends TestCase
{
    private const PAID = ['TAHUNAN', 'SAKIT', 'DARURAT', 'KEPERLUAN_KELUARGA', 'TUKAR_LIBUR'];

    private function profile(array $over = []): array
    {
        return $over + [
            'salary_type'                   => 'MONTHLY',
            'base_salary'                   => 5000000,
            'daily_rate'                    => 150000,
            'fixed_allowance'               => 500000,
            'transport_per_day'             => 20000,
            'meal_per_day'                  => 15000,
            'overtime_rate_per_hour'        => 25000,
            'late_deduction_per_occurrence' => 10000,
            'late_deduction_per_minute'     => 1000,
            'absent_deduction_mode'         => 'PRORATE',
            'absent_deduction_amount'       => 0,
            'bpjs_percent'                  => 1,
            'tax_percent'                   => 5,
        ];
    }

    /** November 2026: tgl 1 hari Minggu → Senin–Sabtu = 25 hari kerja. */
    private function input(array $over = []): array
    {
        return $over + [
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'profile' => $this->profile(),
            'components' => [
                ['id' => 7, 'name' => 'Tunjangan Jabatan', 'type' => 'EARNING', 'amount' => 300000, 'is_active' => true],
                ['id' => 8, 'name' => 'Kasbon', 'type' => 'DEDUCTION', 'amount' => 100000, 'is_active' => true],
                ['id' => 9, 'name' => 'Nonaktif', 'type' => 'EARNING', 'amount' => 999999, 'is_active' => false],
            ],
            'plans'   => [],
            'records' => [
                ['type' => 'CHECK_IN', 'status' => 'PRESENT', 'captured_at' => '2026-11-02 07:55:00', 'start_time' => '08:00:00'],
                ['type' => 'CHECK_OUT', 'status' => 'EARLY_LEAVE', 'captured_at' => '2026-11-02 15:00:00', 'start_time' => '08:00:00'],
                ['type' => 'CHECK_IN', 'status' => 'LATE', 'captured_at' => '2026-11-03 08:20:00', 'start_time' => '08:00:00'],
                ['type' => 'CHECK_IN', 'status' => 'PRESENT', 'captured_at' => '2026-11-04 08:00:00', 'start_time' => '08:00:00'],
                ['type' => 'CHECK_IN', 'status' => 'PENDING', 'captured_at' => '2026-11-05 08:00:00', 'start_time' => '08:00:00'],
                ['type' => 'CHECK_IN', 'status' => 'PRESENT', 'captured_at' => '2026-11-08 08:00:00', 'start_time' => '08:00:00'], // Minggu
            ],
            'leaves'  => [
                ['type' => 'SAKIT', 'date_start' => '2026-11-05', 'date_end' => '2026-11-06'],
                ['type' => 'LAINNYA', 'date_start' => '2026-11-07', 'date_end' => '2026-11-07'],
                ['type' => 'LEMBURAN_JAM', 'date_start' => '2026-11-10', 'date_end' => '2026-11-10', 'target_date' => '2026-11-10', 'hours' => 3],
                ['type' => 'REIMBURSE', 'date_start' => '2026-11-11', 'date_end' => '2026-11-11'],
            ],
            'adjustments' => [['label' => 'Bonus', 'amount' => 200000], ['label' => 'Denda', 'amount' => -50000], ['label' => '', 'amount' => 1]],
            'paid_leave_types'     => self::PAID,
            'default_working_days' => [1, 2, 3, 4, 5, 6],
        ];
    }

    private static function amounts(array $items): array
    {
        return array_column($items, 'amount', 'code');
    }

    public function test_monthly_full_calculation(): void
    {
        $r = PayrollCalculator::calculate($this->input());

        $this->assertSame(25, $r['scheduled_days']);
        $this->assertSame(4, $r['present_days']);
        $this->assertSame(1, $r['late_count']);
        $this->assertSame(20, $r['late_minutes']);
        $this->assertSame(1, $r['early_leave_count']);
        $this->assertSame(2, $r['paid_leave_days']);
        $this->assertSame(1, $r['unpaid_leave_days']);
        $this->assertSame(19, $r['absent_days']);
        $this->assertEquals(3.0, $r['overtime_hours']);

        $this->assertEquals([
            'BASE' => 5000000, 'FIXED' => 500000, 'TRANSPORT' => 80000, 'MEAL' => 60000, 'OVERTIME' => 75000, 'COMP_7' => 300000,
        ], self::amounts($r['earnings']));
        $this->assertEquals([
            'ABSENT' => 4000000, 'LATE' => 30000, 'BPJS' => 50000, 'COMP_8' => 100000, 'TAX' => 310750,
        ], self::amounts($r['deductions']));
        $this->assertCount(2, $r['adjustments']);

        $this->assertEquals(6215000, $r['gross']);
        $this->assertEquals(4540750, $r['total_deductions']);
        $this->assertEquals(1674250, $r['net']);
    }

    public function test_daily_salary_has_no_absent_deduction(): void
    {
        $r = PayrollCalculator::calculate($this->input([
            'profile'     => $this->profile(['salary_type' => 'DAILY', 'bpjs_percent' => 0, 'tax_percent' => 0]),
            'components'  => [],
            'adjustments' => [],
        ]));

        $earn = self::amounts($r['earnings']);
        $this->assertEquals(900000, $earn['BASE']); // 150rb × (4 hadir + 2 izin dibayar)
        $this->assertArrayNotHasKey('ABSENT', self::amounts($r['deductions']));
        $this->assertEquals(900000, $r['base_salary']);
    }

    public function test_fixed_absent_mode(): void
    {
        $r = PayrollCalculator::calculate($this->input([
            'profile' => $this->profile(['absent_deduction_mode' => 'FIXED', 'absent_deduction_amount' => 50000]),
        ]));
        $this->assertEquals(1000000, self::amounts($r['deductions'])['ABSENT']); // 50rb × (19 alpa + 1 izin tak dibayar)
    }

    public function test_effective_range_join_date_and_net_never_negative(): void
    {
        $r = PayrollCalculator::calculate([
            'start'     => '2026-11-01',
            'end'       => '2026-11-30',
            'joined_at' => '2026-11-16',
            'profile'   => ['salary_type' => 'MONTHLY', 'base_salary' => 1300000, 'tax_percent' => 0, 'bpjs_percent' => 0],
            'default_working_days' => [1, 2, 3, 4, 5, 6],
        ]);

        $this->assertSame(13, $r['scheduled_days']); // 16–30 Nov tanpa Minggu 22 & 29
        $this->assertSame(13, $r['absent_days']);
        $this->assertEquals(['BASE' => 1300000], self::amounts($r['earnings'])); // item 0 tidak dimasukkan
        $this->assertEquals(['ABSENT' => 1300000], self::amounts($r['deductions']));
        $this->assertEquals(0, $r['net']);
        $this->assertSame('2026-11-16', $r['effective_start']);
    }

    public function test_schedule_plans_override_default_working_days(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-07',
            'profile' => ['salary_type' => 'MONTHLY', 'base_salary' => 0],
            'plans'   => [
                '2026-11-01' => ['off' => false, 'source' => 'pattern', 'start_time' => '08:00:00'], // Minggu tapi dijadwalkan
                '2026-11-02' => ['off' => true, 'source' => 'date', 'start_time' => null],          // libur
            ],
            'default_working_days' => [1, 2, 3, 4, 5, 6],
        ]);
        $this->assertSame(6, $r['scheduled_days']);
    }

    public function test_overnight_shift_late_minutes(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'profile' => ['salary_type' => 'MONTHLY', 'base_salary' => 0],
            'records' => [
                ['type' => 'CHECK_IN', 'status' => 'LATE', 'captured_at' => '2026-11-03 00:30:00', 'start_time' => '22:00:00'],
            ],
        ]);
        $this->assertSame(1, $r['late_count']);
        $this->assertSame(150, $r['late_minutes']);
    }

    // ── v2: PPh21 TER, BPJS resmi, THR/Bonus, kasbon, reimburse, komisi ─────

    /** Profil bulanan 8 jt tanpa potongan absensi (agar angka pajak/BPJS mudah diperiksa). */
    private function v2Profile(array $over = []): array
    {
        return $over + [
            'salary_type'             => 'MONTHLY',
            'base_salary'             => 8000000,
            'fixed_allowance'         => 0,
            'absent_deduction_mode'   => 'FIXED',
            'absent_deduction_amount' => 0,
            'bpjs_mode'               => 'OFFICIAL',
            'bpjs_kesehatan'          => true,
            'bpjs_jht'                => true,
            'bpjs_jp'                 => true,
            'bpjs_jkk_jkm'            => true,
            'jkk_rate'                => 0.24,
            'tax_method'              => 'TER',
            'ptkp_status'             => 'TK/0',
            'tax_borne_by_company'    => false,
        ];
    }

    public function test_payroll_tax_tables(): void
    {
        $this->assertSame('A', PayrollTax::terCategory('TK/0'));
        $this->assertSame('B', PayrollTax::terCategory('K/1'));
        $this->assertSame('C', PayrollTax::terCategory('k3'));
        $this->assertEquals(0, PayrollTax::terRate('TK/0', 5400000));
        $this->assertEquals(0.25, PayrollTax::terRate('TK/0', 5400001));
        $this->assertEquals(1.5, PayrollTax::terRate('TK/0', 8363200));
        $this->assertEquals(34, PayrollTax::terRate('K/3', 2000000000));
        $this->assertEquals(54000000, PayrollTax::ptkpAmount('TK/0'));
        $this->assertEquals(72000000, PayrollTax::ptkpAmount('K/3'));
        // 60jt × 5% + 190jt × 15% + 50jt × 25%
        $this->assertEquals(44000000, PayrollTax::pasal17(300000000));
        $this->assertEquals(0, PayrollTax::pasal17(0));
    }

    public function test_ter_with_official_bpjs(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'period'  => '2026-11',
            'profile' => $this->v2Profile(),
        ]);

        $this->assertEquals(['BASE' => 8000000], self::amounts($r['earnings']));
        // Bruto pajak = 8.000.000 + JKK 19.200 + JKM 24.000 + BPJS Kes perusahaan 320.000 = 8.363.200 → TER A 1,5%.
        $this->assertEquals([
            'BPJS_KES' => 80000, 'BPJS_JHT' => 160000, 'BPJS_JP' => 80000, 'TAX' => 125448,
        ], self::amounts($r['deductions']));
        $this->assertEquals([
            'BPJS_KES_ER' => 320000, 'BPJS_JHT_ER' => 296000, 'BPJS_JP_ER' => 160000, 'BPJS_JKK_ER' => 19200, 'BPJS_JKM_ER' => 24000,
        ], self::amounts($r['employer_contributions']));
        $this->assertEquals(8363200, $r['tax_details']['taxable_gross']);
        $this->assertSame('A', $r['tax_details']['category']);
        $this->assertEquals(1.5, $r['tax_details']['rate']);
        $this->assertEquals(445448, $r['total_deductions']);
        $this->assertEquals(7554552, $r['net']);
    }

    public function test_ter_taxable_gross_excludes_absent_deduction(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'period'  => '2026-11',
            'profile' => $this->v2Profile(['absent_deduction_amount' => 100000]),
        ]);

        // 25 hari alpa × 100rb = 2.500.000 tidak dibayar → bruto pajak 8.000.000 − 2.500.000 + 363.200.
        $this->assertEquals(2500000, self::amounts($r['deductions'])['ABSENT']);
        $this->assertEquals(5863200, $r['tax_details']['taxable_gross']);
    }

    public function test_bpjs_wage_caps(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'profile' => $this->v2Profile(['base_salary' => 20000000, 'tax_method' => 'NONE']),
        ]);
        $d = self::amounts($r['deductions']);
        $this->assertEquals(120000, $d['BPJS_KES']); // 1% × batas 12 jt
        $this->assertEquals(400000, $d['BPJS_JHT']); // 2% × 20 jt (tanpa batas)
        $this->assertEquals(105474, $d['BPJS_JP']);  // 1% × batas 10.547.400
        $this->assertArrayNotHasKey('TAX', $d);
    }

    public function test_tax_borne_by_company(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'profile' => $this->v2Profile(['tax_borne_by_company' => true]),
        ]);
        $this->assertArrayNotHasKey('TAX', self::amounts($r['deductions']));
        $this->assertEquals(125448, self::amounts($r['employer_contributions'])['TAX_ER']);
        $this->assertEquals(125448, $r['tax_details']['amount']);
        $this->assertTrue($r['tax_details']['borne_by_company']);
        $this->assertEquals(7680000, $r['net']);
    }

    public function test_december_annual_pasal17(): void
    {
        $r = PayrollCalculator::calculate([
            'start'       => '2026-12-01',
            'end'         => '2026-12-31',
            'period'      => '2026-12',
            'profile'     => $this->v2Profile(),
            'tax_context' => [
                'ytd_taxable_gross' => 11 * 8363200,
                'ytd_pension'       => 11 * 240000,
                'ytd_tax'           => 11 * 125448,
                'ytd_months'        => 11,
            ],
        ]);
        // Bruto 100.358.400 − biaya jabatan 5.017.920 − iuran 2.880.000 − PTKP 54 jt = PKP 38.460.000 → 5% = 1.923.000
        // dikurangi PPh Jan–Nov 1.379.928.
        $this->assertEquals(543072, self::amounts($r['deductions'])['TAX']);
        $this->assertEquals(38460000, $r['tax_details']['annual']['pkp']);
        $this->assertEquals(1923000, $r['tax_details']['annual']['pph_terutang']);
    }

    public function test_resign_month_uses_annual_method(): void
    {
        $r = PayrollCalculator::calculate([
            'start'       => '2026-05-01',
            'end'         => '2026-05-31',
            'period'      => '2026-05',
            'profile'     => $this->v2Profile(),
            'tax_context' => ['final' => true, 'ytd_taxable_gross' => 0, 'ytd_pension' => 0, 'ytd_tax' => 0, 'ytd_months' => 0],
        ]);
        // 1 bulan: bruto 8.363.200 − bj 418.160 − iuran 240.000 < PTKP → 0.
        $this->assertArrayNotHasKey('TAX', self::amounts($r['deductions']));
        $this->assertArrayHasKey('annual', $r['tax_details']);
    }

    public function test_thr_proportional_and_full(): void
    {
        $base = [
            'period_type' => 'THR',
            'period'      => '2026-03',
            'start'       => '2026-03-01',
            'end'         => '2026-03-31',
            'pay_date'    => '2026-03-20',
            'profile'     => ['salary_type' => 'MONTHLY', 'base_salary' => 6000000, 'fixed_allowance' => 600000, 'tax_percent' => 0, 'bpjs_percent' => 2],
        ];

        $r = PayrollCalculator::calculate($base + ['joined_at' => '2025-09-10']);
        $this->assertSame(6, $r['tenure_months']);
        $this->assertEquals(['THR' => 3300000], self::amounts($r['earnings'])); // 6/12 × 6,6 jt
        $this->assertSame('THR Keagamaan (6/12)', $r['earnings'][0]['label']);
        $this->assertEquals([], $r['deductions']); // THR tanpa BPJS/potongan absensi
        $this->assertEquals(3300000, $r['net']);

        $r = PayrollCalculator::calculate($base + ['joined_at' => '2020-01-01']);
        $this->assertEquals(['THR' => 6600000], self::amounts($r['earnings']));

        $r = PayrollCalculator::calculate($base + ['joined_at' => '2026-03-01']);
        $this->assertSame(0, $r['tenure_months']);
        $this->assertEquals(0, $r['gross']);
    }

    public function test_thr_ter_tax_uses_regular_slip_same_month(): void
    {
        $r = PayrollCalculator::calculate([
            'period_type' => 'THR',
            'period'      => '2026-03',
            'start'       => '2026-03-01',
            'end'         => '2026-03-31',
            'pay_date'    => '2026-03-20',
            'joined_at'   => '2020-01-01',
            'profile'     => ['salary_type' => 'MONTHLY', 'base_salary' => 6000000, 'fixed_allowance' => 600000, 'tax_method' => 'TER', 'ptkp_status' => 'TK/0'],
            'tax_context' => ['regular_taxable_gross' => 8363200, 'regular_tax' => 125448],
        ]);
        // TER A(8.363.200 + 6.600.000 = 14.963.200) = 6% → 897.792 − 125.448.
        $this->assertEquals(772344, self::amounts($r['deductions'])['TAX']);
    }

    public function test_bonus_multiplier(): void
    {
        $r = PayrollCalculator::calculate([
            'period_type'      => 'BONUS',
            'period'           => '2026-12',
            'start'            => '2026-12-01',
            'end'              => '2026-12-31',
            'bonus_multiplier' => 1.5,
            'profile'          => ['salary_type' => 'DAILY', 'daily_rate' => 100000, 'tax_percent' => 0],
            'adjustments'      => [['label' => 'Bonus target', 'amount' => 250000]],
        ]);
        $this->assertEquals(['BONUS' => 3750000], self::amounts($r['earnings'])); // 1,5 × 100rb × 25
        $this->assertEquals(4000000, $r['gross']);
    }

    public function test_loans_reimbursements_and_commissions(): void
    {
        $r = PayrollCalculator::calculate([
            'start'          => '2026-11-01',
            'end'            => '2026-11-30',
            'profile'        => ['salary_type' => 'MONTHLY', 'base_salary' => 5000000, 'absent_deduction_mode' => 'FIXED', 'absent_deduction_amount' => 0, 'bpjs_percent' => 0, 'tax_percent' => 5],
            'commissions'    => [['id' => 1, 'amount' => 100000], ['id' => 2, 'amount' => 150000]],
            'reimbursements' => [['id' => 9, 'request_number' => 'RB-001', 'category' => 'BBM', 'amount' => 75000]],
            'loans'          => [['id' => 3, 'loan_number' => 'KSB-202611-0001', 'amount' => 500000]],
        ]);

        $earn = self::amounts($r['earnings']);
        $this->assertEquals(['BASE' => 5000000, 'COMMISSION' => 250000, 'REIMB_9' => 75000], $earn);
        $this->assertSame('Komisi (2 item)', $r['earnings'][1]['label']);
        $this->assertSame('Reimburse RB-001 (BBM)', $r['earnings'][2]['label']);
        // Pajak 5% × (bruto − reimburse) = 5% × 5.250.000; reimburse tidak kena pajak.
        $this->assertEquals(['TAX' => 262500, 'LOAN_3' => 500000], self::amounts($r['deductions']));
        $this->assertEquals(5250000, $r['tax_details']['taxable_gross']);
        $this->assertEquals(5325000, $r['gross']);
        $this->assertEquals(4562500, $r['net']);
    }

    public function test_loan_deduction_capped_by_net(): void
    {
        $r = PayrollCalculator::calculate([
            'start'   => '2026-11-01',
            'end'     => '2026-11-30',
            'profile' => ['salary_type' => 'MONTHLY', 'base_salary' => 300000, 'absent_deduction_mode' => 'FIXED', 'bpjs_percent' => 0, 'tax_percent' => 0],
            'loans'   => [['id' => 3, 'loan_number' => 'KSB-1', 'amount' => 500000]],
        ]);
        $this->assertEquals(['LOAN_3' => 300000], self::amounts($r['deductions']));
        $this->assertEquals(0, $r['net']);
    }
}
