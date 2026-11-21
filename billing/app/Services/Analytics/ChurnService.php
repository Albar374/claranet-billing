<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Prediksi Churn (Analitik Bisnis) — skor risiko 0–100 per pelanggan aktif, BERBASIS ATURAN
 * (bukan ML) supaya setiap angka bisa dijelaskan ke CS/owner. Poin per faktor dijumlah lalu dibatasi 100:
 *
 *  - telat_bayar    : invoice bulanan 6 bulan terakhir (jatuh tempo) yang dibayar SETELAH due_date
 *                     → 7 poin per kali, maks 21 (tagihan yang masih terbuka dinilai di `tunggakan`).
 *  - tunggakan      : tagihan jatuh tempo sekarang (bukan yang sedang dipending) → 15; +5 bila terlama > 30 hari;
 *                     +5 bila ≥ 2 tagihan. Maks 25.
 *  - isolir         : sedang isolir → 10; + 5 per perkiraan kejadian isolir 6 bulan (tagihan yang dibayar melewati
 *                     toleransi auto_suspend_days — status isolir tidak punya riwayat sendiri), maks 10. Maks 20.
 *  - gangguan       : tiket type 'gangguan' 90 hari → 5 per tiket, maks 15.
 *  - survei         : respons survei 180 hari terburuk: CSAT ≤ 1 atau NPS ≤ 3 → 12; CSAT < ambang (csat_low_threshold)
 *                     atau NPS ≤ 6 (detraktor) → 8.
 *  - redaman        : customers.rx_last vs rx_initial: turun ≥ 5 dB atau rx ≤ −29 dBm → 10; turun ≥ 3 dB atau
 *                     rx ≤ −27 dBm → 6.
 *  - turun_paket    : pengajuan downgrade yang diterapkan 180 hari → 8.
 *  - pelanggan_baru : usia langganan < 3 bulan → 6; < 6 bulan → 3.
 *
 * Level: ≥ 60 tinggi, ≥ 30 sedang, selain itu rendah. Semua data diambil dengan query agregat GROUP BY
 * customer_id (satu query per sumber, tanpa N+1) lalu digabung di memori; hasil di-cache CACHE_TTL detik
 * per koneksi + cakupan.
 */
class ChurnService extends AnalyticsQuery
{
    public const HIGH = 60;
    public const MEDIUM = 30;

