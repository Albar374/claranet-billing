<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Package;
use App\Models\ProspectCustomer;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Http\Controllers\Concerns\CompressesImageUpload;

class ProspectCustomerController extends Controller
{
    use CompressesImageUpload;

    /* ═══════════════ Gerbang redaman area saat approve ═══════════════
       Satuan rx_power adalah dBm dan NEGATIF. Makin negatif = redaman makin
       TINGGI (sinyal makin lemah). "Redaman di atas 26 dB" berarti rx_power
       lebih kecil dari -26 dBm, itulah yang dihitung sebagai redaman tinggi. */

    /** Pelanggan dengan rx_power di bawah nilai ini dianggap redaman tinggi. */
    public const RX_HIGH_DBM = -26.0;

    /** Sebanyak ini pelanggan ber-redaman tinggi → approve ditahan. */
    public const RX_HIGH_BLOCK_COUNT = 4;

    /** Jumlah pelanggan terdekat yang dinilai. */
    public const RX_SAMPLE_SIZE = 10;

    /** Radius penilaian area (km) saat gerbang approve dijalankan. */
    public const RX_RADIUS_KM = 3.0;

    public function index(Request $request)
    {
        $q = ProspectCustomer::with(['zone', 'package', 'createdBy', 'sales', 'reseller'])
            ->where('status', 'pending');
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q, 'prospect_customers.branch_id'); // MULTI CABANG

        if ($request->search) {
            $q->where(function ($query) use ($request) {
                $query->where('name', 'like', "%{$request->search}%")
                      ->orWhere('whatsapp', 'like', "%{$request->search}%")
                      ->orWhere('email', 'like', "%{$request->search}%");
            });
        }
        // Konteks halaman: 'kemitraan' (dari menu Kemitraan) menampilkan prospek RESELLER;
        // selain itu (menu PELANGGAN/ISP) hanya prospek ISP (reseller_id NULL).
        $fromKemitraan = $request->input('from') === 'kemitraan';

        if ($rid = $request->input('reseller_id')) {
            // 'isp' = pelanggan ISP (reseller_id NULL), angka = reseller spesifik.
            if ($rid === 'isp') {
                $q->whereNull('reseller_id');
            } else {
                $q->where('reseller_id', $rid);
            }
        } elseif ($fromKemitraan) {
            $q->whereNotNull('reseller_id');
        } else {
            $q->whereNull('reseller_id');
        }

        $perPage     = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $prospects   = $q->latest()->paginate($perPage)->withQueryString();
        $technicians = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $resellers   = \App\Models\Reseller::orderBy('name')->get(['id', 'name']);

