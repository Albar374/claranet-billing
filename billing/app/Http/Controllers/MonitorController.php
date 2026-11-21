<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\WhatsappMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Monitor alur sistem realtime — "jaring dinamis". Developer only.
 * Sumber: audit log, pembayaran, chat WhatsApp, sinkronisasi, PPPoE up/down (RADIUS),
 * + event eksternal (CS Online & NOC Online via /webhook/monitor/ingest).
 * Tiap event membawa daftar "actors" (pelanggan/admin/teknisi/reseller) → node transien
 * per-aktor di grafik, sehingga detail per-pelanggan / per-admin / per-teknisi terlihat.
 */
class MonitorController extends Controller
{
    private const PPPOE_SET = 'monitor:pppoe_online_set';
    private const DETECT_AT = 'monitor:pppoe_detect_at';
    private const SYNC_SIG  = 'monitor:sync_sig';
    private const BUFFER    = 'monitor:buffer';   // event efemeral internal (pppoe/sync)
    private const EXTERNAL  = 'monitor:external';  // event dari CS Online & NOC (ingest)

    public function index()
    {
        $noc = [
            'enabled'  => setting('noc_push_enabled', '0') === '1',
            'base_url' => setting('noc_base_url', ''),
            'has_key'  => (string) setting('noc_api_key', '') !== '',
        ];
        return view('monitor.index', compact('noc'));
    }

    /** Simpan konfigurasi push PPPoE-offline ke NOC. */
    public function saveNocPush(Request $request)
    {
        \App\Models\Setting::set('noc_push_enabled', $request->boolean('enabled') ? '1' : '0', 'NOC Push PPPoE Offline', 'text', 'noc');
        \App\Models\Setting::set('noc_base_url', rtrim(trim((string) $request->input('base_url')), '/'), 'NOC Base URL', 'text', 'noc');
        if ($request->filled('api_key') && $request->input('api_key') !== '••••') {
            \App\Models\Setting::set('noc_api_key', trim((string) $request->input('api_key')), 'NOC API Key', 'text', 'noc');
        }
        return back()->with('success', 'Konfigurasi NOC Push disimpan.');
    }

    /**
     * "Open Office" — hasilkan giliran obrolan OTONOM antar pekerja (AI 9Router).
     * Frontend mengirim konteks nyata (daftar offline, aktivitas terakhir, riwayat
     * obrolan) agar dialog membumi. Di-throttle ringan agar hemat token/kuota AI.
     */
    public function officeChat(Request $request, \App\Services\OfficeAiService $office)
    {
        $data = $request->validate([
            'offline'          => 'nullable|array',
            'offline.*'        => 'nullable|string|max:40',
            'recent'           => 'nullable|array',
            'recent.*'         => 'nullable|string|max:120',
            'history'          => 'nullable|array',
            'history.*.speaker'=> 'nullable|string|max:16',
            'history.*.text'   => 'nullable|string|max:160',
        ]);

        $tk = $this->openTicketStatus();
        $turns = $office->nextTurns([
            'offline' => $data['offline'] ?? [],
            'recent'  => $data['recent'] ?? [],
            'history' => $data['history'] ?? [],
            'install' => $tk['install'],
            'trouble' => $tk['trouble'],
        ]);

        return response()->json([
            'ok' => true, 'ai' => $office->enabled(), 'turns' => $turns,
            'tickets' => ['install' => count($tk['install']), 'trouble' => count($tk['trouble'])],
            'technicians' => $tk['technicians'],
        ]);
    }

    /**
     * Perintah langsung ke satu karakter (klik → form prompt). Mengembalikan balasan
     * karakter + kode gerak (pole/home/cs/noc/billing/wander/stay).
     */
    public function officeCommand(Request $request, \App\Services\OfficeAiService $office)
    {
        $data = $request->validate([
            'target'   => 'required|string|in:cs,noc,billing,teknisi,teknisi2',
            'prompt'   => 'required|string|max:300',
            'offline'  => 'nullable|array',
            'offline.*'=> 'nullable|string|max:40',
        ]);

        $res = $office->command($data['target'], $data['prompt'], ['offline' => $data['offline'] ?? []]);
        return response()->json(['ok' => true, 'ai' => $office->enabled()] + $res);
    }

