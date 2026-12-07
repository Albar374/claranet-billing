<?php

namespace App\Support\Features\Iot\Drivers;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Drivers\Concerns\ReadsAccountConfig;
use App\Support\Features\Iot\Mqtt\MqttClient;
use Illuminate\Support\Collection;

/**
 * MQTT (broker milik sendiri: Mosquitto/EMQX/…) — perangkat Tasmota, ESPHome, atau JSON kustom.
 * Driver push: data diserap oleh command `iot:mqtt-listen` (tiap menit, ±55 dtk), bukan iot:poll.
 *
 * external_id per mode:
 *  - tasmota : topic perangkat (%topic%), opsional "#N" untuk relay ke-N (POWERN). Topik: tele/<t>/SENSOR|STATE|LWT,
 *              stat/<t>/POWER|RESULT; perintah cmnd/<t>/POWER ON|OFF|TOGGLE, cmnd/<t>/Restart 1.
 *  - esphome : topic_prefix node, opsional "#nama_switch". Topik <p>/sensor/<n>/state, <p>/switch/<n>/state,
 *              <p>/binary_sensor/<n>/state, <p>/status; perintah <p>/switch/<n>/command.
 *  - custom  : topik persis (satu topik = satu perangkat); nilai dari JSON path per metric.
 */
class MqttDriver implements IotDriver
{
    use ReadsAccountConfig;

    public function __construct(IotAccount $account)
    {
        $this->account = $account;
    }

    public static function key(): string { return 'mqtt'; }

    public static function label(): string { return 'MQTT (Tasmota / ESPHome / JSON)'; }

