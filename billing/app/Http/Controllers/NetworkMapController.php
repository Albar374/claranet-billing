<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\FiberLink;
use App\Models\JointBox;
use App\Models\KmlPin;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Pop;
use App\Models\NetworkRouter;
use App\Models\OltDevice;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Http\Controllers\Concerns\ParsesKmlPlacemarks;

class NetworkMapController extends Controller
{
    use CompressesImageUpload, ParsesKmlPlacemarks;

    public function index()
    {
        // Hanya data untuk dropdown form di halaman. Marker/garis dimuat lewat
        // getData() (AJAX) — dulu ODP + hitung pelanggan & zona ikut dimuat di
        // sini padahal tak dipakai view, sehingga halaman tertahan dua kali.
        $odcs    = Odc::get(['id', 'name']);
        $pops    = Pop::get(['id', 'name']);
        $routers = NetworkRouter::get(['id', 'name', 'pop_id']);
        $olts    = OltDevice::select('id','name','latitude','longitude','router_id','is_active')->get();
        $kmlLayers = KmlPin::selectRaw('layer, COUNT(*) as cnt, MAX(updated_at) as last_at')
            ->groupBy('layer')->orderBy('layer')->get();
        return view('network_map.index', compact('odcs', 'pops', 'routers', 'olts', 'kmlLayers'));
    }

    public function kmlPins()
    {
        return response()->json(
            KmlPin::orderBy('layer')->get(['id','layer','name','description','latitude','longitude','path','color'])
        );
    }

    public function kmlImport(Request $request)
    {
        $request->validate([
            'kml_file'   => 'required|file|max:20480|mimes:kml,kmz,xml,zip',
            'layer_name' => 'nullable|string|max:100',
        ]);

        $file       = $request->file('kml_file');
        $orig       = $file->getClientOriginalName();
        $ext        = strtolower($file->getClientOriginalExtension());
        $layerName  = $request->input('layer_name') ?: pathinfo($orig, PATHINFO_FILENAME);

        // Ekstrak isi KML (KMZ = zip berisi doc.kml)
        try {
            $kmlContent = $this->extractKmlContent($file->getRealPath(), $ext);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca file: ' . $e->getMessage());
        }

        $placemarks = $this->parseKmlPlacemarks($kmlContent);
        $kmlLines   = $this->parseKmlLines($kmlContent);
        if (empty($placemarks) && empty($kmlLines)) {
            return back()->with('error', 'Tidak ada pin atau garis yang ditemukan dalam file.');
        }

        // Bulk insert: pin (path null) + garis (path terisi, lat/lng = titik pertama).
        $userId = auth()->id();
        $rows = [];
        foreach ($placemarks as $pm) {
            $rows[] = [
                'layer'       => $layerName,
                'name'        => $pm['name'] ?: '(tanpa nama)',
                'description' => $pm['desc'],
                'latitude'    => $pm['lat'],
                'longitude'   => $pm['lng'],
                'path'        => null,
                'color'       => null,
                'source_file' => $orig,
                'uploaded_by' => $userId,
                'created_at'  => now(),
                'updated_at'  => now(),
            ];
        }
        foreach ($kmlLines as $ln) {
            $rows[] = [
                'layer'       => $layerName,
                'name'        => $ln['name'] ?: '(garis)',
                'description' => $ln['desc'],
                'latitude'    => $ln['path'][0][0], // titik awal (anchor peta)
                'longitude'   => $ln['path'][0][1],
                'path'        => json_encode($ln['path']),
                'color'       => null,
                'source_file' => $orig,
                'uploaded_by' => $userId,
                'created_at'  => now(),
                'updated_at'  => now(),
            ];
        }
        KmlPin::insert($rows);

        $pinCount  = count($placemarks);
        $lineCount = count($kmlLines);
        $summary   = trim(($pinCount ? "{$pinCount} pin" : '') . ($pinCount && $lineCount ? ' + ' : '') . ($lineCount ? "{$lineCount} garis" : ''));
        return back()->with('success', "{$summary} diimpor sebagai layer \"{$layerName}\".");
    }

    public function kmlDeleteLayer(string $layer)
    {
        $count = KmlPin::where('layer', $layer)->count();
        KmlPin::where('layer', $layer)->delete();
        return back()->with('success', "Layer \"{$layer}\" dihapus ({$count} pin).");
    }

