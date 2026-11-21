<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\MikrotikService;
use App\Services\OltService;
use App\Services\RadiusService;
use Illuminate\Http\Request;

/**
 * Endpoint untuk aplikasi NOC Online (mandiri). Billing bertindak sebagai
 * "eksekutor probe" karena punya kredensial + reachability ke OLT/MikroTik/RADIUS.
 * Auth: header x-api-key == config('services.wa_gateway.key') (sama dgn CS Online).
 * READ-ONLY / diagnostik — tidak mengubah data.
 */
class NocController extends Controller
{
    private function authorized(Request $request): bool
    {
        $key = $request->header('x-api-key');
        return $key && hash_equals((string) config('services.wa_gateway.key'), (string) $key);
    }

    /**
     * GET /webhook/noc/diagnose?q=<id|hp|pppoe>
     * Bundel diagnosa: data teknis + status PPPoE(RADIUS) + redaman ONU(OLT) + ping(MikroTik).
     */
    public function diagnose(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);

        [$cust, $conn] = $this->findCustomer($request);
        if (!$cust) return response()->json(['ok' => false, 'error' => 'not_found']);

        $cust->loadMissing(['package:id,name', 'zone:id,name', 'mikrotikDevice', 'oltDevice']);

        $out = [
            'ok'       => true,
            'customer' => [
                'customer_id' => $cust->customer_id,
                'name'        => $cust->name,
                'package'     => $cust->package->name ?? null,
                'zone'        => $cust->zone->name ?? null,
                'status'      => $cust->status,
                'service'     => $cust->service_status,
                'conn_type'   => $cust->connection_type,
                'pppoe'       => $cust->pppoe_username,
                'ip'          => $cust->ip_address,
                'olt'         => $cust->oltDevice->name ?? null,
                'olt_port'    => $cust->olt_port,
                'onu_id'      => $cust->olt_ont_id,
                'mikrotik'    => $cust->mikrotikDevice->name ?? null,
                'company'     => $conn === CompanyContext::CONNECTION_B ? 'B' : 'A',
            ],
            'pppoe'   => $this->probePppoe($cust),
            'onu'     => $this->probeOnu($cust),
            'ping'    => $this->probePing($cust),
            'modem'   => $this->probeModem($cust),
        ];

