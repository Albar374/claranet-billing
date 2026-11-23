<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * RadiusService — jembatan aplikasi billing ke server RADIUS (FreeRADIUS + daloRADIUS).
 *
 * Konfigurasi koneksi disimpan di Setting grup "radius" (bisa diatur lewat menu
 * RADIUS › Koneksi Server), lalu ditimpakan ke koneksi database "radius" saat
 * runtime. Semua akses tabel RADIUS (radcheck, radgroupreply, nas, radacct, dst)
 * lewat service ini supaya satu pintu & konsisten dengan pola service lain di app.
 *
 * Skema standar FreeRADIUS:
 *  - radcheck       : atribut cek per-user (Cleartext-Password, Auth-Type, dll) → "Secret/User"
 *  - radreply       : atribut balasan per-user (override)
 *  - radusergroup   : map username → groupname (+ priority)              → user masuk profile
 *  - radgroupcheck  : atribut cek per-group
 *  - radgroupreply  : atribut balasan per-group (Mikrotik-Rate-Limit, Framed-Pool) → "Profile"
 *  - nas            : daftar NAS/router yang boleh autentikasi (+ shared secret)
 *  - radippool      : IP pool untuk Framed-Pool                          → "IP Pool"
 *  - radacct        : log accounting (sesi online, usage)                → monitoring
 */
class RadiusService
{
    /** Grup Setting tempat konfigurasi koneksi disimpan. */
    public const SETTING_GROUP = 'radius';

    /** Baris radacct terbuka yang tak di-update lebih lama dari ini = "sesi hantu" (bukan online). */
    public const SESSION_STALE_MINUTES = 15;

    private bool $configured = false;

    /** Cache group yang radgroupreply-nya sudah dipastikan di request ini (hindari tulis berulang). */
    private array $ensuredGroups = [];

    /**
     * Konfigurasi koneksi "radius" dari Setting (host, port, db, user, pass).
     * Idempotent — hanya menimpa config sekali per request.
     */
    public function boot(): void
    {
        if ($this->configured) return;

        $cfg = $this->config();
        Config::set('database.connections.radius', array_merge(
            Config::get('database.connections.radius', []),
            [
                'driver'   => 'mysql',
                'host'     => $cfg['host'],
                'port'     => $cfg['port'],
                'database' => $cfg['database'],
                'username' => $cfg['username'],
                'password' => $cfg['password'],
            ]
        ));
        // Buang koneksi lama supaya kredensial baru dipakai.
        DB::purge('radius');
        $this->configured = true;
    }

    /** Ambil konfigurasi koneksi tersimpan (fallback ke env/default). */
    public function config(): array
    {
        return [
            'host'     => Setting::get('radius_db_host', config('database.connections.radius.host', '127.0.0.1')),
            'port'     => Setting::get('radius_db_port', config('database.connections.radius.port', '3306')),
            'database' => Setting::get('radius_db_name', config('database.connections.radius.database', 'radius')),
            'username' => Setting::get('radius_db_user', config('database.connections.radius.username', 'root')),
            'password' => Setting::get('radius_db_pass', config('database.connections.radius.password', '')),
            'enabled'  => (string) Setting::get('radius_enabled', '0') === '1',
        ];
    }

    /** Apakah integrasi RADIUS diaktifkan admin. */
    public function enabled(): bool
    {
        return (string) Setting::get('radius_enabled', '0') === '1';
    }

