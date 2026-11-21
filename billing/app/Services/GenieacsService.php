<?php
namespace App\Services;

use App\Models\Setting;

class GenieacsService
{
    private string $baseUrl;
    private ?string $username;
    private ?string $password;

    public function __construct()
    {
        $scheme        = Setting::get('genieacs_scheme', 'http');
        $host          = Setting::get('genieacs_host',   '127.0.0.1');
        $port          = Setting::get('genieacs_port',   '7557');
        $this->baseUrl = "$scheme://$host:$port";
        $this->username = Setting::get('genieacs_username') ?: null;
        $this->password = Setting::get('genieacs_password') ?: null;
    }

    private function request(string $method, string $path, array $body = []): array
    {
        $url  = $this->baseUrl . $path;
        $opts = [
            'http' => [
                'method'  => $method,
                'timeout' => 10,
                'ignore_errors' => true,
                'header'  => "Content-Type: application/json\r\n" .
                             "Accept: application/json\r\n" .
                             ($this->username ? 'Authorization: Basic ' . base64_encode("{$this->username}:{$this->password}") . "\r\n" : ''),
            ],
        ];
        if (!empty($body)) {
            $opts['http']['content'] = json_encode($body);
        }
        $ctx      = stream_context_create($opts);
        $raw      = @file_get_contents($url, false, $ctx);
        $code     = 0;
        if (isset($http_response_header)) {
            preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0] ?? '', $m);
            $code = (int) ($m[1] ?? 0);
        }
        if ($raw === false) return ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'Tidak dapat terhubung ke GenieACS'];
        $data = json_decode($raw, true);
        return ['ok' => $code >= 200 && $code < 300, 'code' => $code, 'data' => $data, 'error' => $code >= 400 ? ($data['message'] ?? "HTTP $code") : null];
    }

    public function ping(): bool
    {
        $r = $this->request('GET', '/devices?limit=1');
        return $r['ok'] || $r['code'] === 404;
    }

    public function getDevices(string $query = '', int $limit = 100, int $skip = 0): array
    {
        $params = "limit=$limit&skip=$skip";
        if ($query) $params .= '&query=' . urlencode($query);
        $r = $this->request('GET', "/devices?$params");
        return $r['ok'] ? ($r['data'] ?? []) : [];
    }

    /**
     * Ambil SEMUA device dengan paginasi otomatis (loop skip per batch).
     * GenieACS NBI mengembalikan maksimal sesuai limit per request, jadi tanpa
     * loop ini hanya page pertama yang terambil. Ada safety cap supaya tidak
     * loop tak terbatas kalau server mengembalikan data aneh.
     */
    public function getAllDevices(string $query = '', int $batch = 500, int $maxBatches = 200): array
    {
        $all  = [];
        $skip = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $page = $this->getDevices($query, $batch, $skip);
            if (empty($page)) break;
            foreach ($page as $d) $all[] = $d;
            if (count($page) < $batch) break; // batch terakhir
            $skip += $batch;
        }
        return $all;
    }

    public function getDevice(string $id): ?array
    {
        $query = urlencode(json_encode(['_id' => $id]));
        $r = $this->request('GET', "/devices?query=$query&limit=1");
        if (!$r['ok'] || empty($r['data'])) return null;
        return $r['data'][0] ?? null;
    }

    public function countDevices(string $query = ''): int
    {
        $params = $query ? '?query=' . urlencode($query) : '';
        $r = $this->request('GET', "/devices$params");
        return $r['ok'] ? count($r['data'] ?? []) : 0;
    }

    public function reboot(string $id): bool
    {
        $r = $this->request('POST', '/devices/' . urlencode($id) . '/tasks', ['name' => 'reboot']);
        if ($r['ok']) {
            try { $this->sendConnectionRequest($id); } catch (\Throwable) {}
        }
        return $r['ok'];
    }

    public function factoryReset(string $id): bool
    {
        $r = $this->request('POST', '/devices/' . urlencode($id) . '/tasks', ['name' => 'factoryReset']);
        if ($r['ok']) {
            try { $this->sendConnectionRequest($id); } catch (\Throwable) {}
        }
        return $r['ok'];
    }

    public function refreshObject(string $id, string $objectName = ''): bool
    {
        $body = ['name' => 'refreshObject', 'objectName' => $objectName];
        $r = $this->request('POST', '/devices/' . urlencode($id) . '/tasks', $body);
        if ($r['ok']) {
            try { $this->sendConnectionRequest($id); } catch (\Throwable) {}
        }
        return $r['ok'];
    }

    /**
     * Create a setParameterValues task.
     * Does NOT use ?connection_request so the task is always queued even if
     * the device is behind NAT. Use sendConnectionRequest() separately to
     * try to wake the device up immediately (best-effort).
     *
     * Returns ['ok' => bool, 'error' => string|null, 'code' => int]
     */
    public function setParameter(string $id, array $params): array
    {
        $body = ['name' => 'setParameterValues', 'parameterValues' => $params];
        $r    = $this->request('POST', '/devices/' . urlencode($id) . '/tasks', $body);
        return [
            'ok'    => $r['ok'],
            'code'  => $r['code'],
            'error' => $r['error'] ?? null,
        ];
    }

    /**
     * Ask GenieACS to send a TR-069 connection request to the device.
     * This is best-effort: if the device is behind NAT it will likely fail
     * (GenieACS returns 200 or 504). We ignore failures.
     */
    public function sendConnectionRequest(string $id): bool
    {
        $r = $this->request('POST', '/devices/' . urlencode($id) . '/tasks?connection_request',
            ['name' => 'getParameterValues', 'parameterNames' => ['InternetGatewayDevice.DeviceInfo.UpTime']]);
        return $r['ok'];
    }

    public function deleteDevice(string $id): bool
    {
        $r = $this->request('DELETE', '/devices/' . urlencode($id));
        return $r['ok'];
    }

    /** Find a device by its PPPoE username across known TR-069 parameter paths */
    public function findDeviceByPppoeUsername(string $username): ?array
    {
        // Cek beberapa kemungkinan lokasi username PPPoE. Banyak perangkat menyimpan
        // username di VirtualParameters (yang dipakai untuk tampilan daftar) atau pada
        // instance WAN selain .1, sehingga query path mentah saja sering gagal cocok.
        $query = json_encode(['$or' => [
            ['VirtualParameters.pppoeUsername._value' => $username],
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username._value' => $username],
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.2.Username._value' => $username],
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Username._value' => $username],
            ['Device.PPP.Interface.1.Username._value' => $username],
        ]]);
        $r = $this->request('GET', '/devices?query=' . urlencode($query) . '&limit=1');
        if ($r['ok'] && !empty($r['data'])) {
            return $r['data'][0] ?? null;
        }

        // Fallback: cocokkan case-insensitive (sebagian perangkat menyimpan username
        // dengan beda huruf besar/kecil dari data sistem).
        $rx    = '^' . preg_quote($username, '/') . '$';
        $query = json_encode(['$or' => [
            ['VirtualParameters.pppoeUsername._value' => ['$regex' => $rx, '$options' => 'i']],
            ['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username._value' => ['$regex' => $rx, '$options' => 'i']],
            ['Device.PPP.Interface.1.Username._value' => ['$regex' => $rx, '$options' => 'i']],
        ]]);
        $r = $this->request('GET', '/devices?query=' . urlencode($query) . '&limit=1');
        if (!$r['ok'] || empty($r['data'])) return null;
        return $r['data'][0] ?? null;
    }

    /** Extract a flat value from nested GenieACS parameter tree */
    public static function param(array $device, string $path): mixed
    {
        $parts = explode('.', $path);
        $node  = $device;
        foreach ($parts as $p) {
            if (!isset($node[$p])) return null;
            $node = $node[$p];
        }
        return $node['_value'] ?? $node['value'][1] ?? (is_array($node) ? null : $node);
    }
}
