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
 * MODUL PERANGKAT IoT — driver eWeLink / Sonoff (CoolKit Open API v2).
 *
 *  - Domain: cn → https://cn-apia.coolkit.cn, as/us/eu → https://{region}-apia.coolkit.cc
 *  - Header umum: X-CK-Appid, X-CK-Nonce (8 alfanumerik), Content-Type: application/json (POST).
 *  - Sebelum login (login & refresh): Authorization: Sign base64(HMAC-SHA256(body JSON persis, app_secret)).
 *  - Sesudah login: Authorization: Bearer <at>. at berlaku 30 hari, rt 60 hari → di-cache per akun.
 *  - POST /v2/user/login {email|phoneNumber, password, countryCode} → data {at, rt, region, user};
 *    error 10004 = akun di region lain → ulangi login ke data.region.
 *  - POST /v2/user/refresh {rt} → data {at, rt}.
 *  - GET  /v2/device/thing?num=0 → data.thingList[{itemType 1/2 = perangkat, 3 = grup, itemData{deviceid,name,online,params,extra{uiid}}}]
 *  - GET  /v2/device/thing/status?type=1&id=..&params=switch|switches
 *  - POST /v2/device/thing/status {type:1, id, params{...}}
 *
 * Pengaturan per perangkat (key => nilai di capabilities): 'outlet' (kanal switches[], default 0),
 * '<metric>_divisor' (override pembagi, mis. power_divisor).
 */
class EwelinkDriver implements IotDriver
{
    use ReadsAccountConfig;

    public const REGIONS = ['cn', 'as', 'us', 'eu'];

    /** UIID perangkat → tipe. */
    private const UIID_TYPES = [
        5 => 'power_meter', 32 => 'plug', 126 => 'power_meter', 182 => 'plug', 190 => 'plug',
        15 => 'sensor_th', 181 => 'sensor_th', 1770 => 'sensor_th',
        102 => 'sensor_door', 3026 => 'sensor_door',
    ];

    /** UIID yang `switch` berarti kontak pintu (on = terbuka), bukan relay. */
    private const DOOR_UIIDS = [102, 3026];

    private const TIME_BOX = 18;

    public function __construct(IotAccount $account)
    {
        $this->account = $account;
    }

    public static function key(): string { return 'ewelink'; }

    public static function label(): string { return 'eWeLink (Sonoff)'; }

