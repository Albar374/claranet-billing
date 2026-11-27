<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\GenieacsService;
use App\Support\Features\Device\DeviceInsights;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * DeviceInsights: parsing perangkat tersambung (TR-098 / TR-181) & daya optik (ZTE, Huawei, TR-181, generik)
 * dari fixture dokumen GenieACS, plus kontrak C2 pada GET /api/pelanggan/device (GenieACS tiruan).
 */
class DeviceInsightsTest extends IntegrasiTestCase
{
    private static function v($value, string $type = 'xsd:string'): array
    {
        return ['_value' => $value, '_type' => $type, '_timestamp' => '2026-11-28T00:00:00.000Z'];
    }

    private function tr098(): array
    {
        return [
            '_id' => 'ZTE-F660-1',
            'InternetGatewayDevice' => [
                'DeviceInfo' => ['Manufacturer' => self::v('ZTE'), 'ModelName' => self::v('F660')],
                'LANDevice' => ['1' => ['_object' => true, 'Hosts' => ['Host' => [
                    '_object' => true,
                    '1' => ['HostName' => self::v('android-hp'), 'MACAddress' => self::v('aa:bb:cc:00:00:01'), 'IPAddress' => self::v('192.168.1.2'),
                        'InterfaceType' => self::v('802.11'), 'Active' => self::v(true, 'xsd:boolean')],
                    '2' => ['HostName' => self::v('PC-KANTOR'), 'MACAddress' => self::v('AA-BB-CC-00-00-02'), 'IPAddress' => self::v('192.168.1.3'),
                        'InterfaceType' => self::v('Ethernet'), 'Active' => self::v('0')],
                    '3' => ['HostName' => self::v(''), 'MACAddress' => self::v(''), 'IPAddress' => self::v('')], // kosong → dilewati
                    '4' => ['HostName' => self::v('android-hp'), 'MACAddress' => self::v('AA:BB:CC:00:00:01'), 'IPAddress' => self::v('192.168.1.2'),
                        'InterfaceType' => self::v('802.11'), 'Active' => self::v('false')], // duplikat MAC
                ]]]],
                'WANDevice' => ['1' => [
                    'X_ZTE-COM_WANPONInterfaceConfig' => ['RXPower' => self::v(79, 'xsd:unsignedInt'), 'TXPower' => self::v(20000, 'xsd:unsignedInt')],
                ]],
            ],
        ];
    }

    public function test_hosts_tr098(): void
    {
        $hosts = DeviceInsights::hosts($this->tr098());
        $this->assertCount(2, $hosts);
        $this->assertSame(['name' => 'android-hp', 'mac' => 'AA:BB:CC:00:00:01', 'ip' => '192.168.1.2', 'interface' => 'wifi', 'active' => true], $hosts[0]);
        $this->assertSame(['name' => 'PC-KANTOR', 'mac' => 'AA:BB:CC:00:00:02', 'ip' => '192.168.1.3', 'interface' => 'lan', 'active' => false], $hosts[1]);
    }

    public function test_hosts_tr181(): void
    {
        $doc = ['Device' => ['Hosts' => ['Host' => [
            '1' => ['PhysAddress' => self::v('11:22:33:44:55:66'), 'IPAddress' => self::v('10.0.0.5'), 'HostName' => self::v('laptop'),
                'Layer1Interface' => self::v('Device.WiFi.Radio.1'), 'Active' => self::v(true, 'xsd:boolean')],
            '2' => ['PhysAddress' => self::v('11:22:33:44:55:77'), 'IPAddress' => self::v('10.0.0.6'),
                'Layer1Interface' => self::v('Device.Ethernet.Interface.2'), 'Active' => self::v(true, 'xsd:boolean')],
        ]]]];
        $hosts = DeviceInsights::hosts($doc);
        $this->assertCount(2, $hosts);
        $this->assertSame('wifi', $hosts[0]['interface']);
        $this->assertSame('laptop', $hosts[0]['name']);
        $this->assertSame('lan', $hosts[1]['interface']);
        $this->assertSame('Perangkat tanpa nama', $hosts[1]['name']);
        $this->assertSame([], DeviceInsights::hosts([]));
    }

    public function test_optik_zte_satuan_01_mikrowatt(): void
    {
        $o = DeviceInsights::optical($this->tr098());
        $this->assertEqualsWithDelta(-21.02, $o['rx_power_dbm'], 0.01); // 7.9 µW
        $this->assertEqualsWithDelta(3.01, $o['tx_power_dbm'], 0.01);   // 2 mW
        $this->assertSame('normal', $o['status']);
    }

