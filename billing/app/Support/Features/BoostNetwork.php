<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\MikrotikDevice;
use App\Models\SpeedBoost;
use App\Services\IsolirSyncService;
use App\Services\MikrotikService;
use App\Services\RadiusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SPEED BOOST — penerapan ke jaringan (dipakai App\Support\Features\Boost; di-resolve lewat
 * container supaya tes bisa menggantinya dengan tiruan).
 *
 * Mode mengikuti cara paket diterapkan sekarang (CustomerController / InvoiceService::isolirCustomer):
 *  - static   : Simple Queue MikroTik (nama = ID pelanggan) → max-limit boost; revert = data queue PAKET
 *               SAAT INI (MikrotikService::buildQueueDataForPackage). Address-list (isolir) TIDAK disentuh.
 *  - radius   : group RADIUS khusus "<group paket>-BOOST<id>" (salinan radgroupreply group paket —
 *               Framed-Pool dll. — dengan Mikrotik-Rate-Limit boost) lalu putus sesi agar CPE redial.
 *               Revert = RadiusService::syncCustomer (group paket terkini, atau ISOLIR bila diisolir).
 *  - mikrotik : PPPoE lokal MikroTik (device use_radius=false) → profil boost (SpeedBoost::mikrotik_profile,
 *               atau "<profil paket>-BOOST<id>" dibuat otomatis menyalin profil paket) via setUserProfile.
 *               Revert = profil paket terkini / ISOLIR, tanpa mengubah status disabled secret.
 *
 * Revert radius/mikrotik bersifat COMPARE-AND-SWAP: hanya dikembalikan bila group/profil saat ini MASIH
 * group/profil boost (network_target). Bila sudah diganti proses lain (isolir, ubah paket, sinkron admin)
 * revert tidak menimpa apa pun → tidak mungkin membuka isolir.
 *
 * Hasil apply/revert: ['ok' => bool, 'mode' => string, 'target' => ?string, 'message' => string, 'skipped' => bool]
 */
class BoostNetwork
{
    /** Status pelanggan yang dianggap terisolir/nonaktif (selaras RadiusService::syncCustomer). */
    public static function isIsolir(Customer $c): bool
    {
        return $c->service_status === 'isolir'
            || in_array($c->status, ['suspended', 'temporarily_off', 'off_sementara', 'inactive'], true);
    }

    public static function isStatic(Customer $c): bool
    {
        return $c->connection_type === 'static' || (empty($c->pppoe_username) && !empty($c->ip_address));
    }

    /** 'static' | 'radius' | 'mikrotik' | '' (tidak didukung). */
    public function mode(Customer $c): string
    {
        if (self::isStatic($c)) return $c->ip_address ? 'static' : '';
        if (empty($c->pppoe_username)) return '';
        $dev = $c->mikrotikDevice;
        if ($dev && !$dev->use_radius) return 'mikrotik';
        if (app(RadiusService::class)->appliesTo($c)) return 'radius';
        return '';
    }

    /** null = bisa diterapkan; selain itu alasan (Indonesia). */
    public function supportReason(Customer $c, SpeedBoost $b): ?string
    {
        $mode = $this->mode($c);
        if ($mode === '') return 'Tipe koneksi pelanggan belum mendukung Speed Boost.';
        if ($mode === 'mikrotik') {
            if ($b->rateLimit() === '' && trim((string) $b->mikrotik_profile) === '') return 'Produk boost belum diatur kecepatannya.';
            return null;
        }
        if ($b->rateLimit() === '') return 'Produk boost belum diatur kecepatannya.';
        if (!$c->package_id) return 'Pelanggan belum memiliki paket.';
        if ($mode === 'radius' && trim((string) ($c->package?->mikrotik_profile ?? '')) === '') {
            return 'Paket pelanggan belum memiliki profil jaringan.';
        }
        if ($mode === 'static' && !$c->mikrotik_device_id && !MikrotikDevice::where('is_active', true)->exists()) {
            return 'Tipe koneksi pelanggan belum mendukung Speed Boost.';
        }
        return null;
    }

    // ── Terapkan ─────────────────────────────────────────────────────────────

