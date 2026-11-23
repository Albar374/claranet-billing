<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\Incident;
use App\Models\MikrotikDevice;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Pop;
use App\Models\Setting;
use App\Services\MikrotikService;
use App\Services\RadiusService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * STATUS LIVE PETA JARINGAN — status online/offline massal pelanggan di peta,
 * agregat per ODP (deteksi area gangguan "suspect") dan insiden aktif (Status Page).
 *
 * Saklar & ambang (Setting, semuanya opsional — default di kode):
 *   netmap_live_enabled         '1'  → 0 = endpoint membalas {"enabled":false}
 *   netmap_suspect_min_offline  3    → minimal pelanggan offline di satu ODP
 *   netmap_suspect_ratio        0.5  → minimal rasio offline/(online+offline)
 *
 * Sumber online: RADIUS (radacct, satu query DISTINCT username) bila aktif; pelanggan
 * di MikroTik non-RADIUS (use_radius=0) — atau semua bila RADIUS mati/gagal — memakai
 * /ppp/active per MikrotikDevice aktif. Statis / tanpa username / sumber gagal = null.
 * Tidak pernah melempar exception: kegagalan apa pun → nilai null / daftar kosong.
 *
 * API publik:
 *   NetworkStatus::enabled(): bool
 *   NetworkStatus::snapshot(bool $fresh = false): array   — kontrak JSON route network-map.status
 *   NetworkStatus::summary(): ?array                       — ringkasan untuk Laporan Owner
 */
final class NetworkStatus
{
    public const CACHE_TTL = 60;

    /** Batas total waktu konek ke MikroTik per snapshot (detik); sisa device dilewati (= unknown). */
    public const MIKROTIK_BUDGET_SECONDS = 15;

    /** Status tagihan yang dihitung "belum bayar". */
    public const UNPAID_STATUSES = ['unpaid', 'overdue', 'partial'];

    /** Status tiket yang dihitung "masih terbuka". */
    public const OPEN_TICKET_STATUSES = ['open', 'in_progress'];

    public static function enabled(): bool
    {
        return (string) Setting::get('netmap_live_enabled', '1') === '1';
    }

    /** @return array{min_offline:int, ratio:float} */
    public static function thresholds(): array
    {
        $min   = (int) Setting::get('netmap_suspect_min_offline', 3);
        $ratio = (float) str_replace(',', '.', (string) Setting::get('netmap_suspect_ratio', '0.5'));
        if ($min < 1) $min = 1;
        if ($ratio <= 0 || $ratio > 1) $ratio = 0.5;
        return ['min_offline' => $min, 'ratio' => $ratio];
    }

    /** Koneksi DB pelanggan untuk perusahaan aktif (mysql / mysql_b). */
    private static function connection(): string
    {
        return (new Customer())->getConnectionName() ?: DB::getDefaultConnection();
    }

    public static function cacheKey(?string $conn = null): string
    {
        return 'netmap.live_status.' . ($conn ?: self::connection());
    }

    public static function forget(): void
    {
        Cache::forget(self::cacheKey());
    }

    /** Snapshot sesuai kontrak JSON (lihat docblock kelas). Cache ~60 detik per koneksi. */
    public static function snapshot(bool $fresh = false): array
    {
        try {
            if (!self::enabled()) return ['enabled' => false];
        } catch (\Throwable $e) {
            return ['enabled' => false];
        }

        $key = self::cacheKey();
        if (!$fresh) {
            try {
                $hit = Cache::get($key);
                if (is_array($hit)) return $hit;
            } catch (\Throwable $e) {
                // cache rusak → hitung ulang
            }
        }

        try {
            $data = self::build();
        } catch (\Throwable $e) {
            Log::warning('[NetworkStatus] snapshot gagal: ' . $e->getMessage());
            $data = self::emptySnapshot();
        }

        try { Cache::put($key, $data, self::CACHE_TTL); } catch (\Throwable $e) {}
        return $data;
    }

    /**
     * Ringkasan untuk Laporan Owner. Null bila fitur mati atau tidak ada sumber status.
     * @return array{online:int, offline:int, unknown:int, suspect_odps:int}|null
     */
    public static function summary(): ?array
    {
        $s = self::snapshot();
        if (empty($s['enabled']) || ($s['source'] ?? 'none') === 'none') return null;
        return [
            'online'       => (int) ($s['summary']['online'] ?? 0),
            'offline'      => (int) ($s['summary']['offline'] ?? 0),
            'unknown'      => (int) ($s['summary']['unknown'] ?? 0),
            'suspect_odps' => (int) ($s['summary']['suspect_odps'] ?? 0),
        ];
    }

