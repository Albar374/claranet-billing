<?php

namespace App\Support\Features\Quality;

use App\Models\Customer;
use App\Models\Incident;
use App\Models\QualityAlert;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Services\RadiusService;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\NetworkStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * KUALITAS KONEKSI (Quality of Experience) per pelanggan.
 *
 * Sumber: accounting sesi PPPoE (QualityDataSource, default RADIUS radacct). Pelanggan non-RADIUS /
 * RADIUS mati → status diambil dari cache Status Live (NetworkStatus) bila ada, skor "Belum ada data".
 * Tidak pernah melempar ke UI: kegagalan apa pun → hasil "Belum ada data".
 *
 * Saklar (Setting grup "quality"):
 *   quality_enabled             '1'  master fitur (panel, API, scan)
 *   quality_flap_threshold      5    minimal putus dalam jendela → peringatan "flapping"
 *   quality_flap_window_hours   6    jendela deteksi (jam)
 *   quality_auto_ticket         '0'  '1' = buat tiket gangguan otomatis (sumber "Deteksi otomatis")
 *   quality_notify_customer     '0'  '1' = kirim notifikasi aplikasi ke pelanggan (tipe quality_alert)
 *   quality_long_offline_hours  0    >0 = peringatan "offline lama" bila offline ≥ N jam (0 = mati)
 *
 * Skor 0-100 (lihat RULES): mulai 100 lalu dikurangi penalti putus 7 hari, putus 24 jam,
 * uptime 7 hari < 95%, dan sedang offline. Hasil per pelanggan di-cache CACHE_TTL detik.
 */
final class ConnectionQuality
{
    public const CACHE_TTL = 300;

    public const DEFAULTS = [
        'quality_enabled'            => '1',
        'quality_flap_threshold'     => '5',
        'quality_flap_window_hours'  => '6',
        'quality_auto_ticket'        => '0',
        'quality_notify_customer'    => '0',
        'quality_long_offline_hours' => '0',
    ];

    public const LABELS = [
        'Sangat baik' => 'green',
        'Baik'        => 'blue',
        'Cukup'       => 'amber',
        'Buruk'       => 'red',
        'Belum ada data' => 'gray',
    ];

    public const NO_DATA = 'Belum ada data';

    /** Aturan skor yang ditampilkan ke staf (transparan). */
    public const RULES = [
        'Mulai dari 100 poin.',
        'Putus lebih dari 2× dalam 7 hari: −4 poin per putus berikutnya (maks. −40).',
        'Putus lebih dari 1× dalam 24 jam: −5 poin per putus berikutnya (maks. −25).',
        'Uptime 7 hari di bawah 95%: −0,4 poin per 1% kekurangan (maks. −30).',
        'Sedang offline: −10 poin.',
        'Label: ≥ 85 Sangat baik · ≥ 70 Baik · ≥ 50 Cukup · < 50 Buruk.',
    ];

    public const OPEN_TICKET_STATUSES = ['open', 'in_progress'];

