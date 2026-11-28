<?php

namespace App\Support\Features\IntegrationHealth;

use App\Models\MikrotikDevice;
use App\Models\OltDevice;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Services\CompanyContext;
use App\Services\GenieacsService;
use App\Services\MikrotikService;
use App\Services\OltService;
use App\Services\RadiusService;
use App\Services\WhatsappService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * KESEHATAN INTEGRASI — pemeriksaan harian + sesuai permintaan atas integrasi eksternal:
 *   payment   : DOKU / Midtrans / Xendit yang diaktifkan → kelengkapan konfigurasi (tanpa transaksi)
 *   whatsapp  : gateway default aktif → status sesi (provider local) / kelengkapan token
 *   radius    : RadiusService::test() (PDO timeout 3 dtk dari config radius)
 *   mikrotik  : MikroTik admin aktif per perusahaan → MikrotikService::connect() (TCP 5 dtk + login)
 *   olt       : OLT admin aktif per perusahaan → OltService::connect() (HSGQ: uji TCP 3 dtk)
 *   genieacs  : GenieacsService::ping() bila host diisi
 *
 * Tiap pemeriksaan dibungkus try/catch → TIDAK PERNAH melempar; hasil (ok|fail|skip) disimpan di
 * integration_health_checks (mysql) sebagai riwayat. Notifikasi staf HANYA saat status berubah
 * ok→fail atau fail→ok (status "skip" diabaikan; pemeriksaan pertama yang gagal dianggap ok→fail).
 *
 * Saklar (Setting grup "integration_health"):
 *   health_enabled         '0'     master fitur (halaman, periksa manual, jadwal harian)
 *   health_daily_time      '06:00' jam pemeriksaan harian (Asia/Jakarta)
 *   health_retention_days  '30'    riwayat lebih lama dihapus
 *   health_max_devices     '30'    batas MikroTik/OLT yang diperiksa per perusahaan per putaran
 */
final class IntegrationHealth
{
    public const CONN = 'mysql';
    public const TABLE = 'integration_health_checks';
    public const STAFF_NOTIF_TYPE = 'integration_health';
    public const PERMISSION = 'integration-health.index';
    public const TCP_TIMEOUT = 3;

    public const DEFAULTS = [
        'health_enabled'        => '0',
        'health_daily_time'     => '06:00',
        'health_retention_days' => '30',
        'health_max_devices'    => '30',
    ];

    public const COMPONENTS = [
        'payment'  => ['label' => 'Payment Gateway', 'icon' => 'fa-credit-card'],
        'whatsapp' => ['label' => 'WhatsApp Gateway', 'icon' => 'fa-comment-dots'],
        'radius'   => ['label' => 'RADIUS', 'icon' => 'fa-plug'],
        'mikrotik' => ['label' => 'MikroTik', 'icon' => 'fa-server'],
        'olt'      => ['label' => 'OLT', 'icon' => 'fa-network-wired'],
        'genieacs' => ['label' => 'GenieACS', 'icon' => 'fa-satellite-dish'],
    ];

    public const STATUSES = [
        'ok'   => ['label' => 'Normal',   'class' => 'bg-green-100 text-green-700'],
        'fail' => ['label' => 'Gagal',    'class' => 'bg-red-100 text-red-700'],
        'skip' => ['label' => 'Tidak dipakai', 'class' => 'bg-gray-100 text-gray-600'],
    ];

    // ── Saklar ──────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) Setting::get('health_enabled', self::DEFAULTS['health_enabled']) === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function settings(): array
    {
        $get = function (string $k) {
            try { return Setting::get($k, self::DEFAULTS[$k]); } catch (\Throwable) { return self::DEFAULTS[$k]; }
        };
        $time = (string) $get('health_daily_time');
        return [
            'health_enabled'        => (string) $get('health_enabled') === '1',
            'health_daily_time'     => preg_match('/^\d{2}:\d{2}$/', $time) ? $time : self::DEFAULTS['health_daily_time'],
            'health_retention_days' => max(1, min(365, (int) $get('health_retention_days'))),
            'health_max_devices'    => max(1, min(200, (int) $get('health_max_devices'))),
        ];
    }