    public const LEVELS = ['tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];

    public const FACTORS = [
        'tunggakan'      => 'Tagihan jatuh tempo',
        'telat_bayar'    => 'Telat bayar',
        'isolir'         => 'Isolir',
        'gangguan'       => 'Tiket gangguan',
        'survei'         => 'Survei kepuasan rendah',
        'redaman'        => 'Redaman memburuk',
        'turun_paket'    => 'Turun paket',
        'pelanggan_baru' => 'Pelanggan baru',
    ];

    public const ADVICE = [
        'tunggakan'      => 'Hubungi pelanggan untuk penagihan; tawarkan penundaan jatuh tempo atau cicilan bila ada kendala.',
        'telat_bayar'    => 'Aktifkan pengingat tagihan lebih awal atau tawarkan Auto-bayar dari Saldo.',
        'isolir'         => 'Tanyakan kendala pembayaran dan pastikan layanan langsung dibuka setelah bayar.',
        'gangguan'       => 'Jadwalkan pengecekan teknis menyeluruh (ODP, kabel drop, modem) dan follow-up kepuasan.',
        'survei'         => 'Telepon pelanggan untuk menindaklanjuti keluhan pada survei.',
        'redaman'        => 'Buat tiket perbaikan redaman (konektor/kabel) sebelum pelanggan komplain.',
        'turun_paket'    => 'Tanyakan alasan turun paket; tawarkan promo atau paket yang lebih sesuai.',
        'pelanggan_baru' => 'Lakukan welcome call dan pastikan pengalaman bulan pertama baik.',
    ];

    public static function levelOf(int $score): string
    {
        return $score >= self::HIGH ? 'tinggi' : ($score >= self::MEDIUM ? 'sedang' : 'rendah');
    }

    /**
     * Ringkasan untuk alat owner MyAsistant (Agent D) — angka mentah.
     * Koneksi default = konteks perusahaan aktif (DB::getDefaultConnection()).
     */
    public static function summary(?string $connection = null, string $scope = 'isp', int $top = 5): array
    {
        $svc = new static($connection, $scope);
        $data = $svc->compute();
        $topRows = $svc->hydrate(array_slice($data['rows'], 0, max(0, $top)));
        $high = 0.0;
        foreach ($data['rows'] as $r) if ($r['level'] === 'tinggi') $high += $r['mrr'];

        return [
            'total_dinilai'       => $data['total'],
            'per_level'           => $data['counts'],
            'rata_rata_skor'      => $data['avg'],
            'pendapatan_berisiko' => round($high, 2),
            'teratas'             => array_map(fn ($r) => [
                'id'          => $r['id'],
                'customer_id' => $r['customer']['customer_id'] ?? null,
                'nama'        => $r['customer']['name'] ?? null,
                'skor'        => $r['score'],
                'level'       => $r['level'],
                'faktor'      => array_column($r['factors'], 'teks'),
                'saran'       => $r['advice'][0] ?? null,
                'mrr'         => $r['mrr'],
            ], $topRows),
            'dihitung_pada'       => $data['generated_at'],
        ];
    }

    /**
     * Hasil penilaian (cache). rows = pelanggan skor > 0 terurut skor menurun:
     * [id, score, level, mrr, f => [kode => [poin, data]]]. counts menghitung SEMUA pelanggan aktif (skor 0 = rendah).
     */
    public function compute(bool $fresh = false): array
    {
        $key = $this->cacheKey('churn');
        if ($fresh) Cache::forget($key);
        return Cache::remember($key, self::CACHE_TTL, fn () => $this->score());
    }

    public function forget(): void
    {
        Cache::forget($this->cacheKey('churn'));
    }

    /** Baris berisiko, opsional difilter level. */
    public function rows(?string $level = null): array
    {
        $rows = $this->compute()['rows'];
        if ($level !== null && isset(self::LEVELS[$level])) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['level'] === $level));
        }
        return $rows;
    }

    /**
     * Lengkapi baris dengan data pelanggan (1 query untuk semua id) + penjelasan faktor & saran.
     * Dipakai untuk halaman/ekspor/ringkasan — panggil hanya untuk baris yang ditampilkan.
     */
    public function hydrate(array $rows): array
    {
        if (!$rows) return [];
        $ids = array_column($rows, 'id');
        $db = $this->db();
        $q = $db->table('customers as c')
            ->leftJoin('packages as p', 'p.id', '=', 'c.package_id')
            ->whereIn('c.id', $ids)
            ->select(['c.id', 'c.customer_id', 'c.name', 'c.whatsapp', 'c.service_status', 'c.join_date', 'c.zone_id', 'p.name as package_name']);
        if ($this->hasTable('zones')) {
            $q->leftJoin('zones as z', 'z.id', '=', 'c.zone_id')->addSelect('z.name as zone_name');
        }
        $info = $q->get()->keyBy('id');

        return array_map(function ($r) use ($info) {
            $c = $info->get($r['id']);
            $ex = self::explain($r);
            return $r + [
                'customer' => $c ? [
                    'customer_id'    => (string) $c->customer_id,
                    'name'           => (string) $c->name,
                    'whatsapp'       => $c->whatsapp,
                    'service_status' => $c->service_status,
                    'package'        => $c->package_name,
                    'zone'           => $c->zone_name ?? null,
                ] : null,
                'factors' => $ex['factors'],
                'advice'  => $ex['advice'],
            ];
        }, $rows);
    }

    /** Faktor (kode, label, poin, teks Indonesia) terurut poin terbesar + saran tindakan (maks 3). */
    public static function explain(array $row): array
    {
        $factors = [];
        foreach ($row['f'] ?? [] as $code => [$pts, $d]) {
            $factors[] = ['kode' => $code, 'label' => self::FACTORS[$code] ?? $code, 'poin' => (int) $pts, 'teks' => self::factorText($code, $d)];
        }
        usort($factors, fn ($a, $b) => $b['poin'] <=> $a['poin']);
        $advice = array_slice(array_values(array_unique(array_map(fn ($f) => self::ADVICE[$f['kode']] ?? '', $factors))), 0, 3);
        return ['factors' => $factors, 'advice' => array_values(array_filter($advice))];
    }

    private static function factorText(string $code, array $d): string
    {
        $n = fn ($v) => number_format((float) $v, 1, ',', '.');
        return match ($code) {
            'tunggakan'      => "{$d['n']} tagihan lewat jatuh tempo, terlama {$d['hari']} hari",
            'telat_bayar'    => "Telat bayar {$d['n']}× dalam 6 bulan terakhir",
            'isolir'         => trim(($d['sekarang'] ? 'Sedang diisolir' : '') . ($d['n'] > 0 ? ($d['sekarang'] ? '; ' : '') . "±{$d['n']}× melewati batas isolir dalam 6 bulan" : '')),
            'gangguan'       => "{$d['n']} tiket gangguan dalam 90 hari terakhir",
            'survei'         => 'Survei rendah: ' . implode(', ', array_filter([
                                    $d['csat'] !== null ? "CSAT {$d['csat']}/5" : null,
                                    $d['nps'] !== null ? "NPS {$d['nps']}/10" : null,
                                ])),
            'redaman'        => 'Redaman ' . $n($d['rx']) . ' dBm' . ($d['awal'] !== null ? ' (awal ' . $n($d['awal']) . ' dBm, turun ' . $n($d['turun']) . ' dB)' : ''),
            'turun_paket'    => "Turun paket {$d['n']}× dalam 6 bulan terakhir",
            'pelanggan_baru' => "Baru berlangganan {$d['bulan']} bulan",
            default          => self::FACTORS[$code] ?? $code,
        };
    }

    // ── Penilaian ────────────────────────────────────────────────────────────

    private function score(): array
    {
        $today = now()->startOfDay();
        $since6 = $today->copy()->subMonths(6)->toDateString();
        $tolerance = max(0, (int) self::setting('auto_suspend_days', 3));
        $lowCsat = min(5, max(1, (int) self::setting('csat_low_threshold', 3)));

        $late = $this->lateInvoices($since6, $today->toDateString(), $tolerance);
        $overdue = $this->overdueInvoices($today->toDateString());
        $tickets = $this->troubleTickets($today->copy()->subDays(90)->toDateTimeString());
        $surveys = $this->surveys($today->copy()->subDays(180)->toDateTimeString());
        $downgrades = $this->downgrades($today->copy()->subDays(180)->toDateTimeString());

        $pricing = (new RevenueForecastService($this->conn, $this->scope, $this->zones))->pricing();
        $hasRx = $this->hasColumn('customers', 'rx_last') && $this->hasColumn('customers', 'rx_initial');
        $cols = array_merge(RevenueForecastService::valueColumns(), ['join_date', 'service_status'], $hasRx ? ['rx_initial', 'rx_last'] : []);
        $cols = array_values(array_filter(array_unique($cols), fn ($c) => $c === 'id' || $this->hasColumn('customers', $c)));
        $month = now()->startOfMonth();

        $rows = [];
        $counts = ['tinggi' => 0, 'sedang' => 0, 'rendah' => 0];
        $total = 0; $sum = 0;

        foreach ($this->customers(true)->select($cols)->lazyById(2000, 'id') as $c) {
            $id = (int) $c->id;
            $f = [];

            if (isset($overdue[$id])) {
                [$cnt, $oldest] = $overdue[$id];
                $f['tunggakan'] = [min(25, 15 + ($oldest > 30 ? 5 : 0) + ($cnt >= 2 ? 5 : 0)), ['n' => $cnt, 'hari' => $oldest]];
            }
            if (isset($late[$id]) && $late[$id][0] > 0) {
                $f['telat_bayar'] = [min(21, 7 * $late[$id][0]), ['n' => $late[$id][0]]];
            }
            $isolirNow = ($c->service_status ?? null) === 'isolir';
            $severe = $late[$id][1] ?? 0;
            if ($isolirNow || $severe > 0) {
                $f['isolir'] = [($isolirNow ? 10 : 0) + min(10, 5 * $severe), ['sekarang' => $isolirNow, 'n' => $severe]];
            }
            if (!empty($tickets[$id])) {
                $f['gangguan'] = [min(15, 5 * $tickets[$id]), ['n' => $tickets[$id]]];
            }
            if (isset($surveys[$id])) {
                [$csat, $nps] = $surveys[$id];
                $pts = 0;
                if (($csat !== null && $csat <= 1) || ($nps !== null && $nps <= 3)) $pts = 12;
                elseif (($csat !== null && $csat < $lowCsat) || ($nps !== null && $nps <= 6)) $pts = 8;
                if ($pts) $f['survei'] = [$pts, ['csat' => $csat, 'nps' => $nps]];
            }
            if ($hasRx && $c->rx_last !== null && (float) $c->rx_last < 0) {
                $rx = (float) $c->rx_last;
                $init = $c->rx_initial !== null && (float) $c->rx_initial < 0 ? (float) $c->rx_initial : null;
                $drop = $init !== null ? round($init - $rx, 2) : 0.0;
                $pts = ($drop >= 5 || $rx <= -29) ? 10 : (($drop >= 3 || $rx <= -27) ? 6 : 0);
                if ($pts) $f['redaman'] = [$pts, ['rx' => $rx, 'awal' => $init, 'turun' => $drop]];
            }
            if (!empty($downgrades[$id])) {
                $f['turun_paket'] = [8, ['n' => $downgrades[$id]]];
            }
            if (!empty($c->join_date)) {
                $age = (int) Carbon::parse($c->join_date)->startOfDay()->diffInMonths($today, false);
                if ($age >= 0 && $age < 6) $f['pelanggan_baru'] = [$age < 3 ? 6 : 3, ['bulan' => $age]];
            }

            $score = min(100, array_sum(array_map(fn ($x) => $x[0], $f)));
            $level = self::levelOf($score);
            $counts[$level]++;
            $total++;
            $sum += $score;
            if ($score > 0) {
                $rows[] = [
                    'id'    => $id,
                    'score' => $score,
                    'level' => $level,
                    'mrr'   => round(RevenueForecastService::valueOf($c, $pricing, $month)['value'], 2),
                    'f'     => $f,
                ];
            }
        }

        usort($rows, fn ($a, $b) => [$b['score'], $b['mrr']] <=> [$a['score'], $a['mrr']]);

        return [
            'generated_at' => now()->toIso8601String(),
            'scope'        => $this->scope,
            'total'        => $total,
            'counts'       => $counts,
            'avg'          => $total > 0 ? round($sum / $total, 1) : 0.0,
            'rows'         => $rows,
        ];
    }

    // ── Sumber data agregat (1 query per sumber, dibatasi pelanggan aktif dalam cakupan) ─────────

    /** customer_id => [jumlah telat, jumlah melewati toleransi isolir] (invoice bulanan, jatuh tempo ≥ $since). */
    private function lateInvoices(string $since, string $today, int $tolerance): array
    {
        // Hanya invoice yang SUDAH dibayar (riwayat). Tagihan yang masih terbuka dinilai di faktor
        // tunggakan / isolir saat ini supaya satu tagihan tidak dihitung dua kali.
        $late = $this->daysDiffExpr('paid_at', 'due_date');

        $rows = $this->db()->table('invoices')
            ->where('is_manual', false)
            ->whereIn('status', ['paid', 'verified'])
            ->whereNotNull('paid_at')
            ->whereNotNull('due_date')
            ->where('due_date', '>=', $since)
            ->where('due_date', '<', $today)
            ->whereIn('customer_id', $this->customerIds(true))
            ->selectRaw(
                "customer_id,
                 SUM(CASE WHEN {$late} > 0 THEN 1 ELSE 0 END) AS telat,
                 SUM(CASE WHEN {$late} > ? THEN 1 ELSE 0 END) AS berat",
                [$tolerance]
            )
            ->groupBy('customer_id')
            ->get();

        $out = [];
        foreach ($rows as $r) $out[(int) $r->customer_id] = [(int) $r->telat, (int) $r->berat];
        return $out;
    }

    /** customer_id => [jumlah tagihan jatuh tempo, umur terlama (hari)] — tidak termasuk yang sedang dipending. */
    private function overdueInvoices(string $today): array
    {
        $q = $this->db()->table('invoices')
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->whereNotNull('due_date')
            ->where('due_date', '<', $today)
            ->whereRaw('total_amount > paid_amount')
            ->whereIn('customer_id', $this->customerIds(true));
        if ($this->hasColumn('invoices', 'pending_due_date')) {
            $q->where(fn ($w) => $w->whereNull('pending_due_date')->orWhere('pending_due_date', '<', $today));
        }
        $rows = $q->selectRaw('customer_id, COUNT(*) AS n, MIN(due_date) AS oldest')->groupBy('customer_id')->get();

        $now = Carbon::parse($today);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->customer_id] = [(int) $r->n, (int) Carbon::parse($r->oldest)->startOfDay()->diffInDays($now)];
        }
        return $out;
    }

    /** customer_id => jumlah tiket gangguan sejak $since. */
    private function troubleTickets(string $since): array
    {
        if (!$this->hasTable('tickets')) return [];
        $q = $this->db()->table('tickets')->where('created_at', '>=', $since)->whereIn('customer_id', $this->customerIds(true));
        if ($this->hasColumn('tickets', 'type')) $q->where('type', 'gangguan');
        return $q->selectRaw('customer_id, COUNT(*) AS n')->groupBy('customer_id')
            ->pluck('n', 'customer_id')->map(fn ($v) => (int) $v)->all();
    }

    /** customer_id => [CSAT terendah|null, NPS terendah|null] respons sejak $since. */
    private function surveys(string $since): array
    {
        if (!$this->hasTable('customer_surveys')) return [];
        $rows = $this->db()->table('customer_surveys')
            ->whereNotNull('responded_at')->where('responded_at', '>=', $since)
            ->whereNotNull('customer_id')
            ->whereIn('customer_id', $this->customerIds(true))
            ->selectRaw("customer_id, MIN(CASE WHEN kind = 'csat' THEN rating END) AS csat, MIN(CASE WHEN kind = 'nps' THEN nps_score END) AS nps")
            ->groupBy('customer_id')->get();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->customer_id] = [$r->csat !== null ? (int) $r->csat : null, $r->nps !== null ? (int) $r->nps : null];
        }
        return $out;
    }

    /** customer_id => jumlah downgrade yang diterapkan sejak $since. */
    private function downgrades(string $since): array
    {
        if (!$this->hasTable('package_change_requests')) return [];
        return $this->db()->table('package_change_requests')
            ->where('direction', 'downgrade')->where('status', 'applied')
            ->whereRaw('COALESCE(processed_at, updated_at) >= ?', [$since])
            ->whereIn('customer_id', $this->customerIds(true))
            ->selectRaw('customer_id, COUNT(*) AS n')->groupBy('customer_id')
            ->pluck('n', 'customer_id')->map(fn ($v) => (int) $v)->all();
    }
}
