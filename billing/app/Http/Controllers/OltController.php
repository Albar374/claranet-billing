<?php
namespace App\Http\Controllers;

use App\Jobs\FetchHsgqJob;
use App\Models\OltDevice;
use App\Models\OnuData;
use App\Models\Vlan;
use App\Models\Zone;
use App\Models\NetworkRouter;
use App\Services\OltService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class OltController extends Controller
{
    public function index(Request $request)
    {
        $q = OltDevice::with(['reseller:id,name']);

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(fn($w) => $w->where('name', 'like', "%{$search}%")
                                  ->orWhere('host', 'like', "%{$search}%")
                                  ->orWhere('brand', 'like', "%{$search}%")
                                  ->orWhere('model', 'like', "%{$search}%"));
        }
        if ($request->filled('device_type')) {
            $q->where('device_type', $request->input('device_type'));
        }
        if ($request->filled('status')) {
            $q->where('is_active', $request->input('status') === 'active');
        }
        if ($request->filled('owner')) {
            if ($request->input('owner') === 'isp') {
                $q->whereNull('reseller_id');
            } else {
                $q->whereNotNull('reseller_id');
            }
        }

        $perPage = in_array((int) $request->input('per_page'), [10, 20, 30, 50])
                    ? (int) $request->input('per_page') : 10;

        $devices = $q->orderBy('name')->paginate($perPage)->withQueryString();

        return view('olt.index', compact('devices', 'perPage'));
    }

    public function create()
    {
        return view('olt.create', [
            'zones'   => Zone::active()->safeMode()->get(),
            'routers' => NetworkRouter::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'            => 'required',
            'device_type'     => 'required|in:olt,lainnya',
            'brand'           => 'required|in:ZTE,HSGQ',
            'model'           => 'required',
            'host'            => 'nullable',
            'connection_type' => 'nullable|in:telnet,snmp,netconf',
            'port'            => 'nullable|integer',
            'snmp_port'       => 'nullable|integer',
            'netconf_port'    => 'nullable|integer',
            'username'        => 'nullable',
            'password'        => 'nullable',
            'enable_password' => 'nullable',
            'snmp_community'  => 'nullable',
            'snmp_version'    => 'nullable|in:v1,v2c,v3',
            'zone_id'         => 'nullable|exists:zones,id',
            'router_id'       => 'nullable|exists:network_routers,id',
            'latitude'        => 'nullable|numeric',
            'longitude'       => 'nullable|numeric',
            'description'     => 'nullable',
        ]);

        // Enforce cascade rules: GPON harus ZTE, EPON/lainnya harus HSGQ + Telnet only
        $data = $this->normalizeOltBrandAndConn($data);

        $data['is_active'] = $request->boolean('is_active', true);
        OltDevice::create($data);

        return redirect()->route('olt.index')->with('success', 'OLT berhasil ditambahkan.');
    }

    /**
     * Sesuaikan brand & connection_type sesuai aturan:
     * - device_type=olt (GPON) → brand=ZTE, connection bebas.
     * - device_type=lainnya (EPON) → brand=HSGQ, connection_type=telnet (SNMP tidak didukung).
     *
     * Catatan: kolom snmp_port/snmp_community/snmp_version NOT NULL di skema —
     * jadi kita tidak nullify, cukup paksa connection_type=telnet sehingga
     * field-field SNMP tidak dipakai meski tersimpan nilai default-nya.
     */
    private function normalizeOltBrandAndConn(array $data): array
    {
        if (($data['device_type'] ?? null) === 'olt') {
            $data['brand'] = 'ZTE';
        } else {
            $data['brand']           = 'HSGQ';
            $data['connection_type'] = 'telnet';
            unset($data['snmp_port'], $data['snmp_community'], $data['snmp_version']);
        }
        return $data;
    }

    private function oltCacheKey(OltDevice $olt): string
    {
        return 'olt_monitor_' . $olt->id;
    }

    private function oltCardCacheKey(OltDevice $olt): string
    {
        return 'olt_cards_' . $olt->id;
    }

    private function oltPortCacheKey(OltDevice $olt, string $port): string
    {
        return 'olt_port_' . $olt->id . '_' . md5($port);
    }

    private function buildSlotStats(array $onts): array
    {
        $slotStats = [];
        foreach ($onts as $ont) {
            $slot = (int) explode('/', $ont['port'] ?? '0')[0];
            $slotStats[$slot]['online']  = ($slotStats[$slot]['online']  ?? 0) + ($ont['status'] === 'online'  ? 1 : 0);
            $slotStats[$slot]['offline'] = ($slotStats[$slot]['offline'] ?? 0) + ($ont['status'] === 'offline' ? 1 : 0);
        }
        return $slotStats;
    }

    public function show(OltDevice $olt)
    {
        // HSGQ (EPON) — pakai monitor terpisah berbasis `show interface all` via Telnet.
        if (strcasecmp($olt->brand ?? '', 'HSGQ') === 0 || $olt->device_type !== 'olt') {
            return $this->showHsgq($olt);
        }

        $cardCacheKey = $this->oltCardCacheKey($olt);
        $portListKey  = 'olt_portlist_' . $olt->id;
        $cardCached   = Cache::get($cardCacheKey);
        $portCached   = Cache::get($portListKey);

        if ($cardCached && $portCached) {
            $cards        = $cardCached['cards'];
            $gponPorts    = $portCached['ports'];
            $connected    = true;
            $connectError = null;
            $fromCache    = true;
            $cachedAt     = $cardCached['at'];
        } else {
            $service      = new OltService();
            $connected    = $service->connect($olt);
            $cards        = $connected ? $service->getCards()    : [];
            $portNames    = $connected ? $service->getPortList() : [];
            $connectError = $service->getLastError();
            $service->disconnect();
            $fromCache    = false;
            $cachedAt     = null;

            // Build port array with slot info for grouping in view
            $gponPorts = [];
            foreach ($portNames as $port) {
                $parts = explode('/', $port);
                $gponPorts[] = [
                    'port'  => $port,
                    'shelf' => (int) ($parts[0] ?? 1),
                    'slot'  => (int) ($parts[1] ?? 0),
                ];
            }

            if ($connected) {
                Cache::put($cardCacheKey, ['cards' => $cards, 'at' => now()->toDateTimeString()], 600);
                Cache::put($portListKey,  [
                    'ports'        => $gponPorts,
                    'if_index_map' => $service->getIfIndexMap(), // cache ifIndex map to skip re-walk
                    'at'           => now()->toDateTimeString(),
                ], 600);
            }
        }

        $customersJs = $olt->customers()->with('package')
            ->orderBy('olt_port')->orderBy('olt_ont_id')->get()
            ->map(fn($c) => [
                'olt_sn'     => $c->olt_sn,
                'olt_ont_id' => $c->olt_ont_id,
                'name'       => $c->name,
                'id'         => $c->id,
                'package'    => optional($c->package)->name ?? '-',
            ])->values()->all();

        $vlans = Vlan::where('is_active', true)->orderBy('vlan_id')->get();

        // Daftar pelanggan untuk dropdown "Tautkan ke Pelanggan" (opsional) di modal Register ONU.
        // Pakai koneksi default (sesuai linkOnuTarget → Customer::find). value = "customer:<id>".
        $linkCustomers = \App\Models\Customer::orderBy('name')
            ->get(['id', 'name', 'customer_id', 'pppoe_username'])
            ->map(fn ($c) => [
                'value' => 'customer:' . $c->id,
                'label' => $c->name . ($c->customer_id ? ' · ' . $c->customer_id : ''),
                'sub'   => $c->pppoe_username ?: '',
            ])->values()->all();

        return view('olt.show', compact(
            'olt', 'customersJs', 'cards', 'gponPorts',
            'connected', 'connectError', 'fromCache', 'cachedAt', 'vlans', 'linkCustomers'
        ));
    }

    public function getPortOnts(Request $request, OltDevice $olt)
    {
        $port = trim($request->input('port', ''));
        if (!$port) {
            return response()->json(['success' => false, 'message' => 'Port tidak valid']);
        }

        $portCacheKey = $this->oltPortCacheKey($olt, $port);
        $portListKey  = 'olt_portlist_' . $olt->id;

        // ── Serve from per-port cache (unless forced refresh) ─────────────────
        if (!$request->boolean('refresh')) {
            $cached = Cache::get($portCacheKey);
            if ($cached) {
                return response()->json([
                    'success'   => true,
                    'onts'      => $cached['onts'],
                    'port'      => $port,
                    'cached'    => true,
                    'cached_at' => $cached['at'],
                ]);
            }
        }

        // ── Connect to OLT ────────────────────────────────────────────────────
        $service = new OltService();

        // Inject cached ifIndex map so the service skips the ifDescr re-walk for SNMP
        $portListCache = Cache::get($portListKey);
        if (!empty($portListCache['if_index_map'])) {
            $service->setIfIndexMap($portListCache['if_index_map']);
        }

        $connected = $service->connect($olt);
        if (!$connected) {
            return response()->json(['success' => false, 'message' => $service->getLastError() ?: 'Gagal konek ke OLT']);
        }

        // ── Fetch ONTs for this port ──────────────────────────────────────────
        // All connection types now use a true per-port fetch:
        //   Telnet  → per-port CLI command (always fast)
        //   SNMP    → targeted sub-tree walk via ifIndex (now fast)
        //   Netconf → full walk + filter (no better option currently)
        $portOnts = $service->getOntsByPort($port);

        // If SNMP and ifIndexMap was freshly built, update the port list cache
        // so subsequent requests don't re-walk ifDescr
        if ($olt->connection_type === 'snmp') {
            $freshMap = $service->getIfIndexMap();
            if (!empty($freshMap) && empty($portListCache['if_index_map'])) {
                $updated = array_merge($portListCache ?? [], ['if_index_map' => $freshMap]);
                Cache::put($portListKey, $updated, 600);
            }
        }

        $service->disconnect();
        $now = now()->toDateTimeString();

        Cache::put($portCacheKey, ['onts' => $portOnts, 'at' => $now], 300);

        return response()->json([
            'success'   => true,
            'onts'      => $portOnts,
            'port'      => $port,
            'cached'    => false,
            'cached_at' => $now,
        ]);
    }

    /**
     * Monitor OLT HSGQ (EPON) — kirim Telnet:
     *   en → configure → show interface all
     * Cache 60 detik. Tombol refresh via ?refresh=1.
     */
    public function showHsgq(OltDevice $olt, ?Request $request = null)
    {
        $cacheKey = 'olt_hsgq_iface_' . $olt->id;
        $cached   = Cache::get($cacheKey);

        return view('olt.hsgq-show', [
            'device'   => $olt,
            'hasCache' => (bool) $cached,
            'cachedAt' => $cached['at'] ?? null,
            'rowCount' => count($cached['data']['rows'] ?? []),
        ]);
    }

    public function hsgqData(OltDevice $olt)
    {
        $cached = Cache::get('olt_hsgq_iface_' . $olt->id);
        if (!$cached) {
            return response()->json(['ready' => false]);
        }

        $result = $cached['data'];
        return response()->json([
            'ready'    => true,
            'ok'       => $result['ok'] ?? false,
            'error'    => $result['error'] ?? null,
            'headers'  => $result['headers'] ?? [],
            'rows'     => $result['rows'] ?? [],
            'raw'      => $result['raw'] ?? '',
            'cachedAt' => $cached['at'],
        ]);
    }

    public function hsgqSync(OltDevice $olt)
    {
        @set_time_limit(0); // Telnet bisa > 30 detik, bebaskan PHP limit

        if (config('queue.default') !== 'sync') {
            FetchHsgqJob::dispatch($olt->id);
            return response()->json(['queued' => true, 'message' => 'Sinkronisasi dijadwalkan di background.']);
        }

        $telnetDev                  = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc    = new OltService();
        $result = $svc->getHsgqInterfaces($telnetDev);

        $now = now()->toDateTimeString();
        if ($result['ok']) {
            Cache::put('olt_hsgq_iface_' . $olt->id, ['data' => $result, 'at' => $now], 300);
        }

        // Kirim data lengkap agar JS tidak perlu fetch kedua
        return response()->json([
            'queued'   => false,
            'ok'       => $result['ok'],
            'error'    => $result['error'] ?? null,
            'headers'  => $result['headers'] ?? [],
            'rows'     => $result['rows']    ?? [],
            'raw'      => $result['raw']     ?? '',
            'cachedAt' => $result['ok'] ? $now : null,
        ]);
    }

    public function edit(OltDevice $olt)
    {
        return view('olt.edit', [
            'device'  => $olt,
            'zones'   => Zone::active()->safeMode()->get(),
            'routers' => NetworkRouter::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, OltDevice $olt)
    {
        $data = $request->validate([
            'name'            => 'required',
            'device_type'     => 'required|in:olt,lainnya',
            'brand'           => 'required|in:ZTE,HSGQ',
            'model'           => 'required',
            'host'            => 'nullable',
            'connection_type' => 'nullable|in:telnet,snmp,netconf',
            'port'            => 'nullable|integer',
            'snmp_port'       => 'nullable|integer',
            'netconf_port'    => 'nullable|integer',
            'username'        => 'nullable',
            'password'        => 'nullable',
            'enable_password' => 'nullable',
            'snmp_community'  => 'nullable',
            'snmp_version'    => 'nullable|in:v1,v2c,v3',
            'zone_id'         => 'nullable|exists:zones,id',
            'router_id'       => 'nullable|exists:network_routers,id',
            'latitude'        => 'nullable|numeric',
            'longitude'       => 'nullable|numeric',
            'description'     => 'nullable',
        ]);

        // Enforce cascade rules
        $data = $this->normalizeOltBrandAndConn($data);

        if (empty($data['password'])) unset($data['password']);
        $data['is_active'] = $request->boolean('is_active');
        $olt->update($data);

        return redirect()->route('olt.index')->with('success', 'OLT berhasil diperbarui.');
    }

    public function destroy(OltDevice $olt)
    {
        $olt->delete();
        return redirect()->route('olt.index')->with('success', 'OLT dihapus.');
    }

    public function testConnection(Request $request, OltDevice $olt)
    {
        $service   = new OltService();
        $connected = $service->connect($olt);
        $service->disconnect();
        return response()->json([
            'success' => $connected,
            'message' => $connected ? 'Koneksi berhasil!' : 'Koneksi gagal!',
        ]);
    }

    public function getOnts(OltDevice $olt)
    {
        $service = new OltService();
        $onts    = $service->connect($olt) ? $service->getOntList() : [];
        $service->disconnect();
        return response()->json(['onts' => $onts]);
    }

    public function getOntsCached(OltDevice $olt)
    {
        $cacheKey = $this->oltCacheKey($olt);
        $cached   = Cache::get($cacheKey);

        if ($cached) {
            return response()->json([
                'onts'      => $cached['onts'],
                'cached'    => true,
                'cached_at' => $cached['at'],
            ]);
        }

        // Tidak ada cache — ambil live, simpan cache
        $service = new OltService();
        $onts    = $service->connect($olt) ? $service->getOntList() : [];
        $service->disconnect();

        if (count($onts) > 0) {
            Cache::put($cacheKey, [
                'onts'       => $onts,
                'cards'      => [],
                'slot_stats' => $this->buildSlotStats($onts),
                'at'         => now()->toDateTimeString(),
            ], 300);
        }

        return response()->json([
            'onts'      => $onts,
            'cached'    => false,
            'cached_at' => null,
        ]);
    }

    /**
     * AJAX: cari ONT ID kosong pada SATU port (dipakai form Aktivasi Layanan tiket pemasangan).
     * Lebih cepat dari onts-cached karena tidak pernah ambil daftar ONU seluruh OLT:
     *   1. Cache monitor OLT / cache per-port (instan) bila masih ada.
     *   2. Kalau tidak ada cache → query live HANYA port ini
     *      (Telnet: 1 perintah `show gpon onu state gpon-olt_{port}`).
     * Hasil selalu di-union dengan onu_data (DB, pin mysql) → konservatif: ID yang
     * tercatat terpakai di DB tidak akan disarankan walau cache belum mencakupnya.
     * READ-ONLY, tidak mengubah apa pun di OLT.
     */
    public function freeOntId(Request $request, OltDevice $olt)
    {
        $port = trim((string) $request->input('port', ''));
        if ($port === '' || strlen($port) > 30) {
            return response()->json(['success' => false, 'message' => 'Port tidak valid']);
        }

        $used     = [];
        $source   = null;
        $addUsed  = function (iterable $onts) use (&$used, $port) {
            foreach ($onts as $o) {
                if ((string) ($o['port'] ?? '') !== $port) continue;
                $id = (int) ($o['id'] ?? $o['ont_id'] ?? 0);
                if ($id > 0) $used[$id] = true;
            }
        };

        // 1) Cache (tanpa konek OLT)
        $full = Cache::get($this->oltCacheKey($olt));
        if (!empty($full['onts'])) {
            $addUsed($full['onts']);
            $source = 'cache';
        } elseif (($portCache = Cache::get($this->oltPortCacheKey($olt, $port))) && isset($portCache['onts'])) {
            $addUsed($portCache['onts']);
            $source = 'cache';
        }

        // 2) Live hanya port ini
        if ($source === null) {
            $isHsgq = strcasecmp((string) ($olt->brand ?? ''), 'HSGQ') === 0;
            $service = new OltService();
            $triedTelnet = false;
            try {
                if (!$isHsgq && !empty($olt->host) && !empty($olt->username)) {
                    $triedTelnet = true;
                    // Clone agar connection_type = 'telnet' tidak tersimpan ke database
                    $dev = $olt->replicate(['id']);
                    $dev->id = $olt->id;
                    $dev->connection_type = 'telnet';
                    if ($service->connect($dev)) {
                        foreach ($service->getUsedOnuIds($port) as $id) $used[(int) $id] = true;
                        $source = 'live';
                    }
                }
                // Jangan telnet ulang bila telnet barusan gagal (hindari menunggu timeout 2×).
                $canFallback = !$triedTelnet || ($olt->connection_type ?? '') !== 'telnet';
                if ($source === null && $canFallback) {
                    $service->disconnect();
                }
                if ($source === null && $canFallback && $service->connect($olt)) {
                    // Fallback (SNMP/Netconf/HSGQ): per-port bila didukung, selain itu daftar penuh lalu saring.
                    $onts = $service->getOntsByPort($port);
                    if (empty($onts)) $onts = $service->getOntList();
                    $addUsed($onts);
                    $source = 'live';
                }
            } catch (\Throwable $e) {
                // diamkan — lanjut pakai data DB bila ada
            } finally {
                $service->disconnect();
            }
        }

        // 3) Union dengan data DB monitoring ONU
        $dbIds = OnuData::where('olt_device_id', $olt->id)->where('port', $port)->pluck('onu_id');
        foreach ($dbIds as $id) {
            if ((int) $id > 0) $used[(int) $id] = true;
        }
        if ($source === null) {
            if ($dbIds->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'Gagal mengambil data ONU dari OLT.']);
            }
            $source = 'db';
        }

        $free = null;
        for ($i = 1; $i <= 128; $i++) {
            if (!isset($used[$i])) { $free = $i; break; }
        }

        $usedIds = array_keys($used);
        sort($usedIds);

        return response()->json([
            'success' => true,
            'port'    => $port,
            'free'    => $free,
            'used'    => $usedIds,
            'source'  => $source,
        ]);
    }

    public function ontDetail(Request $request, OltDevice $olt)
    {
        $port   = $request->input('port');
        $ontId  = $request->input('ont_id');
        $detailKey = 'olt_ont_detail_' . $olt->id . '_' . md5("$port|$ontId");

        if (!$request->boolean('refresh')) {
            $cached = Cache::get($detailKey);
            if ($cached) {
                return response()->json(['success' => true, 'detail' => $cached['detail'], 'cached' => true, 'cached_at' => $cached['at']]);
            }
        }

        $service   = new OltService();
        $connected = $service->connect($olt);
        if (!$connected) {
            return response()->json(['success' => false, 'message' => $service->getLastError() ?: 'Gagal konek ke OLT']);
        }
        $detail = $service->getOntDetail($port, $ontId);
        $service->disconnect();

        Cache::put($detailKey, ['detail' => $detail, 'at' => now()->toDateTimeString()], 180); // 3 menit

        return response()->json(['success' => true, 'detail' => $detail, 'cached' => false, 'cached_at' => null]);
    }

    public function refreshOnts(OltDevice $olt)
    {
        $service      = new OltService();
        $connected    = $service->connect($olt);
        $onts         = $connected ? $service->getOntList() : [];
        $cards        = $connected ? $service->getCards()   : [];
        $connectError = $service->getLastError();
        $service->disconnect();

        $slotStats = $this->buildSlotStats($onts);

        if ($connected && count($onts) > 0) {
            Cache::put($this->oltCacheKey($olt), [
                'onts'       => $onts,
                'cards'      => $cards,
                'slot_stats' => $slotStats,
                'at'         => now()->toDateTimeString(),
            ], 300);
            // Invalidate card & port list cache so next page load refetches
            Cache::forget($this->oltCardCacheKey($olt));
            Cache::forget('olt_portlist_' . $olt->id);
        }

        return response()->json([
            'success'       => $connected,
            'onts'          => $onts,
            'cards'         => $cards,
            'slot_stats'    => $slotStats,
            'connect_error' => $connectError,
            'cached'        => false,
            'cached_at'     => null,
        ]);
    }

    public function getUnconfigOnts(Request $request, OltDevice $olt)
    {
        $cacheKey = 'olt_unconfig_' . $olt->id;
        $forceRefresh = $request->boolean('refresh');

        // Sajikan dari cache jika ada dan tidak diminta refresh
        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if ($cached) {
                if ($request->boolean('debug')) {
                    return response()->json(['raw' => $cached['raw']]);
                }
                return response()->json([
                    'success'   => true,
                    'onts'      => $cached['onts'],
                    'raw'       => $cached['raw'],
                    'cached'    => true,
                    'cached_at' => $cached['at'],
                ]);
            }
        }

        // Validasi sebelum konek Telnet
        if (empty($olt->host)) {
            return response()->json(['success' => false, 'onts' => [], 'message' => 'IP Address OLT belum dikonfigurasi.']);
        }
        if (empty($olt->username)) {
            return response()->json(['success' => false, 'onts' => [], 'message' => 'Username Telnet OLT belum dikonfigurasi.']);
        }

        // Clone agar connection_type = 'telnet' tidak tersimpan ke database
        $telnetDevice = $olt->replicate(['id']);
        $telnetDevice->id = $olt->id;
        $telnetDevice->connection_type = 'telnet';

        $service   = new OltService();
        $connected = $service->connect($telnetDevice);
        if (!$connected) {
            return response()->json(['success' => false, 'onts' => [], 'message' => $service->getLastError() ?: 'Gagal konek ke OLT via Telnet']);
        }

        $result = $service->getUnconfigOntList();
        $service->disconnect();

        // Simpan ke cache 5 menit
        Cache::put($cacheKey, [
            'onts' => $result['onts'],
            'raw'  => $result['raw'],
            'at'   => now()->toDateTimeString(),
        ], 300);

        if ($request->boolean('debug')) {
            return response()->json(['raw' => $result['raw']]);
        }

        return response()->json([
            'success'   => true,
            'onts'      => $result['onts'],
            'raw'       => $result['raw'],
            'cached'    => false,
            'cached_at' => null,
        ]);
    }

    public function registerOnt(Request $request, OltDevice $olt)
    {
        // Nama/Deskripsi ONU tidak boleh berspasi: normalkan spasi (beruntun) → "-".
        if (is_string($request->input('name'))) {
            $request->merge(['name' => preg_replace('/\s+/', '-', trim($request->input('name')))]);
        }

        $data = $request->validate([
            'port'            => 'required|string',
            'id'              => 'required',
            'sn'              => 'required|string',
            'type'            => 'required|string',
            'name'            => ['required', 'string', 'max:64', 'not_regex:/\s/'],
            'gemport'         => 'required|integer|min:0',
            'tcont'           => 'required|integer|min:0',
            'service_port'    => 'required|integer|min:0',
            'vport'           => 'required|integer|min:0',
            'service'         => 'required|integer|min:0',
            'vlan'            => 'required|integer|min:1|max:4094',
            'user_vlan'       => 'required|integer|min:1|max:4094',
            'profile'         => 'required|string|max:64',
            'pppoe_username'  => 'nullable|string|max:100',
            'pppoe_password'  => 'nullable|string|max:100',
            // Tautan pelanggan OPSIONAL: "customer:ID" / "prospect:ID" atau kosong.
            // Pakai array (bukan string pipe) karena regex mengandung `|`.
            'link'            => ['nullable', 'string', 'regex:/^(customer|prospect):\d+$/'],
        ]);

        // Bila diisi, pastikan target ada SEBELUM register ke OLT. Customer & ProspectCustomer
        // memakai koneksi DB aktif (mysql / mysql_b) — jangan prefix `mysql.`.
        if (!empty($data['link'])) {
            [$linkType, $linkId] = explode(':', $data['link'], 2);
            $exists = $linkType === 'customer'
                ? \App\Models\Customer::whereKey((int) $linkId)->exists()
                : \App\Models\ProspectCustomer::whereKey((int) $linkId)->exists();
            if (!$exists) {
                return response()->json([
                    'success' => false,
                    'message' => $linkType === 'customer' ? 'Pelanggan yang dipilih tidak ditemukan.' : 'Calon pelanggan (tiket pemasangan) yang dipilih tidak ditemukan.',
                ], 422);
            }
        }

        if (empty($olt->host) || empty($olt->username)) {
            return response()->json(['success' => false, 'message' => 'Konfigurasi Telnet OLT belum lengkap.']);
        }

        $telnetDevice = $olt->replicate(['id']);
        $telnetDevice->id = $olt->id;
        $telnetDevice->connection_type = 'telnet';

        $service   = new OltService();
        $connected = $service->connect($telnetDevice);
        if (!$connected) {
            return response()->json(['success' => false, 'message' => $service->getLastError() ?: 'Gagal konek ke OLT via Telnet']);
        }

        $result = $service->registerOnt(
            $data['port'],
            $data['id'],
            $data['sn'],
            $data['type'],
            $data['name']           ?? '',
            $data['gemport']        ?? null,
            $data['service_port']   ?? null,
            $data['vport']          ?? null,
            $data['vlan']           ?? null,
            $data['user_vlan']      ?? null,
            $data['tcont']          ?? null,
            $data['profile']        ?? '',
            $data['service']        ?? null,
            $data['pppoe_username'] ?? '',
            $data['pppoe_password'] ?? '',
        );
        $service->disconnect();

        // Registrasi sukses → langsung catat/perbarui ke DB monitoring ONU
        // supaya ONU baru langsung muncul di halaman Monitor ONU tanpa menunggu
        // siklus sync berikutnya. OnuData di-pin ke mysql (shared lintas perusahaan).
        if (!empty($result['success'])) {
            OnuData::updateOrCreate(
                [
                    'olt_device_id' => $olt->id,
                    'port'          => $data['port'],
                    'onu_id'        => (string) $data['id'],
                ],
                [
                    'serial_number'  => strtoupper($data['sn']),
                    'onu_name'       => $data['name'],
                    'onu_type'       => $data['type'],
                    'status'         => 'online',
                    'last_synced_at' => now(),
                ]
            );

            // Tautkan ke pelanggan / calon pelanggan (opsional). Format: "customer:ID" / "prospect:ID".
            if (!empty($data['link'])) {
                $linkMsg = $this->linkOnuTarget($data['link'], $olt->id, (string) $data['port'], (string) $data['id'], strtoupper($data['sn']));
                if ($linkMsg) {
                    $result['message'] = trim(($result['message'] ?? '') . ' ' . $linkMsg);
                }
            }
        }

        // Hapus cache unconfig agar card ter-refresh
        Cache::forget('olt_unconfig_' . $olt->id);

        return response()->json($result);
    }

    /**
     * Tautkan ONU yang baru diregister ke Pelanggan / Calon Pelanggan (tiket pemasangan).
     * Mengisi kolom OLT (device/port/ont_id/sn) di record target. 1 ONU = 1 target:
     * lepas dulu target lain yang menempel pada slot OLT yang sama.
     * @return string pesan hasil (kosong bila gagal parse/target tak ditemukan).
     */
    private function linkOnuTarget(string $link, int $oltId, string $port, string $ontId, string $sn): string
    {
        [$type, $id] = array_pad(explode(':', $link, 2), 2, null);
        if (!$id || !ctype_digit((string) $id)) return '';

        if ($type === 'customer') {
            $customer = \App\Models\Customer::find($id);
            if (!$customer) return '';
            // Lepas pelanggan lain di slot OLT yang sama (1 ONU = 1 pelanggan).
            \App\Models\Customer::where('olt_device_id', $oltId)
                ->where('olt_port', $port)->where('olt_ont_id', $ontId)
                ->where('id', '!=', $customer->id)
                ->update(['olt_device_id' => null, 'olt_port' => null, 'olt_ont_id' => null]);
            $customer->update([
                'olt_device_id' => $oltId,
                'olt_port'      => $port,
                'olt_ont_id'    => $ontId,
                'olt_sn'        => $sn,
            ]);
            return "Ditautkan ke pelanggan {$customer->name}.";
        }

        if ($type === 'prospect') {
            $prospect = \App\Models\ProspectCustomer::find($id);
            if (!$prospect) return '';
            $prospect->update([
                'olt_device_id' => $oltId,
                'olt_port'      => $port,
                'olt_ont_id'    => $ontId,
                'modem_sn'      => $sn,
            ]);
            return "Ditautkan ke calon pelanggan {$prospect->name} (tiket pemasangan).";
        }

        return '';
    }

    public function unregisterOnt(Request $request, OltDevice $olt)
    {
        $data = $request->validate([
            'port' => 'required|string',
            'id'   => 'required',
        ]);

        if (empty($olt->host) || empty($olt->username)) {
            return response()->json(['success' => false, 'message' => 'Konfigurasi Telnet OLT belum lengkap.']);
        }

        $telnetDevice = $olt->replicate(['id']);
        $telnetDevice->id = $olt->id;
        $telnetDevice->connection_type = 'telnet';

        $service   = new OltService();
        $connected = $service->connect($telnetDevice);
        if (!$connected) {
            return response()->json(['success' => false, 'message' => $service->getLastError() ?: 'Gagal konek ke OLT via Telnet']);
        }

        $result = $service->unregisterOnt($data['port'], $data['id']);
        $service->disconnect();

        // Hapus cache agar list ter-refresh
        Cache::forget($this->oltCacheKey($olt));

        return response()->json($result);
    }

    /** Debug: dump what getPortList() returns for this OLT (helpful for diagnosing SNMP port detection) */
    public function debugPorts(OltDevice $olt)
    {
        $service   = new OltService();
        $connected = $service->connect($olt);
        if (!$connected) {
            return response()->json(['success' => false, 'message' => $service->getLastError()]);
        }
        $ports = $service->getPortList();
        $cards = $service->getCards();
        $service->disconnect();

        return response()->json([
            'success'          => true,
            'connection_type'  => $olt->connection_type,
            'ports_detected'   => $ports,
            'ports_count'      => count($ports),
            'cards'            => $cards,
        ]);
    }

    /**
     * Debug endpoint: run a raw Telnet command and return the output.
     * Useful for diagnosing output format from a specific OLT.
     */
    public function rawCommand(Request $request, OltDevice $olt)
    {
        @set_time_limit(120);
        $cmd = $request->input('cmd', '');

        try {
            $service   = new OltService();
            $connected = $service->connect($olt);
            if (!$connected) {
                return response()->json(['success' => false, 'error' => $service->getLastError()]);
            }

            if ($olt->connection_type === 'snmp') {
                $oid    = $cmd ?: '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1.2';
                $output = $service->debugSnmpWalk($oid);
            } else {
                $output = $service->sendCommand($cmd ?: 'show gpon onu state', 60);
            }

            $service->disconnect();
            return response()->json(['success' => true, 'cmd' => $cmd, 'output' => $output]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
