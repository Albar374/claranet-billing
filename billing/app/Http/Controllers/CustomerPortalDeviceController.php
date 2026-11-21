<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\GenieacsService;
use Illuminate\Http\Request;

class CustomerPortalDeviceController extends Controller
{
    private function customer(): Customer
    {
        return Customer::findOrFail(session('customer_portal_id'));
    }

    public function index()
    {
        $customer = $this->customer();
        $device   = null;
        $raw      = null;
        $error    = null;

        if ($customer->genieacs_device_id) {
            try {
                $svc = new GenieacsService();
                $raw = $svc->getDevice($customer->genieacs_device_id);
                if ($raw) {
                    $device = $this->mapDevice($raw);
                } else {
                    $error = 'Perangkat tidak ditemukan di GenieACS.';
                }
            } catch (\Throwable $e) {
                $error = 'Tidak dapat terhubung ke server GenieACS.';
            }
        }

        return view('portal.device', compact('customer', 'device', 'raw', 'error'));
    }

    public function setWifi(Request $request)
    {
        $customer = $this->customer();

        if (!$customer->genieacs_device_id) {
            return back()->with('error', 'Perangkat belum tersedia.');
        }

        $data = $request->validate([
            'ssid'     => 'required|string|min:1|max:32',
            'password' => 'nullable|string|min:8|max:63',
        ], [
            'ssid.required' => 'Nama WiFi wajib diisi.',
            'ssid.max'      => 'Nama WiFi maksimal 32 karakter.',
            'password.min'  => 'Password WiFi minimal 8 karakter.',
            'password.max'  => 'Password WiFi maksimal 63 karakter.',
        ]);

        try {
            $svc = new GenieacsService();
            $id  = $customer->genieacs_device_id;
            $raw = $svc->getDevice($id);

            if (!$raw) {
                return back()->with('error', 'Perangkat tidak ditemukan di server GenieACS.');
            }

            // Deteksi path SSID yang tersedia di perangkat
            $ssidCandidates = [
                'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
                'Device.WiFi.SSID.1.SSID',
            ];
            $ssidPath = $ssidCandidates[0];
            foreach ($ssidCandidates as $c) {
                if (GenieacsService::param($raw, $c) !== null) { $ssidPath = $c; break; }
            }

            // Deteksi path password yang tersedia di perangkat
            $passCandidates = [
                'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase',
                'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase',
                'Device.WiFi.AccessPoint.1.Security.KeyPassphrase',
            ];
            $passPath = $passCandidates[0];
            foreach ($passCandidates as $c) {
                if (GenieacsService::param($raw, $c) !== null) { $passPath = $c; break; }
            }

            $params = [[$ssidPath, $data['ssid'], 'xsd:string']];
            if (!empty($data['password'])) {
                $params[] = [$passPath, $data['password'], 'xsd:string'];
            }

            $result = $svc->setParameter($id, $params);
            if ($result['ok']) {
                // Best-effort: bangunkan perangkat agar langsung mengambil task
                try { $svc->sendConnectionRequest($id); } catch (\Throwable) {}
                return back()->with('success', 'Nama WiFi' . (!empty($data['password']) ? ' dan password' : '') . ' berhasil diubah. Perangkat akan memproses perubahan dalam beberapa detik.');
            }
            return back()->with('error', 'Gagal mengirim perintah ke perangkat' . ($result['error'] ? ': ' . $result['error'] : '. Pastikan perangkat online.'));
        } catch (\Throwable $e) {
            return back()->with('error', 'Error: ' . $e->getMessage());
        }
    }

    private function mapDevice(array $d): array
    {
        $p = fn(...$paths) => collect($paths)
            ->map(fn($path) => GenieacsService::param($d, $path))
            ->first(fn($v) => $v !== null && $v !== '');

        // RX Power
        $rxRaw   = $p('VirtualParameters.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPONLinkConfig.RXPower',
            'InternetGatewayDevice.X_ZTE-COM_PON.RXPower');
        $rxPower = '-';
        if ($rxRaw !== null && $rxRaw !== '') {
            $val = (float) $rxRaw;
            $rxPower = ($val > -100 && $val < 100) ? round($val, 2) . ' dBm' : round($val * 0.1 - 30, 2) . ' dBm';
        }

        // Connected hosts
        $hosts      = [];
        $lanDevices = $d['InternetGatewayDevice']['LANDevice'] ?? [];
        foreach ($lanDevices as $lanKey => $lan) {
            if (!is_array($lan)) continue;
            $hostTable = $lan['Hosts']['Host'] ?? [];
            foreach ($hostTable as $hk => $h) {
                if (!is_numeric($hk) && $hk !== '1') continue;
                $mac      = $h['MACAddress']['_value'] ?? ($h['MACAddress']['value'][1] ?? null);
                $ip       = $h['IPAddress']['_value']  ?? ($h['IPAddress']['value'][1]  ?? null);
                $hostname = $h['HostName']['_value']   ?? ($h['HostName']['value'][1]   ?? null);
                $active   = $h['Active']['_value']     ?? ($h['Active']['value'][1]     ?? null);
                if ($mac || $ip) {
                    $hosts[] = [
                        'mac'      => $mac      ?? '-',
                        'ip'       => $ip       ?? '-',
                        'hostname' => $hostname ?? '-',
                        'active'   => filter_var($active, FILTER_VALIDATE_BOOLEAN),
                    ];
                }
            }
        }

        return [
            'id'           => $d['_id'] ?? '-',
            'manufacturer' => $p('InternetGatewayDevice.DeviceInfo.Manufacturer', 'Device.DeviceInfo.Manufacturer') ?? '-',
            'model'        => $p('InternetGatewayDevice.DeviceInfo.ModelName',    'Device.DeviceInfo.ModelName')    ?? '-',
            'serial'       => $p('VirtualParameters.getSerialNumber', 'InternetGatewayDevice.DeviceInfo.SerialNumber', 'Device.DeviceInfo.SerialNumber') ?? '-',
            'firmware'     => $p('InternetGatewayDevice.DeviceInfo.SoftwareVersion', 'Device.DeviceInfo.SoftwareVersion') ?? '-',
            'ip_wan'       => $p('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress',
                                 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.ExternalIPAddress') ?? '-',
            'pppoe_user'   => $p('VirtualParameters.pppoeUsername', 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username') ?? '-',
            'rx_power'     => $rxPower,
            'ssid'         => $p('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', 'Device.WiFi.SSID.1.SSID') ?? '-',
            'ssid_pass'    => $p('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase',
                                 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase') ?? '',
            'ssid_param'   => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
            'last_inform'  => isset($d['_lastInform']) ? date('d M Y H:i', strtotime($d['_lastInform'])) : '-',
            'temperature'  => (($t = $p('VirtualParameters.gettemp')) !== null) ? $t . ' °C' : '-',
            'uptime'       => $p('InternetGatewayDevice.DeviceInfo.UpTime', 'Device.DeviceInfo.UpTime'),
            'hosts'        => $hosts,
        ];
    }
}
