<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Package;
use App\Models\Regional;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * RadiusController — menu RADIUS: koneksi ke server daloRADIUS/FreeRADIUS +
 * kelola Profile (group), Secret/User (radcheck), NAS (router), dan IP Pool.
 *
 * Semua akses tabel RADIUS lewat RadiusService (koneksi "radius" dari Setting).
 * Bila server belum di-set/terjangkau, halaman tetap terbuka namun menampilkan
 * peringatan (tidak error 500) supaya admin bisa memperbaiki konfigurasi.
 */
class RadiusController extends Controller
{
    public function __construct(private RadiusService $radius) {}

    // ==================== KONEKSI SERVER + DASHBOARD ====================

    public function index()
    {
        $config = $this->radius->config();
        $status = $this->radius->status();
        return view('radius.index', compact('config', 'status'));
    }

    /** Simpan konfigurasi koneksi server RADIUS. */
    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'radius_db_host' => 'required|string|max:191',
            'radius_db_port' => 'required|numeric',
            'radius_db_name' => 'required|string|max:191',
            'radius_db_user' => 'required|string|max:191',
            'radius_db_pass' => 'nullable|string|max:191',
            'radius_enabled' => 'nullable',
        ], [
            'radius_db_host.required' => 'Host server RADIUS wajib diisi.',
            'radius_db_name.required' => 'Nama database RADIUS wajib diisi.',
            'radius_db_user.required' => 'User database RADIUS wajib diisi.',
        ]);

        Setting::set('radius_db_host', trim($data['radius_db_host']), 'Host DB RADIUS', 'text', RadiusService::SETTING_GROUP);
        Setting::set('radius_db_port', trim($data['radius_db_port']), 'Port DB RADIUS', 'text', RadiusService::SETTING_GROUP);
        Setting::set('radius_db_name', trim($data['radius_db_name']), 'Nama DB RADIUS', 'text', RadiusService::SETTING_GROUP);
        Setting::set('radius_db_user', trim($data['radius_db_user']), 'User DB RADIUS', 'text', RadiusService::SETTING_GROUP);
        // Password hanya ditimpa bila diisi (biar tak terhapus saat edit field lain).
        if ($request->filled('radius_db_pass')) {
            Setting::set('radius_db_pass', $data['radius_db_pass'], 'Password DB RADIUS', 'text', RadiusService::SETTING_GROUP);
        }
        Setting::set('radius_enabled', $request->boolean('radius_enabled') ? '1' : '0', 'RADIUS Aktif', 'text', RadiusService::SETTING_GROUP);
        // Mode RADIUS Global: pelanggan baru/edit tak perlu pilih MikroTik (auth ke RADIUS pusat).
        Setting::set('radius_global_mode', $request->boolean('radius_global_mode') ? '1' : '0', 'Mode RADIUS Global', 'text', RadiusService::SETTING_GROUP);

        return back()->with('success', 'Konfigurasi server RADIUS tersimpan.');
    }

    /** Uji koneksi (AJAX). */
    public function testConnection()
    {
        return response()->json($this->radius->test());
    }

    /**
     * Migrasi data PPPoE dari billing ke database RADIUS (SATU ARAH, sekali jalan).
     *  - Profile (PppoeProfile)  → radgroupreply (Mikrotik-Rate-Limit [+ Framed-Pool])
     *  - Secret (Customer PPPoE) → radcheck (Cleartext-Password) + radusergroup (→ profile paket)
     *  - IP Pool (IpPool.ranges) → radippool (1 baris per IP)
     *
     * IDEMPOTEN: aman diulang (upsert / skip yang sudah ada). TIDAK mengubah data
     * billing sama sekali — hanya menulis ke DB RADIUS. Berjalan pada DB perusahaan
     * AKTIF. NAS tidak dimigrasi (shared-secret RADIUS tak tersimpan di billing).
     */
    public function migrate(Request $request)
    {
        if (!$this->radius->enabled()) {
            return back()->with('error', 'Integrasi RADIUS belum diaktifkan. Aktifkan & simpan konfigurasi dulu.');
        }
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        try {
            $conn = $this->radius->connection();
            $conn->getPdo();
        } catch (\Throwable $e) {
            return back()->with('error', 'Tidak bisa terhubung ke server RADIUS: ' . $this->radius->test()['message']);
        }

        $stats = ['profiles' => 0, 'secrets' => 0, 'secrets_updated' => 0, 'groups' => 0, 'pool_ips' => 0, 'userinfo' => 0, 'skipped' => 0];
        $companyErrors = [];

        // Preload SEKALI, dipakai lintas A & B. Username PPPoE unik lintas-DB
        // (dikonfirmasi user) → aman diakumulasi supaya tidak dobel-insert.
        try {
            $existPass  = $conn->table('radcheck')->where('attribute', 'Cleartext-Password')->pluck('value', 'username')->all();
            $existGroup = $conn->table('radusergroup')->pluck('groupname', 'username')->all();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca data awal RADIUS: ' . $e->getMessage());
        }

        // Loop DUA DB perusahaan: A = mysql, B = mysql_b.
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $dbConn) {
            try {
                // 1) PROFILE → radgroupreply
                foreach (\App\Models\PppoeProfile::on($dbConn)->get() as $p) {
                    $group = trim((string) $p->name);
                    if ($group === '') continue;
                    $this->upsertAttr($conn, 'radgroupreply', 'groupname', $group, 'Mikrotik-Rate-Limit', ':=', $this->rateLimitFromProfile($p));
                    $pool = trim((string) ($p->remote_address ?? ''));
                    if ($pool !== '' && !filter_var($pool, FILTER_VALIDATE_IP)) {
                        $this->upsertAttr($conn, 'radgroupreply', 'groupname', $group, 'Framed-Pool', ':=', $pool);
                    }
                    $stats['profiles']++;
                }

                // Peta paket id→mikrotik_profile pada koneksi ini (hindari eager-load lintas-DB).
                $pkgProfiles = \App\Models\Package::on($dbConn)->pluck('mikrotik_profile', 'id')->all();

                // 2) SECRET → radcheck + radusergroup
                $checkInserts = [];
                $groupInserts = [];
                $flush = function () use ($conn, &$checkInserts, &$groupInserts) {
                    if ($checkInserts) { $conn->table('radcheck')->insert($checkInserts); $checkInserts = []; }
                    if ($groupInserts) { $conn->table('radusergroup')->insert($groupInserts); $groupInserts = []; }
                };

                \App\Models\Customer::on($dbConn)
                    ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                    ->whereNotNull('pppoe_password')->where('pppoe_password', '!=', '')
                    ->chunkById(1000, function ($rows) use (&$stats, &$existPass, &$existGroup, &$checkInserts, &$groupInserts, $conn, $flush, $pkgProfiles) {
                        foreach ($rows as $c) {
                            $u  = trim((string) $c->pppoe_username);
                            $pw = (string) $c->pppoe_password;
                            if ($u === '') { $stats['skipped']++; continue; }

                            // radcheck (Cleartext-Password)
                            if (!array_key_exists($u, $existPass)) {
                                $checkInserts[] = ['username' => $u, 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => $pw];
                                $existPass[$u] = $pw;
                                $stats['secrets']++;
                            } elseif ($existPass[$u] !== $pw) {
                                $conn->table('radcheck')->where('username', $u)->where('attribute', 'Cleartext-Password')->update(['op' => ':=', 'value' => $pw]);
                                $existPass[$u] = $pw;
                                $stats['secrets_updated']++;
                            }

                            // radusergroup (→ profile paket = package.mikrotik_profile)
                            $group = trim((string) ($pkgProfiles[$c->package_id] ?? ''));
                            if ($group !== '') {
                                $cur = $existGroup[$u] ?? null;
                                if ($cur === null) {
                                    $groupInserts[] = ['username' => $u, 'groupname' => $group, 'priority' => 1];
                                    $existGroup[$u] = $group;
                                    $stats['groups']++;
                                } elseif ($cur !== $group) {
                                    $conn->table('radusergroup')->where('username', $u)->delete();
                                    $groupInserts[] = ['username' => $u, 'groupname' => $group, 'priority' => 1];
                                    $existGroup[$u] = $group;
                                    $stats['groups']++;
                                }
                            }

                            if (count($checkInserts) >= 500 || count($groupInserts) >= 500) $flush();
                        }
                    });
                $flush();

                // 3) IP POOL → radippool (ekspansi range jadi 1 baris per IP)
                foreach (\App\Models\IpPool::on($dbConn)->get() as $pool) {
                    $name = trim((string) $pool->name);
                    if ($name === '') continue;
                    $ips = $this->expandPoolRanges((string) $pool->ranges);
                    if (!$ips) continue;
                    $exist = $conn->table('radippool')->where('pool_name', $name)->pluck('framedipaddress')->flip();
                    $ins = [];
                    foreach ($ips as $addr) {
                        if (isset($exist[$addr])) continue;
                        $ins[] = [
                            'pool_name' => $name, 'framedipaddress' => $addr,
                            'nasipaddress' => '', 'calledstationid' => '', 'callingstationid' => '',
                            'expiry_time' => null, 'username' => '', 'pool_key' => '0',
                        ];
                    }
                    foreach (array_chunk($ins, 500) as $ch) $conn->table('radippool')->insert($ch);
                    $stats['pool_ips'] += count($ins);
                }
            } catch (\Throwable $e) {
                // Error 1 perusahaan tidak menggagalkan yang lain — catat & lanjut.
                $companyErrors[$dbConn] = $e->getMessage();
            }
        }

        // 4) USERINFO backfill — agar SEMUA user auth (radcheck) tampil di UI daloRADIUS,
        //    termasuk yang sudah ada sebelumnya (rekonsiliasi radcheck → userinfo, dua arah:
        //    yang bisa login pasti muncul di UI). Batched & best-effort (di-skip bila FreeRADIUS
        //    murni tanpa tabel userinfo). $existPass sudah berisi SEMUA username radcheck.
        try {
            $schema = $conn->getSchemaBuilder();
            if ($schema->hasTable('userinfo') && !empty($existPass)) {
                $hasCreationDate = $schema->hasColumn('userinfo', 'creationdate');
                $hasCreationBy   = $schema->hasColumn('userinfo', 'creationby');
                $now = now()->format('Y-m-d H:i:s');
                $existUserinfo = $conn->table('userinfo')->pluck('username')->flip();
                $uiInserts = [];
                $flushUi = function () use ($conn, &$uiInserts, &$stats) {
                    if ($uiInserts) { $conn->table('userinfo')->insert($uiInserts); $stats['userinfo'] += count($uiInserts); $uiInserts = []; }
                };
                foreach (array_keys($existPass) as $uname) {
                    if ($uname === '' || isset($existUserinfo[$uname])) continue;
                    $row = ['username' => $uname];
                    if ($hasCreationDate) $row['creationdate'] = $now;
                    if ($hasCreationBy)   $row['creationby']   = 'billing-migrate';
                    $uiInserts[] = $row;
                    if (count($uiInserts) >= 500) $flushUi();
                }
                $flushUi();
            }
        } catch (\Throwable $e) {
            $companyErrors['userinfo'] = $e->getMessage();
        }

        $msg = sprintf(
            'Migrasi A+B selesai. Profile: %d · Secret baru: %d (diperbarui: %d) · Map profile: %d · IP pool: %d · UI daloRADIUS: %d · dilewati: %d.',
            $stats['profiles'], $stats['secrets'], $stats['secrets_updated'], $stats['groups'], $stats['pool_ips'], $stats['userinfo'], $stats['skipped']
        );
        if ($companyErrors) {
            $msg .= ' Ada error: ' . collect($companyErrors)->map(fn($m, $k) => "[$k] $m")->implode('; ');
            return back()->with('error', $msg)->with('radiusMigrateStats', $stats);
        }
        return back()->with('success', $msg)->with('radiusMigrateStats', $stats);
    }

    /** Bentuk string Mikrotik-Rate-Limit dari PppoeProfile (rx = up, tx = down). */
    private function rateLimitFromProfile($p): string
    {
        $up   = trim((string) ($p->rate_limit_up ?? ''));
        $down = trim((string) ($p->rate_limit_down ?? ''));
        if ($up === '' || $down === '') return '';
        $rate = "$up/$down";
        $bu = trim((string) ($p->burst_limit_up ?? ''));      $bd = trim((string) ($p->burst_limit_down ?? ''));
        $tu = trim((string) ($p->burst_threshold_up ?? ''));  $td = trim((string) ($p->burst_threshold_down ?? ''));
        $bt = trim((string) ($p->burst_time ?? ''));
        if ($bu !== '' && $bd !== '' && $tu !== '' && $td !== '' && $bt !== '') {
            $rate .= " $bu/$bd $tu/$td $bt/$bt";
            $prio = trim((string) ($p->priority ?? ''));
            if ($prio !== '') $rate .= " $prio";
        }
        return $rate;
    }

    /**
     * Ekspansi string ranges IpPool ("a-b, x.x.x.x/nn, single-ip", dipisah koma)
     * menjadi daftar IP. Dibatasi maks 10000 IP per pool agar tidak meledak.
     */
    private function expandPoolRanges(string $ranges): array
    {
        // Satu sumber ekspansi (dipakai juga dual-write live IpPool → radippool).
        return \App\Services\RadiusService::expandPoolRanges($ranges);
    }

    /** per_page tervalidasi (default 10). */
    private function perPage(Request $request): int
    {
        return in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 10;
    }

    // ==================== PROFILE (group: radgroupreply) ====================

    public function profiles(Request $request)
    {
        $search     = trim((string) $request->input('search', ''));
        $poolFilter = trim((string) $request->input('pool', ''));
        $perPage    = $this->perPage($request);

        [$rows, $error] = $this->guard(function () use ($search, $poolFilter, $perPage, $request) {
            $conn = $this->radius->connection();

            // Daftar groupname (distinct) sesuai filter → dasar pagination.
            $base = $conn->table('radgroupreply')->select('groupname')->distinct();
            if ($search !== '')     $base->where('groupname', 'like', "%{$search}%");
            if ($poolFilter !== '') {
                $base->whereIn('groupname', function ($q) use ($poolFilter) {
                    $q->select('groupname')->from('radgroupreply')
                      ->where('attribute', 'Framed-Pool')->where('value', $poolFilter);
                });
            }
            $allNames  = $base->orderBy('groupname')->pluck('groupname');
            $total     = $allNames->count();
            $page      = LengthAwarePaginator::resolveCurrentPage();
            $pageNames = $allNames->forPage($page, $perPage)->values();

            $data = [];
            if ($pageNames->isNotEmpty()) {
                $byGroup = [];
                foreach ($pageNames as $g) $byGroup[$g] = ['groupname' => $g, 'rate_limit' => '', 'pool' => '', 'attrs' => 0];
                foreach ($conn->table('radgroupreply')->whereIn('groupname', $pageNames)->get() as $r) {
                    $g = $r->groupname;
                    if (!isset($byGroup[$g])) continue;
                    $byGroup[$g]['attrs']++;
                    if ($r->attribute === 'Mikrotik-Rate-Limit') $byGroup[$g]['rate_limit'] = $r->value;
                    if ($r->attribute === 'Framed-Pool')         $byGroup[$g]['pool'] = $r->value;
                }
                $counts = $conn->table('radusergroup')->whereIn('groupname', $pageNames)
                    ->selectRaw('groupname, COUNT(*) c')->groupBy('groupname')->pluck('c', 'groupname');
                foreach ($byGroup as $g => &$row) {
                    $row['users'] = (int) ($counts[$g] ?? 0);
                    $row = array_merge($row, $this->parseRateLimit($row['rate_limit']));
                }
                $data = array_values($byGroup);
            }

            return new LengthAwarePaginator($data, $total, $perPage, $page, [
                'path' => $request->url(), 'query' => $request->query(),
            ]);
        });

        $pools = $this->poolNames();
        return view('radius.profiles', [
            'profiles' => $rows, 'error' => $error, 'pools' => $pools,
            'search' => $search, 'poolFilter' => $poolFilter, 'perPage' => $perPage,
        ]);
    }

    public function bulkDeleteProfiles(Request $request)
    {
        $names = array_values(array_filter((array) $request->input('groupnames', [])));
        if (!$names) return back()->with('info', 'Tidak ada profile dipilih.');
        return $this->run(function () use ($names) {
            $conn = $this->radius->connection();
            foreach (['radgroupreply', 'radgroupcheck', 'radusergroup'] as $t) {
                $conn->table($t)->whereIn('groupname', $names)->delete();
            }
            return back()->with('success', count($names) . ' profile dihapus.');
        });
    }

    public function saveProfile(Request $request)
    {
        $data = $request->validate([
            'groupname'   => 'required|string|max:64',
            'limit_mode'  => 'nullable|in:upto,burst',
            'limit_up'    => 'nullable|string|max:20', // mis. 10M
            'limit_down'  => 'nullable|string|max:20',
            'burst_up'    => 'nullable|string|max:20',
            'burst_down'  => 'nullable|string|max:20',
            'thresh_up'   => 'nullable|string|max:20',
            'thresh_down' => 'nullable|string|max:20',
            'time_up'     => 'nullable|string|max:20',
            'time_down'   => 'nullable|string|max:20',
            'priority'    => 'nullable|string|max:2',
            'pool'        => 'nullable|string|max:64',
            'old_name'    => 'nullable|string|max:64', // untuk rename saat edit
        ], [
            'groupname.required' => 'Nama profile wajib diisi.',
        ]);

        // Susun string Mikrotik-Rate-Limit dari field terstruktur.
        [$rateLimit, $err] = $this->composeRateLimit($data);
        if ($err) return back()->withErrors(['limit_up' => $err])->withInput();

        return $this->run(function () use ($data, $rateLimit) {
            $conn = $this->radius->connection();
            $group = $data['groupname'];
            $old   = $data['old_name'] ?: $group;

            // Rename group → ikut pindahkan radgroupcheck/reply & radusergroup.
            if ($old !== $group) {
                foreach (['radgroupreply', 'radgroupcheck', 'radusergroup'] as $t) {
                    $conn->table($t)->where('groupname', $old)->update(['groupname' => $group]);
                }
            }

            // Rate limit (Mikrotik-Rate-Limit) — kosong = hapus atribut.
            $this->upsertAttr($conn, 'radgroupreply', 'groupname', $group, 'Mikrotik-Rate-Limit', ':=', $rateLimit);
            // Framed-Pool
            $this->upsertAttr($conn, 'radgroupreply', 'groupname', $group, 'Framed-Pool', ':=', $data['pool'] ?? '');

            return back()->with('success', "Profile \"$group\" tersimpan.");
        });
    }

    public function deleteProfile(Request $request)
    {
        $group = $request->input('groupname');
        return $this->run(function () use ($group) {
            $conn = $this->radius->connection();
            foreach (['radgroupreply', 'radgroupcheck'] as $t) {
                $conn->table($t)->where('groupname', $group)->delete();
            }
            // radusergroup dibiarkan? Hapus map juga supaya tak menggantung.
            $conn->table('radusergroup')->where('groupname', $group)->delete();
            return back()->with('success', "Profile \"$group\" dihapus.");
        });
    }

    // ==================== SECRET / USER (radcheck + radusergroup) ====================

    public function users(Request $request)
    {
        // 'search' baru; tetap dukung 'q' lama sebagai fallback.
        $search      = trim((string) $request->input('search', $request->input('q', '')));
        $groupFilter = trim((string) $request->input('group', ''));
        $perPage     = $this->perPage($request);

        [$rows, $error] = $this->guard(function () use ($search, $groupFilter, $perPage, $request) {
            $conn = $this->radius->connection();
            $checkQ = $conn->table('radcheck')->where('attribute', 'Cleartext-Password');
            if ($search !== '') $checkQ->where('username', 'like', "%{$search}%");
            if ($groupFilter !== '') {
                $checkQ->whereIn('username', function ($q) use ($groupFilter) {
                    $q->select('username')->from('radusergroup')->where('groupname', $groupFilter);
                });
            }
            $paginator = $checkQ->orderBy('username')->paginate($perPage)->withQueryString();

            // Lampirkan group hanya utk baris di halaman ini.
            $names  = collect($paginator->items())->pluck('username');
            $groups = $names->isEmpty() ? collect()
                : $conn->table('radusergroup')->whereIn('username', $names)->pluck('groupname', 'username');
            $paginator->getCollection()->transform(fn($r) => [
                'username' => $r->username,
                'password' => $r->value,
                'group'    => $groups[$r->username] ?? '',
            ]);
            return $paginator;
        });

        $profiles = $this->groupNames();
        return view('radius.users', [
            'users' => $rows, 'error' => $error, 'profiles' => $profiles,
            'search' => $search, 'groupFilter' => $groupFilter, 'perPage' => $perPage,
        ]);
    }

    public function bulkDeleteUsers(Request $request)
    {
        $names = array_values(array_filter((array) $request->input('usernames', [])));
        if (!$names) return back()->with('info', 'Tidak ada user dipilih.');
        return $this->run(function () use ($names) {
            $conn = $this->radius->connection();
            foreach (['radcheck', 'radreply', 'radusergroup'] as $t) {
                $conn->table($t)->whereIn('username', $names)->delete();
            }
            try { $conn->table('userinfo')->whereIn('username', $names)->delete(); } catch (\Throwable $e) {}
            return back()->with('success', count($names) . ' user dihapus.');
        });
    }

    /**
     * Bersihkan baris kembar (secret/user dobel) di server RADIUS. Untuk tiap grup
     * kembar, sisakan id terkecil & hapus sisanya. Skema FreeRADIUS tak punya UNIQUE
     * sehingga pola tulis lama bisa menyisakan dobel — ini versi tombol dari command
     * `radius:dedupe`. Hanya membersihkan, tidak mengubah data yang unik.
     */
    public function dedupeSecrets(Request $request)
    {
        return $this->run(function () {
            $conn = $this->radius->connection();
            $schema = $conn->getSchemaBuilder();

            // tabel → kolom penentu "kembar" (selain id)
            $plan = [
                'radcheck'     => ['username', 'attribute'],
                'radreply'     => ['username', 'attribute'],
                'radusergroup' => ['username', 'groupname'],
                'userinfo'     => ['username'],
            ];

            $total = 0;
            foreach ($plan as $table => $cols) {
                if (!$schema->hasTable($table) || !$schema->hasColumn($table, 'id')) continue;
                $on = collect($cols)->map(fn ($c) => "t1.`$c` = t2.`$c`")->implode(' AND ');
                // self-join: hapus semua kecuali id terkecil per grup (satu perintah, efisien)
                $total += $conn->affectingStatement(
                    "DELETE t1 FROM `$table` t1 JOIN `$table` t2 ON $on AND t1.id > t2.id"
                );
            }

            return back()->with(
                $total > 0 ? 'success' : 'info',
                $total > 0 ? "Pembersihan selesai: {$total} baris kembar dihapus." : 'Tidak ada baris kembar — data sudah bersih.'
            );
        });
    }

    /**
     * Sinkron SEMUA secret RADIUS dari data pelanggan billing TERKINI: password,
     * profile/group (ber-scope reseller), rate-limit & Framed-Pool sesuai paket,
     * status isolir, dan perbaiki lease pool yang salah. Loop DB A & B, per-pelanggan
     * via RadiusService::reconcileCustomer (silent-fail per baris).
     */
    public function syncCustomers(Request $request)
    {
        return $this->run(function () {
            $stats = ['sync' => 0, 'isolir' => 0, 'freed' => 0, 'skip' => 0, 'error' => 0];
            foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $db) {
                \App\Models\Customer::on($db)
                    ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                    ->whereNotNull('pppoe_password')->where('pppoe_password', '!=', '')
                    ->select(['id', 'package_id', 'reseller_id', 'pppoe_username', 'pppoe_password', 'status', 'service_status'])
                    ->chunkById(500, function ($chunk) use (&$stats) {
                        foreach ($chunk as $c) {
                            try {
                                $r = $this->radius->reconcileCustomer($c);
                                if ($r['action'] === 'isolir')      $stats['isolir']++;
                                elseif ($r['action'] === 'sync')     $stats['sync']++;
                                else                                 $stats['skip']++;
                                if (!empty($r['freed']))             $stats['freed']++;
                            } catch (\Throwable $e) {
                                $stats['error']++;
                                \Illuminate\Support\Facades\Log::warning('[radius syncCustomers] cust=' . $c->id . ': ' . $e->getMessage());
                            }
                        }
                    });
            }
            return back()->with('success',
                "Sinkron pelanggan→RADIUS selesai: {$stats['sync']} sinkron, {$stats['isolir']} isolir, "
                . "{$stats['freed']} lease pool diperbaiki, {$stats['skip']} dilewati"
                . ($stats['error'] ? ", {$stats['error']} error (lihat log)" : '') . '.');
        });
    }

    public function saveUser(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:64',
            'password' => 'required|string|max:253',
            'group'    => 'nullable|string|max:64',
            'old_name' => 'nullable|string|max:64',
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        return $this->run(function () use ($data) {
            $conn = $this->radius->connection();
            // trim() biar konsisten dgn syncCustomer/migrate — spasi di ujung
            // username bikin baris dianggap beda → secret "sama" tapi dobel.
            $user = trim((string) $data['username']);
            $old  = trim((string) ($data['old_name'] ?? '')) ?: $user;

            if ($old !== $user) {
                foreach (['radcheck', 'radreply', 'radusergroup'] as $t) {
                    $conn->table($t)->where('username', $old)->update(['username' => $user]);
                }
            }

            $this->upsertAttr($conn, 'radcheck', 'username', $user, 'Cleartext-Password', ':=', $data['password']);

            // Map ke group/profile
            $conn->table('radusergroup')->where('username', $user)->delete();
            if (!empty($data['group'])) {
                $conn->table('radusergroup')->insert([
                    'username' => $user, 'groupname' => $data['group'], 'priority' => 1,
                ]);
            }

            // Baris manajemen daloRADIUS: FreeRADIUS autentikasi dari radcheck, TAPI
            // daftar user di UI daloRADIUS dibaca dari tabel userinfo. Tanpa ini user
            // valid untuk login namun tak muncul di daloRADIUS. Best-effort (di-skip
            // bila server hanya FreeRADIUS tanpa tabel userinfo).
            $this->upsertUserinfo($conn, $user, $old);

            return back()->with('success', "User \"$user\" tersimpan.");
        });
    }

    public function deleteUser(Request $request)
    {
        $user = $request->input('username');
        return $this->run(function () use ($user) {
            $conn = $this->radius->connection();
            foreach (['radcheck', 'radreply', 'radusergroup'] as $t) {
                $conn->table($t)->where('username', $user)->delete();
            }
            // Hapus juga baris manajemen daloRADIUS (best-effort).
            try { $conn->table('userinfo')->where('username', $user)->delete(); } catch (\Throwable $e) {}
            return back()->with('success', "User \"$user\" dihapus.");
        });
    }

    // ==================== NAS (router: nas) ====================

    public function nas(Request $request)
    {
        $search     = trim((string) $request->input('search', ''));
        $typeFilter = trim((string) $request->input('type', ''));
        $perPage    = $this->perPage($request);

        [$rows, $error] = $this->guard(function () use ($search, $typeFilter, $perPage) {
            $conn = $this->radius->connection();
            $q = $conn->table('nas');
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('nasname', 'like', "%{$search}%")
                      ->orWhere('shortname', 'like', "%{$search}%");
                });
            }
            if ($typeFilter !== '') $q->where('type', $typeFilter);
            return $q->orderBy('nasname')->paginate($perPage)->withQueryString();
        });

        $types = $this->nasTypes();
        return view('radius.nas', [
            'devices' => $rows, 'error' => $error, 'types' => $types,
            'search' => $search, 'typeFilter' => $typeFilter, 'perPage' => $perPage,
        ]);
    }

    /** Nilai distinct tipe NAS (untuk dropdown filter). */
    private function nasTypes(): array
    {
        try {
            return $this->radius->connection()->table('nas')
                ->whereNotNull('type')->where('type', '!=', '')
                ->distinct()->orderBy('type')->pluck('type')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function bulkDeleteNas(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (!$ids) return back()->with('info', 'Tidak ada NAS dipilih.');
        return $this->run(function () use ($ids) {
            $this->radius->connection()->table('nas')->whereIn('id', $ids)->delete();
            return back()->with('success', count($ids) . ' NAS dihapus.');
        });
    }

    public function saveNas(Request $request)
    {
        $data = $request->validate([
            'id'          => 'nullable|integer',
            'nasname'     => 'required|string|max:128', // IP / hostname NAS
            'shortname'   => 'nullable|string|max:32',
            'type'        => 'nullable|string|max:30',
            'ports'       => 'nullable|integer',
            'secret'      => 'required|string|max:60',
            'server'      => 'nullable|string|max:64',
            'community'   => 'nullable|string|max:50',
            'description' => 'nullable|string|max:200', // komentar
            // Kredensial API MikroTik (untuk putus sesi langsung ke NAS ini).
            'api_port'    => 'nullable|integer|min:1|max:65535',
            'api_user'    => 'nullable|string|max:64',
            'api_pass'    => 'nullable|string|max:128',
        ], [
            'nasname.required' => 'IP/host NAS wajib diisi.',
            'secret.required'  => 'Shared secret wajib diisi.',
        ]);

        return $this->run(function () use ($data, $request) {
            // Pastikan kolom api_* ada (skema daloRADIUS standar tak punya) agar kredensial
            // API MikroTik benar-benar tersimpan — syarat agar kick sesi bisa login ke NAS.
            $this->radius->ensureNasApiColumns();
            $conn = $this->radius->connection();
            // Simpan APA ADANYA (tanpa auto-isi default) — field kosong = NULL.
            $payload = [
                'nasname'     => $data['nasname'],
                'shortname'   => $data['shortname'] ?: null,
                'type'        => $data['type'] ?: null,
                'ports'       => $data['ports'] ?? null,
                'secret'      => $data['secret'],
                'server'      => $data['server'] ?: null,
                'community'   => $data['community'] ?: null,
                'description' => $data['description'] ?: null,
                'api_port'    => $data['api_port'] ?? null,
                'api_user'    => $data['api_user'] ?: null,
                'api_pass'    => $data['api_pass'] ?: null,
            ];
            if ($request->filled('id')) {
                $conn->table('nas')->where('id', $data['id'])->update($payload);
            } else {
                $conn->table('nas')->insert($payload);
            }
            return back()->with('success', 'NAS tersimpan.');
        });
    }

    public function deleteNas(Request $request)
    {
        $id = $request->input('id');
        return $this->run(function () use ($id) {
            $this->radius->connection()->table('nas')->where('id', $id)->delete();
            return back()->with('success', 'NAS dihapus.');
        });
    }

    // ==================== IP POOL (radippool) ====================

    public function pools(Request $request)
    {
        $search  = trim((string) $request->input('search', ''));
        $usage   = trim((string) $request->input('usage', '')); // '', 'used', 'free'
        $perPage = $this->perPage($request);

        [$rows, $error] = $this->guard(function () use ($search, $usage, $perPage, $request) {
            $conn = $this->radius->connection();
            // Pool biasanya sedikit (puluhan) walau barisnya ribuan → agregasi semua
            // lalu filter usage & paginate di PHP (aman & akurat).
            $agg = $conn->table('radippool')
                ->when($search !== '', fn($q) => $q->where('pool_name', 'like', "%{$search}%"))
                // "terpakai" = lease AKTIF (expiry_time > NOW), BUKAN sekadar username pernah terisi.
                // sqlippool mengalokasikan ulang baris dgn expiry_time < NOW, jadi itulah IP bebas.
                ->selectRaw('pool_name, COUNT(*) total, SUM(expiry_time > NOW()) terpakai, MIN(framedipaddress) ip_min, MAX(framedipaddress) ip_max')
                ->groupBy('pool_name')->orderBy('pool_name')->get();

            if ($usage === 'used')      $agg = $agg->filter(fn($r) => (int) $r->terpakai > 0);
            elseif ($usage === 'free')  $agg = $agg->filter(fn($r) => (int) $r->terpakai === 0);
            $agg = $agg->values();

            $total = $agg->count();
            $page  = LengthAwarePaginator::resolveCurrentPage();
            $items = $agg->forPage($page, $perPage)->values();

            return new LengthAwarePaginator($items, $total, $perPage, $page, [
                'path' => $request->url(), 'query' => $request->query(),
            ]);
        });

        return view('radius.pools', [
            'pools' => $rows, 'error' => $error,
            'search' => $search, 'usage' => $usage, 'perPage' => $perPage,
        ]);
    }

    public function bulkDeletePools(Request $request)
    {
        $names = array_values(array_filter((array) $request->input('pool_names', [])));
        if (!$names) return back()->with('info', 'Tidak ada pool dipilih.');
        return $this->run(function () use ($names) {
            $this->radius->connection()->table('radippool')->whereIn('pool_name', $names)->delete();
            return back()->with('success', count($names) . ' pool dihapus.');
        });
    }

    public function savePool(Request $request)
    {
        $data = $request->validate([
            'pool_name' => 'required|string|max:30',
            'ip_start'  => 'required|ipv4',
            'ip_end'    => 'required|ipv4',
        ], [
            'pool_name.required' => 'Nama pool wajib diisi.',
            'ip_start.required'  => 'IP awal wajib diisi.',
            'ip_start.ipv4'      => 'IP awal tidak valid.',
            'ip_end.ipv4'        => 'IP akhir tidak valid.',
        ]);

        return $this->run(function () use ($data) {
            $start = ip2long($data['ip_start']);
            $end   = ip2long($data['ip_end']);
            if ($start === false || $end === false || $end < $start) {
                return back()->with('error', 'Rentang IP tidak valid (IP akhir harus ≥ IP awal).');
            }
            if (($end - $start) > 5000) {
                return back()->with('error', 'Rentang terlalu besar (maks 5000 IP sekali tambah).');
            }
            $conn = $this->radius->connection();
            $existing = $conn->table('radippool')->where('pool_name', $data['pool_name'])
                ->pluck('framedipaddress')->flip();
            $insert = [];
            for ($ip = $start; $ip <= $end; $ip++) {
                $addr = long2ip($ip);
                if (isset($existing[$addr])) continue; // lewati yg sudah ada
                $insert[] = [
                    'pool_name'        => $data['pool_name'],
                    'framedipaddress'  => $addr,
                    'nasipaddress'     => '',
                    'calledstationid'  => '',
                    'callingstationid' => '',
                    'expiry_time'      => null,
                    'username'         => '',
                    'pool_key'         => '0',
                ];
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                $conn->table('radippool')->insert($chunk);
            }
            return back()->with('success', count($insert) . ' IP ditambahkan ke pool "' . $data['pool_name'] . '".');
        });
    }

    public function deletePool(Request $request)
    {
        $name = $request->input('pool_name');
        return $this->run(function () use ($name) {
            $this->radius->connection()->table('radippool')->where('pool_name', $name)->delete();
            return back()->with('success', "Pool \"$name\" dihapus.");
        });
    }

    // ==================== PAKET INTERNET (billing Package + profile RADIUS) ====================

    /**
     * Daftar paket internet (billing) dengan opsi tambah/edit langsung memilih
     * profile dari RADIUS (groupname radgroupreply) sebagai mikrotik_profile paket.
     */
    public function packages(Request $request)
    {
        $search  = trim((string) $request->input('search', ''));
        $perPage = $this->perPage($request);

        // Paket admin/ISP saja (bukan milik reseller), koneksi default = perusahaan aktif.
        $q = Package::with('regional')->withCount('customers')->whereNull('reseller_id');
        if ($search !== '') {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhere('mikrotik_profile', 'like', "%{$search}%");
            });
        }
        $packages = $q->orderBy('name')->paginate($perPage)->withQueryString();

        // Daftar profile RADIUS (distinct groupname dari radgroupreply) untuk dropdown.
        [$groups, $error] = $this->guard(function () {
            return $this->radius->connection()->table('radgroupreply')
                ->select('groupname')->distinct()->orderBy('groupname')->pluck('groupname')->all();
        });
        $groups = $groups ?? [];

        $regionals = Regional::active()->orderBy('name')->get();

        return view('radius.packages', [
            'packages' => $packages, 'groups' => $groups, 'regionals' => $regionals,
            'error' => $error, 'search' => $search, 'perPage' => $perPage,
        ]);
    }

    /** Tambah / ubah paket internet. Profile diambil dari RADIUS (mikrotik_profile). */
    public function savePackage(Request $request)
    {
        $data = $request->validate([
            'id'               => 'nullable|integer',
            'name'             => 'required|string|max:100',
            'description'      => 'nullable|string',
            'type'             => 'required|in:pppoe,static,hotspot',
            'price'            => 'required|numeric|min:0',
            'billing_cycle'    => 'required|integer|min:1',
            'mikrotik_profile' => 'required|string|max:100',
            'regional_id'      => 'nullable|exists:regionals,id|required_unless:is_official,1',
            'speed_limit'      => 'nullable|string|max:100',
            'is_active'        => 'boolean',
            'is_official'      => 'boolean',
        ], [
            'mikrotik_profile.required'   => 'Profile RADIUS wajib dipilih.',
            'regional_id.required_unless' => 'Regional wajib dipilih (kecuali paket official).',
        ]);

        $payload = [
            'name'             => $data['name'],
            'description'      => $data['description'] ?? null,
            'type'             => $data['type'],
            'price'            => $data['price'],
            'billing_cycle'    => $data['billing_cycle'],
            'mikrotik_profile' => $data['mikrotik_profile'],
            'regional_id'      => $data['regional_id'] ?? null,
            'speed_limit'      => $data['speed_limit'] ?? null,
            'is_active'        => $request->boolean('is_active', true),
            'is_official'      => $request->boolean('is_official'),
        ];
        // Paket official → tidak terikat regional.
        if ($payload['is_official']) $payload['regional_id'] = null;

        if (!empty($data['id'])) {
            $package = Package::whereNull('reseller_id')->findOrFail($data['id']);
            $package->update($payload);
            $msg = "Paket \"{$package->name}\" diperbarui.";
        } else {
            $payload['reseller_id'] = null;
            $package = Package::create($payload);
            $msg = "Paket \"{$package->name}\" ditambahkan.";
        }

        return redirect()->route('radius.packages.index')->with('success', $msg);
    }

    /** Hapus paket internet (jika tak dipakai pelanggan / invoice). */
    public function deletePackage(Request $request)
    {
        $package = Package::whereNull('reseller_id')->findOrFail($request->input('id'));
        if ($package->customers()->count() > 0) {
            return back()->with('error', "Paket \"{$package->name}\" tidak bisa dihapus karena masih digunakan pelanggan.");
        }
        if ($package->invoices()->count() > 0) {
            return back()->with('error', "Paket \"{$package->name}\" tidak bisa dihapus karena sudah punya invoice.");
        }
        $name = $package->name;
        $package->delete();
        return back()->with('success', "Paket \"$name\" dihapus.");
    }

    /**
     * Daftar user yang SEDANG online (sesi aktif) dari tabel radacct
     * (acctstoptime IS NULL). READ-ONLY. Filter: search username/IP/MAC.
     */
    public function online(Request $request)
    {
        $search  = trim((string) $request->input('search', ''));
        $perPage = $this->perPage($request);

        [$rows, $error] = $this->guard(function () use ($search, $perPage) {
            $conn = $this->radius->connection();
            $q = $this->radius->freshOpen($conn->table('radacct')->whereNull('acctstoptime'));
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('username', 'like', "%{$search}%")
                      ->orWhere('framedipaddress', 'like', "%{$search}%")
                      ->orWhere('callingstationid', 'like', "%{$search}%")
                      ->orWhere('nasipaddress', 'like', "%{$search}%");
                });
            }
            return $q->orderByDesc('acctstarttime')
                ->select([
                    'radacctid', 'username', 'nasipaddress', 'framedipaddress',
                    'callingstationid', 'acctstarttime', 'acctsessiontime',
                    'acctinputoctets', 'acctoutputoctets', 'acctsessionid',
                ])
                ->paginate($perPage)->withQueryString();
        });

        // Total online (tanpa filter) untuk kartu ringkasan.
        [$totalOnline] = $this->guard(function () {
            return (int) $this->radius->freshOpen(
                $this->radius->connection()->table('radacct')->whereNull('acctstoptime')
            )->count();
        });

        // Map username → nama pelanggan (lintas DB A & B) untuk baris yang tampil.
        $names = [];
        if ($rows) {
            $usernames = collect($rows->items())->pluck('username')
                ->filter()->map(fn ($u) => trim((string) $u))->unique()->values()->all();
            if ($usernames) {
                foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $db) {
                    try {
                        \App\Models\Customer::on($db)->whereIn('pppoe_username', $usernames)
                            ->get(['pppoe_username', 'name', 'customer_id'])
                            ->each(function ($c) use (&$names) {
                                $u = trim((string) $c->pppoe_username);
                                if ($u !== '' && !isset($names[$u])) {
                                    $names[$u] = trim(($c->customer_id ? $c->customer_id . ' — ' : '') . $c->name);
                                }
                            });
                    } catch (\Throwable $e) { /* abaikan per-DB */ }
                }
            }
        }

        return view('radius.online', [
            'sessions'    => $rows,
            'error'       => $error,
            'search'      => $search,
            'perPage'     => $perPage,
            'totalOnline' => $totalOnline,
            'names'       => $names,
        ]);
    }

    // ==================== HELPER ====================

    /** Nama-nama group/profile (untuk dropdown). */
    private function groupNames(): array
    {
        try {
            return $this->radius->connection()->table('radgroupreply')
                ->distinct()->orderBy('groupname')->pluck('groupname')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Nama-nama pool (untuk dropdown Framed-Pool di profile). */
    private function poolNames(): array
    {
        try {
            return $this->radius->connection()->table('radippool')
                ->distinct()->orderBy('pool_name')->pluck('pool_name')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Susun string Mikrotik-Rate-Limit dari field terstruktur form.
     * Format MikroTik: rx/tx [burst-rx/burst-tx thresh-rx/thresh-tx time-rx/time-tx [priority]]
     * (rx = upload, tx = download pada PPPoE).
     *  - mode "upto"  → hanya rx/tx (limit maksimum biasa).
     *  - mode "burst" → tambah burst, threshold, time (semua wajib) + priority (opsional).
     * @return array{0:string,1:?string} [rateLimitString, errorMessage]
     */
    private function composeRateLimit(array $d): array
    {
        $up   = trim((string) ($d['limit_up'] ?? ''));
        $down = trim((string) ($d['limit_down'] ?? ''));

        // Tidak ada limit sama sekali → kosongkan atribut (unlimited).
        if ($up === '' && $down === '') return ['', null];
        if ($up === '' || $down === '') {
            return ['', 'Limit Up dan Down harus diisi keduanya.'];
        }

        $base = "$up/$down";
        $mode = $d['limit_mode'] ?? 'upto';
        if ($mode !== 'burst') {
            return [$base, null]; // Up To sederhana
        }

        // Mode burst: seluruh field burst wajib lengkap.
        $bu = trim((string) ($d['burst_up'] ?? ''));   $bd = trim((string) ($d['burst_down'] ?? ''));
        $tu = trim((string) ($d['thresh_up'] ?? ''));  $td = trim((string) ($d['thresh_down'] ?? ''));
        $wu = trim((string) ($d['time_up'] ?? ''));    $wd = trim((string) ($d['time_down'] ?? ''));
        foreach ([$bu, $bd, $tu, $td, $wu, $wd] as $v) {
            if ($v === '') {
                return ['', 'Mode Burst: Burst, Threshold, dan Time (Up & Down) wajib diisi semua.'];
            }
        }
        $rate = "$base $bu/$bd $tu/$td $wu/$wd";
        $prio = trim((string) ($d['priority'] ?? ''));
        if ($prio !== '') $rate .= " $prio";
        return [$rate, null];
    }

    /**
     * Pecah string Mikrotik-Rate-Limit jadi komponen untuk mengisi form edit.
     * Kebalikan composeRateLimit().
     */
    private function parseRateLimit(?string $rate): array
    {
        $out = [
            'limit_mode' => 'upto', 'limit_up' => '', 'limit_down' => '',
            'burst_up' => '', 'burst_down' => '', 'thresh_up' => '', 'thresh_down' => '',
            'time_up' => '', 'time_down' => '', 'priority' => '',
        ];
        $rate = trim((string) $rate);
        if ($rate === '') return $out;

        $tok = preg_split('/\s+/', $rate);
        $pair = function ($s) {
            $p = explode('/', (string) $s);
            return [$p[0] ?? '', $p[1] ?? ($p[0] ?? '')];
        };
        [$out['limit_up'], $out['limit_down']] = $pair($tok[0] ?? '');
        if (count($tok) >= 4) {
            $out['limit_mode'] = 'burst';
            [$out['burst_up'],  $out['burst_down']]  = $pair($tok[1]);
            [$out['thresh_up'], $out['thresh_down']] = $pair($tok[2]);
            [$out['time_up'],   $out['time_down']]   = $pair($tok[3]);
            if (isset($tok[4])) $out['priority'] = $tok[4];
        }
        return $out;
    }

    /**
     * Upsert baris di tabel `userinfo` daloRADIUS supaya user tampil di UI daloRADIUS
     * (List Users). Best-effort: bila tabel/kolom tidak ada (mis. FreeRADIUS murni),
     * diabaikan agar tidak menggagalkan penulisan radcheck yang sudah berhasil.
     */
    private function upsertUserinfo($conn, string $user, ?string $old = null): void
    {
        try {
            $schema = $conn->getSchemaBuilder();
            if (!$schema->hasTable('userinfo')) return;

            // Ikut pindahkan bila username di-rename.
            if ($old && $old !== $user) {
                $conn->table('userinfo')->where('username', $old)->update(['username' => $user]);
            }

            $now = now()->format('Y-m-d H:i:s');
            $exists = $conn->table('userinfo')->where('username', $user)->exists();
            if ($exists) {
                // Set kolom update hanya bila kolomnya ada.
                $upd = [];
                if ($schema->hasColumn('userinfo', 'updatedate')) $upd['updatedate'] = $now;
                if ($schema->hasColumn('userinfo', 'updateby'))   $upd['updateby']   = 'billing';
                if ($upd) $conn->table('userinfo')->where('username', $user)->update($upd);
            } else {
                $ins = ['username' => $user];
                if ($schema->hasColumn('userinfo', 'creationdate')) $ins['creationdate'] = $now;
                if ($schema->hasColumn('userinfo', 'creationby'))   $ins['creationby']   = 'billing';
                $conn->table('userinfo')->insert($ins);
            }
        } catch (\Throwable $e) {
            // userinfo opsional — abaikan bila gagal.
        }
    }

    /**
     * Upsert satu baris atribut (radcheck/radgroupreply). Bila value kosong,
     * baris atribut dihapus (mis. hapus Framed-Pool bila tak dipilih).
     */
    private function upsertAttr($conn, string $table, string $keyCol, string $keyVal, string $attr, string $op, string $value): void
    {
        if ($value === '' || $value === null) {
            $conn->table($table)->where($keyCol, $keyVal)->where('attribute', $attr)->delete();
            return;
        }
        // Pastikan TEPAT 1 baris: kalau ada kembaran, sisakan id terkecil & hapus sisanya
        // (cegah secret dobel). Lalu update bila ada, insert bila belum ada.
        $ids = $conn->table($table)->where($keyCol, $keyVal)->where('attribute', $attr)
            ->orderBy('id')->pluck('id');
        if ($ids->count() > 1) {
            $conn->table($table)->whereIn('id', $ids->slice(1)->all())->delete();
        }
        if ($ids->isEmpty()) {
            $conn->table($table)->insert([$keyCol => $keyVal, 'attribute' => $attr, 'op' => $op, 'value' => $value]);
        } else {
            $conn->table($table)->where('id', $ids->first())->update(['op' => $op, 'value' => $value]);
        }
    }

    /**
     * Jalankan closure baca-data; kembalikan [hasil, pesanError]. Dipakai halaman
     * list supaya server RADIUS mati tidak bikin 500 — hanya tampil peringatan.
     */
    private function guard(callable $cb): array
    {
        if (!$this->radius->enabled()) {
            return [null, 'Integrasi RADIUS belum diaktifkan. Aktifkan & atur di menu Koneksi Server.'];
        }
        try {
            return [$cb(), null];
        } catch (\Throwable $e) {
            return [null, 'Gagal mengambil data dari server RADIUS: ' . $e->getMessage()];
        }
    }

    /** Jalankan closure tulis-data; tangkap error jadi flash message. */
    private function run(callable $cb)
    {
        try {
            return $cb();
        } catch (\Throwable $e) {
            return back()->with('error', 'Operasi RADIUS gagal: ' . $e->getMessage());
        }
    }
}
