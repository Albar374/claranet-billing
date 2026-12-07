<?php

namespace App\Support\Features\Iot\Energy;

use App\Models\HrOfficeLocation;
use App\Models\IotDevice;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Pop;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL PERANGKAT IoT — ENERGI & BIAYA LISTRIK PER POP (/iot/energi, permission iot.index; kelola = iot.index.edit).
 *
 * kWh harian per perangkat (tabel iot_energy_daily, koneksi DB aktif = perusahaan aktif):
 *  1. Counter energy_kwh: selisih nilai sepanjang hari (+ nilai terakhir sebelum 00:00 sebagai titik awal), counter
 *     yang turun = reset (EnergyMath::counterDelta). Sumber: iot_readings mentah; bila mentah sudah terhapus
 *     (retensi iot_raw_days) → iot_readings_hourly kolom `last`.
 *     Mode per perangkat capabilities['energy_mode']: counter (default) | increment (tiap bacaan = tambahan, dijumlah;
 *     mis. DP add_ele Tuya) | power (langsung integrasi daya).
 *  2. Tanpa counter (≤ 1 titik): integrasi daya `power` (W) — mentah: tiap sampel berlaku s.d. sampel berikutnya maks
 *     MAX_GAP detik; per jam: avg × 1 jam.
 * Biaya = kWh × tarif lokasi (iot_energy_tariffs) atau tarif umum (setting iot_energy_tariff, default 1444.70 Rp/kWh).
 * Perangkat ber-energy_exclude = 1 tetap dihitung tapi tidak ikut laporan / posting (mencegah hitung ganda).
 *
 * Posting ke Laba per POP (setting iot_energy_post_profit, default 0): satu item biaya per POP/ODC per bulan di
 * profit_cost_items (kategori listrik, sumber "fixed", masa berlaku = bulan itu, source_text = "iot-energy:YYYY-MM"
 * sebagai kunci idempoten) — tanpa mengubah layanan Laba per POP.
 *
 * Saklar: mengikuti iot_enabled (Iot::enabled). Halaman tetap bisa dibuka untuk persiapan (tarif).
 */
final class Energy
{
    public const PERMISSION = 'iot.index';
    public const PERMISSION_EDIT = 'iot.index.edit';

    public const DEFAULT_TARIFF = '1444.70';
    public const MAX_GAP = 1200;          // detik — sampel daya dianggap berlaku maks 20 menit
    public const BASELINE_HOURS = 36;     // cari titik awal counter maks 36 jam sebelum 00:00
    public const TREND_MONTHS = 12;
    public const MAX_RANGE_DAYS = 400;
    public const PROFIT_MARKER = 'iot-energy:';
    public const PROFIT_SCOPES = ['pop', 'odc'];   // dimensi Laba per POP/Area yang punya lokasi perangkat

    /** capabilities['energy_mode']: counter = counter kumulatif (selisih + reset), increment = tiap bacaan tambahan, power = integrasi W */
    public const ENERGY_MODES = ['counter', 'increment', 'power'];
    public const METHOD_LABELS = ['counter' => 'Counter kWh', 'increment' => 'Penambahan kWh', 'power' => 'Integrasi daya'];

    public const LOCATION_TYPES = [
        'pop'      => 'POP',
        'odc'      => 'ODC',
        'odp'      => 'ODP',
        'office'   => 'Kantor',
        'customer' => 'Pelanggan',
        'other'    => 'Lainnya',
    ];
    public const NO_LOCATION = 'Tanpa lokasi';

    /** @var array<string,bool> */
    private static array $ready = [];
    /** @var array<string, array<string,float>> tarif lokasi per koneksi */
    private static array $tariffs = [];
    /** @var array<string,bool> */
    private static array $columns = [];

