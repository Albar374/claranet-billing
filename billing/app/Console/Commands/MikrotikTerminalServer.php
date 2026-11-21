<?php

namespace App\Console\Commands;

use App\Models\MikrotikDevice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use phpseclib3\Net\SSH2;
use Workerman\Connection\TcpConnection;
use Workerman\Timer;
use Workerman\Worker;

/**
 * WebSocket server untuk terminal SSH MikroTik interaktif.
 *
 *   php artisan mikrotik:ws-server --host=0.0.0.0 --port=8090 --workers=2
 *
 * Klien (xterm.js) konek ke ws://host:port/?device={id}&token={token}.
 * Token didapat dari endpoint Laravel POST /mikrotik/{device}/ssh-token
 * dan hanya sekali pakai (cache pull).
 */
class MikrotikTerminalServer extends Command
{
    protected $signature   = 'mikrotik:ws-server {--host=0.0.0.0} {--port=8090} {--workers=2}';
    protected $description = 'Jalankan WebSocket server SSH bridge untuk terminal MikroTik';

    public function handle(): int
    {
        $host    = (string) $this->option('host');
        $port    = (int)    $this->option('port');
        $workers = (int)    $this->option('workers');

        $worker             = new Worker("websocket://{$host}:{$port}");
        $worker->name       = 'mikrotik-term';
        $worker->count      = max(1, $workers);
        $worker->reusePort  = true;

        // Setelah fork, koneksi DB harus di-reset agar tiap worker punya soket sendiri.
        $worker->onWorkerStart = function () {
            try { DB::purge('mysql'); }   catch (\Throwable $e) {}
            try { DB::purge('mysql_b'); } catch (\Throwable $e) {}
        };

        $self = $this; // bawa ke closure agar bisa panggil helper publik

        $worker->onWebSocketConnect = function (TcpConnection $conn, $request) use ($self) {
            // Workerman v5 mengirim object Http\Request, bukan string. Pakai ->get().
            $token = ''; $device = 0;
            try {
                if (is_object($request) && method_exists($request, 'get')) {
                    $token  = (string) ($request->get('token')  ?? '');
                    $device = (int)    ($request->get('device') ?? 0);
                } elseif (is_string($request)) {
                    if (preg_match('#^GET\s+(\S+)\s+HTTP/#i', $request, $m)) {
                        $qp = parse_url($m[1], PHP_URL_QUERY);
                        if ($qp) {
                            parse_str($qp, $params);
                            $token  = (string) ($params['token']  ?? '');
                            $device = (int)    ($params['device'] ?? 0);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('[Mikrotik SSH] parse handshake error', ['err' => $e->getMessage()]);
            }

            $conn->mtToken  = $token;
            $conn->mtDevice = $device;

            Log::info('[Mikrotik SSH] WS handshake', [
                'device'    => $device,
                'token_len' => strlen($token),
                'remote'    => method_exists($conn, 'getRemoteIp') ? $conn->getRemoteIp() : '',
            ]);

            // Tunda SSH connect sampai handshake 101 sempat di-flush ke klien.
            // Tanpa defer, login SSH yang blocking bikin browser melihat WS langsung tertutup.
            Timer::add(0.05, function () use ($self, $conn) {
                $self->initSession($conn);
            }, [], false);
        };

        $worker->onMessage = function (TcpConnection $conn, $data) {
            if (empty($conn->ssh)) return;

            // Frame kontrol JSON (mis. resize) — saat ini di-skip.
            if (is_string($data) && isset($data[0]) && $data[0] === '{') {
                $msg = json_decode($data, true);
                if (is_array($msg) && ($msg['type'] ?? '') === 'resize') {
                    return;
                }
            }
            try {
                $conn->ssh->write($data);
            } catch (\Throwable $e) {
                $conn->send("\r\n\x1b[31m[SSH write error] " . $e->getMessage() . "\x1b[0m\r\n");
                $conn->close();
            }
        };

        $worker->onClose = function (TcpConnection $conn) {
            if (!empty($conn->pollTimer)) {
                Timer::del($conn->pollTimer);
                $conn->pollTimer = null;
            }
            if (!empty($conn->ssh)) {
                try { $conn->ssh->disconnect(); } catch (\Throwable $e) {}
                $conn->ssh = null;
            }
        };

        $this->info("Mikrotik WS terminal listening on ws://{$host}:{$port}/  (workers={$worker->count})");

        // Workerman membaca argv untuk mode (start/stop/restart). Saat dipanggil
        // via Artisan, argv-nya milik artisan — suntik 'start' agar runAll() jalan.
        global $argv;
        $argv = [$argv[0] ?? 'artisan', 'start'];

        Worker::runAll();
        return 0;
    }

    /**
     * Validasi token, lookup device, open SSH, mulai polling output.
     * Dipanggil setelah handshake WebSocket flush (lewat Timer one-shot).
     */
    public function initSession(TcpConnection $conn): void
    {
        $token  = (string) ($conn->mtToken  ?? '');
        $device = (int)    ($conn->mtDevice ?? 0);

        if ($token === '' || $device <= 0) {
            $this->sendErr($conn, 'Parameter token/device kosong.');
            $conn->close();
            return;
        }

        $payload = Cache::pull("mt-term:tok:{$token}");
        if (!is_array($payload) || (int)($payload['device_id'] ?? 0) !== $device) {
            Log::warning('[Mikrotik SSH] invalid token', ['device' => $device]);
            $this->sendErr($conn, 'Token tidak valid atau sudah kadaluarsa.');
            $conn->close();
            return;
        }

        $dbConn = (string) ($payload['db'] ?? config('database.default'));
        $userId = (int)    ($payload['user_id'] ?? 0);

        try {
            $dev = MikrotikDevice::on($dbConn)->find($device);
        } catch (\Throwable $e) {
            Log::error('[Mikrotik SSH] DB error', ['err' => $e->getMessage()]);
            $this->sendErr($conn, 'Gagal akses DB: ' . $e->getMessage());
            $conn->close();
            return;
        }

        if (!$dev) {
            $this->sendErr($conn, "Device #{$device} tidak ditemukan di DB '{$dbConn}'.");
            $conn->close();
            return;
        }

        $host = (string) $dev->host;
        $port = (int)    ($dev->ssh_port ?: 22);
        $user = (string) $dev->username;
        $pass = (string) $dev->password;

        Log::info('[Mikrotik SSH] connecting', [
            'user_id'   => $userId,
            'device_id' => $dev->id,
            'host'      => $host,
            'port'      => $port,
        ]);

        $this->sendInfo($conn, "→ Menyambung SSH ke {$dev->name} ({$host}:{$port}) ...");

        try {
            $ssh = new SSH2($host, $port, 10);
            $ssh->setTimeout(8);
            if (!@$ssh->login($user, $pass)) {
                $err = method_exists($ssh, 'getLastError') ? (string) $ssh->getLastError() : '';
                Log::warning('[Mikrotik SSH] login failed', ['host' => $host, 'err' => $err]);
                $this->sendErr($conn, 'Login SSH gagal. Cek username/password & layanan SSH MikroTik (default port 22).');
                $conn->close();
                return;
            }
            $ssh->enablePTY();
            // Kanal shell interaktif. RouterOS menerima exec('') sebagai shell-request.
            $ssh->exec('');
            $ssh->setTimeout(0.02); // poll non-blocking 20ms
        } catch (\Throwable $e) {
            Log::error('[Mikrotik SSH] connect error', ['host' => $host, 'err' => $e->getMessage()]);
            $this->sendErr($conn, 'Gagal konek SSH: ' . $e->getMessage());
            $conn->close();
            return;
        }

        $conn->ssh = $ssh;
        $this->sendInfo($conn, "✓ Terhubung.");

        // Polling output SSH → push ke WebSocket setiap 30ms.
        $conn->pollTimer = Timer::add(0.03, function () use ($conn) {
            if (empty($conn->ssh)) return;
            try {
                /** @var SSH2 $ssh */
                $ssh = $conn->ssh;
                $out = $ssh->read('', SSH2::READ_SIMPLE);
                if ($out !== false && $out !== '') {
                    $conn->send($out);
                }
                if (!$ssh->isConnected()) {
                    $conn->send("\r\n\x1b[33m[Sesi SSH ditutup oleh server]\x1b[0m\r\n");
                    $conn->close();
                }
            } catch (\Throwable $e) {
                $conn->send("\r\n\x1b[31m[SSH read error] " . $e->getMessage() . "\x1b[0m\r\n");
                $conn->close();
            }
        });
    }

    private function sendErr(TcpConnection $conn, string $msg): void
    {
        $conn->send("\x1b[31m✗ {$msg}\x1b[0m\r\n");
    }

    private function sendInfo(TcpConnection $conn, string $msg): void
    {
        $conn->send("\x1b[36m{$msg}\x1b[0m\r\n");
    }
}