    public static function configFields(): array
    {
        return [
            ['key' => 'region', 'label' => 'Region server', 'type' => 'select', 'secret' => false, 'required' => true,
                'options' => ['as' => 'Asia (as)', 'us' => 'Amerika (us)', 'eu' => 'Eropa (eu)', 'cn' => 'China (cn)'],
                'help' => 'Akun Indonesia umumnya di region Asia. Bila salah, driver otomatis pindah ke region akun.'],
            ['key' => 'app_id', 'label' => 'App ID', 'type' => 'text', 'secret' => false, 'required' => true,
                'help' => 'Dari eWeLink/CoolKit Developer Center (dev.ewelink.cc).'],
            ['key' => 'app_secret', 'label' => 'App Secret', 'type' => 'password', 'secret' => true, 'required' => true],
            ['key' => 'login', 'label' => 'Email / No. HP akun eWeLink', 'type' => 'text', 'secret' => false, 'required' => true,
                'help' => 'No. HP dengan kode negara, mis. +62812xxxx.'],
            ['key' => 'password', 'label' => 'Password akun eWeLink', 'type' => 'password', 'secret' => true, 'required' => true],
            ['key' => 'country_code', 'label' => 'Kode negara', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Default +62.'],
        ];
    }

    public function supportsPolling(): bool { return true; }

    // ───────────────────────────── API publik driver ─────────────────────────────

    public function testConnection(): array
    {
        try {
            if (!$this->cfg('app_id') || !$this->secretValue('app_secret') || !$this->cfg('login') || !$this->secretValue('password')) {
                return ['ok' => false, 'message' => 'App ID/Secret dan akun eWeLink belum lengkap.'];
            }
            Cache::forget($this->cacheKey());
            $s = $this->session();
            return ['ok' => true, 'message' => 'Terhubung ke eWeLink (region ' . $s['region'] . ').'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    public function discover(): array
    {
        $out = [];
        try {
            foreach ($this->things() as $d) {
                $id = (string) ($d['deviceid'] ?? '');
                if ($id === '' || isset($out[$id])) continue;
                $uiid = (int) ($d['extra']['uiid'] ?? 0);
                $params = is_array($d['params'] ?? null) ? $d['params'] : [];
                $values = $this->mapParams($params, $uiid, []);
                $caps = array_keys($values);
                $controllable = !in_array($uiid, self::DOOR_UIIDS, true)
                    && (array_key_exists('switch', $params) || is_array($params['switches'] ?? null));
                if ($controllable) {
                    if (!in_array('power_on', $caps, true)) $caps[] = 'power_on';
                    $caps[] = 'switch';
                }
                $caps = array_values(array_unique($caps));
                if (is_array($params['switches'] ?? null)) $caps['outlet'] = 0;
                $out[$id] = [
                    'external_id'  => $id,
                    'name'         => (string) ($d['name'] ?? $id),
                    'type'         => $this->typeFor($uiid, $caps),
                    'capabilities' => $caps,
                ];
            }
        } catch (\Throwable) {
            // kontrak: jangan melempar
        }
        return array_values($out);
    }

    public function poll(Collection $devices): array
    {
        $out = [];
        if ($devices->isEmpty()) return $out;
        try {
            $wanted = [];
            foreach ($devices as $dev) $wanted[(string) $dev->external_id] = $dev;
            // satu panggilan daftar perangkat sudah memuat online + params semua perangkat
            foreach ($this->things() as $d) {
                $id = (string) ($d['deviceid'] ?? '');
                if (!isset($wanted[$id])) continue;
                $params = is_array($d['params'] ?? null) ? $d['params'] : [];
                $out[$id] = [
                    'online' => (bool) ($d['online'] ?? false),
                    'values' => $this->mapParams($params, (int) ($d['extra']['uiid'] ?? 0), self::caps($wanted[$id])),
                ];
            }
        } catch (\Throwable) {
            // kontrak: jangan melempar — akun bermasalah → hasil kosong
        }
        return $out;
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        try {
            $id = (string) $device->external_id;
            if ($action === 'custom') {
                $params = $payload['params'] ?? null;
                if (!is_array($params) || !$params) return ['ok' => false, 'message' => 'Perintah kustom kosong (butuh params{}).'];
                $this->setParams($id, $params);
                return ['ok' => true, 'message' => 'Perintah kustom terkirim.'];
            }
            if (!in_array($action, ['on', 'off', 'toggle', 'reboot'], true)) {
                return ['ok' => false, 'message' => "Aksi '$action' tidak didukung."];
            }

            $outlet = (int) (self::caps($device)['outlet'] ?? ($payload['outlet'] ?? 0));
            $cur = $this->api('GET', '/v2/device/thing/status', ['type' => 1, 'id' => $id, 'params' => 'switch|switches']);
            $params = is_array($cur['params'] ?? null) ? $cur['params'] : [];
            $multi = is_array($params['switches'] ?? null);
            $state = null;
            if ($multi) {
                foreach ($params['switches'] as $sw) {
                    if ((int) ($sw['outlet'] ?? -1) === $outlet) $state = ($sw['switch'] ?? 'off') === 'on';
                }
            } elseif (array_key_exists('switch', $params)) {
                $state = $params['switch'] === 'on';
            }
            $build = fn (bool $on) => $multi
                ? ['switches' => [['switch' => $on ? 'on' : 'off', 'outlet' => $outlet]]]
                : ['switch' => $on ? 'on' : 'off'];

            switch ($action) {
                case 'on':
                case 'off':
                    $this->setParams($id, $build($action === 'on'));
                    return ['ok' => true, 'message' => 'Saklar ' . strtoupper($action) . '.'];
                case 'toggle':
                    if ($state === null) return ['ok' => false, 'message' => 'Status saklar tidak diketahui.'];
                    $this->setParams($id, $build(!$state));
                    return ['ok' => true, 'message' => 'Saklar ' . ($state ? 'OFF' : 'ON') . '.'];
                case 'reboot':
                    $delay = max(1, min(30, (int) ($payload['delay'] ?? 5)));
                    $this->setParams($id, $build(false));
                    $this->pause($delay);
                    $this->setParams($id, $build(true));
                    return ['ok' => true, 'message' => "Reboot: OFF lalu ON setelah {$delay} detik."];
            }
            return ['ok' => false, 'message' => "Aksi '$action' tidak didukung."];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    // ───────────────────────────── pemetaan ─────────────────────────────

    /** params eWeLink → [metric => float]. */
    public function mapParams(array $params, int $uiid = 0, array $caps = []): array
    {
        $v = [];
        $put = function (string $metric, mixed $raw, float $div = 1) use (&$v, $caps) {
            if (is_string($raw) && in_array(strtolower(trim($raw)), ['unavailable', ''], true)) return;
            $n = self::num($raw);
            if ($n === null) return;
            $o = $caps[$metric . '_divisor'] ?? null;
            $d = is_numeric($o) && (float) $o > 0 ? (float) $o : $div;
            $v[$metric] = round($n / $d, 4);
        };

        $door = in_array($uiid, self::DOOR_UIIDS, true);
        if (array_key_exists('switch', $params)) {
            $put($door ? 'door_open' : 'power_on', $params['switch']);
        } elseif (is_array($params['switches'] ?? null)) {
            $outlet = (int) ($caps['outlet'] ?? 0);
            foreach ($params['switches'] as $sw) {
                if ((int) ($sw['outlet'] ?? -1) === $outlet) $put('power_on', $sw['switch'] ?? null);
            }
        }
        if ($door && array_key_exists('lock', $params)) $put('door_open', $params['lock']); // zigbee: lock 1 = terbuka

        // POW R2/R3, S40, dll: nilai sudah dalam satuan (string)
        foreach (['voltage' => 'voltage', 'current' => 'current', 'power' => 'power'] as $p => $m) {
            if (array_key_exists($p, $params)) $put($m, $params[$p]);
        }
        // DualR3 / SPM: kanal _00 dalam satuan ×100
        foreach (['voltage_00' => 'voltage', 'current_00' => 'current', 'actPow_00' => 'power'] as $p => $m) {
            if (!isset($v[$m]) && array_key_exists($p, $params)) $put($m, $params[$p], 100);
        }
        // TH / sensor suhu
        if (array_key_exists('currentTemperature', $params)) $put('temperature', $params['currentTemperature']);
        elseif (array_key_exists('temperature', $params)) $put('temperature', $params['temperature'], $uiid === 1770 ? 100 : 1);
        if (array_key_exists('currentHumidity', $params)) $put('humidity', $params['currentHumidity']);
        elseif (array_key_exists('humidity', $params)) $put('humidity', $params['humidity'], $uiid === 1770 ? 100 : 1);
        if (array_key_exists('water', $params)) $put('water_leak', $params['water']);
        if (array_key_exists('battery', $params) && is_numeric($params['battery']) && (float) $params['battery'] > 5) {
            $put('battery_pct', $params['battery']);
        }
        if (array_key_exists('rssi', $params)) $put('rssi', $params['rssi']);
        return $v;
    }

    private function typeFor(int $uiid, array $caps): string
    {
        if (isset(self::UIID_TYPES[$uiid])) return self::UIID_TYPES[$uiid];
        if (in_array('door_open', $caps, true)) return 'sensor_door';
        if (in_array('water_leak', $caps, true)) return 'sensor_water';
        if (in_array('temperature', $caps, true) || in_array('humidity', $caps, true)) return 'sensor_th';
        if (in_array('switch', $caps, true)) return in_array('power', $caps, true) ? 'plug' : 'relay';
        if (in_array('power', $caps, true)) return 'power_meter';
        return 'generic';
    }

    private function setParams(string $id, array $params): void
    {
        $this->api('POST', '/v2/device/thing/status', [], ['type' => 1, 'id' => $id, 'params' => $params]);
    }

    /** Semua perangkat (itemType 1 milik sendiri, 2 dibagikan; grup dilewati) → itemData[]. */
    private function things(): array
    {
        $data = $this->api('GET', '/v2/device/thing', ['num' => 0]);
        $out = [];
        foreach ((array) ($data['thingList'] ?? []) as $item) {
            if (!in_array((int) ($item['itemType'] ?? 0), [1, 2], true)) continue;
            if (is_array($item['itemData'] ?? null)) $out[] = $item['itemData'];
        }
        return $out;
    }

    // ───────────────────────────── HTTP + tanda tangan ─────────────────────────────

    public static function baseUrlFor(string $region): string
    {
        $r = in_array($region, self::REGIONS, true) ? $region : 'as';
        return $r === 'cn' ? 'https://cn-apia.coolkit.cn' : "https://{$r}-apia.coolkit.cc";
    }

    /** Authorization: Sign — base64(HMAC-SHA256(body, app_secret)) biner. */
    public static function signBody(string $body, string $appSecret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $appSecret, true));
    }

    private function configuredRegion(): string
    {
        $r = (string) $this->cfg('region', 'as');
        return in_array($r, self::REGIONS, true) ? $r : 'as';
    }

    private function cacheKey(): string
    {
        $conn = $this->account->getConnectionName() ?: config('database.default');
        return 'iot:ewelink:session:' . $conn . ':' . $this->account->getKey() . ':'
            . md5($this->cfg('app_id', '') . '|' . $this->cfg('login', ''));
    }

    private static function nonce(): string
    {
        return Str::random(8);
    }

    /** Sesi {at, rt, region} dari cache atau login baru. */
    private function session(): array
    {
        $s = Cache::get($this->cacheKey());
        if (is_array($s) && !empty($s['at'])) return $s;
        return $this->login();
    }

    private function remember(array $s): array
    {
        Cache::put($this->cacheKey(), $s, now()->addDays(25));
        return $s;
    }

    private function login(): array
    {
        $appId = (string) $this->cfg('app_id', '');
        $secret = (string) $this->secretValue('app_secret');
        $login = trim((string) $this->cfg('login', ''));
        $password = (string) $this->secretValue('password');
        if ($appId === '' || $secret === '' || $login === '' || $password === '') {
            throw new \RuntimeException('App ID/Secret dan akun eWeLink belum lengkap.');
        }
        $cc = (string) $this->cfg('country_code', '+62');
        if ($cc !== '' && $cc[0] !== '+') $cc = '+' . $cc;
        $body = ['password' => $password, 'countryCode' => $cc];
        if (str_contains($login, '@')) {
            $body['email'] = $login;
        } else {
            $phone = preg_replace('/[^\d+]/', '', $login) ?? '';
            if ($phone !== '' && $phone[0] !== '+') $phone = $cc . ltrim($phone, '0');
            $body['phoneNumber'] = $phone;
        }

        $region = $this->configuredRegion();
        for ($i = 0; $i < 2; $i++) {
            $data = $this->signedPost($region, '/v2/user/login', $body, $appId, $secret);
            $err = (int) ($data['error'] ?? -1);
            if ($err === 10004 && !empty($data['data']['region']) && in_array($data['data']['region'], self::REGIONS, true)) {
                $region = (string) $data['data']['region'];
                continue;
            }
            if ($err !== 0 || empty($data['data']['at'])) {
                throw new \RuntimeException('eWeLink login: ' . mb_substr((string) ($data['msg'] ?? 'galat'), 0, 150) . " ($err)");
            }
            $r = (string) ($data['data']['region'] ?? $region);
            return $this->remember([
                'at'     => (string) $data['data']['at'],
                'rt'     => (string) ($data['data']['rt'] ?? ''),
                'region' => in_array($r, self::REGIONS, true) ? $r : $region,
            ]);
        }
        throw new \RuntimeException('eWeLink login: region akun tidak ditemukan.');
    }

    /** Perbarui at dengan rt; gagal → login ulang. */
    private function refresh(array $s): array
    {
        try {
            if (!empty($s['rt'])) {
                $data = $this->signedPost($s['region'], '/v2/user/refresh', ['rt' => $s['rt']],
                    (string) $this->cfg('app_id', ''), (string) $this->secretValue('app_secret'));
                if ((int) ($data['error'] ?? -1) === 0 && !empty($data['data']['at'])) {
                    return $this->remember([
                        'at' => (string) $data['data']['at'], 'rt' => (string) ($data['data']['rt'] ?? $s['rt']), 'region' => $s['region'],
                    ]);
                }
            }
        } catch (\Throwable) {
        }
        Cache::forget($this->cacheKey());
        return $this->login();
    }

    private function signedPost(string $region, string $path, array $body, string $appId, string $secret): array
    {
        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $resp = Http::withHeaders([
            'X-CK-Appid'    => $appId,
            'X-CK-Nonce'    => self::nonce(),
            'Authorization' => 'Sign ' . self::signBody($json, $secret),
        ])->acceptJson()->timeout(10)->connectTimeout(5)
            ->withBody($json, 'application/json')
            ->post(self::baseUrlFor($region) . $path);
        $data = $resp->json();
        if (!is_array($data)) throw new \RuntimeException('eWeLink: respons tidak valid (HTTP ' . $resp->status() . ').');
        return $data;
    }

    /** Panggilan API ber-Bearer; mengembalikan `data`. Token kedaluwarsa (401/402) → refresh lalu ulang sekali. */
    private function api(string $method, string $path, array $query = [], ?array $json = null): mixed
    {
        $s = $this->session();
        for ($i = 0; $i < 2; $i++) {
            $req = Http::withHeaders([
                'X-CK-Appid'    => (string) $this->cfg('app_id', ''),
                'X-CK-Nonce'    => self::nonce(),
                'Authorization' => 'Bearer ' . $s['at'],
            ])->acceptJson()->timeout(10)->connectTimeout(5);
            $url = self::baseUrlFor($s['region']) . $path;
            $resp = strtoupper($method) === 'GET'
                ? $req->get($url, $query)
                : $req->withBody((string) json_encode($json ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/json')->post($url);
            $data = $resp->json();
            if (!is_array($data)) throw new \RuntimeException('eWeLink: respons tidak valid (HTTP ' . $resp->status() . ').');
            $err = (int) ($data['error'] ?? -1);
            if ($err === 0) return $data['data'] ?? [];
            if ($i === 0 && (in_array($err, [401, 402], true) || $resp->status() === 401)) {
                $s = $this->refresh($s);
                continue;
            }
            throw new \RuntimeException('eWeLink: ' . mb_substr((string) ($data['msg'] ?? 'galat'), 0, 150) . " ($err)");
        }
        throw new \RuntimeException('eWeLink: sesi tidak valid.');
    }

    /** Jeda OFF→ON saat reboot (di-override di tes). */
    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }
}
