<?php

namespace App\Support\Features\Iot;

use App\Models\IotDevice;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Branch\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL PERANGKAT IoT — helper tampilan admin & aplikasi staf (milik halaman /iot, bukan inti CONTRACT I):
 * label/satuan metric, format nilai, nama lokasi (POP/ODC/ODP/Kantor=cabang/Pelanggan), cakupan cabang, izin.
 */
final class IotAdminView
{
    /** metric => [label, satuan, ikon]. Urutan = urutan kartu nilai. */
    public const METRICS = [
        'mains'           => ['Listrik PLN', '', 'fa-plug'],
        'power_on'        => ['Status Relay', '', 'fa-power-off'],
        'ups_on_battery'  => ['UPS pakai Baterai', '', 'fa-car-battery'],
        'battery_pct'     => ['Baterai', '%', 'fa-battery-half'],
        'ups_load_pct'    => ['Beban UPS', '%', 'fa-gauge'],
        'ups_runtime_min' => ['Sisa Waktu UPS', 'menit', 'fa-hourglass-half'],
        'voltage'         => ['Tegangan', 'V', 'fa-bolt'],
        'current'         => ['Arus', 'A', 'fa-wave-square'],
        'power'           => ['Daya', 'W', 'fa-bolt-lightning'],
        'energy_kwh'      => ['Energi (kumulatif)', 'kWh', 'fa-chart-column'],
        'temperature'     => ['Suhu', '°C', 'fa-temperature-half'],
        'humidity'        => ['Kelembapan', '%', 'fa-droplet'],
        'door_open'       => ['Pintu', '', 'fa-door-open'],
        'smoke'           => ['Asap', '', 'fa-smog'],
        'water_leak'      => ['Kebocoran Air', '', 'fa-water'],
        'rssi'            => ['Sinyal (RSSI)', 'dBm', 'fa-wifi'],
    ];

    /** Metric biner (1/0) → [label saat 1, label saat 0, tone saat 1, tone saat 0]. */
    public const BINARY = [
        'mains'          => ['Ada', 'PADAM', 'green', 'red'],
        'power_on'       => ['ON', 'OFF', 'green', 'gray'],
        'ups_on_battery' => ['Ya (baterai)', 'Tidak', 'amber', 'green'],
        'door_open'      => ['Terbuka', 'Tertutup', 'amber', 'green'],
        'smoke'          => ['TERDETEKSI', 'Aman', 'red', 'green'],
        'water_leak'     => ['BOCOR', 'Aman', 'red', 'green'],
    ];

    /** Metric yang ditampilkan ringkas di dasbor per lokasi. */
    public const KEY_METRICS = ['mains', 'ups_on_battery', 'battery_pct', 'temperature', 'humidity', 'door_open', 'power', 'power_on'];

    public const RANGES = ['24h' => '24 Jam', '7d' => '7 Hari', '30d' => '30 Hari'];