    public function apply(Customer $c, SpeedBoost $b): array
    {
        $c->loadMissing(['package', 'mikrotikDevice']);
        $mode = $this->mode($c);
        try {
            return match ($mode) {
                'static'   => $this->applyStatic($c, $b),
                'radius'   => $this->applyRadius($c, $b),
                'mikrotik' => $this->applyMikrotik($c, $b),
                default    => self::fail($mode, 'Tipe koneksi pelanggan belum mendukung Speed Boost.'),
            };
        } catch (\Throwable $e) {
            Log::warning("[Boost] apply cust={$c->id} boost={$b->id}: " . $e->getMessage());
            return self::fail($mode, 'Error jaringan: ' . $e->getMessage());
        }
    }

    /**
     * Kembalikan ke kecepatan PAKET SAAT INI. $c harus data pelanggan terbaru (fresh).
     * Tidak pernah membuka isolir: pelanggan isolir → tetap ISOLIR / address-list tidak disentuh.
     */
    public function revert(Customer $c, CustomerBoost $cb): array
    {
        $c->loadMissing(['package', 'mikrotikDevice']);
        $mode = (string) $cb->network_mode;
        try {
            return match ($mode) {
                'static'   => $this->revertStatic($c, $cb),
                'radius'   => $this->revertRadius($c, $cb),
                'mikrotik' => $this->revertMikrotik($c, $cb),
                default    => self::ok($mode, null, 'Tidak ada perubahan jaringan untuk dikembalikan.', true),
            };
        } catch (\Throwable $e) {
            Log::warning("[Boost] revert cb={$cb->id}: " . $e->getMessage());
            return self::fail($mode, 'Error jaringan: ' . $e->getMessage());
        }
    }

    // ── Static IP: Simple Queue ──────────────────────────────────────────────

    /** Nol-kan burst/limit-at warisan paket supaya tidak bentrok dengan max-limit boost. */
    private const QUEUE_RESET = ['burst-limit' => '0/0', 'burst-threshold' => '0/0', 'burst-time' => '0s/0s', 'limit-at' => '0/0'];

    private function queueName(Customer $c): string
    {
        return $c->customer_id ?: ('static-' . $c->id);
    }

    private function staticDevices(Customer $c)
    {
        return $c->mikrotikDevice ? collect([$c->mikrotikDevice]) : MikrotikDevice::where('is_active', true)->get();
    }

