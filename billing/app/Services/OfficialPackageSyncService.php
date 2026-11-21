<?php

namespace App\Services;

use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\Package;
use App\Models\PppoeProfile;
use Illuminate\Support\Collection;

/**
 * Service jembatan untuk profile & IP Pool yang dipakai oleh Paket Official.
 *
 * "Paket Official" = packages.is_official=true & reseller_id IS NULL.
 * Profile MikroTik (pppoe_profiles) yang nama-nya direferensikan oleh paket
 * official otomatis tersedia di portal reseller (read-only) dan di-push ke
 * SEMUA MikroTik reseller, agar saat reseller pakai paket ini untuk pelanggan,
 * secret PPPoE langsung match profile yang sudah ada di MikroTik.
 *
 * Pool yang dipakai = pool admin yang nama-nya match `remote_address` profile
 * official.
 *
 * Catatan: ISOLIR di-handle terpisah oleh IsolirSyncService — service ini
 * fokus ke profile/pool yang khusus muncul karena package.is_official=true.
 */
class OfficialPackageSyncService
{
    /**
     * Daftar nama profile yang dipakai oleh paket official.
     */
    public function officialProfileNames(): Collection
    {
        return Package::whereNull('reseller_id')
            ->where('is_official', true)
            ->where('is_active', true)
            ->whereNotNull('mikrotik_profile')
            ->where('mikrotik_profile', '!=', '')
            ->pluck('mikrotik_profile')->unique()->values();
    }

    /**
     * Profile PPPoE admin (reseller_id=NULL) yang dipakai oleh paket official.
     */
    public function officialProfiles(): Collection
    {
        $names = $this->officialProfileNames();
        if ($names->isEmpty()) return collect();

        return PppoeProfile::whereNull('reseller_id')
            ->whereIn('name', $names)
            ->where('is_active', true)
            ->orderBy('name')->get();
    }

    /**
     * IP Pool admin yang nama-nya direferensikan sebagai remote_address oleh
     * profile official.
     */
    public function officialPools(): Collection
    {
        $poolNames = $this->officialProfiles()
            ->pluck('remote_address')
            ->filter()->unique()->values();
        if ($poolNames->isEmpty()) return collect();

        return IpPool::whereNull('reseller_id')
            ->whereIn('name', $poolNames)
            ->orderBy('name')->get();
    }

    /**
     * Apakah profile ini direferensikan oleh paket official.
     */
    public function isOfficialProfile(PppoeProfile $profile): bool
    {
        if (!is_null($profile->reseller_id)) return false;
        return $this->officialProfileNames()->contains($profile->name);
    }

    /**
     * Apakah pool ini direferensikan oleh profile official (lewat remote_address).
     */
    public function isOfficialPool(IpPool $pool): bool
    {
        if (!is_null($pool->reseller_id)) return false;
        return $this->officialPools()->pluck('id')->contains($pool->id);
    }

    /**
     * Bangun payload `$extra` untuk MikroTik /ppp/profile, dengan strict null/empty check.
     * - Trim string fields
     * - Skip kalau NULL atau empty string (jangan overwrite value MikroTik existing)
     * - dns-server SELALU dikirim (pakai effectiveDnsServer dengan fallback default)
     */
    public function buildProfileExtra(PppoeProfile $profile): array
    {
        $extra = ['dns-server' => $profile->effectiveDnsServer()];

        foreach ([
            'local-address'   => $profile->local_address,
            'remote-address'  => $profile->remote_address,
            'session-timeout' => $profile->session_timeout,
            'idle-timeout'    => $profile->idle_timeout,
            'comment'         => $profile->description,
        ] as $key => $value) {
            $v = is_string($value) ? trim($value) : $value;
            if ($v !== null && $v !== '') {
                $extra[$key] = $v;
            }
        }

        return $extra;
    }

