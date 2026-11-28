<?php

namespace App\Support\Features\Capacity;

use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CoverageService;
use App\Services\Signup\SignupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * KAPASITAS JARINGAN — keterisian port ODP/ODC + permintaan yang belum tercover.
 *
 *  - ODP (tabel odps, SHARED di mysql): kapasitas = kolom `capacity` (port); terpakai = jumlah pelanggan
 *    ber-odp_id tsb di SEMUA koneksi perusahaan (status != inactive, sama dengan CoverageService).
 *  - ODC (tabel odcs, SHARED di mysql): kapasitas = kolom `capacity`; terpakai = jumlah ODP aktif di bawahnya
 *    (sama dengan Odc::used_capacity).
 *  - Permintaan belum tercover: installation_requests (mysql, status pending, pin koordinat) + prospect_customers
 *    (per perusahaan, status pending/approved/on_hold, ber-koordinat) yang TIDAK punya ODP ber-port kosong dalam
 *    radius tercover → dikelompokkan per kotak ±500 m sebagai petunjuk ekspansi.
 *
 * Baca-saja. Notifikasi staf (opsional, default mati) hanya saat level naik (aman → hampir penuh → penuh).
 *
 * Saklar (Setting grup "capacity"):
 *   capacity_enabled         '0'   master fitur (halaman, modul aplikasi staf, pengecekan harian)
 *   capacity_warn_pct        '80'  ambang "hampir penuh" (%)
 *   capacity_notify_enabled  '0'   notifikasi staf harian saat ODP/ODC naik level
 *   capacity_demand_days     '180' umur maksimal permintaan yang dihitung (hari)
 */
final class Capacity
{
    public const CONN = 'mysql';
    public const STAFF_NOTIF_TYPE = 'capacity_warning';
    public const PERMISSION = 'capacity.index';

    public const DEFAULTS = [
        'capacity_enabled'        => '0',
        'capacity_warn_pct'       => '80',
        'capacity_notify_enabled' => '0',
        'capacity_demand_days'    => '180',
    ];

    public const LEVELS = [
        'ok'   => ['label' => 'Aman',          'tone' => 'success', 'rank' => 0],
        'warn' => ['label' => 'Hampir penuh',  'tone' => 'warning', 'rank' => 1],
        'full' => ['label' => 'Penuh',         'tone' => 'danger',  'rank' => 2],
        'none' => ['label' => 'Tanpa kapasitas', 'tone' => 'neutral', 'rank' => -1],
    ];

    /** Ukuran kotak pengelompokan permintaan (derajat, ±550 m). */
    public const GRID_DEG = 0.005;

    private static ?array $usageMemo = null;

