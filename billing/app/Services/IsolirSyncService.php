<?php

namespace App\Services;

use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\PppoeProfile;

/**
 * Pusat sinkronisasi profile & IP Pool bernama "ISOLIR".
 *
 * ISOLIR adalah profile/pool sistem yang harus tersedia di SEMUA MikroTik
 * (admin maupun reseller) supaya skema isolir pelanggan bisa jalan dimanapun
 * pelanggan terdaftar.
 *
 * Dipanggil dari:
 * - PppoeProfileController/IpPoolController saat admin save/update profile/pool bernama ISOLIR
 * - MikrotikDevice observer saat ada device baru ditambahkan
 */
class IsolirSyncService
{
    public const ISOLIR_NAME = 'ISOLIR';

    /**
     * Push ISOLIR profile + pool ke SATU device.
     * Return: ['profile_ok' => bool, 'pool_ok' => bool]
     */
    public function syncToDevice(MikrotikDevice $device): array
    {
        if (!$device->is_active) return ['profile_ok' => false, 'pool_ok' => false];

        $profile = $this->getIsolirProfile();
        $pool    = $this->getIsolirPool();

        $svc = new MikrotikService();
        if (!$svc->connect($device)) {
            return ['profile_ok' => false, 'pool_ok' => false];
        }

        $poolOk = false;
        $profOk = false;

        try {
            // Push pool dulu supaya profile bisa reference pool name
            if ($pool) {
                $poolOk = $svc->addIpPool($pool->name, $pool->ranges, $pool->comment ?? '');

                // Tambah juga range ISOLIR ke firewall address-list "ISOLIR" supaya
                // rule firewall (drop/redirect ke halaman isolir) tetap match meskipun
                // pelanggan PPPoE dapat IP dinamis dari pool.
                $svc->addPoolRangesToAddressList(self::ISOLIR_NAME, $pool->ranges, 'isolir pool');
            }

            if ($profile) {
                $rateLimit = $profile->rate_limit;
                $extra = array_filter([
                    'local-address'   => $profile->local_address,
                    'remote-address'  => $profile->remote_address,
                    'dns-server'      => $profile->effectiveDnsServer(),
                    'session-timeout' => $profile->session_timeout,
                    'idle-timeout'    => $profile->idle_timeout,
                    'comment'         => $profile->description,
                ]);
                $profOk = $svc->updateProfile($profile->name, $rateLimit, $extra);
            }
        } catch (\Throwable $e) {
            \Log::warning("IsolirSyncService failed pushing ke {$device->name}: " . $e->getMessage());
        }

        $svc->disconnect();
        return ['profile_ok' => $profOk, 'pool_ok' => $poolOk];
    }

    /**
     * Push ISOLIR ke semua MikroTik milik reseller tertentu.
     * Return: ['ok' => N, 'fail' => N, 'errors' => [...]]
     */
    public function syncToResellerMikrotiks(int $resellerId): array
    {
        $devices = MikrotikDevice::where('reseller_id', $resellerId)
            ->where('is_active', true)->get();
        $ok = 0; $fail = 0; $errors = [];
        foreach ($devices as $dev) {
            try {
                $r = $this->syncToDevice($dev);
                if ($r['profile_ok'] || $r['pool_ok']) { $ok++; } else { $fail++; $errors[] = "{$dev->name}: gagal push"; }
            } catch (\Throwable $e) {
                $fail++;
                $errors[] = "{$dev->name}: " . $e->getMessage();
            }
        }
        return ['ok' => $ok, 'fail' => $fail, 'errors' => $errors, 'total' => $devices->count()];
    }

    /**
     * Push ISOLIR ke SEMUA MikroTik aktif (admin + reseller).
     * Return: summary string [okCount, failCount].
     */
    public function syncToAllMikrotiks(): array
    {
        $devices = MikrotikDevice::where('is_active', true)->get();
        $ok = 0; $fail = 0;
        foreach ($devices as $dev) {
            $r = $this->syncToDevice($dev);
            if (($r['profile_ok'] || !$this->getIsolirProfile())
                && ($r['pool_ok'] || !$this->getIsolirPool())) {
                $ok++;
            } else {
                $fail++;
            }
        }
        return [$ok, $fail];
    }

    public function getIsolirProfile(): ?PppoeProfile
    {
        return PppoeProfile::whereNull('reseller_id')
            ->whereRaw('UPPER(name) = ?', [self::ISOLIR_NAME])
            ->first();
    }

    public function getIsolirPool(): ?IpPool
    {
        return IpPool::whereNull('reseller_id')
            ->whereRaw('UPPER(name) = ?', [self::ISOLIR_NAME])
            ->first();
    }

    public static function isIsolirName(string $name): bool
    {
        return strcasecmp(trim($name), self::ISOLIR_NAME) === 0;
    }
}
