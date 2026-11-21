<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Services\MikrotikService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncMikrotikAllJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;
    public int $tries   = 1;

    /** Cache key untuk progress sync — di-poll oleh UI admin. */
    public const PROGRESS_KEY = 'mikrotik_sync_progress';

    public function __construct(
        public readonly ?int $mikrotikDeviceId = null,
        public readonly ?int $resellerId       = null,
        public readonly bool $resellerIsNull   = false, // true = pelanggan ISP saja (reseller_id IS NULL)
    ) {}

    /** Reasons per customer untuk summary di akhir sync. */
    private array $report = ['synced' => [], 'skipped' => [], 'failed' => []];

    public function handle(): void
    {
        $synced = 0; $skipped = 0; $failed = 0; $totalAll = 0;

        // Aplikasi multi-company (Opsi 2): loop ke kedua DB
        $connections = [
            \App\Services\CompanyContext::CONNECTION_A,
            \App\Services\CompanyContext::CONNECTION_B,
        ];

        // Set progress awal
        $this->setProgress([
            'status'      => 'running',
            'total'       => 0,
            'synced'      => 0,
            'skipped'     => 0,
            'failed'      => 0,
            'started_at'  => now()->toDateTimeString(),
            'finished_at' => null,
            'scope'       => $this->scopeLabel(),
        ]);

        foreach ($connections as $conn) {
            // Pin default connection — agar relasi (package, mikrotikDevice) juga di DB yg sama
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            try {
                // Load pelanggan — sync untuk PPPoE & static IP (asal punya package + mikrotik device).
                $customers = Customer::on($conn)
                    ->with(['package', 'mikrotikDevice'])
                    ->whereNotNull('package_id')
                    ->whereNotNull('mikrotik_device_id')
                    ->where(function ($q) {
                        $q->whereNotNull('pppoe_username')->orWhereNotNull('ip_address');
                    })
                    ->when($this->mikrotikDeviceId, fn($q) => $q->where('mikrotik_device_id', $this->mikrotikDeviceId))
                    ->when($this->resellerId, fn($q) => $q->where('reseller_id', $this->resellerId))
                    ->when($this->resellerIsNull, fn($q) => $q->whereNull('reseller_id'))
                    ->get();
            } catch (\Throwable $e) {
                Log::warning("SyncMikrotikAllJob: gagal load customer dari {$conn}: " . $e->getMessage());
                continue;
            }

            $total = $customers->count();
            $totalAll += $total;
            Log::info("SyncMikrotikAllJob [{$conn}]: load {$total} pelanggan untuk sync.");

            // Update total cumulative
            $this->setProgress(['total' => $totalAll], merge: true);

            if ($total === 0) continue;

            // Kelompokkan per device
            $byDevice = $customers->groupBy(fn($c) => $c->mikrotik_device_id ?? 'none');

            $activeDevices = MikrotikDevice::on($conn)->where('is_active', true)->get()->keyBy('id');
            $service       = new MikrotikService();

            foreach ($byDevice as $deviceId => $group) {
                if ($deviceId === 'none') {
                    foreach ($group as $c) {
                        Log::debug("SyncMikrotikAllJob [{$conn}]: skip {$c->name} — tidak ada mikrotik_device_id.");
                        $skipped++;
                    }
                    continue;
                }

                $device = $activeDevices[$deviceId] ?? null;
                if (!$device) {
                    foreach ($group as $c) {
                        Log::warning("SyncMikrotikAllJob [{$conn}]: device_id={$deviceId} tidak aktif/tidak ada, skip {$c->name}.");
                        $skipped++;
                    }
                    continue;
                }

                // Coba connect ke device ini
                try {
                    if (!$service->connect($device)) {
                        Log::warning("SyncMikrotikAllJob [{$conn}]: gagal connect ke {$device->name} ({$device->host}), skip {$group->count()} pelanggan. Err: " . $service->getLastError());
                        $skipped += $group->count();
                        continue;
                    }
                } catch (\Throwable $e) {
                    Log::error("SyncMikrotikAllJob [{$conn}]: exception connect {$device->name} — " . $e->getMessage());
                    $skipped += $group->count();
                    continue;
                }

                Log::info("SyncMikrotikAllJob [{$conn}]: terhubung ke {$device->name}, sync {$group->count()} pelanggan.");

                foreach ($group as $customer) {
                    try {
                        $this->syncOne($service, $customer, $device->name);
                        $synced++;
                    } catch (\Throwable $e) {
                        Log::error("SyncMikrotikAllJob [{$conn}]: gagal sync {$customer->name} ({$customer->pppoe_username}) — " . $e->getMessage());
                        $failed++;
                    }
                    if (($synced + $failed) % 10 === 0) {
                        $this->setProgress([
                            'status'  => 'running',
                            'total'   => $totalAll,
                            'synced'  => $synced,
                            'skipped' => $skipped,
                            'failed'  => $failed,
                        ], merge: true);
                    }
                }

                $service->disconnect();
            }
        } // end foreach connection

        // Reset default DB ke A
        \DB::setDefaultConnection(\App\Services\CompanyContext::CONNECTION_A);
        config(['database.default' => \App\Services\CompanyContext::CONNECTION_A]);

        Log::info("SyncMikrotikAllJob: selesai. Total={$totalAll}, Synced={$synced}, Skipped={$skipped}, Failed={$failed}.");

        // Detail per kategori — sampai 20 baris pertama untuk hindari log overflow
        if ($this->report['skipped']) {
            Log::warning("SyncMikrotikAllJob: DAFTAR DI-SKIP (" . count($this->report['skipped']) . "):\n  - " . implode("\n  - ", array_slice($this->report['skipped'], 0, 20)));
        }
        if ($this->report['failed']) {
            Log::error("SyncMikrotikAllJob: DAFTAR GAGAL (" . count($this->report['failed']) . "):\n  - " . implode("\n  - ", array_slice($this->report['failed'], 0, 20)));
        }

        $this->setProgress([
            'status'      => 'completed',
            'total'       => $totalAll,
            'synced'      => $synced,
            'skipped'     => $skipped,
            'failed'      => $failed,
            'finished_at' => now()->toDateTimeString(),
            'report'      => [
                'synced'  => array_slice($this->report['synced'], 0, 50),
                'skipped' => array_slice($this->report['skipped'], 0, 50),
                'failed'  => array_slice($this->report['failed'], 0, 50),
            ],
        ], merge: true);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('SyncMikrotikAllJob gagal: ' . $e->getMessage());
        $this->setProgress([
            'status'      => 'failed',
            'finished_at' => now()->toDateTimeString(),
            'error'       => $e->getMessage(),
        ], merge: true);
    }

    private function setProgress(array $data, bool $merge = false): void
    {
        $current = $merge ? (array) Cache::get(self::PROGRESS_KEY, []) : [];
        Cache::put(self::PROGRESS_KEY, array_merge($current, $data), 86400);
    }

    private function scopeLabel(): string
    {
        $parts = [];
        if ($this->mikrotikDeviceId) $parts[] = 'device #' . $this->mikrotikDeviceId;
        if ($this->resellerId)       $parts[] = 'reseller #' . $this->resellerId;
        if ($this->resellerIsNull)   $parts[] = 'pelanggan ISP';
        return $parts ? implode(', ', $parts) : 'semua pelanggan & device aktif';
    }

    private function syncOne(MikrotikService $service, Customer $customer, string $deviceName): void
    {
        $username = $customer->pppoe_username;
        $password = $customer->pppoe_password ?? '';
        $pkg      = $customer->package;

        // Tentukan status akhir yang diharapkan di MikroTik
        $isInactive = $customer->status === 'inactive';
        $isIsolir   = $customer->service_status === 'isolir'
            || $customer->status === 'suspended'
            || $customer->status === 'temporarily_off';

        // Sync PPPoE secret hanya kalau pelanggan punya pppoe_username
        if ($username) {
            if ($isInactive) {
                $service->disableUser($username);
                Log::debug("SyncMikrotikAllJob: [{$deviceName}] {$username} → disabled.");
            } else {
                // Tentukan profile yang tepat dari data billing
                $profile = $isIsolir
                    ? 'ISOLIR'
                    : ($pkg?->mikrotik_profile ?: null);

                if (!$profile) {
                    $reason = "paket '{$pkg?->name}' (id={$pkg?->id}) tidak punya mikrotik_profile di billing";
                    Log::warning("SyncMikrotikAllJob: [{$deviceName}] skip secret {$username} — {$reason}");
                    $this->report['skipped'][] = "{$customer->customer_id} {$customer->name} ({$username}): {$reason}";
                } else {
                    // Pastikan profile ADA di MikroTik. Kalau belum, auto-create dari data PppoeProfile
                    // milik scope yang sama (ISP=null / reseller) supaya tidak salah ambil profile
                    // bernama sama dari scope lain.
                    $profileReady = $this->ensureProfileExists($service, $profile, $deviceName, $customer->reseller_id);

                    if (!$profileReady) {
                        $reason = "profile '{$profile}' tidak siap di MikroTik dan tidak ada di PppoeProfile billing";
                        Log::warning("SyncMikrotikAllJob: [{$deviceName}] skip secret {$username} — {$reason}");
                        $this->report['skipped'][] = "{$customer->customer_id} {$customer->name} ({$username}): {$reason}";
                    } else {
                        // PAKSA profile ke value dari billing. Comment standar "ID - Nama - Zona".
                        $comment = $customer->pppoeComment();
                        $ok = $service->addPPPoEUser($username, $password, $profile, 'pppoe', $comment, $customer->reseller_id);

                        if ($ok) {
                            Log::info("SyncMikrotikAllJob: [{$deviceName}] {$username} (paket={$pkg?->name}) → FORCED profile={$profile}");
                            $this->report['synced'][] = "{$customer->customer_id} {$customer->name} ({$username}) → {$profile}";
                        } else {
                            $err = $service->getLastError() ?: 'unknown';
                            Log::error("SyncMikrotikAllJob: [{$deviceName}] gagal set secret {$username} ke profile={$profile}: {$err}");
                            $this->report['failed'][] = "{$customer->customer_id} {$customer->name} ({$username}): {$err}";
                        }
                    }
                }
            }
        }

        // Sync simple queue jika punya IP statis dan paket
        if ($customer->ip_address && $pkg && !$isIsolir) {
            $queueName = $customer->customer_id ?: ('static-' . $customer->id);
            $qd        = MikrotikService::buildQueueDataForPackage($pkg);
            $service->upsertSimpleQueue($queueName, $customer->ip_address, $qd['max_limit'], $customer->name, $qd['opts']);
            // Pastikan IP juga masuk firewall address-list 'localnet' (pelanggan aktif),
            // termasuk pelanggan free yg tak punya invoice. Tanpa ini IP static tidak
            // dapat akses internet walau Simple Queue sudah dibuat.
            $service->applyStaticAddressList($customer->ip_address, true, $customer->name);
            Log::debug("SyncMikrotikAllJob: [{$deviceName}] simple queue {$queueName} → max={$qd['max_limit']} + localnet {$customer->ip_address}");
        }
    }

    /**
     * Pastikan profile PPP dengan nama $profileName ada di MikroTik device.
     * Kalau belum, ambil data dari PppoeProfile (DB) dan create. Cache per request agar tidak query berulang.
     */
    private array $ensuredProfiles = [];

    private function ensureProfileExists(MikrotikService $service, string $profileName, string $deviceName, ?int $resellerScope = null): bool
    {
        $key = $deviceName . '|' . ($resellerScope ?? 'isp') . '|' . $profileName;
        if (isset($this->ensuredProfiles[$key])) {
            return $this->ensuredProfiles[$key];
        }

        $existing = array_column($service->getProfiles(), 'name');
        if (in_array($profileName, $existing, true)) {
            return $this->ensuredProfiles[$key] = true;
        }

        $dbProfile = \App\Models\PppoeProfile::resolveByName($profileName, $resellerScope);
        if (!$dbProfile) {
            Log::warning("SyncMikrotikAllJob: [{$deviceName}] profile '{$profileName}' tidak ada di MikroTik & tidak ditemukan di DB.");
            return $this->ensuredProfiles[$key] = false;
        }

        $rateLimit = $dbProfile->rate_limit ?: '';
        $ok = $service->addProfile($profileName, $rateLimit);
        if ($ok) {
            Log::info("SyncMikrotikAllJob: [{$deviceName}] auto-create profile '{$profileName}' dengan rate-limit '{$rateLimit}'.");
        } else {
            Log::warning("SyncMikrotikAllJob: [{$deviceName}] gagal auto-create profile '{$profileName}': " . $service->getLastError());
        }
        return $this->ensuredProfiles[$key] = $ok;
    }
}
