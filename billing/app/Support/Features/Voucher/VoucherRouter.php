<?php

namespace App\Support\Features\Voucher;

use App\Models\HotspotVoucher;
use App\Models\HotspotVoucherBatch;
use App\Models\HotspotVoucherProfile;
use App\Models\MikrotikDevice;
use Illuminate\Support\Facades\Log;

/**
 * Operasi RouterOS API untuk voucher hotspot. HANYA dipanggil dari aksi eksplisit admin
 * ("Kirim ke Router", "Sync dari Router", "Ambil profil hotspot"). Tidak ada job/cron otomatis.
 *
 * Untuk pengujian: set VoucherRouter::$connector = fn (MikrotikDevice $d) => $fakeApi
 * (objek dengan comm(string $cmd, array $args): array & disconnect()).
 */
class VoucherRouter
{
    /** @var null|\Closure(MikrotikDevice): object */
    public static ?\Closure $connector = null;

    public ?string $lastError = null;

    /** Buka koneksi API ke router. Return objek ber-method comm()/disconnect() atau null. */
    public function open(MikrotikDevice $d): ?object
    {
        $this->lastError = null;
        if (self::$connector) {
            return (self::$connector)($d);
        }
        if (empty($d->host) || empty($d->username)) {
            $this->lastError = 'Host/username router kosong.';
            return null;
        }
        $port = (int) ($d->port ?: 8728);
        $sock = @fsockopen($d->host, $port, $errno, $errstr, 5);
        if (!$sock) {
            $this->lastError = "Tidak bisa terhubung ke {$d->host}:{$port} — {$errstr}";
            return null;
        }
        @fclose($sock);
        require_once app_path('Services/RouterosAPI.php');
        try {
            $api = new \RouterosAPI();
            $api->debug = false;
            if (property_exists($api, 'attempts')) $api->attempts = 2;
            if ($api->connect($d->host, $d->username, (string) $d->password, $port)) {
                return $api;
            }
            $this->lastError = 'Login API router ditolak — cek username/password.';
        } catch (\Throwable $e) {
            $this->lastError = 'Error koneksi: ' . $e->getMessage();
        }
        return null;
    }

    /** Daftar nama /ip/hotspot/user/profile di router. */
    public function hotspotProfiles(MikrotikDevice $d): array
    {
        $api = $this->open($d);
        if (!$api) return [];
        try {
            $rows = $api->comm('/ip/hotspot/user/profile/print', ['.proplist' => 'name,rate-limit,shared-users']);
            $servers = [];
            try { $servers = $api->comm('/ip/hotspot/print', ['.proplist' => 'name']); } catch (\Throwable) {}
            return [
                'profiles' => array_values(array_filter(array_map(fn ($r) => ['name' => $r['name'] ?? '', 'rate_limit' => $r['rate-limit'] ?? '', 'shared' => $r['shared-users'] ?? ''], $rows), fn ($r) => $r['name'] !== '')),
                'servers'  => array_values(array_filter(array_map(fn ($r) => $r['name'] ?? '', $servers))),
            ];
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            return [];
        } finally {
            try { $api->disconnect(); } catch (\Throwable) {}
        }
    }

    /**
     * Kirim voucher batch yang belum ada di router: /ip/hotspot/user/add.
     * @return array{ok:bool,pushed:int,failed:int,message:string}
     */
    public function pushBatch(HotspotVoucherBatch $batch): array
    {
        $batch->loadMissing('profile.device');
        $p = $batch->profile;
        $d = $p?->device;
        if (!$p || !$d) {
            return $this->finishBatch($batch, 0, 0, 'Profil voucher belum memilih router.', true);
        }
        $api = $this->open($d);
        if (!$api) {
            return $this->finishBatch($batch, 0, 0, $this->lastError ?: 'Gagal terhubung ke router.', true);
        }

        $pushed = 0; $failed = 0; $errors = [];
        try {
            $comment = $batch->routerComment();
            $server  = trim((string) $p->hotspot_server);
            $vouchers = $batch->vouchers()->where('pushed', false)->whereNotIn('status', ['terpakai', 'kadaluarsa'])->orderBy('id')->get();
            foreach ($vouchers as $v) {
                $args = [
                    'name'     => $v->username,
                    'password' => $v->password,
                    'profile'  => $p->hotspot_profile ?: 'default',
                    'comment'  => $comment,
                ];
                if ($server !== '' && strtolower($server) !== 'all') $args['server'] = $server;
                if (trim((string) $p->limit_uptime) !== '') $args['limit-uptime'] = trim($p->limit_uptime);
                if ($p->quota_mb) $args['limit-bytes-total'] = (string) ((int) $p->quota_mb * 1048576);
                try {
                    $api->comm('/ip/hotspot/user/add', $args);
                    $v->forceFill(['pushed' => true])->save();
                    $pushed++;
                } catch (\Throwable $e) {
                    if (stripos($e->getMessage(), 'already have') !== false) {
                        $v->forceFill(['pushed' => true])->save();
                        $pushed++;
                        continue;
                    }
                    $failed++;
                    if (count($errors) < 3) $errors[] = $v->username . ': ' . $e->getMessage();
                }
            }
        } finally {
            try { $api->disconnect(); } catch (\Throwable) {}
        }

        $msg = "{$pushed} voucher dikirim" . ($failed ? ", {$failed} gagal (" . implode('; ', $errors) . ')' : '') . '.';
        return $this->finishBatch($batch, $pushed, $failed, $msg, false);
    }

