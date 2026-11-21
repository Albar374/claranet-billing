<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MikrotikDevice;
use App\Models\Reseller;
use App\Services\CompanyContext;
use App\Services\InvoiceService;
use App\Services\MikrotikService;
use App\Exports\MissingInvoiceExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class MonitoringController extends Controller
{
    /**
     * Tampilkan semua sesi PPPoE aktif dari seluruh MikroTik (admin + reseller).
     */
    /**
     * Bersihkan comment /ppp/secret untuk ditampilkan: buang tag manajemen "MyPandawa"
     * beserta pemisah di depannya (comment yang ditulis sistem di-sanitasi spasi jadi '-').
     */
    private function cleanPppComment(?string $raw): string
    {
        $c = trim((string) $raw);
        if ($c === '') return '';
        $c = preg_replace('/^' . preg_quote(\App\Services\MikrotikService::MGMT_TAG, '/') . '[\s\-|]*/i', '', $c);
        return trim((string) $c, " -|\t");
    }

    /**
     * Kumpulkan sesi PPPoE live dari MikroTik + cocokkan ke pelanggan + terapkan filter
     * (reseller_id, mikrotik_id, q, match). Dipakai bersama oleh halaman & export Excel.
     * Return: sessions (sudah terfilter), deviceErrors, totalAll/matchedAll (snapshot sebelum
     * filter match), devicesScanned.
     */
    private function collectPppoeSessions(Request $request): array
    {
        $devicesQ = MikrotikDevice::with('reseller')->where('is_active', true)->orderBy('name');

        if ($rid = (int) $request->input('reseller_id')) {
            $devicesQ->where('reseller_id', $rid);
        }

        $devices = $devicesQ->get();

        $filterDeviceId = (int) $request->input('mikrotik_id');
        $iter = $filterDeviceId ? $devices->where('id', $filterDeviceId) : $devices;

        $sessions = [];
        $deviceErrors = [];

        foreach ($iter as $d) {
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($d)) {
                    $deviceErrors[] = $d->name . ' (gagal connect)';
                    continue;
                }
                // Comment tersimpan di /ppp/secret (bukan /ppp/active) → ambil sekali per device
                // lalu map username → comment untuk ditempel ke sesi aktif.
                $secretComments = [];
                foreach ($svc->getPPPoEUsers() as $sec) {
                    $nm = $sec['name'] ?? '';
                    if ($nm !== '') $secretComments[$nm] = $sec['comment'] ?? '';
                }
                foreach ($svc->getActiveSessions() as $s) {
                    $uname  = $s['name'] ?? '';
                    // Prioritas comment dari sesi aktif; kalau kosong pakai comment dari secret.
                    $rawCmt = $s['comment'] ?? '';
                    if ($rawCmt === '' && $uname !== '' && isset($secretComments[$uname])) {
                        $rawCmt = $secretComments[$uname];
                    }
                    $sessions[] = [
                        'mikrotik_id'    => $d->id,
                        'mikrotik_name'  => $d->name,
                        'reseller_name'  => $d->reseller?->name,
                        'username'       => $uname,
                        'ip'             => $s['address']    ?? '',
                        'mac'            => $s['caller-id']  ?? '',
                        'service'        => $s['service']    ?? '',
                        'uptime'         => $s['uptime']     ?? '',
                        'session_id'     => $s['session-id'] ?? '',
                        'encoding'       => $s['encoding']   ?? '',
                        'comment'        => $this->cleanPppComment($rawCmt),
                    ];
                }
            } catch (\Throwable $e) {
                $deviceErrors[] = $d->name . ' (' . $e->getMessage() . ')';
            } finally {
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        // Match dengan customers — cek di KEDUA perusahaan (A & B). PPPoE dianggap
        // "sudah ada pelanggan" bila terdaftar di A ATAU B; "belum terdaftar" hanya
        // bila tidak ada di keduanya. Prioritas tampilan = perusahaan aktif dulu.
        $usernames = collect($sessions)->pluck('username')->filter()->unique()->values()->all();
        $activeConn = \DB::getDefaultConnection();
        $order = $activeConn === CompanyContext::CONNECTION_B
            ? [CompanyContext::CONNECTION_B, CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        $companyLabelByConn = [
            CompanyContext::CONNECTION_A => 'Perusahaan A',
            CompanyContext::CONNECTION_B => 'Perusahaan B',
        ];

        $byUser = collect();
        foreach ($order as $conn) {
            try {
                Customer::on($conn)->whereIn('pppoe_username', $usernames)
                    ->get(['id', 'customer_id', 'name', 'pppoe_username', 'reseller_id'])
                    ->each(function ($c) use (&$byUser, $conn, $companyLabelByConn) {
                        // Jangan timpa match dari perusahaan yang lebih diprioritaskan.
                        if (!$byUser->has($c->pppoe_username)) {
                            $c->setAttribute('company_label', $companyLabelByConn[$conn]);
                            $byUser->put($c->pppoe_username, $c);
                        }
                    });
            } catch (\Throwable $e) { /* DB B mungkin tak tersedia — abaikan */ }
        }

        $sessions = array_map(function ($s) use ($byUser) {
            $c = $byUser->get($s['username']);
            $s['customer_id']    = $c?->customer_id;
            $s['customer_name']  = $c?->name;
            $s['company_label']  = $c?->company_label;   // Perusahaan A / B tempat pelanggan terdaftar
            $s['online']         = !empty($s['ip']);
            return $s;
        }, $sessions);

        // Filter cari
        if ($q = trim((string) $request->input('q', ''))) {
            $needle = strtolower($q);
            $sessions = array_values(array_filter($sessions, fn ($s) =>
                str_contains(strtolower((string) ($s['username']      ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['ip']            ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['mac']           ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['customer_name'] ?? '')), $needle) ||
                str_contains(strtolower((string) ($s['comment']       ?? '')), $needle)
            ));
        }

        // Snapshot jumlah SEBELUM filter match diterapkan, supaya kartu statistik
        // tetap menampilkan total & cocok yang sebenarnya (bukan hasil sub-filter).
        $totalAll   = count($sessions);
        $matchedAll = collect($sessions)->whereNotNull('customer_id')->count();

        // Filter status kecocokan dengan data pelanggan:
        //  - 'unmatched' → hanya sesi PPPoE yang TIDAK punya pelanggan terdaftar
        //  - 'matched'   → hanya yang sudah terdaftar
        $matchFilter = $request->input('match');
        if ($matchFilter === 'unmatched') {
            $sessions = array_values(array_filter($sessions, fn ($s) => empty($s['customer_name'])));
        } elseif ($matchFilter === 'matched') {
            $sessions = array_values(array_filter($sessions, fn ($s) => !empty($s['customer_name'])));
        }

        return [
            'sessions'       => $sessions,
            'deviceErrors'   => $deviceErrors,
            'totalAll'       => $totalAll,
            'matchedAll'     => $matchedAll,
            'devicesScanned' => $iter->count(),
        ];
    }

    public function pppoe(Request $request)
    {
        $allDevices = MikrotikDevice::where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'host', 'reseller_id']);

        $collected      = $this->collectPppoeSessions($request);
        $sessions       = $collected['sessions'];
        $deviceErrors   = $collected['deviceErrors'];
        $totalAll       = $collected['totalAll'];
        $matchedAll     = $collected['matchedAll'];

        $perPage = in_array((int) $request->input('per_page'), [20, 50, 100, 200]) ? (int) $request->input('per_page') : 20;
        $page    = max(1, (int) $request->input('page', 1));
        $total   = count($sessions);
        $items   = array_slice($sessions, ($page - 1) * $perPage, $perPage);

        $paginator = new LengthAwarePaginator(
            $items, $total, $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $stats = [
            'total_sessions'  => $totalAll,
            'devices_total'   => $allDevices->count(),
            'devices_scanned' => $collected['devicesScanned'],
            'matched'         => $matchedAll,
            'unmatched'       => $totalAll - $matchedAll,
        ];

        return view('monitoring.pppoe', [
            'devices'      => $allDevices,
            'resellers'    => $resellers,
            'sessions'     => $paginator,
            'stats'        => $stats,
            'deviceErrors' => $deviceErrors,
        ]);
    }

    /**
     * Export daftar sesi PPPoE ke Excel — mengikuti filter yang sedang aktif
     * (reseller_id, mikrotik_id, q, match). Bukan hanya halaman saat ini: semua hasil filter.
     */
    public function exportPppoe(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $collected = $this->collectPppoeSessions($request);
        $rows      = collect($collected['sessions']);

        $filename = 'monitoring-pppoe-' . now()->format('Ymd-His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\PppoeSessionsExport($rows),
            $filename
        );
    }

    /**
     * Cek PPPoE secret di MikroTik yang TIDAK punya pelanggan terdaftar (data tidak cocok).
     * Return JSON daftar secret beserta device, profile saat ini, dan komentar.
     */
    public function checkMismatch(Request $request)
    {
        $devices = MikrotikDevice::with('reseller')->where('is_active', true)->orderBy('name')->get();

        // Kumpulkan semua secret name dari semua device
        $mismatched   = [];
        $deviceErrors = [];
        $allSecrets   = []; // [ [device, secret], ... ]

        foreach ($devices as $d) {
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($d)) {
                    $deviceErrors[] = $d->name . ' (gagal connect)';
                    continue;
                }
                foreach ($svc->getPPPoEUsers() as $sec) {
                    $allSecrets[] = ['device' => $d, 'secret' => $sec];
                }
            } catch (\Throwable $e) {
                $deviceErrors[] = $d->name . ' (' . $e->getMessage() . ')';
            } finally {
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        // Lookup semua pppoe_username terdaftar di KEDUA perusahaan (A & B). Sebuah
        // secret dianggap "terdaftar" bila ada di A ATAU B — jangan tandai mismatch
        // (calon isolir) bila ternyata pelanggan di perusahaan lain.
        $names = collect($allSecrets)->map(fn($x) => $x['secret']['name'] ?? '')->filter()->unique()->values()->all();
        $known = collect();
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                Customer::on($conn)->whereIn('pppoe_username', $names)
                    ->pluck('pppoe_username')
                    ->each(fn($n) => $known->put(strtolower(trim((string) $n)), true));
            } catch (\Throwable $e) { /* DB B mungkin tak tersedia */ }
        }

        foreach ($allSecrets as $x) {
            $name = trim((string) ($x['secret']['name'] ?? ''));
            if ($name === '') continue;
            // Cocok kalau pppoe_username ada di DB (case-insensitive)
            if ($known->has(strtolower($name))) continue;

            $profile = $x['secret']['profile'] ?? '-';
            $mismatched[] = [
                'mikrotik_id'   => $x['device']->id,
                'mikrotik_name' => $x['device']->name,
                'reseller_name' => $x['device']->reseller?->name,
                'username'      => $name,
                'profile'       => $profile,
                'comment'       => $x['secret']['comment'] ?? '',
                'disabled'      => ($x['secret']['disabled'] ?? 'false') === 'true',
                'already_isolir'=> strtoupper((string) $profile) === MikrotikService::LIST_ISOLIR,
            ];
        }

        return response()->json([
            'success'      => true,
            'total'        => count($mismatched),
            'mismatched'   => $mismatched,
            'deviceErrors' => $deviceErrors,
            'scanned'      => $devices->count() - count($deviceErrors),
        ]);
    }

    /**
     * Isolir PPPoE secret yang tidak cocok: ubah profile-nya jadi ISOLIR.
     * Body: items = [ {mikrotik_id, username}, ... ]
     */
    public function isolirMismatch(Request $request)
    {
        $data = $request->validate([
            'items'                => 'required|array|min:1',
            'items.*.mikrotik_id'  => 'required|integer',
            'items.*.username'     => 'required|string',
        ]);

        // Group username per device supaya 1 koneksi handle banyak secret
        $byDevice = collect($data['items'])->groupBy('mikrotik_id');

        $ok = 0; $fail = 0; $disconnected = 0; $errors = [];

        foreach ($byDevice as $deviceId => $items) {
            $device = MikrotikDevice::where('id', (int) $deviceId)->where('is_active', true)->first();
            if (!$device) {
                $fail += count($items);
                $errors[] = "Device #{$deviceId} tidak ditemukan/nonaktif.";
                continue;
            }
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($device)) {
                    $fail += count($items);
                    $errors[] = "{$device->name}: " . ($svc->getLastError() ?: 'gagal konek');
                    continue;
                }
                // Device milik reseller → TIDAK pakai RADIUS (MikroTik saja, spt sebelumnya).
                $deviceUsesRadius = empty($device->reseller_id);
                foreach ($items as $it) {
                    $username = trim((string) $it['username']);
                    // Skema isolir RADIUS (ADMIN only): pindah group ke ISOLIR (untuk user
                    // auth RADIUS yang kerap tak punya /ppp/secret lokal). Independen dari MikroTik.
                    if ($deviceUsesRadius) {
                        app(\App\Services\RadiusService::class)
                            ->setUserGroup($username, \App\Services\RadiusService::ISOLIR_GROUP);
                    }
                    if ($svc->setUserProfile($username, MikrotikService::LIST_ISOLIR)) {
                        // Ada /ppp/secret lokal → profile diganti ke ISOLIR (+ sesi di-kick).
                        $ok++;
                    } else {
                        // PPPoE tidak terdaftar sering TIDAK punya /ppp/secret lokal
                        // (auth RADIUS / sesi dinamis) sehingga setUserProfile gagal —
                        // inilah sebab bulk isolir "tidak berjalan". Fallback: putuskan
                        // paksa sesi aktifnya supaya user tetap terputus dari layanan.
                        $kicked = $svc->kickActiveSession($username);
                        if ($kicked > 0) {
                            $ok++;
                            $disconnected++;
                        } else {
                            $fail++;
                            $errors[] = "{$device->name} → {$username}: tidak ada PPP secret & tidak ada sesi aktif untuk diputus.";
                        }
                    }
                }
                $svc->disconnect();
            } catch (\Throwable $e) {
                $fail += count($items);
                $errors[] = "{$device->name}: " . $e->getMessage();
            }
        }

        $message = "{$ok} PPPoE diproses";
        if ($disconnected > 0) {
            $message .= " ({$disconnected} diputus paksa karena tanpa PPP secret lokal)";
        }
        $message .= $fail > 0 ? ", {$fail} gagal." : ".";

        return response()->json([
            'success'      => $ok > 0,
            'ok'           => $ok,
            'disconnected' => $disconnected,
            'fail'         => $fail,
            'errors'       => array_slice($errors, 0, 10),
            'message'      => $message,
        ]);
    }

    /**
     * Halaman monitoring IP Static: tarik semua entry dari /ip/firewall/address-list
     * list=localnet di semua MikroTik aktif (admin + reseller), lalu cross-check
     * apakah IP-nya terdaftar sebagai pelanggan (customers.ip_address).
     */
    /**
     * Parse string ranges IP Pool (dipisah koma) → array [startLong, endLong].
     * Dukung: "A-B" (rentang), IP tunggal, dan CIDR "x.x.x.x/n".
     */
    private function parsePoolRanges(string $ranges): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', $ranges))) as $part) {
            if (str_contains($part, '/')) {
                // CIDR
                [$net, $bits] = explode('/', $part, 2);
                $netLong = ip2long(trim($net));
                $bits    = (int) $bits;
                if ($netLong === false || $bits < 0 || $bits > 32) continue;
                $mask  = $bits === 0 ? 0 : (~((1 << (32 - $bits)) - 1) & 0xFFFFFFFF);
                $start = $netLong & $mask;
                $end   = $start | (~$mask & 0xFFFFFFFF);
                $out[] = [$start, $end];
            } elseif (str_contains($part, '-')) {
                [$a, $b] = array_map('trim', explode('-', $part, 2));
                // Bentuk pendek "x.x.x.1-10" → lengkapi oktet dari sisi kiri.
                if (strpos($b, '.') === false && str_contains($a, '.')) {
                    $b = substr($a, 0, strrpos($a, '.') + 1) . $b;
                }
                $sa = ip2long($a); $sb = ip2long($b);
                if ($sa === false || $sb === false) continue;
                if ($sa > $sb) [$sa, $sb] = [$sb, $sa];
                $out[] = [$sa, $sb];
            } else {
                $ip = ip2long($part);
                if ($ip !== false) $out[] = [$ip, $ip];
            }
        }
        return $out;
    }

    /**
     * Kembalikan nama IP Pool yang cocok dengan $address (boleh IP tunggal, RANGE
     * "A-B", atau CIDR), atau null. Entri address-list bisa berupa range pool yg
     * di-push ke MikroTik reseller, jadi address bisa berupa rentang.
     * Prioritas: pool milik reseller $rid dulu (nama akurat), lalu pool mana pun
     * (admin maupun reseller) — sesuai permintaan: semua range pool ditandai.
     */
    private function ipInPools(string $address, array $pools, int $rid = 0): ?string
    {
        // Parse address jadi rentang [start,end] (1+ segmen). Pakai parser pool
        // yang sama supaya dukung IP tunggal / "A-B" / CIDR.
        $addrRanges = $this->parsePoolRanges($address);
        if (empty($addrRanges)) return null;

        $overlaps = function (array $pool) use ($addrRanges): bool {
            foreach ($pool['ranges'] as [$ps, $pe]) {
                $ps &= 0xFFFFFFFF; $pe &= 0xFFFFFFFF;
                foreach ($addrRanges as [$as, $ae]) {
                    $as &= 0xFFFFFFFF; $ae &= 0xFFFFFFFF;
                    if ($as <= $pe && $ps <= $ae) return true; // beririsan
                }
            }
            return false;
        };

        // 1) Pool reseller yang sama (nama paling tepat).
        foreach ($pools as $pool) {
            if ((int) ($pool['reseller_id'] ?? 0) === $rid && $overlaps($pool)) return $pool['name'];
        }
        // 2) Pool mana pun (admin/reseller lain) — tetap tandai terdaftar.
        foreach ($pools as $pool) {
            if ($overlaps($pool)) return $pool['name'];
        }
        return null;
    }

    public function staticIp(Request $request)
    {
        $devicesQ = MikrotikDevice::with('reseller')->where('is_active', true)->orderBy('name');

        // Reseller filter: "0" = Admin/ISP (reseller_id NULL), N = reseller spesifik
        if ($request->filled('reseller_id')) {
            $rid = (int) $request->input('reseller_id');
            if ($rid === 0) {
                $devicesQ->whereNull('reseller_id');
            } else {
                $devicesQ->where('reseller_id', $rid);
            }
        }
        if ($mid = (int) $request->input('mikrotik_id')) {
            $devicesQ->where('id', $mid);
        }

        $allDevices = MikrotikDevice::where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'host', 'reseller_id']);

        $devices = $devicesQ->get();

        $entries      = [];
        $deviceErrors = [];

        foreach ($devices as $d) {
            $svc = new MikrotikService();
            try {
                if (!$svc->connect($d)) {
                    $deviceErrors[] = $d->name . ' (gagal connect)';
                    continue;
                }
                foreach ($svc->getAddressListEntries(MikrotikService::LIST_ACTIVE) as $r) {
                    $entries[] = [
                        'mikrotik_id'   => $d->id,
                        'mikrotik_name' => $d->name,
                        'reseller_id'   => $d->reseller_id,
                        'reseller_name' => $d->reseller?->name,
                        'address'       => $r['address']   ?? '',
                        'comment'       => $r['comment']   ?? '',
                        'dynamic'       => ($r['dynamic'] ?? 'false') === 'true',
                        'disabled'      => ($r['disabled'] ?? 'false') === 'true',
                        'creation_time' => $r['creation-time'] ?? '',
                        'timeout'       => $r['timeout']   ?? '',
                    ];
                }
            } catch (\Throwable $e) {
                $deviceErrors[] = $d->name . ' (' . $e->getMessage() . ')';
            } finally {
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        // Cross-check: cari customer dengan connection_type=static berdasarkan ip_address.
        // PPPoE customer di-skip — IP-nya dynamic dari pool, bukan static address.
        $addresses = collect($entries)->pluck('address')->filter()->unique()->values()->all();

        $customerMap = [];
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $rows = Customer::on($conn)
                    ->where('connection_type', 'static')
                    ->whereIn('ip_address', $addresses)
                    ->get(['id', 'customer_id', 'name', 'ip_address', 'reseller_id', 'status', 'service_status', 'connection_type']);
                foreach ($rows as $c) {
                    // Key per RESELLER + IP: IP sama tapi beda reseller = pelanggan
                    // berbeda (jangan tertukar). Admin/ISP = reseller_id 0.
                    $key = ($c->reseller_id ?: 0) . '|' . $c->ip_address;
                    $customerMap[$key] = [
                        'customer_id'    => $c->customer_id,
                        'name'           => $c->name,
                        'status'         => $c->status,
                        'service_status' => $c->service_status,
                        'reseller_id'    => $c->reseller_id,
                        '_conn'          => $conn,
                        'id'             => $c->id,
                    ];
                }
            } catch (\Throwable) {}
        }

        // Pra-parse semua IP Pool → [nama, reseller_id, [[startLong,endLong], ...]]
        // untuk menandai IP yang masuk rentang pool sebagai "terdaftar (pool)".
        // Disimpan per reseller supaya IP sama beda reseller dicek ke pool yang tepat.
        $pools = [];
        foreach (\App\Models\IpPool::get(['name', 'ranges', 'reseller_id']) as $p) {
            $rs = $this->parsePoolRanges((string) $p->ranges);
            if (!empty($rs)) $pools[] = ['name' => $p->name, 'reseller_id' => (int) ($p->reseller_id ?: 0), 'ranges' => $rs];
        }

        // Attach customer info ke tiap entry + flag terdaftar/tidak
        $entries = array_map(function ($e) use ($customerMap, $pools) {
            // Cocokkan pelanggan berdasarkan reseller perangkat + IP (bukan IP saja).
            $rid = (int) ($e['reseller_id'] ?: 0);
            $c   = $customerMap[$rid . '|' . $e['address']] ?? null;
            $e['customer_id']   = $c['customer_id']    ?? null;
            $e['customer_name'] = $c['name']           ?? null;
            $e['cust_status']   = $c['status']         ?? null;
            $e['cust_service']  = $c['service_status'] ?? null;
            $e['cust_db']       = $c['_conn']          ?? null;

            if ($c) {
                $e['registered']     = true;
                $e['registered_via'] = 'customer';
                $e['pool_name']      = null;
            } else {
                // Belum cocok pelanggan → cek apakah IP masuk IP Pool milik reseller
                // yang sama (admin device → pool admin). Tandai "terdaftar (pool)".
                $poolName = $this->ipInPools($e['address'], $pools, $rid);
                $e['registered']     = $poolName !== null;
                $e['registered_via'] = $poolName !== null ? 'pool' : null;
                $e['pool_name']      = $poolName;
            }
            return $e;
        }, $entries);

        // Filter status pencatatan
        if ($flag = $request->input('flag')) {
            $entries = array_values(array_filter($entries, function ($e) use ($flag) {
                return match ($flag) {
                    'registered'   => $e['registered'],
                    'unregistered' => !$e['registered'],
                    default        => true,
                };
            }));
        }

        // Sort by IP (natural)
        usort($entries, fn($a, $b) => strnatcmp($a['address'], $b['address']));

        $stats = [
            'total'        => count($entries),
            'registered'   => count(array_filter($entries, fn($e) => $e['registered'])),
            'unregistered' => count(array_filter($entries, fn($e) => !$e['registered'])),
        ];

        // Pagination — default 10, opsi 10/25/50/100/all
        $perPage = $request->input('per_page', 10);
        if ($perPage !== 'all') {
            $perPage = (int) $perPage;
            if (!in_array($perPage, [10, 25, 50, 100], true)) $perPage = 10;
        }

        if ($perPage === 'all') {
            $paginator = new LengthAwarePaginator(
                $entries, count($entries), max(1, count($entries) ?: 1), 1,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $page  = max(1, (int) $request->input('page', 1));
            $slice = array_slice($entries, ($page - 1) * $perPage, $perPage);
            $paginator = new LengthAwarePaginator(
                $slice, count($entries), $perPage, $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        $resellers = Reseller::orderBy('name')->get(['id', 'name']);

        return view('monitoring.static-ip', [
            'entries'      => $paginator->getCollection(),
            'paginator'    => $paginator,
            'stats'        => $stats,
            'allDevices'   => $allDevices,
            'resellers'    => $resellers,
            'deviceErrors' => $deviceErrors,
            'perPage'      => $perPage,
        ]);
    }

    /**
     * Hapus 1 entry dari address-list (localnet) di MikroTik tertentu.
     * Dipakai dari halaman monitoring IP Static untuk bersihkan IP liar / yang
     * tidak terdaftar di pelanggan.
     */
    public function staticIpRemove(Request $request)
    {
        $data = $request->validate([
            'mikrotik_id' => 'required|integer|exists:mikrotik_devices,id',
            'address'     => 'required|string|max:64',
        ]);

        $device = MikrotikDevice::where('is_active', true)->find($data['mikrotik_id']);
        if (!$device) {
            return response()->json(['success' => false, 'message' => 'MikroTik tidak ditemukan / nonaktif.'], 404);
        }

        $svc = new MikrotikService();
        try {
            if (!$svc->connect($device)) {
                return response()->json(['success' => false, 'message' => 'Gagal connect ke MikroTik: ' . ($svc->getLastError() ?: 'unknown')], 502);
            }
            $ok = $svc->removeFromAddressList(MikrotikService::LIST_ACTIVE, $data['address']);
            return response()->json([
                'success' => $ok,
                'message' => $ok
                    ? "IP {$data['address']} dihapus dari address-list 'localnet' di {$device->name}."
                    : 'Gagal hapus: ' . ($svc->getLastError() ?: 'unknown'),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        } finally {
            try { $svc->disconnect(); } catch (\Throwable) {}
        }
    }

    /**
     * Isolir 1 IP: pindahkan dari address-list 'localnet' ke 'ISOLIR' (firewall
     * rule akan tangani drop/redirect traffic). Juga update status customer kalau
     * IP-nya terdaftar di pelanggan dengan connection_type=static.
     */
    public function staticIpIsolir(Request $request)
    {
        $data = $request->validate([
            'mikrotik_id' => 'required|integer|exists:mikrotik_devices,id',
            'address'     => 'required|string|max:64',
        ]);

        $device = MikrotikDevice::where('is_active', true)->find($data['mikrotik_id']);
        if (!$device) {
            return response()->json(['success' => false, 'message' => 'MikroTik tidak ditemukan / nonaktif.'], 404);
        }

        $svc = new MikrotikService();
        try {
            if (!$svc->connect($device)) {
                return response()->json(['success' => false, 'message' => 'Gagal connect ke MikroTik: ' . ($svc->getLastError() ?: 'unknown')], 502);
            }

            // applyStaticAddressList(address, false) → pindah ke ISOLIR
            $ok = $svc->applyStaticAddressList($data['address'], false, 'isolir manual via monitoring');
            $msg = $ok
                ? "IP {$data['address']} dipindahkan ke address-list 'ISOLIR' di {$device->name}."
                : ('Gagal isolir: ' . ($svc->getLastError() ?: 'unknown'));

            // Update status customer (kalau terdaftar di pelanggan static)
            $customerUpdated = false;
            if ($ok) {
                foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
                    try {
                        $c = Customer::on($conn)
                            ->where('connection_type', 'static')
                            ->where('ip_address', $data['address'])
                            ->first();
                        if ($c) {
                            $c->update(['service_status' => 'isolir']);
                            $customerUpdated = true;
                            break;
                        }
                    } catch (\Throwable) {}
                }
                if ($customerUpdated) $msg .= ' Status pelanggan juga di-set ke isolir.';
            }

            return response()->json([
                'success'          => $ok,
                'customer_updated' => $customerUpdated,
                'message'          => $msg,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        } finally {
            try { $svc->disconnect(); } catch (\Throwable) {}
        }
    }

    /**
     * Bulk action untuk multiple IP sekaligus.
     * Body: { action: 'isolir'|'remove'|'disable'|'enable', items: [{mikrotik_id, address}, ...] }
     */
    public function staticIpBulk(Request $request)
    {
        $data = $request->validate([
            'action'              => 'required|in:isolir,remove,disable,enable',
            'items'               => 'required|array|min:1|max:500',
            'items.*.mikrotik_id' => 'required|integer|exists:mikrotik_devices,id',
            'items.*.address'     => 'required|string|max:64',
        ]);

        // Group items per device — buka 1 koneksi MikroTik per device, batch operasi
        $byDevice = [];
        foreach ($data['items'] as $it) {
            $byDevice[(int) $it['mikrotik_id']][] = $it['address'];
        }

        $okCount = 0; $failCount = 0; $custUpdated = 0; $errors = [];
        $devices = MikrotikDevice::where('is_active', true)->whereIn('id', array_keys($byDevice))->get();

        foreach ($devices as $dev) {
            $svc = new MikrotikService();
            $addresses = $byDevice[$dev->id] ?? [];

            try {
                if (!$svc->connect($dev)) {
                    $errors[] = "{$dev->name}: gagal connect";
                    $failCount += count($addresses);
                    continue;
                }

                foreach ($addresses as $addr) {
                    try {
                        $ok = match ($data['action']) {
                            'isolir'  => $svc->applyStaticAddressList($addr, false, 'bulk isolir'),
                            'remove'  => $svc->removeFromAddressList(MikrotikService::LIST_ACTIVE, $addr),
                            'disable' => $svc->setAddressListEntryDisabled(MikrotikService::LIST_ACTIVE, $addr, true),
                            'enable'  => $svc->setAddressListEntryDisabled(MikrotikService::LIST_ACTIVE, $addr, false),
                        };
                        if ($ok) {
                            $okCount++;
                            // Update customer status saat isolir
                            if ($data['action'] === 'isolir') {
                                foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
                                    try {
                                        $c = Customer::on($conn)
                                            ->where('connection_type', 'static')
                                            ->where('ip_address', $addr)
                                            ->first();
                                        if ($c) {
                                            $c->update(['service_status' => 'isolir']);
                                            $custUpdated++;
                                            break;
                                        }
                                    } catch (\Throwable) {}
                                }
                            }
                        } else {
                            $failCount++;
                            $errors[] = "{$dev->name} {$addr}: " . ($svc->getLastError() ?: 'unknown');
                        }
                    } catch (\Throwable $e) {
                        $failCount++;
                        $errors[] = "{$dev->name} {$addr}: " . $e->getMessage();
                    }
                }
            } finally {
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        $actionLabel = match ($data['action']) {
            'isolir'  => 'Isolir',
            'remove'  => 'Hapus',
            'disable' => 'Disable',
            'enable'  => 'Enable',
        };

        return response()->json([
            'success'          => $okCount > 0,
            'ok'               => $okCount,
            'fail'             => $failCount,
            'customer_updated' => $custUpdated,
            'errors'           => array_slice($errors, 0, 15),
            'message'          => "{$actionLabel} bulk: {$okCount} berhasil"
                                . ($failCount > 0 ? ", {$failCount} gagal" : '')
                                . ($custUpdated > 0 ? ". {$custUpdated} pelanggan di-update." : '.'),
        ]);
    }

    /**
     * Halaman "Invoice Double": nomor invoice yang SAMA ada di Perusahaan A DAN B.
     * Berguna menemukan bentrok nomor lama (sebelum prefix per-perusahaan INV-PDW/INV-PGT).
     */
    /**
     * Nomor invoice yang ADA di Perusahaan A DAN B (perbandingan EXACT di PHP, bukan `whereIn`
     * SQL — collation MySQL case-insensitive + abaikan spasi belakang bikin false positive).
     * Selalu di-query LIVE. Dipakai halaman Invoice Double & badge di Monitoring Invoice.
     */
    private function duplicateInvoiceNumbers(?string $month = null): \Illuminate\Support\Collection
    {
        // Filter bulan opsional (format 'YYYY-MM') berdasar invoice_date.
        $ym = (is_string($month) && preg_match('/^(\d{4})-(\d{2})$/', $month, $m)) ? [$m[1], $m[2]] : null;
        $scoped = function (string $conn) use ($ym) {
            $q = Invoice::on($conn);
            if ($ym) $q->whereYear('invoice_date', $ym[0])->whereMonth('invoice_date', $ym[1]);
            return $q;
        };

        $dupNumbers = collect();
        try {
            $aCount = (clone $scoped(CompanyContext::CONNECTION_A))->count();
            $bCount = (clone $scoped(CompanyContext::CONNECTION_B))->count();
            // Muat sisi yang lebih kecil sebagai set (hemat memori), scan sisi yang besar.
            [$setConn, $scanConn] = $aCount <= $bCount
                ? [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]
                : [CompanyContext::CONNECTION_B, CompanyContext::CONNECTION_A];
            $set = array_flip($scoped($setConn)->pluck('invoice_number')->all());
            $scoped($scanConn)->select('invoice_number')->chunk(3000, function ($chunk) use (&$dupNumbers, $set) {
                foreach ($chunk as $inv) {
                    $num = $inv->invoice_number;
                    // isset = pencocokan kunci array PHP yang EXACT (case & spasi sensitif).
                    // Jadi HANYA nomor invoice yang PERSIS sama di A & B yang dianggap double.
                    if ($num !== null && isset($set[$num])) $dupNumbers->push($num);
                }
            });
        } catch (\Throwable $e) {
            // DB B tak tersedia → tak ada pembanding.
        }
        return $dupNumbers->unique()->sort()->values();
    }

    public function duplicateInvoices(Request $request)
    {
        // Filter bulan (opsional) — format 'YYYY-MM'.
        $month = (is_string($request->input('month')) && preg_match('/^\d{4}-\d{2}$/', $request->input('month')))
            ? $request->input('month') : null;

        $dupNumbers = $this->duplicateInvoiceNumbers($month);

        if ($s = trim((string) $request->search)) {
            $dupNumbers = $dupNumbers->filter(fn ($n) => str_contains(strtolower((string) $n), strtolower($s)))->values();
        }

        $perPage = in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25;
        $page    = max(1, (int) $request->input('page', 1));
        $slice   = $dupNumbers->forPage($page, $perPage)->values();

        // Detail per DB — ambil nama pelanggan + pemilik (ISP/reseller) per koneksi
        // (hindari relasi lintas-DB). $owner[customer_id] = null (ISP) | nama reseller.
        $load = function (string $conn) use ($slice) {
            $inv = Invoice::on($conn)->whereIn('invoice_number', $slice)
                ->get(['id', 'invoice_number', 'customer_id', 'total_amount', 'status', 'invoice_date'])
                ->keyBy('invoice_number');
            $custs = Customer::on($conn)->whereIn('id', $inv->pluck('customer_id')->filter()->unique())
                ->get(['id', 'name', 'reseller_id']);
            $names = $custs->pluck('name', 'id');
            $resellerNames = collect();
            $resellerIds   = $custs->pluck('reseller_id')->filter()->unique();
            if ($resellerIds->isNotEmpty()) {
                $resellerNames = \App\Models\Reseller::on($conn)->whereIn('id', $resellerIds)->pluck('name', 'id');
            }
            $owner = $custs->mapWithKeys(fn ($c) => [
                $c->id => $c->reseller_id ? ($resellerNames[$c->reseller_id] ?? 'Reseller') : null,
            ]);
            // Info pembayaran per invoice (sumber webhook/polling/manual, txn id DOKU, waktu bayar).
            $pay = collect();
            $invIds = $inv->pluck('id')->filter();
            if ($invIds->isNotEmpty()) {
                $pay = \App\Models\Payment::on($conn)->whereIn('invoice_id', $invIds)
                    ->get(['invoice_id', 'gateway', 'gateway_transaction_id', 'paid_at', 'notes', 'amount', 'method', 'is_titip'])
                    ->groupBy('invoice_id')
                    ->map(function ($rows) {
                        $p = $rows->first(fn ($r) => !empty($r->gateway_transaction_id)) ?? $rows->sortByDesc('paid_at')->first();
                        return [
                            'source'  => $this->classifyPaymentSource($p),
                            'txn'     => $p->gateway_transaction_id ?? null,
                            'paid_at' => $p->paid_at,
                            'gateway' => $p->gateway ?? null,
                            'amount'  => $rows->sum('amount'), // total dibayar (bisa >1 payment)
                            'method'  => $this->paymentMethodLabel($p),
                        ];
                    });
            }
            return [$inv, $names, $owner, $pay];
        };
        [$aInv, $aNames, $aOwner, $aPay] = $load(CompanyContext::CONNECTION_A);
        [$bInv, $bNames, $bOwner, $bPay] = $load(CompanyContext::CONNECTION_B);

        // Hasil "Cek DOKU" tersimpan (persisten) untuk invoice yang tampil → map "{a|b}-{id}".
        $dokuChecks = [];
        $checkRows = \App\Models\DokuCheckResult::where(function ($q) use ($aInv, $bInv) {
            $q->where(fn ($qq) => $qq->where('company', 'a')->whereIn('invoice_id', $aInv->pluck('id')))
              ->orWhere(fn ($qq) => $qq->where('company', 'b')->whereIn('invoice_id', $bInv->pluck('id')));
        })->get();
        foreach ($checkRows as $r) {
            $dokuChecks[$r->company . '-' . $r->invoice_id] = [
                'status'     => $r->status,
                'match'      => $r->amount_match,
                'applied'    => $r->applied,
                'amount'     => $r->doku_amount,
                'txn'        => $r->doku_txn_id,
                'checked_at' => $r->checked_at,
            ];
        }

        $paginator = new LengthAwarePaginator(
            $slice, $dupNumbers->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Data selalu di-query LIVE dari kedua DB tiap request. Cegah browser menampilkan
        // cache lama (mis. tombol back) supaya angka selalu terbaru.
        $checkedAt = now();
        return response()
            ->view('monitoring.duplicate-invoices', compact('paginator', 'aInv', 'aNames', 'aOwner', 'aPay', 'bInv', 'bNames', 'bOwner', 'bPay', 'dokuChecks', 'checkedAt', 'month'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /**
     * Klasifikasi sumber pembayaran dari suffix notes:
     * webhook (didorong+terverifikasi tanda tangan DOKU = paling valid), polling
     * (checkStatus/callback/sync = tarik status asli DOKU), manual (bukan DOKU).
     */
    private function classifyPaymentSource($p): string
    {
        if (!$p) return '-';
        $n = strtolower((string) ($p->notes ?? ''));
        if (str_contains($n, '(webhook)')) return 'webhook';
        if (($p->gateway ?? '') === 'doku') return 'polling';
        return 'manual';
    }

    /** Label metode pembayaran user-friendly: Titip Bayar / Cash / Transfer / DOKU / lainnya. */
    private function paymentMethodLabel($p): ?string
    {
        if (!$p) return null;
        if (!empty($p->is_titip)) return 'Titip Bayar';
        return match (strtolower((string) ($p->method ?? ''))) {
            'cash'     => 'Cash / Tunai',
            'transfer' => 'Transfer',
            'doku'     => 'DOKU',
            ''         => null,
            default    => ucfirst((string) $p->method),
        };
    }

    /** 'a'|'b' → koneksi DB. */
    private function dupConn(?string $c): string
    {
        return $c === 'b' ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
    }

    private function guardDupAdmin(): void
    {
        $u = auth()->user();
        abort_unless($u && ($u->hasRole('Administrator') || $u->isDeveloper()), 403,
            'Hanya Administrator/Developer yang dapat mengelola invoice double.');
    }

    /** Hapus salah satu invoice double (beserta item & pembayaran) di DB A/B. */
    public function duplicateInvoiceDelete(Request $request)
    {
        $this->guardDupAdmin();
        $data = $request->validate([
            'company' => 'required|in:a,b',
            'id'      => 'required|integer',
        ]);
        $conn = $this->dupConn($data['company']);
        $inv  = Invoice::on($conn)->find($data['id']);
        if (!$inv) return back()->with('error', 'Invoice tidak ditemukan.');
        $number = $inv->invoice_number;

        \Illuminate\Support\Facades\DB::connection($conn)->transaction(function () use ($conn, $inv) {
            \Illuminate\Support\Facades\DB::connection($conn)->table('invoice_items')->where('invoice_id', $inv->id)->delete();
            \Illuminate\Support\Facades\DB::connection($conn)->table('payments')->where('invoice_id', $inv->id)->delete();
            \Illuminate\Support\Facades\DB::connection($conn)->table('invoices')->where('id', $inv->id)->delete();
        });

        \App\Services\ActivityLogger::log('invoice', 'duplicate_delete',
            "Hapus invoice double {$number} (Perusahaan " . strtoupper($data['company']) . ')');

        return back()->with('success', "Invoice {$number} (Perusahaan " . strtoupper($data['company']) . ') berhasil dihapus.');
    }

    /**
     * Buat ULANG nomor invoice double: periode, tanggal invoice, jatuh tempo & nominal
     * TETAP SAMA — hanya `invoice_number` diganti jadi nomor baru unik (prefix perusahaan
     * yang benar). Opsi kirim WhatsApp ke pelanggan setelahnya.
     */
    public function duplicateInvoiceRegenerate(Request $request)
    {
        $this->guardDupAdmin();
        $data = $request->validate([
            'company' => 'required|in:a,b',
            'id'      => 'required|integer',
            'send_wa' => 'nullable|boolean',
        ]);
        $conn = $this->dupConn($data['company']);
        $inv  = Invoice::on($conn)->find($data['id']);
        if (!$inv) return back()->with('error', 'Invoice tidak ditemukan.');

        $oldNumber  = $inv->invoice_number;
        $cust       = Customer::on($conn)->find($inv->customer_id);
        $isReseller = (bool) ($cust?->reseller_id);
        $sent       = false;
        $waError    = null;

        // Nomor baru butuh default connection = conn (companyPrefix baca DB default: PDW/PGT).
        $prev = \Illuminate\Support\Facades\DB::getDefaultConnection();
        try {
            \Illuminate\Support\Facades\DB::setDefaultConnection($conn);
            // Nomor baru: prefix perusahaan yang benar + BULAN INVOICE ASLI (bukan bulan
            // sekarang) supaya "bulan yang sama". Unik lintas-DB (cek A & B).
            $prefix = Invoice::companyPrefix($isReseller);
            $ym     = \Carbon\Carbon::parse($inv->invoice_date ?? now())->format('Ym');
            do {
                $seq       = str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);
                $newNumber = "{$prefix}-{$ym}-{$seq}";
            } while (
                Invoice::on(CompanyContext::CONNECTION_A)->where('invoice_number', $newNumber)->exists()
                || Invoice::on(CompanyContext::CONNECTION_B)->where('invoice_number', $newNumber)->exists()
            );
            // Buat ULANG = terbitkan invoice fresh: nomor baru + status UNPAID. Pembayaran
            // lama (dari invoice double) di-void & field gateway/paid dikosongkan supaya
            // konsisten (bukan "unpaid tapi masih ada payment") & bisa dibayar ulang.
            \Illuminate\Support\Facades\DB::connection($conn)->transaction(function () use ($conn, $inv, $newNumber) {
                \Illuminate\Support\Facades\DB::connection($conn)->table('payments')->where('invoice_id', $inv->id)->delete();
                Invoice::on($conn)->where('id', $inv->id)->update([
                    'invoice_number'         => $newNumber,
                    'status'                 => 'unpaid',
                    'paid_amount'            => 0,
                    'paid_at'                => null,
                    'payment_method'         => null,
                    'payment_gateway'        => null,
                    'gateway_transaction_id' => null,
                    'gateway_payment_url'    => null,
                    'gateway_order_id'       => null,
                    'gateway_expires_at'     => null,
                    'gateway_bank_code'      => null,
                    'gateway_va_number'      => null,
                    'wa_notified_at'         => null,
                ]);
            });
        } finally {
            \Illuminate\Support\Facades\DB::setDefaultConnection($prev);
        }

        // Kirim WA di KONTEKS ALAMI (koneksi default sudah dipulihkan) — persis seperti
        // invoice satuan (InvoiceService::create) supaya gateway/template/setting ter-resolve benar.
        if ($request->boolean('send_wa')) {
            if (!setting('whatsapp_enabled') || !setting('whatsapp_send_invoice')) {
                $waError = 'notifikasi WhatsApp invoice sedang nonaktif di Pengaturan';
            } else {
                try {
                    $fresh    = Invoice::on($conn)->find($inv->id);
                    $reseller = $isReseller && $cust?->reseller_id
                        ? \App\Models\Reseller::on($conn)->find($cust->reseller_id) : null;
                    // sendInvoiceNotification melempar exception bila gagal (bukan return false).
                    $sent = app(\App\Services\WhatsappService::class)->sendInvoiceNotification($fresh, $reseller);
                    if ($sent) {
                        Invoice::on($conn)->where('id', $inv->id)->update(['wa_notified_at' => now()]);
                    }
                } catch (\Throwable $e) {
                    $waError = $e->getMessage();
                    \Illuminate\Support\Facades\Log::warning('[DupRegen WA] ' . $e->getMessage());
                }
            }
        }

        \App\Services\ActivityLogger::log('invoice', 'duplicate_regenerate',
            "Buat ulang nomor invoice double {$oldNumber} → {$newNumber} (Perusahaan " . strtoupper($data['company']) . ')');

        $base = "Invoice {$oldNumber} dibuat ulang jadi {$newNumber} (status UNPAID, pembayaran lama di-void)";
        if (!$request->boolean('send_wa')) {
            return back()->with('success', $base . '.');
        }
        if ($sent) {
            return back()->with('success', $base . ' & WhatsApp berhasil dikirim.');
        }
        return back()->with('error', $base . ', TAPI WhatsApp gagal terkirim: ' . ($waError ?: 'tidak diketahui') . '.');
    }

    /** True jika invoice punya pembayaran NON-DOKU (cash/transfer/manual) — pembayaran sah selain DOKU. */
    private function invoicePaidNonDoku(string $conn, int $invoiceId): bool
    {
        return \App\Models\Payment::on($conn)->where('invoice_id', $invoiceId)
            ->where(fn ($q) => $q->whereNull('gateway')->orWhere('gateway', '!=', 'doku'))
            ->exists();
    }

    /**
     * Catat pembayaran DOKU terverifikasi ke invoice (status → lunas via InvoiceService::pay,
     * ikut poin/reseller). Dipanggil HANYA saat DOKU PAID + amount cocok + invoice belum paid.
     * Cegah dobel: skip kalau sudah ada payment dgn txn yang sama. Return true kalau baru dicatat.
     * Wajib dipanggil saat default connection = koneksi invoice.
     */
    private function applyDokuPayment(Invoice $inv, array $status, \App\Services\DokuService $doku): bool
    {
        $ext   = $doku->extractTransactionData($status);
        $txnId = (string) ($ext['txn_id'] ?? '');
        if ($txnId === '') return false;
        if ($inv->payments()->where('gateway_transaction_id', $txnId)->exists()) {
            if (empty($inv->gateway_transaction_id)) $inv->updateQuietly(['gateway_transaction_id' => $txnId]);
            return false;
        }
        $amount   = (float) ($ext['amount'] ?: $inv->total_amount);
        $notes    = $doku->formatPaymentNotes($ext, '(recheck monitoring)');
        $payerRef = trim(trim(($ext['payer_name'] ?? '') . ' / ' . ($ext['payer_account'] ?? ''), ' /'));
        app(\App\Services\InvoiceService::class)->pay($inv, $amount, 'doku', $notes, $ext['acquirer'] ?? '', $txnId, $payerRef, $status);
        $inv->updateQuietly(['gateway_transaction_id' => $txnId]);
        return true;
    }

    /** Simpan/replace hasil Cek DOKU sebuah invoice ke tabel doku_check_results (persisten). */
    private function saveDokuCheck(string $company, $inv, string $status, array $x = []): void
    {
        try {
            \App\Models\DokuCheckResult::updateOrCreate(
                ['company' => $company, 'invoice_id' => (int) $inv->id],
                [
                    'invoice_number' => $inv->invoice_number,
                    'status'         => $status,
                    'is_paid'        => (bool) ($x['is_paid'] ?? false),
                    'amount_match'   => (bool) ($x['match'] ?? false),
                    'applied'        => (bool) ($x['applied'] ?? false),
                    'doku_amount'    => $x['amount'] ?? null,
                    'invoice_amount' => $inv->total_amount ?? null,
                    'doku_txn_id'    => $x['txn'] ?? null,
                    'payer_name'     => $x['payer'] ?? null,
                    'checked_by'     => auth()->id(),
                    'checked_at'     => now(),
                ]
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[saveDokuCheck] ' . $e->getMessage());
        }
    }

    /**
     * Recheck ke DOKU (sumber kebenaran) untuk 1 sisi invoice double. Hasil DISIMPAN ke
     * tabel doku_check_results (persisten). Pembayaran CASH/TRANSFER (non-DOKU) dianggap lunas.
     * Kalau (mengaku bayar DOKU tapi) TIDAK ADA / BELUM lunas di DOKU perusahaannya → BELUM LUNAS.
     * Config DOKU per-perusahaan (switch default connection dulu).
     */
    public function duplicateInvoiceRecheck(Request $request)
    {
        $this->guardDupAdmin();
        $data  = $request->validate(['company' => 'required|in:a,b', 'id' => 'required|integer']);
        $company = $data['company'];
        $conn  = $this->dupConn($company);
        $label = 'Perusahaan ' . strtoupper($company);
        $inv   = Invoice::on($conn)->find($data['id']);
        if (!$inv) return back()->with('error', 'Invoice tidak ditemukan.');

        // Bayar via cash/transfer (non-DOKU) → sah, jangan cek DOKU / jangan tandai belum lunas.
        if ($this->invoicePaidNonDoku($conn, $inv->id)) {
            $this->saveDokuCheck($company, $inv, 'cash');
            return back()->with('success', "Invoice {$inv->invoice_number} ({$label}) dibayar via Cash/Transfer (non-DOKU) — dianggap LUNAS, tidak perlu cek DOKU.");
        }

        $paid = false; $ext = []; $amt = 0.0; $match = false; $applied = false; $enabled = true; $err = null;
        $prev = \Illuminate\Support\Facades\DB::getDefaultConnection();
        try {
            \Illuminate\Support\Facades\DB::setDefaultConnection($conn);
            $doku = app(\App\Services\DokuService::class);
            if (!$doku->isEnabled()) {
                $enabled = false;
            } else {
                try {
                    $status = $doku->checkStatus($inv);
                    $paid   = $status ? $doku->isPaidStatus($status) : false;
                    $ext    = $status ? $doku->extractTransactionData($status) : [];
                    $amt    = (float) ($ext['amount'] ?? 0);
                    $match  = $paid && abs($amt - (float) $inv->total_amount) < 1;
                    if ($match && $inv->status !== 'paid') {
                        try { $applied = $this->applyDokuPayment($inv, $status, $doku); }
                        catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('[DupRecheck apply] ' . $e->getMessage()); }
                    }
                } catch (\Throwable $e) {
                    $err = $e->getMessage();
                }
            }
        } finally {
            \Illuminate\Support\Facades\DB::setDefaultConnection($prev);
        }

        // Verdict → simpan ke tabel.
        $vs = !$enabled ? 'noconfig' : ($err !== null ? 'error' : (!$paid ? 'unpaid' : ($match ? 'paid' : 'paid_diff')));
        $this->saveDokuCheck($company, $inv, $vs, [
            'is_paid' => $paid, 'match' => $match, 'applied' => $applied,
            'amount' => $amt, 'txn' => $ext['txn_id'] ?? null, 'payer' => $ext['payer_name'] ?? null,
        ]);

        \App\Services\ActivityLogger::log('invoice', 'duplicate_recheck',
            "Recheck DOKU {$inv->invoice_number} ({$label}): {$vs}" . ($applied ? ' → status diupdate LUNAS' : ''));

        if (!$enabled)     return back()->with('error', "DOKU {$label} belum dikonfigurasi/aktif — tidak bisa cek {$inv->invoice_number}.");
        if ($err !== null) return back()->with('error', "Gagal cek DOKU {$inv->invoice_number} ({$label}): {$err}");
        if (!$paid)        return back()->with('error', "Invoice {$inv->invoice_number} ({$label}) → BELUM LUNAS: tidak ada/belum terbayar di DOKU {$label}.");

        $summary = "DOKU {$inv->invoice_number} ({$label}): ✅ PAID · amount DOKU Rp " . number_format($amt, 0, ',', '.')
            . ' vs invoice Rp ' . number_format((float) $inv->total_amount, 0, ',', '.')
            . ' → ' . ($match ? 'AMOUNT COCOK ✅' : 'AMOUNT BEDA ⚠️')
            . (!empty($ext['txn_id']) ? ' · txn ' . $ext['txn_id'] : '')
            . ($applied ? ' · STATUS DIUPDATE JADI LUNAS ✅' : ($match && $inv->status === 'paid' ? ' · sudah lunas' : ''));

        return back()->with($match ? 'success' : 'error', $summary);
    }

    /** Cek DOKU untuk SEMUA baris double di halaman aktif (kedua sisi A & B) sekaligus. */
    public function duplicateInvoiceBulkRecheck(Request $request)
    {
        $this->guardDupAdmin();
        @set_time_limit(0);

        // Re-derive slice yang SAMA dengan halaman aktif (month/search/page/per_page).
        $month = (is_string($request->input('month')) && preg_match('/^\d{4}-\d{2}$/', $request->input('month')))
            ? $request->input('month') : null;
        $dupNumbers = $this->duplicateInvoiceNumbers($month);
        if ($s = trim((string) $request->search)) {
            $dupNumbers = $dupNumbers->filter(fn ($n) => str_contains(strtolower((string) $n), strtolower($s)))->values();
        }
        $perPage = in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25;
        $page    = max(1, (int) $request->input('page', 1));
        $slice   = $dupNumbers->forPage($page, $perPage)->values();

        $results = [];
        $stat    = ['paid_match' => 0, 'paid_diff' => 0, 'unpaid' => 0, 'cash' => 0, 'error' => 0, 'applied' => 0];

        foreach ([['a', CompanyContext::CONNECTION_A], ['b', CompanyContext::CONNECTION_B]] as [$company, $conn]) {
            $invs = Invoice::on($conn)->whereIn('invoice_number', $slice)->get(['id', 'invoice_number', 'total_amount', 'status']);
            if ($invs->isEmpty()) continue;

            // Pembayaran NON-DOKU (cash/transfer/manual) per invoice → sah, jangan cek/tandai belum lunas.
            $nonDoku = \App\Models\Payment::on($conn)->whereIn('invoice_id', $invs->pluck('id'))
                ->where(fn ($q) => $q->whereNull('gateway')->orWhere('gateway', '!=', 'doku'))
                ->pluck('invoice_id')->flip();

            $prev = \Illuminate\Support\Facades\DB::getDefaultConnection();
            try {
                \Illuminate\Support\Facades\DB::setDefaultConnection($conn); // → kredensial DOKU perusahaan tsb
                $doku    = app(\App\Services\DokuService::class);
                $enabled = $doku->isEnabled();
                foreach ($invs as $inv) {
                    $key = $company . '-' . $inv->id;
                    // Sudah dibayar cash/transfer → lunas sah, skip DOKU.
                    if (isset($nonDoku[$inv->id])) {
                        $results[$key] = ['status' => 'cash']; $stat['cash']++;
                        $this->saveDokuCheck($company, $inv, 'cash'); continue;
                    }
                    if (!$enabled) {
                        $results[$key] = ['status' => 'noconfig']; $stat['error']++;
                        $this->saveDokuCheck($company, $inv, 'noconfig'); continue;
                    }
                    try {
                        $status = $doku->checkStatus($inv);
                    } catch (\Throwable $e) {
                        $results[$key] = ['status' => 'error']; $stat['error']++;
                        $this->saveDokuCheck($company, $inv, 'error'); continue;
                    }
                    $paid = $status ? $doku->isPaidStatus($status) : false;
                    // Tidak ada transaksi / belum lunas di DOKU sendiri → BELUM LUNAS.
                    if (!$paid) {
                        $results[$key] = ['status' => 'unpaid']; $stat['unpaid']++;
                        $this->saveDokuCheck($company, $inv, 'unpaid'); continue;
                    }
                    $ext   = $doku->extractTransactionData($status);
                    $amt   = (float) ($ext['amount'] ?? 0);
                    $match = abs($amt - (float) $inv->total_amount) < 1;
                    // VALID (PAID + amount cocok) & belum lunas → langsung update status pembayaran.
                    $applied = false;
                    if ($match && $inv->status !== 'paid') {
                        try { $applied = $this->applyDokuPayment($inv, $status, $doku); }
                        catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('[DupBulk apply] ' . $e->getMessage()); }
                    }
                    $results[$key] = ['status' => 'paid', 'amount' => $amt, 'match' => $match, 'txn' => $ext['txn_id'] ?? null, 'applied' => $applied];
                    if ($match) $stat['paid_match']++;
                    else        $stat['paid_diff']++;
                    if ($applied) $stat['applied']++;
                    $this->saveDokuCheck($company, $inv, $match ? 'paid' : 'paid_diff', [
                        'is_paid' => true, 'match' => $match, 'applied' => $applied,
                        'amount' => $amt, 'txn' => $ext['txn_id'] ?? null, 'payer' => $ext['payer_name'] ?? null,
                    ]);
                }
            } finally {
                \Illuminate\Support\Facades\DB::setDefaultConnection($prev);
            }
        }

        \App\Services\ActivityLogger::log('invoice', 'duplicate_bulk_recheck',
            'Bulk cek DOKU ' . $slice->count() . ' nomor double: ' . json_encode($stat));

        $msg = "Cek DOKU selesai untuk {$slice->count()} nomor double — "
            . "{$stat['paid_match']} PAID DOKU cocok, {$stat['paid_diff']} PAID amount beda, "
            . "{$stat['unpaid']} BELUM LUNAS (tak ada/belum bayar di DOKU), {$stat['cash']} lunas Cash/Transfer"
            . ($stat['error'] ? ", {$stat['error']} error/DOKU nonaktif" : '')
            . ($stat['applied'] ? " · {$stat['applied']} invoice status diupdate jadi LUNAS" : '') . '.';

        return back()->with('doku_recheck', $results)->with('success', $msg);
    }

    /**
     * Halaman monitoring: pelanggan aktif yang BELUM punya invoice di periode (bulan) tertentu.
     * Scan kedua DB (Co. A + Co. B). Filter by reseller, bulan, tahun.
     */
    public function missingInvoice(Request $request)
    {
        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year',  now()->year);
        if ($month < 1 || $month > 12) $month = now()->month;
        if ($year  < 2020 || $year > now()->year + 1) $year = now()->year;

        $resellerFilter = $request->filled('reseller_id') ? (int) $request->input('reseller_id') : null;
        $search         = trim((string) $request->input('search', ''));

        // Periode: bulan tertentu
        $periodStart = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd   = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();

        $allCustomers = collect();

        // Scan kedua DB
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                // Customer aktif yang TIDAK punya invoice di periode ini
                $q = Customer::on($conn)
                    ->where('status', 'active')
                    // Konsisten dgn InvoiceService::bulkGenerate: invoice dianggap ADA
                    // jika periode tagihannya bertampalan dgn bulan terpilih (bukan invoice_date,
                    // yg bisa jatuh di bulan lain), dan status bukan cancelled.
                    ->whereDoesntHave('invoices', function ($w) use ($periodStart, $periodEnd) {
                        $w->whereNotIn('status', ['cancelled'])
                          ->where('period_start', '<=', $periodEnd)
                          ->where('period_end', '>=', $periodStart);
                    })
                    ->with(['package:id,name,price', 'reseller:id,name']);

                // Filter reseller: "0" = admin (reseller_id NULL), N = specific
                if ($resellerFilter !== null) {
                    if ($resellerFilter === 0) {
                        $q->whereNull('reseller_id');
                    } else {
                        $q->where('reseller_id', $resellerFilter);
                    }
                }
                if ($search) {
                    $q->where(function ($w) use ($search) {
                        $w->where('name',        'like', "%{$search}%")
                          ->orWhere('customer_id','like', "%{$search}%")
                          ->orWhere('whatsapp',   'like', "%{$search}%");
                    });
                }

                $rows = $q->orderBy('name')->get();
                foreach ($rows as $c) {
                    $c->_db = $conn;
                }
                $allCustomers = $allCustomers->merge($rows);
            } catch (\Throwable $e) {
                \Log::warning("[missingInvoice] {$conn} error: " . $e->getMessage());
            }
        }

        // Sort by name
        $allCustomers = $allCustomers->sortBy('name')->values();

        // Pagination
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100], true)) $perPage = 10;
        $page  = max(1, (int) $request->input('page', 1));
        $slice = $allCustomers->slice(($page - 1) * $perPage, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            $slice, $allCustomers->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $stats = [
            'total'      => $allCustomers->count(),
            'period'     => $periodStart->locale('id')->isoFormat('MMMM YYYY'),
        ];

        $resellers = Reseller::orderBy('name')->get(['id', 'name']);
        $years     = range(now()->year - 2, now()->year + 1);

        // Hitung LIVE jumlah invoice yang double (nomor sama di A & B) untuk badge tombol.
        $duplicateInvoiceCount = $this->duplicateInvoiceNumbers()->count();

        return response()
            ->view('monitoring.missing-invoice', [
                'paginator' => $paginator,
                'customers' => $paginator->getCollection(),
                'stats'     => $stats,
                'resellers' => $resellers,
                'years'     => $years,
                'month'     => $month,
                'year'      => $year,
                'perPage'   => $perPage,
                'duplicateInvoiceCount' => $duplicateInvoiceCount,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /**
     * Bulk generate invoice untuk customer yang di-select.
     * Body: { customers: [{id, _db}, ...], year, month, invoice_date?, due_date? }
     *
     * Customer reseller (reseller_id != NULL) otomatis masuk Tagihan Reseller
     * lewat relasi invoice.customer.reseller_id. Tidak perlu logika khusus.
     */
    public function missingInvoiceBulkGenerate(Request $request)
    {
        $data = $request->validate([
            'customers'      => 'required|array|min:1|max:500',
            'customers.*.id' => 'required|integer',
            'customers.*._db'=> 'required|in:mysql,mysql_b',
            'year'           => 'required|integer|min:2020|max:2100',
            'month'          => 'required|integer|min:1|max:12',
            'invoice_date'   => 'nullable|date',
            'due_date'       => 'nullable|date|after_or_equal:invoice_date',
        ]);

        $year  = (int) $data['year'];
        $month = (int) $data['month'];

        $periodStart = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd   = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();

        // Tanggal custom dari user (lebih prioritas) atau default dari periode
        $invoiceDate = !empty($data['invoice_date'])
            ? \Carbon\Carbon::parse($data['invoice_date'])->format('Y-m-d')
            : $periodStart->format('Y-m-d');

        $dueDays = (int) setting('invoice_due_days', 15);
        $dueDate = !empty($data['due_date'])
            ? \Carbon\Carbon::parse($data['due_date'])->format('Y-m-d')
            : \Carbon\Carbon::parse($invoiceDate)->copy()->addDays($dueDays)->format('Y-m-d');

        // Group by DB untuk efisiensi
        $byDb = [];
        foreach ($data['customers'] as $c) {
            $byDb[$c['_db']][] = (int) $c['id'];
        }

        $okCount = 0; $skipCount = 0; $failCount = 0; $errors = []; $created = [];

        $originalDefault = DB::getDefaultConnection();
        $svc = new InvoiceService();

        foreach ($byDb as $conn => $ids) {
            DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            foreach ($ids as $id) {
                $cust = null;
                try {
                    // Pre-flight: pastikan customer + package masih valid
                    $cust = Customer::on($conn)->with('package')->find($id);
                    if (!$cust) {
                        throw new \RuntimeException("Customer ID #{$id} tidak ditemukan");
                    }
                    if (!$cust->package) {
                        throw new \RuntimeException("Belum punya paket — assign paket dulu di profil pelanggan");
                    }

                    // Skip kalau sudah ada invoice di periode ini.
                    // Unique constraint DB: (customer_id, period_start) → cek pakai period_start.
                    $exists = Invoice::on($conn)
                        ->where('customer_id', $id)
                        ->where('period_start', $periodStart->format('Y-m-d'))
                        ->exists();
                    if ($exists) { $skipCount++; continue; }

                    $newInvoice = $svc->create(
                        $id,
                        $periodStart->format('Y-m-d'),
                        $periodEnd->format('Y-m-d'),
                        $dueDate,
                        0,
                        '',
                        $invoiceDate
                    );
                    $okCount++;

                    // Tracking: catat invoice yang dibuat dengan link
                    $isReseller = (bool) $cust->reseller_id;
                    $created[] = [
                        'customer'      => $cust->customer_id . ' (' . $cust->name . ')',
                        'invoice_no'    => $newInvoice->invoice_number,
                        'total'         => (float) $newInvoice->total_amount,
                        'is_reseller'   => $isReseller,
                        'reseller_name' => $cust->reseller?->name,
                        'db'            => $conn === 'mysql_b' ? 'Co. B' : 'Co. A',
                        'url'           => route(
                            // Customer reseller → kemitraan invoice page
                            $isReseller ? 'kemitraan.invoices.show' : 'invoices.show',
                            $newInvoice->id
                        ),
                    ];
                } catch (\Throwable $e) {
                    $custLabel = $cust ? "{$cust->customer_id} ({$cust->name})" : "ID #{$id}";
                    $raw = $e->getMessage();

                    // Duplicate constraint = sudah ada invoice di periode ini (race condition).
                    // Anggap skip, bukan fail.
                    if (str_contains($raw, '1062 Duplicate') || str_contains($raw, 'invoices_customer_period_unique')) {
                        $skipCount++;
                        \Log::info("[missingInvoiceBulkGenerate] SKIP duplikat [{$conn}] {$custLabel}");
                        continue;
                    }

                    $failCount++;
                    $reason = $this->friendlyInvoiceError($e);
                    $errors[] = [
                        'customer'  => $custLabel,
                        'reason'    => $reason,
                        'db'        => $conn === 'mysql_b' ? 'Co. B' : 'Co. A',
                    ];

                    \Log::warning("[missingInvoiceBulkGenerate] [{$conn}] {$custLabel}: " . $raw, [
                        'exception_class' => get_class($e),
                        'trace'           => substr($e->getTraceAsString(), 0, 1500),
                    ]);
                }
            }
        }

        // Restore default connection
        DB::setDefaultConnection($originalDefault);
        config(['database.default' => $originalDefault]);

        return response()->json([
            'success' => $okCount > 0,
            'ok'      => $okCount,
            'skip'    => $skipCount,
            'fail'    => $failCount,
            'errors'  => array_slice($errors, 0, 10),
            'created' => array_slice($created, 0, 100),
            'message' => "Generate selesai: {$okCount} invoice dibuat"
                       . ($skipCount > 0 ? ", {$skipCount} dilewati (sudah ada)" : '')
                       . ($failCount > 0 ? ", {$failCount} gagal" : '') . '.',
        ]);
    }

    /**
     * Translate exception generate invoice ke pesan user-friendly bahasa Indonesia.
     */
    private function friendlyInvoiceError(\Throwable $e): string
    {
        $raw = $e->getMessage();

        // Duplicate (sudah ada invoice di periode yang sama)
        if (str_contains($raw, '1062 Duplicate') || str_contains($raw, 'invoices_customer_period_unique')) {
            return 'Sudah ada invoice di periode yang sama — di-skip.';
        }
        // FK constraint
        if (str_contains($raw, '1452')) {
            return 'Foreign key gagal — data terkait (paket/pelanggan) sudah dihapus.';
        }
        // Connection
        if (str_contains($raw, 'Connection refused') || str_contains($raw, 'SQLSTATE[HY000]')) {
            return 'Gagal koneksi database. Coba lagi sebentar.';
        }
        // Field null/undefined
        if (str_contains($raw, 'on null') || str_contains($raw, 'Trying to access')) {
            return 'Data tidak lengkap (kemungkinan paket sudah dihapus).';
        }
        // Tax/calculation
        if (str_contains($raw, 'price') && str_contains($raw, '0')) {
            return 'Harga paket nol — set harga di pengaturan paket dulu.';
        }
        // RuntimeException dari pre-flight check (sudah readable)
        if ($e instanceof \RuntimeException) {
            return $raw;
        }
        // Generic SQL error — trim ke pesan utama
        if (preg_match('/SQLSTATE\[\d+\]:.*?(?:1\d{3})?\s+(.+?)(?:\(Connection|\(SQL:|$)/s', $raw, $m)) {
            return 'DB error: ' . trim($m[1]);
        }
        // Fallback: ambil 200 karakter pertama
        return 'Error: ' . substr(trim($raw), 0, 200);
    }

    /**
     * Export pelanggan tanpa invoice ke Excel/PDF, mengikuti filter yang sedang aktif.
     */
    public function missingInvoiceExport(Request $request, string $format)
    {
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);

        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year',  now()->year);
        if ($month < 1 || $month > 12) $month = now()->month;
        if ($year  < 2020 || $year > now()->year + 1) $year = now()->year;

        $resellerFilter = $request->filled('reseller_id') ? (int) $request->input('reseller_id') : null;
        $search         = trim((string) $request->input('search', ''));

        $periodStart = \Carbon\Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd   = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();
        $periodLabel = $periodStart->locale('id')->isoFormat('MMMM YYYY');

        $allCustomers = collect();
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                $q = Customer::on($conn)
                    ->where('status', 'active')
                    // Konsisten dgn InvoiceService::bulkGenerate (lihat missingInvoice()).
                    ->whereDoesntHave('invoices', function ($w) use ($periodStart, $periodEnd) {
                        $w->whereNotIn('status', ['cancelled'])
                          ->where('period_start', '<=', $periodEnd)
                          ->where('period_end', '>=', $periodStart);
                    })
                    ->with(['package:id,name,price', 'reseller:id,name']);

                if ($resellerFilter !== null) {
                    if ($resellerFilter === 0) $q->whereNull('reseller_id');
                    else                       $q->where('reseller_id', $resellerFilter);
                }
                if ($search) {
                    $q->where(function ($w) use ($search) {
                        $w->where('name',        'like', "%{$search}%")
                          ->orWhere('customer_id','like', "%{$search}%")
                          ->orWhere('whatsapp',   'like', "%{$search}%");
                    });
                }
                $rows = $q->orderBy('name')->get();
                foreach ($rows as $c) $c->_db = $conn;
                $allCustomers = $allCustomers->merge($rows);
            } catch (\Throwable) {}
        }
        $allCustomers = $allCustomers->sortBy('name')->values();

        // Build filter info string
        $parts = [];
        if ($resellerFilter !== null) {
            if ($resellerFilter === 0) {
                $parts[] = 'Reseller: Admin / ISP';
            } else {
                $r = Reseller::find($resellerFilter);
                if ($r) $parts[] = 'Reseller: ' . $r->name;
            }
        }
        if ($search) $parts[] = 'Cari: "' . $search . '"';
        $filterInfo = implode(' · ', $parts);

        $fileName = 'pelanggan-tanpa-invoice-' . $periodStart->format('Y-m');

        if ($format === 'excel') {
            return Excel::download(new MissingInvoiceExport($allCustomers, $periodLabel), $fileName . '.xlsx');
        }

        // PDF
        $pdf = Pdf::loadView('monitoring.missing-invoice-pdf', [
            'customers'   => $allCustomers,
            'periodLabel' => $periodLabel,
            'filterInfo'  => $filterInfo,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($fileName . '.pdf');
    }
}
