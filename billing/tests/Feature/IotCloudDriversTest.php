<?php

namespace Tests\Feature;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Drivers\EwelinkDriver;
use App\Support\Features\Iot\Drivers\TuyaDriver;
use App\Support\Features\Iot\Iot;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * Driver cloud IoT (Tuya OpenAPI + eWeLink CoolKit v2) dengan Http::fake — tanpa DB:
 * header tanda tangan, cache token, discover, pemetaan poll, perintah (on/toggle/reboot), token kedaluwarsa.
 */
class IotCloudDriversTest extends IntegrasiTestCase
{
    private const TUYA_BASE = 'https://openapi-sg.iotbing.com';
    private const EWE_AS = 'https://as-apia.coolkit.cc';
    private const EWE_EU = 'https://eu-apia.coolkit.cc';

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(Iot::class) || !class_exists(IotAccount::class)) {
            $this->markTestSkipped('Inti IoT belum tersedia.');
        }
        Cache::flush();
    }

    private function account(string $driver, array $config, array $secrets, int $id): IotAccount
    {
        $a = new IotAccount(['driver' => $driver, 'name' => 'Tes ' . $driver, 'config' => $config, 'is_active' => true]);
        $a->forceFill(['id' => $id]);
        Iot::setSecrets($a, $secrets);
        return $a;
    }

    private function device(string $externalId, array $caps = [], string $type = 'plug'): IotDevice
    {
        $d = new IotDevice(['external_id' => $externalId, 'name' => $externalId, 'type' => $type, 'capabilities' => $caps]);
        $d->forceFill(['id' => crc32($externalId) % 100000, 'account_id' => 1]);
        return $d;
    }

    private static function h(Request $r, string $name): string
    {
        return (string) ($r->header($name)[0] ?? '');
    }

    // ───────────────────────────── Tuya ─────────────────────────────

    private function tuyaAccount(): IotAccount
    {
        return $this->account('tuya', ['region' => 'sg', 'client_id' => 'cid123'], ['client_secret' => 'sec456'], 9101);
    }

    /** Fake Tuya; $status = status DP per perangkat; $tokenCalls dihitung. */
    private function fakeTuya(array &$log, array $overrides = []): void
    {
        Http::fake(function (Request $r) use (&$log, $overrides) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $log[] = ['method' => $r->method(), 'path' => $path, 'req' => $r];
            foreach ($overrides as $prefix => $resp) {
                if (str_starts_with($path, $prefix)) return is_callable($resp) ? $resp($r) : Http::response($resp);
            }
            if ($path === '/v1.0/token') {
                return Http::response(['success' => true, 'result' => ['access_token' => 'TOK1', 'expire_time' => 7200, 'refresh_token' => 'R', 'uid' => 'u']]);
            }
            if ($path === '/v1.0/iot-01/associated-users/devices') {
                return Http::response(['success' => true, 'result' => ['has_more' => false, 'last_row_key' => '', 'devices' => [
                    ['id' => 'plug1', 'name' => 'Stop Kontak POP A', 'category' => 'cz', 'online' => true, 'status' => [
                        ['code' => 'switch_1', 'value' => true], ['code' => 'cur_voltage', 'value' => 2201],
                        ['code' => 'cur_current', 'value' => 500], ['code' => 'cur_power', 'value' => 1005],
                        ['code' => 'add_ele', 'value' => 12345],
                    ]],
                    ['id' => 'th1', 'name' => 'Sensor Suhu', 'category' => 'wsdcg', 'online' => true, 'status' => [
                        ['code' => 'va_temperature', 'value' => 253], ['code' => 'va_humidity', 'value' => 61],
                        ['code' => 'battery_percentage', 'value' => 80],
                    ]],
                    ['id' => 'door1', 'name' => 'Pintu Kabinet', 'category' => 'mcs', 'online' => true, 'status' => [
                        ['code' => 'doorcontact_state', 'value' => false],
                    ]],
                ]]]);
            }
            if ($path === '/v1.0/devices/plug1/specifications') {
                return Http::response(['success' => true, 'result' => ['category' => 'cz', 'status' => [
                    ['code' => 'add_ele', 'type' => 'Integer', 'values' => '{"unit":"kwh","min":0,"max":50000,"scale":3,"step":100}'],
                    ['code' => 'cur_voltage', 'type' => 'Integer', 'values' => '{"unit":"V","min":0,"max":5000,"scale":1,"step":1}'],
                ]]]);
            }
            if (str_ends_with($path, '/specifications')) return Http::response(['success' => false, 'code' => 2009, 'msg' => 'not support']);
            if ($path === '/v1.0/devices/plug1') {
                return Http::response(['success' => true, 'result' => ['id' => 'plug1', 'online' => true, 'status' => [
                    ['code' => 'switch_1', 'value' => true], ['code' => 'cur_voltage', 'value' => 2201],
                    ['code' => 'cur_current', 'value' => 500], ['code' => 'cur_power', 'value' => 1005],
                    ['code' => 'add_ele', 'value' => 12345],
                ]]]);
            }
            if ($path === '/v1.0/devices/th1') {
                return Http::response(['success' => true, 'result' => ['id' => 'th1', 'online' => false, 'status' => [
                    ['code' => 'va_temperature', 'value' => 253], ['code' => 'va_humidity', 'value' => 61],
                ]]]);
            }
            if ($path === '/v1.0/devices/plug1/status') {
                return Http::response(['success' => true, 'result' => [['code' => 'switch_1', 'value' => true]]]);
            }
            if ($path === '/v1.0/devices/plug1/commands') {
                return Http::response(['success' => true, 'result' => true]);
            }
            return Http::response(['success' => false, 'code' => 404, 'msg' => 'unknown'], 200);
        });
    }

    public function test_tuya_token_and_business_requests_are_signed_per_docs(): void
    {
        $log = [];
        $this->fakeTuya($log);
        $drv = new TuyaDriver($this->tuyaAccount());
        $this->assertTrue($drv->testConnection()['ok']);

        Http::assertSent(function (Request $r) {
            if (parse_url($r->url(), PHP_URL_PATH) !== '/v1.0/token') return false;
            $t = self::h($r, 't');
            $nonce = self::h($r, 'nonce');
            $sts = "GET\n" . hash('sha256', '') . "\n\n/v1.0/token?grant_type=1";
            $expected = strtoupper(hash_hmac('sha256', 'cid123' . $t . $nonce . $sts, 'sec456'));
            return str_starts_with($r->url(), self::TUYA_BASE)
                && self::h($r, 'client_id') === 'cid123'
                && self::h($r, 'sign_method') === 'HMAC-SHA256'
                && strlen($t) === 13
                && !$r->hasHeader('access_token')
                && self::h($r, 'sign') === $expected;
        });

        $drv->command($this->device('plug1', ['power_on', 'switch', 'switch_code' => 'switch_1']), 'on');
        Http::assertSent(function (Request $r) {
            if (parse_url($r->url(), PHP_URL_PATH) !== '/v1.0/devices/plug1/commands') return false;
            $body = $r->body();
            $sts = "POST\n" . hash('sha256', $body) . "\n\n/v1.0/devices/plug1/commands";
            $expected = strtoupper(hash_hmac('sha256', 'cid123' . 'TOK1' . self::h($r, 't') . self::h($r, 'nonce') . $sts, 'sec456'));
            return self::h($r, 'access_token') === 'TOK1'
                && self::h($r, 'sign') === $expected
                && json_decode($body, true) === ['commands' => [['code' => 'switch_1', 'value' => true]]];
        });
        $this->assertStringNotContainsString('sec456', json_encode(array_map(fn ($l) => $l['req']->headers(), $log)));
    }

    public function test_tuya_token_is_cached_between_calls(): void
    {
        $log = [];
        $this->fakeTuya($log);
        $drv = new TuyaDriver($this->tuyaAccount());
        $drv->discover();
        (new TuyaDriver($this->tuyaAccount()))->poll(collect([$this->device('plug1')]));
        $tokenCalls = count(array_filter($log, fn ($l) => $l['path'] === '/v1.0/token'));
        $this->assertSame(1, $tokenCalls);
    }

    public function test_tuya_discover_maps_types_capabilities_and_spec_divisors(): void
    {
        $log = [];
        $this->fakeTuya($log);
        $list = collect((new TuyaDriver($this->tuyaAccount()))->discover())->keyBy('external_id');

        $this->assertCount(3, $list);
        $plug = $list['plug1'];
        $this->assertSame('plug', $plug['type']);
        $this->assertSame('Stop Kontak POP A', $plug['name']);
        foreach (['power_on', 'switch', 'voltage', 'current', 'power', 'energy_kwh'] as $c) {
            $this->assertContains($c, $plug['capabilities']);
        }
        $this->assertSame('switch_1', $plug['capabilities']['switch_code']);
        $this->assertEquals(1000, $plug['capabilities']['energy_kwh_divisor']);
        $this->assertArrayNotHasKey('voltage_divisor', $plug['capabilities']); // sama dengan bawaan

        $this->assertSame('sensor_th', $list['th1']['type']);
        $this->assertNotContains('switch', $list['th1']['capabilities']);
        $this->assertSame('sensor_door', $list['door1']['type']);
        $this->assertContains('door_open', $list['door1']['capabilities']);
    }

    public function test_tuya_poll_maps_dp_codes_to_standard_metrics(): void
    {
        $log = [];
        $this->fakeTuya($log);
        $res = (new TuyaDriver($this->tuyaAccount()))->poll(collect([
            $this->device('plug1', ['power_on', 'switch', 'switch_code' => 'switch_1', 'energy_kwh_divisor' => 1000]),
            $this->device('th1', ['temperature', 'humidity'], 'sensor_th'),
            $this->device('ghost'),
        ]));

        $this->assertTrue($res['plug1']['online']);
        $v = $res['plug1']['values'];
        $this->assertEquals(1.0, $v['power_on']);
        $this->assertEqualsWithDelta(220.1, $v['voltage'], 0.001);
        $this->assertEqualsWithDelta(0.5, $v['current'], 0.001);
        $this->assertEqualsWithDelta(100.5, $v['power'], 0.001);
        $this->assertEqualsWithDelta(12.345, $v['energy_kwh'], 0.0001);

        $this->assertFalse($res['th1']['online']);
        $this->assertEqualsWithDelta(25.3, $res['th1']['values']['temperature'], 0.001);
        $this->assertEquals(61.0, $res['th1']['values']['humidity']);
        $this->assertArrayNotHasKey('ghost', $res); // gagal → dilewati, tidak melempar
    }

    public function test_tuya_mapping_of_sensor_enums(): void
    {
        $drv = new TuyaDriver($this->tuyaAccount());
        $v = $drv->mapStatus([
            ['code' => 'smoke_sensor_status', 'value' => 'alarm'],
            ['code' => 'watersensor_state', 'value' => 'normal'],
            ['code' => 'doorcontact_state', 'value' => true],
            ['code' => 'temp_current', 'value' => 301],
            ['code' => 'unknown_dp', 'value' => 5],
        ]);
        $this->assertSame(['smoke' => 1.0, 'water_leak' => 0.0, 'door_open' => 1.0, 'temperature' => 30.1], $v);
    }

    public function test_tuya_toggle_and_reboot_commands(): void
    {
        $log = [];
        $this->fakeTuya($log);
        $drv = new FakePauseTuyaDriver($this->tuyaAccount());
        $dev = $this->device('plug1', ['power_on', 'switch', 'switch_code' => 'switch_1']);

        $this->assertTrue($drv->command($dev, 'toggle')['ok']); // sedang ON → OFF
        $this->assertTrue($drv->command($dev, 'reboot', ['delay' => 3])['ok']);
        $this->assertSame([3], $drv->paused);

        $bodies = array_values(array_map(fn ($l) => json_decode($l['req']->body(), true)['commands'][0]['value'],
            array_filter($log, fn ($l) => $l['path'] === '/v1.0/devices/plug1/commands')));
        $this->assertSame([false, false, true], $bodies);
        $this->assertFalse($drv->command($dev, 'explode')['ok']);
    }

    public function test_tuya_invalid_token_is_refetched_once(): void
    {
        $log = [];
        $calls = 0;
        $this->fakeTuya($log, ['/v1.0/devices/plug1/commands' => function () use (&$calls) {
            $calls++;
            return $calls === 1
                ? Http::response(['success' => false, 'code' => 1010, 'msg' => 'token invalid'])
                : Http::response(['success' => true, 'result' => true]);
        }]);
        $drv = new TuyaDriver($this->tuyaAccount());
        $this->assertTrue($drv->command($this->device('plug1'), 'off')['ok']);
        $this->assertSame(2, count(array_filter($log, fn ($l) => $l['path'] === '/v1.0/token')));
    }

    public function test_tuya_failure_returns_message_without_throwing(): void
    {
        Http::fake(fn () => Http::response(['success' => false, 'code' => 1004, 'msg' => 'sign invalid']));
        $drv = new TuyaDriver($this->tuyaAccount());
        $r = $drv->testConnection();
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('1004', $r['message']);
        $this->assertSame([], $drv->discover());
        $this->assertSame([], $drv->poll(collect([$this->device('plug1')])));
        $this->assertFalse($drv->command($this->device('plug1'), 'on')['ok']);
    }

    // ───────────────────────────── eWeLink ─────────────────────────────

    private function eweAccount(array $cfg = []): IotAccount
    {
        return $this->account('ewelink', $cfg + ['region' => 'as', 'app_id' => 'APPID1', 'login' => 'noc@isp.test', 'country_code' => '+62'],
            ['app_secret' => 'APPSECRET', 'password' => 'pw-rahasia'], 9201);
    }

    private function thingList(): array
    {
        return ['error' => 0, 'msg' => '', 'data' => ['total' => 4, 'thingList' => [
            ['itemType' => 1, 'index' => 0, 'itemData' => ['deviceid' => '1000aa', 'name' => 'POW POP B', 'online' => true,
                'extra' => ['uiid' => 32], 'params' => ['switch' => 'on', 'voltage' => '221.50', 'current' => '0.42', 'power' => '88.10', 'rssi' => -61]]],
            ['itemType' => 2, 'index' => 1, 'itemData' => ['deviceid' => '1000bb', 'name' => 'DualR3', 'online' => true,
                'extra' => ['uiid' => 126], 'params' => ['switches' => [['switch' => 'off', 'outlet' => 0], ['switch' => 'on', 'outlet' => 1]],
                    'voltage_00' => 22010, 'current_00' => 150, 'actPow_00' => 3300]]],
            ['itemType' => 1, 'index' => 2, 'itemData' => ['deviceid' => '1000cc', 'name' => 'Pintu ODC', 'online' => false,
                'extra' => ['uiid' => 102], 'params' => ['switch' => 'on', 'battery' => 3]]],
            ['itemType' => 3, 'index' => 3, 'itemData' => ['id' => 'grp', 'name' => 'Grup']],
            ['itemType' => 1, 'index' => 4, 'itemData' => ['deviceid' => '1000dd', 'name' => 'TH16', 'online' => true,
                'extra' => ['uiid' => 15], 'params' => ['switch' => 'off', 'currentTemperature' => '27.4', 'currentHumidity' => 'unavailable']]],
        ]]];
    }

    private function fakeEwe(array &$log, array $overrides = []): void
    {
        Http::fake(function (Request $r) use (&$log, $overrides) {
            $host = parse_url($r->url(), PHP_URL_HOST);
            $path = parse_url($r->url(), PHP_URL_PATH);
            $log[] = ['method' => $r->method(), 'host' => $host, 'path' => $path, 'req' => $r];
            foreach ($overrides as $key => $resp) {
                if ($key === $path || $key === $host . $path) return is_callable($resp) ? $resp($r) : Http::response($resp);
            }
            if ($path === '/v2/user/login') {
                return Http::response(['error' => 0, 'msg' => '', 'data' => ['at' => 'AT1', 'rt' => 'RT1', 'region' => substr((string) $host, 0, 2), 'user' => []]]);
            }
            if ($path === '/v2/user/refresh') {
                return Http::response(['error' => 0, 'msg' => '', 'data' => ['at' => 'AT2', 'rt' => 'RT2']]);
            }
            if ($path === '/v2/device/thing' && $r->method() === 'GET') return Http::response($this->thingList());
            if ($path === '/v2/device/thing/status' && $r->method() === 'GET') {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
                return $q['id'] === '1000bb'
                    ? Http::response(['error' => 0, 'data' => ['params' => ['switches' => [['switch' => 'off', 'outlet' => 0], ['switch' => 'on', 'outlet' => 1]]]]])
                    : Http::response(['error' => 0, 'data' => ['params' => ['switch' => 'on']]]);
            }
            if ($path === '/v2/device/thing/status') return Http::response(['error' => 0, 'msg' => '', 'data' => []]);
            return Http::response(['error' => 404, 'msg' => 'unknown']);
        });
    }

    public function test_ewelink_login_is_signed_with_app_secret(): void
    {
        $log = [];
        $this->fakeEwe($log);
        $r = (new EwelinkDriver($this->eweAccount()))->testConnection();
        $this->assertTrue($r['ok'], $r['message']);

        Http::assertSent(function (Request $r) {
            if (parse_url($r->url(), PHP_URL_PATH) !== '/v2/user/login') return false;
            $body = $r->body();
            $data = json_decode($body, true);
            return str_starts_with($r->url(), self::EWE_AS)
                && self::h($r, 'X-CK-Appid') === 'APPID1'
                && strlen(self::h($r, 'X-CK-Nonce')) === 8
                && self::h($r, 'Authorization') === 'Sign ' . base64_encode(hash_hmac('sha256', $body, 'APPSECRET', true))
                && $data['email'] === 'noc@isp.test' && $data['countryCode'] === '+62' && $data['password'] === 'pw-rahasia'
                && !isset($data['phoneNumber']);
        });
    }

    public function test_ewelink_login_follows_region_redirect_and_phone_login(): void
    {
        $log = [];
        $this->fakeEwe($log, ['as-apia.coolkit.cc/v2/user/login' => ['error' => 10004, 'msg' => 'wrong region', 'data' => ['region' => 'eu']]]);
        $drv = new EwelinkDriver($this->eweAccount(['login' => '0812-3456-789']));
        $list = $drv->discover();
        $this->assertNotEmpty($list);

        $logins = array_values(array_filter($log, fn ($l) => $l['path'] === '/v2/user/login'));
        $this->assertSame(['as-apia.coolkit.cc', 'eu-apia.coolkit.cc'], array_column($logins, 'host'));
        $this->assertSame('+628123456789', json_decode($logins[1]['req']->body(), true)['phoneNumber']);
        $thing = array_values(array_filter($log, fn ($l) => $l['path'] === '/v2/device/thing'))[0];
        $this->assertSame('eu-apia.coolkit.cc', $thing['host']); // region akun dipakai seterusnya
    }

    public function test_ewelink_session_is_cached_and_bearer_used(): void
    {
        $log = [];
        $this->fakeEwe($log);
        (new EwelinkDriver($this->eweAccount()))->discover();
        (new EwelinkDriver($this->eweAccount()))->poll(collect([$this->device('1000aa')]));

        $this->assertSame(1, count(array_filter($log, fn ($l) => $l['path'] === '/v2/user/login')));
        Http::assertSent(fn (Request $r) => parse_url($r->url(), PHP_URL_PATH) === '/v2/device/thing'
            && self::h($r, 'Authorization') === 'Bearer AT1' && self::h($r, 'X-CK-Appid') === 'APPID1'
            && str_contains($r->url(), 'num=0'));
    }

    public function test_ewelink_discover_maps_devices(): void
    {
        $log = [];
        $this->fakeEwe($log);
        $list = collect((new EwelinkDriver($this->eweAccount()))->discover())->keyBy('external_id');

        $this->assertCount(4, $list); // grup dilewati
        $this->assertSame('plug', $list['1000aa']['type']);
        foreach (['power_on', 'switch', 'voltage', 'current', 'power', 'rssi'] as $c) {
            $this->assertContains($c, $list['1000aa']['capabilities']);
        }
        $this->assertSame('power_meter', $list['1000bb']['type']);
        $this->assertSame(0, $list['1000bb']['capabilities']['outlet']);
        $this->assertSame('sensor_door', $list['1000cc']['type']);
        $this->assertContains('door_open', $list['1000cc']['capabilities']);
        $this->assertNotContains('switch', $list['1000cc']['capabilities']);
        $this->assertSame('sensor_th', $list['1000dd']['type']);
        $this->assertContains('temperature', $list['1000dd']['capabilities']);
    }

    public function test_ewelink_poll_maps_params(): void
    {
        $log = [];
        $this->fakeEwe($log);
        $res = (new EwelinkDriver($this->eweAccount()))->poll(collect([
            $this->device('1000aa'),
            $this->device('1000bb', ['power_on', 'switch', 'outlet' => 1], 'power_meter'),
            $this->device('1000cc', ['door_open'], 'sensor_door'),
            $this->device('1000dd', [], 'sensor_th'),
        ]));

        $this->assertSame(['power_on' => 1.0, 'voltage' => 221.5, 'current' => 0.42, 'power' => 88.1, 'rssi' => -61.0], $res['1000aa']['values']);
        $this->assertTrue($res['1000aa']['online']);
        $bb = $res['1000bb']['values'];
        $this->assertEquals(1.0, $bb['power_on']); // outlet 1
        $this->assertEqualsWithDelta(220.1, $bb['voltage'], 0.001);
        $this->assertEqualsWithDelta(1.5, $bb['current'], 0.001);
        $this->assertEqualsWithDelta(33.0, $bb['power'], 0.001);
        $this->assertFalse($res['1000cc']['online']);
        $this->assertSame(['door_open' => 1.0], $res['1000cc']['values']); // baterai volt (3) tidak dianggap %
        $this->assertSame(['power_on' => 0.0, 'temperature' => 27.4], $res['1000dd']['values']);
    }

    public function test_ewelink_commands_single_and_multi_channel(): void
    {
        $log = [];
        $this->fakeEwe($log);
        $drv = new FakePauseEwelinkDriver($this->eweAccount());

        $this->assertTrue($drv->command($this->device('1000aa', ['switch']), 'toggle')['ok']); // on → off
        $this->assertTrue($drv->command($this->device('1000bb', ['switch', 'outlet' => 0]), 'on')['ok']);
        $this->assertTrue($drv->command($this->device('1000aa', ['switch']), 'reboot')['ok']);
        $this->assertSame([5], $drv->paused);

        $posts = array_values(array_map(fn ($l) => json_decode($l['req']->body(), true),
            array_filter($log, fn ($l) => $l['path'] === '/v2/device/thing/status' && $l['method'] === 'POST')));
        $this->assertSame(['type' => 1, 'id' => '1000aa', 'params' => ['switch' => 'off']], $posts[0]);
        $this->assertSame(['type' => 1, 'id' => '1000bb', 'params' => ['switches' => [['switch' => 'on', 'outlet' => 0]]]], $posts[1]);
        $this->assertSame(['off', 'on'], [$posts[2]['params']['switch'], $posts[3]['params']['switch']]);
    }

    public function test_ewelink_expired_token_is_refreshed(): void
    {
        $log = [];
        $calls = 0;
        $this->fakeEwe($log, ['/v2/device/thing' => function (Request $r) use (&$calls) {
            $calls++;
            return self::h($r, 'Authorization') === 'Bearer AT2'
                ? Http::response($this->thingList())
                : Http::response(['error' => 402, 'msg' => 'token expired', 'data' => []]);
        }]);
        $res = (new EwelinkDriver($this->eweAccount()))->poll(collect([$this->device('1000aa')]));
        $this->assertArrayHasKey('1000aa', $res);
        $this->assertSame(2, $calls);
        Http::assertSent(fn (Request $r) => parse_url($r->url(), PHP_URL_PATH) === '/v2/user/refresh'
            && json_decode($r->body(), true) === ['rt' => 'RT1'] && str_starts_with(self::h($r, 'Authorization'), 'Sign '));
    }

    public function test_ewelink_config_fields_mark_secrets(): void
    {
        $secret = collect(EwelinkDriver::configFields())->where('secret', true)->pluck('key')->all();
        $this->assertSame(['app_secret', 'password'], $secret);
        $this->assertSame(['client_secret'], collect(TuyaDriver::configFields())->where('secret', true)->pluck('key')->values()->all());
        $this->assertSame('ewelink', EwelinkDriver::key());
        $this->assertSame('tuya', TuyaDriver::key());
    }
}

class FakePauseTuyaDriver extends TuyaDriver
{
    public array $paused = [];

    protected function pause(int $seconds): void
    {
        $this->paused[] = $seconds;
    }
}

class FakePauseEwelinkDriver extends EwelinkDriver
{
    public array $paused = [];

    protected function pause(int $seconds): void
    {
        $this->paused[] = $seconds;
    }
}
