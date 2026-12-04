<?php

namespace App\Support\Features\GeoInsight;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CoverageService;
use App\Support\Features\Capacity\Capacity;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * PETA SEBARAN & HEATMAP — sebaran pelanggan, pendapatan, tunggakan, gangguan, permintaan belum tercover
 * dan cakupan ODP. Baca-saja (permission geo-insight.index), tanpa saklar setting.
 *
 * Koneksi = perusahaan aktif (koneksi DB default request). ODP & permintaan memakai sumber Kapasitas Jaringan
 * (odps SHARED di mysql; permintaan: installation_requests + prospect_customers perusahaan aktif).
 *
 * PRIVASI: data peta dikirim sebagai SEL GRID (kotak ± cell_m meter, titik = TENGAH kotak, bukan rata-rata
 * titik pelanggan) berisi jumlah & total saja — tanpa nama/HP/ID pelanggan. Sel berisi < K_MIN pelanggan
 * menyembunyikan nominal & jumlah penunggak (bisa menunjuk satu rumah), kecuali untuk user ber-izin
 * customers.index (yang memang boleh melihat data per pelanggan). Marker per pelanggan hanya lewat
 * customerPoints() untuk user ber-izin customers.index. Nominal disensor untuk user hidesNominal().
 */
final class GeoInsight
{
    public const PERMISSION = 'geo-insight.index';
    public const CUSTOMER_PERMISSION = 'customers.index';

    public const LAYERS = [
        'customers' => 'Pelanggan Aktif',
        'revenue'   => 'Pendapatan Periode',
        'arrears'   => 'Tunggakan',
        'tickets'   => 'Gangguan 30 Hari',
        'demand'    => 'Permintaan Belum Tercover',
    ];

    /** Metrik sel per lapisan (kunci di data sel). */
    public const LAYER_METRIC = [
        'customers' => 'customers',
        'revenue'   => 'revenue',
        'arrears'   => 'arrears',
        'tickets'   => 'tickets',
        'demand'    => 'demand',
    ];

    public const CELL_SIZES = [250 => '250 m', 500 => '500 m', 1000 => '1 km', 2000 => '2 km', 5000 => '5 km'];
    public const DEFAULT_CELL = 500;

    /** Ambang anonimitas sel: < K_MIN pelanggan → nominal & jumlah penunggak disembunyikan. */
    public const K_MIN = 3;
    public const TICKET_DAYS = 30;
    public const MAX_CUSTOMER_POINTS = 3000;
    private const M_PER_DEG = 111320.0;
    private const OUTSTANDING = ['unpaid', 'partial', 'overdue'];
    public const NO_ZONE = 0;
    public const NO_ZONE_LABEL = 'Tanpa area';

    // ── Filter & periode ─────────────────────────────────────────────────────

    /** Normalisasi filter dari input request / f[] aplikasi. */
    public static function filters(array $in): array
    {
        $int = fn ($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
        $cell = (int) ($in['cell'] ?? self::DEFAULT_CELL);
        return [
            'zone_id'     => $int($in['zone_id'] ?? null),
            'regional_id' => $int($in['regional_id'] ?? null),
            'package_id'  => $int($in['package_id'] ?? null),
            'period'      => self::normalizePeriod($in['period'] ?? null),
            'cell'        => array_key_exists($cell, self::CELL_SIZES) ? $cell : self::DEFAULT_CELL,
        ];
    }

    public static function normalizePeriod(mixed $period): string
    {
        $p = trim((string) $period);
        if (preg_match('/^(\d{4})-(\d{2})$/', $p, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2000) {
            return $p;
        }
        return now()->format('Y-m');
    }

    /** @return array{0:Carbon,1:Carbon} awal & akhir bulan periode */
    public static function periodRange(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d H:i:s', self::normalizePeriod($period) . '-01 00:00:00')->startOfMonth();
        return [$start, $start->copy()->endOfMonth()];
    }

    public static function periodLabel(string $period): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->locale('id')->isoFormat('MMMM YYYY');
        } catch (\Throwable) {
            return $period;
        }
    }

    /** @return array<string,string> 12 bulan terakhir (terbaru dulu) */
    public static function periodOptions(int $months = 12): array
    {
        $out = [];
        $m = now()->startOfMonth();
        for ($i = 0; $i < $months; $i++) {
            $p = $m->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $out[$p] = self::periodLabel($p);
        }
        return $out;
    }