    /**
     * Daftar nama group/profile yang ada di server RADIUS (radgroupreply.groupname).
     * Dipakai untuk menandai paket "ada RADIUS-nya" di dropdown pelanggan/tiket.
     * Cached 60 detik & fail-safe: RADIUS nonaktif / server mati → array kosong
     * (tak menggagalkan render form).
     *
     * @return string[]
     */
    public function groupNames(): array
    {
        if (!$this->enabled()) return [];
        return Cache::remember('radius.group_names', 60, function () {
            try {
                return $this->connection()->table('radgroupreply')
                    ->select('groupname')->distinct()->pluck('groupname')->all();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    /** Apakah profile paket (mikrotik_profile) terdaftar sebagai group di server RADIUS. */
    public function isRadiusProfile(?string $profile): bool
    {
        return $profile !== null && $profile !== '' && in_array($profile, $this->groupNames(), true);
    }

    /** Koneksi database ke server RADIUS (sudah dikonfigurasi dari Setting). */
    public function connection(): Connection
    {
        $this->boot();
        return DB::connection('radius');
    }

    /**
     * Uji koneksi ke server RADIUS.
     * @return array{ok:bool, message:string, latency_ms?:int}
     */
    public function test(): array
    {
        try {
            $start = microtime(true);
            $this->connection()->getPdo();
            $latency = (int) round((microtime(true) - $start) * 1000);
            return ['ok' => true, 'message' => 'Koneksi berhasil.', 'latency_ms' => $latency];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $this->friendlyError($e)];
        }
    }

    /**
     * Ringkasan status untuk dashboard: jumlah baris tiap tabel inti.
     * Aman dipanggil walau tabel belum ada — nilai jadi null.
     */
    public function status(): array
    {
        // Cache singkat: buka ulang halaman jadi instan & query hanya jalan sekali
        // per 20 detik. HANYA cache saat sukses supaya server yang baru pulih tak
        // ketahan status gagal yang basi (saat gagal konek cuma rugi ~3s timeout).
        $cached = Cache::get('radius.status');
        if (is_array($cached)) return $cached;

        $out = $this->computeStatus();
        if (!empty($out['ok'])) {
            Cache::put('radius.status', $out, 20);
        }
        return $out;
    }

    private function computeStatus(): array
    {
        $out = ['ok' => false, 'message' => '', 'counts' => []];
        try {
            $conn = $this->connection();
            $conn->getPdo();
            $out['ok'] = true;
            // Hanya hitung tabel kecil yang BENAR-BENAR ditampilkan di kartu status
            // (radcheck, radgroupreply). radacct SENGAJA tidak di-COUNT(*) penuh:
            // di server produksi jutaan baris → full scan bikin halaman lama dibuka.
            foreach (['radcheck', 'radgroupreply'] as $t) {
                try {
                    $out['counts'][$t] = (int) $conn->table($t)->count();
                } catch (\Throwable $e) {
                    $out['counts'][$t] = null; // tabel belum ada
                }
            }
            // Sesi aktif (accounting belum di-stop). DISTINCT username supaya ghost-session
            // (baris terbuka ganda untuk user sama — Accounting-Stop hilang) tidak menggandakan hitungan.
            try {
                $out['counts']['online'] = (int) $this->freshOpen($conn->table('radacct')->whereNull('acctstoptime'))->distinct()->count('username');
            } catch (\Throwable $e) {
                $out['counts']['online'] = null;
            }
        } catch (\Throwable $e) {
            $out['message'] = $this->friendlyError($e);
        }
        return $out;
    }

    /**
     * Snapshot LENGKAP data RADIUS untuk SATU username (dipakai card "Radius" di
     * halaman detail pelanggan). Mengumpulkan: atribut radcheck/radreply, group +
     * rate-limit/pool dari radgroupreply, sesi online sekarang & riwayat dari
     * radacct, plus info NAS (dari tabel nas berdasar nasipaddress sesi).
     *
     * AMAN: server mati / tabel belum ada tidak melempar — kembalikan ['ok'=>false]
     * dengan pesan ramah. Tiap bagian di-try/catch sendiri supaya 1 tabel hilang
     * tak menghilangkan bagian lain.
     *
     * @return array{ok:bool, enabled:bool, message:string, ...}
     */
    public function customerSnapshot(?string $username): array
    {
        $user = trim((string) $username);
        $out  = [
            'ok' => false, 'enabled' => $this->enabled(), 'message' => '', 'username' => $user,
            'check' => [], 'reply' => [], 'groups' => [], 'groupreplies' => [],
            'online' => false, 'session' => null, 'history' => [], 'nas' => null,
            'monthly' => [],
        ];
        if (!$out['enabled']) { $out['message'] = 'Integrasi RADIUS belum diaktifkan.'; return $out; }
        if ($user === '')     { $out['message'] = 'Pelanggan ini bukan PPPoE (tidak ada username).'; return $out; }

        try {
            $conn = $this->connection();
            $conn->getPdo();
            $out['ok'] = true;

            $safe = function (callable $cb, $default = []) {
                try { return $cb(); } catch (\Throwable $e) { return $default; }
            };

            // Atribut per-user
            $out['check'] = $safe(fn () => $conn->table('radcheck')->where('username', $user)
                ->get(['attribute', 'op', 'value'])->all());
            $out['reply'] = $safe(fn () => $conn->table('radreply')->where('username', $user)
                ->get(['attribute', 'op', 'value'])->all());

            // Group(s) + atribut balasan group (rate-limit / pool)
            $groups = $safe(fn () => $conn->table('radusergroup')->where('username', $user)
                ->orderBy('priority')->get(['groupname', 'priority'])->all());
            $out['groups'] = $groups;
            $groupNames = array_values(array_filter(array_map(fn ($g) => $g->groupname ?? null, $groups)));
            if ($groupNames) {
                $out['groupreplies'] = $safe(fn () => $conn->table('radgroupreply')
                    ->whereIn('groupname', $groupNames)
                    ->get(['groupname', 'attribute', 'op', 'value'])->all());
            }

            // Sesi: 1 online + riwayat terakhir.
            // "Online" HANYA bila baris terbuka (acctstoptime null) dan MASIH SEGAR —
            // acctupdatetime/acctstarttime dalam jendela STALE_MINUTES. Baris terbuka
            // yang basi = "sesi hantu" (Accounting-Stop hilang / uniqueid berubah saat
            // re-auth) → jangan dihitung online.
            $cols = ['radacctid', 'acctsessionid', 'nasipaddress', 'framedipaddress',
                'callingstationid', 'calledstationid', 'acctstarttime', 'acctstoptime',
                'acctsessiontime', 'acctinputoctets', 'acctoutputoctets', 'acctupdatetime',
                'acctterminatecause', 'framedprotocol', 'servicetype'];
            // Sesi aktif = baris TERBUKA dengan acctstarttime TERBARU untuk user ini.
            // Baris terbuka yang start-nya lebih lama = "sesi hantu" (tersupersede oleh
            // sesi baru, tapi Accounting-Stop-nya hilang). Catatan: acctupdatetime TIDAK
            // dipakai — sesi aktif yang 0 byte / belum kirim Interim bisa punya update
            // basi walau nyata-nyata online (bug lama), sedangkan ghost justru kadang
            // masih menerima interim.
            $online = $safe(fn () => $this->freshOpen($conn->table('radacct')->where('username', $user)
                ->whereNull('acctstoptime'))
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')->first($cols), null);
            $out['session'] = $online;
            $out['online']  = $online !== null;
            $activeId = $online->radacctid ?? null;

            // Riwayat: baris terbuka yang BUKAN sesi aktif terbaru = ghost → tandai basi.
            $out['history'] = $safe(fn () => $conn->table('radacct')->where('username', $user)
                ->orderByDesc('acctstarttime')->limit(10)->get($cols)
                ->each(fn ($r) => $r->is_stale = (empty($r->acctstoptime) && $activeId !== null && $r->radacctid != $activeId))
                ->all());

            // Rekap pemakaian per BULAN (semua riwayat): total download (acctoutputoctets)
            // & upload (acctinputoctets) di-SUM per bulan acctstarttime, urut terbaru dulu.
            $out['monthly'] = $safe(fn () => $conn->table('radacct')->where('username', $user)
                ->selectRaw("DATE_FORMAT(acctstarttime, '%Y-%m') AS ym,
                    SUM(acctoutputoctets) AS download, SUM(acctinputoctets) AS upload,
                    COUNT(*) AS sessions")
                ->whereNotNull('acctstarttime')
                ->groupBy('ym')->orderByDesc('ym')->get()->all());

            // NAS dari IP sesi (online kalau ada, kalau tidak dari riwayat terbaru)
            $nasIp = $online->nasipaddress ?? ($out['history'][0]->nasipaddress ?? null);
            if ($nasIp) {
                $out['nas'] = $safe(fn () => $conn->table('nas')->where('nasname', $nasIp)
                    ->first(['nasname', 'shortname', 'type', 'ports', 'description']), null);
                $out['nas_ip'] = $nasIp;
            }
        } catch (\Throwable $e) {
            $out['ok'] = false;
            $out['message'] = $this->friendlyError($e);
        }
        return $out;
    }

    /** Format durasi detik → string ringkas ala MikroTik uptime (mis. "5j 12m", "3h 1j"). */
    private function fmtUptime(int $s): string
    {
        if ($s <= 0) return '0d';
        $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600);
        $m = intdiv($s % 3600, 60); $sec = $s % 60;
        $o = []; if ($d) $o[] = $d . 'h'; if ($h) $o[] = $h . 'j';
        if ($m) $o[] = $m . 'm'; if (!$d && !$h) $o[] = $sec . 'd';
        return implode(' ', $o);
    }

    /**
     * Terapkan filter KESEGARAN ke query radacct baris terbuka (acctstoptime NULL):
     * hanya sesi yang acctupdatetime — atau acctstarttime bila interim belum masuk —
     * masih dalam jendela SESSION_STALE_MINUTES yang dihitung benar-benar ONLINE.
     * Pakai NOW() sisi DB RADIUS agar kebal selisih jam server billing vs RADIUS.
     * Baris terbuka yang lebih basi = sesi hantu (Accounting-Stop hilang) → bukan online.
     */
    public function freshOpen(\Illuminate\Database\Query\Builder $query): \Illuminate\Database\Query\Builder
    {
        return $query->whereRaw(
            'COALESCE(acctupdatetime, acctstarttime) >= DATE_SUB(NOW(), INTERVAL ? MINUTE)',
            [self::SESSION_STALE_MINUTES]
        );
    }

    /**
     * Sesi ONLINE sekarang dari radacct untuk daftar username (dipakai "Cek Online"
     * massal). Kembalikan map [username => ['address','uptime','caller']] hanya untuk
     * yang punya sesi terbuka. Sesi aktif = baris terbuka acctstarttime TERBARU per
     * user (abaikan ghost lama). $usernames kosong = ambil SEMUA sesi terbuka.
     * SILENT-FAIL (server mati → map kosong).
     */
    public function onlineSessions(array $usernames = []): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        $users = array_values(array_unique(array_filter(array_map(fn ($u) => trim((string) $u), $usernames))));
        try {
            $conn = $this->connection();
            $q = $this->freshOpen($conn->table('radacct')->whereNull('acctstoptime'));
            if ($users) $q->whereIn('username', $users);
            $rows = $q->orderBy('username')->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->get(['username', 'framedipaddress', 'callingstationid', 'acctstarttime', 'acctsessiontime']);
            foreach ($rows as $r) {
                $u = $r->username;
                if ($u === null || $u === '' || isset($out[$u])) continue; // ambil yg terbaru (order desc)
                $dur = ($r->acctsessiontime ?? 0) > 0
                    ? (int) $r->acctsessiontime
                    : max(0, \Carbon\Carbon::parse($r->acctstarttime)->diffInSeconds(now()));
                $out[$u] = [
                    'address' => $r->framedipaddress ?: null,
                    'uptime'  => $this->fmtUptime($dur),
                    'caller'  => $r->callingstationid ?: null,
                ];
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] onlineSessions: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Daftar username yang sedang ONLINE (sesi radacct terbuka & segar) — satu query
     * ringan (DISTINCT username) untuk status massal Peta Jaringan.
     * Beda dengan onlineSessions(): mengembalikan NULL bila RADIUS nonaktif / server
     * gagal, sehingga pemanggil bisa membedakan "tak ada yang online" vs "tak tersedia".
     *
     * @return string[]|null
     */
    public function activeUsernames(): ?array
    {
        if (!$this->enabled()) return null;
        try {
            return $this->freshOpen($this->connection()->table('radacct')->whereNull('acctstoptime'))
                ->distinct()->pluck('username')
                ->filter(fn ($u) => $u !== null && $u !== '')
                ->map(fn ($u) => (string) $u)->values()->all();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] activeUsernames: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Status PPPoE 1 user dari radacct (dipakai card status tiket/teknisi).
     * @return array{available:bool, online:bool, address?:?string, uptime?:string,
     *   caller?:?string, last_logged_out?:?string, last_disconnect_reason?:?string}
     * available=false berarti RADIUS off / server error → pemanggil boleh fallback MikroTik.
     */
    public function userStatus(?string $username): array
    {
        $res  = ['available' => false, 'online' => false];
        $user = trim((string) $username);
        if (!$this->enabled() || $user === '') return $res;
        try {
            $conn = $this->connection();
            $res['available'] = true;
            $open = $this->freshOpen($conn->table('radacct')->where('username', $user)->whereNull('acctstoptime'))
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->first(['framedipaddress', 'callingstationid', 'acctstarttime', 'acctsessiontime', 'nasipaddress']);
            if ($open) {
                $dur = ($open->acctsessiontime ?? 0) > 0
                    ? (int) $open->acctsessiontime
                    : max(0, \Carbon\Carbon::parse($open->acctstarttime)->diffInSeconds(now()));
                $res['online']  = true;
                $res['address'] = $open->framedipaddress ?: null;
                $res['uptime']  = $this->fmtUptime($dur);
                $res['caller']  = $open->callingstationid ?: null;
                // NAS (MikroTik yang jadi RADIUS client) — nama bila terdaftar, fallback IP.
                $res['nas_ip']  = $open->nasipaddress ?: null;
                $res['nas']     = $open->nasipaddress ? ($this->nasName($open->nasipaddress) ?: $open->nasipaddress) : null;
            } else {
                $last = $conn->table('radacct')->where('username', $user)->whereNotNull('acctstoptime')
                    ->orderByDesc('acctstoptime')->first(['acctstoptime', 'acctterminatecause']);
                if ($last) {
                    $res['last_logged_out']        = $last->acctstoptime;
                    $res['last_disconnect_reason'] = $last->acctterminatecause;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] userStatus: ' . $e->getMessage());
            $res['available'] = false; // biar pemanggil fallback ke MikroTik
        }
        return $res;
    }

    /**
     * Pemakaian LIVE 1 pelanggan dari RADIUS accounting (radacct) — untuk app Android
     * (status online + download/upload), pengganti query langsung ke MikroTik.
     *   - bytes_in  = acctinputoctets  (byte yang DITERIMA NAS dari user = UPLOAD user)
     *   - bytes_out = acctoutputoctets (byte yang DIKIRIM NAS ke user   = DOWNLOAD user)
     * CATATAN: octets 0 sampai NAS kirim Interim-Update pertama (≤5 menit) walau online —
     * uptime tetap dihitung live dari acctstarttime. `available=false` → pemanggil fallback
     * ke MikroTik (RADIUS mati / off / error).
     */
    public function liveUsage(?string $username): array
    {
        $res  = ['available' => false, 'online' => false];
        $user = trim((string) $username);
        if (!$this->enabled() || $user === '') return $res;
        try {
            $conn = $this->connection();
            $res['available'] = true;
            // Sesi aktif = baris TERBUKA dengan start terbaru (hindari sesi hantu).
            $open = $this->freshOpen($conn->table('radacct')->where('username', $user)->whereNull('acctstoptime'))
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->first(['framedipaddress', 'callingstationid', 'acctstarttime',
                    'acctsessiontime', 'acctinputoctets', 'acctoutputoctets', 'nasipaddress']);
            if ($open) {
                $dur = ($open->acctsessiontime ?? 0) > 0
                    ? (int) $open->acctsessiontime
                    : max(0, \Carbon\Carbon::parse($open->acctstarttime)->diffInSeconds(now()));
                $res['online']         = true;
                $res['bytes_in']       = (int) ($open->acctinputoctets  ?? 0);
                $res['bytes_out']      = (int) ($open->acctoutputoctets ?? 0);
                $res['uptime_seconds'] = $dur;
                $res['uptime']         = $this->fmtUptime($dur);
                $res['address']        = $open->framedipaddress ?: null;
                $res['caller']         = $open->callingstationid ?: null;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] liveUsage: ' . $e->getMessage());
            $res['available'] = false; // biar pemanggil fallback ke MikroTik
        }
        return $res;
    }

    /**
     * DUAL-WRITE LIVE: tulis/segarkan secret 1 pelanggan ke RADIUS sesuai paket.
     *  - radcheck      : Cleartext-Password (upsert)
     *  - radusergroup  : groupname = package.mikrotik_profile (ganti bila beda)
     *  - userinfo      : best-effort (agar tampil di UI daloRADIUS)
     * Hanya untuk pelanggan PPPoE (punya username & password). Idempotent &
     * SILENT-FAIL (tak melempar exception → tak menggagalkan simpan pelanggan).
     */
    public function syncCustomer(\App\Models\Customer $customer): void
    {
        if (!$this->enabled()) return;
        // Reseller KINI juga pakai RADIUS (group ber-scope @r<id> via groupAndProfileFor).

        $user = trim((string) $customer->pppoe_username);
        $pass = (string) $customer->pppoe_password;
        if ($user === '' || $pass === '') return; // bukan PPPoE / belum lengkap

        // PENTING: bila pelanggan SEDANG isolir / off (sementara/permanen), group HARUS
        // tetap ISOLIR — jangan dikembalikan ke group paket saat edit/sync.
        $isIsolir = $customer->service_status === 'isolir'
            || in_array($customer->status, ['suspended', 'temporarily_off', 'off_sementara', 'inactive'], true);

        $this->provision($user, $pass, $customer->package_id, $customer->reseller_id,
            $customer->getConnectionName() ?: 'mysql', $isIsolir, 'cust=' . $customer->id);
    }

    /**
     * Tulis secret PPPoE ke RADIUS (radcheck + radgroupreply + radusergroup) langsung dari
     * data mentah — dipakai syncCustomer DAN saat Aktivasi Layanan tiket (pelanggan belum
     * terbentuk, tapi secret harus sudah ada di RADIUS). Idempoten (upsert TEPAT 1 baris).
     */
    public function provision(string $user, string $pass, ?int $packageId, ?int $resellerId,
        string $dbc = 'mysql', bool $isolir = false, string $logTag = ''): void
    {
        if (!$this->enabled()) return;
        $user = trim($user);
        if ($user === '' || $pass === '') return;

        try {
            $conn = $this->connection();

            [$group, $profile] = $this->resolveGroupProfile($dbc ?: 'mysql', $packageId, $resellerId);
            if ($isolir) { $group = self::ISOLIR_GROUP; $profile = null; }

            // 1) radcheck (Cleartext-Password) — TEPAT 1 baris
            $this->upsertSingle($conn, 'radcheck',
                ['username' => $user, 'attribute' => 'Cleartext-Password'],
                ['op' => ':=', 'value' => $pass]);

            // 2) radgroupreply (rate-limit + Framed-Pool) + radusergroup — TEPAT 1 baris
            if ($group !== '') {
                if ($group !== self::ISOLIR_GROUP) $this->ensureGroupReply($conn, $group, $profile);
                $this->upsertSingle($conn, 'radusergroup',
                    ['username' => $user],
                    ['groupname' => $group, 'priority' => 1]);
            }

            // 3) userinfo (best-effort) — tampil di UI daloRADIUS
            try {
                $schema = $conn->getSchemaBuilder();
                if ($schema->hasTable('userinfo') && !$conn->table('userinfo')->where('username', $user)->exists()) {
                    $row = ['username' => $user];
                    if ($schema->hasColumn('userinfo', 'creationdate')) $row['creationdate'] = now()->format('Y-m-d H:i:s');
                    if ($schema->hasColumn('userinfo', 'creationby'))   $row['creationby']   = 'billing-live';
                    $conn->table('userinfo')->insert($row);
                }
            } catch (\Throwable $e) { /* userinfo opsional */ }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] provision gagal ' . $logTag . ' user=' . $user . ': ' . $e->getMessage());
        }
    }

    /**
     * Group RADIUS kanonik + PppoeProfile untuk 1 pelanggan.
     *
     * Group DI-SCOPE per reseller supaya profil reseller (pool sendiri) TIDAK menimpa
     * group admin yang bernama sama — akar bug "pelanggan admin dapat Pool-Ebit".
     *   - admin  (reseller_id null) : groupname = package.mikrotik_profile
     *   - reseller                   : groupname = "<profile>@r<reseller_id>"
     * Profile di-resolve per-reseller (profil reseller dulu, fallback profil admin)
     * pada koneksi DB yang sama (hindari eager-load lintas-DB).
     *
     * @return array{0:string,1:?\App\Models\PppoeProfile}  [groupName, profile]
     */
    private function groupAndProfileFor(\App\Models\Customer $customer): array
    {
        return $this->resolveGroupProfile($customer->getConnectionName() ?: 'mysql', $customer->package_id, $customer->reseller_id);
    }

    /** Resolve [group, profile] dari (koneksi, package_id, reseller_id) — tanpa butuh model Customer. */
    private function resolveGroupProfile(string $dbc, ?int $packageId, ?int $resellerId): array
    {
        $profileName = !empty($packageId)
            ? trim((string) (\App\Models\Package::on($dbc)->where('id', $packageId)->value('mikrotik_profile') ?? ''))
            : '';
        if ($profileName === '') return ['', null];

        $rid = $resellerId;
        $profile = \App\Models\PppoeProfile::on($dbc)->where('name', $profileName)
            ->when($rid, fn ($q) => $q->where('reseller_id', $rid), fn ($q) => $q->whereNull('reseller_id'))
            ->first();
        if (!$profile && $rid) { // reseller boleh pakai profil official global sbg fallback
            $profile = \App\Models\PppoeProfile::on($dbc)->where('name', $profileName)->whereNull('reseller_id')->first();
        }

        $group = $rid ? $profileName . '@r' . $rid : $profileName;
        return [$group, $profile];
    }

    /** Pastikan radgroupreply (Mikrotik-Rate-Limit + Framed-Pool) group sesuai profile. */
    private function ensureGroupReply($conn, string $group, ?\App\Models\PppoeProfile $profile): void
    {
        if ($group === '' || !$profile) return;
        if (isset($this->ensuredGroups[$group])) return; // sudah di request ini
        $this->ensuredGroups[$group] = true;

        $this->upsertGroupReply($conn, $group, 'Mikrotik-Rate-Limit', $this->rateLimitFromProfile($profile));
        $pool = trim((string) ($profile->remote_address ?? ''));
        $poolVal = ($pool !== '' && !filter_var($pool, FILTER_VALIDATE_IP)) ? $pool : '';
        $this->upsertGroupReply($conn, $group, 'Framed-Pool', $poolVal);
    }

    /** Set TEPAT 1 baris radgroupreply (groupname,attribute) ke $value; hapus bila $value kosong. */
    private function upsertGroupReply($conn, string $group, string $attr, string $value): void
    {
        $ids = $conn->table('radgroupreply')->where('groupname', $group)->where('attribute', $attr)
            ->orderBy('id')->pluck('id');
        if ($value === '') {
            if ($ids->isNotEmpty()) $conn->table('radgroupreply')->whereIn('id', $ids->all())->delete();
            return;
        }
        if ($ids->count() > 1) $conn->table('radgroupreply')->whereIn('id', $ids->slice(1)->all())->delete();
        if ($ids->isEmpty()) {
            $conn->table('radgroupreply')->insert(['groupname' => $group, 'attribute' => $attr, 'op' => ':=', 'value' => $value]);
        } else {
            $conn->table('radgroupreply')->where('id', $ids->first())->update(['op' => ':=', 'value' => $value]);
        }
    }

    /** Susun string Mikrotik-Rate-Limit dari PppoeProfile (rate + burst bila lengkap). */
    private function rateLimitFromProfile(\App\Models\PppoeProfile $p): string
    {
        $up   = trim((string) ($p->rate_limit_up ?? ''));
        $down = trim((string) ($p->rate_limit_down ?? ''));
        if ($up === '' || $down === '') return '';
        $rate = "$up/$down";
        $bu = trim((string) ($p->burst_limit_up ?? ''));     $bd = trim((string) ($p->burst_limit_down ?? ''));
        $tu = trim((string) ($p->burst_threshold_up ?? '')); $td = trim((string) ($p->burst_threshold_down ?? ''));
        $bt = trim((string) ($p->burst_time ?? ''));
        if ($bu !== '' && $bd !== '' && $tu !== '' && $td !== '' && $bt !== '') {
            $rate .= " $bu/$bd $tu/$td $bt/$bt";
            $prio = trim((string) ($p->priority ?? ''));
            if ($prio !== '') $rate .= " $prio";
        }
        return $rate;
    }

    /**
     * RECONCILE PENUH 1 pelanggan ke RADIUS sesuai data billing TERKINI (dipakai tombol
     * "Sinkron dari Pelanggan"): password + group ber-scope reseller + radgroupreply
     * (rate/pool) + status isolir + bebaskan lease dari pool yang salah.
     *
     * @return array{action:string, group:?string, freed:bool}
     */
    public function reconcileCustomer(\App\Models\Customer $customer): array
    {
        $out = ['action' => 'skip', 'group' => null, 'freed' => false];
        if (!$this->enabled()) return $out;
        // Reseller kini juga di-reconcile ke RADIUS (group ber-scope @r<id>).

        $user = trim((string) $customer->pppoe_username);
        $pass = (string) $customer->pppoe_password;
        if ($user === '' || $pass === '') return $out;

        $conn = $this->connection();

        // 1) radcheck password
        $this->upsertSingle($conn, 'radcheck',
            ['username' => $user, 'attribute' => 'Cleartext-Password'], ['op' => ':=', 'value' => $pass]);

        // 2) isolir? (status pelanggan) → group ISOLIR; selain itu group paket ber-scope.
        $isolir = $customer->service_status === 'isolir'
            || in_array($customer->status, ['suspended', 'temporarily_off', 'off_sementara'], true);

        if ($isolir) {
            $group = self::ISOLIR_GROUP;
        } else {
            [$group, $profile] = $this->groupAndProfileFor($customer);
            if ($group !== '') $this->ensureGroupReply($conn, $group, $profile);
        }

        if ($group !== '') {
            $this->upsertSingle($conn, 'radusergroup', ['username' => $user], ['groupname' => $group, 'priority' => 1]);
            $out['group'] = $group;
        }

        // 3) perbaiki pool: bebaskan lease yang berasal dari pool ≠ Framed-Pool group ini
        if ($group !== '') {
            $expectPool = trim((string) ($conn->table('radgroupreply')->where('groupname', $group)
                ->where('attribute', 'Framed-Pool')->value('value') ?? ''));
            if ($expectPool !== '') {
                $wrong = $conn->table('radippool')->where('username', $user)
                    ->where('pool_name', '!=', $expectPool)->count();
                if ($wrong > 0) {
                    $conn->table('radippool')->where('username', $user)->where('pool_name', '!=', $expectPool)
                        ->update([
                            'username' => '', 'callingstationid' => '', 'pool_key' => '0',
                            'expiry_time' => '2000-01-01 00:00:00',   // NOT NULL di sebagian server → masa lalu
                        ]);
                    $out['freed'] = true;
                }
            }
        }

        $out['action'] = $isolir ? 'isolir' : 'sync';
        return $out;
    }

    /**
     * Pastikan TEPAT satu baris yang cocok dengan $match ada, bernilai $values.
     *
     * Mengganti pola lama "first() lalu insert" yang TIDAK atomik & tidak pernah
     * membersihkan baris kembar — itu penyebab secret dobel/triple di radcheck.
     * Di sini: kalau sudah ada >1 baris kembar, sisakan id terkecil & hapus sisanya;
     * kalau belum ada, insert satu; kalau ada satu, update nilainya. Idempotent.
     */
    private function upsertSingle(Connection $conn, string $table, array $match, array $values): void
    {
        $ids = $conn->table($table)->where($match)->orderBy('id')->pluck('id');
        if ($ids->count() > 1) {
            $conn->table($table)->whereIn('id', $ids->slice(1)->all())->delete();
        }
        if ($ids->isEmpty()) {
            $conn->table($table)->insert(array_merge($match, $values));
        } else {
            $conn->table($table)->where('id', $ids->first())->update($values);
        }
    }

    /** Nama group isolir di RADIUS (radgroupreply), setara profile "ISOLIR" MikroTik. */
    public const ISOLIR_GROUP = 'ISOLIR';

    /** Apakah pelanggan ini memakai RADIUS? (admin & reseller; gate: device use_radius). */
    public function appliesTo(\App\Models\Customer $customer): bool
    {
        if (!$this->enabled()) return false;
        if (empty($customer->pppoe_username)) return false;

        // MikroTik LAMA (use_radius=false) tetap pakai metode lama sepenuhnya (push
        // secret/profile langsung) — RADIUS TIDAK diterapkan. Hanya kecualikan bila
        // device-nya eksplisit non-radius; tanpa device dibiarkan seperti sebelumnya.
        $dev = $customer->relationLoaded('mikrotikDevice') ? $customer->mikrotikDevice : null;
        if (!$dev && !empty($customer->mikrotik_device_id)) {
            $dev = \App\Models\MikrotikDevice::on($customer->getConnectionName())->find($customer->mikrotik_device_id)
                ?: \App\Models\MikrotikDevice::find($customer->mikrotik_device_id);
        }
        if ($dev && !$dev->use_radius) return false;                // non-radius → skip RADIUS

        return true;
    }

    /**
     * ISOLIR pelanggan di RADIUS: pindah group ke ISOLIR + putus sesi aktif.
     * Hanya untuk pelanggan ADMIN PPPoE (reseller dilewati). SILENT-FAIL.
     */
    public function isolir(\App\Models\Customer $customer): void
    {
        if (!$this->appliesTo($customer)) return;
        $this->setUserGroup($customer->pppoe_username, self::ISOLIR_GROUP);
        try { $this->disconnectUser($customer->pppoe_username, $customer); } catch (\Throwable $e) {}
    }

    /** Nama Framed-Pool untuk group ISOLIR (dari radgroupreply). '' bila tak diset. */
    public function isolirPoolName(): string
    {
        if (!$this->enabled()) return '';
        try {
            return trim((string) ($this->connection()->table('radgroupreply')
                ->where('groupname', self::ISOLIR_GROUP)->where('attribute', 'Framed-Pool')->value('value') ?? ''));
        } catch (\Throwable) { return ''; }
    }

    /**
     * Deteksi pelanggan berstatus ISOLIR tapi sesi aktifnya memakai IP dari pool
     * yang BUKAN pool isolir (mis. masih dapat IP internet normal → lolos isolir).
     * Bandingkan group radusergroup=ISOLIR dengan IP sesi di radacct vs rentang pool isolir.
     * @return array<int,array{username:string,ip:?string,nas:?string,pool:?string}>
     */
    public function detectIsolirPoolLeak(): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        $isolirPool = $this->isolirPoolName();
        if ($isolirPool === '') return $out; // tak ada pool isolir → tak bisa bandingkan
        try {
            $conn = $this->connection();
            // Set IP milik pool isolir (yang sah).
            $validIps = array_flip($conn->table('radippool')->where('pool_name', $isolirPool)->pluck('framedipaddress')->all());
            // User yang group-nya ISOLIR.
            $isolirUsers = $conn->table('radusergroup')->where('groupname', self::ISOLIR_GROUP)->pluck('username')->all();
            if (empty($isolirUsers)) return $out;
            // Sesi aktif mereka.
            $rows = $conn->table('radacct')->whereNull('acctstoptime')
                ->whereIn('username', $isolirUsers)
                ->orderByDesc('acctstarttime')
                ->get(['username', 'framedipaddress', 'nasipaddress']);
            $seen = [];
            foreach ($rows as $r) {
                $u = $r->username; if (isset($seen[$u])) continue; $seen[$u] = true;
                $ip = $r->framedipaddress ?: null;
                // Bocor bila punya IP tapi IP itu BUKAN milik pool isolir.
                if ($ip && !isset($validIps[$ip])) {
                    $out[] = ['username' => $u, 'ip' => $ip, 'nas' => $r->nasipaddress ?: null, 'pool' => $isolirPool];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] detectIsolirPoolLeak: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Tutup GHOST SESSION: baris radacct terbuka (acctstoptime NULL) yang BUKAN sesi
     * terbaru untuk username yang sama → set acctstoptime + acctterminatecause='Ghost-Cleanup'.
     * Penyebab ghost: NAS gagal kirim Accounting-Stop saat sesi lama putus/re-auth, lalu
     * user redial → >1 baris open per username (tampak "online dobel").
     *
     * @param int $staleMinutes Juga tutup baris open YANG TAK ter-update > N menit (interim mati).
     * @return array{duplicates:int, stale:int}
     */
    public function closeGhostSessions(int $staleMinutes = 0): array
    {
        $res = ['duplicates' => 0, 'stale' => 0];
        if (!$this->enabled()) return $res;
        try {
            $conn = $this->connection();
            $now  = now()->format('Y-m-d H:i:s');

            // (1) Duplikat: username dgn >1 baris terbuka → tutup semua KECUALI radacctid terbaru.
            $dupUsers = $conn->table('radacct')->whereNull('acctstoptime')
                ->groupBy('username')->havingRaw('COUNT(*) > 1')
                ->pluck('username');
            foreach ($dupUsers as $u) {
                $keepId = $conn->table('radacct')->where('username', $u)->whereNull('acctstoptime')
                    ->orderByDesc('acctstarttime')->orderByDesc('radacctid')->value('radacctid');
                if (!$keepId) continue;
                $res['duplicates'] += (int) $conn->table('radacct')->where('username', $u)
                    ->whereNull('acctstoptime')->where('radacctid', '!=', $keepId)
                    ->update(['acctstoptime' => $now, 'acctterminatecause' => 'Ghost-Cleanup']);
            }

            // (2) Opsional: baris terbuka yang interim-nya basi → tutup. Pakai COALESCE
            // (fallback acctstarttime bila interim belum masuk) & NOW() sisi DB RADIUS
            // supaya tak terpengaruh selisih jam server billing vs server RADIUS. Ini
            // yang menutup sesi putus-tanpa-redial (Accounting-Stop hilang) agar tak
            // "online" selamanya di billing.
            if ($staleMinutes > 0) {
                $res['stale'] += (int) $conn->table('radacct')->whereNull('acctstoptime')
                    ->whereRaw('COALESCE(acctupdatetime, acctstarttime) < DATE_SUB(NOW(), INTERVAL ? MINUTE)', [$staleMinutes])
                    ->update(['acctstoptime' => $conn->raw('NOW()'), 'acctterminatecause' => 'Stale-Cleanup']);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] closeGhostSessions: ' . $e->getMessage());
        }
        return $res;
    }

    /** Nama NAS dari tabel RADIUS `nas` berdasar IP (shortname → description). Null bila tak ada. */
    public function nasName(?string $ip): ?string
    {
        $ip = trim((string) $ip);
        if ($ip === '' || !$this->enabled()) return null;
        try {
            $row = $this->connection()->table('nas')->where('nasname', $ip)->first(['shortname', 'description']);
            if (!$row) return null;
            $n = trim((string) ($row->shortname ?: $row->description ?: ''));
            return $n !== '' ? $n : null;
        } catch (\Throwable) { return null; }
    }

    /**
     * Peta username → nama NAS (shortname tabel `nas`) berdasar sesi radacct.
     * Prioritas sesi aktif (acctstoptime null), fallback sesi terakhir. Fail-safe
     * (RADIUS off/mati → []). NAS tak terdaftar di tabel `nas` → tampilkan IP-nya.
     *
     * @param string[] $usernames batasi ke user tertentu (disarankan: user di halaman).
     * @return array<string,string>
     */
    public function nasMap(array $usernames = []): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        try {
            $conn = $this->connection();
            $q = $conn->table('radacct')
                ->whereNotNull('nasipaddress')->where('nasipaddress', '!=', '')
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid');
            if (!empty($usernames)) {
                $q->whereIn('username', array_values(array_unique($usernames)));
            }
            $rows = $q->get(['username', 'nasipaddress', 'acctstoptime']);

            // Pilih IP NAS per user: sesi aktif dulu, lalu sesi terbaru.
            $ipByUser = [];
            foreach ($rows as $r) {
                if (!isset($ipByUser[$r->username]) && $r->acctstoptime === null) $ipByUser[$r->username] = $r->nasipaddress;
            }
            foreach ($rows as $r) {
                if (!isset($ipByUser[$r->username])) $ipByUser[$r->username] = $r->nasipaddress;
            }
            if (empty($ipByUser)) return $out;

            // IP → nama NAS (shortname/description), fallback IP.
            $ips = array_values(array_unique(array_values($ipByUser)));
            $nameByIp = [];
            foreach ($conn->table('nas')->whereIn('nasname', $ips)->get(['nasname', 'shortname', 'description']) as $n) {
                $nm = trim((string) ($n->shortname ?: $n->description ?: ''));
                $nameByIp[$n->nasname] = $nm !== '' ? $nm : $n->nasname;
            }
            foreach ($ipByUser as $user => $ip) {
                $out[$user] = $nameByIp[$ip] ?? $ip;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] nasMap: ' . $e->getMessage());
        }
        return $out;
    }

    /** Peta username → IP sesi aktif terbaru (radacct open). @return array<string,string> */
    public function openSessionMap(): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        try {
            $rows = $this->connection()->table('radacct')->whereNull('acctstoptime')
                ->whereNotNull('framedipaddress')->where('framedipaddress', '!=', '')
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->get(['username', 'framedipaddress']);
            foreach ($rows as $r) { if (!isset($out[$r->username])) $out[$r->username] = $r->framedipaddress; }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] openSessionMap: ' . $e->getMessage());
        }
        return $out;
    }

    /** Set IP (flip map) milik pool ISOLIR. Kosong bila pool isolir tak diset. */
    public function isolirPoolIps(): array
    {
        $pool = $this->isolirPoolName();
        if ($pool === '' || !$this->enabled()) return [];
        try {
            return array_flip($this->connection()->table('radippool')->where('pool_name', $pool)
                ->pluck('framedipaddress')->all());
        } catch (\Throwable) { return []; }
    }

    /**
     * Deteksi IP BENTROK: satu IP (framedipaddress) dipakai >1 username pada sesi aktif.
     * @return array<int,array{ip:string,users:array<int,array{username:string,nas:?string}>}>
     */
    public function detectIpConflicts(): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        try {
            $conn = $this->connection();
            $rows = $conn->table('radacct')->whereNull('acctstoptime')
                ->whereNotNull('framedipaddress')->where('framedipaddress', '!=', '')
                ->get(['username', 'framedipaddress', 'nasipaddress']);
            $byIp = [];
            foreach ($rows as $r) {
                $ip = $r->framedipaddress;
                $byIp[$ip][$r->username] = $r->nasipaddress ?: null; // dedupe per username
            }
            foreach ($byIp as $ip => $users) {
                if (count($users) > 1) {
                    $out[] = ['ip' => $ip, 'users' => array_map(
                        fn ($u, $nas) => ['username' => $u, 'nas' => $nas],
                        array_keys($users), array_values($users)
                    )];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] detectIpConflicts: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Deteksi SALAH POOL/PAKET: pelanggan AKTIF (group paket, bukan ISOLIR) yang sesi
     * aktifnya memakai IP di luar Framed-Pool group paketnya. Indikasi salah pool/paket
     * yang bisa bikin tak terkoneksi / salah rate.
     * @return array<int,array{username:string,ip:?string,nas:?string,group:?string,expect_pool:?string}>
     */
    public function detectPoolMismatch(): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        try {
            $conn = $this->connection();
            // group → Framed-Pool (abaikan ISOLIR; itu ditangani detektor isolir).
            $groupPool = $conn->table('radgroupreply')->where('attribute', 'Framed-Pool')
                ->pluck('value', 'groupname')->filter()->all();
            unset($groupPool[self::ISOLIR_GROUP]);
            if (empty($groupPool)) return $out;

            // Set IP per pool (hanya pool yang dipakai group).
            $poolIps = [];
            foreach (array_unique(array_values($groupPool)) as $pool) {
                $poolIps[$pool] = array_flip($conn->table('radippool')->where('pool_name', $pool)->pluck('framedipaddress')->all());
            }
            // user → group (ambil group yang punya Framed-Pool; lewati yang ISOLIR).
            $userGroup = [];
            $conn->table('radusergroup')->orderBy('priority')->get(['username', 'groupname'])
                ->each(function ($r) use (&$userGroup, $groupPool) {
                    if (!isset($userGroup[$r->username]) && isset($groupPool[$r->groupname])) {
                        $userGroup[$r->username] = $r->groupname;
                    }
                });
            if (empty($userGroup)) return $out;

            // Sesi aktif → cek IP vs pool group-nya.
            $rows = $conn->table('radacct')->whereNull('acctstoptime')
                ->whereIn('username', array_keys($userGroup))
                ->orderByDesc('acctstarttime')
                ->get(['username', 'framedipaddress', 'nasipaddress']);
            $seen = [];
            foreach ($rows as $r) {
                $u = $r->username; if (isset($seen[$u])) continue; $seen[$u] = true;
                $grp = $userGroup[$u] ?? null; if (!$grp) continue;
                $pool = $groupPool[$grp] ?? null; if (!$pool || !isset($poolIps[$pool])) continue;
                $ip = $r->framedipaddress ?: null;
                if ($ip && !isset($poolIps[$pool][$ip])) {
                    $out[] = ['username' => $u, 'ip' => $ip, 'nas' => $r->nasipaddress ?: null, 'group' => $grp, 'expect_pool' => $pool];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] detectPoolMismatch: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * BUKA ISOLIR pelanggan di RADIUS: kembalikan ke group PAKET yang benar
     * (via groupAndProfileFor) + pastikan radgroupreply (rate-limit/pool) ada +
     * putus sesi aktif. Memperbaiki bug open-isolir yang dulu pakai nama profil
     * mentah tanpa ensureGroupReply. Hanya pelanggan ADMIN PPPoE. SILENT-FAIL.
     */
    public function openIsolir(\App\Models\Customer $customer): void
    {
        if (!$this->appliesTo($customer)) return;
        try {
            $conn = $this->connection();
            [$group, $profile] = $this->groupAndProfileFor($customer);
            if ($group === '') return; // paket tanpa mikrotik_profile → tak bisa tentukan group
            $this->ensureGroupReply($conn, $group, $profile);
            $this->setUserGroup($customer->pppoe_username, $group);
            try { $this->disconnectUser($customer->pppoe_username, $customer); } catch (\Throwable $e) {}
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] openIsolir gagal cust=' . $customer->id . ': ' . $e->getMessage());
        }
    }

    /**
     * SKEMA ISOLIR RADIUS: samakan group pelanggan (radusergroup) dengan "profile"
     * yang dipakai di MikroTik — persis seperti setUserProfile() di MikrotikService.
     *  - saat isolir     : $group = 'ISOLIR' (RadiusService::ISOLIR_GROUP)
     *  - saat buka isolir: $group = nama profile paket (package.mikrotik_profile)
     *
     * HANYA untuk user yang MEMANG terdaftar di RADIUS (punya radcheck/radusergroup) —
     * pelanggan yang auth lewat MikroTik murni (tak ada di RADIUS) dilewati. Group
     * dipastikan TEPAT 1 baris (anti-duplikat via upsertSingle). SILENT-FAIL supaya
     * tidak menggagalkan proses isolir/billing bila server RADIUS mati.
     *
     * Catatan: perubahan group berlaku pada autentikasi BERIKUTNYA; pemutusan sesi
     * aktif (agar CPE redial & masuk group baru) tetap ditangani pemanggil lewat
     * MikrotikService::kickActiveSession (sisi NAS, lepas dari backend auth).
     */
    public function setUserGroup(?string $username, ?string $group): void
    {
        if (!$this->enabled()) return;
        $user = trim((string) $username);
        $grp  = trim((string) $group);
        if ($user === '' || $grp === '') return;

        try {
            $conn = $this->connection();
            $registered = $conn->table('radcheck')->where('username', $user)->exists()
                || $conn->table('radusergroup')->where('username', $user)->exists();
            if (!$registered) return; // bukan pelanggan RADIUS → tak disentuh

            $this->upsertSingle($conn, 'radusergroup',
                ['username' => $user],
                ['groupname' => $grp, 'priority' => 1]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning(
                "[RadiusService] setUserGroup {$user} → {$grp} gagal: " . $e->getMessage());
        }
    }

    /**
     * Hapus SEMUA jejak 1 username dari RADIUS (radcheck/radreply/radusergroup +
     * userinfo). Dipakai saat username PPPoE berubah (hapus yang lama) atau
     * pelanggan dihapus. SILENT-FAIL.
     */
    public function deleteUserByUsername(?string $username): void
    {
        $user = trim((string) $username);
        if ($user === '' || !$this->enabled()) return;
        try {
            $conn = $this->connection();
            foreach (['radcheck', 'radreply', 'radusergroup'] as $t) {
                $conn->table($t)->where('username', $user)->delete();
            }
            try { $conn->table('userinfo')->where('username', $user)->delete(); } catch (\Throwable $e) {}
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] deleteUserByUsername gagal ' . $user . ': ' . $e->getMessage());
        }
    }

    /**
     * DUAL-WRITE LIVE: samakan isi IP Pool RADIUS (radippool) dengan ranges IpPool —
     * sumber yang SAMA dengan pool yang didorong ke MikroTik (`/ip/pool`), jadi pool
     * RADIUS & MikroTik identik. Diff-based: hanya insert IP baru & hapus IP yang tak
     * lagi ada di ranges (bentuk baris persis sama dengan migrate()). SILENT-FAIL.
     */
    public function syncPool(\App\Models\IpPool $pool): void
    {
        if (!$this->enabled()) return;
        $name = trim((string) $pool->name);
        if ($name === '') return;

        try {
            $conn = $this->connection();
            $want = self::expandPoolRanges((string) $pool->ranges);           // IP yang seharusnya ada
            $have = $conn->table('radippool')->where('pool_name', $name)
                ->pluck('framedipaddress')->all();                            // IP yang ada sekarang

            $toInsert = array_values(array_diff($want, $have));
            $toDelete = array_values(array_diff($have, $want));

            if ($toDelete) {
                // Hapus per-chunk supaya whereIn tidak kepanjangan utk pool besar.
                foreach (array_chunk($toDelete, 1000) as $ch) {
                    $conn->table('radippool')->where('pool_name', $name)
                        ->whereIn('framedipaddress', $ch)->delete();
                }
            }
            foreach (array_chunk($toInsert, 500) as $ch) {
                $rows = array_map(fn ($addr) => [
                    'pool_name' => $name, 'framedipaddress' => $addr,
                    'nasipaddress' => '', 'calledstationid' => '', 'callingstationid' => '',
                    'expiry_time' => null, 'username' => '', 'pool_key' => '0',
                ], $ch);
                $conn->table('radippool')->insert($rows);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning(
                "[RadiusService] syncPool '{$name}' gagal: " . $e->getMessage());
        }
    }

    /**
     * PUTUS sesi aktif 1 username supaya CPE redial & ambil profil/group RADIUS terbaru.
     * Perubahan group RADIUS (isolir/paket/enable) hanya berlaku pada auth berikutnya —
     * sesi aktif HARUS diputus dulu. Mekanisme: cari NAS dari radacct (sesi terbuka),
     * petakan ke MikrotikDevice (host = nasipaddress), lalu /ppp/active/remove via API.
     * Juga coba device pelanggan (mikrotik_device_id) sebagai fallback. SILENT-FAIL.
     *
     * @return int jumlah sesi yang diputus
     */
    public function disconnectUser(?string $username, ?\App\Models\Customer $customer = null): int
    {
        $user = trim((string) $username);
        if ($user === '') return 0;

        // Kumpulkan IP NAS tempat user sedang aktif (dari radacct) — bisa >1.
        $nasIps = [];
        $nasRows = [];
        if ($this->enabled()) {
            $this->ensureNasApiColumns(); // self-heal: kolom api_* harus ada agar bisa baca kredensial
            try {
                $conn = $this->connection();
                $nasIps = $conn->table('radacct')->where('username', $user)
                    ->whereNull('acctstoptime')->distinct()->pluck('nasipaddress')
                    ->filter()->values()->all();
                // Ambil kredensial API NAS (api_port/api_user/api_pass) utk IP tsb.
                if ($nasIps) {
                    $nasRows = $conn->table('nas')->whereIn('nasname', $nasIps)
                        ->get(['nasname', 'api_port', 'api_user', 'api_pass'])->keyBy('nasname')->all();
                }
            } catch (\Throwable $e) { /* server mati / kolom belum ada → andalkan device billing */ }
        }

        $kicked = 0;
        $handledHosts = [];

        // 1) PRIORITAS: koneksi langsung ke NAS pakai kredensial API di tabel nas.
        foreach ($nasIps as $ip) {
            $row = $nasRows[$ip] ?? null;
            if (!$row || empty($row->api_user)) continue; // tak ada kredensial API → nanti coba device billing
            try {
                $dev = new \App\Models\MikrotikDevice();   // transient (exists=false) → connect() tak menyimpan
                $dev->host     = $ip;
                $dev->port     = (int) ($row->api_port ?: 8728);
                $dev->username = $row->api_user;
                $dev->password = (string) ($row->api_pass ?? '');
                $dev->name     = 'NAS ' . $ip;
                $svc = new MikrotikService();
                if ($svc->connect($dev)) {
                    $kicked += (int) $svc->kickActiveSession($user);
                    $svc->disconnect();
                    $handledHosts[$ip] = true;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[RadiusService] disconnectUser API {$user} @ {$ip}: " . $e->getMessage());
            }
        }

        // 2) FALLBACK: MikrotikDevice billing yang host-nya cocok IP NAS + device pelanggan.
        $devices = collect();
        $pendingIps = array_values(array_diff($nasIps, array_keys($handledHosts)));
        if ($pendingIps) {
            $devices = \App\Models\MikrotikDevice::whereIn('host', $pendingIps)->where('is_active', true)->get();
        }
        if ($customer?->mikrotik_device_id && !$devices->contains('id', $customer->mikrotik_device_id)) {
            $d = \App\Models\MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->first();
            if ($d) $devices->push($d);
        }
        foreach ($devices as $device) {
            try {
                // MikroTik use_radius → login API pakai kredensial NAS (IP + username/pass
                // dari tabel nas), BUKAN kredensial device. Bila NAS belum punya api_user,
                // skip (device radius tak boleh pakai kredensial device sendiri).
                $target = $device;
                if ($device->use_radius) {
                    $nd = $this->nasApiDevice($device->host);
                    if (!$nd) continue;
                    $target = $nd;
                }
                $svc = new MikrotikService();
                if ($svc->connect($target)) {
                    $kicked += (int) $svc->kickActiveSession($user);
                    $svc->disconnect();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[RadiusService] disconnectUser {$user} @ {$device->host}: " . $e->getMessage());
            }
        }
        return $kicked;
    }

    /**
     * Diagnosa kenapa kick mungkin gagal untuk 1 user: cek sesi aktif, NAS-nya,
     * ketersediaan kredensial API (tabel nas), dan MikrotikDevice yang cocok.
     * Tidak melakukan aksi — hanya laporan agar NOC/admin tahu akar masalah.
     */
    public function kickDiagnostics(?string $username): array
    {
        $user = trim((string) $username);
        $diag = ['sessions' => 0, 'nas' => [], 'reachable_path' => false, 'notes' => []];
        if ($user === '' || !$this->enabled()) { $diag['notes'][] = 'RADIUS off / username kosong'; return $diag; }
        $this->ensureNasApiColumns();
        try {
            $conn = $this->connection();
            $nasIps = $conn->table('radacct')->where('username', $user)->whereNull('acctstoptime')
                ->distinct()->pluck('nasipaddress')->filter()->values()->all();
            $diag['sessions'] = count($nasIps);
            if (!$nasIps) { $diag['notes'][] = 'Tidak ada sesi aktif di radacct (mungkin sudah putus).'; return $diag; }

            $nasRows = $conn->table('nas')->whereIn('nasname', $nasIps)
                ->get(['nasname', 'api_port', 'api_user', 'api_pass'])->keyBy('nasname');
            foreach ($nasIps as $ip) {
                $row = $nasRows[$ip] ?? null;
                $hasApi = $row && !empty($row->api_user);
                $dev = \App\Models\MikrotikDevice::where('host', $ip)->where('is_active', true)->first(['id', 'name', 'use_radius']);
                $entry = [
                    'ip' => $ip,
                    'nas_row' => (bool) $row,
                    'api_user_set' => $hasApi,
                    'mikrotik_device' => $dev->name ?? null,
                    'use_radius' => $dev->use_radius ?? null,
                ];
                // Jalur bisa kick bila: NAS punya api_user, ATAU ada device non-radius dgn kredensial sendiri.
                $pathOk = $hasApi || ($dev && !$dev->use_radius);
                if ($pathOk) $diag['reachable_path'] = true;
                else $entry['problem'] = $hasApi ? '' : 'NAS tanpa api_user di tabel nas & tak ada MikroTik device (non-radius) yg cocok → billing tak bisa login untuk kick.';
                $diag['nas'][] = $entry;
            }
            if (!$diag['reachable_path']) {
                $diag['notes'][] = 'Tak ada jalur login API ke MikroTik/NAS. Isi kolom api_user/api_pass/api_port di menu RADIUS → NAS untuk IP tsb, atau daftarkan MikrotikDevice.';
            }
        } catch (\Throwable $e) {
            $diag['notes'][] = 'Error: ' . $e->getMessage();
        }
        return $diag;
    }

    /**
     * Bangun MikrotikDevice transient (tak disimpan) dari kredensial API NAS di tabel
     * `nas` berdasarkan IP (nasname = host). Dipakai untuk login API ke MikroTik yang
     * use_radius memakai IP + username/password NAS. Return null bila tak ada / tak
     * punya api_user.
     */
    /**
     * Semua sesi (online) untuk 1 user dari radacct — bisa lebih dari satu (mis. sesi
     * ganda / basi di NAS berbeda). Dipakai NOC untuk cek keduanya.
     * @return array<int,array{ip:?string,nas:?string,caller:?string,uptime:string,start:?string}>
     */
    /** IP NAS dari sesi radacct TERAKHIR user (open/closed) — utk pelanggan yang sudah offline. */
    public function lastNasIp(?string $username): ?string
    {
        $user = trim((string) $username);
        if (!$this->enabled() || $user === '') return null;
        try {
            return $this->connection()->table('radacct')->where('username', $user)
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->value('nasipaddress') ?: null;
        } catch (\Throwable $e) { return null; }
    }

    public function userSessions(?string $username): array
    {
        $out = [];
        $user = trim((string) $username);
        if (!$this->enabled() || $user === '') return $out;
        try {
            $rows = $this->connection()->table('radacct')
                ->where('username', $user)->whereNull('acctstoptime')
                ->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                ->limit(5)
                ->get(['framedipaddress', 'nasipaddress', 'callingstationid', 'acctstarttime', 'acctsessiontime']);
            foreach ($rows as $r) {
                $dur = ($r->acctsessiontime ?? 0) > 0
                    ? (int) $r->acctsessiontime
                    : max(0, \Carbon\Carbon::parse($r->acctstarttime)->diffInSeconds(now()));
                $out[] = [
                    'ip'     => $r->framedipaddress ?: null,
                    'nas'    => $r->nasipaddress ?: null,
                    'caller' => $r->callingstationid ?: null,
                    'uptime' => $this->fmtUptime($dur),
                    'start'  => $r->acctstarttime ?? null,
                ];
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] userSessions: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Peta MAC (callingstationid) → username PPPoE dari radacct.
     * Dipakai auto-link ONU: MAC di belakang ONU dicocokkan ke sesi RADIUS.
     * Utamakan sesi aktif (acctstoptime NULL); fallback sesi terakhir.
     * @return array<string,string>  normMAC "AA:BB:..." => username
     */
    public function macToUsernameMap(): array
    {
        $out = [];
        if (!$this->enabled()) return $out;
        try {
            $conn = $this->connection();
            // Sesi aktif dulu (terbaru), lalu sesi tertutup terakhir sebagai fallback.
            foreach ([true, false] as $openOnly) {
                $q = $conn->table('radacct')
                    ->whereNotNull('callingstationid')->where('callingstationid', '!=', '');
                $openOnly ? $q->whereNull('acctstoptime') : $q->whereNotNull('acctstoptime');
                $rows = $q->orderByDesc('acctstarttime')->orderByDesc('radacctid')
                    ->limit(20000)->get(['username', 'callingstationid']);
                foreach ($rows as $r) {
                    $mac = $this->normMacRadius($r->callingstationid);
                    if ($mac !== '' && !isset($out[$mac]) && $r->username) $out[$mac] = $r->username;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] macToUsernameMap: ' . $e->getMessage());
        }
        return $out;
    }

    /** Normalisasi MAC ke "AA:BB:CC:DD:EE:FF" (kosong bila bukan 12 hex). */
    private function normMacRadius(?string $raw): string
    {
        $hex = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', (string) $raw));
        return strlen($hex) === 12 ? implode(':', str_split($hex, 2)) : '';
    }

    /**
     * Pastikan kolom kredensial API (api_port/api_user/api_pass) ADA di tabel `nas`
     * server RADIUS. Skema daloRADIUS standar TIDAK punya kolom ini, sehingga menyimpan
     * kredensial dari menu NAS bisa gagal senyap & kick tak pernah bisa login ke MikroTik.
     * Idempoten (dijaga hasColumn) + jalan sekali per request.
     */
    private bool $nasColsEnsured = false;
    public function ensureNasApiColumns(): void
    {
        if ($this->nasColsEnsured || !$this->enabled()) return;
        $this->nasColsEnsured = true;
        try {
            $conn = $this->connection();
            $sb = $conn->getSchemaBuilder();
            if (!$sb->hasTable('nas')) return;
            $alters = [];
            if (!$sb->hasColumn('nas', 'api_port')) $alters[] = 'ADD COLUMN `api_port` INT NULL';
            if (!$sb->hasColumn('nas', 'api_user')) $alters[] = 'ADD COLUMN `api_user` VARCHAR(64) NULL';
            if (!$sb->hasColumn('nas', 'api_pass')) $alters[] = 'ADD COLUMN `api_pass` VARCHAR(128) NULL';
            if ($alters) $conn->statement('ALTER TABLE `nas` ' . implode(', ', $alters));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RadiusService] ensureNasApiColumns gagal: ' . $e->getMessage());
        }
    }

    public function nasApiDevice(?string $host): ?\App\Models\MikrotikDevice
    {
        $host = trim((string) $host);
        if ($host === '' || !$this->enabled()) return null;
        try {
            $row = $this->connection()->table('nas')->where('nasname', $host)
                ->first(['nasname', 'api_port', 'api_user', 'api_pass']);
            if (!$row || empty($row->api_user)) return null;
            $dev = new \App\Models\MikrotikDevice(); // exists=false → connect() tak menyimpan
            $dev->host     = $host;
            $dev->port     = (int) ($row->api_port ?: 8728);
            $dev->username = $row->api_user;
            $dev->password = (string) ($row->api_pass ?? '');
            $dev->name     = 'NAS ' . $host;
            return $dev;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Hapus seluruh baris radippool untuk 1 nama pool (pool dihapus/di-rename). SILENT-FAIL. */
    public function deletePool(?string $name): void
    {
        $name = trim((string) $name);
        if ($name === '' || !$this->enabled()) return;
        try {
            $this->connection()->table('radippool')->where('pool_name', $name)->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[RadiusService] deletePool '{$name}' gagal: " . $e->getMessage());
        }
    }

    /**
     * Ekspansi string ranges IP Pool ("a-b", CIDR "x/nn", tunggal, dipisah koma)
     * menjadi daftar alamat IP (1 per alamat). SATU sumber untuk migrate() &
     * dual-write syncPool() supaya isi radippool konsisten. Cap default 10000/pool.
     */
    public static function expandPoolRanges(string $ranges, int $cap = 10000): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', $ranges))) as $entry) {
            if (count($out) >= $cap) break;
            if (str_contains($entry, '-')) {
                [$a, $b] = array_map('trim', explode('-', $entry, 2));
                $s = ip2long($a); $e = ip2long($b);
                if ($s === false || $e === false || $e < $s) continue;
                for ($ip = $s; $ip <= $e && count($out) < $cap; $ip++) $out[] = long2ip($ip);
            } elseif (str_contains($entry, '/')) {
                [$net, $mask] = explode('/', $entry, 2);
                $netL = ip2long(trim($net)); $mask = (int) $mask;
                if ($netL === false || $mask < 1 || $mask > 32) continue;
                $size  = 1 << (32 - $mask);
                $base  = $netL & (~($size - 1) & 0xFFFFFFFF);
                $hosts = $mask >= 31 ? $size : $size - 2;          // /31,/32 pakai semua alamat
                $start = $mask >= 31 ? $base : $base + 1;          // lewati network address
                for ($i = 0; $i < $hosts && count($out) < $cap; $i++) $out[] = long2ip($start + $i);
            } else {
                if (ip2long($entry) !== false) $out[] = $entry;
            }
        }
        return array_values(array_unique($out));
    }

    private function friendlyError(\Throwable $e): string
    {
        $msg = $e->getMessage();
        if (str_contains($msg, '2002') || str_contains($msg, 'refused')) {
            return 'Tidak bisa menjangkau server (host/port salah atau server mati).';
        }
        if (str_contains($msg, '1045') || str_contains($msg, 'Access denied')) {
            return 'User/password database RADIUS salah.';
        }
        if (str_contains($msg, '1130') || str_contains($msg, 'is not allowed to connect')) {
            return 'User RADIUS tidak diizinkan login dari host aplikasi. Di server RADIUS jalankan GRANT untuk user@% (atau IP server billing) lalu FLUSH PRIVILEGES.';
        }
        if (str_contains($msg, '1049') || str_contains($msg, 'Unknown database')) {
            return 'Nama database RADIUS tidak ditemukan.';
        }
        return 'Gagal: ' . $msg;
    }
}
