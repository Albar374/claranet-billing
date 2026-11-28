<?php

namespace App\Support\Features\Ipam;

use App\Models\Setting;
use App\Services\RadiusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * IPAM (IP Address Management) — BACA-SAJA di atas data yang sudah ada:
 *  - ip_pools (per perusahaan, kolom ranges)        → ukuran, terpakai, kosong, persen
 *  - customers.ip_address (IP tetap/statis tercatat) → daftar IP statis, duplikat, di luar pool
 *  - RADIUS radacct sesi aktif (bila RADIUS aktif)    → IP dinamis yang sedang dipakai + bentrok live
 *
 * TIDAK PERNAH mengubah IP apa pun: konflik hanya dilaporkan, perbaikan dilakukan admin manual.
 *
 * Saklar (Setting grup "ipam"):
 *   ipam_enabled     '0'  master fitur (halaman IPAM)
 *   ipam_warn_pct    '80' pool dianggap "hampir penuh" bila terpakai ≥ N%
 */
final class Ipam
{
    public const DEFAULTS = [
        'ipam_enabled'  => '0',
        'ipam_warn_pct' => '80',
    ];

    /** Status pelanggan yang dianggap TIDAK memakai IP (tidak ikut deteksi duplikat). */
    public const IDLE_STATUSES = ['inactive', 'disconnected'];

    public const CONFLICT_LABELS = [
        'duplicate'      => 'IP dipakai lebih dari satu pelanggan',
        'live_taken'     => 'IP statis sedang dipakai sesi PPPoE lain',
        'static_in_pool' => 'IP statis berada di dalam pool dinamis',
        'pool_overlap'   => 'Rentang pool saling tumpang tindih',
        'live_duplicate' => 'Satu IP dipakai >1 sesi aktif (RADIUS)',
        'invalid'        => 'Format IP tidak valid',
    ];

    /** Cache per request: koneksi → data mentah. */
    private static array $memo = [];

    // ── Saklar ──────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) Setting::get('ipam_enabled', self::DEFAULTS['ipam_enabled']) === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function settings(): array
    {
        $get = function (string $k) {
            try { return Setting::get($k, self::DEFAULTS[$k]); } catch (\Throwable) { return self::DEFAULTS[$k]; }
        };
        return [
            'ipam_enabled'  => (string) $get('ipam_enabled') === '1',
            'ipam_warn_pct' => max(1, min(100, (int) $get('ipam_warn_pct'))),
        ];
    }