    private static array $tableCache = [];

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) Setting::get('quality_enabled', self::DEFAULTS['quality_enabled']) === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{quality_enabled:bool, quality_flap_threshold:int, quality_flap_window_hours:int, quality_auto_ticket:bool, quality_notify_customer:bool, quality_long_offline_hours:int} */
    public static function settings(): array
    {
        $get = function (string $k) {
            try { return Setting::get($k, self::DEFAULTS[$k]); } catch (\Throwable) { return self::DEFAULTS[$k]; }
        };
        return [
            'quality_enabled'            => (string) $get('quality_enabled') === '1',
            'quality_flap_threshold'     => max(2, min(100, (int) $get('quality_flap_threshold'))),
            'quality_flap_window_hours'  => max(1, min(72, (int) $get('quality_flap_window_hours'))),
            'quality_auto_ticket'        => (string) $get('quality_auto_ticket') === '1',
            'quality_notify_customer'    => (string) $get('quality_notify_customer') === '1',
            'quality_long_offline_hours' => max(0, min(720, (int) $get('quality_long_offline_hours'))),
        ];
    }

    public static function saveSettings(array $data): void
    {
        $labels = [
            'quality_enabled'            => 'Kualitas Koneksi: aktif',
            'quality_flap_threshold'     => 'Kualitas Koneksi: minimal putus (flapping)',
            'quality_flap_window_hours'  => 'Kualitas Koneksi: jendela deteksi (jam)',
            'quality_auto_ticket'        => 'Kualitas Koneksi: tiket otomatis',
            'quality_notify_customer'    => 'Kualitas Koneksi: notifikasi pelanggan',
            'quality_long_offline_hours' => 'Kualitas Koneksi: offline lama (jam, 0 = mati)',
        ];
        foreach (['quality_enabled', 'quality_auto_ticket', 'quality_notify_customer'] as $k) {
            Setting::set($k, !empty($data[$k]) ? '1' : '0', $labels[$k], 'boolean', 'quality');
        }
        foreach (['quality_flap_threshold', 'quality_flap_window_hours', 'quality_long_offline_hours'] as $k) {
            if (array_key_exists($k, $data)) Setting::set($k, (string) (int) $data[$k], $labels[$k], 'number', 'quality');
        }
    }

    /** Tabel quality_alerts ada di koneksi (default: koneksi aktif)? */
    public static function ready(?string $conn = null): bool
    {
        return self::hasTable($conn ?? DB::getDefaultConnection(), 'quality_alerts');
    }

    private static function hasTable(string $conn, string $table): bool
    {
        $k = $conn . '.' . $table;
        if (!array_key_exists($k, self::$tableCache)) {
            try {
                self::$tableCache[$k] = Schema::connection($conn)->hasTable($table);
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$tableCache[$k];
    }

    /** Untuk tes / setelah migrasi di proses yang sama. */
    public static function flushCache(): void
    {
        self::$tableCache = [];
        self::$defaultSource = null;
    }

    public static function source(): QualityDataSource
    {
        if (app()->bound(QualityDataSource::class)) return app(QualityDataSource::class);
        // Satu instance per proses: RadiusService::boot() mem-purge koneksi radius tiap instance baru.
        return self::$defaultSource ??= app(RadiusQualitySource::class);
    }

    private static ?RadiusQualitySource $defaultSource = null;

    // ── Kualitas per pelanggan ──────────────────────────────────────────────

    public static function cacheKey(int $customerId, string $conn): string
    {
        return "quality.v1.{$conn}.{$customerId}";
    }

    public static function forget(Customer $c): void
    {
        try { Cache::forget(self::cacheKey((int) $c->id, $c->getConnectionName() ?: DB::getDefaultConnection())); } catch (\Throwable) {}
    }

    /**
     * Kualitas koneksi satu pelanggan. Fitur mati → ['enabled' => false]. Tidak pernah melempar.
     *
     * @return array{enabled:bool, available?:bool, source?:string, status?:string, online_since?:?string,
     *   score?:?int, label?:string, color?:string, disconnects_1d?:int, disconnects_7d?:int, sessions_1d?:int,
     *   sessions_7d?:int, uptime_pct_7d?:?float, usage_7d?:array, usage_30d?:array, usage_total_7d?:array,
     *   usage_total_30d?:array, last_disconnect?:?array, causes_7d?:array, penalties?:array, tips?:array,
     *   reason?:?string, open_incident?:?array, open_ticket?:?array, generated_at?:string}
     */
    public static function forCustomer(Customer $c, bool $fresh = false): array
    {
        if (!self::enabled()) return ['enabled' => false];
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        $key  = self::cacheKey((int) $c->id, $conn);

        if (!$fresh) {
            try {
                $hit = Cache::get($key);
                if (is_array($hit)) return $hit;
            } catch (\Throwable) {}
        }

        try {
            $data = self::build($c, $conn);
        } catch (\Throwable $e) {
            Log::warning('[Quality] gagal hitung cust=' . $c->id . ': ' . $e->getMessage());
            $data = self::blank();
        }
        try { Cache::put($key, $data, self::CACHE_TTL); } catch (\Throwable) {}
        return $data;
    }

    public static function forCustomerId(int $customerId, ?string $conn = null, bool $fresh = false): ?array
    {
        try {
            $c = Customer::on($conn ?: DB::getDefaultConnection())->find($customerId);
        } catch (\Throwable) {
            return null;
        }
        return $c ? self::forCustomer($c, $fresh) : null;
    }

    /** Ringkas untuk chip (CS Online). Null bila fitur mati / pelanggan tak ada. */
    public static function chip(int $customerId, ?string $conn = null): ?array
    {
        if ($customerId <= 0 || !self::enabled()) return null;
        $q = self::forCustomerId($customerId, $conn);
        if (!$q || empty($q['enabled'])) return null;
        return [
            'status'         => $q['status'],
            'score'          => $q['score'],
            'label'          => $q['label'],
            'color'          => $q['color'],
            'disconnects_7d' => $q['disconnects_7d'],
            'uptime_pct_7d'  => $q['uptime_pct_7d'],
            'open_incident'  => $q['open_incident'],
        ];
    }

    /** Respons API C1 (GET /api/pelanggan/kualitas). */
    public static function apiPayload(Customer $c): array
    {
        $q = self::forCustomer($c);
        if (empty($q['enabled'])) return ['success' => true, 'enabled' => false];
        return [
            'success'        => true,
            'enabled'        => true,
            'status'         => $q['status'],
            'online_since'   => $q['online_since'],
            'score'          => $q['score'],
            'label'          => $q['label'],
            'disconnects_7d' => (int) $q['disconnects_7d'],
            'uptime_pct_7d'  => $q['uptime_pct_7d'],
            'usage_7d'       => array_map(fn ($d) => [
                'date'           => $d['date'],
                'download_bytes' => (int) $d['download_bytes'],
                'upload_bytes'   => (int) $d['upload_bytes'],
            ], $q['usage_7d']),
            'tips'           => array_values($q['tips']),
            'open_incident'  => $q['open_incident'],
        ];
    }

    /** Hasil kosong "Belum ada data" (fitur aktif). */
    public static function blank(?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : now();
        return [
            'enabled'         => true,
            'available'       => false,
            'source'          => 'none',
            'status'          => 'unknown',
            'online_since'    => null,
            'score'           => null,
            'label'           => self::NO_DATA,
            'color'           => 'gray',
            'disconnects_1d'  => 0,
            'disconnects_7d'  => 0,
            'sessions_1d'     => 0,
            'sessions_7d'     => 0,
            'uptime_pct_7d'   => null,
            'usage_7d'        => self::emptyDays($now, 7),
            'usage_30d'       => self::emptyDays($now, 30),
            'usage_total_7d'  => ['download_bytes' => 0, 'upload_bytes' => 0],
            'usage_total_30d' => ['download_bytes' => 0, 'upload_bytes' => 0],
            'last_disconnect' => null,
            'causes_7d'       => [],
            'penalties'       => [],
            'tips'            => ['Data kualitas koneksi belum tersedia untuk layanan ini.'],
            'reason'          => null,
            'open_incident'   => null,
            'open_ticket'     => null,
            'generated_at'    => $now->toIso8601String(),
        ];
    }

    private static function build(Customer $c, string $conn): array
    {
        $out = self::blank();
        $out['open_incident'] = self::openIncident((int) $c->id, $conn);
        $out['open_ticket']   = self::openTicket((int) $c->id, $conn);

        $user     = trim((string) $c->pppoe_username);
        $isStatic = $c->connection_type === 'static' || ($user === '' && !empty($c->ip_address));
        if ($isStatic || $user === '') {
            $out['reason'] = 'Bukan pelanggan PPPoE — riwayat sesi tidak tersedia.';
            return self::withLiveStatus($out, (int) $c->id, $conn);
        }

        $src = self::source();
        if (!$src->available()) {
            $out['reason'] = 'Server RADIUS belum aktif / tidak terjangkau.';
            return self::withLiveStatus($out, (int) $c->id, $conn);
        }
        if ($src instanceof RadiusQualitySource) {
            try { $applies = app(RadiusService::class)->appliesTo($c); } catch (\Throwable) { $applies = false; }
            if (!$applies) {
                $out['reason'] = 'Pelanggan tidak memakai RADIUS (MikroTik non-RADIUS).';
                return self::withLiveStatus($out, (int) $c->id, $conn);
            }
        }

        $now  = now();
        $rows = $src->sessions($user, $now->copy()->subDays(30)->startOfDay());
        if ($rows === null) {
            $out['reason'] = 'Server RADIUS tidak terjangkau.';
            return self::withLiveStatus($out, (int) $c->id, $conn);
        }
        return self::analyze($rows, $now, $out);
    }

    /** Status dari cache Status Live Peta Jaringan (tanpa memicu koneksi MikroTik). */
    private static function withLiveStatus(array $out, int $customerId, string $conn): array
    {
        try {
            $snap = Cache::get(NetworkStatus::cacheKey($conn));
            if (is_array($snap) && !empty($snap['enabled'])) {
                $list = (array) ($snap['customers'] ?? []);
                $row  = $list[(string) $customerId] ?? ($list[$customerId] ?? null);
                $row  = is_object($row) ? (array) $row : $row;
                if (is_array($row) && isset($row['online']) && $row['online'] !== null) {
                    $out['status'] = $row['online'] ? 'online' : 'offline';
                    $out['source'] = 'network_status';
                }
            }
        } catch (\Throwable) {}
        if ($out['status'] === 'offline') {
            $out['tips'] = array_merge(self::offlineTips(), $out['tips']);
        }
        return $out;
    }

    /**
     * Analisis baris sesi (kontrak QualityDataSource) → metrik, skor & tips. Murni (tanpa I/O).
     * @param array<int, array<string,mixed>|object> $rows
     */
    public static function analyze(array $rows, ?CarbonInterface $now = null, array $base = []): array
    {
        $now  = $now ? Carbon::instance($now) : now();
        $out  = $base + self::blank($now);
        $out['source'] = 'radius';
        $staleCut = $now->copy()->subMinutes(RadiusService::SESSION_STALE_MINUTES);

        $sessions = [];
        foreach ($rows as $r) {
            $r = (array) $r;
            $start = self::ts($r['acctstarttime'] ?? null);
            if (!$start || $start->gt($now)) continue;
            $stop = self::ts($r['acctstoptime'] ?? null);
            $upd  = self::ts($r['acctupdatetime'] ?? null);
            if ($stop) {
                $end = $stop; $open = false;
                $cause = trim((string) ($r['acctterminatecause'] ?? '')) ?: 'Tidak diketahui';
            } else {
                $last = ($upd && $upd->gt($start)) ? $upd : $start;
                $open = (array_key_exists('is_fresh', $r) && $r['is_fresh'] !== null)
                    ? (bool) (int) $r['is_fresh']
                    : $last->gte($staleCut);
                $end   = $open ? $now->copy() : $last;
                $cause = 'Sesi hilang (tanpa Accounting-Stop)';
            }
            if ($end->gt($now)) $end = $now->copy();
            if ($end->lt($start)) $end = $start->copy();
            $sessions[] = [
                'start' => $start, 'end' => $end, 'open' => $open, 'cause' => $cause,
                'down'  => self::octets($r, 'output'), // NAS → pelanggan
                'up'    => self::octets($r, 'input'),  // pelanggan → NAS
            ];
        }

        if (!$sessions) {
            $out['status'] = 'offline';
            $out['reason'] = 'Belum ada sesi tercatat dalam 30 hari terakhir.';
            $out['tips']   = array_merge(self::offlineTips(), ['Belum ada riwayat sesi dalam 30 hari terakhir.']);
            return $out;
        }

        usort($sessions, fn ($a, $b) => $b['start']->getTimestamp() <=> $a['start']->getTimestamp());

        $d1Cut = $now->copy()->subDay();
        $d7Cut = $now->copy()->subDays(7);

        $openS = null; $lastStop = null;
        $d1 = $d7 = $s1 = $s7 = 0;
        $causes = [];
        foreach ($sessions as $s) {
            if ($s['open'] && !$openS) $openS = $s;
            if ($s['end']->gte($d1Cut)) $s1++;
            if ($s['end']->gte($d7Cut)) $s7++;
            if (!$s['open']) {
                if ($s['end']->gte($d1Cut)) $d1++;
                if ($s['end']->gte($d7Cut)) {
                    $d7++;
                    $causes[$s['cause']] = ($causes[$s['cause']] ?? 0) + 1;
                }
                if (!$lastStop || $s['end']->gt($lastStop['end'])) $lastStop = $s;
            }
        }
        arsort($causes);

        $out['available']      = true;
        $out['status']         = $openS ? 'online' : 'offline';
        $out['online_since']   = $openS ? $openS['start']->toIso8601String() : null;
        $out['disconnects_1d'] = $d1;
        $out['disconnects_7d'] = $d7;
        $out['sessions_1d']    = $s1;
        $out['sessions_7d']    = $s7;
        $out['causes_7d']      = $causes;
        $out['last_disconnect'] = $lastStop ? ['at' => $lastStop['end']->toIso8601String(), 'cause' => $lastStop['cause']] : null;
        $out['reason']         = null;

        // ── Uptime 7 hari (gabungan interval sesi, sejak sesi pertama bila < 7 hari) ──
        $earliest = min(array_map(fn ($s) => $s['start']->getTimestamp(), $sessions));
        $wStart = max($d7Cut->getTimestamp(), $earliest);
        $span = $now->getTimestamp() - $wStart;
        $uptime = null;
        if ($span >= 3600) {
            $iv = [];
            foreach ($sessions as $s) {
                $a = max($wStart, $s['start']->getTimestamp());
                $b = min($now->getTimestamp(), $s['end']->getTimestamp());
                if ($b > $a) $iv[] = [$a, $b];
            }
            usort($iv, fn ($x, $y) => $x[0] <=> $y[0]);
            $covered = 0; $curA = null; $curB = null;
            foreach ($iv as [$a, $b]) {
                if ($curB === null || $a > $curB) {
                    if ($curB !== null) $covered += $curB - $curA;
                    $curA = $a; $curB = $b;
                } elseif ($b > $curB) {
                    $curB = $b;
                }
            }
            if ($curB !== null) $covered += $curB - $curA;
            $uptime = round(min(100, $covered / $span * 100), 1);
        }
        $out['uptime_pct_7d'] = $uptime;

        // ── Pemakaian harian 30 hari (octets sesi dibagi proporsional per hari) ──
        $days = [];
        foreach (self::emptyDays($now, 30) as $d) $days[$d['date']] = [0, 0];
        $winStart = $now->copy()->subDays(29)->startOfDay();
        foreach ($sessions as $s) {
            if ($s['down'] <= 0 && $s['up'] <= 0) continue;
            $dur = $s['end']->getTimestamp() - $s['start']->getTimestamp();
            if ($dur <= 0) {
                $k = $s['start']->toDateString();
                if (isset($days[$k])) { $days[$k][0] += $s['down']; $days[$k][1] += $s['up']; }
                continue;
            }
            $cursor = $s['start']->copy();
            if ($cursor->lt($winStart)) $cursor = $winStart->copy();
            $guard = 0;
            while ($cursor->lt($s['end']) && $guard++ < 40) {
                $dayEnd = $cursor->copy()->startOfDay()->addDay();
                $segEnd = $dayEnd->lt($s['end']) ? $dayEnd : $s['end'];
                $frac = ($segEnd->getTimestamp() - $cursor->getTimestamp()) / $dur;
                $k = $cursor->toDateString();
                if (isset($days[$k])) {
                    $days[$k][0] += (int) round($s['down'] * $frac);
                    $days[$k][1] += (int) round($s['up'] * $frac);
                }
                $cursor = $segEnd->copy();
            }
        }
        $list = [];
        foreach ($days as $date => [$dn, $upb]) {
            $list[] = ['date' => $date, 'download_bytes' => (int) $dn, 'upload_bytes' => (int) $upb];
        }
        $out['usage_30d'] = $list;
        $out['usage_7d']  = array_slice($list, -7);
        $sum = fn (array $l, string $k) => (int) array_sum(array_column($l, $k));
        $out['usage_total_7d']  = ['download_bytes' => $sum($out['usage_7d'], 'download_bytes'), 'upload_bytes' => $sum($out['usage_7d'], 'upload_bytes')];
        $out['usage_total_30d'] = ['download_bytes' => $sum($list, 'download_bytes'), 'upload_bytes' => $sum($list, 'upload_bytes')];

        // ── Skor ──
        $sc = self::score($d1, $d7, $uptime, (bool) $openS);
        $out['score']     = $sc['score'];
        $out['label']     = $sc['label'];
        $out['color']     = self::LABELS[$sc['label']] ?? 'gray';
        $out['penalties'] = $sc['penalties'];
        $out['tips']      = self::tips($out);
        return $out;
    }

    /**
     * Skor transparan (lihat RULES).
     * @return array{score:int, label:string, penalties: array<int, array{label:string, points:int}>}
     */
    public static function score(int $d1, int $d7, ?float $uptime, bool $online): array
    {
        $pen = [];
        $p = min(40, max(0, $d7 - 2) * 4);
        if ($p > 0) $pen[] = ['label' => "Terputus {$d7}× dalam 7 hari", 'points' => $p];
        $p = min(25, max(0, $d1 - 1) * 5);
        if ($p > 0) $pen[] = ['label' => "Terputus {$d1}× dalam 24 jam", 'points' => $p];
        if ($uptime !== null) {
            $p = (int) min(30, round(max(0, 95 - $uptime) * 0.4));
            if ($p > 0) $pen[] = ['label' => 'Uptime 7 hari ' . rtrim(rtrim(number_format($uptime, 1, ',', ''), '0'), ',') . '%', 'points' => $p];
        }
        if (!$online) $pen[] = ['label' => 'Sedang offline', 'points' => 10];

        $score = max(0, 100 - (int) array_sum(array_column($pen, 'points')));
        return ['score' => $score, 'label' => self::labelFor($score), 'penalties' => $pen];
    }

    public static function labelFor(?int $score): string
    {
        if ($score === null) return self::NO_DATA;
        return match (true) {
            $score >= 85 => 'Sangat baik',
            $score >= 70 => 'Baik',
            $score >= 50 => 'Cukup',
            default      => 'Buruk',
        };
    }

    private static function offlineTips(): array
    {
        return [
            'Modem sedang tidak terhubung. Pastikan modem menyala dan periksa lampu PON/LOS — bila LOS menyala merah, segera hubungi kami.',
        ];
    }

    /** Tips berbahasa Indonesia berdasarkan metrik. */
    public static function tips(array $q): array
    {
        $t = [];
        if (($q['status'] ?? '') === 'offline') $t = array_merge($t, self::offlineTips());
        if (!empty($q['open_incident'])) {
            $t[] = 'Sedang ada gangguan jaringan di area Anda: ' . ($q['open_incident']['title'] ?? '') . '. Tim kami sedang menangani.';
        }
        $d7 = (int) ($q['disconnects_7d'] ?? 0);
        $d1 = (int) ($q['disconnects_1d'] ?? 0);
        if ($d1 >= 3 || $d7 >= 6) {
            $t[] = 'Koneksi sering terputus. Pastikan adaptor modem terpasang kuat dan tidak berbagi stopkontak dengan perangkat berdaya besar.';
            $t[] = 'Periksa kabel fiber (kabel kuning/putih) ke modem tidak tertekuk tajam atau terjepit pintu/jendela.';
        }
        $up = $q['uptime_pct_7d'] ?? null;
        if ($up !== null && $up < 80) {
            $t[] = 'Biarkan modem tetap menyala agar koneksi dan pembaruan perangkat berjalan baik.';
        }
        if (!$t) {
            $t[] = 'Koneksi Anda stabil. Untuk Wi-Fi terbaik, letakkan modem di tempat terbuka, di tengah rumah, dan jauh dari microwave.';
        }
        $t[] = 'Bila internet lambat, coba matikan modem 10 detik lalu nyalakan kembali sebelum menghubungi CS.';
        return array_values(array_unique($t));
    }

    // ── Helper ──────────────────────────────────────────────────────────────

    private static function ts($v): ?Carbon
    {
        if ($v === null || $v === '' || str_starts_with((string) $v, '0000-00-00')) return null;
        try {
            return $v instanceof \DateTimeInterface ? Carbon::instance($v) : Carbon::parse((string) $v);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Octets + gigawords (2^32) bila kolomnya ada. */
    private static function octets(array $r, string $dir): int
    {
        $oct = (int) ($r["acct{$dir}octets"] ?? 0);
        $gw  = (int) ($r["acct{$dir}gigawords"] ?? 0);
        return max(0, $oct + $gw * 4294967296);
    }

    private static function emptyDays(CarbonInterface $now, int $n): array
    {
        $out = [];
        $d = Carbon::instance($now)->copy()->startOfDay()->subDays($n - 1);
        for ($i = 0; $i < $n; $i++) {
            $out[] = ['date' => $d->toDateString(), 'download_bytes' => 0, 'upload_bytes' => 0];
            $d->addDay();
        }
        return $out;
    }

    public static function openIncident(int $customerId, string $conn): ?array
    {
        try {
            if (!self::hasTable($conn, 'incidents') || !self::hasTable($conn, 'incident_customers')) return null;
            $i = Incident::on($conn)->active()
                ->where(fn ($w) => $w->where('is_global', true)
                    ->orWhereIn('id', DB::connection($conn)->table('incident_customers')->where('customer_id', $customerId)->select('incident_id')))
                ->orderByDesc('started_at')->orderByDesc('id')
                ->first(['id', 'title']);
            return $i ? ['id' => (int) $i->id, 'title' => (string) $i->title] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function openTicket(int $customerId, string $conn): ?array
    {
        try {
            $t = Ticket::on($conn)->where('customer_id', $customerId)->where('type', 'gangguan')
                ->whereIn('status', self::OPEN_TICKET_STATUSES)->latest('id')
                ->first(['id', 'ticket_number', 'title']);
            return $t ? ['id' => (int) $t->id, 'number' => (string) $t->ticket_number, 'title' => (string) $t->title] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function formatBytes(int|float $bytes): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0; $b = (float) $bytes;
        while ($b >= 1024 && $i < count($u) - 1) { $b /= 1024; $i++; }
        return number_format($b, $i >= 3 ? 2 : ($i === 0 ? 0 : 1), ',', '.') . ' ' . $u[$i];
    }

    // ── Deteksi flapping / offline lama (quality:scan) ──────────────────────

    /**
     * Pindai koneksi DB AKTIF (default). Dipanggil per perusahaan oleh command quality:scan.
     * @return array{flapping:int, long_offline:int, duplicate:int, in_ticket:int, in_incident:int, tickets:int, unavailable:bool}
     */
    public static function scan(?callable $log = null): array
    {
        $res = ['flapping' => 0, 'long_offline' => 0, 'duplicate' => 0, 'in_ticket' => 0, 'in_incident' => 0, 'tickets' => 0, 'unavailable' => false];
        $log ??= fn ($m) => null;
        if (!self::enabled() || !self::ready()) return $res;

        $src = self::source();
        if (!$src->available()) { $res['unavailable'] = true; return $res; }

        $cfg  = self::settings();
        $conn = DB::getDefaultConnection();

        // 1) Flapping: ≥ threshold sesi berakhir dalam jendela.
        $window = $cfg['quality_flap_window_hours'];
        $counts = $src->stopCounts(now()->subHours($window), $cfg['quality_flap_threshold'], 1000);
        if ($counts === null) { $res['unavailable'] = true; return $res; }
        foreach (self::customersByUsername(array_keys($counts), $conn) as $lower => $c) {
            $info = self::lowerGet($counts, $lower);
            if (!$info || $info['count'] < $cfg['quality_flap_threshold']) continue;
            $out = self::raise($c, 'flapping', [
                'disconnects'  => (int) $info['count'],
                'window_hours' => $window,
                'threshold'    => $cfg['quality_flap_threshold'],
                'username'     => (string) $c->pppoe_username,
                'last_stop'    => $info['last_stop'],
            ], $window, $cfg, $res);
            $res[$out] = ($res[$out] ?? 0) + 1;
            if ($out === 'flapping') $log("flapping: {$c->name} ({$info['count']}× / {$window} jam)");
        }

        // 2) Offline lama (opsional).
        $hours = $cfg['quality_long_offline_hours'];
        if ($hours > 0) {
            $off = $src->offlineSince(now()->subDays(7)) ?? [];
            $cut = now()->subHours($hours);
            $cand = [];
            foreach ($off as $u => $stop) {
                $t = self::ts($stop);
                if ($t && $t->lte($cut)) $cand[$u] = $stop;
            }
            foreach (self::customersByUsername(array_keys($cand), $conn) as $lower => $c) {
                if ($c->service_status === 'isolir') continue;
                $stop = self::lowerGet($cand, $lower);
                $out = self::raise($c, 'long_offline', [
                    'hours'     => $hours,
                    'username'  => (string) $c->pppoe_username,
                    'last_stop' => (string) $stop,
                ], max(24, $hours), $cfg, $res);
                $res[$out] = ($res[$out] ?? 0) + 1;
                if ($out === 'long_offline') $log("offline lama: {$c->name} (sejak {$stop})");
            }
        }
        return $res;
    }

    private static function lowerGet(array $map, string $lower)
    {
        foreach ($map as $k => $v) {
            if (mb_strtolower((string) $k) === $lower) return $v;
        }
        return null;
    }

    /** @return array<string, Customer> lowercase username → pelanggan aktif */
    private static function customersByUsername(array $usernames, string $conn): array
    {
        $out = [];
        $usernames = array_values(array_filter(array_map(fn ($u) => trim((string) $u), $usernames)));
        foreach (array_chunk($usernames, 500) as $chunk) {
            try {
                foreach (Customer::on($conn)->where('status', 'active')->whereIn('pppoe_username', $chunk)->get() as $c) {
                    $out[mb_strtolower(trim((string) $c->pppoe_username))] = $c;
                }
            } catch (\Throwable $e) {
                Log::warning('[Quality] customersByUsername: ' . $e->getMessage());
            }
        }
        return $out;
    }

    /**
     * Catat peringatan bila belum ada (tanpa duplikat) dan pelanggan belum dalam tiket/insiden terbuka.
     * @return string 'flapping'|'long_offline'|'duplicate'|'in_ticket'|'in_incident'
     */
    private static function raise(Customer $c, string $type, array $detail, int $dedupHours, array $cfg, array &$res): string
    {
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        try {
            $dup = QualityAlert::on($conn)->where('customer_id', $c->id)->where('type', $type)
                ->where(fn ($w) => $w->where('status', 'open')->orWhere('updated_at', '>=', now()->subHours($dedupHours)))
                ->exists();
            if ($dup) return 'duplicate';
            if (self::openTicket((int) $c->id, $conn)) return 'in_ticket';
            if (self::openIncident((int) $c->id, $conn)) return 'in_incident';

            $alert = new QualityAlert();
            $alert->setConnection($conn);
            $alert->forceFill(['customer_id' => $c->id, 'type' => $type, 'detail' => $detail, 'status' => 'open'])->save();
        } catch (\Throwable $e) {
            Log::warning('[Quality] gagal simpan peringatan cust=' . $c->id . ': ' . $e->getMessage());
            return 'duplicate';
        }

        self::forget($c);
        self::notifyStaff($alert, $c, $conn);

        if ($cfg['quality_auto_ticket']) {
            try {
                self::createTicket($alert, null, true);
                $res['tickets']++;
            } catch (\Throwable $e) {
                Log::warning('[Quality] tiket otomatis gagal cust=' . $c->id . ': ' . $e->getMessage());
            }
        }

        if ($cfg['quality_notify_customer'] && $type === 'flapping') {
            CustomerNotifier::send(
                (int) $c->id,
                'quality_alert',
                'Koneksi Anda sedang kami periksa',
                'Kami mendeteksi koneksi Anda tidak stabil, tim sedang memeriksa.',
                null,
                ['screen' => 'quality', 'id' => null],
                true,
                $conn,
            );
        }
        return $type;
    }

    /**
     * Buat tiket gangguan dari peringatan (otomatis atau tombol "Buat tiket" admin) lewat jalur
     * pembuatan tiket yang sama dengan modul lain (Ticket::createWithUniqueNumber + notifikasi tiket baru).
     */
    public static function createTicket(QualityAlert $alert, ?int $userId, bool $auto = false): Ticket
    {
        $conn = $alert->getConnectionName() ?: DB::getDefaultConnection();
        $c = Customer::on($conn)->findOrFail($alert->customer_id);
        $source = $auto ? 'Deteksi otomatis' : 'Kualitas Koneksi (dibuat staf)';
        $title = ($auto ? '[Deteksi otomatis] ' : '')
            . ($alert->type === 'long_offline' ? 'Pelanggan offline lama' : 'Koneksi tidak stabil') . ' — ' . $c->name;

        $desc = "Sumber: {$source}\n" . $alert->summary() . '.';
        $d = (array) ($alert->detail ?? []);
        if (!empty($d['username'])) $desc .= "\nPPPoE: {$d['username']}";
        if (!empty($d['last_stop'])) $desc .= "\nPutus terakhir: {$d['last_stop']}";

        $original = DB::getDefaultConnection();
        try {
            if ($conn !== $original) DB::setDefaultConnection($conn);
            $ticket = Ticket::createWithUniqueNumber([
                'type'        => 'gangguan',
                'customer_id' => $c->id,
                'reseller_id' => $c->reseller_id,
                'title'       => Str::limit($title, 195, ''),
                'description' => $desc,
                'priority'    => 'high',
                'status'      => 'open',
                'created_by'  => $userId,
            ]);
        } finally {
            if ($conn !== $original) DB::setDefaultConnection($original);
        }

        $alert->forceFill(['status' => 'ticket_created', 'ticket_id' => $ticket->id, 'handled_by' => $userId])->save();
        self::forget($c);

        try {
            $url = Route::has('tickets.detail') ? route('tickets.detail', $ticket->id) : (Route::has('tickets.index') ? route('tickets.index') : '#');
            app(\App\Services\AppNotificationService::class)->notifyTicketCreated($ticket, $url);
        } catch (\Throwable $e) {
            Log::info('[Quality] notifikasi tiket gagal: ' . $e->getMessage());
        }
        return $ticket;
    }

    public static function dismiss(QualityAlert $alert, ?int $userId): void
    {
        $alert->forceFill(['status' => 'dismissed', 'handled_by' => $userId])->save();
    }

    /** Notifikasi lonceng staf (izin Kualitas Koneksi / Tiket Gangguan + Administrator). */
    private static function notifyStaff(QualityAlert $alert, Customer $c, string $conn): void
    {
        try {
            if (!self::hasTable($conn, 'staff_notifications')) return;
            $url = Route::has('quality.index') ? route('quality.index') : '#';
            $title = mb_substr($alert->typeLabel() . ': ' . $c->name, 0, 190);
            $body = $alert->summary() . ($c->customer_id ? " · {$c->customer_id}" : '');
            foreach (self::staffIds($conn) as $uid) {
                $n = new StaffNotification();
                $n->setConnection($conn);
                $n->forceFill(['user_id' => $uid, 'type' => 'quality_alert', 'title' => $title, 'body' => $body, 'url' => $url])->save();
            }
        } catch (\Throwable $e) {
            Log::info('[Quality] notifikasi staf gagal: ' . $e->getMessage());
        }
    }

    private static function staffIds(string $conn): array
    {
        $ids = [];
        foreach (['quality.index', 'tickets.index'] as $perm) {
            try {
                $ids = array_merge($ids, User::permission($perm)->where('is_active', true)->pluck('id')->all());
            } catch (\Throwable) {}
        }
        try {
            $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all());
        } catch (\Throwable) {}
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        try {
            return DB::connection($conn)->table('users')->whereIn('id', array_slice($ids, 0, 300))
                ->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Pelanggan dengan skor terburuk (kandidat: putus terbanyak 7 hari dari satu query GROUP BY,
     * lalu dihitung lengkap maks. $limit pelanggan — memakai cache per pelanggan).
     * @return array<int, array{customer: Customer, quality: array}>
     */
    public static function worst(int $limit = 15): array
    {
        if (!self::enabled()) return [];
        try {
            $src = self::source();
            if (!$src->available()) return [];
            $counts = $src->stopCounts(now()->subDays(7), 3, $limit * 3) ?? [];
            if (!$counts) return [];
            $conn = DB::getDefaultConnection();
            $out = [];
            foreach (self::customersByUsername(array_keys($counts), $conn) as $c) {
                if (count($out) >= $limit) break;
                $out[] = ['customer' => $c, 'quality' => self::forCustomer($c)];
            }
            usort($out, fn ($a, $b) => ($a['quality']['score'] ?? 101) <=> ($b['quality']['score'] ?? 101));
            return $out;
        } catch (\Throwable $e) {
            Log::warning('[Quality] worst: ' . $e->getMessage());
            return [];
        }
    }
}
