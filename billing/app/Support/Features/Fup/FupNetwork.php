<?php

namespace App\Support\Features\Fup;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Services\IsolirSyncService;
use App\Services\MikrotikService;
use App\Services\RadiusService;
use App\Support\Features\BoostNetwork;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FUP & NIGHT BOOST — penerapan kecepatan ke jaringan. Mode & aturan keamanan mengikuti BoostNetwork
 * (di-resolve lewat container supaya tes bisa menggantinya dengan tiruan):
 *  - static   : Simple Queue MikroTik (nama = ID pelanggan) → max-limit FUP; revert = queue PAKET SAAT INI.
 *               Address-list (isolir) TIDAK pernah disentuh.
 *  - radius   : group "<group paket>-FUP<paket>" / "-NGT<paket>" (salinan radgroupreply group paket dengan
 *               Mikrotik-Rate-Limit FUP) lalu putus sesi. Hanya dipasang bila group saat ini = group paket
 *               (atau group FUP sendiri) → tidak pernah menimpa ISOLIR / group Speed Boost.
 *  - mikrotik : PPPoE lokal → profil "<profil paket>-FUP<paket>" / "-NGT<paket>" (dibuat/disegarkan menyalin
 *               profil paket). Hanya mengganti field profile secret (status disabled tidak disentuh).
 *
 * Revert radius/mikrotik COMPARE-AND-SWAP: hanya dikembalikan bila group/profil saat ini MASIH target FUP;
 * dikembalikan ke group/profil paket TERKINI atau ISOLIR bila pelanggan diisolir → tidak mungkin membuka isolir.
 *
 * Hasil: ['ok' => bool, 'mode' => string, 'target' => ?string, 'message' => string, 'skipped' => bool]
 */
class FupNetwork
{
    public const KINDS = ['throttle' => 'FUP', 'night' => 'NGT'];

    /** Nol-kan burst/limit-at warisan paket supaya tidak bentrok dengan max-limit FUP. */
    private const QUEUE_RESET = ['burst-limit' => '0/0', 'burst-threshold' => '0/0', 'burst-time' => '0s/0s', 'limit-at' => '0/0'];

    /** Atribut profil paket yang disalin ke profil FUP (pool, DNS, address-list, dst.). */
    private const PROFILE_COPY = ['local-address', 'remote-address', 'dns-server', 'only-one', 'address-list', 'parent-queue'];

    /** 'static' | 'radius' | 'mikrotik' | '' (tidak didukung). Sama dengan Speed Boost. */
    public function mode(Customer $c): string
    {
        if (BoostNetwork::isStatic($c)) return $c->ip_address ? 'static' : '';
        if (empty($c->pppoe_username)) return '';
        $dev = $c->mikrotikDevice;
        if ($dev && !$dev->use_radius) return 'mikrotik';
        if (app(RadiusService::class)->appliesTo($c)) return 'radius';
        return '';
    }

    public static function suffix(string $kind, int $packageId): string
    {
        return '-' . (self::KINDS[$kind] ?? 'FUP') . $packageId;
    }

    public static function radiusGroupName(string $packageGroup, string $kind, int $packageId): string
    {
        $name = $packageGroup . self::suffix($kind, $packageId);
        return strlen($name) <= 64 ? $name : ltrim(self::suffix($kind, $packageId), '-') . '-' . substr(md5($packageGroup), 0, 16);
    }

    /** Group/profil buatan FUP? (akhiran -FUP<id> / -NGT<id>, atau bentuk pendek md5). */
    public static function isOwnName(?string $name): bool
    {
        return (bool) preg_match('/(^|-)(FUP|NGT)\d+(-[0-9a-f]{16})?$/', (string) $name);
    }

    // ── Terapkan ─────────────────────────────────────────────────────────────

    /** Pasang kecepatan $rate ("up/down") untuk $kind (throttle|night). $c = data pelanggan terbaru. */
    public function apply(Customer $c, string $kind, string $rate): array
    {
        $c->loadMissing(['package', 'mikrotikDevice']);
        $mode = $this->mode($c);
        if (BoostNetwork::isIsolir($c)) return self::fail($mode, 'Pelanggan sedang isolir/nonaktif — FUP tidak diterapkan.');
        if ($rate === '') return self::fail($mode, 'Kecepatan FUP belum diatur.');
        if (!$c->package_id) return self::fail($mode, 'Pelanggan belum memiliki paket.');
        try {
            return match ($mode) {
                'static'   => $this->applyStatic($c, $rate),
                'radius'   => $this->applyRadius($c, $kind, $rate),
                'mikrotik' => $this->applyMikrotik($c, $kind, $rate),
                default    => self::fail($mode, 'Tipe koneksi pelanggan belum didukung FUP.'),
            };
        } catch (\Throwable $e) {
            Log::warning("[FUP] apply cust={$c->id} {$kind}: " . $e->getMessage());
            return self::fail($mode, 'Error jaringan: ' . $e->getMessage());
        }
    }

