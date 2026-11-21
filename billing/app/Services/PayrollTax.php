<?php

namespace App\Services;

use App\Models\HrEmployee;
use App\Models\HrPayslip;

/**
 * PPh 21 (TER PP 58/2023 + Pasal 17 tahunan) & iuran BPJS resmi — fungsi murni/statis.
 * Tabel ada di config/payroll_tax.php; dibaca lewat config() bila Laravel aktif, atau langsung
 * dari file (unit test tanpa framework).
 */
class PayrollTax
{
    private static ?array $cfg = null;

    public static function config(): array
    {
        if (self::$cfg !== null) return self::$cfg;
        $cfg = null;
        try {
            if (function_exists('app') && app()->bound('config')) {
                $cfg = config('payroll_tax');
            }
        } catch (\Throwable $e) {
            $cfg = null;
        }
        if (!is_array($cfg) || empty($cfg['ter'])) {
            $cfg = require __DIR__ . '/../../config/payroll_tax.php';
        }
        return self::$cfg = $cfg;
    }

    /** Normalisasi status PTKP: 'k1' / 'K-1' / 'K/1' → 'K/1'; tidak dikenal → 'TK/0'. */
    public static function normalizePtkp(?string $ptkp): string
    {
        $p = strtoupper(preg_replace('/\s+/', '', (string) $ptkp));
        if (preg_match('/^(TK|K)[\/\-]?([0-3])$/', $p, $m)) {
            return $m[1] . '/' . $m[2];
        }
        return 'TK/0';
    }

    /** Kategori TER: 'A' | 'B' | 'C'. */
    public static function terCategory(string $ptkp): string
    {
        return self::config()['ter_category'][self::normalizePtkp($ptkp)] ?? 'A';
    }

    /** Tarif TER bulanan (persen) untuk bruto bulanan. */
    public static function terRate(string $ptkp, float $monthlyGross): float
    {
        if ($monthlyGross <= 0) return 0.0;
        foreach (self::config()['ter'][self::terCategory($ptkp)] as [$upper, $rate]) {
            if ($upper === null || $monthlyGross <= $upper) {
                return (float) $rate;
            }
        }
        return 0.0;
    }

    /** PPh 21 bulanan metode TER (dibulatkan rupiah). */
    public static function terTax(string $ptkp, float $monthlyGross): float
    {
        return (float) round(max(0, $monthlyGross) * self::terRate($ptkp, $monthlyGross) / 100);
    }

    /** PTKP tahunan. */
    public static function ptkpAmount(string $ptkp): float
    {
        $c = self::config()['ptkp'];
        $p = self::normalizePtkp($ptkp);
        [$status, $dep] = explode('/', $p);
        $amount = (float) $c['base'];
        if ($status === 'K') $amount += (float) $c['married'];
        $amount += min((int) $dep, (int) $c['max_dependents']) * (float) $c['dependent'];
        return $amount;
    }

    /** PPh terutang setahun tarif progresif Pasal 17 atas PKP tahunan. */
    public static function pasal17(float $pkpAnnual): float
    {
        $pkp = max(0, $pkpAnnual);
        $tax = 0.0;
        $lower = 0.0;
        foreach (self::config()['pasal17'] as [$upper, $rate]) {
            if ($pkp <= $lower) break;
            $slice = $upper === null ? $pkp - $lower : min($pkp, (float) $upper) - $lower;
            $tax += $slice * $rate / 100;
            if ($upper === null) break;
            $lower = (float) $upper;
        }
        return (float) round($tax);
    }

    /** Biaya jabatan setahun: 5% bruto, maks 500rb × bulan (maks 6jt). */
    public static function biayaJabatan(float $brutoAnnual, int $months = 12): float
    {
        $c = self::config()['biaya_jabatan'];
        $max = min((float) $c['max_annual'], (float) $c['max_monthly'] * max(1, min(12, $months)));
        return (float) round(min(max(0, $brutoAnnual) * $c['percent'] / 100, $max));
    }

    /** PKP tahunan dibulatkan ke bawah ribuan. */
    public static function pkp(float $netto, string $ptkp): float
    {
        return (float) max(0, floor(($netto - self::ptkpAmount($ptkp)) / 1000) * 1000);
    }

    /**
     * Pajak setahun metode Pasal 17 (masa pajak terakhir: Desember / bulan terakhir bekerja).
     * @return array{bruto:float, biaya_jabatan:float, iuran_pensiun:float, netto:float, ptkp:float, pkp:float, pph_terutang:float, months:int}
     */
    public static function annualTax(float $brutoAnnual, float $pensionAnnual, string $ptkp, int $months = 12): array
    {
        $bj = self::biayaJabatan($brutoAnnual, $months);
        $netto = max(0, $brutoAnnual - $bj - $pensionAnnual);
        $pkp = self::pkp($netto, $ptkp);
        return [
            'bruto'         => (float) round($brutoAnnual),
            'biaya_jabatan' => $bj,
            'iuran_pensiun' => (float) round($pensionAnnual),
            'netto'         => (float) round($netto),
            'ptkp'          => self::ptkpAmount($ptkp),
            'pkp'           => $pkp,
            'pph_terutang'  => self::pasal17($pkp),
            'months'        => $months,
        ];
    }

