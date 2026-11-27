<?php

namespace App\Support\Features\Device;

/**
 * Baca data tambahan perangkat dari dokumen device GenieACS (TR-069): daftar perangkat tersambung
 * (hosts) dan daya optik (RX/TX). Fungsi murni (tanpa I/O) supaya mudah dites dengan fixture array.
 *
 * Format GenieACS: parameter = ['_value' => .., '_type' => ..], objek berisi anak & meta "_object"/"_timestamp".
 *
 * hosts()   → [['name','mac','ip','interface' => 'wifi'|'lan','active' => bool], ...]  (bisa [])
 * optical() → ['rx_power_dbm' => ?float, 'tx_power_dbm' => ?float, 'status' => normal|lemah|kritis|unknown] | null
 * Klasifikasi RX: normal ≥ -25 dBm, lemah -25..-27, kritis < -27.
 */
final class DeviceInsights
{
    public const MAX_HOSTS = 100;

    /** Jalur daya optik per vendor (urutan = prioritas). '{RX}' diganti RXPower / TXPower. */
    private const OPTICAL_PATHS = [
        'VirtualParameters.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.{RX}',  // ZTE
        'InternetGatewayDevice.X_ZTE-COM_PON.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.{RX}',          // Huawei (ejaan asli vendor)
        'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.{RX}',       // Huawei varian
        'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.{RX}',   // CT-COM (ZTE/FiberHome/dll.)
        'InternetGatewayDevice.WANDevice.1.X_CT-COM_EponInterfaceConfig.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_CMCC_GponInterfaceConfig.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_CU_WANGPONInterfaceConfig.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.{RX}',       // FiberHome
        'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPONLinkConfig.{RX}',
        'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.Stats.{RX}',
    ];

    /** TR-181 standar: Device.Optical.Interface.1.* (satuan 0.001 dBm). */
    private const TR181_OPTICAL = [
        'rx' => ['Device.Optical.Interface.1.OpticalSignalLevel', 'Device.Optical.Interface.1.X_HW_RXPower'],
        'tx' => ['Device.Optical.Interface.1.TransmitOpticalLevel', 'Device.Optical.Interface.1.X_HW_TXPower'],
    ];

    // ── Util ─────────────────────────────────────────────────────────────────

    /** Nilai parameter di path bertitik ("A.B.1.C"); null bila tidak ada. */
    public static function param(array $doc, string $path): mixed
    {
        $node = $doc;
        foreach (explode('.', $path) as $p) {
            if (!is_array($node) || !array_key_exists($p, $node)) return null;
            $node = $node[$p];
        }
        return self::leaf($node);
    }

    private static function leaf(mixed $node): mixed
    {
        if (!is_array($node)) return $node;
        if (array_key_exists('_value', $node)) return $node['_value'];
        if (isset($node['value']) && is_array($node['value'])) return $node['value'][0] ?? null; // format lama [value, type]
        return null;
    }

    private static function child(array $obj, string $key): mixed
    {
        return array_key_exists($key, $obj) ? self::leaf($obj[$key]) : null;
    }