    public function getData(Request $request)
    {
        // POPs
        $pops = Pop::all()->map(fn($p) => [
            'id'       => $p->id,
            'name'     => $p->name,
            'address'  => $p->address,
            'lat'      => $p->latitude,
            'lng'      => $p->longitude,
            'is_active'=> $p->is_active,
        ]);

        // Routers
        $routers = NetworkRouter::with('pop')->get()->map(fn($r) => [
            'id'       => $r->id,
            'name'     => $r->name,
            'host'     => $r->host,
            'lat'      => $r->latitude,
            'lng'      => $r->longitude,
            'pop_id'   => $r->pop_id,
            'is_active'=> $r->is_active,
        ]);

        // OLTs
        $olts = OltDevice::with('router')->get()->map(fn($o) => [
            'id'        => $o->id,
            'name'      => $o->name,
            'lat'       => $o->latitude ?? null,
            'lng'       => $o->longitude ?? null,
            'router_id' => $o->router_id,
            'is_active' => $o->is_active,
        ]);

        // ODCs
        $odcs = Odc::with('zone')->get()->map(fn($o) => [
            'id'           => $o->id,
            'name'         => $o->name,
            'address'      => $o->address,
            'lat'          => $o->latitude,
            'lng'          => $o->longitude,
            'capacity'     => $o->capacity,
            'zone'         => $o->zone?->name,
            'olt_device_id'=> $o->olt_device_id,
            'is_active'    => $o->is_active,
            'photo_url'    => $o->photo_url,
        ]);

        // ODPs
        $odps = Odp::with(['odc', 'zone'])->withCount('customers')->get()->map(fn($o) => [
            'id'             => $o->id,
            'name'           => $o->name,
            'address'        => $o->address,
            'lat'            => $o->latitude,
            'lng'            => $o->longitude,
            'capacity'       => $o->capacity,
            'customers_count'=> $o->customers_count,
            'odc_id'         => $o->odc_id,
            'odc_name'       => $o->odc?->name,
            'zone'           => $o->zone?->name,
            'is_active'      => $o->is_active,
            'photo_url'      => $o->photo_url,
        ]);

        // Customers with location
        // Hanya kolom yang dipakai peta (tabel customers lebar: foto, catatan, dll.)
        // + URL dibangun dari satu template, bukan route() per pelanggan.
        $custUrl   = route('customers.show', ['customer' => '__ID__']);
        $customers = Customer::with(['odp:id,name', 'package:id,name'])
            ->select(['id', 'name', 'phone', 'whatsapp', 'installation_address', 'address', 'latitude', 'longitude',
                      'status', 'odp_id', 'package_id', 'pppoe_username', 'genieacs_device_id'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->map(fn($c) => [
                'id'             => $c->id,
                'name'           => $c->name,
                'phone'          => $c->phone,
                'whatsapp'       => $c->whatsapp ?? $c->phone,
                'address'        => $c->installation_address ?: $c->address,
                'lat'            => (float) $c->latitude,
                'lng'            => (float) $c->longitude,
                'status'         => $c->status,
                'odp_id'         => $c->odp_id,
                'odp_name'       => $c->odp?->name,
                'package'        => $c->package?->name,
                'pppoe_username'    => $c->pppoe_username ?? '',
                'url'              => str_replace('__ID__', $c->id, $custUrl),
                'genieacs_device_id' => $c->genieacs_device_id ?? null,
            ]);

        // JB/Closure — titik sambungan kabel fiber
        $joint_boxes = JointBox::all()->map(fn($j) => [
            'id'        => $j->id,
            'name'      => $j->name,
            'lat'       => $j->latitude,
            'lng'       => $j->longitude,
            'notes'     => $j->notes,
            'photo_url' => $j->photo_url,
        ]);

        // Kabel fiber manual (garis berwarna antar ODC/ODP/OLT/POP/JB)
        $fiber_links = FiberLink::all()->map(fn($f) => [
            'id'        => $f->id,
            'from_type' => $f->from_type,
            'from_id'   => $f->from_id,
            'to_type'   => $f->to_type,
            'to_id'     => $f->to_id,
            'color'     => $f->color,
            // Normalisasi core lama (array hex polos) → objek {color, name}
            'cores'     => $f->cores
                ? array_map(fn($c) => is_array($c) ? $c : ['color' => $c, 'name' => null], $f->cores)
                : null,
            'label'     => $f->label,
            'waypoints' => $f->waypoints,
        ]);

        return response()->json(compact('pops', 'routers', 'olts', 'odcs', 'odps', 'customers', 'joint_boxes', 'fiber_links'));
    }

    /**
     * Cek coverage: dari koordinat (lat/lng), cari ODP terdekat + sisa kapasitasnya.
     * Dipakai tombol "Cek Coverage" di Peta Jaringan (tempel link Google Maps →
     * koordinat di-resolve di sisi klien, lalu endpoint ini kembalikan ODP terdekat).
     */
    public function coverageCheck(Request $request)
    {
        $lat = $request->input('lat');
        $lng = $request->input('lng');
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return response()->json(['error' => 'Koordinat tidak valid.'], 422);
        }
        $lat = (float) $lat;
        $lng = (float) $lng;

        $odps = Odp::selectRaw('
                odps.id, odps.name, odps.address, odps.capacity, odps.latitude, odps.longitude,
                ROUND(6371 * acos(
                    LEAST(1, cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) +
                    sin(radians(?)) * sin(radians(latitude)))
                ), 3) as distance_km', [$lat, $lng, $lat])
            ->withCount('customers')
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('is_active', true)
            ->orderBy('distance_km')
            ->limit(5)
            ->get()
            ->map(function ($o) {
                $cap  = (int) ($o->capacity ?? 0);
                $used = (int) $o->customers_count;
                $free = max(0, $cap - $used);
                return [
                    'id'        => $o->id,
                    'name'      => $o->name,
                    'address'   => $o->address,
                    'lat'       => (float) $o->latitude,
                    'lng'       => (float) $o->longitude,
                    'capacity'  => $cap,
                    'used'      => $used,
                    'free'      => $free,
                    'distance_m'=> (int) round($o->distance_km * 1000),
                ];
            });

        // Ter-cover bila ODP terdekat dalam radius wajar & masih ada slot kosong.
        $coverRadiusM = (int) $request->input('radius', 300);
        $nearest = $odps->first();
        $covered = $nearest && $nearest['distance_m'] <= $coverRadiusM && $nearest['free'] > 0;

        return response()->json([
            'lat'         => $lat,
            'lng'         => $lng,
            'covered'     => $covered,
            'radius_m'    => $coverRadiusM,
            'odps'        => $odps->values(),
            'customers'   => $this->nearestCustomers($lat, $lng, 10),
        ]);
    }

    /**
     * Info teknis 1 pelanggan untuk popup ikon pelanggan di Peta Jaringan:
     * redaman ONU, port PON, IP PPPoE & NAS. Dimuat saat popup dibuka (lazy)
     * supaya getData() tetap ringan. Tidak konek ke MikroTik — IP/NAS dari
     * RADIUS (radacct); front-end melengkapi IP dari data "Cek Online" bila ada.
     */
    public function customerInfo(int $id)
    {
        $c = Customer::with(['oltDevice:id,name', 'mikrotikDevice:id,name,host'])->findOrFail($id);

        $onu = null;
        if ($c->olt_device_id && (string) $c->olt_port !== '' && (string) $c->olt_ont_id !== '') {
            $onu = \App\Models\OnuData::where('olt_device_id', $c->olt_device_id)
                ->where('port', (string) $c->olt_port)->where('onu_id', (string) $c->olt_ont_id)
                ->first(['rx_power', 'status', 'last_synced_at']);
        }
        $rx = $onu?->rx_power; $rxAt = $onu?->last_synced_at; $rxSrc = $rx !== null ? 'olt' : null;
        if ($rx === null && $c->rx_last !== null) { $rx = (float) $c->rx_last; $rxAt = $c->rx_last_at; $rxSrc = 'snapshot'; }

        $isStatic = $c->connection_type === 'static';
        $ip = $isStatic ? $c->ip_address : null;
        $nas = null; $online = null; $uptime = null;
        if (!$isStatic && $c->pppoe_username) {
            $radius = app(\App\Services\RadiusService::class);
            $st = $radius->userStatus($c->pppoe_username);
            if ($st['available']) {
                $online = $st['online'];
                $ip     = $st['address'] ?? null;
                $uptime = $st['uptime'] ?? null;
                $nas    = $st['nas'] ?? ($radius->nasMap([$c->pppoe_username])[$c->pppoe_username] ?? null);
            }
        }
        $nas = $nas ?: ($c->mikrotikDevice ? trim($c->mikrotikDevice->name . ' (' . $c->mikrotikDevice->host . ')') : null);

        return response()->json([
            'rx'         => $rx !== null ? round((float) $rx, 2) : null,
            'rx_at'      => $rxAt ? \Carbon\Carbon::parse($rxAt)->format('d M Y H:i') : null,
            'rx_src'     => $rxSrc,
            'onu_status' => $onu?->status,
            'olt'        => $c->oltDevice?->name,
            'pon_port'   => (string) $c->olt_port !== '' ? (string) $c->olt_port : null,
            'onu_id'     => (string) $c->olt_ont_id !== '' ? (string) $c->olt_ont_id : null,
            'conn_type'  => $c->connection_type ?: 'pppoe',
            'ip'         => $ip,
            'online'     => $online,
            'uptime'     => $uptime,
            'nas'        => $nas,
        ]);
    }

    /**
     * Pelanggan terdekat dari titik cek coverage — gabungan perusahaan A & B
     * (infrastruktur ODP dipakai bersama), lengkap dengan redaman ONU.
     * Redaman diambil dari onu_data (hasil sinkron OLT terakhir); bila ONU
     * belum ter-match, pakai snapshot customers.rx_last.
     */
    private function nearestCustomers(float $lat, float $lng, int $limit): array
    {
        $ctx  = app(\App\Services\CompanyContext::class);
        $rows = collect();
        foreach ($ctx->allConnections() as $conn) {
            try {
                $found = Customer::on($conn)
                    ->with(['package:id,name', 'odp:id,name'])
                    ->select(['id', 'customer_id', 'name', 'reseller_id', 'status', 'service_status', 'package_id', 'odp_id',
                              'latitude', 'longitude', 'olt_device_id', 'olt_port', 'olt_ont_id', 'rx_last', 'rx_last_at',
                              'installation_address', 'address'])
                    ->selectRaw('ROUND(6371000 * acos(
                            LEAST(1, cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) +
                            sin(radians(?)) * sin(radians(latitude)))
                        )) as distance_m', [$lat, $lng, $lat])
                    ->whereNotNull('latitude')->whereNotNull('longitude')
                    ->where('latitude', '!=', 0)->where('longitude', '!=', 0)
                    ->orderBy('distance_m')
                    ->limit($limit)
                    ->get();
            } catch (\Throwable $e) {
                report($e);
                continue;
            }
            foreach ($found as $c) $rows->push(['conn' => $conn, 'c' => $c]);
        }
        $rows = $rows->sortBy(fn ($r) => (int) $r['c']->distance_m)->take($limit)->values();