    /**
     * Push satu profile ke SEMUA MikroTik reseller aktif. Return [ok, fail].
     *
     * Untuk paket official: MikroTik reseller umumnya BELUM punya profile-nya,
     * jadi kita kirim FULL config (local-address, remote-address/pool, DNS,
     * timeout) supaya profile bisa di-create lengkap di sisi reseller.
     */
    public function syncProfileToAllResellerMikrotiks(PppoeProfile $profile): array
    {
        $devices = MikrotikDevice::whereNotNull('reseller_id')->where('is_active', true)->get();
        if ($devices->isEmpty()) return [0, 0];

        // Pool yang dipakai profile (kalau ada) — push dulu agar profile bisa reference
        $pool = null;
        if (!empty($profile->remote_address)) {
            $pool = IpPool::whereNull('reseller_id')->where('name', $profile->remote_address)->first();
            if (!$pool) {
                \Log::warning("[OfficialPackageSync] Profile '{$profile->name}' reference pool '{$profile->remote_address}' tapi pool tidak ditemukan di DB admin — skip push pool.");
            }
        }

        $svc = new MikrotikService();
        $ok = 0; $fail = 0;
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    \Log::warning("[OfficialPackageSync] Gagal connect ke {$dev->name} ({$dev->host}) — {$svc->getLastError()}");
                    $fail++;
                    continue;
                }

                // 1. Push pool dulu kalau ada
                if ($pool) {
                    $poolOk = $svc->addIpPool($pool->name, $pool->ranges, $pool->comment ?? '');
                    \Log::info("[OfficialPackageSync] [{$dev->name}] pool '{$pool->name}' → " . ($poolOk ? 'OK' : 'GAGAL: ' . $svc->getLastError()));

                    // 1b. Range pool masuk ke firewall address-list 'localnet' (pelanggan aktif)
                    if ($poolOk) {
                        $svc->addPoolRangesToAddressList(MikrotikService::LIST_ACTIVE, $pool->ranges, 'pool ' . $pool->name);
                    }
                }

                // 2. Push profile dengan full config — pakai buildProfileExtra
                //    yang strict tentang NULL/empty (tidak filter "0", trim string).
                $rateLimit = $profile->rate_limit;
                $extra     = $this->buildProfileExtra($profile);

                $profOk = $svc->updateProfile($profile->name, $rateLimit, $extra);

                // VERIFY read-back: pastikan local-address & remote-address benar2 ter-apply.
                // RouterOS 7.x kadang silent-ignore set kalau profile sedang in-use.
                if ($profOk && (isset($extra['local-address']) || isset($extra['remote-address']))) {
                    $readBack = $svc->getProfileByName($profile->name);
                    $sentLocal  = $extra['local-address']  ?? null;
                    $sentRemote = $extra['remote-address'] ?? null;
                    $gotLocal   = $readBack['local-address']  ?? '';
                    $gotRemote  = $readBack['remote-address'] ?? '';

                    $needRecreate = false;
                    if ($sentLocal  !== null && $gotLocal  !== $sentLocal)  $needRecreate = true;
                    if ($sentRemote !== null && $gotRemote !== $sentRemote) $needRecreate = true;

                    if ($needRecreate) {
                        \Log::warning("[OfficialPackageSync] [{$dev->name}] profile '{$profile->name}' — /set tidak apply, FORCE recreate", [
                            'sent_local'   => $sentLocal,  'got_local'   => $gotLocal,
                            'sent_remote'  => $sentRemote, 'got_remote'  => $gotRemote,
                        ]);
                        $profOk = $svc->recreateProfile($profile->name, $rateLimit, $extra);
                    }
                }

                \Log::info("[OfficialPackageSync] [{$dev->name}] profile '{$profile->name}' → " . ($profOk ? 'OK' : 'GAGAL: ' . $svc->getLastError()), [
                    'rate_limit'  => $rateLimit,
                    'sent_extra'  => $extra,
                    'db_local'    => $profile->local_address,
                    'db_remote'   => $profile->remote_address,
                    'db_dns_1'    => $profile->dns_1,
                    'db_dns_2'    => $profile->dns_2,
                ]);

