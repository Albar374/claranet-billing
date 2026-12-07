<?php

namespace App\Support\Features\Iot\Drivers;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Drivers\Concerns\ReadsAccountConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * MODUL PERANGKAT IoT — driver Tuya Cloud (Tuya OpenAPI / IoT Core, proyek "Cloud Development").
 *
 * Tanda tangan (docs Tuya "Signature method", HMAC-SHA256, hex HURUF BESAR):
 *   token API   : sign = HMAC(client_id + t + nonce + stringToSign, secret)
 *   bisnis API  : sign = HMAC(client_id + access_token + t + nonce + stringToSign, secret)
 *   stringToSign = METHOD + "\n" + sha256hex(body) + "\n" + "" (tanpa Signature-Headers) + "\n" + url
 *   url = path + ("?" + query diurutkan alfabet bila ada).
 * Token: GET /v1.0/token?grant_type=1 → access_token + expire_time (dtk), di-cache per akun sampai kedaluwarsa.
 *
 * Pengaturan per perangkat (key => nilai di capabilities, diisi otomatis saat sinkron dari spesifikasi DP):
 *   '<metric>_divisor' (mis. energy_kwh_divisor = 1000, voltage_divisor = 10, current_divisor = 1000),
 *   'switch_code' (kode DP saklar, mis. switch_1).
 */
class TuyaDriver implements IotDriver
{
    use ReadsAccountConfig;

    public const ENDPOINTS = [
        'cn'      => 'https://openapi.tuyacn.com',
        'us'      => 'https://openapi.tuyaus.com',
        'us-east' => 'https://openapi-ueaz.tuyaus.com',
        'eu'      => 'https://openapi.tuyaeu.com',
        'eu-west' => 'https://openapi-weaz.tuyaeu.com',
        'in'      => 'https://openapi.tuyain.com',
        'sg'      => 'https://openapi-sg.iotbing.com',
    ];

    /** Kode DP Tuya → [metric standar, pembagi bawaan]. */
    public const DP_MAP = [
        'switch_1'             => ['power_on', 1],
        'switch'               => ['power_on', 1],
        'cur_voltage'          => ['voltage', 10],
        'cur_current'          => ['current', 1000],   // mA → A
        'cur_power'            => ['power', 10],
        'add_ele'              => ['energy_kwh', 100],
        'total_forward_energy' => ['energy_kwh', 100],
        'va_temperature'       => ['temperature', 10],
        'temp_current'         => ['temperature', 10],
        'va_humidity'          => ['humidity', 1],
        'humidity_value'       => ['humidity', 1],
        'doorcontact_state'    => ['door_open', 1],
        'smoke_sensor_status'  => ['smoke', 1],
        'smoke_sensor_state'   => ['smoke', 1],
        'watersensor_state'    => ['water_leak', 1],
        'battery_percentage'   => ['battery_pct', 1],
        'va_battery'           => ['battery_pct', 1],
    ];

    /** Kategori produk Tuya → tipe perangkat. */
    public const CATEGORY_TYPES = [
        'kg' => 'relay', 'tdq' => 'relay', 'dlq' => 'power_meter', 'zndb' => 'power_meter',
        'cz' => 'plug', 'pc' => 'plug',
        'wsdcg' => 'sensor_th', 'wsdcg_' => 'sensor_th', 'wkcz' => 'sensor_th',
        'mcs' => 'sensor_door', 'ywbj' => 'sensor_smoke', 'sj' => 'sensor_water',
        'ups' => 'ups',
    ];

    private const TIME_BOX = 18;

    public function __construct(IotAccount $account)
    {
        $this->account = $account;
    }

    public static function key(): string { return 'tuya'; }

    public static function label(): string { return 'Tuya Cloud (Smart Life)'; }