    /**
     * Laporan Gangguan — pelanggan paling SERING OFFLINE berdasarkan RADIUS accounting
     * (radacct). Rentang (1 hari / 1 minggu / 1 bulan) & urutan dipilih via FILTER:
     *   - sort=disc     : paling sering putus (default)
     *   - sort=unstable : paling TIDAK stabil (stabilitas terendah)
     *   - sort=stable   : paling stabil (stabilitas tertinggi)
     * Metrik: jumlah putus (sesi ber-acctstoptime) + % stabilitas (durasi online / panjang jendela).
     */
    public function gangguanReport(Request $request)
    {
        $radius  = app(\App\Services\RadiusService::class);
        $range   = in_array($request->get('range'), ['1d', '7d', '30d'], true) ? $request->get('range') : '7d';
        $sort    = in_array($request->get('sort'), ['disc', 'stable', 'unstable'], true) ? $request->get('sort') : 'disc';
        $windows = ['1d' => 1, '7d' => 7, '30d' => 30];
        $days    = $windows[$range];

        $view = ['enabled' => $radius->enabled(), 'range' => $range, 'sort' => $sort, 'rows' => [],
                 'error' => null, 'generated_at' => now(), 'total_users' => 0];

        if (!$radius->enabled()) {
            $view['error'] = 'Integrasi RADIUS belum diaktifkan — laporan gangguan memakai data accounting (radacct) RADIUS.';
            return view('monitor.gangguan', $view);
        }

        try {
            $conn = $radius->connection();
            $conn->getPdo();

            // Agregat per-user pada rentang terpilih (1 baris/user).
            $agg = $conn->table('radacct')
                ->where('acctstarttime', '>=', now()->subDays($days))
                ->selectRaw('username, COUNT(*) AS sessions, '
                    . 'SUM(CASE WHEN acctstoptime IS NOT NULL THEN 1 ELSE 0 END) AS disconnects, '
                    . 'SUM(COALESCE(acctsessiontime,0)) AS online_secs, '
                    . 'MAX(acctstoptime) AS last_stop')
                ->groupBy('username')
                ->get();
            $view['total_users'] = $agg->count();

            // Stabilitas berbasis FREKUENSI PUTUS: makin sering putus → makin rendah.
            //  - 0 putus                → 100% (stabil)
            //  - ≥ 1 putus/jam (24×hari) → 0%  (sangat tidak stabil)
            // Penalti linier terhadap putus-per-hari (robust untuk flapping ekstrem).
            $dropsForZero = max(1, 24 * $days);
            $list = $agg->map(function ($r) use ($dropsForZero) {
                $disc = (int) $r->disconnects;
                $stab = round(max(0, 100 * (1 - min(1, $disc / $dropsForZero))), 1);
                return [
                    'username'  => $r->username,
                    'disc'      => $disc,
                    'sess'      => (int) $r->sessions,
                    'stab'      => $stab,
                    'last_stop' => $r->last_stop,
                ];
            })->values();

            // Urutkan sesuai filter, lalu ambil 150 teratas.
            $sorted = match ($sort) {
                'stable'   => $list->sortByDesc('stab')->values(),              // paling stabil
                'unstable' => $list->sortBy('stab')->values(),                  // paling tidak stabil
                default    => $list->sortByDesc('disc')->values(),              // paling sering putus
            };
            $top = $sorted->take(150)->values();
            $usernames = $top->pluck('username')->all();

            // Peta username → info pelanggan (lintas A & B).
            $custMap = [];
            foreach ([\App\Services\CompanyContext::CONNECTION_A => 'A', \App\Services\CompanyContext::CONNECTION_B => 'B'] as $db => $label) {
                try {
                    Customer::on($db)->whereIn('pppoe_username', $usernames)
                        ->with(['package:id,name', 'zone:id,name'])
                        ->get(['id', 'pppoe_username', 'name', 'package_id', 'zone_id'])
                        ->each(function ($c) use (&$custMap, $label) {
                            if (!isset($custMap[$c->pppoe_username])) {
                                $custMap[$c->pppoe_username] = [
                                    'name' => $c->name, 'company' => $label,
                                    'package' => $c->package?->name, 'zone' => $c->zone?->name,
                                ];
                            }
                        });
                } catch (\Throwable) {}
            }

            $view['rows'] = $top->map(function ($r) use ($custMap) {
                $cust = $custMap[$r['username']] ?? null;
                return $r + [
                    'name'    => $cust['name'] ?? '(tak dikenal)',
                    'company' => $cust['company'] ?? null,
                    'package' => $cust['package'] ?? null,
                    'zone'    => $cust['zone'] ?? null,
                ];
            })->all();
        } catch (\Throwable $e) {
            $view['error'] = 'Gagal mengambil data RADIUS: ' . $e->getMessage();
        }

        return view('monitor.gangguan', $view);
    }

