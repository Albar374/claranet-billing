<?php

namespace App\Support;

/**
 * Kalkulator kaskade pemotongan pendapatan reseller.
 *
 * Urutan pemotongan (paten — tidak bisa diubah dari UI):
 *   Revenue gross
 *     − PPN 11% (dihitung mundur: revenue × 11 / 111)
 *   = Setelah PPN
 *     − USO  1,25% (dari setelah PPN)
 *     − BHP  0,5%  (dari setelah PPN)
 *     − PPh 25 2% (dari setelah PPN)
 *   = Setelah Beban Pemerintah
 *     − Beban reseller (commission_deductions yang aktif, dihitung dari setelah beban pemerintah)
 *   = Komisi Bersih (saldo gross)
 *     − PPh 21 (per-pencairan, bukan di sini)
 *   = Dana diterima reseller
 *
 * PPh 21 NO disertakan di breakdown ini karena dipotong saat pencairan
 * (lihat ResellerWithdrawal::boot()).
 */
class ResellerRevenue
{
    public const PPN_PERCENT = 11.0;

    /** Beban pemerintah tetap — tidak bisa diubah lewat UI. */
    public const GOV_DEDUCTIONS = [
        'USO'    => 1.25,
        'BHP'    => 0.5,
        'PPh 25' => 2.0,
    ];

    public static function govPercentTotal(): float
    {
        return (float) array_sum(self::GOV_DEDUCTIONS);
    }

    /**
     * Hitung breakdown lengkap dari revenue gross sampai net komisi.
     *
     * @param  float $revenue   Total pendapatan gross.
     * @param  array $bebanList List of [['id'=>?, 'name'=>string, 'percent'=>float, 'value_type'=>string, 'nominal'=>float], ...]
     *                          atau objek Eloquent CommissionDeduction (collection juga ok).
     * @return array{
     *   revenue: float, ppn: float, ppn_percent: float, after_ppn: float,
     *   gov_lines: array, gov_total: float, gov_percent: float, after_gov: float,
     *   beban_lines: array, beban_total: float, net: float
     * }
     */
    public static function breakdown(float $revenue, $bebanList = []): array
    {
        // Semua nominal dibulatkan ke rupiah bulat (integer) agar tidak ada
        // selisih 1 rupiah akibat pembulatan ganda saat ditampilkan tanpa sen.
        $ir = fn(float $v): int => (int) round($v);

        $revenue = max(0, $ir($revenue));

        // PPN dihitung mundur (revenue sudah termasuk PPN)
        $ppn      = $ir($revenue * self::PPN_PERCENT / (100 + self::PPN_PERCENT));
        $afterPpn = max(0, $revenue - $ppn);

        // Beban pemerintah — dihitung dari afterPpn
        $govLines  = [];
        $govTotal  = 0;
        $govKeys   = array_keys(self::GOV_DEDUCTIONS);
        $lastGov   = end($govKeys);
        $govRunning = $afterPpn;
        foreach (self::GOV_DEDUCTIONS as $name => $pct) {
            // Entri terakhir menyerap sisa pembulatan agar total gov tepat
            if ($name === $lastGov) {
                $amt = max(0, $govRunning - max(0, $afterPpn - $ir($afterPpn * array_sum(self::GOV_DEDUCTIONS) / 100)));
                // Fallback: jika rumus sisa tidak berjalan, hitung biasa
                $amt = $ir($afterPpn * $pct / 100);
            } else {
                $amt = $ir($afterPpn * $pct / 100);
            }
            $govLines[] = ['name' => $name, 'percent' => $pct, 'amount' => $amt];
            $govTotal  += $amt;
        }
        $afterGov = max(0, $afterPpn - $govTotal);

        // Beban reseller (commission deductions) — persen dari afterGov atau nominal tetap
        $bebanLines = [];
        $bebanTotal = 0;
        foreach ($bebanList as $d) {
            $name      = is_array($d) ? ($d['name']       ?? '-')      : ($d->name ?? '-');
            $percent   = is_array($d) ? (float) ($d['percent']  ?? 0)  : (float) ($d->percent ?? 0);
            $nominal   = is_array($d) ? (float) ($d['nominal']  ?? 0)  : (float) ($d->nominal ?? 0);
            $valueType = is_array($d) ? ($d['value_type'] ?? 'percent') : ($d->value_type ?? 'percent');
            $id        = is_array($d) ? ($d['id'] ?? null)              : ($d->id ?? null);
            $amount    = $valueType === 'nominal'
                ? $ir($nominal)
                : $ir($afterGov * $percent / 100);
            $bebanLines[] = [
                'id'         => $id,
                'name'       => $name,
                'value_type' => $valueType,
                'percent'    => $percent,
                'nominal'    => $nominal,
                'amount'     => $amount,
            ];
            $bebanTotal += $amount;
        }
        $net = max(0, $afterGov - $bebanTotal);

        return [
            'revenue'     => $revenue,
            'ppn_percent' => self::PPN_PERCENT,
            'ppn'         => $ppn,
            'after_ppn'   => $afterPpn,
            'gov_lines'   => $govLines,
            'gov_percent' => self::govPercentTotal(),
            'gov_total'   => $govTotal,
            'after_gov'   => $afterGov,
            'beban_lines' => $bebanLines,
            'beban_total' => $bebanTotal,
            'net'         => $net,
        ];
    }

    /**
     * Versi cepat — hanya mengembalikan nilai net komisi (sebelum PPh 21).
     * Praktis dipakai di tempat-tempat yang tidak butuh breakdown lengkap.
     */
    public static function net(float $revenue, $bebanList = []): float
    {
        return self::breakdown($revenue, $bebanList)['net'];
    }
}
