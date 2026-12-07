<?php

namespace App\Support\Features\Iot\Mqtt;

use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Drivers\MqttDriver;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotDriverRegistry;
use Illuminate\Support\Facades\Log;

/**
 * Pendengar MQTT untuk command `iot:mqtt-listen`: sambung ke broker setiap akun MQTT aktif (semua perusahaan),
 * subscribe topik driver, gabungkan pesan per perangkat lalu serap via Iot::ingest (paling cepat tiap
 * ingest_interval detik per perangkat; perubahan online/offline langsung). Perangkat yang belum terdaftar
 * diabaikan — daftarkan lewat "Sinkronkan perangkat".
 */
class MqttListener
{
    /** @var array<int, array> sesi per akun */
    public array $sessions = [];

    /** @var callable|null */
    protected $log;

    public array $stats = ['accounts' => 0, 'connected' => 0, 'messages' => 0, 'ingested' => 0, 'errors' => 0];

    public function __construct(?callable $log = null)
    {
        $this->log = $log;
    }

    /** Jalankan pendengar selama $seconds detik. */
    public function run(int $seconds, ?int $accountId = null): array
    {
        $deadline = microtime(true) + max(1, $seconds);

        foreach (Iot::connections() as $conn) {
            try {
                $accounts = Iot::onConnection($conn, function () use ($accountId) {
                    $q = IotAccount::query()->where('driver', 'mqtt')->where('is_active', true)->orderBy('id');
                    if ($accountId) $q->where('id', $accountId);
                    return $q->get();
                });
                foreach ($accounts as $a) $this->addAccount($conn, $a);
            } catch (\Throwable $e) {
                $this->stats['errors']++;
                $this->say("[{$conn}] gagal memuat akun MQTT: " . $e->getMessage());
            }
        }
        if (!$this->sessions) return $this->stats;

        foreach ($this->sessions as $i => $s) $this->open($i);

        while (microtime(true) < $deadline) {
            $active = 0;
            foreach ($this->sessions as $i => &$s) {
                if (!$s['client'] || !$s['client']->isConnected()) {
                    // sambung ulang paling cepat tiap 10 dtk
                    if ($s['client'] && microtime(true) - $s['last_attempt'] >= 10 && microtime(true) + 6 < $deadline) $this->open($i);
                    continue;
                }
                $active++;
                $wait = count($this->sessions) > 1 ? 0.1 : 0.5;
                $s['client']->loopOnce($wait, function (string $topic, string $payload) use ($i) {
                    $this->handle($this->sessions[$i], $topic, $payload);
                });
                $this->flush($this->sessions[$i], false);
            }
            unset($s);
            if ($active === 0) usleep(200_000);
        }

        foreach ($this->sessions as $i => &$s) {
            $this->flush($s, true);
            if ($s['client']) $s['client']->disconnect();
        }
        unset($s);
        return $this->stats;
    }

    /** Daftarkan sesi akun (tanpa menyambung). Dipakai juga oleh tes. */
    public function addAccount(string $conn, IotAccount $a, ?MqttDriver $driver = null): ?int
    {
        try {
            $driver ??= IotDriverRegistry::make($a);
        } catch (\Throwable) {
            return null;
        }
        if (!$driver instanceof MqttDriver) return null;

        $devices = [];
        foreach (IotDevice::on($conn)->where('account_id', $a->id)->where('is_active', true)->get() as $d) {
            $devices[(string) $d->external_id] = $d;
        }
        $this->stats['accounts']++;
        $this->sessions[] = [
            'conn' => $conn, 'account' => $a, 'driver' => $driver, 'client' => null, 'devices' => $devices,
            'pending' => [], 'last_flush' => [], 'interval' => $driver->ingestInterval(), 'last_attempt' => 0.0,
        ];
        return array_key_last($this->sessions);
    }

    protected function open(int $i): void
    {
        $s = &$this->sessions[$i];
        $s['last_attempt'] = microtime(true);
        $a = $s['account'];
        try {
            $client = $s['client'] ?: $s['driver']->client('listen');
            $s['client'] = $client;
            if (!$client->connect() || !$client->subscribe($s['driver']->subscriptions())) {
                $err = $client->lastError() ?: 'Gagal terhubung/subscribe ke broker.';
                $client->disconnect();
                $this->stats['errors']++;
                $this->say("[{$s['conn']}] akun #{$a->id} {$a->name}: {$err}");
                $this->markAccount($s, $err);
                return;
            }
            $this->stats['connected']++;
            $this->markAccount($s, null);
            $this->say("[{$s['conn']}] akun #{$a->id} {$a->name}: tersambung, " . count($s['devices']) . ' perangkat.');
        } catch (\Throwable $e) {
            $this->stats['errors']++;
            $this->markAccount($s, 'Gagal: ' . mb_substr($e->getMessage(), 0, 200));
        }
    }

    protected function markAccount(array $s, ?string $error): void
    {
        try {
            $a = $s['account'];
            $fill = ['last_error' => $error];
            if ($error === null) $fill['last_sync_at'] = now();
            if ((string) $a->last_error !== (string) $error || $error === null) $a->forceFill($fill)->save();
        } catch (\Throwable) {
            // kolom opsional
        }
    }

    /** Proses satu pesan MQTT untuk sesi. */
    public function handle(array &$s, string $topic, string $payload): void
    {
        $this->stats['messages']++;
        try {
            $parsed = $s['driver']->parseMessage($topic, $payload);
        } catch (\Throwable) {
            return;
        }
        foreach ($parsed as $ext => $r) {
            $ext = (string) $ext;
            $values = (array) ($r['values'] ?? []);
            $online = $r['online'] ?? null;
            $targets = isset($s['devices'][$ext]) ? [$ext] : [];
            if (!$values && $online !== null) {
                // LWT / status node berlaku juga untuk kanal "ext#N"
                foreach (array_keys($s['devices']) as $k) {
                    if (str_starts_with((string) $k, $ext . '#')) $targets[] = (string) $k;
                }
            }
            foreach ($targets as $t) {
                $p = $s['pending'][$t] ?? ['values' => [], 'online' => null];
                $p['values'] = array_merge($p['values'], $values);
                if ($online !== null) {
                    $p['online'] = $online;
                } elseif ($values && $p['online'] === false) {
                    $p['online'] = true; // data setelah LWT offline = online lagi
                }
                $s['pending'][$t] = $p;
            }
        }
    }

    /** Serap nilai tertunda (semua bila $force, selain itu sesuai interval / perubahan status). */
    public function flush(array &$s, bool $force): int
    {
        $n = 0;
        $now = microtime(true);
        foreach ($s['pending'] as $ext => $p) {
            $d = $s['devices'][$ext] ?? null;
            if (!$d) { unset($s['pending'][$ext]); continue; }
            $online = $p['online'] ?? true;
            $statusChange = (bool) $d->online !== $online;
            $due = $now - ($s['last_flush'][$ext] ?? 0) >= $s['interval'];
            if (!$force && !$statusChange && !$due) continue;
            try {
                Iot::onConnection($s['conn'], fn () => Iot::ingest($d, $online ? $p['values'] : [], $online));
                $n++;
                $this->stats['ingested']++;
            } catch (\Throwable $e) {
                $this->stats['errors']++;
                Log::warning('[IoT] MQTT ingest gagal: ' . $e->getMessage(), ['device_id' => $d->id]);
            }
            $s['last_flush'][$ext] = $now;
            unset($s['pending'][$ext]);
        }
        return $n;
    }

    protected function say(string $m): void
    {
        if ($this->log) ($this->log)($m);
    }
}