    /** Batas upah JP dari setting `payroll_jp_wage_cap` (fallback config). */
    public static function jpWageCap(): float
    {
        $default = (float) (self::config()['bpjs']['jp']['wage_cap'] ?? 10547400);
        try {
            if (function_exists('setting')) {
                $v = (float) setting('payroll_jp_wage_cap', $default);
                return $v > 0 ? $v : $default;
            }
        } catch (\Throwable $e) {
            // DB belum siap (unit test) → default.
        }
        return $default;
    }

    /**
     * Iuran BPJS resmi. $profile: bpjs_kesehatan, bpjs_jht, bpjs_jp, bpjs_jkk_jkm (bool, default true),
     * jkk_rate (persen), jp_wage_cap (opsional; default config — service mengisi dari setting).
     * @return array{employee: array<int,array{code:string,label:string,amount:float}>, employer: array<int,array{code:string,label:string,amount:float}>}
     */
    public static function bpjs(array $profile, float $wageBase): array
    {
        $c = self::config()['bpjs'];
        $on = fn (string $k) => !array_key_exists($k, $profile) || (bool) $profile[$k];
        $wage = max(0, $wageBase);
        $ee = [];
        $er = [];
        $push = function (array &$list, string $code, string $label, float $amount) {
            $amount = (float) round($amount);
            if ($amount > 0) $list[] = ['code' => $code, 'label' => $label, 'amount' => $amount];
        };

        if ($on('bpjs_kesehatan')) {
            $base = $c['kesehatan']['wage_cap'] ? min($wage, (float) $c['kesehatan']['wage_cap']) : $wage;
            $push($ee, 'BPJS_KES', 'BPJS Kesehatan (' . self::pct($c['kesehatan']['employee']) . '%)', $base * $c['kesehatan']['employee'] / 100);
            $push($er, 'BPJS_KES_ER', 'BPJS Kesehatan Perusahaan (' . self::pct($c['kesehatan']['employer']) . '%)', $base * $c['kesehatan']['employer'] / 100);
        }
        if ($on('bpjs_jht')) {
            $push($ee, 'BPJS_JHT', 'BPJS JHT (' . self::pct($c['jht']['employee']) . '%)', $wage * $c['jht']['employee'] / 100);
            $push($er, 'BPJS_JHT_ER', 'BPJS JHT Perusahaan (' . self::pct($c['jht']['employer']) . '%)', $wage * $c['jht']['employer'] / 100);
        }
        if ($on('bpjs_jp')) {
            $cap = (float) ($profile['jp_wage_cap'] ?? 0) ?: (float) $c['jp']['wage_cap'];
            $base = $cap > 0 ? min($wage, $cap) : $wage;
            $push($ee, 'BPJS_JP', 'BPJS Jaminan Pensiun (' . self::pct($c['jp']['employee']) . '%)', $base * $c['jp']['employee'] / 100);
            $push($er, 'BPJS_JP_ER', 'BPJS Jaminan Pensiun Perusahaan (' . self::pct($c['jp']['employer']) . '%)', $base * $c['jp']['employer'] / 100);
        }
        if ($on('bpjs_jkk_jkm')) {
            $jkk = isset($profile['jkk_rate']) && $profile['jkk_rate'] !== null && $profile['jkk_rate'] !== ''
                ? (float) $profile['jkk_rate'] : (float) $c['jkk_default_rate'];
            $push($er, 'BPJS_JKK_ER', 'BPJS JKK Perusahaan (' . self::pct($jkk) . '%)', $wage * $jkk / 100);
            $push($er, 'BPJS_JKM_ER', 'BPJS JKM Perusahaan (' . self::pct($c['jkm']['employer']) . '%)', $wage * $c['jkm']['employer'] / 100);
        }

        return ['employee' => $ee, 'employer' => $er];
    }

    /** Kode iuran perusahaan yang menambah bruto pajak (JKK, JKM, BPJS Kesehatan perusahaan). */
    public const TAXABLE_EMPLOYER_CODES = ['BPJS_JKK_ER', 'BPJS_JKM_ER', 'BPJS_KES_ER'];

    /** Kode potongan karyawan yang mengurangi neto tahunan (iuran pensiun/JHT). */
    public const PENSION_CODES = ['BPJS_JHT', 'BPJS_JP'];