    /**
     * Tiket pemasangan & gangguan yang masih open/in_progress: nama pelanggan/prospek +
     * daftar NAMA TEKNISI yang ditugaskan (distinct) → dipakai Office Live agar jumlah &
     * nama teknisi di simulasi sama dengan yang di tiket.
     */
    private function openTicketStatus(): array
    {
        $names = function ($type) {
            try {
                return \App\Models\Ticket::whereIn('status', ['open', 'in_progress'])
                    ->where('type', $type)
                    ->with(['customer:id,name', 'prospect:id,name'])
                    ->latest('id')->limit(6)->get()
                    ->map(fn ($t) => $t->customer->name ?? $t->prospect->name ?? ('Tiket #' . $t->id))
                    ->filter()->values()->all();
            } catch (\Throwable $e) {
                return [];
            }
        };

        // Teknisi yang sedang bertugas pada tiket pemasangan/gangguan terbuka (distinct, maks 6).
        $technicians = [];
        try {
            $technicians = \App\Models\Ticket::whereIn('status', ['open', 'in_progress'])
                ->whereIn('type', ['pemasangan', 'gangguan'])
                ->with('technicians:id,name')
                ->latest('id')->limit(40)->get()
                ->flatMap(fn ($t) => $t->technicians->pluck('name'))
                ->filter()->unique()->take(6)->values()->all();
        } catch (\Throwable $e) {
            $technicians = [];
        }

        return ['install' => $names('pemasangan'), 'trouble' => $names('gangguan'), 'technicians' => $technicians];
    }