        // Redaman live dari onu_data (shared, DB A) — kunci olt|port|onu_id.
        $withOnu = $rows->pluck('c')->filter(fn ($c) => $c->olt_device_id && (string) $c->olt_port !== '' && (string) $c->olt_ont_id !== '');
        $onus = collect();
        if ($withOnu->isNotEmpty()) {
            $onus = \App\Models\OnuData::whereIn('olt_device_id', $withOnu->pluck('olt_device_id')->unique()->values())
                ->whereIn('port', $withOnu->pluck('olt_port')->map(fn ($v) => (string) $v)->unique()->values())
                ->whereIn('onu_id', $withOnu->pluck('olt_ont_id')->map(fn ($v) => (string) $v)->unique()->values())
                ->get(['olt_device_id', 'port', 'onu_id', 'rx_power', 'status', 'last_synced_at'])
                ->keyBy(fn ($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);
        }

        return $rows->map(function ($r) use ($onus) {
            $c   = $r['c'];
            $isB = $r['conn'] === \App\Services\CompanyContext::CONNECTION_B;
            $onu = $onus[$c->olt_device_id . '|' . $c->olt_port . '|' . $c->olt_ont_id] ?? null;

            $rx = $onu?->rx_power; $rxAt = $onu?->last_synced_at; $rxSrc = 'olt';
            if ($rx === null && $c->rx_last !== null) { $rx = (float) $c->rx_last; $rxAt = $c->rx_last_at; $rxSrc = 'snapshot'; }
            if ($rx === null) $rxSrc = null;

            $params = $isB ? ['customer' => $c->id, 'c' => 'b'] : $c->id;
            return [
                'id'          => $c->id,
                'customer_id' => $c->customer_id,
                'name'        => $c->name,
                'company'     => $isB ? 'B' : 'A',
                'reseller'    => (bool) $c->reseller_id,
                'status'      => $c->status,
                'service'     => $c->service_status,
                'address'     => $c->installation_address ?: $c->address,
                'package'     => $c->package?->name,
                'odp'         => $c->odp?->name,
                'lat'         => (float) $c->latitude,
                'lng'         => (float) $c->longitude,
                'distance_m'  => (int) $c->distance_m,
                'rx'          => $rx !== null ? round((float) $rx, 2) : null,
                'rx_at'       => $rxAt ? \Carbon\Carbon::parse($rxAt)->format('d M H:i') : null,
                'rx_src'      => $rxSrc,
                'onu_status'  => $onu?->status,
                'url'         => route($c->reseller_id ? 'customers_reseller.show' : 'customers.show', $params),
            ];
        })->all();
    }