    /** Kembalikan ke kecepatan PAKET SAAT INI (compare-and-swap). Tidak pernah membuka isolir. */
    public function revert(Customer $c, string $mode, ?string $target): array
    {
        $c->loadMissing(['package', 'mikrotikDevice']);
        try {
            return match ($mode) {
                'static'   => $this->revertStatic($c, $target),
                'radius'   => $this->revertRadius($c, (string) $target),
                'mikrotik' => $this->revertMikrotik($c, (string) $target),
                default    => self::ok($mode, $target, 'Tidak ada perubahan jaringan untuk dikembalikan.', true),
            };
        } catch (\Throwable $e) {
            Log::warning("[FUP] revert cust={$c->id}: " . $e->getMessage());
            return self::fail($mode, 'Error jaringan: ' . $e->getMessage());
        }
    }

    /**
     * Apakah target FUP masih terpasang? true/false bila bisa dicek murah (radius), null = tidak diketahui
     * (static/mikrotik — tidak dicek tiap run supaya tidak konek ke router terus-menerus).
     */
    public function stillApplied(Customer $c, string $mode, ?string $target): ?bool
    {
        if ($mode !== 'radius') return null;
        try {
            $radius = app(RadiusService::class);
            $user = trim((string) $c->pppoe_username);
            if ($user === '' || !$radius->enabled()) return false;
            return $this->radiusUserGroup($radius->connection(), $user) === $target;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Static IP: Simple Queue ──────────────────────────────────────────────

    private function queueName(Customer $c): string
    {
        return $c->customer_id ?: ('static-' . $c->id);
    }

    private function pushQueue(Customer $c, string $maxLimit, array $opts): array
    {
        $name = $this->queueName($c);
        $devices = $c->mikrotikDevice ? collect([$c->mikrotikDevice]) : MikrotikDevice::where('is_active', true)->get();
        $ok = false; $errors = [];
        foreach ($devices as $dev) {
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

    private function applyStatic(Customer $c, string $rate): array
    {
        [$ok, $err] = $this->pushQueue($c, $rate, self::QUEUE_RESET);
        return $ok
            ? self::ok('static', $this->queueName($c), 'Simple Queue ' . $this->queueName($c) . ' → ' . $rate)
            : self::fail('static', 'Gagal menerapkan Simple Queue' . ($err ? " ({$err})" : '') . '.');
    }

    private function revertStatic(Customer $c, ?string $target): array
    {
        if (!$c->ip_address || !BoostNetwork::isStatic($c)) return self::ok('static', $target, 'IP statis sudah tidak ada — tidak ada yang dikembalikan.', true);
        if (!$c->package) return self::fail('static', 'Pelanggan tidak memiliki paket — queue tidak bisa dikembalikan.');
        $qd = MikrotikService::buildQueueDataForPackage($c->package);
        if (in_array($qd['max_limit'], ['', '0/0'], true)) {
            return self::fail('static', 'Kecepatan paket ' . $c->package->name . ' tidak terbaca — queue tidak dikembalikan.');
        }
        [$ok, $err] = $this->pushQueue($c, $qd['max_limit'], array_merge(self::QUEUE_RESET, $qd['opts']));
        return $ok
            ? self::ok('static', $target, 'Simple Queue dikembalikan ke paket ' . $c->package->name . ' (' . $qd['max_limit'] . ').')
            : self::fail('static', 'Gagal mengembalikan Simple Queue' . ($err ? " ({$err})" : '') . '.');
    }

    // ── RADIUS ───────────────────────────────────────────────────────────────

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

    private function applyRadius(Customer $c, string $kind, string $rate): array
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
        // Hanya dari group paket (atau group FUP sendiri) — ISOLIR, group Speed Boost, dll. tidak ditimpa.
        if ($current !== null && $current !== $pkgGroup && !self::isOwnName($current)) {
            return self::fail('radius', "Group RADIUS pelanggan sedang {$current} (bukan group paket) — FUP tidak diterapkan.");
        }

        $group = self::radiusGroupName($pkgGroup, $kind, (int) $c->package_id);
        $desired = [];
        foreach ($conn->table('radgroupreply')->where('groupname', $pkgGroup)->orderBy('id')->get(['attribute', 'op', 'value']) as $row) {
            if (strcasecmp((string) $row->attribute, 'Mikrotik-Rate-Limit') === 0) continue;
            $desired[(string) $row->attribute] ??= ['op' => $row->op ?: ':=', 'value' => (string) $row->value];
        }
        $desired['Mikrotik-Rate-Limit'] = ['op' => ':=', 'value' => $rate];
        $this->syncGroupReply($conn, $group, $desired);

        if ($current !== $group) {
            $radius->setUserGroup($user, $group);
            if ($this->radiusUserGroup($conn, $user) !== $group) {
                return self::fail('radius', 'Gagal memindahkan group RADIUS pelanggan.');
            }
        }
        try { $radius->disconnectUser($user, $c); } catch (\Throwable) {}
        return self::ok('radius', $group, "Group RADIUS {$user} → {$group} ({$rate}).");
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

    private function revertRadius(Customer $c, string $target): array
    {
        $radius = app(RadiusService::class);
        $user = trim((string) $c->pppoe_username);
        if ($user === '' || !$radius->enabled()) {
            return self::ok('radius', $target, 'RADIUS nonaktif / username kosong — tidak ada yang dikembalikan.', true);
        }
        $conn = $radius->connection();
        $current = $this->radiusUserGroup($conn, $user);
        if ($current !== $target) {
            // Sudah diganti proses lain (isolir / ubah paket / sinkron / Speed Boost) → jangan ditimpa.
            return self::ok('radius', $target, 'Group RADIUS sudah ' . ($current ?? '-') . ' — tidak diubah.', true);
        }

        // Group paket TERKINI (atau ISOLIR bila pelanggan sedang isolir/nonaktif).
        $radius->syncCustomer($c);
        if ($this->radiusUserGroup($conn, $user) === $target) {
            if (BoostNetwork::isIsolir($c)) {
                $want = RadiusService::ISOLIR_GROUP;
            } else {
                [$want, $profile] = $this->radiusPackageGroup($radius, $c);
                if ($want !== '') $this->radiusCall($radius, 'ensureGroupReply', [$conn, $want, $profile]);
            }
            if ($want !== '') $radius->setUserGroup($user, $want);
        }
        $now = $this->radiusUserGroup($conn, $user);
        if ($now === $target) return self::fail('radius', 'Tidak bisa menentukan group paket saat ini — group FUP belum dilepas.');

        try { $radius->disconnectUser($user, $c); } catch (\Throwable) {}
        return self::ok('radius', $target, "Group RADIUS {$user} dikembalikan ke " . ($now ?? '-') . '.');
    }

    // ── MikroTik lokal: profil PPPoE ─────────────────────────────────────────

    private function findSecret(MikrotikService $svc, string $user): ?array
    {
        $r = $svc->runCommand('/ppp/secret/print', ['?name=' . $user]);
        if (!$r['ok']) throw new \RuntimeException('Gagal membaca PPP secret: ' . $r['error']);
        foreach ($r['rows'] as $row) {
            if (is_array($row) && ($row['name'] ?? null) === $user) return $row;
        }
        return null;
    }

    private function applyMikrotik(Customer $c, string $kind, string $rate): array
    {
        $dev  = $c->mikrotikDevice;
        $user = trim((string) $c->pppoe_username);
        $svc  = new MikrotikService();
        if (!$svc->connect($dev)) return self::fail('mikrotik', 'Gagal konek ke MikroTik ' . ($dev->name ?? '') . ': ' . $svc->getLastError());
        try {
            $secret = $this->findSecret($svc, $user);
            if (!$secret) return self::fail('mikrotik', "PPP secret {$user} tidak ditemukan di MikroTik.");
            $current = (string) ($secret['profile'] ?? '');
            if (in_array(strtolower((string) ($secret['disabled'] ?? 'false')), ['true', 'yes'], true)) {
                return self::fail('mikrotik', "PPP secret {$user} sedang disabled — FUP tidak diterapkan.");
            }
            $pkgProfile = trim((string) ($c->package?->mikrotik_profile ?? '')) ?: 'default';
            if (IsolirSyncService::isIsolirName($current) || ($current !== $pkgProfile && !self::isOwnName($current))) {
                return self::fail('mikrotik', "Profil PPPoE pelanggan sedang {$current} (bukan profil paket) — FUP tidak diterapkan.");
            }

            $target = $pkgProfile . self::suffix($kind, (int) $c->package_id);
            $src = $svc->getProfileByName($pkgProfile) ?? [];
            $extra = [];
            foreach (self::PROFILE_COPY as $k) {
                if (isset($src[$k]) && trim((string) $src[$k]) !== '') $extra[$k] = (string) $src[$k];
            }
            $extra['comment'] = ($kind === 'night' ? 'Night Boost ' : 'FUP ') . ($c->package?->name ?? '');
            if (!$svc->updateProfile($target, $rate, $extra)) {
                return self::fail('mikrotik', "Gagal membuat profil {$target}: " . $svc->getLastError());
            }
            if ($current !== $target) {
                // Ganti profile saja (status disabled secret tidak disentuh), lalu putus sesi.
                $r = $svc->runCommand('/ppp/secret/set', ['.id' => $secret['.id'], 'profile' => $target]);
                if (!$r['ok']) return self::fail('mikrotik', "Gagal mengganti profil PPPoE {$user} ke {$target}: " . $r['error']);
            }
            $svc->kickActiveSession($user);
            return self::ok('mikrotik', $target, "Profil PPPoE {$user} → {$target}.");
        } finally {
            try { $svc->disconnect(); } catch (\Throwable) {}
        }
    }

    private function revertMikrotik(Customer $c, string $target): array
    {
        $dev  = $c->mikrotikDevice;
        $user = trim((string) $c->pppoe_username);
        if (!$dev || $dev->use_radius || $user === '') {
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
            $want = BoostNetwork::isIsolir($c)
                ? IsolirSyncService::ISOLIR_NAME
                : (trim((string) ($c->package?->mikrotik_profile ?? '')) ?: 'default');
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