    /** Jendela tiket gangguan: TICKET_DAYS hari yang berakhir di akhir periode (atau sekarang bila lebih awal). */
    public static function ticketWindow(string $period): array
    {
        [, $end] = self::periodRange($period);
        $to = $end->lessThan(now()) ? $end : now();
        return [$to->copy()->subDays(self::TICKET_DAYS), $to];
    }

    // ── Hak akses ────────────────────────────────────────────────────────────

    /** Boleh melihat data per pelanggan (marker individual, nominal sel kecil)? */
    public static function canSeeCustomers(?User $user): bool
    {
        if (!$user) return false;
        try {
            return StaffApiController::canMenu($user, self::CUSTOMER_PERMISSION);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function hidesMoney(?User $user): bool
    {
        return $user && method_exists($user, 'hidesNominal') && $user->hidesNominal();
    }

    /** Nama perusahaan aktif (null di mode satu perusahaan). */
    public static function companyLabel(): ?string
    {
        if (CompanyContext::singleCompany()) return null;
        try {
            $cid = DB::getDefaultConnection() === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
            return CompanyContext::nameFor($cid);
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Grid ─────────────────────────────────────────────────────────────────

    public static function cellDeg(int $meters): float
    {
        return $meters / self::M_PER_DEG;
    }

    /** Koordinat valid → [lat, lng] float, selain itu null. */
    public static function coord(mixed $lat, mixed $lng): ?array
    {
        if ($lat === null || $lng === null || $lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) return null;
        $lat = (float) $lat;
        $lng = (float) $lng;
        if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) return null;
        return [$lat, $lng];
    }

    public static function cellKey(float $lat, float $lng, float $deg): string
    {
        return (int) floor($lat / $deg) . ':' . (int) floor($lng / $deg);
    }

    private static function emptyCell(string $key): array
    {
        [$i, $j] = array_map('intval', explode(':', $key));
        return ['i' => $i, 'j' => $j, 'all' => 0, 'customers' => 0, 'revenue' => 0.0, 'arrears' => 0.0,
            'arrears_customers' => 0, 'tickets' => 0, 'demand' => 0];
    }

    // ── Sumber data ──────────────────────────────────────────────────────────

    /** Query pelanggan (koneksi aktif) dengan filter area/regional/paket. */
    public static function customerQuery(array $f): Builder
    {
        $q = DB::table('customers as c');
        if ($f['zone_id']) $q->where('c.zone_id', $f['zone_id']);
        if ($f['package_id']) $q->where('c.package_id', $f['package_id']);
        if ($f['regional_id']) {
            $rid = $f['regional_id'];
            if (Schema::hasColumn('customers', 'regional_id')) {
                $q->where('c.regional_id', $rid);
            } else {
                $q->whereIn('c.zone_id', fn ($s) => $s->from('zones')->select('id')->where('regional_id', $rid));
            }
        }
        return $q;
    }

    /**
     * Agregasi lengkap: sel grid + baris per area + total + ODP.
     * @return array{cells: array<string,array>, areas: array<int,array>, totals: array, odps: array, cell_m:int, deg:float}
     */
    public static function build(array $f): array
    {
        $deg = self::cellDeg($f['cell']);
        $cells = [];
        $zoneOf = [];   // customer id => zone id (0 = tanpa area)
        $cellOf = [];   // customer id => cell key (hanya ber-koordinat)
        $areas = [];
        $area = function (int $zid) use (&$areas) {
            if (!isset($areas[$zid])) {
                $areas[$zid] = ['zone_id' => $zid, 'customers_total' => 0, 'customers' => 0, 'with_coords' => 0,
                    'revenue' => 0.0, 'arrears' => 0.0, 'arrears_customers' => 0, 'tickets' => 0];
            }
        };

        // 1. Pelanggan (semua status kecuali off permanen dihitung "total"; aktif = status active).
        self::customerQuery($f)
            ->select(['c.id', 'c.zone_id', 'c.status', 'c.latitude', 'c.longitude'])
            ->orderBy('c.id')
            ->chunk(5000, function ($rows) use (&$cells, &$zoneOf, &$cellOf, &$areas, $area, $deg) {
                foreach ($rows as $r) {
                    $id = (int) $r->id;
                    $zid = (int) ($r->zone_id ?? 0);
                    $zoneOf[$id] = $zid;
                    $area($zid);
                    $active = $r->status === 'active';
                    if ($r->status !== 'inactive') $areas[$zid]['customers_total']++;
                    if ($active) $areas[$zid]['customers']++;
                    $c = self::coord($r->latitude, $r->longitude);
                    if (!$c) continue;
                    $areas[$zid]['with_coords']++;
                    $k = self::cellKey($c[0], $c[1], $deg);
                    $cellOf[$id] = $k;
                    $cells[$k] ??= self::emptyCell($k);
                    if ($r->status !== 'inactive') $cells[$k]['all']++;
                    if ($active) $cells[$k]['customers']++;
                }
            });

        // 2. Pendapatan = pembayaran diterima di periode (sama dengan Laba per POP: COALESCE(paid_at, created_at)).
        [$start, $end] = self::periodRange($f['period']);
        try {
            DB::table('payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')
                ->whereRaw('COALESCE(p.paid_at, p.created_at) BETWEEN ? AND ?', [$start->toDateTimeString(), $end->toDateTimeString()])
                ->where('p.amount', '>', 0)
                ->select(['p.id', 'p.amount', 'i.customer_id'])->orderBy('p.id')
                ->chunk(5000, function ($rows) use (&$cells, &$areas, $zoneOf, $cellOf) {
                    foreach ($rows as $r) {
                        $cid = (int) $r->customer_id;
                        if (!array_key_exists($cid, $zoneOf)) continue; // di luar filter
                        $amt = (float) $r->amount;
                        $areas[$zoneOf[$cid]]['revenue'] += $amt;
                        if (isset($cellOf[$cid])) $cells[$cellOf[$cid]]['revenue'] += $amt;
                    }
                });
        } catch (\Throwable $e) {
            Log::info('[GeoInsight] pendapatan gagal: ' . $e->getMessage());
        }

        // 3. Tunggakan = sisa tagihan belum lunas yang sudah jatuh tempo (s.d. periode terpilih), keadaan sekarang.
        $owed = [];
        try {
            DB::table('invoices')->whereIn('status', self::OUTSTANDING)
                ->where('due_date', '<', now()->toDateString())
                ->where('period_start', '<=', $end->toDateString())
                ->select(['id', 'customer_id', 'total_amount', 'paid_amount'])->orderBy('id')
                ->chunk(5000, function ($rows) use (&$owed, $zoneOf) {
                    foreach ($rows as $r) {
                        $cid = (int) $r->customer_id;
                        if (!array_key_exists($cid, $zoneOf)) continue;
                        $rest = max(0.0, (float) $r->total_amount - (float) $r->paid_amount);
                        if ($rest <= 0) continue;
                        $owed[$cid] = ($owed[$cid] ?? 0.0) + $rest;
                    }
                });
        } catch (\Throwable $e) {
            Log::info('[GeoInsight] tunggakan gagal: ' . $e->getMessage());
        }
        foreach ($owed as $cid => $amt) {
            $areas[$zoneOf[$cid]]['arrears'] += $amt;
            $areas[$zoneOf[$cid]]['arrears_customers']++;
            if (isset($cellOf[$cid])) {
                $cells[$cellOf[$cid]]['arrears'] += $amt;
                $cells[$cellOf[$cid]]['arrears_customers']++;
            }
        }

        // 4. Tiket gangguan TICKET_DAYS hari.
        [$tFrom, $tTo] = self::ticketWindow($f['period']);
        try {
            $tq = DB::table('tickets')->whereNotNull('customer_id')
                ->whereBetween('created_at', [$tFrom->toDateTimeString(), $tTo->toDateTimeString()]);
            if (Schema::hasColumn('tickets', 'type')) $tq->where('type', 'gangguan');
            $tq->select(['id', 'customer_id'])->orderBy('id')
                ->chunk(5000, function ($rows) use (&$cells, &$areas, $zoneOf, $cellOf) {
                    foreach ($rows as $r) {
                        $cid = (int) $r->customer_id;
                        if (!array_key_exists($cid, $zoneOf)) continue;
                        $areas[$zoneOf[$cid]]['tickets']++;
                        if (isset($cellOf[$cid])) $cells[$cellOf[$cid]]['tickets']++;
                    }
                });
        } catch (\Throwable $e) {
            Log::info('[GeoInsight] tiket gagal: ' . $e->getMessage());
        }

        // 5. Permintaan belum tercover (Kapasitas Jaringan) — perusahaan aktif + request pemasangan (bersama).
        $odps = [];
        try {
            Capacity::flush();
            $odps = Capacity::odps();
            $conn = DB::getDefaultConnection();
            foreach (Capacity::uncoveredDemand($odps) as $p) {
                if ($p['source'] === 'prospect' && $p['company'] !== $conn) continue;
                $c = self::coord($p['lat'], $p['lng']);
                if (!$c) continue;
                $k = self::cellKey($c[0], $c[1], $deg);
                $cells[$k] ??= self::emptyCell($k);
                $cells[$k]['demand']++;
            }
        } catch (\Throwable $e) {
            Log::info('[GeoInsight] permintaan/ODP gagal: ' . $e->getMessage());
        }

        // 6. ODP: cakupan + port per area (dicocokkan per NAMA zona — odps & zones ODP di mysql).
        $zoneNames = self::zoneNames();
        $selectedZone = $f['zone_id'] ? mb_strtolower(trim((string) ($zoneNames[$f['zone_id']] ?? ''))) : null;
        $portsByName = [];
        $odpOut = [];
        foreach ($odps as $o) {
            $zn = mb_strtolower(trim((string) ($o['zone'] ?? '')));
            if ($selectedZone !== null && $zn !== $selectedZone) continue;
            $portsByName[$zn]['ports'] = ($portsByName[$zn]['ports'] ?? 0) + max(0, (int) $o['capacity']);
            $portsByName[$zn]['used'] = ($portsByName[$zn]['used'] ?? 0) + (int) $o['used'];
            $portsByName[$zn]['odps'] = ($portsByName[$zn]['odps'] ?? 0) + 1;
            $c = self::coord($o['lat'], $o['lng']);
            if (!$c) continue;
            $odpOut[] = ['lat' => round($c[0], 6), 'lng' => round($c[1], 6), 'name' => $o['name'], 'capacity' => (int) $o['capacity'],
                'used' => (int) $o['used'], 'free' => $o['free'], 'level' => $o['level']];
        }

        // Baris area.
        $rows = [];
        foreach ($areas as $zid => $a) {
            $name = $zid === self::NO_ZONE ? self::NO_ZONE_LABEL : ($zoneNames[$zid] ?? ('Area #' . $zid));
            $pk = $zid === self::NO_ZONE ? '' : mb_strtolower(trim((string) $name));
            $rows[] = self::areaRow($a + ['name' => $name] + self::portsOf($portsByName, $pk));
        }
        // Area yang punya ODP tapi belum ada pelanggan (tanpa filter paket).
        if (!$f['package_id'] && !$f['regional_id']) {
            $seen = array_map(fn ($r) => mb_strtolower(trim((string) $r['name'])), $rows);
            foreach ($zoneNames as $zid => $name) {
                if ($f['zone_id'] && $zid !== $f['zone_id']) continue;
                $pk = mb_strtolower(trim((string) $name));
                if (in_array($pk, $seen, true) || !isset($portsByName[$pk])) continue;
                $seen[] = $pk;
                $rows[] = self::areaRow(['zone_id' => $zid, 'name' => $name, 'customers_total' => 0, 'customers' => 0, 'with_coords' => 0,
                    'revenue' => 0.0, 'arrears' => 0.0, 'arrears_customers' => 0, 'tickets' => 0] + self::portsOf($portsByName, $pk));
            }
        }
        usort($rows, fn ($a, $b) => [$a['zone_id'] === self::NO_ZONE, -$a['customers'], $a['name']]
            <=> [$b['zone_id'] === self::NO_ZONE, -$b['customers'], $b['name']]);

        $sum = fn (string $k) => array_sum(array_column($rows, $k));
        $totals = self::areaRow(['zone_id' => -1, 'name' => 'Total',
            'customers_total' => $sum('customers_total'), 'customers' => $sum('customers'), 'with_coords' => $sum('with_coords'),
            'revenue' => (float) $sum('revenue'), 'arrears' => (float) $sum('arrears'), 'arrears_customers' => $sum('arrears_customers'),
            'tickets' => $sum('tickets'), 'odps' => $sum('odps'), 'ports' => $sum('ports'), 'ports_used' => $sum('ports_used')]);
        $totals['demand'] = array_sum(array_column($cells, 'demand'));

        return ['cells' => $cells, 'areas' => $rows, 'totals' => $totals, 'odps' => $odpOut,
            'cell_m' => $f['cell'], 'deg' => $deg, 'ticket_window' => [$tFrom, $tTo]];
    }

    private static function portsOf(array $byName, string $key): array
    {
        return ['odps' => (int) ($byName[$key]['odps'] ?? 0), 'ports' => (int) ($byName[$key]['ports'] ?? 0),
            'ports_used' => (int) ($byName[$key]['used'] ?? 0)];
    }

    private static function areaRow(array $a): array
    {
        $pct = fn ($n, $d) => $d > 0 ? round($n / $d * 100, 1) : null;
        $a['revenue'] = round((float) $a['revenue'], 2);
        $a['arrears'] = round((float) $a['arrears'], 2);
        $a['penetration_pct'] = $pct($a['customers'], $a['ports']);
        $a['arrears_pct'] = $pct($a['arrears_customers'], $a['customers_total']);
        $a['tickets_per_100'] = $a['customers'] > 0 ? round($a['tickets'] / $a['customers'] * 100, 1) : null;
        return $a;
    }

    /** @return array<int,string> id => nama zona (koneksi aktif) */
    public static function zoneNames(): array
    {
        try {
            return DB::table('zones')->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ── Penyajian (privasi) ──────────────────────────────────────────────────

    /**
     * Sel untuk dikirim ke peta/ekspor: titik tengah + batas kotak + metrik. Tanpa identitas pelanggan.
     * $full = user ber-izin customers.index (sel kecil tidak disamarkan); $hideMoney = sensor nominal.
     * @return array<int, array>
     */
    public static function presentCells(array $cells, float $deg, bool $full, bool $hideMoney): array
    {
        $out = [];
        foreach ($cells as $c) {
            $s = $c['i'] * $deg;
            $w = $c['j'] * $deg;
            $small = !$full && $c['all'] < self::K_MIN;
            $out[] = [
                'lat'               => round($s + $deg / 2, 6),
                'lng'               => round($w + $deg / 2, 6),
                'bounds'            => [[round($s, 6), round($w, 6)], [round($s + $deg, 6), round($w + $deg, 6)]],
                'customers'         => (int) $c['customers'],
                'tickets'           => (int) $c['tickets'],
                'demand'            => (int) $c['demand'],
                'revenue'           => ($small || $hideMoney) ? null : round($c['revenue'], 2),
                'arrears'           => ($small || $hideMoney) ? null : round($c['arrears'], 2),
                'arrears_customers' => $small ? null : (int) $c['arrears_customers'],
                'masked'            => $small && ($c['revenue'] > 0 || $c['arrears'] > 0 || $c['arrears_customers'] > 0),
            ];
        }
        return $out;
    }

    /**
     * Titik pelanggan individual (HANYA untuk user ber-izin customers.index — dicek pemanggil).
     * @return array{points: array<int,array>, total:int, limited:bool}
     */
    public static function customerPoints(array $f): array
    {
        $q = self::customerQuery($f)->whereNotNull('c.latitude')->whereNotNull('c.longitude')->where('c.status', '!=', 'inactive');
        $total = (clone $q)->count();
        $rows = $q->leftJoin('packages as pk', 'pk.id', '=', 'c.package_id')
            ->orderBy('c.id')->limit(self::MAX_CUSTOMER_POINTS)
            ->get(['c.id', 'c.customer_id', 'c.name', 'c.status', 'c.latitude', 'c.longitude', 'pk.name as package']);
        $points = [];
        foreach ($rows as $r) {
            $c = self::coord($r->latitude, $r->longitude);
            if (!$c) continue;
            $points[] = ['id' => (int) $r->id, 'code' => $r->customer_id, 'name' => $r->name, 'status' => $r->status,
                'package' => $r->package, 'lat' => round($c[0], 7), 'lng' => round($c[1], 7)];
        }
        return ['points' => $points, 'total' => $total, 'limited' => $total > self::MAX_CUSTOMER_POINTS];
    }

    public static function coverMeters(): int
    {
        return CoverageService::COVERED_METERS;
    }

    public static function rp(float|int|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }
}
