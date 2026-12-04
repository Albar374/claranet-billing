<?php

namespace App\Support\Features\Traffic;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * MONITORING TRAFIK UPLINK — API baca (CONTRACT T) + pengaturan.
 * Pengumpulan data: TrafficCollector (traffic:collect tiap menit, traffic:rollup tiap jam).
 *
 * Semua nilai trafik dalam bit per detik (bps). "Beban" (load) sebuah sampel = max(rx_bps, tx_bps) — arah
 * yang lebih padat menentukan utilisasi uplink (independen dari direction_hint).
 *
 * Saklar (Setting grup "traffic", semuanya global di mysql):
 *   traffic_enabled          '0'   master fitur (collector, alert, halaman)
 *   traffic_warn_percent     '80'  status warn bila utilisasi p95 ≥ N% kapasitas (bisa ditimpa per interface)
 *   traffic_critical_percent '95'  status critical bila utilisasi p95 ≥ N%
 *   traffic_alert_enabled    '1'   kirim peringatan saat beban rata-rata N menit terakhir melewati ambang
 *   traffic_alert_minutes    '5'   jendela rata-rata untuk peringatan (menit)
 *   traffic_wa_numbers       ''    nomor WA tambahan penerima peringatan (pisah koma/baris)
 *   traffic_raw_days         '7'   sampel mentah per menit disimpan N hari
 *   traffic_hourly_days      '400' rollup per jam disimpan N hari
 *   traffic_router_timeout   '5'   tenggat per router per putaran (detik)
 *   traffic_run_budget       '45'  batas total satu putaran collector (detik); router sisanya diambil putaran berikut
 */
final class UplinkTraffic
{
    public const DEFAULTS = [
        'traffic_enabled'          => '0',
        'traffic_warn_percent'     => '80',
        'traffic_critical_percent' => '95',
        'traffic_alert_enabled'    => '1',
        'traffic_alert_minutes'    => '5',
        'traffic_wa_numbers'       => '',
        'traffic_raw_days'         => '7',
        'traffic_hourly_days'      => '400',
        'traffic_router_timeout'   => '5',
        'traffic_run_budget'       => '45',
    ];

    /** Batas [min, max, label] setting angka. */
    public const NUMERIC = [
        'traffic_warn_percent'     => [1, 100, 'ambang peringatan (%)'],
        'traffic_critical_percent' => [1, 100, 'ambang kritis (%)'],
        'traffic_alert_minutes'    => [1, 60, 'jendela rata-rata peringatan (menit)'],
        'traffic_raw_days'         => [1, 60, 'sampel mentah disimpan (hari)'],
        'traffic_hourly_days'      => [30, 1000, 'rollup per jam disimpan (hari)'],
        'traffic_router_timeout'   => [1, 20, 'tenggat per router (detik)'],
        'traffic_run_budget'       => [10, 55, 'batas waktu satu putaran (detik)'],
    ];

