<?php

namespace App\Support\Features\Iot\Energy;

/**
 * Perhitungan murni kWh (tanpa DB) — dipakai Energy::computeDay dan diuji langsung.
 */
final class EnergyMath
{
    /**
     * Konsumsi dari deret counter kumulatif energy_kwh (urut waktu).
     * Selisih positif dijumlah; nilai turun = counter direset (perangkat restart / dihapus) → konsumsi sejak reset
     * dianggap = nilai baru (counter mulai dari 0).
     * @param array<int, float|int|string|null> $values
     */
    public static function counterDelta(array $values): float
    {
        $sum = 0.0;
        $prev = null;
        foreach ($values as $v) {
            if ($v === null || $v === '' || !is_numeric($v)) continue;
            $v = (float) $v;
            if ($v < 0) continue;
            if ($prev !== null) {
                $d = $v - $prev;
                $sum += $d >= 0 ? $d : $v;
            }
            $prev = $v;
        }
        return round($sum, 4);
    }

    /**
     * Integrasi daya (W) terhadap waktu → kWh. Tiap sampel dianggap berlaku sampai sampel berikutnya, paling lama
     * $maxGap detik (perangkat diam lebih lama = dianggap tidak ada data), dipotong ke jendela [$startTs, $endTs).
     * Sampel sebelum $startTs boleh disertakan (menutup awal jendela).
     * @param array<int, array{0:int, 1:float|int|string}> $points [[unix_ts, watt], ...] urut waktu
     */
    public static function integratePower(array $points, int $startTs, int $endTs, int $maxGap = 1200): float
    {
        if ($endTs <= $startTs) return 0.0;
        usort($points, fn ($a, $b) => $a[0] <=> $b[0]);
        $wh = 0.0;
        $n = count($points);
        for ($i = 0; $i < $n; $i++) {
            $t = (int) $points[$i][0];
            $p = (float) $points[$i][1];
            if ($p <= 0) continue;
            $next = $i + 1 < $n ? (int) $points[$i + 1][0] : $endTs;
            $segEnd = min($next, $t + $maxGap, $endTs);
            $segStart = max($t, $startTs);
            if ($segEnd > $segStart) $wh += $p * ($segEnd - $segStart) / 3600;
        }
        return round($wh / 1000, 4);
    }

    /** Rata-rata daya per jam (W) → kWh (tiap jam yang punya data = 1 jam penuh). @param array<int, float|int|string> $hourlyAvg */
    public static function hourlyPower(array $hourlyAvg): float
    {
        $wh = 0.0;
        foreach ($hourlyAvg as $w) {
            if (is_numeric($w) && (float) $w > 0) $wh += (float) $w;
        }
        return round($wh / 1000, 4);
    }
}
