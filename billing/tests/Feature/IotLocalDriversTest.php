<?php

namespace Tests\Feature;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Models\Setting;
use App\Support\Features\Iot\Drivers\MqttDriver;
use App\Support\Features\Iot\Drivers\ShellyDriver;
use App\Support\Features\Iot\Drivers\SnmpUpsDriver;
use App\Support\Features\Iot\Events\IotDeviceStatusChanged;
use App\Support\Features\Iot\Events\IotReadingIngested;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotDriverRegistry;
use App\Support\Features\Iot\Mqtt\MqttClient;
use App\Support\Features\Iot\Mqtt\MqttListener;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * MODUL PERANGKAT IoT — driver lokal/protokol: Shelly (Gen1/Gen2 lokal + Shelly Cloud, Http::fake), klien MQTT 3.1.1
 * (encode/decode paket murni), pemetaan Tasmota/ESPHome/JSON kustom + topik perintah, pendengar MQTT → Iot::ingest,
 * SNMP UPS (UPS-MIB & fallback APC lewat subclass palsu snmpGet()).
 */
class IotLocalDriversTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try {
                    $f = $app->databasePath('migrations/2026_12_08_100000_create_iot_tables.php');
                    if (is_file($f)) (require $f)->up();
                } catch (\Throwable) { /* tes DB di-skip */ }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([IotReadingIngested::class, IotDeviceStatusChanged::class]);
    }

    private function acc(string $driver, array $config, array $secrets = []): IotAccount
    {
        $a = new IotAccount(['driver' => $driver, 'name' => 'Uji', 'config' => $config, 'is_active' => true]);
        $a->id = 77;
        if ($secrets) Iot::setSecrets($a, $secrets);
        return $a;
    }

    private function dev(string $ext, array $attrs = []): IotDevice
    {
        $d = new IotDevice(array_merge(['account_id' => 77, 'external_id' => $ext, 'name' => $ext, 'type' => 'relay',
            'capabilities' => ['power_on', 'switch'], 'is_active' => true], $attrs));
        return $d;
    }

    // ── Registry ─────────────────────────────────────────────────────────────

    public function test_registry_exposes_local_drivers(): void
    {
        $all = IotDriverRegistry::all();
        $this->assertSame(ShellyDriver::class, $all['shelly'] ?? null);
        $this->assertSame(MqttDriver::class, $all['mqtt'] ?? null);
        $this->assertSame(SnmpUpsDriver::class, $all['snmp'] ?? null);
        foreach ([ShellyDriver::class, MqttDriver::class, SnmpUpsDriver::class] as $c) {
            foreach ($c::configFields() as $f) {
                $this->assertArrayHasKey('key', $f);
                $this->assertContains($f['type'], ['text', 'select', 'password', 'number']);
                if ($f['type'] === 'password') $this->assertTrue($f['secret']);
            }
        }
        $this->assertTrue((new ShellyDriver($this->acc('shelly', [])))->supportsPolling());
        $this->assertFalse((new MqttDriver($this->acc('mqtt', [])))->supportsPolling());
    }

    // ── Shelly lokal ─────────────────────────────────────────────────────────

    public function test_shelly_gen2_local_poll_maps_switch_meter_and_autodetects_generation(): void
    {
        Http::fake([
            '10.9.0.5/shelly' => Http::response(['id' => 'shellyplus1pm-aa', 'gen' => 2, 'model' => 'SNSW-001P16EU']),
            '10.9.0.5/rpc/Shelly.GetStatus' => Http::response([
                'switch:0' => ['id' => 0, 'output' => true, 'apower' => 12.5, 'voltage' => 229.8, 'current' => 0.061,
                    'aenergy' => ['total' => 1500.0], 'temperature' => ['tC' => 45.1]],
                'wifi' => ['rssi' => -61],
            ]),
            '10.9.0.9/*' => Http::response('', 404),
        ]);
        $drv = new ShellyDriver($this->acc('shelly', ['mode' => 'local', 'generation' => 'auto']));
        $r = $drv->poll(collect([$this->dev('10.9.0.5'), $this->dev('10.9.0.9')]));

        $this->assertTrue($r['10.9.0.5']['online']);
        $v = $r['10.9.0.5']['values'];
        $this->assertSame(1.0, $v['power_on']);
        $this->assertEqualsWithDelta(12.5, $v['power'], 0.001);
        $this->assertEqualsWithDelta(229.8, $v['voltage'], 0.001);
        $this->assertEqualsWithDelta(1.5, $v['energy_kwh'], 0.0001);     // Wh → kWh
        $this->assertEqualsWithDelta(-61, $v['rssi'], 0.001);
        $this->assertArrayNotHasKey('temperature', $v);                   // suhu chip relay bukan suhu ruangan
        $this->assertFalse($r['10.9.0.9']['online']);
    }

    public function test_shelly_gen1_maps_relay_meter_ht_door_and_channel(): void
    {
        $st1 = ['relays' => [['ison' => false], ['ison' => true]], 'meters' => [['power' => 0, 'total' => 0, 'is_valid' => true],
            ['power' => 35.2, 'total' => 120000, 'is_valid' => true]], 'wifi_sta' => ['rssi' => -70]];
        $v = ShellyDriver::mapStatus($st1, 1);
        $this->assertSame(1.0, $v['power_on']);
        $this->assertEqualsWithDelta(35.2, $v['power'], 0.001);
        $this->assertEqualsWithDelta(2.0, $v['energy_kwh'], 0.0001);       // 120000 watt-menit = 2 kWh
        $this->assertSame(0.0, ShellyDriver::mapStatus($st1, 0)['power_on']);

        $ht = ShellyDriver::mapStatus(['tmp' => ['value' => 31.5, 'units' => 'C', 'tC' => 31.5, 'is_valid' => true],
            'hum' => ['value' => 66, 'is_valid' => true], 'bat' => ['value' => 87]]);
        $this->assertSame(['temperature' => 31.5, 'humidity' => 66.0, 'battery_pct' => 87.0], $ht);

        $door = ShellyDriver::mapStatus(['sensor' => ['state' => 'open', 'is_valid' => true], 'bat' => ['value' => 90]]);
        $this->assertSame(1.0, $door['door_open']);

        $em = ShellyDriver::mapStatus(['emeters' => [['power' => 410.5, 'voltage' => 221.3, 'current' => 1.9, 'total' => 25000]]]);
        $this->assertEqualsWithDelta(25.0, $em['energy_kwh'], 0.0001);
        $this->assertEqualsWithDelta(221.3, $em['voltage'], 0.001);

        $this->assertSame(['10.0.0.1', 1], ShellyDriver::splitId('10.0.0.1#1'));
        $this->assertSame(['10.0.0.1:8080', 0], ShellyDriver::splitId('10.0.0.1:8080'));

        $rows = (new ShellyDriver($this->acc('shelly', [])))->describe('10.0.0.1', $st1, 'Shelly 2.5');
        $this->assertCount(2, $rows);
        $this->assertSame('10.0.0.1#1', $rows[1]['external_id']);
        $this->assertContains('switch', $rows[0]['capabilities']);
    }

    public function test_shelly_local_commands_and_auth(): void
    {
        Http::fake(['*' => Http::response(['was_on' => false])]);
        $gen2 = new ShellyDriver($this->acc('shelly', ['mode' => 'local', 'generation' => '2'], ['password' => 'rahasia-dev']));
        $this->assertTrue($gen2->command($this->dev('10.9.0.5'), 'on')['ok']);
        $this->assertTrue($gen2->command($this->dev('10.9.0.5#1'), 'toggle')['ok']);
        $this->assertFalse($gen2->command($this->dev('10.9.0.5'), 'dance')['ok']);

        $gen1 = new ShellyDriver($this->acc('shelly', ['mode' => 'local', 'generation' => '1', 'username' => 'adm'], ['password' => 'pw1']));
        $this->assertTrue($gen1->command($this->dev('10.9.0.6#1'), 'off')['ok']);
        $this->assertTrue($gen1->command($this->dev('10.9.0.6'), 'reboot')['ok']);

        Http::assertSent(fn (Request $r) => $r->url() === 'http://10.9.0.5/rpc/Switch.Set?id=0&on=true');
        Http::assertSent(fn (Request $r) => $r->url() === 'http://10.9.0.5/rpc/Switch.Toggle?id=1');
        Http::assertSent(fn (Request $r) => $r->url() === 'http://10.9.0.6/relay/1?turn=off'
            && $r->hasHeader('Authorization', 'Basic ' . base64_encode('adm:pw1')));
        Http::assertSent(fn (Request $r) => $r->url() === 'http://10.9.0.6/reboot');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'rahasia') || str_contains($r->url(), 'pw1'));
    }

    public function test_shelly_discover_gen2_multi_channel(): void
    {
        Http::fake([
            '10.9.0.7/shelly' => Http::response(['id' => 'shellypro2-bb', 'gen' => 2, 'name' => 'Rak POP Utara']),
            '10.9.0.7/rpc/Shelly.GetStatus' => Http::response([
                'switch:0' => ['output' => true], 'switch:1' => ['output' => false, 'apower' => 0],
            ]),
        ]);
        $rows = (new ShellyDriver($this->acc('shelly', ['mode' => 'local', 'hosts' => '10.9.0.7'])))->discover();
        $this->assertCount(2, $rows);
        $this->assertSame('10.9.0.7', $rows[0]['external_id']);
        $this->assertSame('10.9.0.7#1', $rows[1]['external_id']);
        $this->assertSame('Rak POP Utara (kanal 1)', $rows[0]['name']);
        $this->assertSame('relay', $rows[0]['type']);
        $this->assertSame('plug', $rows[1]['type']);
    }

    // ── Shelly Cloud ─────────────────────────────────────────────────────────

    public function test_shelly_cloud_poll_and_command_send_auth_key_in_body(): void
    {
        Http::fake([
            'shelly-49-eu.shelly.cloud/device/all_status' => Http::response(['isok' => true, 'data' => ['devices_status' => [
                'a1b2c3' => ['relays' => [['ison' => true]], 'meters' => [['power' => 8.0, 'total' => 60000]], 'cloud' => ['connected' => true]],
                'dd0011' => ['switch:0' => ['output' => false], 'cloud' => ['connected' => false]],
            ]]]),
            'shelly-49-eu.shelly.cloud/device/relay/control' => Http::response(['isok' => true, 'data' => []]),
        ]);
        $drv = new ShellyDriver($this->acc('shelly', ['mode' => 'cloud', 'cloud_server' => 'https://shelly-49-eu.shelly.cloud/'], ['auth_key' => 'KEY-XYZ']));
        $r = $drv->poll(collect([$this->dev('a1b2c3'), $this->dev('dd0011'), $this->dev('zz9999')]));

        $this->assertTrue($r['a1b2c3']['online']);
        $this->assertSame(1.0, $r['a1b2c3']['values']['power_on']);
        $this->assertEqualsWithDelta(1.0, $r['a1b2c3']['values']['energy_kwh'], 0.0001);
        $this->assertFalse($r['dd0011']['online']);
        $this->assertFalse($r['zz9999']['online']);

        $res = $drv->command($this->dev('a1b2c3'), 'off');
        $this->assertTrue($res['ok']);
        $this->assertFalse($drv->command($this->dev('a1b2c3'), 'reboot')['ok']);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://shelly-49-eu.shelly.cloud/device/relay/control'
            && $r['id'] === 'a1b2c3' && $r['turn'] === 'off' && (string) $r['channel'] === '0' && $r['auth_key'] === 'KEY-XYZ');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'KEY-XYZ'));
    }

    // ── Klien MQTT (fungsi murni) ────────────────────────────────────────────

    public function test_mqtt_remaining_length_roundtrip(): void
    {
        $cases = [0 => "\x00", 127 => "\x7F", 128 => "\x80\x01", 16383 => "\xFF\x7F", 16384 => "\x80\x80\x01",
            2097151 => "\xFF\xFF\x7F", 268435455 => "\xFF\xFF\xFF\x7F"];
        foreach ($cases as $n => $bytes) {
            $this->assertSame($bytes, MqttClient::encodeRemainingLength($n), "encode {$n}");
            $this->assertSame([$n, strlen($bytes)], MqttClient::decodeRemainingLength("\x30" . $bytes, 1), "decode {$n}");
        }
        $this->assertNull(MqttClient::decodeRemainingLength("\x30\x80", 1));   // belum lengkap
    }

    public function test_mqtt_connect_subscribe_publish_packets(): void
    {
        $c = MqttClient::buildConnect('cid', 'user', 'pw', 60);
        $expectedBody = "\x00\x04MQTT" . "\x04" . chr(0x02 | 0x80 | 0x40) . "\x00\x3C"
            . "\x00\x03cid" . "\x00\x04user" . "\x00\x02pw";
        $this->assertSame("\x10" . chr(strlen($expectedBody)) . $expectedBody, $c);

        $anon = MqttClient::buildConnect('x', null, null, 30);
        $this->assertSame(0x02, ord($anon[9]));                                 // hanya clean session

        $s = MqttClient::buildSubscribe(7, ['tele/+/SENSOR', 'stat/#']);
        $this->assertSame(0x82, ord($s[0]));
        $p = MqttClient::parsePacket($s);
        $this->assertSame(MqttClient::SUBSCRIBE, $p['type']);
        $this->assertSame("\x00\x07" . "\x00\x0Dtele/+/SENSOR\x00" . "\x00\x06stat/#\x00", $p['body']);

        $pub = MqttClient::buildPublish('cmnd/pop1/POWER', 'ON');
        $stream = $pub . MqttClient::buildPingreq() . substr($pub, 0, 3);     // paket terakhir terpotong
        $p1 = MqttClient::parsePacket($stream);
        $this->assertSame(MqttClient::PUBLISH, $p1['type']);
        $m = MqttClient::parsePublish($p1['flags'], $p1['body']);
        $this->assertSame(['topic' => 'cmnd/pop1/POWER', 'payload' => 'ON', 'qos' => 0, 'retain' => false, 'packet_id' => null], $m);
        $rest = substr($stream, $p1['size']);
        $p2 = MqttClient::parsePacket($rest);
        $this->assertSame(MqttClient::PINGREQ, $p2['type']);
        $this->assertNull(MqttClient::parsePacket(substr($rest, $p2['size'])));

        // PUBLISH QoS1 retained dari broker (packet id 0x0102)
        $body = "\x00\x03a/b" . "\x01\x02" . '{"x":1}';
        $q1 = MqttClient::parsePublish(0x03, $body);
        $this->assertSame(1, $q1['qos']);
        $this->assertTrue($q1['retain']);
        $this->assertSame(258, $q1['packet_id']);
        $this->assertSame('{"x":1}', $q1['payload']);
        $this->assertSame("\x40\x02\x01\x02", MqttClient::buildPuback(258));
        $this->assertSame("\xE0\x00", MqttClient::buildDisconnect());

        $this->assertTrue(MqttClient::topicMatches('tele/+/SENSOR', 'tele/pop1/SENSOR'));
        $this->assertTrue(MqttClient::topicMatches('esp-pop1/#', 'esp-pop1/sensor/suhu/state'));
        $this->assertFalse(MqttClient::topicMatches('tele/+/SENSOR', 'tele/a/b/SENSOR'));
        $this->assertFalse(MqttClient::topicMatches('a/b', 'a/b/c'));
    }

    // ── Pemetaan MQTT ────────────────────────────────────────────────────────

    public function test_mqtt_tasmota_parsing_and_commands(): void
    {
        $drv = new MqttDriver($this->acc('mqtt', ['mode' => 'tasmota', 'topics' => 'pop1-pzem, pop1-relay']));
        $this->assertSame(['tele/pop1-pzem/+', 'stat/pop1-pzem/+', 'tele/pop1-relay/+', 'stat/pop1-relay/+'], $drv->subscriptions());

        $r = $drv->parseMessage('tele/pop1-pzem/SENSOR', json_encode(['Time' => '2026-12-07T10:00:00',
            'ENERGY' => ['Total' => 152.31, 'Power' => 480, 'Voltage' => 221, 'Current' => 2.17],
            'AM2301' => ['Temperature' => 33.4, 'Humidity' => 71.2]]));
        $this->assertSame(['energy_kwh' => 152.31, 'power' => 480.0, 'voltage' => 221.0, 'current' => 2.17,
            'temperature' => 33.4, 'humidity' => 71.2], $r['pop1-pzem']['values']);

        $st = $drv->parseMessage('tele/pop1-relay/STATE', json_encode(['POWER1' => 'ON', 'POWER2' => 'OFF', 'Wifi' => ['Signal' => -67, 'RSSI' => 66]]));
        $this->assertSame(1.0, $st['pop1-relay']['values']['power_on']);
        $this->assertSame(-67.0, $st['pop1-relay']['values']['rssi']);
        $this->assertSame(0.0, $st['pop1-relay#2']['values']['power_on']);

        $this->assertSame(['pop1-relay' => ['values' => ['power_on' => 0.0], 'online' => null]], $drv->parseMessage('stat/pop1-relay/POWER', 'OFF'));
        $this->assertSame(['pop1-relay' => ['values' => [], 'online' => false]], $drv->parseMessage('tele/pop1-relay/LWT', 'Offline'));
        $this->assertSame([], $drv->parseMessage('other/topic', 'x'));

        $this->assertSame(['topic' => 'cmnd/pop1-relay/POWER', 'payload' => 'ON'], $drv->commandMessage($this->dev('pop1-relay'), 'on'));
        $this->assertSame(['topic' => 'cmnd/pop1-relay/POWER2', 'payload' => 'TOGGLE'], $drv->commandMessage($this->dev('pop1-relay#2'), 'toggle'));
        $this->assertSame(['topic' => 'cmnd/pop1-relay/Restart', 'payload' => '1'], $drv->commandMessage($this->dev('pop1-relay'), 'reboot'));
    }

    public function test_mqtt_esphome_and_custom_parsing(): void
    {
        $esp = new MqttDriver($this->acc('mqtt', ['mode' => 'esphome', 'topics' => 'odc-12', 'esphome_switch' => 'relay']));
        $this->assertSame(['odc-12/#'], $esp->subscriptions());
        $this->assertSame(['odc-12' => ['values' => ['temperature' => 29.5], 'online' => null]], $esp->parseMessage('odc-12/sensor/suhu_kabinet/state', '29.5'));
        $this->assertSame(['odc-12' => ['values' => ['door_open' => 1.0], 'online' => null]], $esp->parseMessage('odc-12/binary_sensor/pintu/state', 'ON'));
        $this->assertSame(['odc-12' => ['values' => ['mains' => 0.0], 'online' => null]], $esp->parseMessage('odc-12/binary_sensor/pln/state', 'OFF'));
        $sw = $esp->parseMessage('odc-12/switch/relay/state', 'ON');
        $this->assertSame(1.0, $sw['odc-12']['values']['power_on']);
        $this->assertSame(1.0, $sw['odc-12#relay']['values']['power_on']);
        $this->assertSame(['odc-12' => ['values' => [], 'online' => true]], $esp->parseMessage('odc-12/status', 'online'));
        $this->assertSame(['topic' => 'odc-12/switch/relay/command', 'payload' => 'OFF'], $esp->commandMessage($this->dev('odc-12'), 'off'));
        $this->assertSame(['topic' => 'odc-12/switch/fan/command', 'payload' => 'ON'], $esp->commandMessage($this->dev('odc-12#fan'), 'on'));

        $cus = new MqttDriver($this->acc('mqtt', ['mode' => 'custom', 'topics' => 'site/+/ups',
            'json_paths' => 'battery_pct=ups.charge, mains=ups.ac_ok, ups_load_pct=ups.load',
            'command_topic' => '{topic}/set', 'payload_on' => '1', 'payload_off' => '0']));
        $r = $cus->parseMessage('site/pop3/ups', json_encode(['ups' => ['charge' => 64, 'ac_ok' => false, 'load' => '37']]));
        $this->assertSame(['site/pop3/ups' => ['values' => ['battery_pct' => 64.0, 'mains' => 0.0, 'ups_load_pct' => 37.0], 'online' => null]], $r);
        $this->assertSame([], $cus->parseMessage('site/pop3/other', '{}'));
        $this->assertSame(['topic' => 'site/pop3/ups/set', 'payload' => '1'], $cus->commandMessage($this->dev('site/pop3/ups'), 'on'));
        $this->assertArrayHasKey('error', $cus->commandMessage($this->dev('site/pop3/ups'), 'reboot'));
        $this->assertSame(['temperature' => 'a.b', 'humidity' => 'c'], MqttDriver::parsePaths("temperature=a.b; humidity = c, bad"));
    }

    public function test_mqtt_listener_ingests_into_devices(): void
    {
        if (!Iot::ready(self::CONN)) $this->markTestSkipped('Tabel iot_* belum ada.');
        Setting::set('iot_enabled', '1');
        $aid = DB::connection(self::CONN)->table('iot_accounts')->insertGetId([
            'driver' => 'mqtt', 'name' => 'Broker uji', 'config' => json_encode(['mode' => 'tasmota', 'host' => '127.0.0.1', 'ingest_interval' => 60]),
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mk = fn (string $ext) => DB::connection(self::CONN)->table('iot_devices')->insertGetId([
            'account_id' => $aid, 'external_id' => $ext, 'name' => $ext, 'type' => 'relay', 'capabilities' => json_encode(['power_on', 'switch']),
            'is_active' => 1, 'online' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $d1 = $mk('pop7');
        $d2 = $mk('pop7#2');
        $account = IotAccount::on(self::CONN)->findOrFail($aid);

        $l = new MqttListener();
        $i = $l->addAccount(self::CONN, $account);
        $this->assertNotNull($i);
        $l->handle($l->sessions[$i], 'tele/pop7/STATE', json_encode(['POWER1' => 'ON', 'POWER2' => 'OFF']));
        $l->handle($l->sessions[$i], 'tele/pop7/SENSOR', json_encode(['ENERGY' => ['Power' => 15, 'Total' => 3.2]]));
        $l->handle($l->sessions[$i], 'tele/unknown/STATE', json_encode(['POWER' => 'ON']));
        $this->assertSame(2, $l->flush($l->sessions[$i], false));   // status berubah (offline → online) → langsung diserap

        $dev1 = IotDevice::on(self::CONN)->findOrFail($d1);
        $this->assertTrue($dev1->online);
        $this->assertEquals(1.0, $dev1->last_values['power_on']);
        $this->assertEquals(15.0, $dev1->last_values['power']);
        $this->assertEquals(3.2, $dev1->last_values['energy_kwh']);
        $this->assertEquals(0.0, IotDevice::on(self::CONN)->findOrFail($d2)->last_values['power_on']);

        // interval 60 dtk: nilai baru ditahan sampai flush paksa
        $l->handle($l->sessions[$i], 'stat/pop7/POWER', 'OFF');
        $this->assertSame(0, $l->flush($l->sessions[$i], false));
        $this->assertSame(1, $l->flush($l->sessions[$i], true));
        $this->assertEquals(0.0, IotDevice::on(self::CONN)->findOrFail($d1)->last_values['power_on']);

        // LWT Offline berlaku untuk semua kanal
        $l->handle($l->sessions[$i], 'tele/pop7/LWT', 'Offline');
        $this->assertSame(2, $l->flush($l->sessions[$i], false));
        $this->assertFalse(IotDevice::on(self::CONN)->findOrFail($d1)->online);
        $this->assertFalse(IotDevice::on(self::CONN)->findOrFail($d2)->online);
    }

    // ── SNMP UPS ─────────────────────────────────────────────────────────────

    public function test_snmp_ups_mib_on_battery_and_apc_fallback(): void
    {
        $drv = new FakeSnmpUpsDriver($this->acc('snmp', ['version' => '2c']));
        $drv->map = [
            '10.1.1.5' => [
                SnmpUpsDriver::OID_SYS_DESCR => 'Prolink UPS SNMP', SnmpUpsDriver::OID_SYS_NAME => 'UPS-POP-A',
                SnmpUpsDriver::UPS_MIB['output_source'] => 5, SnmpUpsDriver::UPS_MIB['battery_status'] => 2,
                SnmpUpsDriver::UPS_MIB['runtime_min'] => 25, SnmpUpsDriver::UPS_MIB['charge_pct'] => 80,
                SnmpUpsDriver::UPS_MIB['input_voltage'] => 0, SnmpUpsDriver::UPS_MIB['output_load_pct'] => 41,
            ],
            '10.1.1.6:1161' => [
                SnmpUpsDriver::APC_MIB['output_status'] => 2, SnmpUpsDriver::APC_MIB['charge_pct'] => 100,
                SnmpUpsDriver::APC_MIB['runtime_ticks'] => 324000, SnmpUpsDriver::APC_MIB['input_voltage'] => '228',
                SnmpUpsDriver::APC_MIB['output_load_pct'] => 18,
            ],
        ];
        $r = $drv->poll(collect([$this->dev('10.1.1.5'), $this->dev('10.1.1.6:1161'), $this->dev('10.1.1.7')]));

        $this->assertTrue($r['10.1.1.5']['online']);
        $this->assertSame(['ups_on_battery' => 1.0, 'mains' => 0.0, 'battery_pct' => 80.0, 'ups_runtime_min' => 25.0,
            'ups_load_pct' => 41.0, 'voltage' => 0.0], $r['10.1.1.5']['values']);

        $this->assertTrue($r['10.1.1.6:1161']['online']);
        $this->assertSame(0.0, $r['10.1.1.6:1161']['values']['ups_on_battery']);
        $this->assertSame(1.0, $r['10.1.1.6:1161']['values']['mains']);
        $this->assertEqualsWithDelta(54.0, $r['10.1.1.6:1161']['values']['ups_runtime_min'], 0.01);   // 324000 tick = 54 menit
        $this->assertSame(228.0, $r['10.1.1.6:1161']['values']['voltage']);

        $this->assertFalse($r['10.1.1.7']['online']);

        // booster (AVR) bukan baterai
        $this->assertSame(1.0, SnmpUpsDriver::mapUpsMib(['output_source' => 6])['mains']);

        $drv2 = new FakeSnmpUpsDriver($this->acc('snmp', ['hosts' => '10.1.1.5, 10.1.1.7']));
        $drv2->map = $drv->map;
        $rows = $drv2->discover();
        $this->assertSame([['external_id' => '10.1.1.5', 'name' => 'UPS-POP-A', 'type' => 'ups', 'capabilities' => SnmpUpsDriver::CAPABILITIES]], $rows);
        $t = $drv2->testConnection();
        $this->assertTrue($t['ok']);
        $this->assertStringContainsString('10.1.1.7', $t['message']);
        $this->assertFalse($drv->command($this->dev('10.1.1.5'), 'off')['ok']);
    }
}

/** SNMP palsu: nilai dari peta [target => [oid => nilai]]. */
class FakeSnmpUpsDriver extends SnmpUpsDriver
{
    public array $map = [];

    protected function available(): bool { return true; }

    protected function snmpGet(string $target, string $oid): mixed
    {
        return $this->map[$target][$oid] ?? null;
    }
}
