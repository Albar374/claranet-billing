<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Services\MikrotikService;
use App\Services\RadiusService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Bulk "Sinkron Isolir": kick + terapkan ulang profil ISOLIR untuk SEMUA pelanggan
 * berstatus isolir (yang punya PPPoE / IP static), lintas-DB (multi-company).
 * Dijalankan di background (queued) + progress di-cache untuk di-poll UI.
 */
class ReconnectIsolirAllJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;
    public int $tries   = 1;

    /** Cache key progress — di-poll oleh UI (reuse badge sync yang sama). */
    public const PROGRESS_KEY = 'reconnect_isolir_progress';

    /**
     * Cakupan opsional (dari modal Sinkron Isolir): regional_id / zone_id / mikrotik_device_id.
     * Null = tidak memfilter kolom tsb (semua pelanggan isolir).
     */
    public function __construct(public array $filters = [])
    {
    }

    /** Terapkan cakupan filter ke query pelanggan isolir. */
    private function applyScope($query)
    {
        if (!empty($this->filters['regional_id']))        $query->where('regional_id', $this->filters['regional_id']);
        if (!empty($this->filters['zone_id']))            $query->where('zone_id', $this->filters['zone_id']);
        if (!empty($this->filters['mikrotik_device_id'])) $query->where('mikrotik_device_id', $this->filters['mikrotik_device_id']);
        return $query;
    }

    public function handle(): void
    {
        $ok = 0; $kicked = 0; $failed = 0; $totalAll = 0;
        $radius = app(RadiusService::class);

        $connections = [
            \App\Services\CompanyContext::CONNECTION_A,
            \App\Services\CompanyContext::CONNECTION_B,
        ];

        $this->setProgress([
            'status'      => 'running',
            'total'       => 0,
            'ok'          => 0,
            'kicked'      => 0,
            'failed'      => 0,
            'started_at'  => now()->toDateTimeString(),
            'finished_at' => null,
        ]);

        foreach ($connections as $conn) {
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            try {
                $totalAll += $this->applyScope(
                    Customer::on($conn)
                        ->where('service_status', 'isolir')
                        ->where(fn($q) => $q->whereNotNull('pppoe_username')->orWhereNotNull('ip_address'))
                )->count();
            } catch (\Throwable $e) {
                Log::warning("ReconnectIsolirAllJob: gagal hitung {$conn}: " . $e->getMessage());
                continue;
            }
            $this->setProgress(['total' => $totalAll], merge: true);

            try {
                $this->applyScope(
                    Customer::on($conn)
                        ->where('service_status', 'isolir')
                        ->where(fn($q) => $q->whereNotNull('pppoe_username')->orWhereNotNull('ip_address'))
                )
                    ->with(['package', 'mikrotikDevice'])
                    ->chunkById(100, function ($customers) use ($radius, &$ok, &$kicked, &$failed, $totalAll) {
                        foreach ($customers as $customer) {
                            try {
                                if ($customer->pppoe_username) {
                                    $this->applyIsolirProfile($customer);
                                    try { $kicked += (int) $radius->disconnectUser($customer->pppoe_username, $customer); } catch (\Throwable) {}
                                } elseif ($customer->ip_address) {
                                    $this->isolateStaticIp($customer);
                                }
                                $ok++;
                            } catch (\Throwable $e) {
                                $failed++;
                                Log::error("ReconnectIsolirAllJob: gagal {$customer->name}: " . $e->getMessage());
                            }
                            if (($ok + $failed) % 10 === 0) {
                                $this->setProgress(['ok' => $ok, 'kicked' => $kicked, 'failed' => $failed, 'total' => $totalAll], merge: true);
                            }
                        }
                    });
            } catch (\Throwable $e) {
                Log::warning("ReconnectIsolirAllJob: gagal proses {$conn}: " . $e->getMessage());
            }
        }

        \DB::setDefaultConnection(\App\Services\CompanyContext::CONNECTION_A);
        config(['database.default' => \App\Services\CompanyContext::CONNECTION_A]);

        Log::info("ReconnectIsolirAllJob: selesai. Total={$totalAll}, OK={$ok}, Kicked={$kicked}, Failed={$failed}.");

        $this->setProgress([
            'status'      => 'completed',
            'total'       => $totalAll,
            'ok'          => $ok,
            'kicked'      => $kicked,
            'failed'      => $failed,
            'finished_at' => now()->toDateTimeString(),
        ], merge: true);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('ReconnectIsolirAllJob gagal: ' . $e->getMessage());
        $this->setProgress([
            'status'      => 'failed',
            'finished_at' => now()->toDateTimeString(),
            'error'       => $e->getMessage(),
        ], merge: true);
    }

    /** Terapkan profil ISOLIR (RADIUS group + MikroTik non-radius). Mirror CustomerController::mikrotikSetProfile. */
    private function applyIsolirProfile(Customer $customer): void
    {
        // RADIUS (admin only; reseller pakai MikroTik seperti biasa).
        if (empty($customer->reseller_id)) {
            try { app(RadiusService::class)->isolir($customer); } catch (\Throwable) {}
        }

        $username = $customer->pppoe_username;
        $device   = $customer->mikrotikDevice;
        $service  = new MikrotikService();

        if ($device) {
            if ($device->use_radius) return; // ditangani RADIUS
            try {
                if ($service->connect($device)) { $service->setUserProfile($username, 'ISOLIR'); $service->disconnect(); }
            } catch (\Throwable) {}
            return;
        }
        foreach (MikrotikDevice::where('is_active', true)->where('use_radius', false)->get() as $dev) {
            try {
                if ($service->connect($dev)) { $service->setUserProfile($username, 'ISOLIR'); $service->disconnect(); }
            } catch (\Throwable) {}
        }
    }

    /** Isolir IP static. Mirror CustomerController::mikrotikIsolateStaticIp. */
    private function isolateStaticIp(Customer $customer): void
    {
        $ip = $customer->ip_address; if (!$ip) return;
        $service = new MikrotikService();
        $devices = $customer->mikrotikDevice ? collect([$customer->mikrotikDevice]) : MikrotikDevice::where('is_active', true)->get();
        foreach ($devices as $dev) {
            try {
                if ($service->connect($dev)) { $service->applyStaticAddressList($ip, false, $customer->name); $service->disconnect(); }
            } catch (\Throwable) {}
        }
    }

    private function setProgress(array $data, bool $merge = false): void
    {
        $current = $merge ? (array) Cache::get(self::PROGRESS_KEY, []) : [];
        Cache::put(self::PROGRESS_KEY, array_merge($current, $data), 86400);
    }
}