    public static function ready(?string $conn = null): bool
    {
        if (class_exists(Iot::class)) return Iot::ready($conn);
        try {
            $s = Schema::connection($conn ?: DB::getDefaultConnection());
            return $s->hasTable('iot_accounts') && $s->hasTable('iot_devices');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function enabled(): bool
    {
        if (class_exists(Iot::class)) {
            try { return Iot::enabled(); } catch (\Throwable) {}
        }
        return (string) setting('iot_enabled', '0') === '1';
    }

    public static function label(string $metric): string
    {
        return self::METRICS[$metric][0] ?? ucwords(str_replace('_', ' ', $metric));
    }

    public static function unit(string $metric): string
    {
        return self::METRICS[$metric][1] ?? '';
    }

    public static function icon(string $metric): string
    {
        return self::METRICS[$metric][2] ?? 'fa-circle-dot';
    }

    public static function isBinary(string $metric): bool
    {
        return isset(self::BINARY[$metric]);
    }

    /** Teks nilai siap tampil (biner → Ada/PADAM, angka → "23,5 °C"). */
    public static function format(string $metric, $value): string
    {
        if ($value === null || $value === '' || !is_numeric($value)) return '-';
        $v = (float) $value;
        if (self::isBinary($metric)) {
            return $v >= 0.5 ? self::BINARY[$metric][0] : self::BINARY[$metric][1];
        }
        $dec = in_array($metric, ['energy_kwh', 'current'], true) ? 2 : (in_array($metric, ['temperature', 'humidity', 'voltage'], true) ? 1 : 0);
        if (in_array($metric, ['battery_pct', 'ups_load_pct', 'ups_runtime_min', 'rssi', 'power'], true) && abs($v - round($v)) > 0.001) $dec = 1;
        $unit = self::unit($metric);
        return number_format($v, $dec, ',', '.') . ($unit !== '' ? ' ' . $unit : '');
    }

    /** Warna (green|red|amber|gray|blue) untuk nilai metric. */
    public static function tone(string $metric, $value): string
    {
        if ($value === null || !is_numeric($value)) return 'gray';
        $v = (float) $value;
        if (self::isBinary($metric)) {
            return $v >= 0.5 ? self::BINARY[$metric][2] : self::BINARY[$metric][3];
        }
        return match ($metric) {
            'battery_pct' => $v < 30 ? 'red' : ($v < 60 ? 'amber' : 'green'),
            'temperature' => $v > 40 ? 'red' : ($v > 35 ? 'amber' : 'blue'),
            'ups_load_pct' => $v > 90 ? 'red' : ($v > 75 ? 'amber' : 'blue'),
            default => 'blue',
        };
    }

    /** Daftar metric perangkat (capabilities + yang sudah punya nilai), urut sesuai METRICS. */
    public static function metricsOf(IotDevice $d): array
    {
        $caps = array_filter($d->capabilityList(), fn ($m) => $m !== 'switch');
        $vals = array_keys(is_array($d->last_values) ? $d->last_values : []);
        $all = array_values(array_unique(array_merge($caps, $vals)));
        $order = array_flip(array_keys(self::METRICS));
        usort($all, fn ($a, $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999) ?: strcmp($a, $b));
        return $all;
    }

    /** Batasi query perangkat sesuai cakupan cabang user (perangkat tanpa cabang tetap tampil). */
    public static function scopeBranch(Builder $q, ?User $u = null): Builder
    {
        try {
            $ids = BranchAccess::effectiveIds($u);
        } catch (\Throwable) {
            $ids = null;
        }
        if ($ids === null) return $q;
        return $q->where(fn ($w) => $w->whereNull('iot_devices.branch_id')->orWhereIn('iot_devices.branch_id', $ids ?: [0]));
    }

    /** Izin umum (Developer/Administrator bypass). */
    public static function can(?User $u, string $permission): bool
    {
        if (!$u) return false;
        try {
            $ctx = app(DeveloperRoleContextService::class);
            if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
            if ($u->isPortalOnly()) return false;
            return $ctx->canAccessPermission($u, $permission);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function canControl(?User $u): bool
    {
        return self::can($u, 'iot.control');
    }

    /** Opsi lokasi untuk select: ['pop' => [id => nama], 'odc' => .., 'odp' => .., 'office' => ..]. */
    public static function locationOptions(): array
    {
        $out = ['pop' => [], 'odc' => [], 'odp' => [], 'office' => []];
        foreach (['pop' => 'pops', 'odc' => 'odcs', 'odp' => 'odps', 'office' => 'branches'] as $type => $table) {
            try {
                if (!Schema::hasTable($table)) continue;
                $out[$type] = DB::table($table)->orderBy('name')->limit(3000)->pluck('name', 'id')->all();
            } catch (\Throwable) {
                $out[$type] = [];
            }
        }
        return $out;
    }

    /**
     * Nama lokasi untuk sekumpulan perangkat: ["type:id" => nama]. Satu query per jenis lokasi.
     * @param  iterable<IotDevice>  $devices
     */
    public static function locationNames(iterable $devices): array
    {
        $ids = [];
        foreach ($devices as $d) {
            if ($d->location_type && $d->location_id) $ids[$d->location_type][] = (int) $d->location_id;
        }
        $out = [];
        $tables = ['pop' => ['pops', 'name'], 'odc' => ['odcs', 'name'], 'odp' => ['odps', 'name'], 'office' => ['branches', 'name'], 'customer' => ['customers', 'name']];
        foreach ($ids as $type => $list) {
            if (!isset($tables[$type])) continue;
            [$table, $col] = $tables[$type];
            try {
                if (!Schema::hasTable($table)) continue;
                foreach (DB::table($table)->whereIn('id', array_unique($list))->pluck($col, 'id') as $id => $name) {
                    $out[$type . ':' . $id] = (string) $name;
                }
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** "POP · Nama" untuk satu perangkat (pakai peta locationNames()). */
    public static function locationText(IotDevice $d, array $names): string
    {
        if (!$d->location_type) return 'Tanpa lokasi';
        $label = $d->locationTypeLabel();
        if (!$d->location_id) return (string) $label;
        $name = $names[$d->location_type . ':' . $d->location_id] ?? ('#' . $d->location_id);
        return $label . ' · ' . $name;
    }

    /** Device id yang punya peringatan terbuka (tabel iot_alerts milik modul Aturan; kosong bila belum ada). */
    public static function alertingDeviceIds(): array
    {
        try {
            if (!Schema::hasTable('iot_alerts')) return [];
            return DB::table('iot_alerts')->whereIn('status', ['open', 'acknowledged'])->distinct()->pluck('device_id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** URL webhook perangkat (null bila belum punya token). */
    public static function hookUrl(IotDevice $d): ?string
    {
        if (class_exists(Iot::class)) return Iot::hookUrl($d);
        return $d->hook_token ? url('/api/iot/hook/' . $d->hook_token) : null;
    }

    /** Ringkas: "Online 3 mnt lalu" / "Offline sejak ...". */
    public static function seenText(IotDevice $d): string
    {
        if (!$d->last_seen_at) return 'Belum pernah terlihat';
        return ($d->online ? 'Terlihat ' : 'Terakhir terlihat ') . $d->last_seen_at->diffForHumans();
    }

    /** Kelompokkan perangkat per lokasi: [["key","label","devices"=>Collection]] — tanpa lokasi di akhir. */
    public static function groupByLocation(Collection $devices, array $names): array
    {
        $groups = [];
        foreach ($devices as $d) {
            $key = $d->location_type ? ($d->location_type . ':' . ($d->location_id ?: 0)) : 'none';
            $groups[$key] ??= ['key' => $key, 'label' => self::locationText($d, $names), 'type' => $d->location_type, 'devices' => collect()];
            $groups[$key]['devices']->push($d);
        }
        uasort($groups, function ($a, $b) {
            if ($a['key'] === 'none') return 1;
            if ($b['key'] === 'none') return -1;
            return strcmp($a['label'], $b['label']);
        });
        return array_values($groups);
    }
}