    public static function configFields(): array
    {
        return [
            ['key' => 'region', 'label' => 'Data center', 'type' => 'select', 'secret' => false, 'required' => true,
                'options' => [
                    'sg' => 'Singapura (Asia/Indonesia)', 'us' => 'Amerika Barat', 'us-east' => 'Amerika Timur',
                    'eu' => 'Eropa Tengah', 'eu-west' => 'Eropa Barat', 'in' => 'India', 'cn' => 'China',
                ],
                'help' => 'Sesuai data center proyek di Tuya IoT Platform (Cloud → Development → Overview).'],
            ['key' => 'client_id', 'label' => 'Access ID / Client ID', 'type' => 'text', 'secret' => false, 'required' => true,
                'help' => 'Authorization Key proyek Cloud Tuya.'],
            ['key' => 'client_secret', 'label' => 'Access Secret / Client Secret', 'type' => 'password', 'secret' => true, 'required' => true],
            ['key' => 'device_source', 'label' => 'Sumber daftar perangkat', 'type' => 'select', 'secret' => false, 'required' => false,
                'options' => ['associated' => 'Akun aplikasi tertaut (Smart Life/Tuya Smart)', 'project' => 'Semua perangkat proyek'],
                'help' => 'Default: perangkat dari akun aplikasi yang ditautkan ke proyek (Devices → Link App Account).'],
            ['key' => 'device_ids', 'label' => 'Device ID tambahan (opsional)', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Pisahkan dengan koma. Dipakai bila perangkat tidak muncul dari daftar otomatis.'],
        ];
    }

    public function supportsPolling(): bool { return true; }

    // ───────────────────────────── API publik driver ─────────────────────────────

    public function testConnection(): array
    {
        try {
            if (!$this->cfg('client_id') || !$this->secretValue('client_secret')) {
                return ['ok' => false, 'message' => 'Client ID / Secret belum diisi.'];
            }
            $this->forgetToken();
            $this->token();
            return ['ok' => true, 'message' => 'Terhubung ke Tuya Cloud (' . $this->region() . ').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    public function discover(): array
    {
        $out = [];
        try {
            foreach ($this->listDevices() as $d) {
                $id = (string) ($d['id'] ?? '');
                if ($id === '' || isset($out[$id])) continue;
                $status = is_array($d['status'] ?? null) ? $d['status'] : [];
                $caps = $this->capabilitiesFromStatus($status);
                foreach ($this->specDivisors($id) as $k => $v) $caps[$k] = $v;
                $out[$id] = [
                    'external_id'  => $id,
                    'name'         => (string) ($d['name'] ?? $id),
                    'type'         => $this->typeFor((string) ($d['category'] ?? ''), $caps),
                    'capabilities' => $caps,
                ];
            }
        } catch (\Throwable $e) {
            // kontrak: jangan melempar — kembalikan yang sudah didapat
        }
        return array_values($out);
    }

    public function poll(Collection $devices): array
    {
        $out = [];
        $deadline = microtime(true) + self::TIME_BOX;
        foreach ($devices as $device) {
            if (microtime(true) > $deadline) break;
            $id = (string) $device->external_id;
            if ($id === '') continue;
            try {
                $res = $this->api('GET', '/v1.0/devices/' . rawurlencode($id));
                $status = is_array($res['status'] ?? null) ? $res['status'] : null;
                if ($status === null) {
                    $status = $this->api('GET', '/v1.0/devices/' . rawurlencode($id) . '/status');
                    $status = is_array($status) ? $status : [];
                }
                $out[$id] = [
                    'online' => (bool) ($res['online'] ?? true),
                    'values' => $this->mapStatus($status, $device),
                ];
            } catch (\Throwable $e) {
                // satu perangkat gagal → lewati, perangkat lain tetap dipoll
            }
        }
        return $out;
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        try {
            $id = (string) $device->external_id;
            if ($action === 'custom') {
                $cmds = $payload['commands'] ?? (isset($payload['code']) ? [['code' => (string) $payload['code'], 'value' => $payload['value'] ?? null]] : []);
                if (!is_array($cmds) || !$cmds) return ['ok' => false, 'message' => 'Perintah kustom kosong (butuh commands[] atau code/value).'];
                $this->sendCommands($id, array_values($cmds));
                return ['ok' => true, 'message' => 'Perintah kustom terkirim.'];
            }

            $code = $this->switchCode($device);
            switch ($action) {
                case 'on':
                case 'off':
                    $this->sendCommands($id, [['code' => $code, 'value' => $action === 'on']]);
                    return ['ok' => true, 'message' => 'Saklar ' . strtoupper($action) . '.'];
                case 'toggle':
                    $status = $this->api('GET', '/v1.0/devices/' . rawurlencode($id) . '/status');
                    $cur = null;
                    foreach ((array) $status as $s) {
                        if (($s['code'] ?? null) === $code) $cur = (bool) ($s['value'] ?? false);
                    }
                    if ($cur === null) return ['ok' => false, 'message' => "Status saklar ($code) tidak ditemukan."];
                    $this->sendCommands($id, [['code' => $code, 'value' => !$cur]]);
                    return ['ok' => true, 'message' => 'Saklar ' . ($cur ? 'OFF' : 'ON') . '.'];
                case 'reboot':
                    $delay = max(1, min(30, (int) ($payload['delay'] ?? 5)));
                    $this->sendCommands($id, [['code' => $code, 'value' => false]]);
                    $this->pause($delay);
                    $this->sendCommands($id, [['code' => $code, 'value' => true]]);
                    return ['ok' => true, 'message' => "Reboot: OFF lalu ON setelah {$delay} detik."];
            }
            return ['ok' => false, 'message' => "Aksi '$action' tidak didukung."];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    // ───────────────────────────── pemetaan ─────────────────────────────

    /** Status DP [{code,value}] → [metric => float]. */
    public function mapStatus(array $status, ?IotDevice $device = null): array
    {
        $caps = $device ? self::caps($device) : [];
        $switchCode = $caps['switch_code'] ?? null;
        $values = [];
        foreach ($status as $s) {
            $code = (string) ($s['code'] ?? '');
            if (!isset(self::DP_MAP[$code])) continue;
            [$metric, $div] = self::DP_MAP[$code];
            if ($metric === 'power_on') {
                // utamakan switch_code yang dipilih; selain itu switch_1 > switch
                if ($switchCode && $code !== $switchCode) continue;
                if (!$switchCode && $code === 'switch' && isset($values['power_on'])) continue;
            }
            $raw = $s['value'] ?? null;
            if (in_array($metric, ['smoke', 'water_leak'], true) && is_string($raw)) {
                $v = in_array(strtolower($raw), ['alarm', '1'], true) ? 1.0 : 0.0;
            } elseif (in_array($metric, ['smoke', 'water_leak'], true) && is_int($raw)) {
                $v = $raw === 1 ? 1.0 : 0.0; // enum lama: 1 = alarm, 2 = normal
            } else {
                $v = self::num($raw);
            }
            if ($v === null) continue;
            if (!in_array($metric, ['power_on', 'door_open', 'smoke', 'water_leak'], true)) {
                $d = $this->divisor($caps, $metric, $div);
                $v = $d > 0 ? $v / $d : $v;
            }
            $values[$metric] = round((float) $v, 4);
        }
        return $values;
    }

    private function divisor(array $caps, string $metric, float|int $default): float
    {
        $v = $caps[$metric . '_divisor'] ?? ($metric === 'energy_kwh' ? ($caps['energy_divisor'] ?? null) : null);
        return is_numeric($v) && (float) $v > 0 ? (float) $v : (float) $default;
    }

    private function capabilitiesFromStatus(array $status): array
    {
        $caps = [];
        $codes = [];
        foreach ($status as $s) {
            $code = (string) ($s['code'] ?? '');
            $codes[] = $code;
            if (!isset(self::DP_MAP[$code])) continue;
            $caps[] = self::DP_MAP[$code][0];
        }
        $caps = array_values(array_unique($caps));
        if (in_array('power_on', $caps, true)) {
            $caps[] = 'switch';
            $caps['switch_code'] = in_array('switch_1', $codes, true) ? 'switch_1' : 'switch';
        }
        return $caps;
    }

    /** Pembagi dari spesifikasi DP (scale + unit mA) — hanya yang berbeda dari bawaan. Best-effort. */
    private function specDivisors(string $id): array
    {
        $out = [];
        try {
            $spec = $this->api('GET', '/v1.0/devices/' . rawurlencode($id) . '/specifications');
            foreach ((array) ($spec['status'] ?? []) as $dp) {
                $code = (string) ($dp['code'] ?? '');
                if (!isset(self::DP_MAP[$code])) continue;
                [$metric, $default] = self::DP_MAP[$code];
                if (in_array($metric, ['power_on', 'door_open', 'smoke', 'water_leak'], true)) continue;
                $vals = $dp['values'] ?? null;
                if (is_string($vals)) $vals = json_decode($vals, true);
                if (!is_array($vals) || !isset($vals['scale'])) continue;
                $div = 10 ** max(0, min(6, (int) $vals['scale']));
                if ($metric === 'current' && strtolower((string) ($vals['unit'] ?? 'ma')) === 'ma') $div *= 1000;
                if ($div != $default) $out[$metric . '_divisor'] = $div;
            }
        } catch (\Throwable) {
            // tanpa spesifikasi → pembagi bawaan
        }
        return $out;
    }

    private function typeFor(string $category, array $caps): string
    {
        if (isset(self::CATEGORY_TYPES[$category])) {
            $t = self::CATEGORY_TYPES[$category];
            if ($t === 'plug' && in_array('energy_kwh', $caps, true) && !in_array('switch', $caps, true)) return 'power_meter';
            return $t;
        }
        if (in_array('door_open', $caps, true)) return 'sensor_door';
        if (in_array('smoke', $caps, true)) return 'sensor_smoke';
        if (in_array('water_leak', $caps, true)) return 'sensor_water';
        if (in_array('temperature', $caps, true) || in_array('humidity', $caps, true)) return 'sensor_th';
        if (in_array('switch', $caps, true)) return in_array('power', $caps, true) ? 'plug' : 'relay';
        if (in_array('power', $caps, true) || in_array('energy_kwh', $caps, true)) return 'power_meter';
        return 'generic';
    }

    private function switchCode(IotDevice $device): string
    {
        $c = self::caps($device)['switch_code'] ?? null;
        return is_string($c) && $c !== '' ? $c : 'switch_1';
    }

    private function sendCommands(string $id, array $commands): void
    {
        $res = $this->api('POST', '/v1.0/devices/' . rawurlencode($id) . '/commands', [], ['commands' => $commands]);
        if ($res === false) throw new \RuntimeException('Perangkat menolak perintah.');
    }

    /** Daftar perangkat mentah (setiap item: id, name, category, online, status[]). */
    private function listDevices(): array
    {
        $devices = [];
        $source = (string) $this->cfg('device_source', 'associated');
        if ($source === 'project') {
            $lastId = null;
            for ($i = 0; $i < 50; $i++) {
                $q = ['page_size' => 20];
                if ($lastId) $q['last_id'] = $lastId;
                $res = $this->api('GET', '/v1.3/iot-03/devices', $q);
                $list = (array) ($res['list'] ?? $res['devices'] ?? []);
                foreach ($list as $d) $devices[] = $d;
                if (!($res['has_more'] ?? false) || !$list) break;
                $lastId = (string) (end($list)['id'] ?? '');
                if ($lastId === '') break;
            }
        } else {
            $lastRow = null;
            for ($i = 0; $i < 50; $i++) {
                $q = ['size' => 100];
                if ($lastRow) $q['last_row_key'] = $lastRow;
                $res = $this->api('GET', '/v1.0/iot-01/associated-users/devices', $q);
                $list = (array) ($res['devices'] ?? $res['list'] ?? []);
                foreach ($list as $d) $devices[] = $d;
                $lastRow = (string) ($res['last_row_key'] ?? '');
                if (!($res['has_more'] ?? false) || !$list || $lastRow === '') break;
            }
        }
        $known = array_flip(array_map(fn ($d) => (string) ($d['id'] ?? ''), $devices));
        foreach (self::splitList($this->cfg('device_ids', '')) as $extra) {
            if (isset($known[$extra])) continue;
            try {
                $d = $this->api('GET', '/v1.0/devices/' . rawurlencode($extra));
                if (is_array($d)) $devices[] = $d + ['id' => $extra];
            } catch (\Throwable) {
            }
        }
        return $devices;
    }

    // ───────────────────────────── HTTP + tanda tangan ─────────────────────────────

    public function region(): string
    {
        $r = (string) $this->cfg('region', 'sg');
        return isset(self::ENDPOINTS[$r]) ? $r : 'sg';
    }

    public function baseUrl(): string
    {
        $custom = (string) $this->cfg('endpoint', '');
        return $custom !== '' ? rtrim($custom, '/') : self::ENDPOINTS[$this->region()];
    }

    /** path + query terurut (kunci alfabet), tanpa '?' bila tidak ada query. */
    public static function signUrl(string $path, array $query = []): string
    {
        if (!$query) return $path;
        ksort($query, SORT_STRING);
        $parts = [];
        foreach ($query as $k => $v) $parts[] = $k . '=' . (is_bool($v) ? ($v ? 'true' : 'false') : $v);
        return $path . '?' . implode('&', $parts);
    }

    public static function stringToSign(string $method, string $body, string $url): string
    {
        return strtoupper($method) . "\n" . hash('sha256', $body) . "\n" . "\n" . $url;
    }

    public static function sign(string $clientId, string $secret, string $t, string $nonce, string $stringToSign, string $accessToken = ''): string
    {
        return strtoupper(hash_hmac('sha256', $clientId . $accessToken . $t . $nonce . $stringToSign, $secret));
    }

    /**
     * Panggil API bisnis bertanda tangan. Mengembalikan `result`. Token kedaluwarsa/invalid → minta ulang sekali.
     * @throws \RuntimeException
     */
    private function api(string $method, string $path, array $query = [], ?array $json = null, bool $retry = true): mixed
    {
        $token = $this->token();
        $data = $this->signedRequest($method, $path, $query, $json, $token);
        if (!($data['success'] ?? false)) {
            $code = (int) ($data['code'] ?? 0);
            if ($retry && in_array($code, [1010, 1011, 1012], true)) {
                $this->forgetToken();
                return $this->api($method, $path, $query, $json, false);
            }
            throw new \RuntimeException('Tuya: ' . mb_substr((string) ($data['msg'] ?? 'galat'), 0, 150) . ($code ? " ($code)" : ''));
        }
        return $data['result'] ?? null;
    }

    private function signedRequest(string $method, string $path, array $query, ?array $json, string $accessToken): array
    {
        $clientId = (string) $this->cfg('client_id', '');
        $secret = (string) $this->secretValue('client_secret');
        if ($clientId === '' || $secret === '') throw new \RuntimeException('Client ID / Secret belum diisi.');

        $body = $json === null ? '' : (string) json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $url = self::signUrl($path, $query);
        $t = (string) (int) round(microtime(true) * 1000);
        $nonce = Str::lower(str_replace('-', '', (string) Str::uuid()));
        $headers = [
            'client_id'   => $clientId,
            'sign'        => self::sign($clientId, $secret, $t, $nonce, self::stringToSign($method, $body, $url), $accessToken),
            't'           => $t,
            'nonce'       => $nonce,
            'sign_method' => 'HMAC-SHA256',
        ];
        if ($accessToken !== '') $headers['access_token'] = $accessToken;

        $req = Http::withHeaders($headers)->acceptJson()->timeout(10)->connectTimeout(5);
        $full = $this->baseUrl() . $url;
        $m = strtoupper($method);
        if ($m === 'GET') {
            $resp = $req->get($full);
        } elseif ($m === 'DELETE') {
            $resp = $req->delete($full);
        } else {
            // withBody + post()/put(): body persis seperti yang ditandatangani
            $req = $req->withBody($body, 'application/json');
            $resp = $m === 'PUT' ? $req->put($full) : $req->post($full);
        }
        $data = $resp->json();
        if (!is_array($data)) throw new \RuntimeException('Tuya: respons tidak valid (HTTP ' . $resp->status() . ').');
        return $data;
    }

    private function cacheKey(): string
    {
        $conn = $this->account->getConnectionName() ?: config('database.default');
        return 'iot:tuya:token:' . $conn . ':' . $this->account->getKey() . ':' . md5($this->region() . '|' . $this->cfg('client_id', ''));
    }

    private function forgetToken(): void
    {
        Cache::forget($this->cacheKey());
    }

    /** access_token (di-cache sampai expire_time - 60 dtk). */
    private function token(): string
    {
        $cached = Cache::get($this->cacheKey());
        if (is_string($cached) && $cached !== '') return $cached;

        $data = $this->signedRequest('GET', '/v1.0/token', ['grant_type' => 1], null, '');
        if (!($data['success'] ?? false) || empty($data['result']['access_token'])) {
            $code = (int) ($data['code'] ?? 0);
            throw new \RuntimeException('Tuya token: ' . mb_substr((string) ($data['msg'] ?? 'galat'), 0, 150) . ($code ? " ($code)" : ''));
        }
        $tok = (string) $data['result']['access_token'];
        $ttl = max(60, (int) ($data['result']['expire_time'] ?? 7200) - 60);
        Cache::put($this->cacheKey(), $tok, $ttl);
        return $tok;
    }

    /** Jeda antar OFF→ON saat reboot (di-override di tes). */
    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }
}