    /** AJAX polling. `after` = unix-seconds cursor (0/empty = seed). */
    public function events(Request $request)
    {
        // Poll pertama (init=1): jangan kirim event lama sama sekali — cukup set baseline
        // deteksi + kembalikan cursor "sekarang" supaya ticker mulai bersih (realtime).
        if ($request->boolean('init')) {
            $this->detectPppoe();   // set baseline online-set (tanpa membuat event)
            $this->detectSync();
            return response()->json(['events' => [], 'cursor' => now()->timestamp]);
        }

        $afterTs = (float) $request->input('after', 0);
        $seed    = $afterTs <= 0;
        $since   = $seed ? now()->subSeconds(60) : Carbon::createFromTimestamp($afterTs - 2);

        $events = [];
        $this->detectPppoe();
        $this->detectSync();

        // 1) Buffer internal (pppoe/sync) + 2) buffer eksternal (CS Online/NOC).
        foreach ([self::BUFFER, self::EXTERNAL] as $bufKey) {
            foreach ((array) Cache::get($bufKey, []) as $e) {
                if (($e['ts'] ?? 0) > ($afterTs * 1000)) $events[] = $e;
            }
        }

        // Gabung DUA DB perusahaan (A & B) jadi satu monitor. uid di-prefix koneksi
        // agar id yang sama antar-DB tak bentrok/ter-dedupe keliru.
        $conns = [\App\Services\CompanyContext::CONNECTION_A => 'a', \App\Services\CompanyContext::CONNECTION_B => 'b'];
        foreach ($conns as $conn => $tag) {
            // 3) Pembayaran.
            try {
                Payment::on($conn)->with(['customer:id,name', 'receivedBy:id,name'])
                    ->where('created_at', '>', $since)->orderBy('created_at')->limit(40)->get()
                    ->each(function ($p) use (&$events, $tag) {
                        $nm = $p->customer->name ?? null;
                        $amt = 'Rp ' . number_format((float) $p->amount, 0, ',', '.');
                        $via = $p->method ?: ($p->gateway ?: null);
                        $isDoku = stripos((string) ($p->gateway . $p->method), 'doku') !== false || stripos((string) $p->method, 'qris') !== false;
                        $channel = $this->paymentChannel($p, $isDoku); // QRIS / BRI / DOKU / Tunai / dll
                        $actors = [];
                        if ($nm) $actors[] = ['type' => 'pelanggan', 'name' => $nm];
                        if ($channel) $actors[] = ['type' => 'channel', 'name' => $channel];
                        $admin = $p->receivedBy->name ?? null;
                        if ($admin) $actors[] = ['type' => 'admin', 'name' => $admin];
                        $events[] = $this->ev("pay-{$tag}-" . $p->id, $p->created_at, 'payment',
                            $isDoku ? ['doku', 'invoice', 'core', 'mikrotik', 'pelanggan'] : ['core', 'invoice', 'mikrotik', 'pelanggan'],
                            ($nm ? $nm . ' ' : '') . 'bayar ' . $amt . ($channel ? ' · ' . $channel : ($via ? ' · ' . $via : '')) . ($admin ? ' (oleh ' . $admin . ')' : ''),
                            $actors, 'info', strtoupper($tag));
                    });
            } catch (\Throwable) {}

            // 4) Chat WhatsApp.
            try {
                WhatsappMessage::on($conn)->with(['contact:id,name,wa_number,customer_id', 'sender:id,name'])
                    ->where('created_at', '>', $since)->orderBy('created_at')->limit(40)->get()
                    ->each(function ($m) use (&$events, $tag) {
                        $nm  = $m->contact->name ?? ($m->contact->wa_number ?? null);
                        $txt = Str::limit((string) ($m->content ?: '[' . $m->type . ']'), 50);
                        $actors = $nm ? [['type' => 'pelanggan', 'name' => $nm]] : [];
                        if ($m->direction === 'in') {
                            $events[] = $this->ev("wa-{$tag}-" . $m->id, $m->created_at, 'chat_in',
                                ['pelanggan', 'cs', 'core'], ($nm ? $nm . ': ' : 'Pelanggan: ') . $txt, $actors, 'info', strtoupper($tag));
                        } else {
                            $agent = $m->sender->name ?? null;
                            if ($agent) $actors[] = ['type' => 'admin', 'name' => $agent];
                            $events[] = $this->ev("wa-{$tag}-" . $m->id, $m->created_at, 'chat_out',
                                ['cs', 'pelanggan'], ($agent ? $agent . ' → ' : 'CS → ') . ($nm ?: 'pelanggan') . ': ' . $txt, $actors, 'info', strtoupper($tag));
                        }
                    });
            } catch (\Throwable) {}

            // 5) Audit log umum.
            try {
                SystemLog::on($conn)->where('created_at', '>', $since)->orderBy('created_at')
                    ->limit($seed ? 20 : 40)
                    ->get(['id', 'type', 'action', 'level', 'subject_type', 'subject_id', 'description', 'user_name', 'created_at'])
                    ->each(fn ($r) => $events[] = $this->mapLog($r, $tag));
            } catch (\Throwable) {}
        }

        // Dedupe + sort + cap.
        $seen = [];
        $events = array_values(array_filter($events, function ($e) use (&$seen) {
            if (!isset($e['uid']) || isset($seen[$e['uid']])) return false;
            $seen[$e['uid']] = true; return true;
        }));
        usort($events, fn ($a, $b) => $a['ts'] <=> $b['ts']);
        if (count($events) > 150) $events = array_slice($events, -150);

        return response()->json(['events' => $events, 'cursor' => now()->timestamp]);
    }