    /**
     * Upload foto ODP/ODC/JB langsung dari popup Peta Jaringan.
     */
    public function uploadPhoto(Request $request)
    {
        $request->validate([
            'type'  => 'required|in:odc,odp,jb',
            'id'    => 'required|integer',
            'photo' => 'required|image|max:4096',
        ]);

        $model = match ($request->type) {
            'odc' => Odc::findOrFail($request->id),
            'odp' => Odp::findOrFail($request->id),
            'jb'  => JointBox::findOrFail($request->id),
        };

        if ($model->photo) Storage::disk('public')->delete($model->photo);
        $model->update(['photo' => $this->storeUpload($request->file('photo'), $request->type)]);

        return response()->json(['success' => true, 'photo_url' => $model->fresh()->photo_url]);
    }

    // ─── JB/Closure (titik sambungan kabel) ─────────────────────────────────

    public function jointBoxStore(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'latitude'  => 'required|numeric',
            'longitude' => 'required|numeric',
        ]);
        JointBox::create($data);
        return back()->with('success', "JB/Closure \"{$data['name']}\" ditambahkan.");
    }

    public function jointBoxDelete($id)
    {
        $jb = JointBox::findOrFail($id);
        // Hapus juga kabel fiber yang menempel di JB ini
        FiberLink::where(fn($q) => $q->where('from_type', 'jb')->where('from_id', $jb->id))
            ->orWhere(fn($q) => $q->where('to_type', 'jb')->where('to_id', $jb->id))
            ->delete();
        // Lepaskan ikatan core kabel lain yang menunjuk JB ini
        FiberLink::whereNotNull('cores')->get()->each(function ($l) use ($jb) {
            $cores = $l->cores; $dirty = false;
            foreach ($cores as &$c) {
                if (is_array($c) && ($c['target_type'] ?? null) === 'jb' && (int) ($c['target_id'] ?? 0) === $jb->id) {
                    $c['target_type'] = null; $c['target_id'] = null; $dirty = true;
                }
            }
            if ($dirty) $l->update(['cores' => $cores]);
        });
        $jb->delete();
        return response()->json(['success' => true]);
    }

    // ─── Kabel Fiber (garis manual berwarna) ────────────────────────────────

    public function fiberLinkStore(Request $request)
    {
        $data = $request->validate([
            'from_type' => 'nullable|in:odc,odp,olt,pop,jb',
            'from_id'   => 'nullable|integer|required_with:from_type',
            'to_type'   => 'nullable|in:odc,odp,olt,pop,jb',
            'to_id'     => 'nullable|integer|required_with:to_type',
            'color'         => 'required|string|max:20',
            'cores'         => 'nullable|array|min:1|max:48',
            'cores.*.color' => 'required|string|max:20',
            'cores.*.name'  => 'nullable|string|max:50',
            'cores.*.target_type' => 'nullable|in:odc,odp,olt,pop,jb',
            'cores.*.target_id'   => 'nullable|integer',
            'label'         => 'nullable|string|max:100',
            'waypoints'     => 'nullable|array|min:2',
            'waypoints.*'   => 'array|size:2',
            'waypoints.*.*' => 'numeric',
        ]);

        // Warna utama (legend/fallback) = core pertama
        if (!empty($data['cores'])) $data['color'] = $data['cores'][0]['color'];

        $hasFrom = !empty($data['from_type']);
        $hasTo   = !empty($data['to_type']);

        // Kabel bebas (tanpa ujung perangkat) wajib punya jalur titik-titik
        if ((!$hasFrom || !$hasTo) && count($data['waypoints'] ?? []) < 2) {
            return response()->json(['success' => false, 'message' => 'Jalur kabel butuh minimal 2 titik.'], 422);
        }

        if ($hasFrom && $hasTo
            && $data['from_type'] === $data['to_type'] && (int) $data['from_id'] === (int) $data['to_id']) {
            return response()->json(['success' => false, 'message' => 'Titik asal dan tujuan sama.'], 422);
        }

        // Pastikan ujung yang diisi benar-benar ada
        foreach ([['from_type', 'from_id'], ['to_type', 'to_id']] as [$typeKey, $idKey]) {
            if (empty($data[$typeKey])) continue;
            $model = FiberLink::ENDPOINT_MODELS[$data[$typeKey]];
            if (!$model::find($data[$idKey])) {
                return response()->json(['success' => false, 'message' => 'Titik ' . strtoupper($data[$typeKey]) . ' tidak ditemukan.'], 422);
            }
        }

        // Cegah kabel dobel pada pasangan titik yang sama (dua arah) — hanya utk kabel ber-ujung
        if ($hasFrom && $hasTo) {
            $exists = FiberLink::where(function ($q) use ($data) {
                    $q->where('from_type', $data['from_type'])->where('from_id', $data['from_id'])
                      ->where('to_type', $data['to_type'])->where('to_id', $data['to_id']);
                })->orWhere(function ($q) use ($data) {
                    $q->where('from_type', $data['to_type'])->where('from_id', $data['to_id'])
                      ->where('to_type', $data['from_type'])->where('to_id', $data['from_id']);
                })->exists();
            if ($exists) {
                return response()->json(['success' => false, 'message' => 'Kabel antara dua titik ini sudah ada.'], 422);
            }
        }

        $link = FiberLink::create($data);
        return response()->json(['success' => true, 'link' => $link]);
    }

    public function fiberLinkUpdate(Request $request, $id)
    {
        $link = FiberLink::findOrFail($id);
        $data = $request->validate([
            'color'         => 'sometimes|required|string|max:20',
            'cores'         => 'sometimes|nullable|array|min:1|max:48',
            'cores.*.color' => 'required|string|max:20',
            'cores.*.name'  => 'nullable|string|max:50',
            'cores.*.target_type' => 'nullable|in:odc,odp,olt,pop,jb',
            'cores.*.target_id'   => 'nullable|integer',
            'label'         => 'nullable|string|max:100',
            'waypoints'     => 'sometimes|nullable|array|min:2',
            'waypoints.*'   => 'array|size:2',
            'waypoints.*.*' => 'numeric',
        ]);
        if (!empty($data['cores'])) $data['color'] = $data['cores'][0]['color'];
        $link->update($data);
        return response()->json(['success' => true, 'link' => $link->fresh()]);
    }

    public function fiberLinkDelete($id)
    {
        FiberLink::findOrFail($id)->delete();
        return response()->json(['success' => true]);
    }

    /**
     * Tanam titik baru (ODP/ODC/JB) langsung di atas kabel: buat record-nya di
     * koordinat klik lalu ikat ke SATU core warna kabel itu (cores[i].target_*).
     * Titik tsb "hanya konek ke warna tertentu" — core terpakai tak bisa dipilih lagi.
     */
    public function fiberLinkAddPoint(Request $request, $id)
    {
        $link = FiberLink::findOrFail($id);
        $data = $request->validate([
            'type'       => 'required|in:odp,odc,jb',
            'name'       => 'required|string|max:100',
            'core_index' => 'required|integer|min:0',
            'lat'        => 'required|numeric',
            'lng'        => 'required|numeric',
        ]);

        // Normalisasi core lama (hex polos) → objek, lalu cek core yang dipilih
        $cores = array_map(
            fn($c) => is_array($c) ? $c : ['color' => $c, 'name' => null],
            $link->cores ?: [['color' => $link->color, 'name' => null]]
        );
        $idx = (int) $data['core_index'];
        if (!isset($cores[$idx])) {
            return response()->json(['success' => false, 'message' => 'Core tidak ditemukan.'], 422);
        }
        if (!empty($cores[$idx]['target_type'])) {
            return response()->json(['success' => false, 'message' => 'Core warna ini sudah terpakai titik lain.'], 422);
        }

        $point = match ($data['type']) {
            'odp' => Odp::create(['name' => $data['name'], 'latitude' => $data['lat'], 'longitude' => $data['lng'], 'capacity' => 8, 'is_active' => true]),
            'odc' => Odc::create(['name' => $data['name'], 'latitude' => $data['lat'], 'longitude' => $data['lng'], 'capacity' => 8, 'is_active' => true]),
            'jb'  => JointBox::create(['name' => $data['name'], 'latitude' => $data['lat'], 'longitude' => $data['lng']]),
        };

        $cores[$idx]['target_type'] = $data['type'];
        $cores[$idx]['target_id']   = $point->id;
        $link->update(['cores' => $cores]);

        // Bentuk row utk allData di frontend (selaras format getData)
        $row = match ($data['type']) {
            'odp' => ['id' => $point->id, 'name' => $point->name, 'address' => null, 'lat' => $point->latitude, 'lng' => $point->longitude,
                      'capacity' => 8, 'customers_count' => 0, 'odc_id' => null, 'odc_name' => null, 'zone' => null, 'is_active' => true, 'photo_url' => null],
            'odc' => ['id' => $point->id, 'name' => $point->name, 'address' => null, 'lat' => $point->latitude, 'lng' => $point->longitude,
                      'capacity' => 8, 'zone' => null, 'olt_device_id' => null, 'is_active' => true, 'photo_url' => null],
            'jb'  => ['id' => $point->id, 'name' => $point->name, 'lat' => $point->latitude, 'lng' => $point->longitude, 'notes' => null],
        };

        return response()->json(['success' => true, 'type' => $data['type'], 'point' => $row, 'link' => $link->fresh()]);
    }

    public function assign(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'odp_id'      => 'nullable|exists:odps,id',
        ]);

        $customer = Customer::findOrFail($request->customer_id);
        $customer->update(['odp_id' => $request->odp_id]);

        $odp = $request->odp_id ? Odp::withCount('customers')->find($request->odp_id) : null;

        return response()->json([
            'success'         => true,
            'customer_name'   => $customer->name,
            'odp_name'        => $odp?->name,
            'customers_count' => $odp?->customers_count,
        ]);
    }

    public function connectTopology(Request $request)
    {
        $request->validate([
            'type'      => 'required|in:olt_to_router,router_to_pop',
            'source_id' => 'required|integer',
            'target_id' => 'nullable|integer',
        ]);

        if ($request->type === 'olt_to_router') {
            $model = OltDevice::findOrFail($request->source_id);
            $model->update(['router_id' => $request->target_id]);
        } else {
            $model = NetworkRouter::findOrFail($request->source_id);
            $model->update(['pop_id' => $request->target_id]);
        }

        return response()->json(['success' => true]);
    }

    public function updatePosition(Request $request)
    {
        $request->validate([
            'type' => 'required|in:pop,router,olt,odc,odp,jb',
            'id'   => 'required|integer',
            'lat'  => 'required|numeric',
            'lng'  => 'required|numeric',
        ]);

        $model = match($request->type) {
            'pop'    => Pop::findOrFail($request->id),
            'router' => NetworkRouter::findOrFail($request->id),
            'olt'    => OltDevice::findOrFail($request->id),
            'odc'    => Odc::findOrFail($request->id),
            'odp'    => Odp::findOrFail($request->id),
            'jb'     => JointBox::findOrFail($request->id),
        };
        $model->update(['latitude' => $request->lat, 'longitude' => $request->lng]);

        return response()->json(['success' => true]);
    }
}