        return view('prospects.index', compact('prospects', 'technicians', 'resellers'));
    }

    /**
     * Daftar Pelanggan Pending — prospect dengan status 'on_hold'.
     * Layout & flow sama dengan prospects.index, hanya filter status berbeda.
     */
    public function pendingIndex(Request $request)
    {
        $q = ProspectCustomer::with(['zone', 'package', 'createdBy', 'sales'])
            ->where('status', 'on_hold');
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q, 'prospect_customers.branch_id'); // MULTI CABANG

        if ($request->search) {
            $q->where(function ($query) use ($request) {
                $query->where('name', 'like', "%{$request->search}%")
                      ->orWhere('whatsapp', 'like', "%{$request->search}%")
                      ->orWhere('email', 'like', "%{$request->search}%");
            });
        }

        $perPage    = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $prospects  = $q->latest()->paginate($perPage)->withQueryString();
        $technicians = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('prospects.pending-index', compact('prospects', 'technicians'));
    }

    /**
     * Set prospect → status 'on_hold' (Pelanggan Pending).
     * Bisa dari halaman Calon Pelanggan biasa.
     */
    public function setPending(Request $request, ProspectCustomer $prospect)
    {
        $request->validate(['notes' => 'nullable|string|max:500']);
        $old = $prospect->status;
        $prospect->update(['status' => 'on_hold']);

        // Append catatan pending kalau ada
        if ($request->filled('notes')) {
            $appended = ($prospect->notes ? $prospect->notes . "\n\n" : '')
                      . '[Di-PENDING ' . now()->isoFormat('D MMM YYYY HH:mm') . ' oleh ' . (auth()->user()?->name ?? 'admin') . ']: '
                      . $request->input('notes');
            $prospect->update(['notes' => $appended]);
        }

        return redirect()->route('prospects.pending')
            ->with('success', "{$prospect->name} dipindah ke Pelanggan Pending (sebelumnya: {$old}).");
    }

    /**
     * Kembalikan prospect dari Pending → Calon Pelanggan (status 'pending').
     */
    public function unsetPending(ProspectCustomer $prospect)
    {
        abort_unless($prospect->status === 'on_hold', 422, 'Prospect ini tidak sedang dalam status Pending.');
        $prospect->update(['status' => 'pending']);
        return redirect()->route('prospects.index')
            ->with('success', "{$prospect->name} dikembalikan ke daftar Calon Pelanggan.");
    }

    public function show(ProspectCustomer $prospect)
    {
        $prospect->load(['zone', 'package', 'sales', 'technician', 'createdBy', 'approvedBy', 'oltDevice', 'mikrotikDevice', 'odp']);
        $odps = Odp::active()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'lat'      => $o->latitude,
                'lng'      => $o->longitude,
                'capacity' => $o->capacity,
                'used'     => $o->customers_count,
            ]);
        return view('prospects.show', compact('prospect', 'odps'));
    }

    /**
     * Cek redaman (rx_power ONU) pelanggan terdekat dari koordinat calon pelanggan.
     *
     * Dipakai tombol "Cek Redaman Terdekat" di halaman detail calon pelanggan untuk
     * menilai kondisi optik SATU AREA sebelum pemasangan: kalau tetangga-tetangganya
     * sudah redaman tinggi, kemungkinan masalahnya di jalur/ODP, bukan di ONU baru.
     *
     * Cara kerja:
     *   1. Urutkan pelanggan ber-koordinat + bertaut ONU berdasarkan jarak Haversine
     *      (dihitung di SQL, bukan di PHP) lalu ambil kolam kandidat.
     *   2. Ambil rx_power dari OnuData (pin ke DB `mysql`/shared) dengan whereIn
     *      tiga kolom — dipersempit di SQL supaya tidak menarik seluruh ONU satu OLT.
     *   3. Simpan N terdekat yang BENAR-BENAR punya angka redaman, lalu hitung
     *      tertinggi/terendah/rata-rata.
     *
     * Catatan satuan: rx_power dalam dBm dan bernilai negatif. Makin negatif =
     * redaman makin TINGGI (sinyal makin lemah). Jadi redaman tertinggi = rx terkecil.
     */
    public function nearbyAttenuation(Request $request, ProspectCustomer $prospect)
    {
        if (!$prospect->latitude || !$prospect->longitude) {
            return response()->json([
                'ok'      => false,
                'message' => 'Koordinat calon pelanggan belum diatur.',
            ], 422);
        }

        $limit = (int) $request->input('limit', self::RX_SAMPLE_SIZE);
        $limit = max(1, min($limit, 50));

        // Batas radius wajib ada: tanpa ini lokasi yang jauh dari cakupan tetap
        // mendapat "pelanggan terdekat" yang bisa ratusan km jauhnya, sehingga
        // statistiknya menyesatkan — itu bukan lagi satu area.
        $maxKm = (float) $request->input('max_km', self::RX_RADIUS_KM);
        $maxKm = max(0.1, min($maxKm, 50));

        $found   = $this->nearbyRxRows($prospect, $limit, $maxKm);
        $rows    = $found['rows'];
        $skipped = $found['skipped'];

        if (empty($rows)) {
            return response()->json([
                'ok'              => true,
                'count'           => 0,
                'max_km'          => $maxKm,
                'customers'       => [],
                'skipped_no_data' => $skipped,
                'high_count'      => 0,
                'high_dbm'        => self::RX_HIGH_DBM,
                'block_count'     => self::RX_HIGH_BLOCK_COUNT,
                'blocked'         => false,
                'message'         => $skipped > 0
                    ? "Ada {$skipped} pelanggan dalam radius {$maxKm} km, tetapi belum ada data redaman ONU-nya. Jalankan sinkron ONU di menu Monitoring dulu."
                    : "Tidak ada pelanggan ber-koordinat yang tertaut ONU dalam radius {$maxKm} km dari lokasi ini.",
            ]);
        }

        $rx        = array_column($rows, 'rx');
        $highCount = count(array_filter($rx, fn ($v) => $v < self::RX_HIGH_DBM));

        return response()->json([
            'ok'              => true,
            'count'           => count($rows),
            'center'          => ['lat' => (float) $prospect->latitude, 'lng' => (float) $prospect->longitude],
            'max_km'          => $maxKm,
            'radius_km'       => round(max(array_column($rows, 'dist_km')), 3),
            'skipped_no_data' => $skipped,
            // Dipakai gerbang approve di front-end; ambangnya SATU sumber dgn server.
            'high_count'      => $highCount,
            'high_dbm'        => self::RX_HIGH_DBM,
            'block_count'     => self::RX_HIGH_BLOCK_COUNT,
            'blocked'         => $highCount >= self::RX_HIGH_BLOCK_COUNT,
            'stats'           => [
                // "tertinggi" = redaman paling tinggi = rx paling negatif.
                'worst' => round(min($rx), 2),
                'best'  => round(max($rx), 2),
                'avg'   => round(array_sum($rx) / count($rx), 2),
            ],
            'customers'       => $rows,
        ]);
    }

    /**
     * Inti pencarian: N pelanggan terdekat (dalam radius) yang punya angka redaman.
     * Dipakai bersama oleh endpoint JSON dan gerbang approve supaya keduanya
     * menilai dengan cara yang sama persis.
     *
     * @return array{rows: array<int, array<string, mixed>>, skipped: int}
     */
    private function nearbyRxRows(ProspectCustomer $prospect, int $limit, float $maxKm): array
    {
        $lat = (float) $prospect->latitude;
        $lng = (float) $prospect->longitude;

        // Haversine di SQL. least/greatest menjaga argumen acos tetap di [-1,1]
        // supaya titik yang identik tidak menghasilkan NaN.
        $haversine = '(6371 * acos(least(1, greatest(-1,'
            . ' cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?))'
            . ' + sin(radians(?)) * sin(radians(latitude))'
            . '))))';

        $sz = safe_zone_ids();

        // Kolam kandidat sengaja lebih besar dari $limit: sebagian pelanggan tertaut
        // ONU tapi baris onu_data-nya belum ada / rx_power masih null.
        $candidates = Customer::query()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->whereNotNull('olt_device_id')->whereNotNull('olt_port')->whereNotNull('olt_ont_id')
            ->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz))
            ->selectRaw(
                'id, customer_id, name, latitude, longitude, reseller_id, status, service_status,'
                . ' olt_device_id, olt_port, olt_ont_id,'
                . " {$haversine} AS distance_km",
                [$lat, $lng, $lat]
            )
            ->havingRaw('distance_km <= ?', [$maxKm])
            ->orderBy('distance_km')
            ->limit($limit * 6)
            ->get();

        if ($candidates->isEmpty()) {
            return ['rows' => [], 'skipped' => 0];
        }

        $onus = \App\Models\OnuData::whereIn('olt_device_id', $candidates->pluck('olt_device_id')->unique()->values())
            ->whereIn('port',   $candidates->pluck('olt_port')->unique()->values())
            ->whereIn('onu_id', $candidates->pluck('olt_ont_id')->unique()->values())
            ->get(['olt_device_id', 'port', 'onu_id', 'rx_power', 'status'])
            ->keyBy(fn ($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);

        $oltNames = OltDevice::whereIn('id', $candidates->pluck('olt_device_id')->unique())->pluck('name', 'id');

        $rows           = [];
        $skippedNoData  = 0;

        foreach ($candidates as $c) {
            if (count($rows) >= $limit) break;

            $onu = $onus->get($c->olt_device_id . '|' . $c->olt_port . '|' . $c->olt_ont_id);
            if (!$onu || $onu->rx_power === null) { $skippedNoData++; continue; }

            $rows[] = [
                'id'          => $c->id,
                'customer_id' => $c->customer_id,
                'name'        => $c->name,
                'lat'         => (float) $c->latitude,
                'lng'         => (float) $c->longitude,
                'dist_km'     => round((float) $c->distance_km, 3),
                'rx'          => round((float) $onu->rx_power, 2),
                'onu_status'  => $onu->status,
                'olt'         => $oltNames[$c->olt_device_id] ?? ('OLT#' . $c->olt_device_id),
                'port'        => $c->olt_port . ':' . $c->olt_ont_id,
                'is_reseller' => $c->reseller_id !== null,
                'is_isolir'   => $c->service_status === 'isolir',
            ];
        }

        return ['rows' => $rows, 'skipped' => $skippedNoData];
    }

    /**
     * Penilaian redaman area untuk gerbang approve.
     *
     * Prospek tanpa koordinat TIDAK diblokir (checked=false): tidak ada dasar untuk
     * menilai, dan menahannya hanya akan memacetkan alur kerja yang sudah ada.
     *
     * @return array{checked:bool, sample:int, high_count:int, blocked:bool, rows:array, skipped:int}
     */
    private function rxApprovalGate(ProspectCustomer $prospect): array
    {
        if (!$prospect->latitude || !$prospect->longitude) {
            return ['checked' => false, 'sample' => 0, 'high_count' => 0, 'blocked' => false, 'rows' => [], 'skipped' => 0];
        }

        $found     = $this->nearbyRxRows($prospect, self::RX_SAMPLE_SIZE, self::RX_RADIUS_KM);
        $highCount = count(array_filter($found['rows'], fn ($r) => $r['rx'] < self::RX_HIGH_DBM));

        return [
            'checked'    => true,
            'sample'     => count($found['rows']),
            'high_count' => $highCount,
            'blocked'    => $highCount >= self::RX_HIGH_BLOCK_COUNT,
            'rows'       => $found['rows'],
            'skipped'    => $found['skipped'],
        ];
    }

    public function queueEdit(ProspectCustomer $prospect)
    {
        $zones    = Zone::where('is_active', true)->safeMode()->orderBy('name')->get();
        // Hanya paket admin (reseller_id NULL). Paket milik reseller hanya muncul di portal reseller.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $users    = User::where('is_active', true)->orderBy('name')->get();

        return view('prospects.queue-edit', compact('prospect', 'zones', 'packages', 'users'));
    }

    public function queueUpdate(Request $request, ProspectCustomer $prospect)
    {
        $data = $request->validate($this->prospectRules());
        $data = $this->normalizeBillingFlags($data);

        // Sales: pilih user terdaftar (sales_id) ATAU ketik nama manual (sales_name).
        if (!empty($data['sales_id'])) {
            $data['sales_name'] = null;
        } else {
            $data['sales_id']   = null;
            $data['sales_name'] = trim($data['sales_name'] ?? '') ?: null;
        }

        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = Customer::normalizePhoneNumber($data['whatsapp']);
        }

        if ($request->hasFile('id_card_photo')) {
            $this->deleteAttachment($prospect->id_card_photo);
            $data['id_card_photo'] = $this->storeCompressedPhoto($request->file('id_card_photo'), 'prospects/ktp');
        } else {
            unset($data['id_card_photo']);
        }

        if ($request->hasFile('house_photo')) {
            $this->deleteAttachment($prospect->house_photo);
            $data['house_photo'] = $this->storeCompressedPhoto($request->file('house_photo'), 'prospects/rumah');
        } else {
            unset($data['house_photo']);
        }

        $prospect->update($data);

        return redirect()->route('customer-queue.show', $prospect)
            ->with('success', "Data {$prospect->name} berhasil diperbarui.");
    }

    public function queueShow(ProspectCustomer $prospect)
    {
        $prospect->load(['zone', 'package', 'sales', 'technician', 'createdBy', 'approvedBy', 'oltDevice', 'mikrotikDevice', 'odp']);
        $odps = Odp::active()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'lat'      => $o->latitude,
                'lng'      => $o->longitude,
                'capacity' => $o->capacity,
                'used'     => $o->customers_count,
            ]);
        return view('prospects.queue-show', compact('prospect', 'odps'));
    }

    public function create(Request $request)
    {
        $zones    = Zone::where('is_active', true)->safeMode()->orderBy('name')->get();
        // Hanya paket admin (reseller_id NULL). Paket milik reseller hanya muncul di portal reseller.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $users    = User::where('is_active', true)->orderBy('name')->get();

        // Pre-fill from installation request
        $fromRequest = null;
        if ($rid = $request->input('from_request')) {
            $fromRequest = \App\Models\InstallationRequest::find($rid);
        }

        $regionals  = \App\Models\Regional::active()->orderBy('name')->get();
        $addons     = \App\Models\Addon::active()->orderBy('sort_order')->orderBy('name')->get();
        $addonsList = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();

        return view('prospects.create', compact('zones', 'regionals', 'packages', 'users', 'fromRequest', 'addons', 'addonsList'));
    }

    public function edit(ProspectCustomer $prospect)
    {
        $zones    = Zone::where('is_active', true)->safeMode()->orderBy('name')->get();
        // Hanya paket admin (reseller_id NULL). Paket milik reseller hanya muncul di portal reseller.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $users    = User::where('is_active', true)->orderBy('name')->get();
        $regionals  = \App\Models\Regional::active()->orderBy('name')->get();
        $addons     = \App\Models\Addon::active()->orderBy('sort_order')->orderBy('name')->get();
        $addonsList = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();

        return view('prospects.edit', compact('prospect', 'zones', 'regionals', 'packages', 'users', 'addons', 'addonsList'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(array_merge($this->prospectRules(), [
            'whatsapp'   => 'required|string|max:20',
            'email'      => 'nullable|email|max:100',
            'sales_id'   => 'nullable|exists:users,id',
            'sales_name' => 'nullable|string|max:150',
            'package_id' => 'required|exists:packages,id',
            'zone_id'    => 'required|exists:zones,id',
            'latitude'   => 'required|numeric|between:-90,90',
            'longitude'  => 'required|numeric|between:-180,180',
        ]), [
            'whatsapp.required'   => 'No. WhatsApp wajib diisi.',
            'package_id.required' => 'Paket internet wajib dipilih.',
            'zone_id.required'    => 'Zona wajib dipilih.',
            'latitude.required'   => 'Lokasi instalasi wajib diisi. Klik peta atau masukkan link Google Maps.',
            'longitude.required'  => 'Lokasi instalasi wajib diisi. Klik peta atau masukkan link Google Maps.',
        ]);
        $data = $this->normalizeBillingFlags($data);

        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = Customer::normalizePhoneNumber($data['whatsapp']);
        }

        if ($request->hasFile('id_card_photo')) {
            $data['id_card_photo'] = $this->storeCompressedPhoto($request->file('id_card_photo'), 'prospects/ktp');
        } elseif ($prefill = $request->input('prefill_id_card_photo')) {
            // Carry over photo path from installation request (already in storage/app/public)
            $data['id_card_photo'] = $prefill;
        } else {
            unset($data['id_card_photo']);
        }

        if ($request->hasFile('house_photo')) {
            $data['house_photo'] = $this->storeCompressedPhoto($request->file('house_photo'), 'prospects/rumah');
        } elseif ($prefill = $request->input('prefill_house_photo')) {
            $data['house_photo'] = $prefill;
        } else {
            unset($data['house_photo']);
        }

        $data['status']      = 'pending';
        $data['created_by']  = auth()->id();

        // Sales: pilih user terdaftar (sales_id) ATAU ketik nama manual (sales_name).
        if (!empty($data['sales_id'])) {
            $data['sales_name'] = null;
        } else {
            $data['sales_id']   = null;
            $data['sales_name'] = trim($data['sales_name'] ?? '') ?: null;
        }

        ProspectCustomer::create($data);

        // Jika dari installation request, tandai processed + perusahaan tujuan
        // (sesuai DB aktif admin saat ini: mysql=A, mysql_b=B). Prospect dibuat di
        // koneksi default yang sama, jadi assigned_company mengikuti konteks admin.
        if ($rid = $request->input('from_request')) {
            $company = \DB::getDefaultConnection() === 'mysql_b' ? 'b' : 'a';
            \App\Models\InstallationRequest::where('id', $rid)
                ->update(['status' => 'processed', 'assigned_company' => $company]);
        }

        return redirect()->route('prospects.index')
            ->with('success', "Calon pelanggan {$data['name']} berhasil ditambahkan.");
    }

    // ── Calon Pelanggan RESELLER (dibuat admin dari portal Kemitraan) ─────────

    /**
     * Daftar paket yang boleh dipakai reseller: paket admin is_official (global)
     * + paket milik reseller sendiri. Selaras dgn ResellerPortalController.
     */
    private function resellerPackages(Reseller $reseller)
    {
        $official = Package::whereNull('reseller_id')->where('is_official', true)
            ->where('is_active', true)->where('is_hidden', false)->get();
        $own = Package::where('reseller_id', $reseller->id)
            ->where('is_active', true)->where('is_hidden', false)->get();
        return $official->merge($own)->unique('id')->sortBy('price')->values();
    }

    /** Form admin: tambah calon pelanggan untuk reseller (pilih reseller dulu). */
    public function createReseller(Request $request)
    {
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $reseller  = null;
        $packages  = collect();
        $zones     = collect();
        $addons    = collect();
        $addonsList = collect();

        if ($rid = $request->input('reseller_id')) {
            $reseller = Reseller::find($rid);
            if ($reseller) {
                $packages = $this->resellerPackages($reseller);
                $zones    = Zone::where('reseller_id', $reseller->id)->orderBy('name')->get();
                $addons   = \App\Models\Addon::active()->where('reseller_id', $reseller->id)
                    ->orderBy('sort_order')->orderBy('name')->get();
                $addonsList = $addons->map(fn($a) => [
                    'id' => $a->id, 'name' => $a->name, 'description' => $a->description,
                    'price' => number_format((float) $a->price, 0, ',', '.'),
                ])->values();
            }
        }

        return view('prospects.create-reseller', compact(
            'resellers', 'reseller', 'packages', 'zones', 'addons', 'addonsList'
        ));
    }

    /** Simpan calon pelanggan reseller (status pending, reseller_id terisi). */
    public function storeReseller(Request $request)
    {
        $reseller = Reseller::findOrFail($request->input('reseller_id'));

        // Paket & zona wajib milik reseller ini (atau paket official global).
        $pkgIds  = $this->resellerPackages($reseller)->pluck('id')->all();
        $zoneIds = Zone::where('reseller_id', $reseller->id)->pluck('id')->all();

        $data = $request->validate(array_merge($this->prospectRules(), [
            'whatsapp'   => 'required|string|max:20',
            'email'      => 'nullable|email|max:100',
            'package_id' => ['required', Rule::in($pkgIds)],
            'zone_id'    => ['required', Rule::in($zoneIds)],
            'latitude'   => 'nullable|numeric|between:-90,90',
            'longitude'  => 'nullable|numeric|between:-180,180',
        ]), [
            'whatsapp.required'   => 'No. WhatsApp wajib diisi.',
            'package_id.required' => 'Paket internet wajib dipilih.',
            'package_id.in'       => 'Paket tidak valid untuk reseller ini.',
            'zone_id.required'    => 'Zona wajib dipilih.',
            'zone_id.in'          => 'Zona tidak valid untuk reseller ini.',
        ]);
        $data = $this->normalizeBillingFlags($data);

        // Reseller tidak memakai regional.
        $data['regional_id'] = null;
        $data['reseller_id'] = $reseller->id;

        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = Customer::normalizePhoneNumber($data['whatsapp']);
        }

        if ($request->hasFile('id_card_photo')) {
            $data['id_card_photo'] = $this->storeCompressedPhoto($request->file('id_card_photo'), 'prospects/ktp');
        } else {
            unset($data['id_card_photo']);
        }
        if ($request->hasFile('house_photo')) {
            $data['house_photo'] = $this->storeCompressedPhoto($request->file('house_photo'), 'prospects/rumah');
        } else {
            unset($data['house_photo']);
        }

        $data['status']     = 'pending';
        $data['created_by'] = auth()->id();

        ProspectCustomer::create($data);

        return redirect()->route('prospects.index', ['reseller_id' => $reseller->id, 'from' => 'kemitraan'])
            ->with('success', "Calon pelanggan {$data['name']} untuk reseller {$reseller->name} berhasil ditambahkan. Setujui untuk masuk antrian pemasangan reseller.");
    }

    public function update(Request $request, ProspectCustomer $prospect)
    {
        $data = $request->validate($this->prospectRules());
        $data = $this->normalizeBillingFlags($data);

        // Sales: pilih user terdaftar (sales_id) ATAU ketik nama manual (sales_name).
        if (!empty($data['sales_id'])) {
            $data['sales_name'] = null;
        } else {
            $data['sales_id']   = null;
            $data['sales_name'] = trim($data['sales_name'] ?? '') ?: null;
        }

        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = Customer::normalizePhoneNumber($data['whatsapp']);
        }

        if ($request->hasFile('id_card_photo')) {
            $this->deleteAttachment($prospect->id_card_photo);
            $data['id_card_photo'] = $this->storeCompressedPhoto($request->file('id_card_photo'), 'prospects/ktp');
        } else {
            unset($data['id_card_photo']);
        }

        if ($request->hasFile('house_photo')) {
            $this->deleteAttachment($prospect->house_photo);
            $data['house_photo'] = $this->storeCompressedPhoto($request->file('house_photo'), 'prospects/rumah');
        } else {
            unset($data['house_photo']);
        }

        $prospect->update($data);

        $params = $prospect->reseller_id ? ['from' => 'kemitraan'] : [];
        return redirect()->route('prospects.index', $params)
            ->with('success', "Data {$prospect->name} berhasil diperbarui.");
    }

    public function uploadKtp(Request $request, ProspectCustomer $prospect)
    {
        $request->validate([
            'id_card_photo' => 'required|image|max:5120',
        ]);

        if ($prospect->id_card_photo) {
            $this->deleteAttachment($prospect->id_card_photo);
        }

        $prospect->update([
            'id_card_photo' => $this->storeCompressedPhoto($request->file('id_card_photo'), 'prospects/ktp'),
        ]);

        return back()->with('success', "Foto KTP {$prospect->name} berhasil diunggah.");
    }

    /**
     * Compress & resize image then save to public disk.
     * Max dimension 1200px, JPEG quality 75.
     */
    /**
     * Hapus file di private disk dulu, fallback ke public (untuk file legacy).
     */
    private function deleteAttachment(?string $path): void
    {
        if (!$path) return;
        Storage::disk('public')->delete($path);
    }

    /**
     * Wrapper untuk trait CompressesImageUpload — keep existing callers compatible.
     */
    private function storeCompressedPhoto(UploadedFile $file, string $folder): string
    {
        return $this->compressAndStore($file, $folder, 1200, 75);
    }

    public function approve(Request $request, ProspectCustomer $prospect)
    {
        if ($prospect->status !== 'pending') {
            return back()->with('error', 'Calon pelanggan ini sudah diproses.');
        }

        $data = $request->validate([
            'connection_type' => 'required|in:pppoe,static',
            'rx_ack'          => 'nullable|boolean',
        ]);

        // ── Gerbang redaman area ─────────────────────────────────────────────
        // Kalau tetangga terdekat sudah banyak yang redamannya tinggi, masalahnya
        // kemungkinan di jalur/ODP, bukan di ONU baru — pemasangan di titik ini
        // berisiko ikut jelek. Admin masih boleh melanjutkan, TAPI harus mencentang
        // pernyataan tanggung jawab di modal; pernyataan itu dicatat.
        // Pemeriksaan ini WAJIB di server: checkbox di browser bisa dilewati.
        $rxGate = $this->rxApprovalGate($prospect);

        if ($rxGate['blocked'] && !$request->boolean('rx_ack')) {
            return back()->with('error', sprintf(
                'Approve ditahan: %d dari %d pelanggan terdekat punya redaman tinggi (di bawah %.0f dBm). '
                . 'Periksa jalur/ODP/splitter dulu. Kalau tetap mau lanjut, centang pernyataan tanggung jawab di modal approve.',
                $rxGate['high_count'],
                $rxGate['sample'],
                self::RX_HIGH_DBM
            ));
        }

        $updateData = [
            'status'          => 'approved',
            'connection_type' => $data['connection_type'],
            'approved_by'     => auth()->id(),
            'approved_at'     => now(),
        ];

        // Pastikan suggested customer ID selalu ada
        if (!$prospect->suggested_customer_id) {
            $updateData['suggested_customer_id'] = Customer::generateId();
        }
        $customerId = $updateData['suggested_customer_id'] ?? $prospect->suggested_customer_id;

        // PPPoE → generate creds. Static → kosongkan creds PPPoE.
        if ($data['connection_type'] === 'pppoe') {
            if (!$prospect->pppoe_username) {
                // Prospek reseller: scope username ke reseller_id (boleh sama dgn reseller lain).
                $pppoe = Customer::generatePppoe($customerId, $prospect->reseller_id);
                $updateData['pppoe_username'] = $pppoe['username'];
                $updateData['pppoe_password'] = $pppoe['password'];
            }
            $updateData['ip_address'] = null;
        } else {
            $updateData['pppoe_username'] = null;
            $updateData['pppoe_password'] = null;
        }

        $prospect->update($updateData);

        // Jejak pertanggungjawaban: kalau approve lolos HANYA karena admin mencentang
        // pernyataan, catat siapa + angkanya, di notes prospek (terlihat teknisi) dan
        // di log sistem (tidak bisa diubah dari UI).
        if ($rxGate['blocked'] && $request->boolean('rx_ack')) {
            $who  = auth()->user()?->name ?? 'admin';
            $note = sprintf(
                '[REDAMAN TINGGI %s] Di-approve oleh %s dengan pernyataan tanggung jawab. '
                . '%d dari %d pelanggan terdekat (radius %.0f km) redamannya di bawah %.0f dBm.',
                now()->isoFormat('D MMM YYYY HH:mm'),
                $who,
                $rxGate['high_count'],
                $rxGate['sample'],
                self::RX_RADIUS_KM,
                self::RX_HIGH_DBM
            );
            $prospect->update(['notes' => ($prospect->notes ? $prospect->notes . "\n\n" : '') . $note]);

            \App\Services\ActivityLogger::log(
                'prospect',
                'approve_redaman_tinggi',
                $note . ' Calon pelanggan: ' . $prospect->name,
                [
                    'level'        => 'warning',
                    'subject_type' => ProspectCustomer::class,
                    'subject_id'   => $prospect->id,
                ]
            );
        }

        $modeLabel = $data['connection_type'] === 'pppoe' ? 'PPPoE' : 'Static IP';

        // Setelah approve → masuk Antrian Pelanggan Baru. Prospek reseller tetap di
        // konteks Kemitraan (from=kemitraan), prospek ISP ke Antrian ISP.
        if ($prospect->reseller_id) {
            return redirect()->route('customer-queue.index', ['from' => 'kemitraan'])
                ->with('success', "{$prospect->name} berhasil di-approve sebagai pelanggan {$modeLabel}. Masuk antrian pelanggan baru.");
        }
        return redirect()->route('customer-queue.index')
            ->with('success', "{$prospect->name} berhasil di-approve sebagai pelanggan {$modeLabel}. Masuk antrian pelanggan baru.");
    }

    public function storeInstallationTicket(Request $request, ProspectCustomer $prospect)
    {
        $request->validate([
            'technician_ids'   => 'required|array|min:1',
            'technician_ids.*' => 'exists:users,id',
            'pppoe_username'   => 'nullable|string|max:100',
            'pppoe_password'   => 'nullable|string|max:100',
            'vlan'             => 'nullable|integer|min:1|max:4094',
            'use_radius'       => 'nullable|boolean',
        ]);

        // Pastikan ID pelanggan ter-generate
        if (!$prospect->suggested_customer_id) {
            $prospect->update(['suggested_customer_id' => \App\Models\Customer::generateId()]);
        }

        // Data teknis dari form (PPPoE + VLAN). Nilai yang diisi admin menang;
        // kalau kosong & tipe PPPoE tapi belum ada username → auto-generate.
        $updates = [];
        if ($request->filled('pppoe_username')) $updates['pppoe_username'] = $request->pppoe_username;
        if ($request->filled('pppoe_password')) $updates['pppoe_password'] = $request->pppoe_password;
        if ($request->filled('vlan'))           $updates['vlan']           = $request->vlan;
        // Flag Pakai RADIUS (dibawa ke pop-up Aktivasi Layanan). RADIUS → tak terkait MikroTik.
        $updates['use_radius'] = $request->boolean('use_radius');
        if ($updates['use_radius']) $updates['mikrotik_device_id'] = null;

        if (($prospect->connection_type ?? 'pppoe') === 'pppoe'
            && !$prospect->pppoe_username && empty($updates['pppoe_username'])) {
            $pppoe = \App\Models\Customer::generatePppoe($prospect->suggested_customer_id, $prospect->reseller_id);
            $updates['pppoe_username'] = $pppoe['username'];
            $updates['pppoe_password'] = $updates['pppoe_password'] ?? $pppoe['password'];
        }

        if ($updates) {
            $prospect->update($updates);
        }

        $ticket = \App\Models\Ticket::create([
            'ticket_number' => \App\Models\Ticket::generateNumber(),
            'type'          => 'pemasangan',
            'prospect_id'   => $prospect->id,
            'reseller_id'   => $prospect->reseller_id,
            'title'         => 'Pemasangan: ' . $prospect->name,
            'description'   => "Pemasangan baru untuk calon pelanggan {$prospect->name}.\nAlamat: {$prospect->address}" . ($prospect->notes ? "\nCatatan: {$prospect->notes}" : ''),
            'priority'      => 'high',
            'status'        => 'open',
            'created_by'    => auth()->id(),
        ]);

        $techIds = $request->technician_ids;
        $ticket->syncTechnicians($techIds);

        $prospect->update([
            'technician_id' => $techIds[0],
            'status'        => 'ticketed',
        ]);

        // Tiket reseller → halaman Tiket Pemasangan Kemitraan; ISP → halaman ISP.
        $route = $prospect->reseller_id ? 'kemitraan.installation-tickets' : 'installation-tickets.index';
        return redirect()->route($route)
            ->with('success', "Tiket pemasangan {$ticket->ticket_number} berhasil dibuat untuk {$prospect->name}.");
    }

    /**
     * Buat Tiket Survei dari calon pelanggan. Survei dilakukan sebelum approval,
     * jadi status prospect tidak diubah (tetap di daftar Calon Pelanggan). Teknisi
     * dijadwalkan di halaman Tiket Survei (seperti tiket pemasangan).
     */
    public function storeSurveyTicket(Request $request, ProspectCustomer $prospect)
    {
        $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
        ]);

        // Cegah tiket survei ganda untuk prospek yang sama (yang masih aktif).
        $existing = \App\Models\Ticket::where('type', 'survei')
            ->where('prospect_id', $prospect->id)
            ->whereNull('closed_at')
            ->first();
        if ($existing) {
            return redirect()->route('survey-tickets.index')
                ->with('error', "Tiket survei untuk {$prospect->name} sudah ada ({$existing->ticket_number}).");
        }

        $ticket = \App\Models\Ticket::create([
            'ticket_number' => \App\Models\Ticket::generateNumber(),
            'type'          => 'survei',
            'prospect_id'   => $prospect->id,
            'reseller_id'   => $prospect->reseller_id,
            'title'         => 'Survei: ' . $prospect->name,
            'description'   => "Survei lokasi untuk calon pelanggan {$prospect->name}.\nAlamat: {$prospect->address}" . ($prospect->notes ? "\nCatatan: {$prospect->notes}" : ''),
            'priority'      => 'medium',
            'status'        => 'open',
            'created_by'    => auth()->id(),
        ]);

        $techIds = array_values(array_filter($request->input('technician_ids', [])));
        if (!empty($techIds)) {
            $ticket->syncTechnicians($techIds);
            $ticket->load(['prospect.package', 'prospect.zone', 'technicians']);
            app(\App\Services\WhatsappService::class)->sendTicketTechNotification($ticket, $techIds);
        }

        return redirect()->route('survey-tickets.index')
            ->with('success', "Tiket survei {$ticket->ticket_number} berhasil dibuat untuk {$prospect->name}.");
    }

    public function destroy(ProspectCustomer $prospect)
    {
        $this->deleteAttachment($prospect->id_card_photo);
        $this->deleteAttachment($prospect->house_photo);

        $name = $prospect->name;
        $prospect->delete();

        return back()->with('success', "Calon pelanggan {$name} berhasil dihapus.");
    }

    public function bulkDelete(Request $request)
    {
        $ids = $request->input('ids', []);
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');

        $prospects = ProspectCustomer::whereIn('id', $ids)->get();
        foreach ($prospects as $p) {
            $this->deleteAttachment($p->id_card_photo);
            $this->deleteAttachment($p->house_photo);
            $p->delete();
        }

        return back()->with('success', count($prospects) . ' calon pelanggan berhasil dihapus.');
    }

    public function bulkDeleteQueue(Request $request)
    {
        $ids = $request->input('ids', []);
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');

        $prospects = ProspectCustomer::whereIn('id', $ids)->where('status', 'approved')->get();
        foreach ($prospects as $p) {
            $this->deleteAttachment($p->id_card_photo);
            $this->deleteAttachment($p->house_photo);
            $p->delete();
        }

        return back()->with('success', count($ids) . ' data antrian berhasil dihapus.');
    }

    // ── Queue (approved prospects) ─────────────────────────────────────────

    public function queue(Request $request)
    {
        $q = ProspectCustomer::with(['zone', 'package', 'approvedBy', 'sales', 'reseller'])
            ->where('status', 'approved');
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q, 'prospect_customers.branch_id'); // MULTI CABANG

        if ($request->search) {
            $q->where(function ($query) use ($request) {
                $query->where('name', 'like', "%{$request->search}%")
                      ->orWhere('whatsapp', 'like', "%{$request->search}%");
            });
        }
        // Konteks: 'kemitraan' → antrian reseller; selain itu (ISP) → hanya prospek ISP.
        $fromKemitraan = $request->input('from') === 'kemitraan';
        if ($rid = $request->input('reseller_id')) {
            // 'isp' = pelanggan ISP (reseller_id NULL), angka = reseller spesifik.
            if ($rid === 'isp') {
                $q->whereNull('reseller_id');
            } else {
                $q->where('reseller_id', $rid);
            }
        } elseif ($fromKemitraan) {
            $q->whereNotNull('reseller_id');
        } else {
            $q->whereNull('reseller_id');
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $queue   = $q->orderBy('approved_at')->paginate($perPage)->withQueryString();
        $queue->getCollection()->transform(function (ProspectCustomer $prospect) {
            // Pastikan customer ID + PPPoE sudah ter-generate dan sinkron
            if (!$prospect->suggested_customer_id) {
                $customerId = Customer::generateId();
                $pppoe      = Customer::generatePppoe($customerId);
                $prospect->update([
                    'suggested_customer_id' => $customerId,
                    'pppoe_username'        => $pppoe['username'],
                    'pppoe_password'        => $pppoe['password'],
                ]);
                $prospect->suggested_customer_id = $customerId;
                $prospect->pppoe_username        = $pppoe['username'];
                $prospect->pppoe_password        = $pppoe['password'];
            } elseif (!$prospect->pppoe_username) {
                $pppoe = Customer::generatePppoe($prospect->suggested_customer_id);
                $prospect->update([
                    'pppoe_username' => $pppoe['username'],
                    'pppoe_password' => $pppoe['password'],
                ]);
                $prospect->pppoe_username = $pppoe['username'];
                $prospect->pppoe_password = $pppoe['password'];
            }

            $prospect->suggested_pppoe_username = $prospect->pppoe_username;
            $prospect->suggested_pppoe_password = $prospect->pppoe_password;
            $prospect->suggested_pppoe_code     = Str::before($prospect->pppoe_username, '@');
            $prospect->suggested_join_date      = $prospect->join_date?->format('Y-m-d') ?? now()->format('Y-m-d');

            return $prospect;
        });

        $mikrotikDevices = MikrotikDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'host']);
        $oltDevices      = OltDevice::active()->orderBy('name')->get(['id', 'name', 'device_type']);
        $odps            = Odp::with('zone')->withCount('customers')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'zone_id']);
        $pppoeDomain     = Customer::generatePppoe()['domain'];
        $technicians     = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $resellers       = \App\Models\Reseller::orderBy('name')->get(['id', 'name']);
        // VLAN untuk dropdown "Data Teknis" saat buat tiket pemasangan (ISP = reseller_id null).
        $vlans           = \App\Models\Vlan::whereNull('reseller_id')->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);

        return view('prospects.queue', compact('queue', 'mikrotikDevices', 'oltDevices', 'odps', 'pppoeDomain', 'technicians', 'resellers', 'vlans'));
    }

    public function activate(Request $request, ProspectCustomer $prospect)
    {
        if ($prospect->status !== 'approved') {
            return back()->with('error', 'Calon pelanggan ini belum di-approve.');
        }

        $data = $request->validate($this->activationRules());

        $useRadius = $request->boolean('use_radius');
        $prospect->update([
            'pppoe_username'     => $data['pppoe_username'] ?? null,
            'pppoe_password'     => $data['pppoe_password'] ?? null,
            'ip_address'         => $data['ip_address'] ?? null,
            'use_radius'         => $useRadius,
            'mikrotik_device_id' => $useRadius ? null : ($data['mikrotik_device_id'] ?? null),
            'olt_device_id'      => $data['olt_device_id'] ?? null,
            'olt_type'           => $data['olt_type'] ?? null,
            'olt_port'           => $data['olt_port'] ?? null,
            'olt_ont_id'         => $data['olt_ont_id'] ?? null,
            'modem_sn'           => $data['modem_sn'] ?? null,
            'odp_id'             => $data['odp_id'] ?? null,
            'join_date'          => $data['join_date'] ?? null,
            'status'             => 'activated',
        ]);

        session()->flash('prospect_data', [
            'suggested_customer_id' => $prospect->suggested_customer_id,
            'name'                  => $prospect->name,
            'email'                => $prospect->email,
            'whatsapp'             => $prospect->whatsapp,
            'id_card'              => $prospect->id_card,
            'address'              => $prospect->address,
            'zone_id'              => $prospect->zone_id,
            'regional_id'          => $prospect->regional_id,
            'package_id'           => $prospect->package_id,
            'connection_type'      => $prospect->connection_type ?? 'pppoe',
            'installation_address' => $prospect->installation_address,
            'notes'                => $prospect->notes,
            'latitude'             => $prospect->latitude,
            'longitude'            => $prospect->longitude,
            'maps_url'             => $prospect->maps_url,
            'pppoe_username'       => $prospect->pppoe_username,
            'pppoe_password'       => $prospect->pppoe_password,
            'ip_address'           => $prospect->ip_address,
            'netmask'              => $prospect->netmask,
            'gateway'              => $prospect->gateway,
            'dns'                  => $prospect->dns,
            'mikrotik_device_id'   => $prospect->mikrotik_device_id,
            'use_radius'           => (bool) $prospect->use_radius,
            'olt_device_id'        => $prospect->olt_device_id,
            'olt_type'             => $prospect->olt_type,
            'olt_port'             => $prospect->olt_port,
            'olt_ont_id'           => $prospect->olt_ont_id,
            'modem_sn'             => $prospect->modem_sn,
            'odp_id'               => $prospect->odp_id,
            'vlan'                 => $prospect->vlan,
            'billing_date'         => $prospect->billing_date,
            'join_date'            => $prospect->join_date?->format('Y-m-d'),
        ]);

        return redirect()->route('customers.create')
            ->with('info', "Data {$prospect->name} telah dimuat. Data teknis sudah disimpan dari antrian pelanggan baru.");
    }

    private function prospectRules(): array
    {
        return [
            'name'                 => 'required|string|max:150',
            'email'                => 'nullable|email|max:100',
            'whatsapp'             => 'nullable|string|max:20',
            'id_card'              => 'nullable|string|max:30',
            'id_card_photo'        => 'nullable|image|max:5120',
            'house_photo'          => 'nullable|image|max:5120',
            'address'              => 'required|string',
            'zone_id'              => 'nullable|exists:zones,id',
            'regional_id'          => 'nullable|exists:regionals,id',
            'package_id'           => 'nullable|exists:packages,id',
            'installation_address' => 'nullable|string',
            'latitude'             => 'nullable|numeric|between:-90,90',
            'longitude'            => 'nullable|numeric|between:-180,180',
            'maps_url'             => 'nullable|string|max:2048',
            'sales_id'             => 'nullable|exists:users,id',
            'sales_name'           => 'nullable|string|max:150',
            'notes'                => 'nullable|string',
            'addon_ids'            => 'nullable|array',
            'addon_ids.*'          => 'integer|exists:addons,id',
            'tax_enabled'          => 'nullable|boolean',
            'invoice_due_days'     => 'nullable|integer|min:1|max:60',
        ];
    }

    /** Normalisasi field tax_enabled & invoice_due_days dari request. */
    private function normalizeBillingFlags(array $data): array
    {
        $data['tax_enabled']      = (bool) ($data['tax_enabled'] ?? false);
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;
        return $data;
    }

    private function activationRules(): array
    {
        return [
            'activate_prospect_id' => 'nullable|integer',
            'pppoe_username'       => 'nullable|string|max:100',
            'pppoe_password'       => 'nullable|string|max:100',
            'ip_address'           => 'nullable|string|max:45',
            'mikrotik_device_id'   => 'nullable|exists:mikrotik_devices,id',
            'use_radius'           => 'nullable|boolean',
            'olt_device_id'        => 'nullable|exists:olt_devices,id',
            'olt_type'             => 'nullable|in:gpon,epon',
            'olt_port'             => 'nullable|string|max:30',
            'olt_ont_id'           => 'nullable|string|max:20',
            'modem_sn'             => 'nullable|string|max:100',
            'odp_id'               => 'nullable|exists:odps,id',
            'join_date'            => 'nullable|date',
        ];
    }
}