                $svc->disconnect();
                $ok++;
            } catch (\Throwable $e) {
                \Log::error("[OfficialPackageSync] Exception di {$dev->name}: " . $e->getMessage());
                $fail++;
            }
        }
        return [$ok, $fail];
    }

    /**
     * Push satu pool ke SEMUA MikroTik reseller aktif. Sekaligus push range
     * pool ke firewall address-list 'localnet'.
     * Return [ok, fail].
     */
    public function syncPoolToAllResellerMikrotiks(IpPool $pool): array
    {
        $devices = MikrotikDevice::whereNotNull('reseller_id')->where('is_active', true)->get();
        if ($devices->isEmpty()) return [0, 0];

        $svc = new MikrotikService();
        $ok = 0; $fail = 0;
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) { $fail++; continue; }
                $poolOk = $svc->addIpPool($pool->name, $pool->ranges, $pool->comment ?? '');
                if ($poolOk) {
                    $svc->addPoolRangesToAddressList(MikrotikService::LIST_ACTIVE, $pool->ranges, 'pool ' . $pool->name);
                }
                $svc->disconnect();
                $ok++;
            } catch (\Throwable) {
                $fail++;
            }
        }
        return [$ok, $fail];
    }

    /**
     * Push SEMUA paket official (profile + pool + address-list) ke SEMUA
     * MikroTik reseller aktif. Lebih efisien dari panggil per-profile karena
     * sekali connect per device, push semua profile + pool.
     *
     * Return: ['devices_ok' => N, 'devices_fail' => N, 'errors' => [], ...]
     */
    public function syncAllOfficialToAllResellers(): array
    {
        $profiles = $this->officialProfiles();
        $pools    = $this->officialPools();
        $devices  = MikrotikDevice::whereNotNull('reseller_id')->where('is_active', true)->get();

        if ($devices->isEmpty()) {
            return ['devices_ok' => 0, 'devices_fail' => 0, 'errors' => ['Tidak ada MikroTik reseller aktif'],
                    'profiles' => $profiles->count(), 'pools' => $pools->count()];
        }
        if ($profiles->isEmpty() && $pools->isEmpty()) {
            return ['devices_ok' => 0, 'devices_fail' => 0, 'errors' => ['Tidak ada paket official terdaftar (profile / pool kosong)'],
                    'profiles' => 0, 'pools' => 0];
        }

        $svc = new MikrotikService();
        $devOk = 0; $devFail = 0; $errors = [];

        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $devFail++;
                    $errors[] = "{$dev->name}: " . ($svc->getLastError() ?: 'gagal connect');
                    continue;
                }

                // 1. Push semua pool dulu (profile reference pool by name)
                foreach ($pools as $p) {
                    $poolOk = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                    if ($poolOk) {
                        $svc->addPoolRangesToAddressList(MikrotikService::LIST_ACTIVE, $p->ranges, 'pool ' . $p->name);
                    } else {
                        $errors[] = "{$dev->name} pool {$p->name}: " . ($svc->getLastError() ?: '?');
                    }
                }

                // 2. Push semua profile — pakai buildProfileExtra (strict null check)
                //    + verify read-back + force recreate kalau /set silent-ignore.
                foreach ($profiles as $profile) {
                    $extra  = $this->buildProfileExtra($profile);
                    $profOk = $svc->updateProfile($profile->name, $profile->rate_limit, $extra);

                    if ($profOk && (isset($extra['local-address']) || isset($extra['remote-address']))) {
                        $readBack   = $svc->getProfileByName($profile->name);
                        $sentLocal  = $extra['local-address']  ?? null;
                        $sentRemote = $extra['remote-address'] ?? null;
                        $gotLocal   = $readBack['local-address']  ?? '';
                        $gotRemote  = $readBack['remote-address'] ?? '';

                        $needRecreate = false;
                        if ($sentLocal  !== null && $gotLocal  !== $sentLocal)  $needRecreate = true;
                        if ($sentRemote !== null && $gotRemote !== $sentRemote) $needRecreate = true;

                        if ($needRecreate) {
                            \Log::warning("[OfficialPackageSync] [{$dev->name}] '{$profile->name}' — /set tidak apply, recreate", [
                                'sent_local' => $sentLocal, 'got_local' => $gotLocal,
                                'sent_remote'=> $sentRemote,'got_remote'=> $gotRemote,
                            ]);
                            $profOk = $svc->recreateProfile($profile->name, $profile->rate_limit, $extra);
                        }
                    }

                    \Log::info("[OfficialPackageSync] [{$dev->name}] profile '{$profile->name}' → " . ($profOk ? 'OK' : 'GAGAL'), [
                        'sent_extra' => $extra,
                    ]);
                    if (!$profOk) {
                        $errors[] = "{$dev->name} profile {$profile->name}: " . ($svc->getLastError() ?: '?');
                    }
                }

                $svc->disconnect();
                $devOk++;
            } catch (\Throwable $e) {
                $devFail++;
                $errors[] = "{$dev->name}: " . $e->getMessage();
            }
        }

        return [
            'devices_ok'   => $devOk,
            'devices_fail' => $devFail,
            'profiles'     => $profiles->count(),
            'pools'        => $pools->count(),
            'errors'       => $errors,
        ];
    }
}