    private function pushQueue(Customer $c, string $maxLimit, array $opts): array
    {
        $name = $this->queueName($c);
        $ok = false; $errors = [];
        foreach ($this->staticDevices($c) as $dev) {
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($dev)) { $errors[] = ($dev->name ?? 'MikroTik') . ': ' . $svc->getLastError(); continue; }
                if ($svc->upsertSimpleQueue($name, $c->ip_address, $maxLimit, $c->name, $opts)) $ok = true;
                else $errors[] = ($dev->name ?? 'MikroTik') . ': gagal set simple queue';
            } catch (\Throwable $e) {
                $errors[] = ($dev->name ?? 'MikroTik') . ': ' . $e->getMessage();
            } finally {
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }
        return [$ok, implode('; ', $errors)];
    }

    private function applyStatic(Customer $c, SpeedBoost $b): array
    {
        [$ok, $err] = $this->pushQueue($c, $b->rateLimit(), self::QUEUE_RESET);
        return $ok
            ? self::ok('static', $this->queueName($c), 'Simple Queue ' . $this->queueName($c) . ' → ' . $b->rateLimit())
            : self::fail('static', 'Gagal menerapkan Simple Queue' . ($err ? " ({$err})" : '') . '.');
    }

    private function revertStatic(Customer $c, CustomerBoost $cb): array
    {
        if (!$c->package) return self::fail('static', 'Pelanggan tidak memiliki paket — queue tidak bisa dikembalikan.');
        if (!$c->ip_address) return self::ok('static', $cb->network_target, 'IP statis sudah tidak ada — tidak ada yang dikembalikan.', true);
        $qd = MikrotikService::buildQueueDataForPackage($c->package);
        if (in_array($qd['max_limit'], ['', '0/0'], true)) {
            return self::fail('static', 'Kecepatan paket ' . $c->package->name . ' tidak terbaca — queue tidak dikembalikan.');
        }
        // Hanya queue (max-limit); address-list isolir TIDAK disentuh.
        [$ok, $err] = $this->pushQueue($c, $qd['max_limit'], array_merge(self::QUEUE_RESET, $qd['opts']));
        return $ok
            ? self::ok('static', $cb->network_target, 'Simple Queue dikembalikan ke paket ' . $c->package->name . ' (' . $qd['max_limit'] . ').')
            : self::fail('static', 'Gagal mengembalikan Simple Queue' . ($err ? " ({$err})" : '') . '.');
    }

    // ── RADIUS: group boost ──────────────────────────────────────────────────

    public static function radiusGroupName(string $packageGroup, SpeedBoost|int $b): string
    {
        $id = $b instanceof SpeedBoost ? $b->id : $b;
        $name = $packageGroup . '-BOOST' . $id;
        return strlen($name) <= 64 ? $name : 'BOOST' . $id . '-' . substr(md5($packageGroup), 0, 16);
    }

    /** Panggil method private RadiusService (resolveGroupProfile/ensureGroupReply) tanpa mengubah service. */
    private function radiusCall(RadiusService $radius, string $method, array $args)
    {
        return \Closure::bind(fn () => $this->{$method}(...$args), $radius, RadiusService::class)();
    }

    private function radiusPackageGroup(RadiusService $radius, Customer $c): array
    {
        $dbc = $c->getConnectionName() ?: DB::getDefaultConnection();
        return $this->radiusCall($radius, 'resolveGroupProfile', [
            $dbc, $c->package_id ? (int) $c->package_id : null, $c->reseller_id ? (int) $c->reseller_id : null,
        ]);
    }

    private function radiusUserGroup($conn, string $user): ?string
    {
        $g = $conn->table('radusergroup')->where('username', $user)->orderBy('id')->value('groupname');
        return $g === null ? null : (string) $g;
    }

    private function applyRadius(Customer $c, SpeedBoost $b): array
    {
        $radius = app(RadiusService::class);
        $user = trim((string) $c->pppoe_username);
        $conn = $radius->connection();

        [$pkgGroup, $profile] = $this->radiusPackageGroup($radius, $c);
        if ($pkgGroup === '') return self::fail('radius', 'Paket pelanggan tidak punya profil RADIUS (mikrotik_profile kosong).');
        $this->radiusCall($radius, 'ensureGroupReply', [$conn, $pkgGroup, $profile]);

        $current = $this->radiusUserGroup($conn, $user);
        if ($current === null && !$conn->table('radcheck')->where('username', $user)->exists()) {
            return self::fail('radius', "User PPPoE {$user} belum terdaftar di RADIUS.");
        }
        if ($current !== null && strcasecmp($current, RadiusService::ISOLIR_GROUP) === 0) {
            return self::fail('radius', 'Pelanggan sedang berada di group ISOLIR.');
        }

        // Salin atribut group paket (Framed-Pool, dll.) lalu ganti rate limit dengan milik boost.
        $group = self::radiusGroupName($pkgGroup, $b);
        $desired = [];
        foreach ($conn->table('radgroupreply')->where('groupname', $pkgGroup)->orderBy('id')->get(['attribute', 'op', 'value']) as $row) {
            if (strcasecmp((string) $row->attribute, 'Mikrotik-Rate-Limit') === 0) continue;
            $desired[(string) $row->attribute] ??= ['op' => $row->op ?: ':=', 'value' => (string) $row->value];
        }
        $desired['Mikrotik-Rate-Limit'] = ['op' => ':=', 'value' => $b->rateLimit()];
        $this->syncGroupReply($conn, $group, $desired);

        $radius->setUserGroup($user, $group);
        if ($this->radiusUserGroup($conn, $user) !== $group) {
            return self::fail('radius', 'Gagal memindahkan group RADIUS pelanggan.');
        }
        try { $radius->disconnectUser($user, $c); } catch (\Throwable) {}
        return self::ok('radius', $group, "Group RADIUS {$user} → {$group} ({$b->rateLimit()}).");
    }

    /** Samakan radgroupreply $group dengan $desired [attribute => [op, value]] (tepat 1 baris per atribut). */
    private function syncGroupReply($conn, string $group, array $desired): void
    {
        $seen = [];
        foreach ($conn->table('radgroupreply')->where('groupname', $group)->orderBy('id')->get(['id', 'attribute']) as $r) {
            $attr = (string) $r->attribute;
            if (!isset($desired[$attr]) || isset($seen[$attr])) {
                $conn->table('radgroupreply')->where('id', $r->id)->delete();
                continue;
            }
            $seen[$attr] = $r->id;
        }
        foreach ($desired as $attr => $v) {
            if (isset($seen[$attr])) {
                $conn->table('radgroupreply')->where('id', $seen[$attr])->update(['op' => $v['op'], 'value' => $v['value']]);
            } else {
                $conn->table('radgroupreply')->insert(['groupname' => $group, 'attribute' => $attr, 'op' => $v['op'], 'value' => $v['value']]);
            }
        }
    }

    private function revertRadius(Customer $c, CustomerBoost $cb): array
    {
        $radius = app(RadiusService::class);
        $user = trim((string) $c->pppoe_username);
        $target = (string) $cb->network_target;
        if ($user === '' || !$radius->enabled()) {
            return self::ok('radius', $target, 'RADIUS nonaktif / username kosong — tidak ada yang dikembalikan.', true);
        }
        $conn = $radius->connection();
        $current = $this->radiusUserGroup($conn, $user);
        if ($current !== $target) {
            // Sudah diganti proses lain (isolir / ubah paket / sinkron) → jangan ditimpa.
            return self::ok('radius', $target, 'Group RADIUS sudah ' . ($current ?? '-') . ' — tidak diubah.', true);
        }

        // Group paket TERKINI (atau ISOLIR bila pelanggan sedang isolir/nonaktif).
        $radius->syncCustomer($c);
        if ($this->radiusUserGroup($conn, $user) === $target) {
            if (self::isIsolir($c)) {
                $want = RadiusService::ISOLIR_GROUP;
            } else {
                [$want, $profile] = $this->radiusPackageGroup($radius, $c);
                if ($want !== '') $this->radiusCall($radius, 'ensureGroupReply', [$conn, $want, $profile]);
            }
            if ($want !== '') $radius->setUserGroup($user, $want);
        }
        $now = $this->radiusUserGroup($conn, $user);
        if ($now === $target) return self::fail('radius', 'Tidak bisa menentukan group paket saat ini — group boost belum dilepas.');

        try { $radius->disconnectUser($user, $c); } catch (\Throwable) {}
        return self::ok('radius', $target, "Group RADIUS {$user} dikembalikan ke " . ($now ?? '-') . '.');
    }

    // ── MikroTik lokal: profil PPPoE ─────────────────────────────────────────

    public static function mikrotikProfileName(string $packageProfile, SpeedBoost|int $b): string
    {
        $id = $b instanceof SpeedBoost ? $b->id : $b;
        return $packageProfile . '-BOOST' . $id;
    }

    /** Atribut profil paket yang disalin ke profil boost (pool, DNS, address-list, dst.). */
    private const PROFILE_COPY = ['local-address', 'remote-address', 'dns-server', 'only-one', 'address-list', 'parent-queue'];

    private function findSecret(MikrotikService $svc, string $user): ?array
    {
        $r = $svc->runCommand('/ppp/secret/print', ['?name=' . $user]);
        if (!$r['ok']) throw new \RuntimeException('Gagal membaca PPP secret: ' . $r['error']);
        foreach ($r['rows'] as $row) {
            if (is_array($row) && ($row['name'] ?? null) === $user) return $row;
        }
        return null;
    }

    private function applyMikrotik(Customer $c, SpeedBoost $b): array
    {
        $dev  = $c->mikrotikDevice;
        $user = trim((string) $c->pppoe_username);
        $svc  = new MikrotikService();
        if (!$svc->connect($dev)) return self::fail('mikrotik', 'Gagal konek ke MikroTik ' . ($dev->name ?? '') . ': ' . $svc->getLastError());
        try {
            $secret = $this->findSecret($svc, $user);
            if (!$secret) return self::fail('mikrotik', "PPP secret {$user} tidak ditemukan di MikroTik.");
            if (IsolirSyncService::isIsolirName((string) ($secret['profile'] ?? ''))) {
                return self::fail('mikrotik', 'Pelanggan sedang memakai profil ISOLIR.');
            }

            $pkgProfile = trim((string) ($c->package?->mikrotik_profile ?? '')) ?: 'default';
            $target = trim((string) $b->mikrotik_profile);
            $auto = $target === '';
            if ($auto) $target = self::mikrotikProfileName($pkgProfile, $b);

            $exists = (bool) $svc->getProfileByName($target);
            // Profil otomatis selalu disegarkan; profil pilihan admin hanya dibuat bila belum ada.
            if ($auto || !$exists) {
                if ($b->rateLimit() === '') return self::fail('mikrotik', "Profil {$target} tidak ada di MikroTik.");
                $src = $svc->getProfileByName($pkgProfile) ?? [];
                $extra = [];
                foreach (self::PROFILE_COPY as $k) {
                    if (isset($src[$k]) && trim((string) $src[$k]) !== '') $extra[$k] = (string) $src[$k];
                }
                $extra['comment'] = 'Speed Boost ' . $b->name;
                if (!$svc->updateProfile($target, $b->rateLimit(), $extra)) {
                    return self::fail('mikrotik', "Gagal membuat profil boost {$target}: " . $svc->getLastError());
                }
            }

            if (!$svc->setUserProfile($user, $target)) {
                return self::fail('mikrotik', "Gagal mengganti profil PPPoE {$user} ke {$target}.");
            }
            return self::ok('mikrotik', $target, "Profil PPPoE {$user} → {$target}.");
        } finally {
            try { $svc->disconnect(); } catch (\Throwable) {}
        }
    }

    private function revertMikrotik(Customer $c, CustomerBoost $cb): array
    {
        $dev  = $c->mikrotikDevice;
        $user = trim((string) $c->pppoe_username);
        $target = (string) $cb->network_target;
        if (!$dev || $dev->use_radius || $user === '') {
            // Device/username berubah sejak boost → secret boost lama tidak lagi dikelola dari sini.
            return self::ok('mikrotik', $target, 'Device/username pelanggan berubah — tidak ada yang dikembalikan.', true);
        }
        $svc = new MikrotikService();
        if (!$svc->connect($dev)) return self::fail('mikrotik', 'Gagal konek ke MikroTik ' . ($dev->name ?? '') . ': ' . $svc->getLastError());
        try {
            $secret = $this->findSecret($svc, $user);
            if (!$secret) return self::ok('mikrotik', $target, "PPP secret {$user} tidak ada — tidak ada yang dikembalikan.", true);
            $current = (string) ($secret['profile'] ?? '');
            if ($current !== $target) {
                return self::ok('mikrotik', $target, "Profil PPPoE sudah {$current} — tidak diubah.", true);
            }

            $want = self::isIsolir($c)
                ? IsolirSyncService::ISOLIR_NAME
                : (trim((string) ($c->package?->mikrotik_profile ?? '')) ?: 'default');
            // Set profil saja (status disabled secret dibiarkan apa adanya), lalu putus sesi.
            $r = $svc->runCommand('/ppp/secret/set', ['.id' => $secret['.id'], 'profile' => $want]);
            if (!$r['ok']) return self::fail('mikrotik', "Gagal mengembalikan profil {$user} ke {$want}: " . $r['error']);
            $svc->kickActiveSession($user);
            return self::ok('mikrotik', $target, "Profil PPPoE {$user} dikembalikan ke {$want}.");
        } finally {
            try { $svc->disconnect(); } catch (\Throwable) {}
        }
    }

    // ── Hasil ────────────────────────────────────────────────────────────────

    public static function ok(string $mode, ?string $target, string $message, bool $skipped = false): array
    {
        return ['ok' => true, 'mode' => $mode, 'target' => $target, 'message' => $message, 'skipped' => $skipped];
    }

    public static function fail(string $mode, string $message): array
    {
        return ['ok' => false, 'mode' => $mode, 'target' => null, 'message' => $message, 'skipped' => false];
    }
}