        return response()->json($out);
    }

    /**
     * GET /webhook/noc/traceroute?q=<id|hp|pppoe>  → traceroute MikroTik ke IP pelanggan.
     * (IP PPPoE pelanggan hanya terlihat dari dalam jaringan, jadi dijalankan via MikroTik.)
     */
    public function traceroute(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        [$cust] = $this->findCustomer($request);
        if (!$cust) return response()->json(['ok' => false, 'error' => 'not_found']);
        $cust->loadMissing('mikrotikDevice');

        // Target: IP RADIUS aktif (kalau ada) → else ip_address static.
        $target = $cust->ip_address;
        try {
            $st = app(RadiusService::class)->userStatus($cust->pppoe_username);
            if (!empty($st['address'])) $target = $st['address'];
        } catch (\Throwable) {}

        if (!$target) return response()->json(['ok' => false, 'error' => 'no_ip', 'message' => 'Pelanggan tidak sedang online / tanpa IP.']);
        $device = $cust->mikrotikDevice;
        if (!$device) return response()->json(['ok' => false, 'error' => 'no_router']);

        $svc = new MikrotikService();
        try {
            if (!$svc->connect($device)) return response()->json(['ok' => false, 'error' => 'router_unreachable', 'message' => $svc->getLastError()]);
            $tr = $svc->traceroute($target, 3);
            $svc->disconnect();
            return response()->json(['ok' => $tr['success'], 'target' => $target, 'router' => $device->name, 'hops' => $tr['hops'], 'error' => $tr['error']]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'exception', 'message' => $e->getMessage()]);
        }
    }

    /**
     * GET /webhook/noc/isolir-leak → daftar pelanggan isolir yang memakai IP pool
     * BUKAN milik pool isolir (lolos isolir). NOC memakai ini untuk mendeteksi.
     */
    public function isolirLeak(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        try {
            $leaks = app(RadiusService::class)->detectIsolirPoolLeak();
            // Perkaya dgn nama pelanggan (lintas-DB).
            foreach ($leaks as &$l) {
                $l['name'] = null;
                foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
                    $nm = Customer::on($c)->where('pppoe_username', $l['username'])->value('name');
                    if ($nm) { $l['name'] = $nm; break; }
                }
            }
            return response()->json(['ok' => true, 'leaks' => $leaks, 'count' => count($leaks)]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /webhook/noc/fix-isolir { username } → perbaiki 1 pelanggan isolir yg bocor:
     * terapkan ulang group ISOLIR + putus sesi aktif (via RADIUS/NAS & MikroTik).
     */
    public function fixIsolir(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        $username = trim((string) $request->input('username'));
        if ($username === '') return response()->json(['ok' => false, 'error' => 'username wajib']);

        $cust = null;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
            $cust = Customer::on($c)->where('pppoe_username', $username)->first();
            if ($cust) break;
        }

        $radius = app(RadiusService::class);
        $kicked = 0; $applied = [];
        try {
            if ($cust) {
                $cust->loadMissing(['mikrotikDevice', 'package']);
                $applied = $this->applyIsolir($cust);                 // MikroTik ATAU RADIUS sesuai device
                try { $kicked = (int) $radius->disconnectUser($username, $cust); } catch (\Throwable) {}
            } else {
                $kicked = (int) $radius->disconnectUser($username, null);
            }
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        $stillOnline = count($radius->userSessions($username)) > 0;
        $resp = ['ok' => true, 'username' => $username, 'name' => $cust->name ?? null,
            'status' => $cust->status ?? null, 'service_status' => $cust->service_status ?? null,
            'applied' => $applied, 'kicked' => $kicked, 'still_online' => $stillOnline];
        if ($kicked === 0 || $stillOnline) $resp['diag'] = $radius->kickDiagnostics($username);
        return response()->json($resp);
    }

    /**
     * Terapkan ISOLIR ke 1 pelanggan sesuai jalurnya:
     *  - MikroTik dgn RADIUS aktif (use_radius) → HANYA RADIUS (group ISOLIR).
     *  - MikroTik lama (non-radius) / static    → push profil/alamat ISOLIR ke MikroTik.
     * @return array<int,string> daftar jalur yang dipakai: ['radius'] / ['mikrotik'].
     */
    private function applyIsolir(Customer $cust): array
    {
        $applied = [];
        $device   = $cust->mikrotikDevice;
        $cIsStatic = $cust->connection_type === 'static' || (empty($cust->pppoe_username) && !empty($cust->ip_address));
        $useRadius = $device && $device->use_radius && !$cIsStatic;

        if ($useRadius) {
            // Pelanggan di MikroTik radius-aktif → cukup RADIUS.
            try { app(RadiusService::class)->isolir($cust); $applied[] = 'radius'; } catch (\Throwable) {}
            return $applied;
        }

        // MikroTik lama / static → push ISOLIR langsung ke MikroTik.
        try {
            $svc = new \App\Services\MikrotikService();
            $devices = $device ? collect([$device]) : \App\Models\MikrotikDevice::where('is_active', true)->where('use_radius', false)->get();
            foreach ($devices as $dev) {
                if ($svc->connect($dev)) {
                    if ($cIsStatic && $cust->ip_address) $svc->applyStaticAddressList($cust->ip_address, false, $cust->name);
                    elseif ($cust->pppoe_username)       $svc->setUserProfile($cust->pppoe_username, 'ISOLIR');
                    $svc->disconnect();
                    $applied[] = 'mikrotik';
                }
            }
        } catch (\Throwable) {}
        // RADIUS hanya bila memang berlaku (pelanggan tanpa device / device radius).
        $radius = app(RadiusService::class);
        if ($radius->appliesTo($cust)) { try { $radius->isolir($cust); $applied[] = 'radius'; } catch (\Throwable) {} }
        return array_values(array_unique($applied));
    }

    /**
     * GET /webhook/noc/network-anomalies → IP bentrok + salah pool/paket (sesi aktif).
     * NOC memakai ini untuk deteksi berkala.
     */
    public function networkAnomalies(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        try {
            $radius = app(RadiusService::class);
            $conflicts = $radius->detectIpConflicts();
            $mismatch  = $radius->detectPoolMismatch();

            // Perkaya nama pelanggan (lintas-DB) — kumpulkan semua username lalu map sekali.
            $usernames = [];
            foreach ($conflicts as $c) foreach ($c['users'] as $u) $usernames[$u['username']] = true;
            foreach ($mismatch as $m) $usernames[$m['username']] = true;
            $names = $this->nameMap(array_keys($usernames));
            foreach ($conflicts as &$c) foreach ($c['users'] as &$u) $u['name'] = $names[$u['username']] ?? null;
            unset($c, $u);
            foreach ($mismatch as &$m) $m['name'] = $names[$m['username']] ?? null;
            unset($m);

            return response()->json(['ok' => true, 'ip_conflicts' => $conflicts, 'pool_mismatch' => $mismatch,
                'count' => count($conflicts) + count($mismatch)]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /webhook/noc/isolir-audit → audit kesesuaian status vs pool:
     *  - off_not_isolated : pelanggan OFF (off_sementara/inactive) yang BELUM terisolir
     *    (service_status≠isolir) atau masih online di pool non-isolir.
     *  - active_on_isolir : pelanggan AKTIF yang justru memakai IP pool ISOLIR.
     */
    public function isolirAudit(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        try {
            $radius   = app(RadiusService::class);
            $poolIps  = $radius->isolirPoolIps();          // IP milik pool isolir
            $sessions = $radius->openSessionMap();          // username → IP aktif

            $offNot = [];
            $activeOnIsolir = [];

            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
                // (a) Pelanggan OFF yang belum benar-benar terisolir.
                try {
                    Customer::on($conn)
                        ->whereIn('status', ['off_sementara', 'inactive'])
                        ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                        ->get(['name', 'pppoe_username', 'status', 'service_status'])
                        ->each(function ($c) use (&$offNot, $sessions, $poolIps) {
                            $ip = $sessions[$c->pppoe_username] ?? null;
                            $onlineNonIsolir = $ip && !empty($poolIps) && !isset($poolIps[$ip]);
                            // Belum ditandai isolir di billing, ATAU sedang online di pool non-isolir.
                            if ($c->service_status !== 'isolir' || $onlineNonIsolir) {
                                $offNot[] = ['username' => $c->pppoe_username, 'name' => $c->name,
                                    'status' => $c->status, 'service_status' => $c->service_status,
                                    'ip' => $ip, 'reason' => $onlineNonIsolir ? 'online di pool non-isolir' : 'service_status≠isolir'];
                            }
                        });
                } catch (\Throwable) {}
            }

            // (b) Pelanggan AKTIF yang IP sesinya di pool ISOLIR → cari pemilik username.
            if (!empty($poolIps)) {
                $onIsolirUsers = [];
                foreach ($sessions as $u => $ip) { if (isset($poolIps[$ip])) $onIsolirUsers[$u] = $ip; }
                if ($onIsolirUsers) {
                    foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
                        try {
                            Customer::on($conn)
                                ->whereIn('pppoe_username', array_keys($onIsolirUsers))
                                ->where('status', 'active')->where('service_status', 'aktif')
                                ->get(['name', 'pppoe_username'])
                                ->each(function ($c) use (&$activeOnIsolir, $onIsolirUsers) {
                                    $activeOnIsolir[] = ['username' => $c->pppoe_username, 'name' => $c->name,
                                        'ip' => $onIsolirUsers[$c->pppoe_username] ?? null];
                                });
                        } catch (\Throwable) {}
                    }
                }
            }

            return response()->json(['ok' => true, 'off_not_isolated' => $offNot, 'active_on_isolir' => $activeOnIsolir,
                'count' => count($offNot) + count($activeOnIsolir), 'isolir_pool_known' => !empty($poolIps)]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /webhook/noc/fix-reactivate { username } → pulihkan pelanggan AKTIF yang nyangkut
     * di pool isolir: buka isolir di RADIUS (group paket) + kick sesi agar re-dial ke pool paket.
     */
    public function fixReactivate(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        $username = trim((string) $request->input('username'));
        if ($username === '') return response()->json(['ok' => false, 'error' => 'username wajib']);

        $cust = null;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
            $cust = Customer::on($c)->where('pppoe_username', $username)->first();
            if ($cust) break;
        }
        $radius = app(RadiusService::class);
        $kicked = 0;
        try {
            if ($cust) { $radius->openIsolir($cust); }      // kembalikan ke group paket + kick
            try { $kicked = (int) $radius->disconnectUser($username, $cust); } catch (\Throwable) {}
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        return response()->json(['ok' => true, 'username' => $username, 'name' => $cust->name ?? null, 'kicked' => $kicked]);
    }

    /**
     * GET /webhook/noc/paid-still-isolir → pelanggan berstatus ISOLIR tapi TIDAK punya
     * tagihan jatuh tempo (sudah bayar) → mestinya sudah aktif. Kandidat untuk dipulihkan.
     */
    public function paidStillIsolir(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        $list = [];
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                Customer::on($conn)
                    ->where('service_status', 'isolir')
                    ->where('status', 'active') // off sementara/permanen dikecualikan (sengaja isolir)
                    ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                    ->get(['id', 'name', 'pppoe_username'])
                    ->each(function ($c) use (&$list, $conn) {
                        $overdue = \App\Models\Invoice::on($conn)->where('customer_id', $c->id)
                            ->whereIn('status', ['unpaid', 'overdue'])
                            ->where(function ($q) {
                                $q->where(fn($qq) => $qq->whereNotNull('due_at')->where('due_at', '<', now()))
                                  ->orWhere(fn($qq) => $qq->whereNull('due_at')->where('due_date', '<', today()));
                            })
                            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
                            ->exists();
                        if (!$overdue) $list[] = ['username' => $c->pppoe_username, 'name' => $c->name];
                    });
            } catch (\Throwable) {}
        }
        return response()->json(['ok' => true, 'items' => $list, 'count' => count($list)]);
    }

    /**
     * POST /webhook/noc/fix-paid-isolir { username } → pulihkan pelanggan yang sudah bayar
     * tapi masih isolir: reactivateIfCleared (set aktif + group/pool PAKET + kick). Bila gerbang
     * bulan-berjalan menahan, terbitkan invoice bulan ini lalu cek ulang (seperti alur pay()).
     */
    public function fixPaidIsolir(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        $username = trim((string) $request->input('username'));
        if ($username === '') return response()->json(['ok' => false, 'error' => 'username wajib']);

        $cust = null;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
            $cust = Customer::on($c)->where('pppoe_username', $username)->first();
            if ($cust) break;
        }
        if (!$cust) return response()->json(['ok' => false, 'error' => 'not_found']);
        if ($cust->service_status !== 'isolir') return response()->json(['ok' => true, 'status' => 'not_isolated', 'name' => $cust->name]);

        $svc = app(\App\Services\InvoiceService::class);
        $status = $svc->reactivateIfCleared($cust);
        if ($status === 'blocked_current_month') {
            try { $svc->generateCurrentMonthFor($cust); $cust->refresh(); $status = $svc->reactivateIfCleared($cust); } catch (\Throwable) {}
        }
        return response()->json(['ok' => true, 'status' => $status, 'name' => $cust->name,
            'reactivated' => $status === 'reactivated']);
    }

    /**
     * GET /webhook/noc/inventory → daftar perangkat + kredensial untuk NOC akses LANGSUNG.
     * NOC menarik ini sekali lalu cache. READ-ONLY. Hanya x-api-key.
     * Mengembalikan: mikrotiks (A&B), olts (A&B), radius_db config.
     */
    public function inventory(Request $request)
    {
        if (!$this->authorized($request)) return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);

        $mikrotiks = []; $olts = [];
        foreach ([CompanyContext::CONNECTION_A => 'A', CompanyContext::CONNECTION_B => 'B'] as $conn => $co) {
            try {
                \App\Models\MikrotikDevice::on($conn)->where('is_active', true)
                    ->get(['id', 'name', 'host', 'port', 'username', 'password', 'use_radius', 'reseller_id'])
                    ->each(function ($d) use (&$mikrotiks, $co) {
                        $mikrotiks[] = [
                            'company' => $co, 'id' => $d->id, 'name' => $d->name, 'host' => $d->host,
                            'api_port' => (int) ($d->port ?: 8728), 'username' => $d->username,
                            'password' => $d->password, 'use_radius' => (bool) $d->use_radius,
                            'reseller_id' => $d->reseller_id,
                        ];
                    });
            } catch (\Throwable) {}
            try {
                \App\Models\OltDevice::on($conn)->where('is_active', true)
                    ->get(['id', 'name', 'host', 'port', 'snmp_port', 'snmp_community', 'snmp_version',
                           'username', 'password', 'enable_password', 'device_type', 'brand', 'connection_type'])
                    ->each(function ($d) use (&$olts, $co) {
                        $olts[] = [
                            'company' => $co, 'id' => $d->id, 'name' => $d->name, 'host' => $d->host,
                            'port' => (int) ($d->port ?: 23), 'snmp_port' => (int) ($d->snmp_port ?: 161),
                            'snmp_community' => $d->snmp_community, 'snmp_version' => $d->snmp_version,
                            'username' => $d->username, 'password' => $d->password,
                            'enable_password' => $d->enable_password, 'type' => $d->device_type ?: $d->brand,
                            'conn' => $d->connection_type,
                        ];
                    });
            } catch (\Throwable) {}
        }

        // NAS RADIUS + kredensial API MikroTik (tabel `nas` di RADIUS DB). Untuk pelanggan
        // di MikroTik use_radius, login API ada DI SINI (bukan di MikrotikDevice) → NOC pakai
        // ini untuk kick langsung.
        $nas = [];
        try {
            $rconn = app(RadiusService::class);
            if ($rconn->enabled()) {
                $rconn->connection()->table('nas')
                    ->get(['nasname', 'shortname', 'api_port', 'api_user', 'api_pass'])
                    ->each(function ($n) use (&$nas) {
                        if (empty($n->api_user)) return; // tanpa kredensial API → tak berguna utk kick
                        $nas[] = [
                            'host' => $n->nasname, 'name' => $n->shortname ?: $n->nasname,
                            'api_port' => (int) ($n->api_port ?: 8728),
                            'username' => $n->api_user, 'password' => (string) ($n->api_pass ?? ''),
                        ];
                    });
            }
        } catch (\Throwable) {}

        // Config RADIUS DB (agar NOC bisa baca radacct langsung).
        $radius = [
            'host'     => (string) setting('radius_db_host', ''),
            'port'     => (int) setting('radius_db_port', 3306),
            'database' => (string) setting('radius_db_name', 'radius'),
            'username' => (string) setting('radius_db_user', ''),
            'password' => (string) setting('radius_db_pass', ''),
            'enabled'  => (string) setting('radius_enabled', '0') === '1',
        ];

        return response()->json(['ok' => true, 'mikrotiks' => $mikrotiks, 'olts' => $olts, 'nas' => $nas,
            'radius_db' => $radius, 'generated_at' => now()->toDateTimeString()]);
    }

    /** Map pppoe_username → nama pelanggan (lintas-DB). */
    private function nameMap(array $usernames): array
    {
        $map = [];
        if (!$usernames) return $map;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
            try {
                Customer::on($c)->whereIn('pppoe_username', $usernames)->pluck('name', 'pppoe_username')
                    ->each(fn ($nm, $u) => $map[$u] = $map[$u] ?? $nm);
            } catch (\Throwable) {}
        }
        return $map;
    }

    // ── Probe helpers ──────────────────────────────────────────────────────────

    private function probePppoe(Customer $cust): array
    {
        if (!$cust->pppoe_username) return ['applicable' => false, 'reason' => 'Bukan PPPoE / tanpa username'];
        try {
            $radius = app(RadiusService::class);
            $st = $radius->userStatus($cust->pppoe_username);
            if (!($st['available'] ?? false)) return ['applicable' => true, 'available' => false, 'reason' => 'RADIUS tidak tersedia'];

            // Ambil SEMUA sesi aktif (bisa >1 — sesi ganda di NAS berbeda).
            $sessions = $radius->userSessions($cust->pppoe_username);
            $online = count($sessions) > 0 || ($st['online'] ?? false);

            return [
                'applicable' => true, 'available' => true,
                'online'   => (bool) $online,
                'ip'       => $st['address'] ?? ($sessions[0]['ip'] ?? null),
                'uptime'   => $st['uptime'] ?? ($sessions[0]['uptime'] ?? null),
                'sessions' => $sessions,             // daftar lengkap utk ditampilkan
                'count'    => count($sessions),
                'reason'   => $online ? null : 'Tidak ada sesi PPPoE aktif (OFFLINE)',
            ];
        } catch (\Throwable $e) {
            return ['applicable' => true, 'available' => false, 'reason' => $e->getMessage()];
        }
    }

    private function probeOnu(Customer $cust): array
    {
        if (!$cust->olt_device_id || !$cust->olt_port || !$cust->olt_ont_id)
            return ['applicable' => false, 'reason' => 'Pelanggan belum terkait ONU/OLT'];
        try {
            $olt = new OltService();
            if (!$cust->oltDevice || !$olt->connect($cust->oltDevice))
                return ['applicable' => true, 'ok' => false, 'reason' => 'Gagal terhubung ke OLT'];
            $p = $olt->getOnuPowerAttenuation($cust->olt_port, $cust->olt_ont_id);
            $olt->disconnect();

            $rx = $p['down']['onu_rx'] ?? null;          // sinyal diterima ONU (yg menentukan "bagus/jelek")
            $tx = $p['up']['onu_tx'] ?? null;
            $quality = null;
            if ($rx !== null) $quality = $rx >= -24 ? 'BAGUS' : ($rx >= -27 ? 'CUKUP' : 'LEMAH');
            return [
                'applicable' => true, 'ok' => (bool) ($p['success'] ?? false),
                'rx' => $rx, 'tx' => $tx, 'attenuation' => $p['down']['attenuation'] ?? null,
                'quality' => $quality, 'reason' => $p['message'] ?? null,
            ];
        } catch (\Throwable $e) {
            return ['applicable' => true, 'ok' => false, 'reason' => $e->getMessage()];
        }
    }

    private function probePing(Customer $cust): array
    {
        $radius = app(RadiusService::class);

        // Kumpulkan kandidat IP (dari sesi RADIUS aktif) + NAS tempat sesi itu berada.
        $sessions = [];
        try { $sessions = $radius->userSessions($cust->pppoe_username); } catch (\Throwable) {}
        $ips = [];
        foreach ($sessions as $s) { if (!empty($s['ip'])) $ips[$s['ip']] = $s['nas'] ?? null; }
        if (empty($ips) && $cust->ip_address) $ips[$cust->ip_address] = null; // static IP

        if (empty($ips)) return ['applicable' => true, 'ok' => false, 'reason' => 'Tidak ada IP aktif (PPPoE offline / belum konek)'];

        // Daftar router yang akan dicoba: device pelanggan + semua NAS dari sesi (login via kredensial NAS).
        $results = [];
        foreach ($ips as $ip => $nas) {
            $r = $this->pingVia($cust, $ip, $nas, $radius);
            $results[] = $r + ['ip' => $ip, 'nas' => $nas];
            if ($r['ok']) {
                // Begitu ada yang online, cukup — ambil yang online.
                return [
                    'applicable' => true, 'ok' => true, 'host' => $ip, 'via' => $r['via'],
                    'sent' => $r['sent'], 'received' => $r['received'], 'loss_pct' => $r['loss_pct'],
                    'avg' => $r['avg'], 'min' => $r['min'], 'max' => $r['max'],
                    'tried' => $results,
                ];
            }
        }
        // Semua gagal.
        return [
            'applicable' => true, 'ok' => false,
            'reason' => count($ips) > 1 ? 'Semua ' . count($ips) . ' IP/sesi tidak membalas ping' : 'IP pelanggan tidak membalas ping',
            'tried' => $results,
        ];
    }

    /** Ping 1 IP: coba router pelanggan dulu, lalu NAS (login via kredensial NAS di RADIUS). */
    private function pingVia(Customer $cust, string $ip, ?string $nasHost, RadiusService $radius): array
    {
        $candidates = [];
        if ($cust->mikrotikDevice) $candidates[] = ['dev' => $cust->mikrotikDevice, 'label' => 'router ' . $cust->mikrotikDevice->name];
        if ($nasHost) { $nasDev = $radius->nasApiDevice($nasHost); if ($nasDev) $candidates[] = ['dev' => $nasDev, 'label' => 'NAS ' . $nasHost]; }

        $lastReason = 'Tidak ada router/NAS yang bisa dipakai';
        foreach ($candidates as $c) {
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($c['dev'])) { $lastReason = $c['label'] . ' tidak terjangkau'; continue; }
                $r = $svc->ping($ip, 4);
                $svc->disconnect();
                return [
                    'ok' => (bool) $r['success'] && $r['received'] > 0, 'via' => $c['label'],
                    'sent' => $r['sent'], 'received' => $r['received'], 'loss_pct' => $r['packet_loss_pct'],
                    'avg' => $r['avg'], 'min' => $r['min'], 'max' => $r['max'],
                ];
            } catch (\Throwable $e) { $lastReason = $c['label'] . ': ' . $e->getMessage(); }
        }
        return ['ok' => false, 'via' => null, 'reason' => $lastReason, 'sent' => 0, 'received' => 0, 'loss_pct' => 100, 'avg' => null, 'min' => null, 'max' => null];
    }

    /**
     * Coba remote login ke modem pelanggan (HTTP port 80) dengan kredensial umum.
     * Dijalankan dari host billing — hanya berhasil bila IP modem reachable dari server.
     */
    private function probeModem(Customer $cust): array
    {
        $radius = app(RadiusService::class);
        $ip = null;
        try { $s = $radius->userSessions($cust->pppoe_username); if (!empty($s[0]['ip'])) $ip = $s[0]['ip']; } catch (\Throwable) {}
        $ip = $ip ?: $cust->ip_address;
        if (!$ip) return ['applicable' => false, 'reason' => 'Tidak ada IP modem'];

        // Cek port 80 terbuka dulu (cepat), lalu coba basic-auth beberapa kredensial.
        $open = @fsockopen($ip, 80, $errno, $errstr, 3);
        if (!$open) return ['applicable' => true, 'ok' => false, 'ip' => $ip, 'port80' => false, 'reason' => 'Port 80 tertutup / modem tak terjangkau dari server'];
        fclose($open);

        $creds = [['superadmin', 'superadmin'], ['admin', 'admin'], ['admin', 'pandawa567'], ['user', 'user']];
        $tried = [];
        foreach ($creds as [$u, $p]) {
            $ctx = stream_context_create(['http' => [
                'method' => 'GET', 'timeout' => 4, 'ignore_errors' => true,
                'header' => 'Authorization: Basic ' . base64_encode("$u:$p"),
            ]]);
            $body = @file_get_contents("http://{$ip}/", false, $ctx);
            $code = 0;
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $code = (int) $m[1];
            $ok = $code && $code !== 401 && $code !== 403;
            $tried[] = ['user' => $u, 'code' => $code ?: null];
            if ($ok) return ['applicable' => true, 'ok' => true, 'ip' => $ip, 'port80' => true, 'login' => "$u / $p", 'http' => $code, 'url' => "http://{$ip}/"];
        }
        return ['applicable' => true, 'ok' => false, 'ip' => $ip, 'port80' => true, 'url' => "http://{$ip}/",
                'reason' => 'Port 80 terbuka tapi tak ada kredensial umum yang cocok', 'tried' => $tried];
    }

    /** Cari pelanggan lintas-DB berdasar q (id/hp/pppoe). */
    private function findCustomer(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        if ($q === '') return [null, null];
        $digits = preg_replace('/\D/', '', $q);
        $phone  = $digits !== '' && strlen($digits) >= 6 ? ($digits[0] === '0' ? '62' . substr($digits, 1) : $digits) : '';

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
            $cust = Customer::on($c)->where(function ($w) use ($q, $phone) {
                $w->where('customer_id', $q)->orWhere('pppoe_username', $q);
                if ($phone !== '') $w->orWhere('whatsapp', $phone)->orWhere('whatsapp', 'like', '%' . substr($phone, -9));
            })->first();
            if ($cust) return [$cust, $c];
        }
        return [null, null];
    }
}
