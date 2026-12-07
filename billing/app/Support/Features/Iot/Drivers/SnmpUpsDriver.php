<?php

namespace App\Support\Features\Iot\Drivers;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Drivers\Concerns\ReadsAccountConfig;
use Illuminate\Support\Collection;

/**
 * SNMP UPS — baca UPS lewat SNMP v1/v2c (hanya baca, tanpa kontrol).
 *  - Standar RFC 1628 UPS-MIB (1.3.6.1.2.1.33) — kebanyakan kartu SNMP UPS (Prolink, ICA, Eaton, Vertiv, …).
 *  - Fallback APC PowerNet-MIB (1.3.6.1.4.1.318.1.1.1) bila UPS-MIB tidak menjawab.
 * external_id = "host" atau "host:port" (default port 161); community & versi dari akun
 * (satu akun = satu set kredensial SNMP; buat akun lain untuk community berbeda).
 * Semua pembacaan dibatasi waktu (timeout per OID + tenggat total per putaran).
 */
class SnmpUpsDriver implements IotDriver
{
    use ReadsAccountConfig;

    public const OID_SYS_DESCR = '1.3.6.1.2.1.1.1.0';
    public const OID_SYS_NAME  = '1.3.6.1.2.1.1.5.0';

    /** RFC 1628 UPS-MIB */
    public const UPS_MIB = [
        'output_source'   => '1.3.6.1.2.1.33.1.4.1.0',      // upsOutputSource: 3 normal, 4 bypass, 5 battery, 6 booster, 7 reducer
        'battery_status'  => '1.3.6.1.2.1.33.1.2.1.0',      // upsBatteryStatus: 2 normal, 3 low, 4 depleted
        'runtime_min'     => '1.3.6.1.2.1.33.1.2.3.0',      // upsEstimatedMinutesRemaining
        'charge_pct'      => '1.3.6.1.2.1.33.1.2.4.0',      // upsEstimatedChargeRemaining
        'input_voltage'   => '1.3.6.1.2.1.33.1.3.3.1.3.1',  // upsInputVoltage.1
        'output_load_pct' => '1.3.6.1.2.1.33.1.4.4.1.5.1',  // upsOutputPercentLoad.1
        'seconds_on_batt' => '1.3.6.1.2.1.33.1.2.2.0',      // upsSecondsOnBattery (0 = di listrik PLN)
    ];

    /** APC PowerNet-MIB */
    public const APC_MIB = [
        'output_status'   => '1.3.6.1.4.1.318.1.1.1.4.1.1.0',  // upsBasicOutputStatus: 2 onLine, 3 onBattery, …
        'charge_pct'      => '1.3.6.1.4.1.318.1.1.1.2.2.1.0',  // upsAdvBatteryCapacity
        'runtime_ticks'   => '1.3.6.1.4.1.318.1.1.1.2.2.3.0',  // upsAdvBatteryRunTimeRemaining (TimeTicks 1/100 dtk)
        'input_voltage'   => '1.3.6.1.4.1.318.1.1.1.3.2.1.0',  // upsAdvInputLineVoltage
        'output_load_pct' => '1.3.6.1.4.1.318.1.1.1.4.2.3.0',  // upsAdvOutputLoad
    ];

    public const CAPABILITIES = ['mains', 'ups_on_battery', 'battery_pct', 'ups_runtime_min', 'ups_load_pct', 'voltage'];

    /** Tenggat total satu putaran poll (detik). */
    protected float $budget = 18.0;

    public function __construct(IotAccount $account)
    {
        $this->account = $account;
    }

    public static function key(): string { return 'snmp'; }

    public static function label(): string { return 'UPS via SNMP (UPS-MIB / APC)'; }