    private static function emptySnapshot(): array
    {
        return [
            'enabled'      => true,
            'generated_at' => now()->toIso8601String(),
            'source'       => 'none',
            'summary'      => ['total' => 0, 'online' => 0, 'offline' => 0, 'unknown' => 0, 'isolir' => 0,
                               'unpaid' => 0, 'open_tickets' => 0, 'suspect_odps' => 0, 'incidents' => 0],
            'customers'    => (object) [],
            'odps'         => (object) [],
            'incidents'    => [],
            'thresholds'   => self::thresholds(),
        ];
    }

    private static function build(): array
    {
        $conn       = self::connection();
        $thresholds = self::thresholds();

        // ── 1. Pelanggan aktif (satu query, tanpa hidrasi model) ──
        $rows = DB::connection($conn)->table('customers')
            ->where('status', 'active')
            ->get(['id', 'odp_id', 'pppoe_username', 'connection_type', 'ip_address', 'service_status',
                   'mikrotik_device_id', 'latitude', 'longitude']);

        // ── 2. Tentukan siapa yang perlu dicek & lewat jalur apa ──
        $devices = collect();
        try {
            $devices = MikrotikDevice::query()->get(['id', 'name', 'host', 'port', 'username', 'password', 'is_active', 'use_radius'])
                ->keyBy('id');
        } catch (\Throwable $e) {
            // tabel tak ada → tanpa jalur MikroTik
        }

        $radiusSet = self::radiusOnline(); // null = RADIUS tak tersedia
        $needMikrotik = [];                // device_id (0 = tanpa device) → true
        $plan = [];                        // customer_id → 'radius' | 'mikrotik' | null
        foreach ($rows as $r) {
            $user     = trim((string) $r->pppoe_username);
            $isStatic = $r->connection_type === 'static' || ($user === '' && !empty($r->ip_address));
            if ($isStatic || $user === '') { $plan[$r->id] = null; continue; }

            $dev = $r->mikrotik_device_id ? $devices->get($r->mikrotik_device_id) : null;
            $nonRadiusDevice = $dev && !$dev->use_radius;
            if ($radiusSet !== null && !$nonRadiusDevice) {
                $plan[$r->id] = 'radius';
            } else {
                $plan[$r->id] = 'mikrotik';
                $needMikrotik[$dev ? (int) $dev->id : 0] = true;
            }
        }

        // ── 3. Sesi MikroTik hanya untuk device yang dibutuhkan ──
        [$mtByDevice, $mtAll, $mtAny] = self::mikrotikOnline($devices, $needMikrotik);

        $usedRadius   = $radiusSet !== null && in_array('radius', $plan, true);
        $usedMikrotik = $mtAny && in_array('mikrotik', $plan, true);
        if ($radiusSet !== null && !$usedRadius && !in_array('mikrotik', $plan, true)) {
            $usedRadius = true; // RADIUS tersedia walau semua pelanggan statis
        }
        $source = match (true) {
            $usedRadius && $usedMikrotik => 'mixed',
            $usedRadius                  => 'radius',
            $usedMikrotik                => 'mikrotik',
            default                      => 'none',
        };

        // ── 4. Tagihan belum bayar & tiket terbuka (agregat GROUP BY, tanpa N+1) ──
        $activeIds = fn ($q) => $q->select('id')->from('customers')->where('status', 'active');
        $unpaid = [];
        try {
            $unpaid = DB::connection($conn)->table('invoices')
                ->whereIn('status', self::UNPAID_STATUSES)
                ->whereIn('customer_id', $activeIds)
                ->groupBy('customer_id')
                ->selectRaw('customer_id, COUNT(*) as c')
                ->pluck('c', 'customer_id')->all();
        } catch (\Throwable $e) {
            Log::warning('[NetworkStatus] unpaid: ' . $e->getMessage());
        }
        $tickets = [];
        try {
            $tickets = DB::connection($conn)->table('tickets')
                ->whereIn('status', self::OPEN_TICKET_STATUSES)
                ->whereIn('customer_id', $activeIds)
                ->distinct()->pluck('customer_id')->flip()->all();
        } catch (\Throwable $e) {
            Log::warning('[NetworkStatus] tickets: ' . $e->getMessage());
        }

        // ── 5. Rakit per pelanggan + agregat ODP ──
        $summary = ['total' => 0, 'online' => 0, 'offline' => 0, 'unknown' => 0, 'isolir' => 0,
                    'unpaid' => 0, 'open_tickets' => 0, 'suspect_odps' => 0, 'incidents' => 0];
        $customers = [];
        $odps = [];
        foreach ($rows as $r) {
            $online = null;
            $user   = trim((string) $r->pppoe_username);
            switch ($plan[$r->id] ?? null) {
                case 'radius':
                    $online = isset($radiusSet[$user]) || isset($radiusSet[mb_strtolower($user)]);
                    break;
                case 'mikrotik':
                    $devId = (int) ($r->mikrotik_device_id ?? 0);
                    $set   = ($devId && isset($mtByDevice[$devId])) ? $mtByDevice[$devId]
                           : ((!$devId || !$devices->has($devId)) && $mtAny ? $mtAll : null);
                    if ($set !== null) $online = isset($set[$user]) || isset($set[mb_strtolower($user)]);
                    break;
            }
            if ($source === 'none') $online = null;

            // Agregat ODP: semua pelanggan aktif di ODP itu (bukan hanya yang punya titik).
            if ($r->odp_id) {
                $o = &$odps[(int) $r->odp_id];
                $o ??= ['total' => 0, 'online' => 0, 'offline' => 0, 'suspect' => false];
                $o['total']++;
                if ($online === true) $o['online']++;
                elseif ($online === false) $o['offline']++;
                unset($o);
            }

            if ($r->latitude === null || $r->longitude === null || $r->latitude === '' || $r->longitude === '') continue;

            $isolir = $r->service_status === 'isolir';
            $nUnpaid = (int) ($unpaid[$r->id] ?? 0);
            $ticket  = isset($tickets[$r->id]);
            $customers[(string) $r->id] = ['online' => $online, 'isolir' => $isolir, 'unpaid' => $nUnpaid, 'ticket' => $ticket];

            // Panel frontend: isolir = kategori sendiri -> online+offline+unknown+isolir = total.
            $summary['total']++;
            if ($isolir) $summary['isolir']++;
            elseif ($online === true) $summary['online']++;
            elseif ($online === false) $summary['offline']++;
            else $summary['unknown']++;
            if ($nUnpaid > 0) $summary['unpaid']++;
            if ($ticket) $summary['open_tickets']++;
        }

        $odpOut = [];
        foreach ($odps as $id => $o) {
            $o['suspect'] = self::isSuspect($o['online'], $o['offline'], $thresholds);
            if ($o['suspect']) $summary['suspect_odps']++;
            $odpOut[(string) $id] = $o;
        }

        $incidents = self::incidents();
        $summary['incidents'] = count($incidents);

        return [
            'enabled'      => true,
            'generated_at' => now()->toIso8601String(),
            'source'       => $source,
            'summary'      => $summary,
            // (object) agar JSON tetap {} walau kosong / kunci numerik.
            'customers'    => (object) $customers,
            'odps'         => (object) $odpOut,
            'incidents'    => $incidents,
            'thresholds'   => $thresholds,
        ];
    }