    private function finishBatch(HotspotVoucherBatch $batch, int $pushed, int $failed, string $msg, bool $connFail): array
    {
        $remaining = $batch->vouchers()->where('pushed', false)->whereNotIn('status', ['terpakai', 'kadaluarsa'])->count();
        $status = $remaining === 0 ? 'pushed' : (($connFail || $pushed === 0) && $batch->vouchers()->where('pushed', true)->doesntExist() ? 'failed' : 'partial');
        $batch->forceFill([
            'push_status'  => $status,
            'pushed_at'    => $pushed > 0 ? now() : $batch->pushed_at,
            'push_message' => mb_substr($msg, 0, 1000),
        ])->save();
        if ($connFail) Log::warning('[Voucher] push gagal: ' . $msg, ['batch' => $batch->code]);
        return ['ok' => !$connFail && $failed === 0, 'pushed' => $pushed, 'failed' => $failed, 'message' => $msg];
    }

    /**
     * Sync status voucher dari satu router (read-only ke router):
     * /ip/hotspot/user/print + /ip/hotspot/active/print.
     * @param int[]|null $batchIds batasi ke batch tertentu
     * @return array{ok:bool,checked:int,changed:int,message:string}
     */
    public function syncDevice(MikrotikDevice $d, ?array $batchIds = null, ?int $resellerId = null): array
    {
        $profiles = HotspotVoucherProfile::where('mikrotik_device_id', $d->id)->get()->keyBy('id');
        if ($profiles->isEmpty()) return ['ok' => true, 'checked' => 0, 'changed' => 0, 'message' => 'Tidak ada profil voucher di router ini.'];

        $api = $this->open($d);
        if (!$api) return ['ok' => false, 'checked' => 0, 'changed' => 0, 'message' => $this->lastError ?: 'Gagal terhubung ke router.'];

        try {
            $users = [];
            foreach ($api->comm('/ip/hotspot/user/print', ['.proplist' => 'name,uptime,bytes-in,bytes-out,limit-uptime,limit-bytes-total,disabled,comment']) as $r) {
                if (isset($r['name'])) $users[$r['name']] = $r;
            }
            $active = [];
            foreach ($api->comm('/ip/hotspot/active/print', ['.proplist' => 'user,mac-address,uptime']) as $r) {
                if (isset($r['user'])) $active[$r['user']] = $r['mac-address'] ?? '';
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'checked' => 0, 'changed' => 0, 'message' => 'Gagal membaca data hotspot: ' . $e->getMessage()];
        } finally {
            try { $api->disconnect(); } catch (\Throwable) {}
        }

        $checked = 0; $changed = 0; $now = now();
        HotspotVoucher::whereIn('profile_id', $profiles->keys())
            ->whereNotIn('status', ['terpakai', 'kadaluarsa'])
            ->when($batchIds, fn ($q) => $q->whereIn('batch_id', $batchIds))
            ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId))
            ->where(function ($q) use ($users) {
                $q->where('pushed', true);
                // Voucher yang belum ditandai terkirim tapi ternyata ada di router (dikirim manual).
                if ($users && count($users) <= 3000) $q->orWhereIn('username', array_keys($users));
            })
            ->orderBy('id')
            ->chunkById(500, function ($chunk) use ($profiles, $users, $active, $now, &$checked, &$changed) {
                foreach ($chunk as $v) {
                    $checked++;
                    $row = $users[$v->username] ?? null;
                    if ($row && !$v->pushed) $v->pushed = true; // ada di router (mis. dikirim manual)
                    $isActive = array_key_exists($v->username, $active);
                    $attrs = VoucherService::computeState($v, $profiles[$v->profile_id], $row, $isActive, $now, $isActive ? ($active[$v->username] ?: null) : null);
                    if (isset($attrs['status']) || isset($attrs['pushed']) || $v->isDirty('pushed')) $changed++;
                    $v->forceFill($attrs)->save();
                }
            });

        HotspotVoucherBatch::whereIn('profile_id', $profiles->keys())
            ->when($batchIds, fn ($q) => $q->whereIn('id', $batchIds))
            ->update(['synced_at' => $now]);

        return ['ok' => true, 'checked' => $checked, 'changed' => $changed, 'message' => "{$checked} voucher dicek, {$changed} berubah status."];
    }
}