    /**
     * Ingest event dari aplikasi eksternal (CS Online, NOC Online).
     * POST /webhook/monitor/ingest  (x-api-key). Body:
     *   { source: 'cs'|'noc', kind, label, actors:[{type,name}], level, chain? }
     */
    public function ingest(Request $request)
    {
        $key = $request->header('x-api-key');
        if (!$key || !hash_equals((string) config('services.wa_gateway.key'), (string) $key))
            return response()->json(['ok' => false], 401);

        $source = $request->input('source') === 'noc' ? 'noc' : 'cs';
        $kind   = (string) ($request->input('kind') ?: ($source === 'noc' ? 'noc' : 'cs'));
        $label  = Str::limit((string) $request->input('label', 'aktivitas'), 140);
        $detail = Str::limit((string) $request->input('detail', ''), 600);  // analisa lengkap (NOC)
        $level  = in_array($request->input('level'), ['info', 'warn', 'error'], true) ? $request->input('level') : 'info';
        $actors = [];
        foreach ((array) $request->input('actors', []) as $a) {
            $type = in_array(($a['type'] ?? ''), ['pelanggan', 'admin', 'teknisi', 'reseller', 'nas', 'channel'], true) ? $a['type'] : 'pelanggan';
            $name = trim((string) ($a['name'] ?? ''));
            if ($name !== '') $actors[] = ['type' => $type, 'name' => Str::limit($name, 40)];
        }
        // Rantai default per sumber (bisa dioverride).
        $chain = (array) $request->input('chain', []);
        if (!$chain) $chain = $source === 'noc' ? ['noc', 'core', 'pelanggan'] : ['cs', 'core', 'pelanggan'];

        $ev = $this->ev($source . '-' . Str::uuid(), now(), $kind, $chain, $label, $actors, $level);
        $ev['source'] = $source;
        if ($detail !== '') $ev['detail'] = $detail;

        $buf = (array) Cache::get(self::EXTERNAL, []);
        $buf[] = $ev;
        Cache::put(self::EXTERNAL, array_slice($buf, -120), 3600);

        return response()->json(['ok' => true]);
    }

    private function detectPppoe(): void
    {
        $last = (float) Cache::get(self::DETECT_AT, 0);
        if (microtime(true) - $last < 12) return;
        if (!Cache::add(self::DETECT_AT . ':lock', 1, 10)) return;
        Cache::put(self::DETECT_AT, microtime(true), 3600);
        try {
            $radius = app(\App\Services\RadiusService::class);
            if (!$radius->enabled()) return;
            $online = array_keys($radius->onlineSessions());
            $prev = (array) Cache::get(self::PPPOE_SET, []);
            $isFirst = empty($prev);
            Cache::put(self::PPPOE_SET, array_fill_keys($online, true), 3600);
            if ($isFirst) return;

            $wentDown = array_values(array_diff(array_keys($prev), $online));
            $wentUp   = array_values(array_diff($online, array_keys($prev)));
            if (!$wentDown && !$wentUp) return;

            // Info pelanggan: nama + ZONA (area) + VLAN → ditampilkan di label & deskripsi log.
            $wantUsers = array_merge($wentDown, $wentUp);
            $names = collect();   // username → name (kompat lama)
            $info  = [];          // username → ['name','zone','vlan']
            foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $cc) {
                try {
                    Customer::on($cc)->whereIn('pppoe_username', $wantUsers)
                        ->with('zone:id,name')
                        ->get(['pppoe_username', 'name', 'zone_id', 'vlan'])
                        ->each(function ($c) use (&$names, &$info) {
                            if (isset($info[$c->pppoe_username])) return;
                            $names[$c->pppoe_username] = $c->name;
                            $info[$c->pppoe_username] = ['name' => $c->name, 'zone' => $c->zone?->name, 'vlan' => $c->vlan];
                        });
                } catch (\Throwable) {}
            }
            // Deskripsi bawah log: "Area: <zona> · VLAN: <n>".
            $detailFor = function (string $u) use ($info) {
                $z = $info[$u]['zone'] ?? null; $v = $info[$u]['vlan'] ?? null;
                $parts = [];
                $parts[] = 'Area: ' . ($z ?: '—');
                if ($v) $parts[] = 'VLAN: ' . $v;
                return implode(' · ', $parts);
            };
            // Resolusi nama NAS/MikroTik dari IP → ['name'=>..., 'ip'=>...] (ticker "Nama (IP)").
            // Untuk OFFLINE: sesi aktif sudah tak ada → pakai NAS sesi TERAKHIR (lastNasIp).
            // Untuk ONLINE kembali: pakai sesi aktif (userSessions), fallback lastNasIp.
            $resolveNasIp = function (?string $nasIp) use ($radius) {
                if (!$nasIp) return null;
                $name = null;
                foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $cc) {
                    $n = \App\Models\MikrotikDevice::on($cc)->where('host', $nasIp)->value('name');
                    if ($n) { $name = $n; break; }
                }
                if (!$name) $name = $radius->nasName($nasIp); // shortname tabel nas
                return ['name' => $name, 'ip' => $nasIp];
            };
            $nasText = fn ($nas) => $nas ? ($nas['name'] ? $nas['name'] . ' (' . $nas['ip'] . ')' : $nas['ip']) : null;

