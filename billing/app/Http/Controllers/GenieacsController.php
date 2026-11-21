<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Setting;
use App\Services\GenieacsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GenieacsController extends Controller
{
    public function index()
    {
        $scheme  = Setting::get('genieacs_scheme',  'http');
        $host    = Setting::get('genieacs_host',    '127.0.0.1');
        $uiPort  = Setting::get('genieacs_ui_port', '3000');
        $url     = "$scheme://$host:$uiPort";
        return view('genieacs.index', compact('url'));
    }

    public function settings()
    {
        $settings = [
            'genieacs_scheme'    => Setting::get('genieacs_scheme',    'http'),
            'genieacs_host'      => Setting::get('genieacs_host',      '127.0.0.1'),
            'genieacs_port'      => Setting::get('genieacs_port',      '7557'),
            'genieacs_cwmp_port' => Setting::get('genieacs_cwmp_port', '7547'),
            'genieacs_ui_port'   => Setting::get('genieacs_ui_port',   '3000'),
            'genieacs_username'  => Setting::get('genieacs_username',  ''),
            'genieacs_password'  => Setting::get('genieacs_password',  ''),
        ];
        return view('genieacs.settings', compact('settings'));
    }

    public function saveSettings(Request $request)
    {
        $request->validate([
            'genieacs_host' => 'required|string',
            'genieacs_port' => 'required|integer|min:1|max:65535',
        ]);

        Setting::set('genieacs_scheme',    $request->input('genieacs_scheme', 'http'),        'GenieACS Scheme',    'text', 'genieacs');
        Setting::set('genieacs_host',      trim($request->input('genieacs_host')),             'GenieACS Host',      'text', 'genieacs');
        Setting::set('genieacs_port',      (int) $request->input('genieacs_port',    7557),   'GenieACS NBI Port',  'text', 'genieacs');
        Setting::set('genieacs_cwmp_port', (int) $request->input('genieacs_cwmp_port', 7547), 'GenieACS CWMP Port', 'text', 'genieacs');
        Setting::set('genieacs_ui_port',   (int) $request->input('genieacs_ui_port',  3000),  'GenieACS UI Port',   'text', 'genieacs');
        Setting::set('genieacs_username',  trim($request->input('genieacs_username', '')),    'GenieACS Username',  'text', 'genieacs');
        Setting::set('genieacs_password',  $request->input('genieacs_password', ''),          'GenieACS Password',  'text', 'genieacs');

        return redirect()->route('genieacs.settings')->with('success', 'Konfigurasi GenieACS berhasil disimpan.');
    }

    public function testConnection()
    {
        $svc = new GenieacsService();
        $ok  = $svc->ping();
        return response()->json(['ok' => $ok, 'url' => Setting::get('genieacs_url')]);
    }

    /** Map a raw GenieACS device array to our display format */
    private function mapDevice(array $d): array
    {
        $p = fn(...$paths) => collect($paths)
            ->map(fn($path) => GenieacsService::param($d, $path))
            ->first(fn($v) => $v !== null && $v !== '');

        // RX Power
        $rxRaw = $p(
            'VirtualParameters.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPONLinkConfig.RXPower',
            'InternetGatewayDevice.X_ZTE-COM_PON.RXPower',
            'InternetGatewayDevice.X_CMCC_ONU.OpticalRxPower'
        );
        $rxPower = '-';
        if ($rxRaw !== null && $rxRaw !== '') {
            $val = (float) $rxRaw;
            if ($val > -100 && $val < 100) {
                $rxPower = round($val, 2) . ' dBm';
            } else {
                $rxPower = round($val * 0.1 - 30, 2) . ' dBm';
            }
        }

        $ssid = $p(
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
            'Device.WiFi.SSID.1.SSID'
        );
        $pppoeUser = $p(
            'VirtualParameters.pppoeUsername',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username',
            'Device.PPP.Interface.1.Username'
        );
        $pppoeIp = $p(
            'VirtualParameters.pppoeIP',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress',
            'Device.PPP.Interface.1.IPCP.LocalIPAddress'
        );
        $serial = $p(
            'VirtualParameters.getSerialNumber',
            'InternetGatewayDevice.DeviceInfo.SerialNumber',
            'Device.DeviceInfo.SerialNumber'
        );

        return [
            'id'          => $d['_id'] ?? '-',
            'manufacturer'=> $p('InternetGatewayDevice.DeviceInfo.Manufacturer', 'Device.DeviceInfo.Manufacturer') ?? '-',
            'model'       => $p('InternetGatewayDevice.DeviceInfo.ModelName', 'Device.DeviceInfo.ModelName') ?? '-',
            'serial'      => $serial ?? '-',
            'firmware'    => $p('InternetGatewayDevice.DeviceInfo.SoftwareVersion', 'Device.DeviceInfo.SoftwareVersion') ?? '-',
            'ip_wan'      => $p('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.ExternalIPAddress', 'Device.IP.Interfaces.1.IPv4Addresses.1.IPAddress') ?? '-',
            'rx_power'    => $rxPower,
            'ssid'        => $ssid ?? '-',
            'pppoe_user'  => $pppoeUser ?? '-',
            'pppoe_ip'    => $pppoeIp ?? '-',
            'last_inform' => isset($d['_lastInform']) ? date('d M Y H:i', strtotime($d['_lastInform'])) : '-',
            'registered'  => isset($d['_registered']) ? date('d M Y', strtotime($d['_registered'])) : '-',
            'tags'        => $d['_tags'] ?? [],
            'model_class' => $d['_deviceId']['_ProductClass'] ?? $p('InternetGatewayDevice.DeviceInfo.ProductClass', 'Device.DeviceInfo.ProductClass') ?? '-',
            'temperature' => (($t = $p('VirtualParameters.gettemp')) !== null) ? $t . ' °C' : '-',
            'pon_type'    => $p('VirtualParameters.getponmode') ?? (str_contains(($d['_id'] ?? ''), 'GPON') ? 'GPON' : '-'),
            'ssid_pass'   => $p('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase', 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase') ?? '',
            'pppoe_pass'  => $p('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Password', 'VirtualParameters.pppoePassword') ?? '',
        ];
    }

    /**
     * True jika perangkat berupa DISCOVERYSERVICE (hasil discovery) yang datanya
     * masih kosong / belum lengkap — tidak punya identitas perangkat sama sekali.
     * Dipakai untuk menyaring agar tidak tampil di daftar GenieACS.
     */
    private function isEmptyDiscovery(array $d): bool
    {
        $modelClass = strtoupper((string) ($d['model_class'] ?? ''));
        if (!str_contains($modelClass, 'DISCOVERYSERVICE')) {
            return false;
        }
        // Anggap belum lengkap bila semua field identitas kosong/'-'.
        $blank = fn($v) => $v === null || $v === '' || $v === '-';
        return $blank($d['serial'] ?? '-')
            && $blank($d['manufacturer'] ?? '-')
            && $blank($d['model'] ?? '-')
            && $blank($d['pppoe_user'] ?? '-')
            && $blank($d['ssid'] ?? '-');
    }

    /** AJAX: list devices */
    public function devices(Request $request)
    {
        $search  = $request->input('search', '');
        $limit   = (int) $request->input('limit', 50);
        $skip    = (int) $request->input('skip', 0);
        $refresh = $request->boolean('refresh');

        $cacheKey = 'genieacs_devices_' . md5("$search|$limit|$skip");
        $ttl      = 120; // 2 menit

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if ($cached) {
            // Auto-link tetap dijalankan walau data dari cache (murah: cocokkan pppoe → pelanggan).
            $this->autoLinkDevicesByPppoe($cached['devices']);
            return response()->json([
                'devices'   => $cached['devices'],
                'total'     => $cached['total'],
                'cached'    => true,
                'cached_at' => $cached['at'],
            ]);
        }

        $svc     = new GenieacsService();
        $query   = $search ? json_encode(['_id' => ['$regex' => $search]]) : '';
        // Ambil SEMUA device (paginasi otomatis), bukan hanya page pertama —
        // sebelumnya hanya limit pertama yang terambil sehingga total salah (mis. 33).
        $devices = $svc->getAllDevices($query);
        $result  = array_map(fn($d) => $this->mapDevice($d), $devices);

        // Sembunyikan perangkat DISCOVERYSERVICE yang datanya belum lengkap / kosong
        // (placeholder hasil discovery yang belum register penuh).
        $result = array_values(array_filter($result, fn($d) => !$this->isEmptyDiscovery($d)));

        // Auto-link: perangkat dgn ID PPPoE yang cocok pelanggan (belum tertaut) → taut otomatis.
        $this->autoLinkDevicesByPppoe($result);

        // Attach customer info
        $deviceIds   = array_column($result, 'id');
        $customerMap = Customer::whereIn('genieacs_device_id', $deviceIds)
            ->select('id', 'customer_id', 'name', 'genieacs_device_id')
            ->get()
            ->keyBy('genieacs_device_id');

        $result = array_map(function ($d) use ($customerMap) {
            $cust = $customerMap[$d['id']] ?? null;
            $d['customer_name']  = $cust?->name;
            $d['customer_db_id'] = $cust?->id;
            $d['customer_uid']   = $cust?->customer_id;
            return $d;
        }, $result);

        $payload = ['devices' => $result, 'total' => count($result), 'at' => now()->toDateTimeString()];
        // Hanya cache jika tidak ada pencarian (full list)
        if (!$search) {
            Cache::put($cacheKey, $payload, $ttl);
        }

        return response()->json([
            'devices'   => $result,
            'total'     => count($result),
            'cached'    => false,
            'cached_at' => null,
        ]);
    }

    /**
     * Auto-link: untuk tiap perangkat yang punya ID PPPoE, cari pelanggan dgn
     * pppoe_username sama yang BELUM tertaut, lalu set genieacs_device_id otomatis.
     * Memakai data pppoe_user yang sudah dipetakan (tanpa panggilan ekstra ke ACS).
     */
    private function autoLinkDevicesByPppoe(array $devices): void
    {
        // Peta pppoe_username (lowercase) → device_id dari daftar perangkat.
        $userToDevice = [];
        foreach ($devices as $d) {
            $u = trim((string) ($d['pppoe_user'] ?? ''));
            if ($u === '' || $u === '-') continue;
            $key = mb_strtolower($u);
            // Kalau ada duplikat pppoe di beberapa device, ambil yang pertama (skip sisanya).
            if (!isset($userToDevice[$key])) $userToDevice[$key] = $d['id'];
        }
        if (empty($userToDevice)) return;

        // Pelanggan ber-pppoe yang BELUM tertaut & pppoe-nya ada di daftar device.
        $customers = Customer::whereNull('genieacs_device_id')
            ->whereNotNull('pppoe_username')
            ->where('pppoe_username', '!=', '')
            ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(pppoe_username)'), array_keys($userToDevice))
            ->get(['id', 'pppoe_username']);

        foreach ($customers as $c) {
            $deviceId = $userToDevice[mb_strtolower($c->pppoe_username)] ?? null;
            if (!$deviceId) continue;
            // Lepas device ini dari pelanggan lain (jaga 1:1), lalu tautkan.
            Customer::where('genieacs_device_id', $deviceId)->where('id', '!=', $c->id)->update(['genieacs_device_id' => null]);
            $c->update(['genieacs_device_id' => $deviceId]);
            Cache::forget('genieacs_device_' . md5($deviceId));
        }
    }

    /** AJAX: device detail */
    public function device(string $id)
    {
        $svc    = new GenieacsService();
        $device = $svc->getDevice($id);
        if (!$device) return response()->json(['error' => 'Device tidak ditemukan'], 404);
        return response()->json($device);
    }

    /** AJAX: reboot */
    public function reboot(Request $request)
    {
        $id  = $request->input('id');
        $svc = new GenieacsService();
        $ok  = $svc->reboot($id);
        return response()->json(['ok' => $ok]);
    }

    /** AJAX: factory reset */
    public function factoryReset(Request $request)
    {
        $id  = $request->input('id');
        $svc = new GenieacsService();
        $ok  = $svc->factoryReset($id);
        return response()->json(['ok' => $ok]);
    }

    /** AJAX: refresh parameters */
    public function refresh(Request $request)
    {
        $id  = $request->input('id');
        $svc = new GenieacsService();
        $ok  = $svc->refreshObject($id, '');
        return response()->json(['ok' => $ok]);
    }

    /** AJAX: delete device */
    public function deleteDevice(Request $request)
    {
        $id  = $request->input('id');
        $svc = new GenieacsService();
        $ok  = $svc->deleteDevice($id);
        return response()->json(['ok' => $ok]);
    }

    /** AJAX: bulk delete devices */
    public function deleteDevicesBulk(Request $request)
    {
        $ids = (array) $request->input('ids', []);
        $ids = array_values(array_filter(array_map('strval', $ids)));

        if (empty($ids)) {
            return response()->json(['ok' => false, 'message' => 'Tidak ada perangkat dipilih.'], 422);
        }

        $svc     = new GenieacsService();
        $deleted = 0;
        $failed  = [];

        foreach ($ids as $id) {
            if ($svc->deleteDevice($id)) {
                // Lepas tautan ke pelanggan bila ada
                Customer::where('genieacs_device_id', $id)->update(['genieacs_device_id' => null]);
                $deleted++;
            } else {
                $failed[] = $id;
            }
        }

        return response()->json([
            'ok'      => $deleted > 0,
            'deleted' => $deleted,
            'failed'  => count($failed),
            'message' => $deleted . ' perangkat dihapus' . (count($failed) ? ', ' . count($failed) . ' gagal' : '') . '.',
        ]);
    }

    /** AJAX: set WiFi SSID + password for customer's TR-069 device */
    public function setWifi(Request $request, Customer $customer)
    {
        $request->validate([
            'ssid'     => 'required|string|max:32',
            'password' => 'required|string|min:8|max:64',
        ]);

        if (!$customer->genieacs_device_id) {
            return response()->json(['ok' => false, 'message' => 'Perangkat TR-069 belum dikonfigurasi']);
        }

        $svc = new GenieacsService();
        $raw = $svc->getDevice($customer->genieacs_device_id);

        if (!$raw) {
            return response()->json(['ok' => false, 'message' => 'Perangkat tidak ditemukan di GenieACS']);
        }

        $ssid = $request->input('ssid');
        $pass = $request->input('password');

        // Detect which SSID path exists in device tree
        $ssidCandidates = [
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
            'Device.WiFi.SSID.1.SSID',
        ];
        $ssidPath = null;
        foreach ($ssidCandidates as $path) {
            if (GenieacsService::param($raw, $path) !== null) { $ssidPath = $path; break; }
        }
        $ssidPath = $ssidPath ?? $ssidCandidates[0];

        // Detect which password path exists
        $passCandidates = [
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase',
            'Device.WiFi.AccessPoint.1.Security.KeyPassphrase',
        ];
        $passPath = null;
        foreach ($passCandidates as $path) {
            if (GenieacsService::param($raw, $path) !== null) { $passPath = $path; break; }
        }
        $passPath = $passPath ?? $passCandidates[0];

        $params = [
            [$ssidPath, $ssid, 'xsd:string'],
            [$passPath, $pass, 'xsd:string'],
        ];

        $result = $svc->setParameter($customer->genieacs_device_id, $params);

        if ($result['ok']) {
            Cache::forget('genieacs_device_' . md5($customer->genieacs_device_id));
            // Best-effort: wake device up immediately so it picks up the task
            try { $svc->sendConnectionRequest($customer->genieacs_device_id); } catch (\Throwable) {}
        }

        return response()->json([
            'ok'      => $result['ok'],
            'message' => $result['ok']
                ? 'SSID dan password WiFi berhasil dikirim ke perangkat'
                : ('Gagal mengirim perintah ke perangkat' . ($result['error'] ? ': ' . $result['error'] : '')),
        ]);
    }

    /** AJAX: set parameter values on device */
    public function setParam(Request $request)
    {
        $id     = $request->input('id');
        $params = $request->input('params', []);
        if (!$id || empty($params)) {
            return response()->json(['ok' => false, 'message' => 'Parameter tidak valid']);
        }
        $svc    = new GenieacsService();
        $result = $svc->setParameter($id, $params);
        if ($result['ok']) {
            try { $svc->sendConnectionRequest($id); } catch (\Throwable) {}
        }
        return response()->json([
            'ok'      => $result['ok'],
            'message' => $result['ok']
                ? 'Berhasil disimpan ke perangkat'
                : ('Gagal mengirim ke perangkat' . ($result['error'] ? ': ' . $result['error'] : '')),
        ]);
    }

    /** AJAX: search customers for linking */
    public function customerSearch(Request $request)
    {
        $q = trim($request->input('q', ''));
        $sz = safe_zone_ids(); $sr = safe_reseller_ids();
        $customers = Customer::query()
            ->when($q, fn($query) => $query
                ->where('name', 'like', "%$q%")
                ->orWhere('customer_id', 'like', "%$q%")
                ->orWhere('pppoe_username', 'like', "%$q%"))
            ->when($sz !== null, fn($query) => $query->where(fn($q) =>
                $q->where(fn($i) => $i->whereNull('reseller_id')->whereIn('zone_id', $sz))
                  ->orWhere(fn($i) => $i->whereNotNull('reseller_id')->whereIn('reseller_id', $sr))
            ))
            ->select('id', 'customer_id', 'name', 'pppoe_username', 'genieacs_device_id')
            ->orderBy('name')
            ->limit(20)
            ->get();
        return response()->json($customers);
    }

    /** AJAX: link/unlink device to customer */
    public function linkCustomer(Request $request)
    {
        $deviceId   = $request->input('device_id');
        $customerId = $request->input('customer_id'); // null = unlink

        if (!$deviceId) {
            return response()->json(['ok' => false, 'message' => 'Device ID wajib diisi']);
        }

        // Remove any existing link for this device
        Customer::where('genieacs_device_id', $deviceId)->update(['genieacs_device_id' => null]);

        if ($customerId) {
            $customer = Customer::find($customerId);
            if (!$customer) {
                return response()->json(['ok' => false, 'message' => 'Pelanggan tidak ditemukan']);
            }
            $customer->update(['genieacs_device_id' => $deviceId]);
            return response()->json(['ok' => true, 'customer_name' => $customer->name]);
        }

        return response()->json(['ok' => true, 'customer_name' => null]);
    }

    /** AJAX: get GenieACS device data for a customer (used on customer detail page) */
    public function customerDevice(Request $request, Customer $customer)
    {
        if (!$customer->genieacs_device_id) {
            return response()->json(['error' => 'no_device'], 404);
        }

        $cacheKey = 'genieacs_device_' . md5($customer->genieacs_device_id);
        $ttl      = 300; // 5 menit

        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if ($cached) {
            return response()->json([
                'device'     => $cached['device'],
                'cached'     => true,
                'cached_at'  => $cached['at'],
            ]);
        }

        $svc = new GenieacsService();
        $raw = $svc->getDevice($customer->genieacs_device_id);
        if (!$raw) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $device = $this->mapDevice($raw);
        Cache::put($cacheKey, ['device' => $device, 'at' => now()->toDateTimeString()], $ttl);

        return response()->json(['device' => $device, 'cached' => false, 'cached_at' => null]);
    }

    /** AJAX: auto-link a customer to a GenieACS device by matching PPPoE username */
    public function autoLinkByPppoe(Customer $customer)
    {
        if (!$customer->pppoe_username) {
            return response()->json(['ok' => false, 'message' => 'Pelanggan tidak memiliki PPPoE username.']);
        }

        try {
            $svc    = new GenieacsService();
            $device = $svc->findDeviceByPppoeUsername($customer->pppoe_username);
        } catch (\Throwable) {
            return response()->json(['ok' => false, 'message' => 'Gagal terhubung ke GenieACS.']);
        }

        if (!$device) {
            return response()->json(['ok' => false, 'message' => 'Tidak ada perangkat GenieACS dengan PPPoE "' . $customer->pppoe_username . '".']);
        }

        $deviceId = $device['_id'];

        // Unlink device from any other customer first
        Customer::where('genieacs_device_id', $deviceId)->where('id', '!=', $customer->id)->update(['genieacs_device_id' => null]);

        $customer->update(['genieacs_device_id' => $deviceId]);

        Cache::forget('genieacs_device_' . md5($deviceId));

        return response()->json([
            'ok'        => true,
            'device_id' => $deviceId,
            'message'   => 'Perangkat TR-069 berhasil ditautkan otomatis.',
        ]);
    }

    /** AJAX: auto-link ALL customers that have pppoe_username but no genieacs_device_id */
    public function syncAllPppoe()
    {
        $customers = Customer::whereNotNull('pppoe_username')
            ->where('pppoe_username', '!=', '')
            ->whereNull('genieacs_device_id')
            ->get(['id', 'pppoe_username']);

        if ($customers->isEmpty()) {
            return response()->json(['ok' => true, 'linked' => 0, 'skipped' => 0, 'message' => 'Semua pelanggan sudah tertaut atau tidak ada pppoe_username.']);
        }

        $svc     = new GenieacsService();
        $linked  = 0;
        $skipped = 0;

        foreach ($customers as $c) {
            try {
                $device = $svc->findDeviceByPppoeUsername($c->pppoe_username);
            } catch (\Throwable) {
                $skipped++;
                continue;
            }

            if (!$device) {
                $skipped++;
                continue;
            }

            $deviceId = $device['_id'];
            Customer::where('genieacs_device_id', $deviceId)->where('id', '!=', $c->id)->update(['genieacs_device_id' => null]);
            $c->update(['genieacs_device_id' => $deviceId]);
            Cache::forget('genieacs_device_' . md5($deviceId));
            $linked++;
        }

        return response()->json([
            'ok'      => true,
            'linked'  => $linked,
            'skipped' => $skipped,
            'message' => "Selesai: {$linked} ditautkan, {$skipped} tidak ditemukan.",
        ]);
    }
}