    public static function saveSettings(array $data): void
    {
        Setting::set('health_enabled', !empty($data['health_enabled']) ? '1' : '0', 'Kesehatan Integrasi: aktif', 'boolean', 'integration_health');
        if (!empty($data['health_daily_time']) && preg_match('/^\d{2}:\d{2}$/', (string) $data['health_daily_time'])) {
            Setting::set('health_daily_time', (string) $data['health_daily_time'], 'Kesehatan Integrasi: jam pemeriksaan harian', 'text', 'integration_health');
        }
        foreach (['health_retention_days' => [1, 365, 'riwayat disimpan (hari)'], 'health_max_devices' => [1, 200, 'maks. perangkat per perusahaan']] as $k => [$min, $max, $label]) {
            if (array_key_exists($k, $data)) {
                Setting::set($k, (string) max($min, min($max, (int) $data[$k])), 'Kesehatan Integrasi: ' . $label, 'number', 'integration_health');
            }
        }
    }

    public static function ready(): bool
    {
        try {
            return Schema::connection(self::CONN)->hasTable(self::TABLE);
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Menjalankan pemeriksaan ─────────────────────────────────────────────

    /**
     * Jalankan semua pemeriksaan, simpan riwayat, kirim notifikasi perubahan status.
     * @return array{results:array, changed:array, notified:int}
     */
    public static function run(string $trigger = 'schedule', ?callable $log = null): array
    {
        $results = self::checkAll($log);
        $changed = self::record($results, $trigger);
        $notified = $changed ? self::notify($changed) : 0;
        self::prune();
        return ['results' => $results, 'changed' => $changed, 'notified' => $notified];
    }

    /** Semua pemeriksaan tanpa menyimpan. Tiap elemen: key, component, label, company, status, message, latency_ms. */
    public static function checkAll(?callable $log = null): array
    {
        $out = [];
        $push = function (array $r) use (&$out, $log) {
            $out[] = $r;
            if ($log) $log(sprintf('[%s] %s: %s', strtoupper($r['status']), $r['label'], $r['message']));
        };

        foreach (self::paymentChecks() as $r) $push($r);
        $push(self::whatsappCheck());
        $push(self::radiusCheck());
        foreach (self::connections() as $conn) {
            foreach (self::mikrotikChecks($conn) as $r) $push($r);
            foreach (self::oltChecks($conn) as $r) $push($r);
        }
        $push(self::genieacsCheck());
        return $out;
    }

    /** Bungkus satu pemeriksaan: ukur waktu, tangkap semua error. $fn → [status, message]. */
    public static function attempt(string $key, string $component, string $label, ?string $company, callable $fn): array
    {
        $t = microtime(true);
        try {
            [$status, $message] = $fn();
        } catch (\Throwable $e) {
            $status = 'fail';
            $message = 'Error: ' . $e->getMessage();
        }
        if (!isset(self::STATUSES[$status])) $status = 'fail';
        return [
            'key'        => mb_substr($key, 0, 100),
            'component'  => $component,
            'label'      => mb_substr($label, 0, 190),
            'company'    => $company,
            'status'     => $status,
            'message'    => mb_substr(trim((string) $message), 0, 500),
            'latency_ms' => (int) round((microtime(true) - $t) * 1000),
        ];
    }

    public static function connections(): array
    {
        try {
            $conns = app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            $conns = [CompanyContext::CONNECTION_A];
        }
        return array_values(array_filter($conns, fn ($c) => is_array(config("database.connections.{$c}"))));
    }

    private static function companyCode(string $conn): string
    {
        return $conn === CompanyContext::CONNECTION_B ? 'b' : 'a';
    }

    private static function companySuffix(string $conn): string
    {
        if (CompanyContext::singleCompany()) return '';
        $id = $conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        try {
            return ' · ' . (CompanyContext::nameFor($id) ?? strtoupper(self::companyCode($conn)));
        } catch (\Throwable) {
            return ' · ' . strtoupper(self::companyCode($conn));
        }
    }

    private static function on(string $key): bool
    {
        return in_array(strtolower(trim((string) setting($key, '0'))), ['1', 'true', 'on', 'yes'], true);
    }

    private static function filled(string $key): bool
    {
        return trim((string) setting($key, '')) !== '';
    }

    // ── Payment gateway ─────────────────────────────────────────────────────

    public static function paymentChecks(): array
    {
        $out = [];
        if (self::on('doku_enabled')) {
            $companies = CompanyContext::singleCompany() ? ['a'] : ['a', 'b'];
            foreach ($companies as $co) {
                $sfx = $co === 'b' ? '_b' : '';
                $conn = $co === 'b' ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
                if ($co === 'b' && !is_array(config("database.connections.{$conn}"))) continue;
                $out[] = self::attempt("payment:doku:{$co}", 'payment', 'DOKU' . self::companySuffix($conn), $co, function () use ($sfx) {
                    $get = fn (string $k) => self::filled($k . $sfx) ? trim((string) setting($k . $sfx)) : trim((string) setting($k, ''));
                    $missing = [];
                    if ($get('doku_client_id') === '') $missing[] = 'Client ID';
                    if ($get('doku_secret_key') === '') $missing[] = 'Secret Key';
                    $mode = (string) (setting('doku_mode' . $sfx, '') ?: setting('doku_mode', 'sandbox'));
                    return $missing
                        ? ['fail', 'Konfigurasi belum lengkap: ' . implode(', ', $missing) . ' kosong.']
                        : ['ok', "Konfigurasi lengkap (mode {$mode})."];
                });
            }
        }
        if (self::on('midtrans_enabled')) {
            $out[] = self::attempt('payment:midtrans', 'payment', 'Midtrans', null, function () {
                $missing = array_keys(array_filter(['Server Key' => 'midtrans_server_key', 'Client Key' => 'midtrans_client_key'], fn ($k) => !self::filled($k)));
                return $missing ? ['fail', 'Konfigurasi belum lengkap: ' . implode(', ', $missing) . ' kosong.']
                    : ['ok', 'Konfigurasi lengkap (mode ' . (setting('midtrans_mode', 'sandbox') ?: 'sandbox') . ').'];
            });
        }
        if (self::on('xendit_enabled')) {
            $out[] = self::attempt('payment:xendit', 'payment', 'Xendit', null, function () {
                return self::filled('xendit_secret_key') ? ['ok', 'Konfigurasi lengkap.'] : ['fail', 'Secret Key Xendit kosong.'];
            });
        }
        if (!$out) {
            $out[] = self::attempt('payment', 'payment', 'Payment Gateway', null, fn () => ['skip', 'Tidak ada payment gateway yang diaktifkan.']);
        }
        return $out;
    }

    // ── WhatsApp ────────────────────────────────────────────────────────────

    public static function whatsappCheck(): array
    {
        return self::attempt('whatsapp', 'whatsapp', 'WhatsApp Gateway', null, function () {
            if (!self::on('whatsapp_enabled')) return ['skip', 'Notifikasi WhatsApp dimatikan di pengaturan.'];
            $gw = WhatsappGateway::getDefault();
            if (!$gw) return ['fail', 'Tidak ada gateway WhatsApp default yang aktif.'];
            $name = "{$gw->name} ({$gw->provider})";
            if ($gw->provider === 'local') {
                $st = app(WhatsappService::class)->getLocalGatewayStatus();
                if (!empty($st['connected'])) return ['ok', "{$name}: sesi terhubung" . (!empty($st['phone']) ? " ({$st['phone']})" : '') . '.'];
                $label = match ($st['status'] ?? '') {
                    'qr'           => 'sesi belum login (perlu scan QR)',
                    'disconnected' => 'tidak ada sesi terhubung',
                    default        => 'layanan gateway tidak menjawab',
                };
                return ['fail', "{$name}: {$label}."];
            }
            if (trim((string) $gw->api_key) === '') return ['fail', "{$name}: API key/token kosong."];
            if (!in_array($gw->provider, ['qiscus'], true) && trim((string) $gw->api_url) === '') return ['fail', "{$name}: URL API kosong."];
            return ['ok', "{$name}: konfigurasi lengkap (tanpa uji kirim)."];
        });
    }

    // ── RADIUS ──────────────────────────────────────────────────────────────

    public static function radiusCheck(): array
    {
        return self::attempt('radius', 'radius', 'RADIUS', null, function () {
            $r = app(RadiusService::class);
            if (!$r->enabled()) return ['skip', 'Integrasi RADIUS tidak diaktifkan.'];
            $t = $r->test();
            return !empty($t['ok'])
                ? ['ok', ($t['message'] ?? 'Koneksi berhasil.') . (isset($t['latency_ms']) ? " ({$t['latency_ms']} ms)" : '')]
                : ['fail', (string) ($t['message'] ?? 'Koneksi gagal.')];
        });
    }

    // ── MikroTik ────────────────────────────────────────────────────────────

    public static function mikrotikChecks(string $conn): array
    {
        $co = self::companyCode($conn);
        try {
            $devices = MikrotikDevice::on($conn)->where('is_active', true)->whereNull('reseller_id')
                ->orderBy('name')->limit(self::settings()['health_max_devices'])->get();
        } catch (\Throwable $e) {
            return [self::attempt("mikrotik:{$co}", 'mikrotik', 'MikroTik' . self::companySuffix($conn), $co,
                fn () => ['fail', 'Daftar MikroTik tidak bisa dibaca: ' . $e->getMessage()])];
        }
        if ($devices->isEmpty()) return [];
        return $devices->map(fn (MikrotikDevice $d) => self::attempt(
            "mikrotik:{$co}:{$d->id}", 'mikrotik', "MikroTik {$d->name}" . self::companySuffix($conn), $co,
            function () use ($d) {
                $svc = app(MikrotikService::class);
                $ok = $svc->connect($d);
                try { $svc->disconnect(); } catch (\Throwable) {}
                return $ok ? ['ok', "Terhubung ke {$d->host}:" . ($d->port ?: 8728) . '.']
                    : ['fail', ($svc->getLastError() ?: 'Koneksi gagal') . '.'];
            }
        ))->all();
    }

    // ── OLT ─────────────────────────────────────────────────────────────────

    public static function oltChecks(string $conn): array
    {
        $co = self::companyCode($conn);
        try {
            $devices = OltDevice::on($conn)->where('is_active', true)->whereNull('reseller_id')
                ->orderBy('name')->limit(self::settings()['health_max_devices'])->get();
        } catch (\Throwable $e) {
            return [self::attempt("olt:{$co}", 'olt', 'OLT' . self::companySuffix($conn), $co,
                fn () => ['fail', 'Daftar OLT tidak bisa dibaca: ' . $e->getMessage()])];
        }
        if ($devices->isEmpty()) return [];
        return $devices->map(fn (OltDevice $d) => self::attempt(
            "olt:{$co}:{$d->id}", 'olt', "OLT {$d->name}" . self::companySuffix($conn), $co,
            function () use ($d) {
                // HSGQ: OltService::connect() tidak membuka koneksi sungguhan → uji TCP saja.
                if (strcasecmp((string) $d->brand, 'HSGQ') === 0) {
                    $port = (int) ($d->port ?: 23);
                    return self::tcpProbe((string) $d->host, $port)
                        ? ['ok', "Port {$d->host}:{$port} terjangkau."]
                        : ['fail', "Tidak bisa menjangkau {$d->host}:{$port}."];
                }
                $svc = app(OltService::class);
                $ok = $svc->connect($d);
                try { $svc->disconnect(); } catch (\Throwable) {}
                return $ok ? ['ok', 'Terhubung (' . ($d->connection_type ?: 'telnet') . ').']
                    : ['fail', ($svc->getLastError() ?: 'Koneksi gagal') . '.'];
            }
        ))->all();
    }

    public static function tcpProbe(string $host, int $port): bool
    {
        if ($host === '' || $port <= 0) return false;
        $sock = @fsockopen($host, $port, $errno, $errstr, self::TCP_TIMEOUT);
        if (!$sock) return false;
        @fclose($sock);
        return true;
    }

    // ── GenieACS ────────────────────────────────────────────────────────────

    public static function genieacsCheck(): array
    {
        return self::attempt('genieacs', 'genieacs', 'GenieACS', null, function () {
            if (!self::filled('genieacs_host')) return ['skip', 'GenieACS belum dikonfigurasi.'];
            return app(GenieacsService::class)->ping()
                ? ['ok', 'API GenieACS menjawab.']
                : ['fail', 'Tidak dapat terhubung ke API GenieACS (' . setting('genieacs_host') . ':' . setting('genieacs_port', '7557') . ').'];
        });
    }

    // ── Riwayat & perubahan status ──────────────────────────────────────────

    /**
     * Simpan hasil ke riwayat. Kembalikan perubahan status ok↔fail dibanding hasil sebelumnya (non-skip).
     * @return array<int, array{key:string,label:string,from:string,to:string,message:string}>
     */
    public static function record(array $results, string $trigger = 'schedule'): array
    {
        if (!self::ready()) return [];
        $db = DB::connection(self::CONN);
        $keys = array_column($results, 'key');
        $prev = [];
        try {
            $ids = $db->table(self::TABLE)->whereIn('check_key', $keys)->whereIn('status', ['ok', 'fail'])
                ->groupBy('check_key')->selectRaw('MAX(id) AS id')->pluck('id')->all();
            if ($ids) $prev = $db->table(self::TABLE)->whereIn('id', $ids)->pluck('status', 'check_key')->all();
        } catch (\Throwable $e) {
            Log::info('[IntegrationHealth] baca status sebelumnya gagal: ' . $e->getMessage());
        }

        $now = now();
        $changed = [];
        foreach ($results as $r) {
            $changedHere = false;
            if (in_array($r['status'], ['ok', 'fail'], true)) {
                $from = $prev[$r['key']] ?? 'ok';
                if ($from !== $r['status']) {
                    $changed[] = ['key' => $r['key'], 'label' => $r['label'], 'from' => $from, 'to' => $r['status'], 'message' => $r['message']];
                    $changedHere = true;
                }
            }
            try {
                $db->table(self::TABLE)->insert([
                    'check_key'  => $r['key'],
                    'component'  => $r['component'],
                    'label'      => $r['label'],
                    'company'    => $r['company'],
                    'status'     => $r['status'],
                    'message'    => $r['message'],
                    'latency_ms' => $r['latency_ms'],
                    'source'     => mb_substr($trigger, 0, 20),
                    'changed'    => $changedHere,
                    'checked_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (\Throwable $e) {
                Log::info('[IntegrationHealth] simpan riwayat gagal: ' . $e->getMessage());
            }
        }
        return $changed;
    }

    /** Satu notifikasi ringkas per jenis perubahan (gagal / pulih) ke staf berizin. */
    public static function notify(array $changed): int
    {
        $sent = 0;
        $url = Route::has('integration-health.index') ? route('integration-health.index') : null;
        $fail = array_values(array_filter($changed, fn ($c) => $c['to'] === 'fail'));
        $okay = array_values(array_filter($changed, fn ($c) => $c['to'] === 'ok'));
        $messages = [];
        if ($fail) {
            $messages[] = [
                'title' => 'Integrasi bermasalah: ' . implode(', ', array_slice(array_column($fail, 'label'), 0, 3)) . (count($fail) > 3 ? ' +' . (count($fail) - 3) : ''),
                'body'  => implode("\n", array_map(fn ($c) => "- {$c['label']}: {$c['message']}", array_slice($fail, 0, 10))),
            ];
        }
        if ($okay) {
            $messages[] = [
                'title' => 'Integrasi pulih: ' . implode(', ', array_slice(array_column($okay, 'label'), 0, 3)) . (count($okay) > 3 ? ' +' . (count($okay) - 3) : ''),
                'body'  => implode("\n", array_map(fn ($c) => "- {$c['label']}: {$c['message']}", array_slice($okay, 0, 10))),
            ];
        }
        $users = self::staffIds();
        foreach ($messages as $m) {
            foreach ($users as $uid) {
                try {
                    $n = new StaffNotification();
                    $n->setConnection(self::CONN);
                    $n->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => mb_substr($m['title'], 0, 190),
                        'body' => mb_substr($m['body'], 0, 500), 'url' => $url])->save();
                    $sent++;
                } catch (\Throwable $e) {
                    Log::info('[IntegrationHealth] notifikasi staf gagal: ' . $e->getMessage());
                }
            }
        }
        return $sent;
    }

    /** User aktif ber-izin Kesehatan Integrasi + Administrator (RBAC di mysql). */
    public static function staffIds(): array
    {
        $ids = [];
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            try {
                $ids = array_merge($ids, User::permission(self::PERMISSION)->where('is_active', true)->pluck('id')->all());
            } catch (\Throwable) {}
            try {
                $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all());
            } catch (\Throwable) {}
        } finally {
            DB::setDefaultConnection($original);
        }
        return array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 300);
    }

    public static function prune(): int
    {
        if (!self::ready()) return 0;
        try {
            return DB::connection(self::CONN)->table(self::TABLE)
                ->where('checked_at', '<', now()->subDays(self::settings()['health_retention_days']))->delete();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Hasil terakhir per check_key (yang diperiksa dalam masa simpan), urut komponen lalu label. */
    public static function latest(): array
    {
        if (!self::ready()) return [];
        try {
            $db = DB::connection(self::CONN);
            $ids = $db->table(self::TABLE)->groupBy('check_key')->selectRaw('MAX(id) AS id')->pluck('id')->all();
            if (!$ids) return [];
            $rows = $db->table(self::TABLE)->whereIn('id', $ids)->get()->all();
        } catch (\Throwable) {
            return [];
        }
        $order = array_flip(array_keys(self::COMPONENTS));
        usort($rows, fn ($a, $b) => [($order[$a->component] ?? 99), $a->label] <=> [($order[$b->component] ?? 99), $b->label]);
        return $rows;
    }

    /** Riwayat satu check_key (terbaru dulu). */
    public static function history(string $key, int $limit = 60): array
    {
        if (!self::ready()) return [];
        try {
            return DB::connection(self::CONN)->table(self::TABLE)->where('check_key', $key)
                ->orderByDesc('id')->limit($limit)->get()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Perubahan status terbaru (semua key). */
    public static function recentChanges(int $limit = 20): array
    {
        if (!self::ready()) return [];
        try {
            return DB::connection(self::CONN)->table(self::TABLE)->where('changed', true)
                ->orderByDesc('id')->limit($limit)->get()->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