    public static function saveSettings(array $data): void
    {
        Setting::set('ipam_enabled', !empty($data['ipam_enabled']) ? '1' : '0', 'IPAM: aktif', 'boolean', 'ipam');
        if (array_key_exists('ipam_warn_pct', $data)) {
            Setting::set('ipam_warn_pct', (string) max(1, min(100, (int) $data['ipam_warn_pct'])), 'IPAM: ambang pool hampir penuh (%)', 'number', 'ipam');
        }
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    // ── Data mentah ─────────────────────────────────────────────────────────

    /** @return array<int, object> pool + interval ter-parse */
    public static function pools(?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        return self::$memo[$conn]['pools'] ??= self::loadPools($conn);
    }

    private static function loadPools(string $conn): array
    {
        try {
            $rows = DB::connection($conn)->table('ip_pools')->orderBy('name')->get();
        } catch (\Throwable $e) {
            Log::info('[IPAM] baca ip_pools gagal: ' . $e->getMessage());
            return [];
        }
        $resellers = [];
        $ids = $rows->pluck('reseller_id')->filter()->unique()->values()->all();
        if ($ids) {
            try {
                $resellers = DB::connection($conn)->table('resellers')->whereIn('id', $ids)->pluck('name', 'id')->all();
            } catch (\Throwable) {}
        }
        return $rows->map(function ($p) use ($resellers) {
            $p->intervals = IpRange::parse($p->ranges);
            $p->size = IpRange::size($p->intervals);
            $p->reseller_name = $p->reseller_id ? ($resellers[$p->reseller_id] ?? 'Mitra #' . $p->reseller_id) : null;
            $p->is_isolir = strcasecmp(trim((string) $p->name), 'ISOLIR') === 0;
            return $p;
        })->values()->all();
    }

    /** @return array<int, object> pelanggan yang punya ip_address tercatat */
    public static function customers(?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        return self::$memo[$conn]['customers'] ??= self::loadCustomers($conn);
    }

    private static function loadCustomers(string $conn): array
    {
        try {
            return DB::connection($conn)->table('customers')
                ->whereNotNull('ip_address')->where('ip_address', '!=', '')
                ->orderBy('ip_address')
                ->get(['id', 'customer_id', 'name', 'ip_address', 'connection_type', 'status', 'pppoe_username', 'reseller_id'])
                ->map(function ($c) {
                    $c->ip_address = trim((string) $c->ip_address);
                    $c->ip_long = IpRange::toLong($c->ip_address);
                    $c->type = $c->connection_type === 'static' || ($c->connection_type === null && empty($c->pppoe_username))
                        ? 'static' : 'pppoe';
                    $c->idle = in_array($c->status, self::IDLE_STATUSES, true);
                    return $c;
                })->all();
        } catch (\Throwable $e) {
            Log::info('[IPAM] baca customers gagal: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * IP sesi aktif dari RADIUS: [ip => [username, ...]]. Kosong bila RADIUS nonaktif/mati.
     * Reuse RadiusService::onlineSessions(): sesi "segar" terbaru per username (sesi hantu tidak dihitung).
     */
    public static function liveIps(): array
    {
        if (array_key_exists('__live', self::$memo)) return self::$memo['__live'];
        $out = [];
        try {
            $radius = app(RadiusService::class);
            if ($radius->enabled()) {
                foreach ($radius->onlineSessions() as $user => $s) {
                    $ip = trim((string) ($s['address'] ?? ''));
                    if ($ip !== '') $out[$ip][(string) $user] = true;
                }
                $out = array_map(fn ($u) => array_map('strval', array_keys($u)), $out);
            }
        } catch (\Throwable $e) {
            Log::info('[IPAM] baca sesi RADIUS gagal: ' . $e->getMessage());
            $out = [];
        }
        return self::$memo['__live'] = $out;
    }

    public static function radiusEnabled(): bool
    {
        try {
            return app(RadiusService::class)->enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Ringkasan pool ──────────────────────────────────────────────────────

    /**
     * Pemakaian per pool. used = IP statis tercatat (pelanggan tidak off) ∪ IP sesi aktif RADIUS di rentang pool.
     * @return array<int, array>
     */
    public static function poolUsage(?string $conn = null): array
    {
        $warn = self::settings()['ipam_warn_pct'];
        $customers = array_filter(self::customers($conn), fn ($c) => $c->ip_long !== null && !$c->idle);
        $live = self::liveIps();
        $liveLongs = [];
        foreach (array_keys($live) as $ip) {
            $l = IpRange::toLong((string) $ip);
            if ($l !== null) $liveLongs[$l] = true;
        }

        $out = [];
        foreach (self::pools($conn) as $p) {
            $assigned = [];
            foreach ($customers as $c) {
                if (IpRange::contains($p->intervals, $c->ip_long)) $assigned[$c->ip_long] = true;
            }
            $liveIn = [];
            foreach (array_keys($liveLongs) as $l) {
                if (IpRange::contains($p->intervals, $l)) $liveIn[$l] = true;
            }
            $used = count($assigned + $liveIn);
            $pct = $p->size > 0 ? round($used / $p->size * 100, 1) : 0.0;
            $out[] = [
                'id'       => (int) $p->id,
                'name'     => $p->name,
                'ranges'   => $p->ranges,
                'comment'  => $p->comment ?? null,
                'reseller' => $p->reseller_name,
                'isolir'   => $p->is_isolir,
                'size'     => $p->size,
                'assigned' => count($assigned),
                'live'     => count($liveIn),
                'used'     => $used,
                'free'     => max(0, $p->size - $used),
                'pct'      => $pct,
                'level'    => $p->size <= 0 ? 'invalid' : ($pct >= 100 ? 'full' : ($pct >= $warn ? 'warn' : 'ok')),
            ];
        }
        return $out;
    }

    /** Nama pool yang memuat IP (pertama), atau null. */
    public static function poolOf(int $ipLong, ?string $conn = null): ?object
    {
        foreach (self::pools($conn) as $p) {
            if (IpRange::contains($p->intervals, $ipLong)) return $p;
        }
        return null;
    }

    // ── Daftar IP statis ────────────────────────────────────────────────────

    /** Semua pelanggan ber-IP tetap + pool yang memuatnya. Filter q (nama/ID/IP/username) & type. */
    public static function staticList(?string $conn = null, ?string $q = null, ?string $type = null): array
    {
        $q = mb_strtolower(trim((string) $q));
        $out = [];
        foreach (self::customers($conn) as $c) {
            if ($type && $c->type !== $type) continue;
            if ($q !== '' && !str_contains(mb_strtolower($c->name . ' ' . $c->customer_id . ' ' . $c->ip_address . ' ' . $c->pppoe_username), $q)) continue;
            $pool = $c->ip_long !== null ? self::poolOf($c->ip_long, $conn) : null;
            $out[] = [
                'id'          => (int) $c->id,
                'customer_id' => $c->customer_id,
                'name'        => $c->name,
                'ip'          => $c->ip_address,
                'type'        => $c->type,
                'status'      => $c->status,
                'username'    => $c->pppoe_username,
                'pool'        => $pool?->name,
                'valid'       => $c->ip_long !== null,
            ];
        }
        usort($out, fn ($a, $b) => (IpRange::toLong($a['ip']) ?? PHP_INT_MAX) <=> (IpRange::toLong($b['ip']) ?? PHP_INT_MAX));
        return $out;
    }

    // ── Konflik ─────────────────────────────────────────────────────────────

    /**
     * Semua temuan konflik (dilaporkan, TIDAK diperbaiki).
     * @return array<int, array{type:string,label:string,ip:?string,detail:string,customers:array}>
     */
    public static function conflicts(?string $conn = null): array
    {
        $out = [];
        $customers = self::customers($conn);
        $active = array_filter($customers, fn ($c) => !$c->idle);
        $brief = fn ($c) => ['id' => (int) $c->id, 'customer_id' => $c->customer_id, 'name' => $c->name, 'username' => $c->pppoe_username, 'status' => $c->status];

        // 1. Format tidak valid
        foreach ($active as $c) {
            if ($c->ip_long === null) {
                $out[] = ['type' => 'invalid', 'ip' => $c->ip_address, 'detail' => "\"{$c->ip_address}\" bukan alamat IPv4 yang valid.", 'customers' => [$brief($c)]];
            }
        }

        // 2. Duplikat di data pelanggan
        $byIp = [];
        foreach ($active as $c) {
            if ($c->ip_long !== null) $byIp[$c->ip_long][] = $c;
        }
        foreach ($byIp as $long => $list) {
            if (count($list) > 1) {
                $out[] = ['type' => 'duplicate', 'ip' => IpRange::toIp($long),
                    'detail' => count($list) . ' pelanggan tercatat memakai IP yang sama.', 'customers' => array_map($brief, $list)];
            }
        }

        // 3. IP statis di dalam pool dinamis (pool bisa membagikan IP ini ke pelanggan PPPoE lain)
        foreach ($active as $c) {
            if ($c->ip_long === null || $c->type !== 'static') continue;
            $pool = self::poolOf($c->ip_long, $conn);
            if ($pool) {
                $out[] = ['type' => 'static_in_pool', 'ip' => $c->ip_address,
                    'detail' => "Berada di pool \"{$pool->name}\" ({$pool->ranges}) — pool dapat membagikan IP ini ke pelanggan PPPoE lain.",
                    'customers' => [$brief($c)]];
            }
        }

        // 4. IP tercatat pelanggan sedang dipakai sesi aktif username LAIN (RADIUS)
        $live = self::liveIps();
        foreach ($active as $c) {
            if ($c->ip_long === null || !isset($live[$c->ip_address])) continue;
            $others = array_values(array_filter($live[$c->ip_address], fn ($u) => $u !== (string) $c->pppoe_username));
            if ($others) {
                $out[] = ['type' => 'live_taken', 'ip' => $c->ip_address,
                    'detail' => 'Sedang dipakai sesi aktif: ' . implode(', ', array_slice($others, 0, 5)) . '.',
                    'customers' => [$brief($c)]];
            }
        }

        // 5. Satu IP dipakai >1 sesi aktif (RADIUS)
        foreach ($live as $ip => $users) {
            if (count($users) > 1) {
                $out[] = ['type' => 'live_duplicate', 'ip' => (string) $ip,
                    'detail' => 'Username: ' . implode(', ', array_slice($users, 0, 10)) . '.', 'customers' => []];
            }
        }

        // 6. Pool tumpang tindih
        $pools = self::pools($conn);
        for ($i = 0; $i < count($pools); $i++) {
            for ($j = $i + 1; $j < count($pools); $j++) {
                $n = IpRange::overlap($pools[$i]->intervals, $pools[$j]->intervals);
                if ($n > 0) {
                    $out[] = ['type' => 'pool_overlap', 'ip' => null,
                        'detail' => "Pool \"{$pools[$i]->name}\" ({$pools[$i]->ranges}) dan \"{$pools[$j]->name}\" ({$pools[$j]->ranges}) berbagi {$n} alamat.",
                        'customers' => []];
                }
            }
        }

        return array_map(fn ($r) => $r + ['label' => self::CONFLICT_LABELS[$r['type']] ?? $r['type']], $out);
    }

    /**
     * IP tercatat yang berada DI LUAR semua IP Pool (informasi untuk dicek: wajar untuk IP statis
     * yang memang dialokasikan di luar pool, tetapi bisa juga salah ketik / subnet lama).
     */
    public static function outsidePool(?string $conn = null): array
    {
        if (!self::pools($conn)) return [];
        $out = [];
        foreach (self::customers($conn) as $c) {
            if ($c->idle || $c->ip_long === null) continue;
            if (!self::poolOf($c->ip_long, $conn)) {
                $out[] = ['id' => (int) $c->id, 'customer_id' => $c->customer_id, 'name' => $c->name,
                    'ip' => $c->ip_address, 'type' => $c->type, 'status' => $c->status, 'username' => $c->pppoe_username];
            }
        }
        return $out;
    }

    /**
     * Sesi aktif yang IP-nya di luar Framed-Pool paketnya (reuse RadiusService::detectPoolMismatch).
     * Kosong bila RADIUS nonaktif.
     */
    public static function poolMismatch(): array
    {
        try {
            $r = app(RadiusService::class);
            return $r->enabled() ? $r->detectPoolMismatch() : [];
        } catch (\Throwable $e) {
            Log::info('[IPAM] detectPoolMismatch gagal: ' . $e->getMessage());
            return [];
        }
    }

    // ── Detail satu pool ────────────────────────────────────────────────────

    /**
     * Peta alamat satu pool (maks. $cap alamat): status static|live|free + pemakai.
     * @return array{pool:?object, rows:array, truncated:bool, counts:array}
     */
    public static function poolMap(int $poolId, ?string $conn = null, int $cap = 4096): array
    {
        $pool = collect(self::pools($conn))->firstWhere('id', $poolId);
        if (!$pool) return ['pool' => null, 'rows' => [], 'truncated' => false, 'counts' => []];

        $byIp = [];
        foreach (self::customers($conn) as $c) {
            if ($c->ip_long !== null && !$c->idle) $byIp[$c->ip_long][] = $c;
        }
        $live = self::liveIps();

        $rows = [];
        $counts = ['static' => 0, 'live' => 0, 'free' => 0, 'conflict' => 0];
        foreach (IpRange::iterate($pool->intervals, $cap) as $l) {
            $ip = IpRange::toIp($l);
            $cs = $byIp[$l] ?? [];
            $users = $live[$ip] ?? [];
            $status = $cs ? 'static' : ($users ? 'live' : 'free');
            $conflict = count($cs) > 1 || count($users) > 1
                || ($cs && $users && array_diff($users, array_map(fn ($c) => (string) $c->pppoe_username, $cs)));
            if ($conflict) $counts['conflict']++;
            $counts[$status]++;
            $rows[] = [
                'ip'        => $ip,
                'status'    => $status,
                'conflict'  => (bool) $conflict,
                'customers' => array_map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name, 'customer_id' => $c->customer_id], $cs),
                'users'     => $users,
            ];
        }
        return ['pool' => $pool, 'rows' => $rows, 'truncated' => $pool->size > $cap, 'counts' => $counts];
    }

    /** Ringkasan angka untuk kartu atas halaman. */
    public static function summary(?string $conn = null): array
    {
        $pools = self::poolUsage($conn);
        $customers = self::customers($conn);
        return [
            'pools'       => count($pools),
            'pool_size'   => array_sum(array_column($pools, 'size')),
            'pool_used'   => array_sum(array_column($pools, 'used')),
            'pool_warn'   => count(array_filter($pools, fn ($p) => in_array($p['level'], ['warn', 'full'], true))),
            'static'      => count(array_filter($customers, fn ($c) => $c->type === 'static' && !$c->idle)),
            'fixed_pppoe' => count(array_filter($customers, fn ($c) => $c->type === 'pppoe' && !$c->idle)),
            'live'        => count(self::liveIps()),
        ];
    }
}