    public function test_optik_huawei_dbm_langsung(): void
    {
        $doc = ['InternetGatewayDevice' => ['WANDevice' => ['1' => ['X_GponInterafceConfig' => [
            'RXPower' => self::v('-26.10'), 'TXPower' => self::v('2.35'),
        ]]]]];
        $o = DeviceInsights::optical($doc);
        $this->assertSame(-26.1, $o['rx_power_dbm']);
        $this->assertSame(2.35, $o['tx_power_dbm']);
        $this->assertSame('lemah', $o['status']);
    }

    public function test_optik_tr181_dan_satuan_lain(): void
    {
        $doc = ['Device' => ['Optical' => ['Interface' => ['1' => [
            'OpticalSignalLevel' => self::v(-28500, 'xsd:int'), 'TransmitOpticalLevel' => self::v(2100, 'xsd:int'),
        ]]]]];
        $o = DeviceInsights::optical($doc);
        $this->assertSame(-28.5, $o['rx_power_dbm']);
        $this->assertSame(2.1, $o['tx_power_dbm']);
        $this->assertSame('kritis', $o['status']);

        $this->assertSame(-21.5, DeviceInsights::toDbm('-215'));       // 0.1 dBm
        $this->assertSame(-21.5, DeviceInsights::toDbm('-21.5 dBm'));
        $this->assertNull(DeviceInsights::toDbm('0'));
        $this->assertNull(DeviceInsights::toDbm(''));
        $this->assertNull(DeviceInsights::optical([]));
        $this->assertSame('unknown', DeviceInsights::classify(null));
        $this->assertSame('normal', DeviceInsights::classify(-25.0));
        $this->assertSame('lemah', DeviceInsights::classify(-27.0));
        $this->assertSame('kritis', DeviceInsights::classify(-27.01));
    }

    public function test_optik_generik_wandevice_pon(): void
    {
        $doc = ['InternetGatewayDevice' => ['WANDevice' => ['1' => ['X_VENDOR_EPONInterfaceConfig' => ['RXPower' => self::v('-19.5')]]]]];
        $o = DeviceInsights::optical($doc);
        $this->assertSame(-19.5, $o['rx_power_dbm']);
        $this->assertNull($o['tx_power_dbm']);
    }

    // ── API C2 ───────────────────────────────────────────────────────────────

    private function api(Customer $c): array
    {
        $this->app['auth']->forgetGuards();
        return ['Authorization' => 'Bearer ' . $c->createToken('mobile-a')->plainTextToken, 'Accept' => 'application/json'];
    }

    public function test_api_device_memuat_hosts_dan_optical(): void
    {
        $this->instance(GenieacsService::class, new FakeGenieacsDevice($this->tr098()));
        $c = Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', ['genieacs_device_id' => 'ZTE-F660-1']));

        $this->getJson('/api/pelanggan/device', $this->api($c))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'device' => ['manufacturer', 'model', 'rx_power', 'ssid', 'hosts' => [['name', 'mac', 'ip', 'interface', 'active']],
                    'optical' => ['rx_power_dbm', 'tx_power_dbm', 'status']],
                'hosts' => [['name', 'mac', 'ip', 'interface', 'active']],
                'optical' => ['rx_power_dbm', 'tx_power_dbm', 'status'],
            ])
            ->assertJsonPath('hosts.0.interface', 'wifi')
            ->assertJsonPath('optical.status', 'normal');
    }

    public function test_api_device_tanpa_data(): void
    {
        $this->instance(GenieacsService::class, new FakeGenieacsDevice(['_id' => 'X']));
        $c = Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', ['genieacs_device_id' => 'X']));
        $this->getJson('/api/pelanggan/device', $this->api($c))->assertOk()
            ->assertJsonPath('hosts', [])->assertJsonPath('optical', null)
            ->assertJsonPath('device.hosts', [])->assertJsonPath('device.optical', null);

        $none = Customer::on('mysql')->findOrFail($this->insertCustomer('mysql', []));
        $this->getJson('/api/pelanggan/device', $this->api($none))->assertOk()
            ->assertJsonPath('device', null)->assertJsonPath('hosts', [])->assertJsonPath('optical', null);
    }
}

/** GenieACS tiruan: getDevice mengembalikan fixture, tanpa koneksi jaringan. */
class FakeGenieacsDevice extends GenieacsService
{
    public array $refreshed = [];

    public function __construct(private ?array $doc = null)
    {
        // sengaja tidak memanggil parent (tidak membaca setting / tidak ada koneksi)
    }

    public function getDevice(string $id): ?array
    {
        return $this->doc;
    }

    public function refreshObject(string $id, string $objectName = ''): bool
    {
        $this->refreshed[] = [$id, $objectName];
        return true;
    }
}