    public static function configFields(): array
    {
        return [
            ['key' => 'host', 'label' => 'Host broker', 'type' => 'text', 'secret' => false, 'required' => true,
                'help' => 'Mis. 10.10.0.2 atau mqtt.domain.id'],
            ['key' => 'port', 'label' => 'Port', 'type' => 'number', 'secret' => false, 'required' => false, 'help' => 'Default 1883 (TLS biasanya 8883).'],
            ['key' => 'tls', 'label' => 'TLS', 'type' => 'select', 'secret' => false, 'required' => false,
                'options' => ['0' => 'Tidak', '1' => 'Ya (tls://)']],
            ['key' => 'username', 'label' => 'Username broker', 'type' => 'text', 'secret' => false, 'required' => false],
            ['key' => 'password', 'label' => 'Password broker', 'type' => 'password', 'secret' => true, 'required' => false],
            ['key' => 'mode', 'label' => 'Format perangkat', 'type' => 'select', 'secret' => false, 'required' => true,
                'options' => ['tasmota' => 'Tasmota', 'esphome' => 'ESPHome', 'custom' => 'JSON kustom']],
            ['key' => 'topics', 'label' => 'Topik / prefix perangkat', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Pisahkan dengan koma. Tasmota: %topic% (kosong = semua). ESPHome: topic_prefix node. Kustom: topik lengkap (boleh + / #).'],
            ['key' => 'json_paths', 'label' => 'Pemetaan JSON (mode kustom)', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'metric=path dipisah koma, mis. temperature=data.temp, humidity=data.hum, mains=pln. Kosong = JSON datar {metric: nilai}.'],
            ['key' => 'command_topic', 'label' => 'Topik perintah (mode kustom)', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Mis. {topic}/set — {topic} diganti topik perangkat. Kosong = tanpa kontrol.'],
            ['key' => 'payload_on', 'label' => 'Payload ON (mode kustom)', 'type' => 'text', 'secret' => false, 'required' => false, 'help' => 'Default ON'],
            ['key' => 'payload_off', 'label' => 'Payload OFF (mode kustom)', 'type' => 'text', 'secret' => false, 'required' => false, 'help' => 'Default OFF'],
            ['key' => 'esphome_switch', 'label' => 'Nama switch ESPHome', 'type' => 'text', 'secret' => false, 'required' => false,
                'help' => 'Object id switch yang dikontrol (default "relay"; bisa per perangkat lewat external_id prefix#nama).'],
            ['key' => 'ingest_interval', 'label' => 'Simpan nilai tiap (detik)', 'type' => 'number', 'secret' => false, 'required' => false,
                'help' => 'Pesan digabung lalu disimpan paling cepat tiap N detik per perangkat. Default 15.'],
        ];
    }

    public function supportsPolling(): bool { return false; }

    public function mode(): string
    {
        $m = (string) $this->cfg('mode', 'tasmota');
        return in_array($m, ['tasmota', 'esphome', 'custom'], true) ? $m : 'tasmota';
    }

    public function ingestInterval(): int
    {
        return max(0, min(300, (int) $this->cfg('ingest_interval', 15)));
    }

    /** Klien MQTT siap pakai (belum tersambung). Dapat di-override di tes. */
    public function client(string $suffix = ''): MqttClient
    {
        $id = 'billing-iot-' . ($this->account->id ?? 0) . ($suffix !== '' ? "-{$suffix}" : '') . '-' . bin2hex(random_bytes(3));
        return new MqttClient(
            (string) $this->cfg('host', '127.0.0.1'),
            (int) $this->cfg('port', ((string) $this->cfg('tls', '0') === '1') ? 8883 : 1883),
            (string) $this->cfg('tls', '0') === '1',
            ($u = (string) $this->cfg('username', '')) !== '' ? $u : null,
            $this->secretValue('password'),
            $id,
            60,
            5.0,
        );
    }

    /* ======================================================================= API kontrak */

    public function testConnection(): array
    {
        try {
            if (trim((string) $this->cfg('host', '')) === '') return ['ok' => false, 'message' => 'Host broker wajib diisi.'];
            $c = $this->client('test');
            if (!$c->connect()) return ['ok' => false, 'message' => $c->lastError() ?: 'Gagal terhubung ke broker.'];
            $c->disconnect();
            return ['ok' => true, 'message' => 'Terhubung ke broker MQTT.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    /** Dengarkan broker beberapa detik (pesan retained LWT/state) + topik yang dikonfigurasi. */
    public function discover(): array
    {
        $seen = [];
        foreach ($this->configuredDevices() as $ext) $seen[$ext] = [];
        try {
            $c = $this->client('disc');
            if ($c->connect() && $c->subscribe($this->subscriptions())) {
                $deadline = microtime(true) + 5;
                while (microtime(true) < $deadline && $c->isConnected()) {
                    $c->loopOnce(0.5, function (string $topic, string $payload) use (&$seen) {
                        foreach ($this->parseMessage($topic, $payload) as $ext => $r) {
                            $seen[$ext] = array_merge($seen[$ext] ?? [], $r['values']);
                        }
                    });
                }
                $c->disconnect();
            }
        } catch (\Throwable) {
            // kembalikan yang sudah terkumpul
        }

        $out = [];
        foreach ($seen as $ext => $vals) {
            $caps = array_keys($vals);
            if (isset($vals['power_on'])) $caps[] = 'switch';
            $out[] = [
                'external_id'  => (string) $ext,
                'name'         => (string) $ext,
                'type'         => self::guessType($vals),
                'capabilities' => array_values(array_unique($caps)),
            ];
        }
        return $out;
    }

    /** Driver push: tidak ada polling (iot:poll melewati driver ini). */
    public function poll(Collection $devices): array
    {
        return [];
    }

    public function command(IotDevice $device, string $action, array $payload = []): array
    {
        try {
            $msg = $this->commandMessage($device, $action, $payload);
            if (!isset($msg['topic'])) return ['ok' => false, 'message' => $msg['error'] ?? 'Aksi tidak didukung.'];
            $c = $this->client('cmd');
            if (!$c->connect()) return ['ok' => false, 'message' => $c->lastError() ?: 'Gagal terhubung ke broker.'];
            $ok = $c->publish($msg['topic'], $msg['payload']);
            $c->disconnect();
            return $ok
                ? ['ok' => true, 'message' => "Perintah dikirim ke {$msg['topic']}."]
                : ['ok' => false, 'message' => $c->lastError() ?: 'Gagal mengirim perintah.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal: ' . self::safeError($e)];
        }
    }

    /* ======================================================================= topik & pemetaan (murni) */

    /** Perangkat (external_id) yang tertulis di config `topics`. */
    public function configuredDevices(): array
    {
        return self::splitList($this->cfg('topics', ''));
    }

    /** Filter SUBSCRIBE untuk akun ini. */
    public function subscriptions(): array
    {
        $list = $this->configuredDevices();
        switch ($this->mode()) {
            case 'esphome':
                if (!$list) return ['+/sensor/+/state', '+/switch/+/state', '+/binary_sensor/+/state', '+/status'];
                $f = [];
                foreach ($list as $p) $f[] = self::splitHash($p)[0] . '/#';
                return array_values(array_unique($f));
            case 'custom':
                return array_values(array_unique($list));
            default: // tasmota
                if (!$list) return ['tele/+/LWT', 'tele/+/STATE', 'tele/+/SENSOR', 'stat/+/POWER', 'stat/+/RESULT'];
                $f = [];
                foreach ($list as $t) {
                    $t = self::splitHash($t)[0];
                    $f[] = "tele/{$t}/+";
                    $f[] = "stat/{$t}/+";
                }
                return array_values(array_unique($f));
        }
    }

    /**
     * Uraikan satu pesan MQTT → [external_id => ['values' => [metric => float], 'online' => ?bool]].
     * online null = tidak mengubah status (pesan data dianggap online oleh listener).
     */
    public function parseMessage(string $topic, string $payload): array
    {
        return match ($this->mode()) {
            'esphome' => $this->parseEsphome($topic, $payload),
            'custom'  => $this->parseCustom($topic, $payload),
            default   => self::parseTasmota($topic, $payload),
        };
    }

    public static function parseTasmota(string $topic, string $payload): array
    {
        $p = explode('/', $topic);
        if (count($p) !== 3 || !in_array($p[0], ['tele', 'stat'], true)) return [];
        [$prefix, $t, $kind] = $p;
        $kindU = strtoupper($kind);
        $out = [];

        if ($prefix === 'tele' && $kindU === 'LWT') {
            $s = strtolower(trim($payload));
            if ($s === 'online' || $s === 'offline') $out[$t] = ['values' => [], 'online' => $s === 'online'];
            return $out;
        }
        if ($prefix === 'stat' && preg_match('/^POWER(\d*)$/', $kindU, $m)) {
            $n = self::num($payload);
            if ($n !== null) $out[self::relayId($t, $m[1])] = ['values' => ['power_on' => $n], 'online' => null];
            return $out;
        }

        $j = json_decode($payload, true);
        if (!is_array($j)) return [];
        if (in_array($kindU, ['STATUS8', 'STATUS10'], true) && is_array($j['StatusSNS'] ?? null)) $j = $j['StatusSNS'];

        $vals = [];
        // relay
        foreach ($j as $k => $v) {
            if (is_string($k) && preg_match('/^POWER(\d*)$/', $k, $m)) {
                $n = self::num($v);
                if ($n === null) continue;
                $id = self::relayId($t, $m[1]);
                if ($id === $t) $vals['power_on'] = $n;
                else $out[$id] = ['values' => ['power_on' => $n], 'online' => null];
            }
        }
        // energi
        if (is_array($j['ENERGY'] ?? null)) {
            $e = $j['ENERGY'];
            foreach (['Total' => 'energy_kwh', 'Power' => 'power', 'Voltage' => 'voltage', 'Current' => 'current'] as $src => $dst) {
                $x = $e[$src] ?? null;
                if (is_array($x)) $x = reset($x);   // perangkat multi-fasa: ambil fasa pertama
                if (($n = self::num($x)) !== null) $vals[$dst] = $n;
            }
        }
        // sensor suhu/kelembapan (AM2301, DS18B20, SI7021, BME280, …) — sensor pertama yang ditemukan
        foreach ($j as $k => $v) {
            if (!is_array($v) || $k === 'ENERGY' || $k === 'Wifi') continue;
            if (!isset($vals['temperature']) && ($n = self::num($v['Temperature'] ?? null)) !== null) $vals['temperature'] = $n;
            if (!isset($vals['humidity']) && ($n = self::num($v['Humidity'] ?? null)) !== null) $vals['humidity'] = $n;
        }
        if (is_array($j['Wifi'] ?? null) && ($n = self::num($j['Wifi']['Signal'] ?? null)) !== null) $vals['rssi'] = $n;

        if ($vals || $kindU === 'STATE' || $kindU === 'SENSOR') {
            $out[$t] = ['values' => $vals + ($out[$t]['values'] ?? []), 'online' => null];
        }
        return $out;
    }

    protected function parseEsphome(string $topic, string $payload): array
    {
        if (preg_match('#^(.+)/status$#', $topic, $m)) {
            $s = strtolower(trim($payload));
            return ($s === 'online' || $s === 'offline') ? [$m[1] => ['values' => [], 'online' => $s === 'online']] : [];
        }
        if (!preg_match('#^(.+)/(sensor|switch|binary_sensor)/([^/]+)/state$#', $topic, $m)) return [];
        [, $prefix, $comp, $name] = $m;
        $n = self::num($payload);
        if ($n === null) return [];

        if ($comp === 'switch') {
            $out = [$prefix . '#' . $name => ['values' => ['power_on' => $n], 'online' => null]];
            $want = (string) $this->cfg('esphome_switch', 'relay');
            if ($want === '' || $want === $name) $out[$prefix] = ['values' => ['power_on' => $n], 'online' => null];
            return $out;
        }
        $metric = $comp === 'binary_sensor' ? self::esphomeBinaryMetric($name) : self::esphomeSensorMetric($name);
        if ($metric === null) return [];
        if ($metric === 'energy_kwh' && preg_match('/(^|[^k])wh/i', $name) && !str_contains(strtolower($name), 'kwh')) $n /= 1000;
        return [$prefix => ['values' => [$metric => $n], 'online' => null]];
    }

    public static function esphomeSensorMetric(string $name): ?string
    {
        $s = strtolower($name);
        if (in_array($s, ['power_on', 'mains', 'voltage', 'current', 'power', 'energy_kwh', 'temperature',
            'humidity', 'battery_pct', 'ups_load_pct', 'ups_runtime_min', 'rssi'], true)) return $s;
        if (str_contains($s, 'factor') || str_contains($s, 'frequen')) return null;
        return match (true) {
            str_contains($s, 'temp') || str_contains($s, 'suhu')                     => 'temperature',
            str_contains($s, 'humid') || str_contains($s, 'kelembap')                => 'humidity',
            str_contains($s, 'rssi') || str_contains($s, 'signal') || str_contains($s, 'sinyal') => 'rssi',
            str_contains($s, 'batt') || str_contains($s, 'baterai')                  => 'battery_pct',
            str_contains($s, 'energy') || str_contains($s, 'energi') || str_contains($s, 'kwh') || str_contains($s, 'total_daily') => 'energy_kwh',
            str_contains($s, 'volt') || str_contains($s, 'tegangan')                 => 'voltage',
            str_contains($s, 'current') || str_contains($s, 'arus') || str_contains($s, 'ampere') => 'current',
            str_contains($s, 'power') || str_contains($s, 'daya') || str_contains($s, 'watt') => 'power',
            default => null,
        };
    }

    public static function esphomeBinaryMetric(string $name): ?string
    {
        $s = strtolower($name);
        return match (true) {
            str_contains($s, 'door') || str_contains($s, 'pintu') || str_contains($s, 'window') || str_contains($s, 'contact') => 'door_open',
            str_contains($s, 'smoke') || str_contains($s, 'asap')                                    => 'smoke',
            str_contains($s, 'water') || str_contains($s, 'leak') || str_contains($s, 'flood') || str_contains($s, 'banjir') => 'water_leak',
            str_contains($s, 'mains') || str_contains($s, 'pln') || str_contains($s, 'ac_') || str_contains($s, 'power') || str_contains($s, 'listrik') => 'mains',
            str_contains($s, 'on_battery') || str_contains($s, 'onbatt')                             => 'ups_on_battery',
            default => null,
        };
    }

    protected function parseCustom(string $topic, string $payload): array
    {
        $match = null;
        foreach ($this->configuredDevices() as $f) {
            if (MqttClient::topicMatches($f, $topic)) { $match = $f; break; }
        }
        if ($match === null) return [];
        $paths = self::parsePaths((string) $this->cfg('json_paths', ''));
        $j = json_decode($payload, true);
        $vals = [];
        if (is_array($j)) {
            if ($paths) {
                foreach ($paths as $metric => $path) {
                    $x = $path === '' ? null : data_get($j, $path);
                    if (($n = self::num($x)) !== null) $vals[$metric] = $n;
                }
            } else {
                $flat = is_array($j['values'] ?? null) ? $j['values'] : $j;
                foreach ($flat as $k => $x) {
                    if (is_string($k) && preg_match('/^[a-z_]+$/', $k) && ($n = self::num($x)) !== null) $vals[$k] = $n;
                }
            }
            $online = array_key_exists('online', $j) ? (bool) self::num($j['online']) : null;
            return [$topic => ['values' => $vals, 'online' => $online]];
        }
        // payload polos (angka / ON / OFF): metric pertama di pemetaan, atau power_on
        $n = self::num($payload);
        if ($n === null) return [];
        $metric = $paths ? array_key_first($paths) : 'power_on';
        return [$topic => ['values' => [$metric => $n], 'online' => null]];
    }

    /** "temperature=data.temp, humidity=data.hum" → [metric => path] */
    public static function parsePaths(string $text): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', $text) ?: [] as $pair) {
            if (!str_contains($pair, '=')) continue;
            [$k, $v] = array_map('trim', explode('=', $pair, 2));
            if ($k !== '' && preg_match('/^[a-z_]+$/', $k)) $out[$k] = $v;
        }
        return $out;
    }

    /**
     * Topik + payload perintah untuk perangkat; ['error' => ..] bila tidak didukung.
     * @return array{topic?:string, payload?:string, error?:string}
     */
    public function commandMessage(IotDevice $device, string $action, array $payload = []): array
    {
        $ext = (string) $device->external_id;
        if (!in_array($action, ['on', 'off', 'toggle', 'reboot', 'custom'], true)) return ['error' => "Aksi '{$action}' tidak dikenal."];

        if ($action === 'custom') {
            $t = trim((string) ($payload['topic'] ?? ''));
            if ($t === '' || str_contains($t, '#') || str_contains($t, '+')) return ['error' => 'Topik perintah kustom wajib diisi (tanpa wildcard).'];
            return ['topic' => $t, 'payload' => (string) ($payload['payload'] ?? '')];
        }

        switch ($this->mode()) {
            case 'esphome':
                [$prefix, $sw] = self::splitHash($ext);
                if ($action === 'reboot') return ['topic' => "{$prefix}/button/restart/command", 'payload' => 'PRESS'];
                $sw = $sw ?? ((string) $this->cfg('esphome_switch', 'relay') ?: 'relay');
                return ['topic' => "{$prefix}/switch/{$sw}/command", 'payload' => strtoupper($action)];
            case 'custom':
                $tpl = trim((string) $this->cfg('command_topic', ''));
                if ($tpl === '') return ['error' => 'Topik perintah belum diatur pada akun MQTT.'];
                if ($action === 'reboot') return ['error' => 'Reboot tidak tersedia pada mode JSON kustom.'];
                if ($action === 'toggle') {
                    $lv = $device->last_values ?? [];
                    if (is_string($lv)) $lv = json_decode($lv, true) ?: [];
                    $action = ((float) ($lv['power_on'] ?? 0)) >= 1 ? 'off' : 'on';
                }
                return [
                    'topic'   => str_replace('{topic}', $ext, $tpl),
                    'payload' => $action === 'on' ? (string) $this->cfg('payload_on', 'ON') : (string) $this->cfg('payload_off', 'OFF'),
                ];
            default: // tasmota
                [$t, $n] = self::splitHash($ext);
                if ($action === 'reboot') return ['topic' => "cmnd/{$t}/Restart", 'payload' => '1'];
                return ['topic' => "cmnd/{$t}/POWER" . ($n ?? ''), 'payload' => strtoupper($action)];
        }
    }

    public static function guessType(array $vals): string
    {
        return match (true) {
            isset($vals['ups_on_battery']) || isset($vals['ups_load_pct'])        => 'ups',
            isset($vals['power_on'])                                              => isset($vals['power']) ? 'plug' : 'relay',
            isset($vals['power']) || isset($vals['energy_kwh'])                    => 'power_meter',
            isset($vals['door_open'])                                             => 'sensor_door',
            isset($vals['smoke'])                                                 => 'sensor_smoke',
            isset($vals['water_leak'])                                            => 'sensor_water',
            isset($vals['temperature']) || isset($vals['humidity'])               => 'sensor_th',
            default                                                               => 'generic',
        };
    }

    /** "abc#2" → ['abc', '2']; "abc" → ['abc', null]. */
    public static function splitHash(string $ext): array
    {
        $i = strrpos($ext, '#');
        if ($i === false || $i === 0 || $i === strlen($ext) - 1) return [$ext, null];
        return [substr($ext, 0, $i), substr($ext, $i + 1)];
    }

    /** Relay Tasmota: POWER / POWER1 → topic; POWERn (n≥2) → "topic#n". */
    private static function relayId(string $t, string $n): string
    {
        return ($n === '' || $n === '1') ? $t : "{$t}#{$n}";
    }
}