    // ── Saklar & pengaturan ──────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            $on = class_exists(Iot::class) && method_exists(Iot::class, 'enabled')
                ? Iot::enabled()
                : (string) setting('iot_enabled', '0') === '1';
            return $on && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('iot_energy_daily') && $s->hasTable('iot_energy_tariffs') && $s->hasTable('iot_devices');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function defaultTariff(): float
    {
        return max(0.0, round((float) setting('iot_energy_tariff', self::DEFAULT_TARIFF), 2));
    }

    public static function postProfitEnabled(): bool
    {
        return (string) setting('iot_energy_post_profit', '0') === '1';
    }

    public static function flush(): void
    {
        self::$tariffs = [];
        self::$columns = [];
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    public static function kwh(float|int|string|null $v): string
    {
        return number_format((float) $v, 2, ',', '.') . ' kWh';
    }

    private static function hasColumn(string $table, string $col): bool
    {
        $k = DB::getDefaultConnection() . "|{$table}.{$col}";
        if (!array_key_exists($k, self::$columns)) {
            try {
                self::$columns[$k] = Schema::hasColumn($table, $col);
            } catch (\Throwable) {
                self::$columns[$k] = false;
            }
        }
        return self::$columns[$k];
    }

    // ── Periode ──────────────────────────────────────────────────────────────
    public static function normalizePeriod(?string $period): string
    {
        $period = trim((string) $period);
        if (preg_match('/^(\d{4})-(\d{2})$/', $period, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2000) {
            return $period;
        }
        return now()->format('Y-m');
    }

    /** @return array{0: Carbon, 1: Carbon} tanggal awal & akhir bulan */
    public static function periodRange(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfDay();
        return [$start, $start->copy()->endOfMonth()->startOfDay()];
    }

    public static function periodLabel(string $period): string
    {
        return Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->locale('id')->isoFormat('MMMM YYYY');
    }

    /** @return array<string,string> 12 bulan terakhir (baru → lama) */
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

    // ── Lokasi ───────────────────────────────────────────────────────────────
    public static function normalizeLocationType(?string $type): ?string
    {
        $type = (string) $type;
        return array_key_exists($type, self::LOCATION_TYPES) ? $type : null;
    }

    /**
     * Nama lokasi per tipe. @param int[] $ids @return array<int,string>
     */
    public static function locationNames(string $type, array $ids = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        try {
            $q = match ($type) {
                'pop'      => Pop::query(),
                'odc'      => Odc::query(),
                'odp'      => Odp::query(),
                'office'   => class_exists(HrOfficeLocation::class) ? HrOfficeLocation::query() : null,
                'customer' => DB::table('customers'),
                default    => null,
            };
            if (!$q) return [];
            if ($ids) $q->whereIn('id', $ids);
            else $q->limit(2000);
            return $q->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($v, $k) => [(int) $k => (string) $v])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function locationLabel(?string $type, ?int $id, ?array $names = null): string
    {
        if (!$type || !isset(self::LOCATION_TYPES[$type])) return self::NO_LOCATION;
        $name = $id ? ($names[$id] ?? (self::locationNames($type, [$id])[$id] ?? null)) : null;
        return self::LOCATION_TYPES[$type] . ' ' . ($name ?? ($id ? '#' . $id : ''));
    }

    // ── Tarif ────────────────────────────────────────────────────────────────
    /** @return array<string,float> "type:id" => Rp/kWh */
    public static function tariffOverrides(): array
    {
        $conn = DB::getDefaultConnection();
        if (isset(self::$tariffs[$conn])) return self::$tariffs[$conn];
        $out = [];
        try {
            if (Schema::hasTable('iot_energy_tariffs')) {
                foreach (DB::table('iot_energy_tariffs')->get(['location_type', 'location_id', 'tariff']) as $r) {
                    $out[$r->location_type . ':' . (int) $r->location_id] = round((float) $r->tariff, 2);
                }
            }
        } catch (\Throwable) {
            // tabel belum siap
        }
        return self::$tariffs[$conn] = $out;
    }

    public static function tariffFor(?string $type, ?int $id): float
    {
        if ($type && $id) {
            $o = self::tariffOverrides()[$type . ':' . $id] ?? null;
            if ($o !== null) return $o;
        }
        return self::defaultTariff();
    }

    /** Simpan / ubah tarif khusus lokasi. */
    public static function setTariff(string $type, int $id, float $tariff, ?string $notes = null): void
    {
        $type = self::normalizeLocationType($type) ?? throw new \InvalidArgumentException('Jenis lokasi tidak dikenal.');
        if ($id <= 0) throw new \InvalidArgumentException('Lokasi wajib dipilih.');
        DB::table('iot_energy_tariffs')->updateOrInsert(
            ['location_type' => $type, 'location_id' => $id],
            ['tariff' => round(max(0.0, $tariff), 2), 'notes' => $notes !== null ? mb_substr(trim($notes), 0, 191) : null, 'updated_at' => now(), 'created_at' => now()]
        );
        self::flush();
    }

    /** @return array<int, array{id:int, type:string, location_id:int, label:string, tariff:float, notes:?string}> */
    public static function tariffList(): array
    {
        if (!Schema::hasTable('iot_energy_tariffs')) return [];
        $rows = DB::table('iot_energy_tariffs')->orderBy('location_type')->orderBy('location_id')->get();
        $names = [];
        foreach ($rows->groupBy('location_type') as $type => $g) {
            $names[$type] = self::locationNames((string) $type, $g->pluck('location_id')->all());
        }
        return $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'type' => (string) $r->location_type, 'location_id' => (int) $r->location_id,
            'label' => self::locationLabel($r->location_type, (int) $r->location_id, $names[$r->location_type] ?? []),
            'tariff' => (float) $r->tariff, 'notes' => $r->notes,
        ])->all();
    }

    // ── Perangkat dikecualikan ───────────────────────────────────────────────
    /** @return int[] */
    public static function excludedIds(): array
    {
        if (!self::hasColumn('iot_devices', 'energy_exclude')) return [];
        try {
            return DB::table('iot_devices')->where('energy_exclude', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function setExcluded(int $deviceId, bool $exclude): bool
    {
        if (!self::hasColumn('iot_devices', 'energy_exclude')) return false;
        return DB::table('iot_devices')->where('id', $deviceId)->update(['energy_exclude' => $exclude, 'updated_at' => now()]) > 0;
    }

    // ── Perhitungan harian ───────────────────────────────────────────────────
    private static function ts(Carbon $c): string
    {
        return $c->format('Y-m-d H:i:s');
    }

    /** Perangkat yang punya data energy_kwh / power pada hari tsb. @return int[] */
    public static function candidateDevices(Carbon $date): array
    {
        $start = $date->copy()->startOfDay();
        $end = $start->copy()->addDay();
        $ids = [];
        if (Schema::hasTable('iot_readings')) {
            foreach (DB::table('iot_readings')->whereIn('metric', ['energy_kwh', 'power'])
                ->where('recorded_at', '>=', self::ts($start))->where('recorded_at', '<', self::ts($end))
                ->distinct()->pluck('device_id') as $id) {
                $ids[(int) $id] = true;
            }
        }
        if (Schema::hasTable('iot_readings_hourly')) {
            foreach (DB::table('iot_readings_hourly')->whereIn('metric', ['energy_kwh', 'power'])
                ->where('hour', '>=', self::ts($start))->where('hour', '<', self::ts($end))
                ->distinct()->pluck('device_id') as $id) {
                $ids[(int) $id] = true;
            }
        }
        return array_keys($ids);
    }

    /**
     * Mode energi perangkat dari capabilities['energy_mode'] (IotDevice::capabilitySetting bila tersedia):
     * counter (default) | increment | power.
     */
    public static function energyMode(mixed $capabilities): string
    {
        $v = null;
        try {
            if (class_exists(IotDevice::class) && method_exists(IotDevice::class, 'capabilitySetting')) {
                $dev = new IotDevice();
                $dev->setRawAttributes(['capabilities' => is_array($capabilities) ? json_encode($capabilities) : $capabilities]);
                $v = $dev->capabilitySetting('energy_mode');
            } else {
                $c = is_array($capabilities) ? $capabilities : json_decode((string) $capabilities, true);
                $v = is_array($c) ? ($c['energy_mode'] ?? null) : null;
            }
        } catch (\Throwable) {
            $v = null;
        }
        $v = strtolower(trim((string) $v));
        return in_array($v, self::ENERGY_MODES, true) ? $v : 'counter';
    }

    /**
     * kWh satu perangkat untuk satu hari (null = tidak ada data energi).
     * @return array{kwh: float, method: string}|null
     */
    public static function measureDay(int $deviceId, Carbon $date, string $mode = 'counter'): ?array
    {
        $mode = in_array($mode, self::ENERGY_MODES, true) ? $mode : 'counter';
        $start = $date->copy()->startOfDay();
        $end = $start->copy()->addDay();
        $from = self::ts($start);
        $to = self::ts($end);
        $base = self::ts($start->copy()->subHours(self::BASELINE_HOURS));
        $hasRaw = Schema::hasTable('iot_readings');
        $hasHourly = Schema::hasTable('iot_readings_hourly');

        // 1a. Increment: tiap bacaan energy_kwh = tambahan sejak laporan sebelumnya (mis. DP add_ele Tuya) → dijumlah.
        if ($mode === 'increment') {
            $sum = null;
            if ($hasRaw) {
                $q = DB::table('iot_readings')->where('device_id', $deviceId)->where('metric', 'energy_kwh')
                    ->where('recorded_at', '>=', $from)->where('recorded_at', '<', $to)->where('value', '>', 0);
                if ((clone $q)->exists()) $sum = (float) $q->sum('value');
            }
            if ($sum === null && $hasHourly) {
                $q = DB::table('iot_readings_hourly')->where('device_id', $deviceId)->where('metric', 'energy_kwh')
                    ->where('hour', '>=', $from)->where('hour', '<', $to);
                if ((clone $q)->exists()) $sum = (float) $q->sum(DB::raw('GREATEST(`avg`, 0) * `samples`'));
            }
            if ($sum !== null) return ['kwh' => round(max(0.0, $sum), 4), 'method' => 'increment'];
        }

        // 1b. Counter energy_kwh (mode power melewati langkah ini)
        $series = [];
        if ($mode === 'counter' && $hasRaw) {
            $series = DB::table('iot_readings')->where('device_id', $deviceId)->where('metric', 'energy_kwh')
                ->where('recorded_at', '>=', $from)->where('recorded_at', '<', $to)
                ->orderBy('recorded_at')->orderBy('id')->pluck('value')->all();
        }
        if ($mode === 'counter' && !$series && $hasHourly) {
            $series = DB::table('iot_readings_hourly')->where('device_id', $deviceId)->where('metric', 'energy_kwh')
                ->where('hour', '>=', $from)->where('hour', '<', $to)->orderBy('hour')->pluck('last')->all();
        }
        if ($series) {
            $baseline = null;
            if ($hasRaw) {
                $baseline = DB::table('iot_readings')->where('device_id', $deviceId)->where('metric', 'energy_kwh')
                    ->where('recorded_at', '<', $from)->where('recorded_at', '>=', $base)
                    ->orderByDesc('recorded_at')->orderByDesc('id')->value('value');
            }
            if ($baseline === null && $hasHourly) {
                $baseline = DB::table('iot_readings_hourly')->where('device_id', $deviceId)->where('metric', 'energy_kwh')
                    ->where('hour', '<', $from)->where('hour', '>=', $base)->orderByDesc('hour')->value('last');
            }
            if ($baseline !== null) array_unshift($series, $baseline);
            if (count($series) >= 2) {
                return ['kwh' => EnergyMath::counterDelta($series), 'method' => 'counter'];
            }
        }

        // 2. Integrasi daya
        $limit = min($end->getTimestamp(), now()->getTimestamp());
        if ($hasRaw) {
            $rows = DB::table('iot_readings')->where('device_id', $deviceId)->where('metric', 'power')
                ->where('recorded_at', '>=', $from)->where('recorded_at', '<', $to)
                ->orderBy('recorded_at')->orderBy('id')->get(['recorded_at', 'value']);
            if ($rows->isNotEmpty()) {
                $points = [];
                $prev = DB::table('iot_readings')->where('device_id', $deviceId)->where('metric', 'power')
                    ->where('recorded_at', '<', $from)->where('recorded_at', '>=', self::ts($start->copy()->subSeconds(self::MAX_GAP)))
                    ->orderByDesc('recorded_at')->orderByDesc('id')->first(['recorded_at', 'value']);
                if ($prev) $points[] = [Carbon::parse($prev->recorded_at)->getTimestamp(), (float) $prev->value];
                foreach ($rows as $r) $points[] = [Carbon::parse($r->recorded_at)->getTimestamp(), (float) $r->value];
                return ['kwh' => EnergyMath::integratePower($points, $start->getTimestamp(), $limit, self::MAX_GAP), 'method' => 'power'];
            }
        }
        if ($hasHourly) {
            $avg = DB::table('iot_readings_hourly')->where('device_id', $deviceId)->where('metric', 'power')
                ->where('hour', '>=', $from)->where('hour', '<', $to)->orderBy('hour')->pluck('avg')->all();
            if ($avg) return ['kwh' => EnergyMath::hourlyPower($avg), 'method' => 'power'];
        }

        // Counter dengan satu titik saja (tanpa daya) = belum bisa dihitung, tapi tercatat 0.
        return $series ? ['kwh' => 0.0, 'method' => 'counter'] : null;
    }

    /**
     * Hitung & simpan iot_energy_daily untuk semua perangkat ber-data pada hari tsb (koneksi aktif). Idempoten.
     * @return array{devices:int, saved:int, kwh:float, cost:float}
     */
    public static function computeDay(Carbon $date): array
    {
        $out = ['devices' => 0, 'saved' => 0, 'kwh' => 0.0, 'cost' => 0.0];
        if (!self::ready()) return $out;
        $ids = self::candidateDevices($date);
        if (!$ids) return $out;
        $day = $date->toDateString();
        $devices = DB::table('iot_devices')->whereIn('id', $ids)->get(['id', 'location_type', 'location_id', 'capabilities']);
        foreach ($devices as $d) {
            $out['devices']++;
            $m = self::measureDay((int) $d->id, $date, self::energyMode($d->capabilities ?? null));
            if ($m === null) continue;
            $type = self::normalizeLocationType($d->location_type);
            $locId = $type && $d->location_id ? (int) $d->location_id : null;
            $tariff = self::tariffFor($type, $locId);
            $cost = round($m['kwh'] * $tariff, 2);
            DB::table('iot_energy_daily')->upsert([[
                'device_id' => (int) $d->id, 'date' => $day, 'kwh' => $m['kwh'], 'tariff' => $tariff, 'cost' => $cost,
                'method' => $m['method'], 'location_type' => $type, 'location_id' => $locId,
                'created_at' => now(), 'updated_at' => now(),
            ]], ['device_id', 'date'], ['kwh', 'tariff', 'cost', 'method', 'location_type', 'location_id', 'updated_at']);
            $out['saved']++;
            $out['kwh'] += $m['kwh'];
            $out['cost'] += $cost;
        }
        $out['kwh'] = round($out['kwh'], 4);
        $out['cost'] = round($out['cost'], 2);
        return $out;
    }

    /**
     * Hitung rentang tanggal (inklusif, maks MAX_RANGE_DAYS hari, tidak melewati hari ini).
     * @return array{days:int, saved:int, kwh:float, cost:float, periods: string[]}
     */
    public static function computeRange(Carbon $from, Carbon $to, ?callable $log = null): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $today = now()->startOfDay();
        if ($to->gt($today)) $to = $today;
        if ($from->gt($to)) [$from, $to] = [$to, $from];
        if ($from->diffInDays($to) >= self::MAX_RANGE_DAYS) $from = $to->copy()->subDays(self::MAX_RANGE_DAYS - 1);
        $sum = ['days' => 0, 'saved' => 0, 'kwh' => 0.0, 'cost' => 0.0, 'periods' => []];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $r = self::computeDay($d->copy());
            $sum['days']++;
            $sum['saved'] += $r['saved'];
            $sum['kwh'] += $r['kwh'];
            $sum['cost'] += $r['cost'];
            $sum['periods'][$d->format('Y-m')] = true;
            if ($log && $r['saved']) $log($d->toDateString() . ": {$r['saved']} perangkat · " . self::kwh($r['kwh']) . ' · ' . self::rp($r['cost']));
        }
        $sum['periods'] = array_keys($sum['periods']);
        $sum['kwh'] = round($sum['kwh'], 4);
        $sum['cost'] = round($sum['cost'], 2);
        return $sum;
    }

    // ── Laporan ──────────────────────────────────────────────────────────────
    private static function baseQuery(string $from, string $to)
    {
        $q = DB::table('iot_energy_daily as e')->whereBetween('e.date', [$from, $to]);
        if ($ex = self::excludedIds()) $q->whereNotIn('e.device_id', $ex);
        return $q;
    }

    /**
     * Ringkasan per lokasi untuk satu bulan.
     * @return array{period:string, rows: array<int, array{key:string, type:?string, id:?int, name:string, kwh:float, cost:float, devices:int, days:int, tariff:float}>, totals: array{kwh:float, cost:float, devices:int}}
     */
    public static function report(string $period, ?string $type = null): array
    {
        $period = self::normalizePeriod($period);
        $type = self::normalizeLocationType($type);
        $out = ['period' => $period, 'rows' => [], 'totals' => ['kwh' => 0.0, 'cost' => 0.0, 'devices' => 0]];
        if (!self::ready()) return $out;
        [$s, $e] = self::periodRange($period);
        $q = self::baseQuery($s->toDateString(), $e->toDateString());
        if ($type) $q->where('e.location_type', $type);
        $rows = $q->groupBy('e.location_type', 'e.location_id')
            ->selectRaw('e.location_type, e.location_id, SUM(e.kwh) as kwh, SUM(e.cost) as cost, COUNT(DISTINCT e.device_id) as devices, COUNT(DISTINCT e.date) as days')
            ->get();
        $names = [];
        foreach ($rows->groupBy('location_type') as $t => $g) {
            if ($t !== '' && $t !== null) $names[$t] = self::locationNames((string) $t, $g->pluck('location_id')->all());
        }
        $devTotal = 0;
        foreach ($rows as $r) {
            $t = self::normalizeLocationType($r->location_type);
            $id = $t && $r->location_id ? (int) $r->location_id : null;
            $out['rows'][] = [
                'key' => ($t ?? 'none') . ':' . ($id ?? 0), 'type' => $t, 'id' => $id,
                'name' => self::locationLabel($t, $id, $t ? ($names[$t] ?? []) : []),
                'kwh' => round((float) $r->kwh, 2), 'cost' => round((float) $r->cost, 2),
                'devices' => (int) $r->devices, 'days' => (int) $r->days, 'tariff' => self::tariffFor($t, $id),
            ];
            $out['totals']['kwh'] += (float) $r->kwh;
            $out['totals']['cost'] += (float) $r->cost;
            $devTotal += (int) $r->devices;
        }
        usort($out['rows'], fn ($a, $b) => $b['cost'] <=> $a['cost'] ?: $b['kwh'] <=> $a['kwh'] ?: strcmp($a['name'], $b['name']));
        $out['totals']['kwh'] = round($out['totals']['kwh'], 2);
        $out['totals']['cost'] = round($out['totals']['cost'], 2);
        $out['totals']['devices'] = $devTotal;
        return $out;
    }

    /**
     * Rincian per perangkat (bulan, opsional satu lokasi). $locType 'none' = tanpa lokasi.
     * @return array<int, array{device_id:int, name:string, type:string, location:string, kwh:float, cost:float, days:int, method:string, excluded:bool}>
     */
    public static function deviceRows(string $period, ?string $locType = null, ?int $locId = null, bool $withExcluded = true): array
    {
        if (!self::ready()) return [];
        [$s, $e] = self::periodRange(self::normalizePeriod($period));
        $q = DB::table('iot_energy_daily as e')->whereBetween('e.date', [$s->toDateString(), $e->toDateString()]);
        if ($locType === 'none') {
            $q->whereNull('e.location_type');
        } elseif ($t = self::normalizeLocationType($locType)) {
            $q->where('e.location_type', $t);
            if ($locId) $q->where('e.location_id', $locId);
        }
        $excluded = array_flip(self::excludedIds());
        if (!$withExcluded && $excluded) $q->whereNotIn('e.device_id', array_keys($excluded));
        $rows = $q->groupBy('e.device_id')
            ->selectRaw("e.device_id, SUM(e.kwh) as kwh, SUM(e.cost) as cost, COUNT(*) as days, MAX(e.method) as method,
                MAX(e.location_type) as location_type, MAX(e.location_id) as location_id")
            ->get();
        $devices = $rows->isEmpty() ? collect() : DB::table('iot_devices')->whereIn('id', $rows->pluck('device_id')->all())
            ->get(['id', 'name', 'type'])->keyBy('id');
        $names = [];
        foreach ($rows->groupBy('location_type') as $t => $g) {
            if ($t !== '' && $t !== null) $names[$t] = self::locationNames((string) $t, $g->pluck('location_id')->all());
        }
        $out = [];
        foreach ($rows as $r) {
            $d = $devices[$r->device_id] ?? null;
            $t = self::normalizeLocationType($r->location_type);
            $out[] = [
                'device_id' => (int) $r->device_id, 'name' => $d ? (string) $d->name : 'Perangkat #' . $r->device_id,
                'type' => $d ? (string) $d->type : '-',
                'location' => self::locationLabel($t, $r->location_id ? (int) $r->location_id : null, $t ? ($names[$t] ?? []) : []),
                'kwh' => round((float) $r->kwh, 2), 'cost' => round((float) $r->cost, 2), 'days' => (int) $r->days,
                'method' => (string) $r->method, 'excluded' => isset($excluded[(int) $r->device_id]),
            ];
        }
        usort($out, fn ($a, $b) => $b['kwh'] <=> $a['kwh'] ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Tren N bulan berakhir di $period: total semua lokasi (atau satu lokasi / satu jenis lokasi).
     * @return array{periods: string[], labels: string[], kwh: float[], cost: float[]}
     */
    public static function trend(string $period, ?string $locType = null, ?int $locId = null, int $months = self::TREND_MONTHS): array
    {
        $end = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfMonth();
        $periods = [];
        for ($i = $months - 1; $i >= 0; $i--) $periods[] = $end->copy()->subMonthsNoOverflow($i)->format('Y-m');
        $out = ['periods' => $periods, 'labels' => [], 'kwh' => [], 'cost' => []];
        $data = [];
        if (self::ready()) {
            $from = $periods[0] . '-01';
            $to = $end->copy()->endOfMonth()->toDateString();
            $q = self::baseQuery($from, $to);
            if ($locType === 'none') {
                $q->whereNull('e.location_type');
            } elseif ($t = self::normalizeLocationType($locType)) {
                $q->where('e.location_type', $t);
                if ($locId) $q->where('e.location_id', $locId);
            }
            foreach ($q->get(['e.date', 'e.kwh', 'e.cost']) as $r) {
                $p = substr((string) $r->date, 0, 7);
                $data[$p]['kwh'] = ($data[$p]['kwh'] ?? 0) + (float) $r->kwh;
                $data[$p]['cost'] = ($data[$p]['cost'] ?? 0) + (float) $r->cost;
            }
        }
        foreach ($periods as $p) {
            $out['labels'][] = Carbon::createFromFormat('Y-m-d', $p . '-01')->locale('id')->isoFormat('MMM YYYY');
            $out['kwh'][] = round($data[$p]['kwh'] ?? 0, 2);
            $out['cost'][] = round($data[$p]['cost'] ?? 0, 2);
        }
        return $out;
    }

    // ── Posting ke Laba per POP ──────────────────────────────────────────────
    public static function profitAvailable(): bool
    {
        try {
            return class_exists(ProfitCostItem::class) && class_exists(Profit::class) && Profit::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Buat/perbarui item biaya "Listrik (IoT)" per POP/ODC untuk bulan $period (koneksi aktif). Idempoten:
     * dikenali dari source_text "iot-energy:YYYY-MM"; lokasi yang tidak lagi berbiaya → itemnya dihapus.
     * @return array{ok:bool, message:string, created:int, updated:int, removed:int, amount:float}
     */
    public static function postToProfit(string $period): array
    {
        $res = ['ok' => false, 'message' => '', 'created' => 0, 'updated' => 0, 'removed' => 0, 'amount' => 0.0];
        if (!self::ready()) {
            $res['message'] = 'Tabel energi IoT belum ada.';
            return $res;
        }
        if (!self::profitAvailable()) {
            $res['message'] = 'Modul Laba per POP/Area belum tersedia (tabel profit_cost_items).';
            return $res;
        }
        $period = self::normalizePeriod($period);
        $marker = self::PROFIT_MARKER . $period;
        $label = 'Listrik (IoT) ' . self::periodLabel($period);
        $keep = [];

        DB::transaction(function () use ($period, $marker, $label, &$keep, &$res) {
            foreach (self::PROFIT_SCOPES as $scope) {
                $rows = array_filter(self::report($period, $scope)['rows'], fn ($r) => $r['id'] && $r['cost'] > 0);
                if (!$rows) continue;
                $names = self::locationNames($scope, array_column($rows, 'id'));
                foreach ($rows as $r) {
                    $item = ProfitCostItem::query()->where('scope_type', $scope)->where('scope_id', $r['id'])
                        ->where('source', 'fixed')->where('source_text', $marker)->first();
                    $attrs = [
                        'scope_type' => $scope, 'scope_id' => $r['id'], 'scope_name' => $names[$r['id']] ?? null,
                        'category' => 'listrik', 'name' => $label, 'source' => 'fixed', 'amount' => $r['cost'],
                        'source_id' => null, 'source_text' => $marker, 'allocation_percent' => 100,
                        'start_period' => $period, 'end_period' => $period, 'is_active' => true,
                        'notes' => 'Otomatis dari Energi IoT: ' . number_format($r['kwh'], 2, ',', '.') . ' kWh. Diperbarui sistem — perubahan manual akan ditimpa.',
                    ];
                    if ($item) {
                        $item->fill($attrs);
                        if ($item->isDirty()) {
                            $item->save();
                            $res['updated']++;
                        }
                    } else {
                        $item = ProfitCostItem::create($attrs);
                        $res['created']++;
                    }
                    $keep[] = (int) $item->id;
                    $res['amount'] += $r['cost'];
                }
            }
            $stale = ProfitCostItem::query()->where('source', 'fixed')->where('source_text', $marker);
            if ($keep) $stale->whereNotIn('id', $keep);
            $res['removed'] = $stale->delete();
        });

        try { Profit::flush(); } catch (\Throwable) { /* abaikan */ }
        $res['ok'] = true;
        $res['amount'] = round($res['amount'], 2);
        $res['message'] = sprintf('%s: %d item dibuat, %d diperbarui, %d dihapus (%s).',
            self::periodLabel($period), $res['created'], $res['updated'], $res['removed'], self::rp($res['amount']));
        return $res;
    }
}
