<?php

namespace App\Support\Features\Iot\Drivers;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Drivers\Concerns\ReadsAccountConfig;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * SHELLY — dua mode:
 *  - local : HTTP langsung ke perangkat di jaringan (Gen1 `/status`, `/relay/N?turn=`; Gen2/Plus/Pro RPC
 *            `/rpc/Shelly.GetStatus`, `/rpc/Switch.Set`). external_id = "host" atau "host#kanal" (mis. 10.0.0.5#1).
 *            Auth opsional: Gen1 basic, Gen2 digest (user "admin").
 *  - cloud : Shelly Cloud API `https://{server}/device/all_status` & `/device/status` (auth_key),
 *            kontrol `/device/relay/control`. external_id = device id (opsional "#kanal").
 */
class ShellyDriver implements IotDriver
{
    use ReadsAccountConfig;

    /** Batas waktu total satu putaran poll (detik) — pemanggil memberi ±20 dtk per akun. */
    protected float $budget = 18.0;

    public function __construct(IotAccount $account)
    {
        $this->account = $account;
    }

    public static function key(): string { return 'shelly'; }

    public static function label(): string { return 'Shelly (lokal / Shelly Cloud)'; }

    public static function configFields(): array
    {
        return [
            ['key' => 'mode', 'label' => 'Mode koneksi', 'type' => 'select', 'secret' => false, 'required' => true,
                'options' => ['local' => 'Lokal (HTTP ke IP perangkat)', 'cloud' => 'Shelly Cloud'],
                'help' => 'Lokal: server billing harus bisa menjangkau IP perangkat (VPN/route). Cloud: pakai auth key dari aplikasi Shelly.'],
            ['key' => 'hosts', 'label' => 'Daftar IP/host perangkat (mode lokal)', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Pisahkan dengan koma, mis. 10.10.1.20, 10.10.2.21:8080. Dipakai saat "Sinkronkan perangkat".'],
            ['key' => 'generation', 'label' => 'Generasi perangkat (mode lokal)', 'type' => 'select', 'secret' => false, 'required' => false,
                'options' => ['auto' => 'Deteksi otomatis', '1' => 'Gen1 (Shelly 1/1PM/2.5/Plug S/H&T/EM)', '2' => 'Gen2+ (Plus/Pro/Gen3)']],
            ['key' => 'username', 'label' => 'Username (mode lokal, opsional)', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Gen2+ selalu "admin". Kosongkan bila perangkat tanpa login.'],
            ['key' => 'password', 'label' => 'Password perangkat (mode lokal, opsional)', 'type' => 'password', 'secret' => true, 'required' => false],
            ['key' => 'cloud_server', 'label' => 'Server Shelly Cloud', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Mis. shelly-49-eu.shelly.cloud (aplikasi Shelly → Settings → Authorization cloud key).'],
            ['key' => 'auth_key', 'label' => 'Cloud auth key', 'type' => 'password', 'secret' => true, 'required' => false],
            ['key' => 'timeout', 'label' => 'Batas waktu per perangkat (detik)', 'type' => 'number', 'secret' => false, 'required' => false,
                'help' => 'Default 4.'],
        ];
    }

    public function supportsPolling(): bool { return true; }

    protected function mode(): string
    {
        return $this->cfg('mode', 'local') === 'cloud' ? 'cloud' : 'local';
    }

    protected function timeout(): int
    {
        return max(1, min(15, (int) $this->cfg('timeout', 4)));
    }

    /* ======================================================================= API kontrak */

    public function testConnection(): array
    {
        try {
            if ($this->mode() === 'cloud') {
                if (!$this->cloudServer() || !$this->secretValue('auth_key')) {
                    return ['ok' => false, 'message' => 'Server cloud & auth key wajib diisi.'];
                }
                $all = $this->cloudAllStatus();
                if ($all === null) return ['ok' => false, 'message' => 'Shelly Cloud menolak permintaan (cek server & auth key).'];
                return ['ok' => true, 'message' => 'Terhubung ke Shelly Cloud · ' . count($all) . ' perangkat terlihat.'];
            }
            $hosts = self::splitList($this->cfg('hosts', ''));
            if (!$hosts) return ['ok' => false, 'message' => 'Isi daftar IP/host perangkat terlebih dahulu.'];
            $ok = 0; $fail = [];
            foreach (array_slice($hosts, 0, 10) as $h) {
                $info = $this->localInfo($h);
                $info ? $ok++ : $fail[] = $h;
            }
            return $fail
                ? ['ok' => $ok > 0, 'message' => "Terjangkau {$ok}, gagal: " . implode(', ', $fail)]
                : ['ok' => true, 'message' => "Semua {$ok} perangkat terjangkau."];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    public function discover(): array
    {
        $out = [];
        try {
            if ($this->mode() === 'cloud') {
                foreach ($this->cloudAllStatus() ?? [] as $id => $st) {
                    if (!is_array($st)) continue;
                    foreach ($this->describe((string) $id, $st, 'Shelly ' . $id) as $row) $out[] = $row;
                }
                return $out;
            }
            foreach (self::splitList($this->cfg('hosts', '')) as $host) {
                $info = $this->localInfo($host);
                if (!$info) continue;
                $st = $this->localStatus($host);
                if ($st === null) continue;
                $name = trim((string) ($info['name'] ?? '')) ?: ('Shelly ' . ($info['type'] ?? $info['model'] ?? $info['app'] ?? '') . ' ' . $host);
                foreach ($this->describe($host, $st, trim($name)) as $row) $out[] = $row;
            }
        } catch (\Throwable) {
            // jangan lempar — kembalikan yang sudah terkumpul
        }
        return $out;
    }

    public function poll(Collection $devices): array
    {
        $out = [];
        $deadline = microtime(true) + $this->budget;
        try {
            if ($this->mode() === 'cloud') {
                $all = $this->cloudAllStatus();
                foreach ($devices as $d) {
                    [$id, $ch] = self::splitId((string) $d->external_id);
                    if ($all === null) {
                        // all_status gagal → coba per perangkat (Shelly Cloud membatasi ±1 req/dtk)
                        if (microtime(true) > $deadline) break;
                        $st = $this->cloudDeviceStatus($id);
                        $out[$d->external_id] = $st === null
                            ? ['online' => false, 'values' => []]
                            : ['online' => (bool) ($st['_online'] ?? true), 'values' => self::mapStatus($st, $ch)];
                        continue;
                    }
                    $st = $all[$id] ?? null;
                    if (!is_array($st)) { $out[$d->external_id] = ['online' => false, 'values' => []]; continue; }
                    $online = data_get($st, 'cloud.connected');
                    $out[$d->external_id] = ['online' => $online === null ? true : (bool) $online, 'values' => self::mapStatus($st, $ch)];
                }
                return $out;
            }

            // lokal: satu permintaan status per host (beberapa kanal berbagi host)
            $cache = [];
            foreach ($devices as $d) {
                [$host, $ch] = self::splitId((string) $d->external_id);
                if (!array_key_exists($host, $cache)) {
                    if (microtime(true) > $deadline) break;
                    $cache[$host] = $this->localStatus($host);
                }
                $st = $cache[$host];
                $out[$d->external_id] = $st === null
                    ? ['online' => false, 'values' => []]
                    : ['online' => true, 'values' => self::mapStatus($st, $ch)];
            }
        } catch (\Throwable) {
            // tandai sisa sebagai tidak terbaca — jangan lempar
        }
        return $out;
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        try {
            if (!in_array($action, ['on', 'off', 'toggle', 'reboot'], true)) {
                return ['ok' => false, 'message' => "Aksi '{$action}' tidak didukung Shelly."];
            }
            [$id, $ch] = self::splitId((string) $device->external_id);

            if ($this->mode() === 'cloud') {
                if ($action === 'reboot') return ['ok' => false, 'message' => 'Reboot tidak tersedia lewat Shelly Cloud API.'];
                if ($action === 'toggle') {
                    $lv = $device->last_values ?? [];
                    if (is_string($lv)) $lv = json_decode($lv, true) ?: [];
                    $action = ((float) ($lv['power_on'] ?? 0)) >= 1 ? 'off' : 'on';
                }
                $res = $this->cloudPost('/device/relay/control', ['id' => $id, 'channel' => $ch, 'turn' => $action]);
                return $res !== null
                    ? ['ok' => true, 'message' => 'Perintah ' . strtoupper($action) . ' terkirim via Shelly Cloud.']
                    : ['ok' => false, 'message' => 'Shelly Cloud menolak perintah.'];
            }

            $gen = $this->generation($id);
            if ($gen === null) return ['ok' => false, 'message' => "Perangkat {$id} tidak terjangkau."];
            if ($gen >= 2) {
                $path = match ($action) {
                    'on'     => "/rpc/Switch.Set?id={$ch}&on=true",
                    'off'    => "/rpc/Switch.Set?id={$ch}&on=false",
                    'toggle' => "/rpc/Switch.Toggle?id={$ch}",
                    'reboot' => '/rpc/Shelly.Reboot',
                };
            } else {
                $path = $action === 'reboot' ? '/reboot' : "/relay/{$ch}?turn={$action}";
            }
            $resp = $this->localRequest($id, $gen)->get($this->baseUrl($id) . $path);
            return $resp->successful()
                ? ['ok' => true, 'message' => 'Perintah ' . strtoupper($action) . ' diterima perangkat.']
                : ['ok' => false, 'message' => 'Perangkat menolak perintah (HTTP ' . $resp->status() . ').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    /* ======================================================================= pemetaan (murni) */

    /** "host#2" → ['host', 2]; tanpa kanal → kanal 0. */
    public static function splitId(string $externalId): array
    {
        if (preg_match('/^(.+)#(\d+)$/', $externalId, $m)) return [$m[1], (int) $m[2]];
        return [$externalId, 0];
    }

    /**
     * Petakan status Shelly (Gen1 `/status`, Gen2 `Shelly.GetStatus`, atau device_status cloud) → metric standar
     * untuk kanal $ch.
     */
    public static function mapStatus(array $st, int $ch = 0): array
    {
        $v = [];
        $put = function (string $k, mixed $x, float $mul = 1.0) use (&$v) {
            $n = self::num($x);
            if ($n !== null) $v[$k] = round($n * $mul, 4);
        };

        $isGen2 = false;
        foreach (array_keys($st) as $k) {
            if (is_string($k) && str_contains($k, ':')) { $isGen2 = true; break; }
        }

        if ($isGen2) {
            if (isset($st["switch:{$ch}"]) && is_array($st["switch:{$ch}"])) {
                $s = $st["switch:{$ch}"];
                $put('power_on', $s['output'] ?? null);
                $put('power', $s['apower'] ?? null);
                $put('voltage', $s['voltage'] ?? null);
                $put('current', $s['current'] ?? null);
                $put('energy_kwh', data_get($s, 'aenergy.total'), 0.001);  // Wh → kWh
            }
            if (isset($st["pm1:{$ch}"]) && is_array($st["pm1:{$ch}"])) {
                $s = $st["pm1:{$ch}"];
                $put('power', $s['apower'] ?? null);
                $put('voltage', $s['voltage'] ?? null);
                $put('current', $s['current'] ?? null);
                $put('energy_kwh', data_get($s, 'aenergy.total'), 0.001);
            }
            if (isset($st["em1:{$ch}"]) && is_array($st["em1:{$ch}"])) {
                $s = $st["em1:{$ch}"];
                $put('power', $s['act_power'] ?? null);
                $put('voltage', $s['voltage'] ?? null);
                $put('current', $s['current'] ?? null);
                $put('energy_kwh', data_get($st, "em1data:{$ch}.total_act_energy"), 0.001);
            }
            if (isset($st["em:{$ch}"]) && is_array($st["em:{$ch}"])) {
                $s = $st["em:{$ch}"];
                $put('power', $s['total_act_power'] ?? null);
                $put('current', $s['total_current'] ?? null);
                $put('voltage', $s['a_voltage'] ?? null);
                $put('energy_kwh', data_get($st, "emdata:{$ch}.total_act"), 0.001);
            }
            if (isset($st["temperature:{$ch}"])) $put('temperature', data_get($st, "temperature:{$ch}.tC"));
            if (isset($st["humidity:{$ch}"]))    $put('humidity', data_get($st, "humidity:{$ch}.rh"));
            if (isset($st["smoke:{$ch}"]))       $put('smoke', data_get($st, "smoke:{$ch}.alarm"));
            if (isset($st["flood:{$ch}"]))       $put('water_leak', data_get($st, "flood:{$ch}.alarm"));
            if (isset($st["window:{$ch}"]))      $put('door_open', data_get($st, "window:{$ch}.open"));
            if (isset($st["devicepower:0"]))     $put('battery_pct', data_get($st, 'devicepower:0.battery.percent'));
            $put('rssi', data_get($st, 'wifi.rssi'));
            return $v;
        }

        // Gen1
        if (isset($st['relays'][$ch]) && is_array($st['relays'][$ch])) $put('power_on', $st['relays'][$ch]['ison'] ?? null);
        if (isset($st['meters'][$ch]) && is_array($st['meters'][$ch])) {
            $m = $st['meters'][$ch];
            if (($m['is_valid'] ?? true) !== false) {
                $put('power', $m['power'] ?? null);
                $put('energy_kwh', $m['total'] ?? null, 1 / 60000);     // watt-menit → kWh
            }
        }
        if (isset($st['emeters'][$ch]) && is_array($st['emeters'][$ch])) {
            $m = $st['emeters'][$ch];
            $put('power', $m['power'] ?? null);
            $put('voltage', $m['voltage'] ?? null);
            $put('current', $m['current'] ?? null);
            $put('energy_kwh', $m['total'] ?? null, 0.001);            // Wh → kWh
        }
        if (!isset($v['voltage']) && isset($st['voltage']) && !is_array($st['voltage'])) $put('voltage', $st['voltage']);
        // H&T / sensor eksternal (add-on DS18B20 / DHT22)
        if (isset($st['tmp']) && is_array($st['tmp']) && ($st['tmp']['is_valid'] ?? true) !== false) {
            $put('temperature', $st['tmp']['tC'] ?? ((($st['tmp']['units'] ?? 'C') === 'C') ? ($st['tmp']['value'] ?? null) : null));
        }
        if (!isset($v['temperature']) && isset($st['ext_temperature']) && is_array($st['ext_temperature'])) {
            $first = reset($st['ext_temperature']);
            if (is_array($first)) $put('temperature', $first['tC'] ?? null);
        }
        if (isset($st['hum']) && is_array($st['hum']) && ($st['hum']['is_valid'] ?? true) !== false) $put('humidity', $st['hum']['value'] ?? null);
        if (!isset($v['humidity']) && isset($st['ext_humidity']) && is_array($st['ext_humidity'])) {
            $first = reset($st['ext_humidity']);
            if (is_array($first)) $put('humidity', $first['hum'] ?? null);
        }
        // Door/Window
        if (isset($st['sensor']['state'])) $put('door_open', $st['sensor']['state'] === 'open' ? 1 : 0);
        if (array_key_exists('flood', $st) && !is_array($st['flood'])) $put('water_leak', $st['flood']);
        if (array_key_exists('smoke', $st) && !is_array($st['smoke'])) $put('smoke', $st['smoke']);
        if (isset($st['bat']) && is_array($st['bat'])) $put('battery_pct', $st['bat']['value'] ?? null);
        $put('rssi', data_get($st, 'wifi_sta.rssi'));
        return $v;
    }

    /**
     * Uraikan satu perangkat fisik → baris discover (satu per kanal relay/meter, minimal satu).
     * @return array<int, array{external_id:string,name:string,type:string,capabilities:array}>
     */
    public function describe(string $id, array $st, string $name): array
    {
        $isGen2 = false;
        foreach (array_keys($st) as $k) if (is_string($k) && str_contains($k, ':')) { $isGen2 = true; break; }

        $channels = [];
        if ($isGen2) {
            foreach (array_keys($st) as $k) {
                if (is_string($k) && preg_match('/^(switch|pm1|em1|em):(\d+)$/', $k, $m)) $channels[(int) $m[2]] = true;
            }
        } else {
            $n = max(count((array) ($st['relays'] ?? [])), count((array) ($st['emeters'] ?? [])));
            for ($i = 0; $i < $n; $i++) $channels[$i] = true;
        }
        if (!$channels) $channels[0] = true;
        ksort($channels);
        $multi = count($channels) > 1;

        $rows = [];
        foreach (array_keys($channels) as $ch) {
            $vals = self::mapStatus($st, $ch);
            $caps = array_keys($vals);
            if (isset($vals['power_on'])) $caps[] = 'switch';
            $type = match (true) {
                isset($vals['power_on'])                        => isset($vals['power']) ? 'plug' : 'relay',
                isset($vals['power']) || isset($vals['energy_kwh']) => 'power_meter',
                isset($vals['door_open'])                       => 'sensor_door',
                isset($vals['smoke'])                           => 'sensor_smoke',
                isset($vals['water_leak'])                      => 'sensor_water',
                isset($vals['temperature']) || isset($vals['humidity']) => 'sensor_th',
                default                                         => 'generic',
            };
            $rows[] = [
                'external_id'  => $ch === 0 ? $id : "{$id}#{$ch}",
                'name'         => $multi ? "{$name} (kanal " . ($ch + 1) . ')' : $name,
                'type'         => $type,
                'capabilities' => array_values(array_unique($caps)),
            ];
        }
        return $rows;
    }

    /* ======================================================================= lokal */

    protected function baseUrl(string $host): string
    {
        $host = preg_replace('#^https?://#i', '', trim($host));
        return 'http://' . rtrim((string) $host, '/');
    }

    protected function localRequest(string $host, ?int $gen = null): PendingRequest
    {
        $req = Http::timeout($this->timeout())->connectTimeout(min(3, $this->timeout()))->acceptJson();
        $pass = $this->secretValue('password');
        if ($pass !== null) {
            $user = (string) $this->cfg('username', '') ?: 'admin';
            $req = ($gen ?? 1) >= 2 ? $req->withDigestAuth('admin', $pass) : $req->withBasicAuth($user, $pass);
        }
        return $req;
    }

    /** GET /shelly (tanpa auth) → info perangkat, null bila tidak terjangkau. */
    protected function localInfo(string $host): ?array
    {
        try {
            $r = Http::timeout($this->timeout())->connectTimeout(min(3, $this->timeout()))->acceptJson()->get($this->baseUrl($host) . '/shelly');
            $j = $r->successful() ? $r->json() : null;
            if (!is_array($j)) return null;
            $gen = (int) ($j['gen'] ?? 1);
            Cache::put($this->genCacheKey($host), max(1, $gen), now()->addDay());
            return $j;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function genCacheKey(string $host): string
    {
        return 'iot:shelly:gen:' . md5($host);
    }

    /** 1 / 2 (Gen2+) atau null bila tidak terjangkau. */
    protected function generation(string $host): ?int
    {
        $cfg = (string) $this->cfg('generation', 'auto');
        if ($cfg === '1' || $cfg === '2') return (int) $cfg;
        $g = Cache::get($this->genCacheKey($host));
        if ($g) return (int) $g;
        $info = $this->localInfo($host);
        return $info ? max(1, (int) ($info['gen'] ?? 1)) : null;
    }

    /** Status lengkap perangkat lokal (Gen1 /status atau Gen2 Shelly.GetStatus), null bila gagal. */
    protected function localStatus(string $host): ?array
    {
        try {
            $gen = $this->generation($host);
            if ($gen === null) return null;
            $path = $gen >= 2 ? '/rpc/Shelly.GetStatus' : '/status';
            $r = $this->localRequest($host, $gen)->get($this->baseUrl($host) . $path);
            $j = $r->successful() ? $r->json() : null;
            return is_array($j) ? $j : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /* ======================================================================= cloud */

    protected function cloudServer(): ?string
    {
        $s = trim((string) $this->cfg('cloud_server', ''));
        $s = preg_replace('#^https?://#i', '', $s);
        $s = rtrim((string) $s, '/');
        return $s !== '' && preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $s) ? $s : null;
    }

    /** POST form ke Shelly Cloud; kembalikan `data` bila isok, null bila gagal. auth_key dikirim di body (bukan URL). */
    protected function cloudPost(string $path, array $form): ?array
    {
        $server = $this->cloudServer();
        $key = $this->secretValue('auth_key');
        if (!$server || !$key) return null;
        try {
            $r = Http::timeout(10)->connectTimeout(5)->asForm()->acceptJson()
                ->post("https://{$server}{$path}", $form + ['auth_key' => $key]);
            $j = $r->json();
            if (!$r->successful() || !is_array($j) || empty($j['isok'])) return null;
            return is_array($j['data'] ?? null) ? $j['data'] : [];
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,array>|null  device id => status */
    protected function cloudAllStatus(): ?array
    {
        $d = $this->cloudPost('/device/all_status', []);
        if ($d === null) return null;
        $list = $d['devices_status'] ?? [];
        return is_array($list) ? $list : [];
    }

    protected function cloudDeviceStatus(string $id): ?array
    {
        $d = $this->cloudPost('/device/status', ['id' => $id]);
        if ($d === null) return null;
        $st = is_array($d['device_status'] ?? null) ? $d['device_status'] : [];
        $st['_online'] = (bool) ($d['online'] ?? true);
        return $st;
    }
}