    /** ODP dicurigai gangguan: offline >= min_offline DAN offline/(online+offline) >= ratio. */
    public static function isSuspect(int $online, int $offline, ?array $t = null): bool
    {
        $t ??= self::thresholds();
        $known = $online + $offline;
        if ($known === 0) return false;
        return $offline >= $t['min_offline'] && ($offline / $known) >= $t['ratio'];
    }

    /** Set username online dari RADIUS (key = username & lowercase-nya), null bila tak tersedia. */
    private static function radiusOnline(): ?array
    {
        try {
            $users = app(RadiusService::class)->activeUsernames();
        } catch (\Throwable $e) {
            return null;
        }
        if ($users === null) return null;
        $set = [];
        foreach ($users as $u) {
            $u = trim((string) $u);
            if ($u === '') continue;
            $set[$u] = true;
            $set[mb_strtolower($u)] = true;
        }
        return $set;
    }

    /**
     * Sesi /ppp/active dari MikroTik aktif yang dibutuhkan.
     * $need: [device_id => true], key 0 = ada pelanggan tanpa device → semua device aktif.
     * @return array{0: array<int, array<string,bool>>, 1: array<string,bool>, 2: bool}
     *         [set per device yang BERHASIL, gabungan semua, ada device yang berhasil?]
     */
    private static function mikrotikOnline($devices, array $need): array
    {
        $byDevice = []; $all = []; $any = false;
        if (!$need || $devices->isEmpty()) return [$byDevice, $all, $any];

        $targets = isset($need[0])
            ? $devices->filter(fn ($d) => $d->is_active)
            : $devices->filter(fn ($d) => $d->is_active && isset($need[(int) $d->id]));

        $start = microtime(true);
        foreach ($targets as $d) {
            if (microtime(true) - $start > self::MIKROTIK_BUDGET_SECONDS) break;
            try {
                $svc = app(MikrotikService::class);
                if (!$svc->connect($d)) continue;
                $set = [];
                foreach ($svc->getActiveSessions() as $s) {
                    $n = trim((string) ($s['name'] ?? ''));
                    if ($n === '') continue;
                    $set[$n] = true;
                    $set[mb_strtolower($n)] = true;
                }
                try { $svc->disconnect(); } catch (\Throwable $e) {}
                $byDevice[(int) $d->id] = $set;
                $all += $set;
                $any = true;
            } catch (\Throwable $e) {
                Log::warning('[NetworkStatus] MikroTik ' . ($d->name ?? $d->id) . ': ' . $e->getMessage());
            }
        }
        return [$byDevice, $all, $any];
    }

