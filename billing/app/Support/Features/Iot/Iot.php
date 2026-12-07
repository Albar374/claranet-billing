<?php

namespace App\Support\Features\Iot;

use App\Models\IotAccount;
use App\Models\IotCommand;
use App\Models\IotDevice;
use App\Models\IotEvent;
use App\Models\IotReading;
use App\Models\IotReadingHourly;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\Features\Iot\Events\IotDeviceStatusChanged;
use App\Support\Features\Iot\Events\IotReadingIngested;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL PERANGKAT IoT — service inti (CONTRACT I). Perangkat aftermarket online (Tuya, eWeLink, Shelly,
 * MQTT/Tasmota/ESPHome, SNMP UPS, webhook HTTP) untuk memantau POP/ODC/kantor: PLN, UPS, suhu, pintu, kWh, relay.
 *
 * Tabel per perusahaan (koneksi A & B): iot_accounts, iot_devices, iot_readings, iot_readings_hourly,
 * iot_commands, iot_events. Semua penulisan pembacaan WAJIB lewat ingest().
 *
 * Saklar (Setting grup "iot", global di mysql):
 *   iot_enabled          '0'   master fitur (poll/offline-check/webhook/halaman)
 *   iot_offline_minutes  '5'   perangkat dianggap offline bila tidak terlihat N menit
 *   iot_raw_days         '14'  pembacaan mentah disimpan N hari (rollup per jam disimpan 400 hari)
 */
final class Iot
{
    public const DEFAULTS = [
        'iot_enabled'         => '0',
        'iot_offline_minutes' => '5',
        'iot_raw_days'        => '14',
    ];

    /** Batas [min, max, label] setting angka. */
    public const NUMERIC = [
        'iot_offline_minutes' => [1, 1440, 'perangkat offline setelah (menit)'],
        'iot_raw_days'        => [1, 90, 'pembacaan mentah disimpan (hari)'],
    ];

    public const HOURLY_DAYS   = 400;   // retensi rollup per jam
    public const LOG_DAYS      = 400;   // retensi iot_events & iot_commands
    public const RAW_MAX_HOURS = 48;    // series(): ≤ 48 jam pakai data mentah
    public const POLL_TIMEBOX  = 20;    // detik per akun per putaran iot:poll

    public const ACTIONS = ['on', 'off', 'toggle', 'reboot', 'custom'];

    /**
     * Metric standar: key => [label, satuan, boolean?]. Driver memetakan field vendor ke key ini (persis).
     */
    public const METRICS = [
        'power_on'        => ['Relay', '', true],
        'mains'           => ['Listrik PLN', '', true],
        'voltage'         => ['Tegangan', 'V', false],
        'current'         => ['Arus', 'A', false],
        'power'           => ['Daya', 'W', false],
        'energy_kwh'      => ['Energi', 'kWh', false],
        'temperature'     => ['Suhu', '°C', false],
        'humidity'        => ['Kelembapan', '%', false],
        'door_open'       => ['Pintu terbuka', '', true],
        'smoke'           => ['Asap', '', true],
        'water_leak'      => ['Kebocoran air', '', true],
        'battery_pct'     => ['Baterai', '%', false],
        'ups_on_battery'  => ['UPS pakai baterai', '', true],
        'ups_load_pct'    => ['Beban UPS', '%', false],
        'ups_runtime_min' => ['Sisa waktu UPS', 'menit', false],
        'rssi'            => ['Sinyal', 'dBm', false],
    ];