    public static function configFields(): array
    {
        return [
            ['key' => 'hosts', 'label' => 'Daftar IP UPS', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Pisahkan dengan koma, mis. 10.10.1.5, 10.10.2.5:1161. Dipakai saat "Sinkronkan perangkat".'],
            ['key' => 'version', 'label' => 'Versi SNMP', 'type' => 'select', 'secret' => false, 'required' => true,
                'options' => ['2c' => 'v2c', '1' => 'v1']],
            ['key' => 'community', 'label' => 'Community', 'type' => 'password', 'secret' => true, 'required' => false,
                'help' => 'Kosong = "public".'],
            ['key' => 'timeout', 'label' => 'Batas waktu per permintaan (detik)', 'type' => 'number', 'secret' => false, 'required' => false,
                'help' => 'Default 2.'],
        ];
    }

    public function supportsPolling(): bool { return true; }

    /* ======================================================================= API kontrak */

    public function testConnection(): array
    {
        if (!$this->available()) {
            return ['ok' => false, 'message' => 'Ekstensi PHP snmp tidak tersedia di server.'];
        }
        $hosts = self::splitList($this->cfg('hosts', ''));
        if (!$hosts) return ['ok' => false, 'message' => 'Isi daftar IP UPS terlebih dahulu.'];
        $ok = []; $fail = [];
        foreach (array_slice($hosts, 0, 10) as $h) {
            $descr = $this->safeGet($h, self::OID_SYS_DESCR);
            $descr === null ? $fail[] = $h : $ok[] = $h;
        }
        if (!$ok) return ['ok' => false, 'message' => 'Tidak ada UPS yang menjawab SNMP: ' . implode(', ', $fail)];
        return ['ok' => true, 'message' => 'Menjawab: ' . implode(', ', $ok) . ($fail ? ' · gagal: ' . implode(', ', $fail) : '')];
    }

    public function discover(): array
    {
        $out = [];
        try {
            foreach (self::splitList($this->cfg('hosts', '')) as $host) {
                $descr = $this->safeGet($host, self::OID_SYS_DESCR);
                if ($descr === null) continue;
                $name = trim((string) ($this->safeGet($host, self::OID_SYS_NAME) ?? '')) ?: ('UPS ' . $host);
                $out[] = ['external_id' => $host, 'name' => mb_substr($name, 0, 100), 'type' => 'ups', 'capabilities' => self::CAPABILITIES];
            }
        } catch (\Throwable) {
            // jangan lempar
        }
        return $out;
    }

    public function poll(Collection $devices): array
    {
        $out = [];
        $deadline = microtime(true) + $this->budget;
        foreach ($devices as $d) {
            if (microtime(true) > $deadline) break;
            try {
                $vals = $this->readUps((string) $d->external_id, $deadline);
                $out[$d->external_id] = $vals === null ? ['online' => false, 'values' => []] : ['online' => true, 'values' => $vals];
            } catch (\Throwable) {
                $out[$d->external_id] = ['online' => false, 'values' => []];
            }
        }
        return $out;
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        return ['ok' => false, 'message' => 'UPS via SNMP hanya baca — kontrol tidak didukung.'];
    }

    /* ======================================================================= baca UPS */

    /** Metric UPS dari satu host; null bila UPS tidak menjawab sama sekali. */
    public function readUps(string $target, ?float $deadline = null): ?array
    {
        $deadline ??= microtime(true) + $this->budget;
        $raw = [];
        // 1) UPS-MIB — OID pertama sebagai probe: tidak menjawab → coba APC
        foreach (self::UPS_MIB as $k => $oid) {
            if (microtime(true) > $deadline) break;
            $raw[$k] = $this->safeGet($target, $oid);
            if ($k === 'output_source' && $raw[$k] === null) break;
        }
        if (($raw['output_source'] ?? null) !== null) return self::mapUpsMib($raw);

        $apc = [];
        foreach (self::APC_MIB as $k => $oid) {
            if (microtime(true) > $deadline) break;
            $apc[$k] = $this->safeGet($target, $oid);
            if ($k === 'output_status' && $apc[$k] === null) break;
        }
        if (($apc['output_status'] ?? null) !== null) return self::mapApc($apc);
        return null;
    }

    /** Petakan nilai mentah UPS-MIB → metric standar (murni, untuk tes). */
    public static function mapUpsMib(array $raw): array
    {
        $v = [];
        $src = self::intVal($raw['output_source'] ?? null);
        if ($src !== null) {
            // booster/reducer (6/7) = masih di PLN (AVR); hanya 5 (battery) yang berarti PLN padam
            $onBatt = $src === 5 ? 1 : 0;
            $v['ups_on_battery'] = (float) $onBatt;
            $v['mains'] = (float) ($onBatt ? 0 : 1);
        }
        $sob = self::intVal($raw['seconds_on_batt'] ?? null);
        if ($src === null && $sob !== null) {
            $v['ups_on_battery'] = $sob > 0 ? 1.0 : 0.0;
            $v['mains'] = $sob > 0 ? 0.0 : 1.0;
        }
        if (($n = self::intVal($raw['charge_pct'] ?? null)) !== null) $v['battery_pct'] = (float) $n;
        if (($n = self::intVal($raw['runtime_min'] ?? null)) !== null) $v['ups_runtime_min'] = (float) $n;
        if (($n = self::intVal($raw['output_load_pct'] ?? null)) !== null) $v['ups_load_pct'] = (float) $n;
        if (($n = self::numVal($raw['input_voltage'] ?? null)) !== null) {
            // sebagian kartu melaporkan 0.1 V
            $v['voltage'] = $n > 1000 ? round($n / 10, 1) : $n;
        }
        return $v;
    }

    /** Petakan nilai mentah APC PowerNet → metric standar (murni, untuk tes). */
    public static function mapApc(array $raw): array
    {
        $v = [];
        $st = self::intVal($raw['output_status'] ?? null);
        if ($st !== null) {
            $onBatt = $st === 3 ? 1 : 0;   // 3 = onBattery
            $v['ups_on_battery'] = (float) $onBatt;
            $v['mains'] = (float) ($onBatt ? 0 : 1);
        }
        if (($n = self::numVal($raw['charge_pct'] ?? null)) !== null) $v['battery_pct'] = $n;
        if (($n = self::intVal($raw['runtime_ticks'] ?? null)) !== null) $v['ups_runtime_min'] = round($n / 6000, 1);
        if (($n = self::numVal($raw['output_load_pct'] ?? null)) !== null) $v['ups_load_pct'] = $n;
        if (($n = self::numVal($raw['input_voltage'] ?? null)) !== null) $v['voltage'] = $n;
        return $v;
    }

    /* ======================================================================= SNMP mentah */

    protected function available(): bool
    {
        return function_exists('snmp2_get') || function_exists('snmpget');
    }

    protected function safeGet(string $target, string $oid): mixed
    {
        try {
            $v = $this->snmpGet($target, $oid);
        } catch (\Throwable) {
            return null;
        }
        if ($v === false || $v === null) return null;
        if (is_string($v) && (stripos($v, 'No Such') !== false || stripos($v, 'No more variables') !== false)) return null;
        return $v;
    }

    /**
     * Satu SNMP GET (dapat di-override di tes). $target = "host" atau "host:port". Mengembalikan nilai polos
     * (SNMP_VALUE_PLAIN) atau null/false bila gagal. Tidak pernah melempar.
     */
    protected function snmpGet(string $target, string $oid): mixed
    {
        if (!$this->available()) return null;
        $community = $this->secretValue('community') ?? 'public';
        $timeoutUs = max(1, min(10, (int) $this->cfg('timeout', 2))) * 1_000_000;
        $version = (string) $this->cfg('version', '2c');
        if (function_exists('snmp_set_valueretrieval') && defined('SNMP_VALUE_PLAIN')) {
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        }
        if ($version !== '1' && function_exists('snmp2_get')) {
            return @snmp2_get($target, $community, $oid, $timeoutUs, 0);
        }
        return function_exists('snmpget') ? @snmpget($target, $community, $oid, $timeoutUs, 0) : null;
    }

    private static function numVal(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) return (float) $v;
        if (is_string($v) && preg_match('/-?\d+(\.\d+)?/', $v, $m)) return (float) $m[0];
        return null;
    }

    private static function intVal(mixed $v): ?int
    {
        $n = self::numVal($v);
        return $n === null ? null : (int) round($n);
    }
}