    /** Insiden aktif (belum resolved) + nama area + titik perkiraan (rata-rata koordinat area). */
    private static function incidents(): array
    {
        try {
            $model = new Incident();
            $schema = Schema::connection($model->getConnectionName() ?: DB::getDefaultConnection());
            if (!$schema->hasTable('incidents') || !$schema->hasTable('incident_areas')) return [];

            $list = Incident::active()->with('areas')
                ->orderByDesc('started_at')->orderByDesc('id')->limit(50)->get();
            if ($list->isEmpty()) return [];

            // Koordinat area dikumpulkan per jenis → satu query per jenis (bukan per insiden).
            $ids = ['pop' => [], 'olt' => [], 'odc' => [], 'odp' => [], 'zone' => []];
            foreach ($list as $i) foreach ($i->areas as $a) {
                if (isset($ids[$a->area_type])) $ids[$a->area_type][] = (int) $a->area_id;
            }
            $coords = [];
            $load = function (string $type, $query) use (&$coords, $ids) {
                if (!$ids[$type]) return;
                try {
                    foreach ($query->whereIn('id', array_unique($ids[$type]))
                        ->whereNotNull('latitude')->whereNotNull('longitude')
                        ->get(['id', 'latitude', 'longitude']) as $row) {
                        $coords[$type][(int) $row->id] = [(float) $row->latitude, (float) $row->longitude];
                    }
                } catch (\Throwable $e) {}
            };
            $load('pop', Pop::query());
            $load('olt', OltDevice::query());
            $load('odc', Odc::query());
            $load('odp', Odp::query());
            if ($ids['zone']) {
                try {
                    // Zona tak punya koordinat → titik tengah ODP di zona tsb.
                    foreach (Odp::query()->whereIn('zone_id', array_unique($ids['zone']))
                        ->whereNotNull('latitude')->whereNotNull('longitude')
                        ->groupBy('zone_id')
                        ->selectRaw('zone_id, AVG(latitude) as lat, AVG(longitude) as lng')
                        ->get() as $row) {
                        $coords['zone'][(int) $row->zone_id] = [(float) $row->lat, (float) $row->lng];
                    }
                } catch (\Throwable $e) {}
            }

            $hasShow = Route::has('incidents.show');
            $out = [];
            foreach ($list as $i) {
                $names = []; $lat = []; $lng = [];
                if ($i->is_global) $names[] = 'Seluruh jaringan';
                foreach ($i->areas as $a) {
                    $label = Incident::AREA_TYPES[$a->area_type] ?? strtoupper((string) $a->area_type);
                    $names[] = trim($label . ' ' . ($a->area_name ?? ''));
                    if ($c = $coords[$a->area_type][(int) $a->area_id] ?? null) { $lat[] = $c[0]; $lng[] = $c[1]; }
                }
                $started = $i->started_at ?? $i->created_at;
                $out[] = [
                    'id'         => (int) $i->id,
                    'title'      => (string) $i->title,
                    'status'     => (string) $i->status,
                    'severity'   => (string) $i->severity,
                    'areas'      => array_values($names),
                    'lat'        => $lat ? round(array_sum($lat) / count($lat), 7) : null,
                    'lng'        => $lng ? round(array_sum($lng) / count($lng), 7) : null,
                    'started_at' => $started?->toIso8601String(),
                    'url'        => $hasShow ? route('incidents.show', $i->id) : null,
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            Log::warning('[NetworkStatus] incidents: ' . $e->getMessage());
            return [];
        }
    }
}
