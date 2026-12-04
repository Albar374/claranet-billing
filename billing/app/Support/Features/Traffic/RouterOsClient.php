<?php

namespace App\Support\Features\Traffic;

use App\Models\MikrotikDevice;

/**
 * Klien RouterOS API ringan KHUSUS pemantauan trafik — hanya membaca (/interface/print), tidak pernah menulis.
 * Memakai RouterosAPI bawaan (app/Services/RouterosAPI.php) dengan batas waktu per operasi socket yang
 * diperkecil (default RouterosAPI 5 dtk/operasi) + tenggat total per router, supaya router yang lambat /
 * tak terjangkau tidak menahan collector. Di tes, kelas ini diganti subclass palsu via $this->instance().
 */
class RouterOsClient
{
    public ?string $lastError = null;

    /** @var \RouterosAPI|null */
    protected $api = null;

    protected float $deadline = 0.0;

    /**
     * Sambung + login. $timeoutSeconds = tenggat total untuk router ini (koneksi + semua pembacaan).
     */
    public function connect(MikrotikDevice $device, int $timeoutSeconds = 5): bool
    {
        $this->lastError = null;
        $this->disconnect();
        $timeoutSeconds = max(1, min(30, $timeoutSeconds));
        $this->deadline = microtime(true) + $timeoutSeconds;

        if (empty($device->host) || empty($device->username)) {
            $this->lastError = 'host/username kosong di konfigurasi router MikroTik';
            return false;
        }

        require_once app_path('Services/RouterosAPI.php');
        $port = (int) ($device->port ?: 8728);
        // Batas per operasi socket (fsockopen & tiap fread) — setengah tenggat, min 1 dtk.
        $perOp = max(1, (int) floor($timeoutSeconds / 2));

        try {
            $api = new \RouterosAPI();
            $api->debug = false;
            // $timeout di RouterosAPI bersifat private → set lewat closure ber-scope kelas tsb.
            \Closure::bind(function () use ($perOp) { $this->timeout = $perOp; }, $api, \RouterosAPI::class)();

            if (!$api->connect((string) $device->host, (string) $device->username, (string) $device->password, $port)) {
                $this->lastError = microtime(true) >= $this->deadline
                    ? "tidak merespon dalam {$timeoutSeconds} dtk ({$device->host}:{$port})"
                    : "gagal login / koneksi ditolak ({$device->host}:{$port})";
                return false;
            }
            $this->api = $api;
            return true;
        } catch (\Throwable $e) {
            $this->lastError = 'exception: ' . mb_substr($e->getMessage(), 0, 180);
            return false;
        }
    }

    public function disconnect(): void
    {
        if ($this->api) {
            try { $this->api->disconnect(); } catch (\Throwable) {}
        }
        $this->api = null;
    }

    protected function timeLeft(): bool
    {
        return microtime(true) < $this->deadline;
    }

    /**
     * Daftar interface non-dinamis (tanpa <pppoe-xxx> dll.) untuk halaman pendaftaran.
     * @return array<int, array{name:string,type:string,running:bool,disabled:bool,comment:string,rx_bytes:int,tx_bytes:int}>
     */
    public function interfaces(): array
    {
        if (!$this->api || !$this->timeLeft()) return [];
        try {
            $rows = $this->api->comm('/interface/print', [
                '.proplist' => 'name,type,running,disabled,comment,rx-byte,tx-byte',
                '?dynamic=false',
            ]);
        } catch (\Throwable $e) {
            $this->lastError = mb_substr($e->getMessage(), 0, 200);
            return [];
        }
        $out = [];
        foreach (array_slice($rows, 0, 500) as $r) {
            if (!isset($r['name']) || $r['name'] === '') continue;
            $out[] = [
                'name'     => (string) $r['name'],
                'type'     => (string) ($r['type'] ?? ''),
                'running'  => ($r['running'] ?? '') === 'true',
                'disabled' => ($r['disabled'] ?? '') === 'true',
                'comment'  => (string) ($r['comment'] ?? ''),
                'rx_bytes' => (int) ($r['rx-byte'] ?? 0),
                'tx_bytes' => (int) ($r['tx-byte'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Counter byte kumulatif per nama interface. Interface yang tidak ditemukan / tenggat habis tidak ikut.
     * @param  string[] $names
     * @return array<string, array{rx:int, tx:int}>
     */
    public function counters(array $names): array
    {
        $out = [];
        if (!$this->api) return $out;
        foreach (array_values(array_unique($names)) as $name) {
            if (!$this->timeLeft()) {
                $this->lastError = 'tenggat waktu router habis';
                break;
            }
            try {
                $rows = $this->api->comm('/interface/print', ['.proplist' => 'name,rx-byte,tx-byte', '?name=' . $name]);
            } catch (\Throwable $e) {
                $this->lastError = mb_substr($e->getMessage(), 0, 200);
                break;
            }
            foreach ($rows as $r) {
                if (($r['name'] ?? null) === $name && isset($r['rx-byte'], $r['tx-byte'])
                    && is_numeric($r['rx-byte']) && is_numeric($r['tx-byte'])) {
                    $out[$name] = ['rx' => (int) $r['rx-byte'], 'tx' => (int) $r['tx-byte']];
                }
            }
        }
        return $out;
    }
}