    // ── Saklar ──────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) Setting::get('capacity_enabled', self::DEFAULTS['capacity_enabled']) === '1';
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
            'capacity_enabled'        => (string) $get('capacity_enabled') === '1',
            'capacity_warn_pct'       => max(1, min(100, (int) $get('capacity_warn_pct'))),
            'capacity_notify_enabled' => (string) $get('capacity_notify_enabled') === '1',
            'capacity_demand_days'    => max(1, min(3650, (int) $get('capacity_demand_days'))),
        ];
    }

    public static function saveSettings(array $data): void
    {
        Setting::set('capacity_enabled', !empty($data['capacity_enabled']) ? '1' : '0', 'Kapasitas Jaringan: aktif', 'boolean', 'capacity');
        Setting::set('capacity_notify_enabled', !empty($data['capacity_notify_enabled']) ? '1' : '0', 'Kapasitas Jaringan: notifikasi staf harian', 'boolean', 'capacity');
        if (array_key_exists('capacity_warn_pct', $data)) {
            Setting::set('capacity_warn_pct', (string) max(1, min(100, (int) $data['capacity_warn_pct'])), 'Kapasitas Jaringan: ambang hampir penuh (%)', 'number', 'capacity');
        }
        if (array_key_exists('capacity_demand_days', $data)) {
            Setting::set('capacity_demand_days', (string) max(1, min(3650, (int) $data['capacity_demand_days'])), 'Kapasitas Jaringan: umur permintaan (hari)', 'number', 'capacity');
        }
    }

    public static function ready(): bool
    {
        try {
            return Schema::connection(self::CONN)->hasTable('capacity_alert_marks');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function flush(): void
    {
        self::$usageMemo = null;
    }

    /** Koneksi pelanggan yang dibaca (A, + B bila terkonfigurasi). */
    public static function connections(): array
    {
        return SignupService::coverageConnections();
    }

    public static function level(int $used, int $capacity, ?int $warnPct = null): string
    {
        if ($capacity <= 0) return 'none';
        $warnPct ??= self::settings()['capacity_warn_pct'];
        $pct = $used / $capacity * 100;
        return $pct >= 100 ? 'full' : ($pct >= $warnPct ? 'warn' : 'ok');
    }

    // ── ODP / ODC ───────────────────────────────────────────────────────────

    /** Port terpakai per ODP (jumlah pelanggan lintas perusahaan). @return array<int,int> */
    public static function odpUsage(): array
    {
        if (self::$usageMemo !== null) return self::$usageMemo;
        $used = [];
        foreach (self::connections() as $conn) {
            try {
                $rows = DB::connection($conn)->table('customers')->whereNotNull('odp_id')
                    ->where('status', '!=', 'inactive')
                    ->groupBy('odp_id')->selectRaw('odp_id, COUNT(*) AS n')->get();
            } catch (\Throwable $e) {
                Log::info("[Capacity] hitung port ODP di {$conn} gagal: " . $e->getMessage());
                continue;
            }
            foreach ($rows as $r) $used[(int) $r->odp_id] = ($used[(int) $r->odp_id] ?? 0) + (int) $r->n;
        }
        return self::$usageMemo = $used;
    }

    /** @return array<int, array> semua ODP aktif + keterisian, urut persen tertinggi. */
    public static function odps(): array
    {
        $warn = self::settings()['capacity_warn_pct'];
        $used = self::odpUsage();
        try {
            $rows = DB::connection(self::CONN)->table('odps')
                ->leftJoin('odcs', 'odcs.id', '=', 'odps.odc_id')
                ->leftJoin('zones', 'zones.id', '=', 'odps.zone_id')
                ->where('odps.is_active', 1)
                ->get(['odps.id', 'odps.name', 'odps.address', 'odps.latitude', 'odps.longitude', 'odps.capacity',
                       'odps.odc_id', 'odcs.name as odc_name', 'zones.name as zone_name']);
        } catch (\Throwable $e) {
            Log::info('[Capacity] baca ODP gagal: ' . $e->getMessage());
            return [];
        }
        $out = $rows->map(function ($o) use ($used, $warn) {
            $cap = (int) $o->capacity;
            $u = $used[(int) $o->id] ?? 0;
            return [
                'id'       => (int) $o->id,
                'name'     => $o->name,
                'address'  => $o->address,
                'lat'      => $o->latitude !== null ? (float) $o->latitude : null,
                'lng'      => $o->longitude !== null ? (float) $o->longitude : null,
                'odc_id'   => $o->odc_id ? (int) $o->odc_id : null,
                'odc'      => $o->odc_name,
                'zone'     => $o->zone_name,
                'capacity' => $cap,
                'used'     => $u,
                'free'     => $cap > 0 ? max(0, $cap - $u) : null,
                'pct'      => $cap > 0 ? round($u / $cap * 100, 1) : null,
                'level'    => self::level($u, $cap, $warn),
            ];
        })->all();
        usort($out, fn ($a, $b) => [($b['pct'] ?? -1), $a['name']] <=> [($a['pct'] ?? -1), $b['name']]);
        return $out;
    }

    /** @return array<int, array> semua ODC aktif: port terpakai = jumlah ODP aktif di bawahnya. */
    public static function odcs(): array
    {
        $warn = self::settings()['capacity_warn_pct'];
        $odps = self::odps();
        $byOdc = [];
        foreach ($odps as $o) {
            if (!$o['odc_id']) continue;
            $byOdc[$o['odc_id']]['odps'] = ($byOdc[$o['odc_id']]['odps'] ?? 0) + 1;
            $byOdc[$o['odc_id']]['customers'] = ($byOdc[$o['odc_id']]['customers'] ?? 0) + $o['used'];
            $byOdc[$o['odc_id']]['ports'] = ($byOdc[$o['odc_id']]['ports'] ?? 0) + $o['capacity'];
        }
        try {
            $rows = DB::connection(self::CONN)->table('odcs')->where('is_active', 1)
                ->get(['id', 'name', 'address', 'capacity']);
        } catch (\Throwable $e) {
            Log::info('[Capacity] baca ODC gagal: ' . $e->getMessage());
            return [];
        }
        $out = $rows->map(function ($c) use ($byOdc, $warn) {
            $cap = (int) $c->capacity;
            $u = (int) ($byOdc[(int) $c->id]['odps'] ?? 0);
            return [
                'id'        => (int) $c->id,
                'name'      => $c->name,
                'address'   => $c->address,
                'capacity'  => $cap,
                'used'      => $u,
                'free'      => $cap > 0 ? max(0, $cap - $u) : null,
                'pct'       => $cap > 0 ? round($u / $cap * 100, 1) : null,
                'level'     => self::level($u, $cap, $warn),
                'customers' => (int) ($byOdc[(int) $c->id]['customers'] ?? 0),
                'odp_ports' => (int) ($byOdc[(int) $c->id]['ports'] ?? 0),
            ];
        })->all();
        usort($out, fn ($a, $b) => [($b['pct'] ?? -1), $a['name']] <=> [($a['pct'] ?? -1), $b['name']]);
        return $out;
    }

    public static function summary(array $odps, array $odcs): array
    {
        $count = fn (array $list, string $lv) => count(array_filter($list, fn ($r) => $r['level'] === $lv));
        $ports = array_sum(array_map(fn ($o) => max(0, $o['capacity']), $odps));
        $used = array_sum(array_map(fn ($o) => $o['capacity'] > 0 ? min($o['used'], $o['capacity']) : 0, $odps));
        return [
            'odp_total' => count($odps),
            'odp_warn'  => $count($odps, 'warn'),
            'odp_full'  => $count($odps, 'full'),
            'odc_total' => count($odcs),
            'odc_warn'  => $count($odcs, 'warn'),
            'odc_full'  => $count($odcs, 'full'),
            'ports'     => $ports,
            'ports_used'=> $used,
            'ports_free'=> max(0, $ports - $used),
            'pct'       => $ports > 0 ? round($used / $ports * 100, 1) : null,
        ];
    }

    // ── Permintaan belum tercover ──────────────────────────────────────────

    /**
     * Titik permintaan (request pemasangan & calon pelanggan) yang belum tercover ODP ber-port kosong.
     * @return array<int, array{source:string,id:int,name:string,lat:float,lng:float,date:?string,reason:string,nearest_free:?array,nearest:?array}>
     */
    public static function uncoveredDemand(?array $odps = null): array
    {
        $odps ??= self::odps();
        $days = self::settings()['capacity_demand_days'];
        $since = now()->subDays($days);
        $points = [];

        try {
            $rows = DB::connection(self::CONN)->table('installation_requests')
                ->where('status', 'pending')->whereNotNull('maps_pin')->where('created_at', '>=', $since)
                ->orderByDesc('id')->limit(2000)->get(['id', 'name', 'maps_pin', 'created_at']);
            foreach ($rows as $r) {
                $pin = SignupService::parsePin($r->maps_pin);
                if (!$pin) continue;
                $points[] = ['source' => 'request', 'company' => null, 'id' => (int) $r->id, 'name' => $r->name,
                    'lat' => $pin[0], 'lng' => $pin[1], 'date' => $r->created_at];
            }
        } catch (\Throwable $e) {
            Log::info('[Capacity] baca installation_requests gagal: ' . $e->getMessage());
        }

        foreach (self::connections() as $conn) {
            try {
                $rows = DB::connection($conn)->table('prospect_customers')
                    ->whereIn('status', ['pending', 'approved', 'on_hold'])
                    ->whereNotNull('latitude')->whereNotNull('longitude')
                    ->where('latitude', '!=', 0)->where('created_at', '>=', $since)
                    ->orderByDesc('id')->limit(2000)->get(['id', 'name', 'latitude', 'longitude', 'created_at']);
            } catch (\Throwable $e) {
                Log::info("[Capacity] baca prospect_customers {$conn} gagal: " . $e->getMessage());
                continue;
            }
            foreach ($rows as $r) {
                $points[] = ['source' => 'prospect', 'company' => $conn, 'id' => (int) $r->id, 'name' => $r->name,
                    'lat' => (float) $r->latitude, 'lng' => (float) $r->longitude, 'date' => $r->created_at];
            }
        }

        $geo = array_values(array_filter($odps, fn ($o) => $o['lat'] !== null && $o['lng'] !== null && ($o['lat'] != 0 || $o['lng'] != 0)));
        $cover = CoverageService::COVERED_METERS;
        $out = [];
        foreach ($points as $p) {
            $nearest = null;
            $nearestFree = null;
            foreach ($geo as $o) {
                $d = self::distance($p['lat'], $p['lng'], $o['lat'], $o['lng']);
                if (!$nearest || $d < $nearest['distance']) $nearest = ['id' => $o['id'], 'name' => $o['name'], 'distance' => $d];
                $hasFree = $o['capacity'] <= 0 || ($o['free'] ?? 0) > 0;
                if ($hasFree && (!$nearestFree || $d < $nearestFree['distance'])) {
                    $nearestFree = ['id' => $o['id'], 'name' => $o['name'], 'distance' => $d];
                }
            }
            if ($nearestFree && $nearestFree['distance'] <= $cover) continue; // tercover
            $reason = ($nearest && $nearest['distance'] <= $cover) ? 'full' : 'far';
            $out[] = $p + [
                'reason'       => $reason,
                'nearest'      => $nearest ? ['name' => $nearest['name'], 'distance' => (int) round($nearest['distance'])] : null,
                'nearest_free' => $nearestFree ? ['name' => $nearestFree['name'], 'distance' => (int) round($nearestFree['distance'])] : null,
            ];
        }
        return $out;
    }

    /**
     * Petunjuk ekspansi: permintaan belum tercover dikelompokkan per kotak ±500 m.
     * @return array<int, array{lat:float,lng:float,count:int,full:int,far:int,hint:string,nearest:?array,maps:string,items:array}>
     */
    public static function expansionHints(array $uncovered, int $limit = 50): array
    {
        $cells = [];
        foreach ($uncovered as $p) {
            $k = (int) floor($p['lat'] / self::GRID_DEG) . ':' . (int) floor($p['lng'] / self::GRID_DEG);
            $cells[$k][] = $p;
        }
        $out = [];
        foreach ($cells as $items) {
            $n = count($items);
            $lat = round(array_sum(array_column($items, 'lat')) / $n, 6);
            $lng = round(array_sum(array_column($items, 'lng')) / $n, 6);
            $full = count(array_filter($items, fn ($i) => $i['reason'] === 'full'));
            $nearest = collect($items)->pluck('nearest')->filter()->sortBy('distance')->first();
            $hint = $full >= $n - $full && $nearest
                ? "ODP {$nearest['name']} di dekatnya penuh — tambah splitter/port atau pasang ODP baru di sekitar titik ini."
                : 'Belum ada ODP ber-port kosong dalam ' . CoverageService::COVERED_METERS . ' m — pertimbangkan perluasan jaringan / ODP baru di titik ini.';
            $out[] = [
                'lat' => $lat, 'lng' => $lng, 'count' => $n, 'full' => $full, 'far' => $n - $full,
                'hint' => $hint, 'nearest' => $nearest,
                'maps' => 'https://maps.google.com/?q=' . $lat . ',' . $lng,
                'items' => array_slice($items, 0, 20),
            ];
        }
        usort($out, fn ($a, $b) => $b['count'] <=> $a['count']);
        return array_slice($out, 0, $limit);
    }

    /** Jarak haversine (meter). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($a)));
    }

    // ── Notifikasi staf (perubahan level) ──────────────────────────────────

    /**
     * Bandingkan level ODP/ODC dengan tanda terakhir (capacity_alert_marks); kirim satu notifikasi
     * ringkas bila ada yang NAIK level (aman → hampir penuh → penuh). Turun ke aman = tanda dihapus
     * (tanpa notifikasi). Mengembalikan jumlah temuan baru & notifikasi terkirim.
     * @return array{raised:int, cleared:int, users:int}
     */
    public static function runAlerts(bool $dry = false): array
    {
        $res = ['raised' => 0, 'cleared' => 0, 'users' => 0];
        if (!self::ready()) return $res;
        self::flush();

        $current = [];
        foreach (['odp' => self::odps(), 'odc' => self::odcs()] as $kind => $list) {
            foreach ($list as $r) $current[$kind . ':' . $r['id']] = ['kind' => $kind, 'row' => $r];
        }
        $marks = DB::connection(self::CONN)->table('capacity_alert_marks')->get()
            ->keyBy(fn ($m) => $m->kind . ':' . $m->ref_id);

        $raised = [];
        $now = now();
        foreach ($current as $key => $c) {
            $lv = $c['row']['level'];
            $mark = $marks[$key] ?? null;
            if (!in_array($lv, ['warn', 'full'], true)) {
                if ($mark) {
                    $res['cleared']++;
                    if (!$dry) DB::connection(self::CONN)->table('capacity_alert_marks')->where('id', $mark->id)->delete();
                }
                continue;
            }
            $prevRank = $mark ? (self::LEVELS[$mark->level]['rank'] ?? 0) : 0;
            if (self::LEVELS[$lv]['rank'] > $prevRank) {
                $raised[] = $c;
                if (!$dry) {
                    DB::connection(self::CONN)->table('capacity_alert_marks')->updateOrInsert(
                        ['kind' => $c['kind'], 'ref_id' => $c['row']['id']],
                        ['level' => $lv, 'notified_at' => $now, 'updated_at' => $now, 'created_at' => $mark->created_at ?? $now]
                    );
                }
            } elseif ($mark && $mark->level !== $lv && !$dry) {
                // turun dari penuh ke hampir penuh: perbarui tanda tanpa notifikasi
                DB::connection(self::CONN)->table('capacity_alert_marks')->where('id', $mark->id)->update(['level' => $lv, 'updated_at' => $now]);
            }
        }
        // ODP/ODC yang sudah dihapus/nonaktif → bersihkan tanda.
        foreach ($marks as $key => $m) {
            if (!isset($current[$key])) {
                $res['cleared']++;
                if (!$dry) DB::connection(self::CONN)->table('capacity_alert_marks')->where('id', $m->id)->delete();
            }
        }

        $res['raised'] = count($raised);
        if (!$raised || $dry) return $res;

        $lines = array_map(function ($c) {
            $r = $c['row'];
            return '- ' . strtoupper($c['kind']) . " {$r['name']}: {$r['used']}/{$r['capacity']} port ("
                . self::LEVELS[$r['level']]['label'] . ')';
        }, array_slice($raised, 0, 10));
        if (count($raised) > 10) $lines[] = '- dan ' . (count($raised) - 10) . ' lainnya';
        $title = 'Kapasitas jaringan: ' . count($raised) . ' ODP/ODC hampir penuh/penuh';
        $url = Route::has('capacity.index') ? route('capacity.index') : null;

        foreach (self::staffIds() as $uid) {
            try {
                $n = new StaffNotification();
                $n->setConnection(self::CONN);
                $n->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => mb_substr($title, 0, 190),
                    'body' => mb_substr(implode("\n", $lines), 0, 500), 'url' => $url])->save();
                $res['users']++;
            } catch (\Throwable $e) {
                Log::info('[Capacity] notifikasi staf gagal: ' . $e->getMessage());
            }
        }
        return $res;
    }

    /** User aktif ber-izin Kapasitas Jaringan / ODP + Administrator (RBAC di mysql). */
    public static function staffIds(): array
    {
        $ids = [];
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            foreach ([self::PERMISSION, 'odps.index'] as $perm) {
                try {
                    $ids = array_merge($ids, User::permission($perm)->where('is_active', true)->pluck('id')->all());
                } catch (\Throwable) {}
            }
            try {
                $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all());
            } catch (\Throwable) {}
        } finally {
            DB::setDefaultConnection($original);
        }
        return array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 300);
    }
}