    /** Bruto pajak suatu slip tersimpan (tax_details.taxable_gross; slip lama: gross − reimburse). */
    public static function slipTaxableGross(HrPayslip $s): float
    {
        $d = $s->tax_details ?? [];
        if (isset($d['taxable_gross'])) return (float) $d['taxable_gross'];
        $reimb = 0.0;
        foreach ($s->earnings ?? [] as $i) {
            if (str_starts_with((string) ($i['code'] ?? ''), 'REIMB_')) $reimb += (float) ($i['amount'] ?? 0);
        }
        return max(0, (float) $s->gross - $reimb);
    }

    /** PPh 21 slip (termasuk yang ditanggung perusahaan). */
    public static function slipTax(HrPayslip $s): float
    {
        $d = $s->tax_details ?? [];
        if (isset($d['amount'])) return (float) $d['amount'];
        return self::sumCodes($s->deductions ?? [], ['TAX']);
    }

    /** Σ iuran pensiun karyawan (JHT + JP) pada slip. */
    public static function slipPension(HrPayslip $s): float
    {
        return self::sumCodes($s->deductions ?? [], self::PENSION_CODES);
    }

    public static function sumCodes(array $items, array $codes): float
    {
        $t = 0.0;
        foreach ($items as $i) {
            if (in_array((string) ($i['code'] ?? ''), $codes, true)) $t += (float) ($i['amount'] ?? 0);
        }
        return $t;
    }

    /**
     * Data bukti potong 1721-A1 setahun dari slip PAID karyawan.
     * @return array{year:int, employee:array, months:array, gross_salary:float, tunjangan_pph:float, premi_asuransi:float, bonus_thr:float, bruto:float, biaya_jabatan:float, iuran_pensiun:float, netto:float, ptkp:float, pkp:float, pph_terutang:float, pph_dipotong:float, status_lunas:bool}
     */
    public static function annualSummary(HrEmployee $e, int $year): array
    {
        $e->loadMissing('salaryProfile');
        $ptkp = self::normalizePtkp($e->salaryProfile?->ptkp_status ?? 'TK/0');

        $slips = HrPayslip::with('period')
            ->where('employee_id', $e->id)
            ->where('status', 'PAID')
            ->whereHas('period', fn ($q) => $q->where('period', 'like', $year . '-%'))
            ->get()
            ->sortBy(fn (HrPayslip $s) => $s->period?->period . '-' . ($s->period?->type ?? 'REGULAR'));

        $months = [];
        $gross = 0.0; $tunjPph = 0.0; $premi = 0.0; $bonus = 0.0; $pension = 0.0; $taxPaid = 0.0;
        $regularMonths = [];
        foreach ($slips as $s) {
            $type = $s->period?->type ?? 'REGULAR';
            $taxable = self::slipTaxableGross($s);
            $tax = self::slipTax($s);
            $employer = $s->employer_contributions ?? [];
            $premiSlip = self::sumCodes($employer, self::TAXABLE_EMPLOYER_CODES);
            $borne = self::sumCodes($employer, ['TAX_ER']);

            if ($type === 'REGULAR') {
                // Bruto pajak slip sudah memuat premi JKK/JKM/Kesehatan perusahaan → pisahkan agar tidak dobel.
                $gross += max(0, $taxable - $premiSlip);
                $regularMonths[$s->period->period] = true;
            } else {
                $bonus += $taxable;
            }
            $premi += $premiSlip;
            $tunjPph += $borne;
            $pension += self::slipPension($s);
            $taxPaid += $tax;
            $months[] = [
                'period'        => (string) $s->period?->period,
                'type'          => $type,
                'taxable_gross' => (float) $taxable,
                'tax'           => (float) $tax,
            ];
        }

        $bruto = $gross + $tunjPph + $premi + $bonus;
        $annual = self::annualTax($bruto, $pension, $ptkp, max(1, count($regularMonths)));

        return [
            'year'     => $year,
            'employee' => [
                'name' => (string) $e->full_name,
                'code' => (string) $e->employee_code,
                'nik'  => $e->nik ?? null,
                'npwp' => $e->npwp ?? null,
                'ptkp' => $ptkp,
            ],
            'months'         => $months,
            'gross_salary'   => (float) round($gross),
            'tunjangan_pph'  => (float) round($tunjPph),
            'premi_asuransi' => (float) round($premi),
            'bonus_thr'      => (float) round($bonus),
            'bruto'          => $annual['bruto'],
            'biaya_jabatan'  => $annual['biaya_jabatan'],
            'iuran_pensiun'  => $annual['iuran_pensiun'],
            'netto'          => $annual['netto'],
            'ptkp'           => $annual['ptkp'],
            'pkp'            => $annual['pkp'],
            'pph_terutang'   => $annual['pph_terutang'],
            'pph_dipotong'   => (float) round($taxPaid),
            'status_lunas'   => round($taxPaid) >= $annual['pph_terutang'],
        ];
    }

    private static function pct(float|int $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    }
}