    /** Anak instance (kunci numerik) dari objek tabel TR-069. */
    private static function instances(mixed $table): array
    {
        if (!is_array($table)) return [];
        $out = [];
        foreach ($table as $k => $v) {
            if (is_array($v) && (is_int($k) || ctype_digit((string) $k))) $out[(int) $k] = $v;
        }
        ksort($out);
        return $out;
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    private static function bool(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        return in_array(strtolower(self::str($v)), ['1', 'true', 'yes', 'on', 'active', 'up'], true);
    }

    // ── Hosts ────────────────────────────────────────────────────────────────

    public static function hosts(array $doc): array
    {
        $rows = [];

        // TR-098: InternetGatewayDevice.LANDevice.{i}.Hosts.Host.{n}
        foreach (self::instances($doc['InternetGatewayDevice']['LANDevice'] ?? null) as $lan) {
            foreach (self::instances($lan['Hosts']['Host'] ?? null) as $h) {
                $rows[] = self::hostRow(
                    self::child($h, 'HostName'),
                    self::child($h, 'MACAddress'),
                    self::child($h, 'IPAddress'),
                    implode(' ', array_map(fn ($k) => self::str(self::child($h, $k)), ['InterfaceType', 'Layer2Interface', 'X_ZTE-COM_ConnectType', 'AddressSource'])),
                    self::child($h, 'Active'),
                );
            }
        }

        // TR-181: Device.Hosts.Host.{n}
        foreach (self::instances($doc['Device']['Hosts']['Host'] ?? null) as $h) {
            $rows[] = self::hostRow(
                self::child($h, 'HostName'),
                self::child($h, 'PhysAddress') ?? self::child($h, 'MACAddress'),
                self::child($h, 'IPAddress'),
                implode(' ', array_map(fn ($k) => self::str(self::child($h, $k)), ['InterfaceType', 'Layer1Interface', 'AssociatedDevice', 'Layer3Interface'])),
                self::child($h, 'Active'),
            );
        }

        // Saring kosong & duplikat (MAC sama → pakai yang aktif), aktif lebih dulu.
        $byKey = [];
        foreach ($rows as $r) {
            if ($r === null) continue;
            $key = $r['mac'] !== '' ? $r['mac'] : 'ip:' . $r['ip'];
            if (!isset($byKey[$key]) || ($r['active'] && !$byKey[$key]['active'])) $byKey[$key] = $r;
        }
        $out = array_values($byKey);
        // Aktif dulu, lalu yang bernama, lalu nama (tanpa beda huruf besar/kecil).
        usort($out, fn ($a, $b) => [!$a['active'], $a['name'] === 'Perangkat tanpa nama', mb_strtolower($a['name'])]
            <=> [!$b['active'], $b['name'] === 'Perangkat tanpa nama', mb_strtolower($b['name'])]);
        return array_slice($out, 0, self::MAX_HOSTS);
    }

    private static function hostRow(mixed $name, mixed $mac, mixed $ip, string $iface, mixed $active): ?array
    {
        $mac = strtoupper(str_replace('-', ':', self::str($mac)));
        $ip  = self::str($ip);
        if ($mac === '' && $ip === '') return null;
        return [
            'name'      => self::str($name) !== '' ? self::str($name) : 'Perangkat tanpa nama',
            'mac'       => $mac,
            'ip'        => $ip,
            'interface' => self::isWifi($iface) ? 'wifi' : 'lan',
            'active'    => $active === null ? true : self::bool($active),
        ];
    }

    private static function isWifi(string $iface): bool
    {
        return (bool) preg_match('/802\.11|wi-?fi|wlan|wireless|ssid|radio/i', $iface);
    }

    // ── Optik ────────────────────────────────────────────────────────────────

    public static function optical(array $doc): ?array
    {
        [$rx, $rxPath] = self::firstOptical($doc, 'RXPower', self::TR181_OPTICAL['rx']);
        [$tx, $txPath] = self::firstOptical($doc, 'TXPower', self::TR181_OPTICAL['tx']);
        if ($rx === null && $tx === null) return null;

        $rxDbm = self::toDbm($rx, (string) $rxPath);
        $txDbm = self::toDbm($tx, (string) $txPath);
        if ($rxDbm === null && $txDbm === null) return null;

        return [
            'rx_power_dbm' => $rxDbm,
            'tx_power_dbm' => $txDbm,
            'status'       => self::classify($rxDbm),
        ];
    }

    /** @return array{0:mixed,1:?string} nilai mentah + path */
    private static function firstOptical(array $doc, string $leaf, array $tr181): array
    {
        $paths = array_map(fn ($p) => str_replace('{RX}', $leaf, $p), self::OPTICAL_PATHS);
        // Varian huruf kecil di VirtualParameters (skrip VP buatan sendiri).
        $paths[] = 'VirtualParameters.' . strtolower($leaf);
        $paths[] = 'VirtualParameters.' . ucfirst(strtolower(substr($leaf, 0, 2))) . substr($leaf, 2);
        foreach (array_merge($paths, $tr181) as $p) {
            $v = self::param($doc, $p);
            if ($v !== null && self::str($v) !== '') return [$v, $p];
        }

        // Cadangan generik: objek WANDevice.{i}.*PON*/*Gpon*/*Epon* yang punya RXPower/TXPower.
        foreach (self::instances($doc['InternetGatewayDevice']['WANDevice'] ?? null) as $i => $wan) {
            foreach ($wan as $key => $obj) {
                if (!is_array($obj) || !preg_match('/pon/i', (string) $key)) continue;
                $v = self::child($obj, $leaf);
                if ($v !== null && self::str($v) !== '') return [$v, "InternetGatewayDevice.WANDevice.{$i}.{$key}.{$leaf}"];
            }
        }
        return [null, null];
    }

    /**
     * Konversi nilai mentah ke dBm. Dukungan: dBm langsung ("-21.5", "-21.5 dBm"), 0.1 / 0.01 / 0.001 dBm
     * (bilangan negatif besar, mis. -215 / -2150 / -21500), dan daya positif: 0.1 µW untuk jalur ZTE/CT-COM/
     * CMCC/CU (dBm = 10·log10(v/10000)), µW untuk lainnya (dBm = 10·log10(v/1000)). 0 / tak masuk akal → null.
     */
    public static function toDbm(mixed $raw, string $path = ''): ?float
    {
        $s = self::str($raw);
        if ($s === '' || !preg_match('/-?\d+(?:[.,]\d+)?/', $s, $m)) return null;
        $v = (float) str_replace(',', '.', $m[0]);
        if ($v == 0.0) return null;

        if (stripos($s, 'dbm') !== false) {
            $dbm = $v;
        } elseif (str_starts_with($path, 'Device.Optical.') && !str_contains($path, 'X_')) {
            $dbm = abs($v) > 60 ? $v / 1000 : $v; // TR-181 standar: 0.001 dBm
        } elseif ($v < 0) {
            $dbm = match (true) {
                $v >= -60    => $v,
                $v >= -600   => $v / 10,
                $v >= -6000  => $v / 100,
                $v >= -60000 => $v / 1000,
                default      => null,
            };
        } elseif ($v <= 10 && str_contains($s, '.')) {
            $dbm = $v; // daya positif kecil bertitik desimal (mis. TX "2.35") = dBm
        } else {
            $tenthMicroWatt = (bool) preg_match('/ZTE|CT-COM|CMCC|X_CU_/i', $path);
            $mw = $tenthMicroWatt ? $v / 10000 : $v / 1000;
            $dbm = 10 * log10($mw);
        }
        if ($dbm === null || $dbm < -50 || $dbm > 10) return null;
        return round($dbm, 2);
    }

    public static function classify(?float $rxDbm): string
    {
        if ($rxDbm === null) return 'unknown';
        if ($rxDbm >= -25) return 'normal';
        if ($rxDbm >= -27) return 'lemah';
        return 'kritis';
    }

    public static function statusLabel(string $status): string
    {
        return ['normal' => 'Normal', 'lemah' => 'Lemah', 'kritis' => 'Kritis'][$status] ?? 'Tidak diketahui';
    }

    /** Model data perangkat: 'tr181' bila hanya ada Device.*, selain itu 'tr098'. */
    public static function hostsObject(array $doc): string
    {
        return (!isset($doc['InternetGatewayDevice']) && isset($doc['Device'])) ? 'Device.Hosts.' : 'InternetGatewayDevice.LANDevice.1.Hosts.';
    }
}