    /** Data mentah dipakai untuk rentang ≤ 48 jam (resolusi auto). */
    public const RAW_MAX_HOURS = 48;

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) Setting::get('traffic_enabled', self::DEFAULTS['traffic_enabled']) === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(): bool
    {
        try {
            return Schema::connection('mysql')->hasTable('uplink_interfaces')
                && Schema::connection('mysql')->hasTable('uplink_traffic_samples')
                && Schema::connection('mysql')->hasTable('uplink_traffic_hourly');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function raw(string $key): string
    {
        try {
            return (string) Setting::get($key, self::DEFAULTS[$key]);
        } catch (\Throwable) {
            return self::DEFAULTS[$key];
        }
    }

    private static function num(string $key): int
    {
        [$min, $max] = self::NUMERIC[$key];
        $v = self::raw($key);
        $v = is_numeric($v) ? (int) $v : (int) self::DEFAULTS[$key];
        return max($min, min($max, $v));
    }

    public static function settings(): array
    {
        $out = [
            'traffic_enabled'       => self::raw('traffic_enabled') === '1',
            'traffic_alert_enabled' => self::raw('traffic_alert_enabled') === '1',
            'traffic_wa_numbers'    => self::raw('traffic_wa_numbers'),
        ];
        foreach (array_keys(self::NUMERIC) as $k) $out[$k] = self::num($k);
        return $out;
    }

    public static function saveSettings(array $data): void
    {
        Setting::set('traffic_enabled', !empty($data['traffic_enabled']) ? '1' : '0', 'Trafik Uplink: aktif', 'boolean', 'traffic');
        Setting::set('traffic_alert_enabled', !empty($data['traffic_alert_enabled']) ? '1' : '0', 'Trafik Uplink: peringatan ambang', 'boolean', 'traffic');
        if (array_key_exists('traffic_wa_numbers', $data)) {
            Setting::set('traffic_wa_numbers', mb_substr(trim((string) $data['traffic_wa_numbers']), 0, 500), 'Trafik Uplink: nomor WA peringatan', 'text', 'traffic');
        }
        foreach (self::NUMERIC as $k => [$min, $max, $label]) {
            if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') {
                Setting::set($k, (string) max($min, min($max, (int) $data[$k])), 'Trafik Uplink: ' . $label, 'number', 'traffic');
            }
        }
    }

    public static function warnPercent(): int     { return self::num('traffic_warn_percent'); }
    public static function criticalPercent(): int { return max(self::warnPercent(), self::num('traffic_critical_percent')); }
    public static function alertEnabled(): bool   { return self::raw('traffic_alert_enabled') === '1'; }
    public static function alertMinutes(): int    { return self::num('traffic_alert_minutes'); }
    public static function rawDays(): int         { return self::num('traffic_raw_days'); }
    public static function hourlyDays(): int      { return self::num('traffic_hourly_days'); }
    public static function routerTimeout(): int   { return self::num('traffic_router_timeout'); }
    public static function runBudget(): int       { return self::num('traffic_run_budget'); }
    public static function waNumbersRaw(): string { return self::raw('traffic_wa_numbers'); }

    // ── CONTRACT T ──────────────────────────────────────────────────────────

    /**
     * Interface uplink AKTIF (router & pop dimuat), opsional per POP. Urut POP → label/nama interface.
     * @return Collection<int, UplinkInterface>
     */
    public static function interfaces(?int $popId = null): Collection
    {
        if (!self::ready()) return collect();
        return UplinkInterface::query()->with(['router', 'pop'])->where('is_active', true)
            ->when($popId, fn ($q) => $q->where('pop_id', $popId))
            ->orderBy('pop_id')->orderBy('label')->orderBy('interface_name')
            ->get();
    }

    /**
     * Deret waktu trafik.
     * resolution: 'auto' (raw bila rentang ≤ 48 jam, selain itu hourly) | 'raw' | 'hourly'.
     * Hourly = rata-rata per jam; jam yang belum di-rollup dihitung dari sampel mentah.
     * @return array<int, array{t:string, rx_bps:int, tx_bps:int}>
     */
    public static function series(int $interfaceId, Carbon $from, Carbon $to, string $resolution = 'auto'): array
    {
        if (!self::ready()) return [];
        if ($to->lessThan($from)) [$from, $to] = [$to, $from];
        if ($resolution === 'auto' || !in_array($resolution, ['raw', 'hourly'], true)) {
            $resolution = $from->diffInHours($to, true) <= self::RAW_MAX_HOURS ? 'raw' : 'hourly';
        }

        if ($resolution === 'raw') {
            return UplinkTrafficSample::query()->where('interface_id', $interfaceId)
                ->whereBetween('sampled_at', [$from, $to])->orderBy('sampled_at')
                ->limit(20000)->get(['sampled_at', 'rx_bps', 'tx_bps'])
                ->map(fn ($s) => ['t' => $s->sampled_at->toIso8601String(), 'rx_bps' => (int) $s->rx_bps, 'tx_bps' => (int) $s->tx_bps])
                ->all();
        }

        return array_map(fn ($h) => [
            't'      => $h['hour']->toIso8601String(),
            'rx_bps' => (int) $h['avg_rx_bps'],
            'tx_bps' => (int) $h['avg_tx_bps'],
        ], self::hourlyRows($interfaceId, $from->copy()->startOfHour(), $to));
    }

    /**
     * Ringkasan N hari terakhir untuk satu interface.
     *  peak_mbps  = beban tertinggi (max rx/tx) · p95_mbps = persentil-95 beban per jam (dari p95 tiap jam)
     *  avg_mbps   = rata-rata beban berbobot jumlah sampel
     *  trend      = regresi linier beban puncak harian (p95 per jam tertinggi tiap hari), Mbps/bulan (30 hari)
     *  days_to_full = hari sampai p95 menyentuh kapasitas menurut tren (null bila tren ≤ 0 / tanpa kapasitas)
     *  status     = critical/warn/ok menurut utilisasi p95 vs ambang; unknown bila tanpa kapasitas / tanpa data
     */
    public static function summary(int $interfaceId, int $days = 30): array
    {
        $days = max(1, min(400, $days));
        $iface = self::ready() ? UplinkInterface::query()->find($interfaceId) : null;
        $capacity = $iface && $iface->capacity_mbps ? (int) $iface->capacity_mbps : null;
        $out = [
            'capacity_mbps'        => $capacity,
            'peak_mbps'            => 0.0,
            'p95_mbps'             => 0.0,
            'avg_mbps'             => 0.0,
            'utilization_p95_pct'  => null,
            'trend_mbps_per_month' => 0.0,
            'days_to_full'         => null,
            'status'               => 'unknown',
        ];
        if (!$iface) return $out;

        $to = now();
        $rows = self::hourlyRows($interfaceId, $to->copy()->subDays($days)->startOfHour(), $to);
        if (!$rows) return $out;

        $peak = 0; $sumAvg = 0.0; $n = 0; $p95s = []; $daily = [];
        foreach ($rows as $r) {
            $peak = max($peak, (int) $r['max_rx_bps'], (int) $r['max_tx_bps']);
            $w = max(1, (int) $r['samples']);
            $sumAvg += max((int) $r['avg_rx_bps'], (int) $r['avg_tx_bps']) * $w;
            $n += $w;
            $p = max((int) $r['p95_rx_bps'], (int) $r['p95_tx_bps']);
            $p95s[] = $p;
            $d = $r['hour']->toDateString();
            $daily[$d] = max($daily[$d] ?? 0, $p);
        }
        $p95 = self::percentile($p95s, 95);
        $out['peak_mbps'] = round($peak / 1e6, 2);
        $out['p95_mbps'] = round($p95 / 1e6, 2);
        $out['avg_mbps'] = $n ? round($sumAvg / $n / 1e6, 2) : 0.0;

        // Tren: butuh ≥ 3 hari data.
        if (count($daily) >= 3) {
            ksort($daily);
            $base = Carbon::parse(array_key_first($daily));
            $xs = []; $ys = [];
            foreach ($daily as $d => $v) { $xs[] = (float) $base->diffInDays(Carbon::parse($d), true); $ys[] = $v / 1e6; }
            $slopePerDay = self::slope($xs, $ys);
            $out['trend_mbps_per_month'] = round($slopePerDay * 30, 2);
            if ($capacity) {
                if ($out['p95_mbps'] >= $capacity) {
                    $out['days_to_full'] = 0;
                } elseif ($slopePerDay > 0.0001) {
                    $out['days_to_full'] = (int) min(3650, ceil(($capacity - $out['p95_mbps']) / $slopePerDay));
                }
            }
        }

        if ($capacity) {
            $util = round($out['p95_mbps'] / $capacity * 100, 1);
            $out['utilization_p95_pct'] = $util;
            $out['status'] = $util >= self::criticalPercent() ? 'critical'
                : ($util >= $iface->effectiveWarnPercent() ? 'warn' : 'ok');
        }
        return $out;
    }

    // ── Agregasi bersama (summary/series/rollup) ────────────────────────────

    /**
     * Baris per jam [hour(Carbon), avg/max/p95 rx/tx, samples] untuk rentang: dari tabel hourly, ditambah jam
     * yang belum di-rollup (dihitung dari sampel mentah) — supaya data terbaru tetap tampil sebelum traffic:rollup.
     */
    public static function hourlyRows(int $interfaceId, Carbon $from, Carbon $to): array
    {
        $rows = [];
        foreach (UplinkTrafficHourly::query()->where('interface_id', $interfaceId)
            ->whereBetween('hour', [$from, $to])->orderBy('hour')->limit(20000)->get() as $h) {
            $rows[$h->hour->format('Y-m-d H')] = [
                'hour' => $h->hour->copy(), 'avg_rx_bps' => (int) $h->avg_rx_bps, 'avg_tx_bps' => (int) $h->avg_tx_bps,
                'max_rx_bps' => (int) $h->max_rx_bps, 'max_tx_bps' => (int) $h->max_tx_bps,
                'p95_rx_bps' => (int) $h->p95_rx_bps, 'p95_tx_bps' => (int) $h->p95_tx_bps, 'samples' => (int) $h->samples,
            ];
        }
        $lastRolled = $rows ? end($rows)['hour']->copy()->addHour() : $from->copy();
        $tailFrom = $lastRolled->greaterThan($from) ? $lastRolled : $from->copy();
        if ($tailFrom->lessThanOrEqualTo($to)) {
            $samples = UplinkTrafficSample::query()->where('interface_id', $interfaceId)
                ->whereBetween('sampled_at', [$tailFrom, $to])->orderBy('sampled_at')->limit(100000)
                ->get(['sampled_at', 'rx_bps', 'tx_bps']);
            foreach (self::aggregateByHour($samples) as $key => $agg) {
                if (!isset($rows[$key])) $rows[$key] = $agg;
            }
        }
        ksort($rows);
        return array_values($rows);
    }

    /**
     * Kelompokkan sampel mentah per jam → [ 'Y-m-d H' => [hour, avg_*, max_*, p95_*, samples] ].
     * @param iterable<UplinkTrafficSample|object> $samples (punya sampled_at, rx_bps, tx_bps)
     */
    public static function aggregateByHour(iterable $samples): array
    {
        $buckets = [];
        foreach ($samples as $s) {
            $at = $s->sampled_at instanceof Carbon ? $s->sampled_at : Carbon::parse($s->sampled_at);
            $key = $at->format('Y-m-d H');
            $buckets[$key]['hour'] ??= $at->copy()->startOfHour();
            $buckets[$key]['rx'][] = (int) $s->rx_bps;
            $buckets[$key]['tx'][] = (int) $s->tx_bps;
        }
        $out = [];
        foreach ($buckets as $key => $b) {
            $n = count($b['rx']);
            $out[$key] = [
                'hour'       => $b['hour'],
                'avg_rx_bps' => (int) round(array_sum($b['rx']) / $n),
                'avg_tx_bps' => (int) round(array_sum($b['tx']) / $n),
                'max_rx_bps' => max($b['rx']),
                'max_tx_bps' => max($b['tx']),
                'p95_rx_bps' => self::percentile($b['rx'], 95),
                'p95_tx_bps' => self::percentile($b['tx'], 95),
                'samples'    => $n,
            ];
        }
        ksort($out);
        return $out;
    }

    /** Persentil (nearest-rank). */
    public static function percentile(array $values, float $pct): int
    {
        $values = array_values(array_map('intval', $values));
        $n = count($values);
        if ($n === 0) return 0;
        sort($values);
        $rank = (int) ceil($pct / 100 * $n);
        return $values[max(0, min($n - 1, $rank - 1))];
    }

    /** Kemiringan regresi linier kuadrat terkecil. */
    public static function slope(array $xs, array $ys): float
    {
        $n = count($xs);
        if ($n < 2) return 0.0;
        $mx = array_sum($xs) / $n;
        $my = array_sum($ys) / $n;
        $num = 0.0; $den = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $num += ($xs[$i] - $mx) * ($ys[$i] - $my);
            $den += ($xs[$i] - $mx) ** 2;
        }
        return $den > 0 ? $num / $den : 0.0;
    }

    /** Format bps → teks ringkas (Kbps/Mbps/Gbps). */
    public static function formatBps(int|float $bps): string
    {
        $bps = (float) $bps;
        if ($bps >= 1e9) return number_format($bps / 1e9, 2, ',', '.') . ' Gbps';
        if ($bps >= 1e6) return number_format($bps / 1e6, 1, ',', '.') . ' Mbps';
        if ($bps >= 1e3) return number_format($bps / 1e3, 0, ',', '.') . ' Kbps';
        return number_format($bps, 0, ',', '.') . ' bps';
    }
}