    /** Maks. jumlah metric per sekali ingest (perlindungan webhook). */
    public const MAX_METRICS = 50;

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return self::raw('iot_enabled') === '1';
    }

    public static function offlineMinutes(): int { return self::num('iot_offline_minutes'); }
    public static function rawDays(): int        { return self::num('iot_raw_days'); }

    public static function settings(): array
    {
        return [
            'iot_enabled'         => self::enabled(),
            'iot_offline_minutes' => self::offlineMinutes(),
            'iot_raw_days'        => self::rawDays(),
        ];
    }

    public static function saveSettings(array $data): void
    {
        if (array_key_exists('iot_enabled', $data)) {
            Setting::set('iot_enabled', !empty($data['iot_enabled']) ? '1' : '0', 'Perangkat IoT: aktif', 'boolean', 'iot');
        }
        foreach (self::NUMERIC as $k => [$min, $max, $label]) {
            if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') {
                Setting::set($k, (string) max($min, min($max, (int) $data[$k])), 'Perangkat IoT: ' . $label, 'number', 'iot');
            }
        }
    }

    private static function raw(string $key): string
    {
        try {
            return (string) Setting::get($key, self::DEFAULTS[$key]);
        } catch (\Throwable) {
            return self::DEFAULTS[$key];
        }
    }

    private static function num(string $key): int
    {
        [$min, $max] = self::NUMERIC[$key];
        $v = self::raw($key);
        $v = is_numeric($v) ? (int) $v : (int) self::DEFAULTS[$key];
        return max($min, min($max, $v));
    }

    public static function metricLabel(string $metric): string
    {
        return self::METRICS[$metric][0] ?? $metric;
    }

    public static function metricUnit(string $metric): string
    {
        return self::METRICS[$metric][1] ?? '';
    }

    public static function isBoolMetric(string $metric): bool
    {
        return (bool) (self::METRICS[$metric][2] ?? false);
    }

    /** Nilai siap tampil, mis. "230.1 V" / "Ya" / "Tidak". */
    public static function formatValue(string $metric, $value): string
    {
        if ($value === null || !is_numeric($value)) return '—';
        if (self::isBoolMetric($metric)) {
            $on = (float) $value >= 0.5;
            return match ($metric) {
                'power_on'       => $on ? 'ON' : 'OFF',
                'mains'          => $on ? 'Ada' : 'Padam',
                'door_open'      => $on ? 'Terbuka' : 'Tertutup',
                'ups_on_battery' => $on ? 'Baterai' : 'PLN',
                default          => $on ? 'Ya' : 'Tidak',
            };
        }
        $v = (float) $value;
        $s = rtrim(rtrim(number_format($v, abs($v) >= 100 ? 1 : 2, '.', ''), '0'), '.');
        $u = self::metricUnit($metric);
        return $u !== '' ? "{$s} {$u}" : $s;
    }

    // ── Koneksi perusahaan ──────────────────────────────────────────────────

    /** Tabel IoT sudah ada di koneksi (default: koneksi aktif). */
    public static function ready(?string $conn = null): bool
    {
        try {
            $s = Schema::connection($conn ?: DB::getDefaultConnection());
            return $s->hasTable('iot_accounts') && $s->hasTable('iot_devices') && $s->hasTable('iot_readings')
                && $s->hasTable('iot_readings_hourly') && $s->hasTable('iot_events') && $s->hasTable('iot_commands');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Koneksi perusahaan yang tabel IoT-nya siap. */
    public static function connections(): array
    {
        $list = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        $out = [];
        foreach ($list as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            if (self::ready($conn)) $out[] = $conn;
        }
        return $out;
    }

    /**
     * Jalankan $fn dengan koneksi default + CompanyContext = perusahaan $conn (listener & service lain
     * memakai koneksi default). Dipulihkan sesudahnya. Exception diteruskan.
     */
    public static function onConnection(string $conn, callable $fn)
    {
        $original = DB::getDefaultConnection();
        $ctx = app(CompanyContext::class);
        $originalCompany = $ctx->id();
        try {
            DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);
            $ctx->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
            return $fn($conn);
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
            $ctx->set($originalCompany);
        }
    }

    /** Koneksi tempat model berada (fallback koneksi default). */
    private static function connOf($model): string
    {
        return $model->getConnectionName() ?: DB::getDefaultConnection();
    }

    // ── Rahasia akun ────────────────────────────────────────────────────────

    /** Semua field rahasia akun (didekripsi). Jangan pernah ditampilkan/log. */
    public static function secrets(IotAccount $a): array
    {
        $raw = (string) ($a->getAttributes()['secret'] ?? '');
        if ($raw === '') return [];
        try {
            $data = json_decode(Crypt::decryptString($raw), true);
            return is_array($data) ? $data : [];
        } catch (\Throwable) {
            return []; // APP_KEY berubah / rusak → anggap kosong
        }
    }

    public static function secret(IotAccount $a, string $key): ?string
    {
        $v = self::secrets($a)[$key] ?? null;
        return $v === null || $v === '' ? null : (string) $v;
    }

    public static function hasSecret(IotAccount $a, string $key): bool
    {
        return self::secret($a, $key) !== null;
    }

    /**
     * Gabungkan field rahasia lalu simpan terenkripsi. Nilai '' diabaikan (form kosong = tidak diganti),
     * nilai null menghapus field. Menyimpan akun bila sudah ada di DB.
     */
    public static function setSecrets(IotAccount $a, array $kv): void
    {
        $cur = self::secrets($a);
        foreach ($kv as $k => $v) {
            if ($v === null) { unset($cur[$k]); continue; }
            $v = (string) $v;
            if ($v === '') continue;
            $cur[(string) $k] = $v;
        }
        $a->forceFill(['secret' => $cur ? Crypt::encryptString(json_encode($cur)) : null]);
        if ($a->exists) $a->save();
    }

    // ── Ingest (satu-satunya jalur tulis pembacaan) ─────────────────────────

    /**
     * Normalisasi nilai: key snake_case (≤ 40), nilai numerik/bool/"on|off|true|false" → float. Lainnya dibuang.
     * @return array<string, float>
     */
    public static function normalizeValues(array $values): array
    {
        $out = [];
        foreach ($values as $k => $v) {
            if (count($out) >= self::MAX_METRICS) break;
            if (!is_string($k) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $k)) continue;
            if (is_bool($v)) { $out[$k] = $v ? 1.0 : 0.0; continue; }
            if (is_int($v) || is_float($v)) {
                if (is_finite((float) $v)) $out[$k] = (float) $v;
                continue;
            }
            if (is_string($v)) {
                $s = strtolower(trim($v));
                if (is_numeric($s)) { $out[$k] = (float) $s; continue; }
                if (in_array($s, ['on', 'true', 'online', 'open', 'yes'], true)) { $out[$k] = 1.0; continue; }
                if (in_array($s, ['off', 'false', 'offline', 'closed', 'close', 'no'], true)) { $out[$k] = 0.0; continue; }
            }
        }
        return $out;
    }

    /**
     * Serap pembacaan perangkat.
     *  - $online true  → perangkat online, last_seen_at = $at, nilai disimpan.
     *  - $online false → perangkat offline (nilai diabaikan), last_seen_at tidak berubah.
     *  - $online null  → status online tidak diubah; nilai (bila ada) tetap disimpan & last_seen_at diperbarui.
     * Transisi online⇄offline → iot_events + IotDeviceStatusChanged. Ada nilai → IotReadingIngested.
     */
    public static function ingest(IotDevice $d, array $values, ?bool $online = true, ?Carbon $at = null): void
    {
        $conn = self::connOf($d);
        $at = $at ? $at->copy() : now();
        $values = $online === false ? [] : self::normalizeValues($values);
        $previous = is_array($d->last_values) ? $d->last_values : [];
        $wasOnline = (bool) $d->online;

        if ($values) {
            $ts = $at->format('Y-m-d H:i:s');
            $rows = [];
            foreach ($values as $metric => $v) {
                $rows[] = ['device_id' => $d->id, 'metric' => $metric, 'value' => $v, 'recorded_at' => $ts];
            }
            IotReading::on($conn)->insert($rows);
        }

        $isNewer = !$d->last_seen_at || $at->greaterThanOrEqualTo($d->last_seen_at);
        $updates = [];
        if ($values && $isNewer) {
            $updates['last_values'] = array_merge($previous, $values);
        }
        if ($online === true || ($online === null && $values)) {
            if ($isNewer) $updates['last_seen_at'] = $at;
        }
        $nowOnline = $online === null ? $wasOnline : $online;
        if ($online !== null) $updates['online'] = $online;

        if ($updates) {
            $d->forceFill($updates);
            $d->save();
        }

        if ($nowOnline !== $wasOnline) {
            self::event($d, $nowOnline ? 'online' : 'offline',
                $nowOnline ? 'Perangkat kembali online' : 'Perangkat offline', [], $at);
        }

        try {
            if ($values) event(new IotReadingIngested($d, $values, $previous));
            if ($nowOnline !== $wasOnline) event(new IotDeviceStatusChanged($d, $nowOnline));
        } catch (\Throwable $e) {
            Log::warning('[IoT] listener gagal: ' . $e->getMessage(), ['device_id' => $d->id]);
        }
    }

    /** Catat timeline perangkat (online|offline|value|command|alert). */
    public static function event(IotDevice $d, string $type, string $message, array $data = [], ?Carbon $at = null): ?IotEvent
    {
        try {
            $e = new IotEvent();
            $e->setConnection(self::connOf($d));
            $e->forceFill([
                'device_id'  => $d->id,
                'type'       => $type,
                'message'    => mb_substr($message, 0, 250),
                'data'       => $data ?: null,
                'created_at' => $at ?: now(),
            ])->save();
            return $e;
        } catch (\Throwable $ex) {
            Log::warning('[IoT] gagal mencatat event: ' . $ex->getMessage());
            return null;
        }
    }

    /**
     * Payload webhook → [values, online]. Terima {"values":{..},"online":true} atau datar {metric: angka}.
     * @return array{0: array<string,float>, 1: ?bool}
     */
    public static function parsePayload(array $payload): array
    {
        $online = null;
        if (array_key_exists('online', $payload)) {
            $o = $payload['online'];
            $online = is_bool($o) ? $o : in_array(strtolower(trim((string) $o)), ['1', 'true', 'on', 'online', 'yes'], true);
        }
        if (isset($payload['values']) && is_array($payload['values'])) {
            $values = $payload['values'];
        } else {
            $values = $payload;
            unset($values['online'], $values['values'], $values['token']);
        }
        return [self::normalizeValues($values), $online];
    }

    // ── Perintah ────────────────────────────────────────────────────────────

    /**
     * Kirim perintah ke perangkat lewat driver akunnya. Cek izin/saklar = tugas pemanggil.
     * Selalu dicatat di iot_commands + iot_events; bila driver mendukung polling, perangkat di-poll ulang sekali.
     * @return array{ok:bool, message:string}
     */
    public static function command(IotDevice $d, string $action, array $payload = [], ?User $u = null): array
    {
        $conn = self::connOf($d);
        $result = ['ok' => false, 'message' => 'Perintah tidak dikenal.'];
        $driver = null;

        if (in_array($action, self::ACTIONS, true)) {
            $account = IotAccount::on($conn)->find($d->account_id);
            if (!$account) {
                $result = ['ok' => false, 'message' => 'Akun perangkat tidak ditemukan.'];
            } elseif (!$account->is_active) {
                $result = ['ok' => false, 'message' => 'Akun perangkat nonaktif.'];
            } elseif (!$d->is_active) {
                $result = ['ok' => false, 'message' => 'Perangkat nonaktif.'];
            } else {
                try {
                    $driver = IotDriverRegistry::make($account);
                    $r = $driver->command($d, $action, $payload);
                    $result = [
                        'ok'      => (bool) ($r['ok'] ?? false),
                        'message' => (string) ($r['message'] ?? (($r['ok'] ?? false) ? 'Berhasil.' : 'Gagal.')),
                    ];
                } catch (\Throwable $e) {
                    $driver = null;
                    $result = ['ok' => false, 'message' => 'Driver gagal: ' . mb_substr($e->getMessage(), 0, 200)];
                }
            }
        }

        try {
            $cmd = new IotCommand();
            $cmd->setConnection($conn);
            $cmd->forceFill([
                'device_id' => $d->id,
                'user_id'   => $u?->id,
                'action'    => in_array($action, self::ACTIONS, true) ? $action : 'custom',
                'payload'   => $payload ?: null,
                'status'    => $result['ok'] ? 'ok' : 'failed',
                'response'  => mb_substr($result['message'], 0, 2000),
            ])->save();
        } catch (\Throwable $e) {
            Log::warning('[IoT] gagal mencatat perintah: ' . $e->getMessage());
        }

        $who = $u ? ' oleh ' . $u->name : '';
        self::event($d, 'command', sprintf('Perintah %s%s: %s', strtoupper($action), $who, $result['ok'] ? 'berhasil' : 'gagal'),
            ['action' => $action, 'ok' => $result['ok'], 'message' => mb_substr($result['message'], 0, 250), 'user_id' => $u?->id]);

        if ($result['ok'] && $driver) {
            try {
                if ($driver->supportsPolling()) {
                    $r = $driver->poll(collect([$d]));
                    $row = $r[(string) $d->external_id] ?? null;
                    if (is_array($row)) {
                        self::ingest($d, (array) ($row['values'] ?? []), array_key_exists('online', $row) ? (bool) $row['online'] : true);
                    }
                }
            } catch (\Throwable $e) {
                Log::info('[IoT] poll ulang setelah perintah gagal: ' . $e->getMessage());
            }
        }

        return $result;
    }

    // ── Deret waktu ─────────────────────────────────────────────────────────

    /**
     * Deret waktu satu metric (koneksi aktif). Rentang ≤ 48 jam = data mentah, selain itu rata-rata per jam
     * (jam yang belum di-rollup dihitung dari data mentah).
     * @return array<int, array{t:string, v:float}>
     */
    public static function series(int $deviceId, string $metric, Carbon $from, Carbon $to): array
    {
        if ($to->lessThan($from)) [$from, $to] = [$to, $from];

        if ($from->diffInHours($to, true) <= self::RAW_MAX_HOURS) {
            return IotReading::query()->where('device_id', $deviceId)->where('metric', $metric)
                ->whereBetween('recorded_at', [$from, $to])->orderBy('recorded_at')->limit(20000)
                ->get(['recorded_at', 'value'])
                ->map(fn ($r) => ['t' => $r->recorded_at->toIso8601String(), 'v' => (float) $r->value])
                ->all();
        }

        $hourly = IotReadingHourly::query()->where('device_id', $deviceId)->where('metric', $metric)
            ->whereBetween('hour', [$from->copy()->startOfHour(), $to])->orderBy('hour')
            ->get(['hour', 'avg']);
        $out = [];
        $lastHour = null;
        foreach ($hourly as $h) {
            $out[] = ['t' => $h->hour->toIso8601String(), 'v' => (float) $h->avg];
            $lastHour = $h->hour;
        }

        // Jam yang belum di-rollup → hitung dari data mentah.
        $rawFrom = $lastHour ? $lastHour->copy()->addHour() : $from->copy()->startOfHour();
        if ($rawFrom->lessThanOrEqualTo($to)) {
            $buckets = [];
            $rows = IotReading::query()->where('device_id', $deviceId)->where('metric', $metric)
                ->where('recorded_at', '>=', $rawFrom)->where('recorded_at', '<=', $to)
                ->orderBy('recorded_at')->limit(50000)->get(['recorded_at', 'value']);
            foreach ($rows as $r) {
                $k = $r->recorded_at->copy()->startOfHour()->toIso8601String();
                $buckets[$k] ??= [0.0, 0];
                $buckets[$k][0] += (float) $r->value;
                $buckets[$k][1]++;
            }
            foreach ($buckets as $t => [$sum, $n]) {
                $out[] = ['t' => $t, 'v' => round($sum / max(1, $n), 4)];
            }
        }
        return $out;
    }

    // ── Sinkronisasi perangkat ──────────────────────────────────────────────

    /**
     * discover() → upsert perangkat (tidak pernah menghapus). Perangkat yang sudah ada: nama/tipe/lokasi dari admin
     * dipertahankan, capabilities hasil discover ditambahkan (pengaturan key=>nilai tetap).
     * @return array{ok:bool, found:int, created:int, updated:int, message:string}
     */
    public static function syncDevices(IotAccount $a): array
    {
        $conn = self::connOf($a);
        $out = ['ok' => false, 'found' => 0, 'created' => 0, 'updated' => 0, 'message' => ''];
        try {
            $driver = IotDriverRegistry::make($a);
            $a->setAttribute('last_error', null); // driver menandai error dengan mengisi ini (tanpa save)
            $list = $driver->discover();
        } catch (\Throwable $e) {
            $out['message'] = 'Gagal mengambil daftar perangkat: ' . mb_substr($e->getMessage(), 0, 200);
            $a->forceFill(['last_error' => $out['message']])->save();
            return $out;
        }
        if ($a->last_error) {
            $out['message'] = (string) $a->last_error;
            $a->save();
            return $out;
        }

        foreach ((array) $list as $item) {
            if (!is_array($item)) continue;
            $ext = trim((string) ($item['external_id'] ?? ''));
            if ($ext === '') continue;
            $out['found']++;
            $type = (string) ($item['type'] ?? 'generic');
            if (!array_key_exists($type, IotDevice::TYPES)) $type = 'generic';
            $caps = array_values(array_unique(array_filter((array) ($item['capabilities'] ?? []), 'is_string')));

            $d = IotDevice::on($conn)->where('account_id', $a->id)->where('external_id', $ext)->first();
            if (!$d) {
                $d = new IotDevice();
                $d->setConnection($conn);
                $d->forceFill([
                    'account_id'   => $a->id,
                    'external_id'  => mb_substr($ext, 0, 191),
                    'name'         => mb_substr(trim((string) ($item['name'] ?? '')) ?: $ext, 0, 150),
                    'type'         => $type,
                    'capabilities' => $caps,
                    'is_active'    => true,
                    'online'       => false,
                ])->save();
                $out['created']++;
                continue;
            }
            $cur = is_array($d->capabilities) ? $d->capabilities : [];
            $merged = $cur;
            foreach ($caps as $c) {
                if (!in_array($c, $cur, true)) $merged[] = $c;
            }
            if ($merged !== $cur) {
                $d->forceFill(['capabilities' => $merged])->save();
                $out['updated']++;
            }
        }

        $a->forceFill(['last_sync_at' => now(), 'last_error' => null])->save();
        $out['ok'] = true;
        $out['message'] = sprintf('Ditemukan %d perangkat · baru %d · diperbarui %d.', $out['found'], $out['created'], $out['updated']);
        return $out;
    }

    // ── Webhook ─────────────────────────────────────────────────────────────

    /** Pastikan perangkat punya hook_token (dibuat bila kosong). */
    public static function ensureHookToken(IotDevice $d, bool $regenerate = false): string
    {
        if ($regenerate || !$d->hook_token) {
            $d->forceFill(['hook_token' => IotDevice::newHookToken()])->save();
        }
        return (string) $d->hook_token;
    }

    /** URL webhook perangkat (null bila belum punya token). */
    public static function hookUrl(IotDevice $d): ?string
    {
        return $d->hook_token ? url('/api/iot/hook/' . $d->hook_token) : null;
    }

    /** Cari perangkat ber-token di semua perusahaan → [koneksi, perangkat] atau null. */
    public static function findByHookToken(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{20,80}$/', $token)) return null;
        foreach (self::connections() as $conn) {
            try {
                $d = IotDevice::on($conn)->where('hook_token', $token)->first();
                if ($d) return [$conn, $d];
            } catch (\Throwable) {
                continue;
            }
        }
        return null;
    }

    // ── Polling / offline / rollup (dipakai command) ────────────────────────

    /** Akun boleh di-poll sekarang (aktif, driver ada & mendukung polling, tidak sedang backoff). */
    public static function pollDue(IotAccount $a): bool
    {
        return $a->is_active && (!$a->next_poll_at || $a->next_poll_at->lessThanOrEqualTo(now()));
    }

    /**
     * Poll satu akun (koneksi model). Gagal → fail_count++, next_poll_at backoff 1,2,4,8,16,30 menit.
     * @return array{status:string, devices:int, updated:int, message:string}  status: ok|failed|skipped
     */
    public static function pollAccount(IotAccount $a): array
    {
        $conn = self::connOf($a);
        $out = ['status' => 'skipped', 'devices' => 0, 'updated' => 0, 'message' => ''];
        try {
            $driver = IotDriverRegistry::make($a);
        } catch (\Throwable $e) {
            $out['message'] = 'Driver tidak tersedia.';
            return $out;
        }
        try {
            if (!$driver->supportsPolling()) {
                $out['message'] = 'Driver push (tanpa polling).';
                return $out;
            }
        } catch (\Throwable) {
            return $out;
        }

        $devices = IotDevice::on($conn)->where('account_id', $a->id)->where('is_active', true)->orderBy('id')->get();
        $out['devices'] = $devices->count();
        if ($devices->isEmpty()) {
            $out['message'] = 'Tidak ada perangkat aktif.';
            return $out;
        }

        $error = null;
        $result = [];
        $a->setAttribute('last_error', null); // driver menandai error dengan mengisi ini (tanpa save)
        $started = microtime(true);
        try {
            $result = (array) $driver->poll($devices);
        } catch (\Throwable $e) {
            $error = 'Poll gagal: ' . mb_substr($e->getMessage(), 0, 300);
        }
        if (!$error && $a->last_error) $error = (string) $a->last_error;
        if (!$error && !$result) $error = 'Tidak ada data dari driver.';
        $elapsed = microtime(true) - $started;

        foreach ($devices as $d) {
            $row = $result[(string) $d->external_id] ?? null;
            if (!is_array($row)) continue;
            try {
                self::ingest($d, (array) ($row['values'] ?? []), array_key_exists('online', $row) ? (bool) $row['online'] : true);
                $out['updated']++;
            } catch (\Throwable $e) {
                Log::warning('[IoT] ingest gagal: ' . $e->getMessage(), ['device_id' => $d->id]);
            }
        }

        if ($error) {
            $fails = (int) $a->fail_count + 1;
            $a->forceFill([
                'last_error'   => mb_substr($error, 0, 1000),
                'fail_count'   => $fails,
                'next_poll_at' => now()->addMinutes(min(30, 2 ** min(5, $fails - 1))),
            ])->save();
            $out['status'] = 'failed';
            $out['message'] = $error;
        } else {
            $a->forceFill(['last_error' => null, 'fail_count' => 0, 'next_poll_at' => null])->save();
            $out['status'] = 'ok';
            $out['message'] = sprintf('%d/%d perangkat', $out['updated'], $out['devices']);
        }
        if ($elapsed > self::POLL_TIMEBOX) {
            Log::info(sprintf('[IoT] akun #%d poll %.1f dtk (melebihi %d dtk)', $a->id, $elapsed, self::POLL_TIMEBOX));
        }
        return $out;
    }

    /**
     * Tandai offline perangkat online yang tidak terlihat > iot_offline_minutes (koneksi aktif).
     * @return int jumlah perangkat yang ditandai offline
     */
    public static function offlineCheck(): int
    {
        $cut = now()->subMinutes(self::offlineMinutes());
        $n = 0;
        $devices = IotDevice::query()->where('is_active', true)->where('online', true)
            ->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $cut))
            ->orderBy('id')->limit(2000)->get();
        foreach ($devices as $d) {
            try {
                self::ingest($d, [], false);
                $n++;
            } catch (\Throwable $e) {
                Log::warning('[IoT] offline-check gagal: ' . $e->getMessage(), ['device_id' => $d->id]);
            }
        }
        return $n;
    }

    /**
     * Rollup pembacaan mentah → per jam (avg/min/max/last/samples), idempoten (jam terakhir dihitung ulang).
     * Jam berjalan tidak di-rollup. Koneksi aktif.
     * @return array{devices:int, rows:int}
     */
    public static function rollup(): array
    {
        $stats = ['devices' => 0, 'rows' => 0];
        $end = now()->startOfHour();
        $floor = now()->subDays(self::rawDays())->startOfHour();

        foreach (IotReading::query()->select('device_id')->distinct()->orderBy('device_id')->pluck('device_id') as $id) {
            $last = IotReadingHourly::query()->where('device_id', $id)->max('hour');
            $start = $last ? Carbon::parse($last) : $floor->copy();
            if ($start->lessThan($floor)) $start = $floor->copy();
            if ($start->greaterThanOrEqualTo($end)) continue;

            $agg = [];
            $cursor = IotReading::query()->where('device_id', $id)
                ->where('recorded_at', '>=', $start)->where('recorded_at', '<', $end)
                ->orderBy('recorded_at')->orderBy('id')->cursor();
            foreach ($cursor as $r) {
                $h = $r->recorded_at->format('Y-m-d H:00:00');
                $k = $r->metric . '|' . $h;
                $v = (float) $r->value;
                if (!isset($agg[$k])) {
                    $agg[$k] = ['device_id' => $id, 'metric' => $r->metric, 'hour' => $h, 'sum' => 0.0, 'min' => $v, 'max' => $v, 'last' => $v, 'samples' => 0];
                }
                $agg[$k]['sum'] += $v;
                $agg[$k]['min'] = min($agg[$k]['min'], $v);
                $agg[$k]['max'] = max($agg[$k]['max'], $v);
                $agg[$k]['last'] = $v;
                $agg[$k]['samples']++;
            }
            if (!$agg) continue;

            $rows = [];
            foreach ($agg as $a) {
                $rows[] = [
                    'device_id' => $a['device_id'], 'metric' => $a['metric'], 'hour' => $a['hour'],
                    'avg' => round($a['sum'] / max(1, $a['samples']), 6), 'min' => $a['min'], 'max' => $a['max'],
                    'last' => $a['last'], 'samples' => $a['samples'],
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                IotReadingHourly::query()->upsert($chunk, ['device_id', 'metric', 'hour'], ['avg', 'min', 'max', 'last', 'samples']);
            }
            $stats['devices']++;
            $stats['rows'] += count($rows);
        }
        return $stats;
    }

    /**
     * Retensi (koneksi aktif): mentah > iot_raw_days, rollup > 400 hari, event & log perintah > 400 hari.
     * @return array{raw:int, hourly:int, events:int, commands:int}
     */
    public static function prune(): array
    {
        $out = ['raw' => 0, 'hourly' => 0, 'events' => 0, 'commands' => 0];
        $jobs = [
            'raw'      => [IotReading::class, 'recorded_at', now()->subDays(self::rawDays())],
            'hourly'   => [IotReadingHourly::class, 'hour', now()->subDays(self::HOURLY_DAYS)],
            'events'   => [IotEvent::class, 'created_at', now()->subDays(self::LOG_DAYS)],
            'commands' => [IotCommand::class, 'created_at', now()->subDays(self::LOG_DAYS)],
        ];
        foreach ($jobs as $key => [$class, $col, $cut]) {
            for ($i = 0; $i < 500; $i++) {
                $n = $class::query()->where($col, '<', $cut)->limit(5000)->delete();
                $out[$key] += $n;
                if ($n < 5000) break;
            }
        }
        return $out;
    }
}