            $buf = (array) Cache::get(self::BUFFER, []);
            foreach (array_slice($wentDown, 0, 15) as $u) {
                $nm = $names[$u] ?? $u;
                // Sertakan ID PPPoE di label bila beda dari nama pelanggan.
                $idTxt = ($nm === $u) ? '' : ' [' . $u . ']';
                $nas  = $resolveNasIp($radius->lastNasIp($u));        // NAS dari sesi terakhir
                $txt  = $nasText($nas);
                $actors = [['type' => 'pelanggan', 'name' => $nm]];
                if ($nas) $actors[] = ['type' => 'nas', 'name' => $nas['name'] ?: $nas['ip']];
                $e = $this->ev('ppp-down-' . $u . '-' . time(), now(), 'pppoe_down',
                    ['pelanggan', 'mikrotik', 'core'],
                    $nm . $idTxt . ' PPPoE OFFLINE' . ($txt ? ' @ ' . $txt : ''),
                    $actors, 'warn');
                $e['detail'] = $detailFor($u);
                $buf[] = $e;
            }
            foreach (array_slice($wentUp, 0, 15) as $u) {
                $nm = $names[$u] ?? $u;
                $idTxt = ($nm === $u) ? '' : ' [' . $u . ']';
                $ss = $radius->userSessions($u);
                $nas = $resolveNasIp($ss[0]['nas'] ?? $radius->lastNasIp($u));
                $txt = $nasText($nas);
                $actors = [['type' => 'pelanggan', 'name' => $nm]];
                if ($nas) $actors[] = ['type' => 'nas', 'name' => $nas['name'] ?: $nas['ip']];   // node NAS di grafik
                $e = $this->ev('ppp-up-' . $u . '-' . time(), now(), 'pppoe_up',
                    ['mikrotik', 'core', 'pelanggan'],
                    $nm . $idTxt . ' PPPoE ONLINE kembali' . ($txt ? ' @ ' . $txt : ''),
                    $actors, 'info');
                $e['detail'] = $detailFor($u);
                $buf[] = $e;
            }
            Cache::put(self::BUFFER, array_slice($buf, -100), 3600);
        } catch (\Throwable) {}
    }

    private function detectSync(): void
    {
        $sources = [
            'MikroTik' => \App\Jobs\SyncMikrotikAllJob::PROGRESS_KEY,
            'Isolir'   => \App\Jobs\ReconnectIsolirAllJob::PROGRESS_KEY,
        ];
        $buf = (array) Cache::get(self::BUFFER, []);
        $changed = false;
        foreach ($sources as $label => $key) {
            $p = Cache::get($key);
            if (!is_array($p)) continue;
            $s = ($p['status'] ?? '') . ':' . (($p['synced'] ?? $p['ok'] ?? 0));
            $prevSig = Cache::get(self::SYNC_SIG . ':' . $label);
            if ($prevSig !== $s && in_array(($p['status'] ?? ''), ['queued', 'running', 'completed'], true)) {
                $done = $p['synced'] ?? $p['ok'] ?? 0; $total = $p['total'] ?? 0;
                $buf[] = $this->ev('sync-' . $label . '-' . $s, now(), 'sync',
                    ['core', 'mikrotik', 'radius'],
                    'Sinkronisasi ' . $label . ' — ' . ($p['status'] ?? '') . " ({$done}/{$total})", [], 'info');
                $changed = true;
            }
            Cache::put(self::SYNC_SIG . ':' . $label, $s, 3600);
        }
        if ($changed) Cache::put(self::BUFFER, array_slice($buf, -100), 3600);
    }

    /** Tentukan channel pembayaran utk ditampilkan (QRIS/BRI/VA/Tunai/DOKU). */
    private function paymentChannel(Payment $p, bool $isDoku): ?string
    {
        // Coba dari gateway_raw DOKU (acquirer/channel) bila ada.
        $raw = is_array($p->gateway_raw) ? $p->gateway_raw : [];
        foreach (['acquirer', 'channel', 'payment_channel', 'acquirer_id', 'bank'] as $k) {
            $v = $raw[$k] ?? ($raw['payment'][$k] ?? null);
            if (is_string($v) && trim($v) !== '') return strtoupper(Str::limit(preg_replace('/[_\-]+/', ' ', $v), 18, ''));
        }
        $m = strtolower((string) $p->method);
        if (str_contains($m, 'qris')) return 'QRIS';
        if (str_contains($m, 'va') || str_contains($m, 'virtual')) return 'Virtual Account';
        if (str_contains($m, 'transfer')) return 'Transfer';
        if (str_contains($m, 'tunai') || str_contains($m, 'cash')) return 'Tunai';
        if ($isDoku) return 'DOKU';
        return $p->method ? strtoupper(Str::limit($p->method, 18, '')) : null;
    }

    private function mapLog(SystemLog $r, string $tag = 'a'): array
    {
        $subj = strtolower(class_basename($r->subject_type ?? ''));
        $hay  = strtolower(trim(($r->type ?? '') . ' ' . ($r->action ?? '') . ' ' . ($r->description ?? '')));
        $has  = fn (array $w) => (bool) array_filter($w, fn ($x) => str_contains($hay, $x));

        $isTicket = in_array($subj, ['ticket', 'installationrequest', 'projectticket', 'surveyticket'], true);

        [$kind, $chain] = match (true) {
            $has(['lunas', 'paid', 'doku', 'pembayaran', 'bayar', 'qris']) => ['payment', ['doku', 'invoice', 'core', 'mikrotik', 'pelanggan']],
            $has(['isolir', 'suspend', 'overdue', 'tangguh', 'jatuh tempo']) => ['isolir', ['invoice', 'core', 'mikrotik']],
            $has(['unisolir', 'reconnect', 'reaktiv', 'aktifkan', 'buka isolir', 'aktif kembali']) => ['reactivate', ['core', 'mikrotik', 'pelanggan']],
            $has(['whatsapp', 'chat', 'pesan', 'notif']) => ['chat_out', ['core', 'cs', 'pelanggan']],
            $has(['login', 'logout', 'masuk']) => ['auth', ['admin', 'core']],
            $isTicket || $has(['tiket', 'ticket', 'pasang', 'survei', 'gangguan', 'teknisi']) => ['ticket', ['teknisi', 'core']],
            $has(['onu', 'olt', 'redaman', 'signal']) => ['olt', ['olt', 'core']],
            default => ['generic', ['core']],
        };

        // Aktor dari user_name: login/model → admin; tiket → teknisi (via portal).
        $actors = [];
        if ($r->user_name) {
            $actorType = $isTicket ? 'teknisi' : (($kind === 'auth' || $kind === 'generic') ? 'admin' : 'admin');
            $actors[] = ['type' => $actorType, 'name' => $r->user_name];
        }

        $desc = $r->description ?: trim(($r->action ?? '') . ' ' . class_basename($r->subject_type ?? ''));
        return $this->ev("log-{$tag}-" . $r->id, $r->created_at, $kind, $chain, $desc ?: 'aktivitas', $actors, $r->level ?: 'info', strtoupper($tag));
    }

    /** @param array<int,array{type:string,name:string}> $actors */
    private function ev(string $uid, $at, string $kind, array $chain, string $label, array $actors, string $level, ?string $company = null): array
    {
        $c = $at instanceof Carbon ? $at->copy() : Carbon::parse($at);
        // Normalisasi ke timezone aplikasi (WIB) agar SEMUA event pakai jam yang sama,
        // walau sumbernya menyimpan dgn offset berbeda (mis. payment webhook vs audit log).
        $c = $c->timezone(config('app.timezone', 'Asia/Jakarta'));
        // customer: aktor pelanggan pertama (kompat lama + untuk node flow).
        $customer = null;
        foreach ($actors as $a) { if (($a['type'] ?? '') === 'pelanggan') { $customer = $a['name']; break; } }
        return [
            'uid'      => $uid,
            'ts'       => $c->getTimestampMs(),
            'at'       => $c->format('H:i:s'),
            'kind'     => $kind,
            'chain'    => $chain,
            'label'    => Str::limit($label, 140),
            'actors'   => $actors,
            'customer' => $customer,
            'level'    => $level,
            'company'  => $company,   // 'A' | 'B' | null (event lintas/efemeral)
        ];
    }
}
