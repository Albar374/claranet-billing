<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\InventoryCategory;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\Zone;
use App\Models\OltDevice;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\Odc;
use App\Services\MikrotikService;
use App\Services\OltService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use App\Jobs\SyncMikrotikAllJob;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Services\InvoiceService;
use App\Services\CustomerTransferService;
use App\Imports\CustomerImport;
use App\Exports\CustomerTemplateExport;
use Maatwebsite\Excel\Facades\Excel;

class CustomerController extends Controller
{
    use CompressesImageUpload;

    /** Alasan terakhir kegagalan tulis ke MikroTik (diisi mikrotikAddUser) untuk pesan flash. */
    private ?string $lastMikrotikError = null;

    public function syncOverdue()
    {
        app(InvoiceService::class)->markOverdue();
        return back()->with('success', 'Sinkronisasi selesai. Pelanggan dengan tagihan overdue disuspend, pelanggan yang tagihannya sudah lunas/tidak ada overdue diaktifkan kembali.');
    }

    public function syncMikrotik(Request $request)
    {
        $deviceId       = $request->input('mikrotik_device_id') ?: null;
        $resellerId     = $request->input('reseller_id') ?: null;
        $resellerIsNull = (bool) $request->boolean('isp_only');

        $label = $deviceId
            ? (($device = MikrotikDevice::find($deviceId)) ? ' ke MikroTik "' . $device->name . '"' : '')
            : ' ke semua MikroTik aktif';
        if ($resellerId) {
            $reseller = \App\Models\Reseller::find($resellerId);
            $label   .= $reseller ? ' (reseller: ' . $reseller->name . ')' : '';
        }
        if ($resellerIsNull) {
            $label .= ' (pelanggan ISP saja)';
        }

        // Hitung total cross-DB (multi-company)
        $total = 0;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $total += Customer::on($conn)
                    ->whereNotNull('package_id')
                    ->whereNotNull('mikrotik_device_id')
                    ->where(function ($q) {
                        $q->whereNotNull('pppoe_username')->orWhereNotNull('ip_address');
                    })
                    ->when($deviceId, fn($q) => $q->where('mikrotik_device_id', $deviceId))
                    ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
                    ->when($resellerIsNull, fn($q) => $q->whereNull('reseller_id'))
                    ->count();
            } catch (\Throwable) {}
        }

        // Set progress awal sebelum job dispatch — supaya UI bisa langsung tampilkan badge "Antri"
        \Illuminate\Support\Facades\Cache::put(SyncMikrotikAllJob::PROGRESS_KEY, [
            'status'      => 'queued',
            'total'       => $total,
            'synced'      => 0,
            'skipped'     => 0,
            'failed'      => 0,
            'started_at'  => now()->toDateTimeString(),
            'finished_at' => null,
            'scope'       => $label,
            'user'        => auth()->user()?->name,
        ], 86400);

        SyncMikrotikAllJob::dispatch($deviceId, $resellerId, $resellerIsNull);

        return back()->with('success',
            "Sinkronisasi{$label} dijadwalkan untuk {$total} pelanggan. " .
            "Status akan ditampilkan di atas tabel — pastikan queue worker aktif."
        );
    }

    /**
     * AJAX endpoint untuk polling status sinkronisasi MikroTik.
     */
    public function syncMikrotikStatus()
    {
        $progress = \Illuminate\Support\Facades\Cache::get(SyncMikrotikAllJob::PROGRESS_KEY);
        return response()->json($progress ?: ['status' => 'idle']);
    }

    public function billingSyncStatus()
    {
        app(\App\Services\InvoiceService::class)->markOverdue();
        return response()->json([
            'isolir_count'  => \App\Models\Customer::where('service_status', 'isolir')->count(),
            'overdue_count' => \App\Models\Invoice::whereIn('status', ['overdue'])->count(),
        ]);
    }

    public function downloadTemplate()
    {
        return Excel::download(new CustomerTemplateExport(), 'template-import-pelanggan.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'file.required' => 'File wajib dipilih.',
            'file.mimes'    => 'Format file harus xlsx, xls, atau csv.',
            'file.max'      => 'Ukuran file maksimal 10MB.',
        ]);

        $import = new CustomerImport();

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses file: ' . $e->getMessage());
        }

        $msg = "Import selesai: {$import->imported} pelanggan ditambahkan.";
        if ($import->updated > 0) {
            $msg .= " {$import->updated} diperbarui (ID sudah ada).";
        }
        if ($import->skipped > 0) {
            $msg .= " {$import->skipped} baris dilewati.";
        }

        return back()
            ->with('success', $msg)
            ->with('import_errors', $import->errors)
            ->with('import_updated', $import->updatedList);
    }

    /**
     * Filter tambahan dari widget dashboard (opsional — hanya aktif bila param ada):
     *  - free=1             → paket harga 0 (kartu "Free")
     *  - join_month=Y-m     → join_date di bulan tsb (kartu "PSB/Pelanggan Baru")
     *  - off_month=Y-m      → status inactive/off_sementara & updated_at di bulan tsb (kartu "Pelanggan Off")
     *  - isolir_month=Y-m|none|all → service_status isolir; bulan = tagihan bulanan
     *    belum lunas TERTUA (sama dgn DashboardController). 'none' = tanpa tagihan bulanan.
     * Dipakai juga oleh KemitraanController::customers (halaman pelanggan reseller).
     */
    public static function applyDashboardFilters($q, Request $request): void
    {
        if ($request->boolean('free')) {
            $q->whereHas('package', fn ($p) => $p->where('price', 0));
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('join_month'), $m)) {
            $q->whereYear('join_date', $m[1])->whereMonth('join_date', $m[2]);
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('off_month'), $m)) {
            $q->whereIn('status', ['inactive', 'off_sementara'])
              ->whereYear('updated_at', $m[1])->whereMonth('updated_at', $m[2]);
        }
        $im = (string) $request->input('isolir_month');
        if ($im !== '' && ($im === 'all' || $im === 'none' || preg_match('/^\d{4}-\d{2}$/', $im))) {
            $q->where('service_status', 'isolir');
            if ($im !== 'all') {
                $sub = \App\Models\Invoice::query()
                    ->where('is_manual', false)
                    ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                    ->select('customer_id')
                    ->groupBy('customer_id');
                if ($im === 'none') {
                    $q->whereNotIn('id', $sub->havingRaw('MIN(period_start) IS NOT NULL'));
                } else {
                    $q->whereIn('id', $sub->havingRaw("DATE_FORMAT(MIN(period_start), '%Y-%m') = ?", [$im]));
                }
            }
        }
    }

    public function index(Request $request)
    {
        $includeReseller = (bool) $request->input('include_reseller', false);

        // Factory: bangun query base dengan SEMUA filter user, KECUALI status/service_status.
        // Stats card per-status pakai factory ini lalu tambahkan filter status sendiri,
        // sehingga jumlah di card mencerminkan subset hasil filter yang diterapkan user.
        $sz = safe_zone_ids();
        $baseQuery = function () use ($request, $includeReseller, $sz) {
            $q = Customer::query();
            if (!$includeReseller) $q->whereNull('reseller_id');
            if ($sz !== null) $q->whereIn('zone_id', $sz);
            \App\Support\Features\Branch\BranchAccess::applyToCustomers($q); // MULTI CABANG

            if ($search = $request->search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('customer_id', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('pppoe_username', 'like', "%{$search}%");
                    $numOnly = preg_replace('/\D/', '', $search);
                    if (strlen($numOnly) >= 5) {
                        foreach (Customer::phoneVariants($numOnly) as $v) {
                            $q->orWhere('whatsapp', 'like', "%{$v}%")
                              ->orWhere('phone', 'like', "%{$v}%");
                        }
                    }
                });
            }
            if ($request->regional_id) $q->where('regional_id', $request->regional_id);
            if ($request->zone_id)    $q->where('zone_id', $request->zone_id);
            if ($request->package_id) $q->where('package_id', $request->package_id);
            if ($request->filled('incomplete')) $q->incomplete($request->input('incomplete'));
            self::applyDashboardFilters($q, $request);
            return $q;
        };

        // List: base query + filter status user (kalau ada)
        $q = $baseQuery()->with(['package', 'zone', 'reseller'])->latest();
        if ($request->status === 'isolir') {
            $q->where('service_status', 'isolir');
        } elseif ($request->status) {
            $q->where('status', $request->status);
        }

        $perPage   = in_array((int) $request->per_page, [10, 25, 50, 100, 500, 1000]) ? (int) $request->per_page : 10;
        $customers = $q->paginate($perPage)->withQueryString();
        // Dropdown filter halaman pelanggan ISP hanya menampilkan milik ISP (reseller_id NULL).
        // Regional memang ISP-only (tabel regionals tak punya reseller_id) → tak perlu difilter.
        $zones     = Zone::active()->whereNull('reseller_id')->safeMode()->orderBy('name')->get();
        $packages  = Package::active()->whereNull('reseller_id')->orderBy('name')->get();
        $regionals = \App\Models\Regional::active()->orderBy('name')->get();
        $allAddons = \App\Models\Addon::orderBy('sort_order')->orderBy('name')->get()->keyBy('id');

        // Stats: per-status, ikut filter user (subset hasil filter)
        $stats = [
            'active'        => $baseQuery()->where('status', 'active')->count(),
            'suspended'     => $baseQuery()->where('service_status', 'isolir')->count(),
            'off_sementara' => $baseQuery()->where('status', 'off_sementara')->count(),
            'inactive'      => $baseQuery()->where('status', 'inactive')->count(),
            'incomplete'    => $baseQuery()->incomplete()->count(),
        ];

        $mikrotikDevices = MikrotikDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'host', 'reseller_id']);

        // Data teknis ONU (OLT & Signal) untuk mode "Technical" di tabel pelanggan ISP.
        // Diambil dari OnuData (pin mysql/shared) yang tertaut via olt_device_id+port+onu_id.
        $onuTech = [];
        $linkedCust = $customers->filter(fn($c) => $c->olt_device_id && $c->olt_port !== null && $c->olt_ont_id !== null);
        if ($linkedCust->isNotEmpty()) {
            $deviceIds = $linkedCust->pluck('olt_device_id')->unique()->values()->all();
            $oltNames  = OltDevice::whereIn('id', $deviceIds)->pluck('name', 'id');
            $onus = \App\Models\OnuData::whereIn('olt_device_id', $deviceIds)
                ->get(['olt_device_id', 'port', 'onu_id', 'rx_power'])
                ->keyBy(fn($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);
            foreach ($linkedCust as $c) {
                $onu = $onus->get($c->olt_device_id . '|' . $c->olt_port . '|' . $c->olt_ont_id);
                $onuTech[$c->id] = [
                    'olt'  => $oltNames[$c->olt_device_id] ?? ('OLT#' . $c->olt_device_id),
                    'port' => $c->olt_port . ':' . $c->olt_ont_id,
                    'rx'   => $onu?->rx_power,
                ];
            }
        }

        // NAS (RADIUS) untuk mode "Technical" SENGAJA tidak diambil di sini lagi.
        // Dulu setiap pembukaan halaman memanggil RadiusService::nasMap() → query
        // `radacct` ke host RADIUS remote. Saat host itu tak terjangkau, PDO menunggu
        // timeout koneksi (~3 dtk) sebelum halaman dirender, padahal kolom NAS hanya
        // tampil di mode Technical. Sekarang dimuat on-demand lewat tombol
        // "Cek Online" (lihat activePppoe()), yang hanya mengirim username pelanggan
        // yang sedang tampil di halaman/filter ini.
        $nasInfo = [];

        // VLAN untuk edit massal (dropdown searchable) — hanya VLAN ISP (bukan reseller).
        $vlans = \App\Models\Vlan::whereNull('reseller_id')->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);

        return view('customers.index', compact('customers', 'zones', 'packages', 'regionals', 'stats', 'allAddons', 'mikrotikDevices', 'onuTech', 'nasInfo', 'vlans') + [
            'includeReseller' => $includeReseller,
        ]);
    }

    /**
     * Export Excel daftar pelanggan ISP sesuai filter aktif di halaman index
     * (search, regional, zona, paket, status, data belum lengkap, include_reseller).
     */
    public function export(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $includeReseller = (bool) $request->input('include_reseller', false);
        $sz = safe_zone_ids();

        $q = Customer::query()->with(['package', 'zone', 'reseller']);
        if (!$includeReseller) $q->whereNull('reseller_id');
        if ($sz !== null) $q->whereIn('zone_id', $sz);
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q); // MULTI CABANG

        if ($search = $request->search) {
            $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%");
                $numOnly = preg_replace('/\D/', '', $search);
                if (strlen($numOnly) >= 5) {
                    foreach (Customer::phoneVariants($numOnly) as $v) {
                        $q->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                    }
                }
            });
        }
        if ($request->regional_id) $q->where('regional_id', $request->regional_id);
        if ($request->zone_id)     $q->where('zone_id', $request->zone_id);
        if ($request->package_id)  $q->where('package_id', $request->package_id);
        if ($request->filled('incomplete')) $q->incomplete($request->input('incomplete'));
        self::applyDashboardFilters($q, $request);
        if ($request->status === 'isolir') {
            $q->where('service_status', 'isolir');
        } elseif ($request->status) {
            $q->where('status', $request->status);
        }
        $q->latest();

        $total = (clone $q)->count();
        $fileName = 'pelanggan-' . now()->format('Ymd-Hi') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\CustomerExport($q, 'Daftar Pelanggan', false, $total),
            $fileName
        );
    }

    /**
     * Endpoint polling untuk grafik traffic PPPoE.
     * Mengembalikan rx-bits-per-second & tx-bits-per-second untuk interface
     * dynamic PPPoE pelanggan (<pppoe-{username}>) dari MikroTik yang terhubung.
     *
     * Selalu return JSON walaupun ada exception, agar JS frontend tidak salah
     * parse HTML error page sebagai "Gagal hubungi server".
     */
    public function pppoeTraffic(Customer $customer)
    {
        try {
            if (!$customer->pppoe_username) {
                return response()->json(['online' => false, 'rx_bps' => 0, 'tx_bps' => 0]);
            }

            // Cache 8 dtk: banyak viewer/poll pelanggan yang sama berbagi 1 login ke router
            // → cegah flood login yang bikin MikroTik overload. Traffik ~real-time cukup.
            $payload = \Cache::remember("pppoe_traffic_{$customer->id}", 8, function () use ($customer) {
                $service = new MikrotikService();

                // Daftar kandidat router untuk dicoba (urut).
                $candidates = collect();

                // Mode RADIUS: pelanggan use_radius ATAU device-nya use_radius → traffic diambil
                // dari MikroTik NAS yang mem-terminate sesi, login pakai kredensial di tabel `nas`.
                $customer->loadMissing('mikrotikDevice');
                $isRadius = ($customer->use_radius ?? false)
                         || ($customer->mikrotikDevice && $customer->mikrotikDevice->use_radius);
                if ($isRadius) {
                    try {
                        $radius = app(\App\Services\RadiusService::class);
                        if ($radius->enabled()) {
                            $sessions = $radius->userSessions($customer->pppoe_username);
                            $nasIp    = $sessions[0]['nas'] ?? $radius->lastNasIp($customer->pppoe_username);
                            $nasDev   = $nasIp ? $radius->nasApiDevice($nasIp) : null;  // kredensial API dari tabel nas
                            if ($nasDev) $candidates->push($nasDev);
                        }
                    } catch (\Throwable $e) {
                        \Log::warning('pppoeTraffic RADIUS NAS resolve: ' . $e->getMessage());
                    }
                }

                // Fallback / mode non-RADIUS: device pelanggan, atau semua router aktif.
                $candidates = $candidates->merge(
                    $customer->mikrotik_device_id
                        ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
                        : MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->get()
                );

                foreach ($candidates as $device) {
                    try {
                        if (!$service->connect($device)) continue;
                        $ifName = $service->findPppoeInterfaceName($customer->pppoe_username);
                        if (!$ifName) { $service->disconnect(); continue; }
                        $traffic = $service->getInterfaceTraffic($ifName);
                        $session = $service->getActivePppoeSession($customer->pppoe_username);
                        $service->disconnect();
                        return [
                            'online'     => true,
                            'interface'  => $ifName,
                            'mikrotik'   => $device->name ?? 'NAS',
                            'rx_bps'     => (int) ($traffic['rx-bits-per-second'] ?? 0),
                            'tx_bps'     => (int) ($traffic['tx-bits-per-second'] ?? 0),
                            'session_ip' => $session['address'] ?? null,
                        ];
                    } catch (\Throwable $e) {
                        \Log::warning('pppoeTraffic device error: ' . $e->getMessage(), ['device' => $device->name ?? '?']);
                        try { $service->disconnect(); } catch (\Throwable) {}
                    }
                }
                return ['online' => false, 'rx_bps' => 0, 'tx_bps' => 0];
            });

            return response()->json($payload);
        } catch (\Throwable $e) {
            \Log::error('pppoeTraffic fatal: ' . $e->getMessage(), ['customer_id' => $customer->id]);
            return response()->json([
                'online' => false, 'rx_bps' => 0, 'tx_bps' => 0,
                'error'  => $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Redirect ke IP sesi PPPoE pelanggan via http://. Dipakai tombol "Remote Modem"
     * yang membuka tab baru — server resolve IP saat ini lalu redirect.
     */
    public function remoteModem(Customer $customer)
    {
        if (!$customer->pppoe_username) {
            abort(404, 'Pelanggan tidak memiliki PPPoE username.');
        }

        $service = new MikrotikService();
        $devices = $customer->mikrotik_device_id
            ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
            : MikrotikDevice::where('is_active', true)->get();

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;
                $s = $service->getActivePppoeSession($customer->pppoe_username);
                $service->disconnect();
                if ($s && !empty($s['address'])) {
                    return redirect()->away('http://' . $s['address']);
                }
            } catch (\Throwable) {}
        }

        abort(404, 'Sesi PPPoE pelanggan tidak aktif. Modem tidak bisa diakses.');
    }

    public function pppoeSession(Customer $customer)
    {
        if (!$customer->pppoe_username) {
            return response()->json(['online' => false]);
        }

        $service  = new MikrotikService();
        $devices  = $customer->mikrotik_device_id
            ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
            : MikrotikDevice::where('is_active', true)->get();

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;
                $s      = $service->getActivePppoeSession($customer->pppoe_username);
                $secret = $service->getPppSecretInfo($customer->pppoe_username);
                $service->disconnect();

                // Info dari PPP secret (tersedia online maupun offline).
                // Tampilkan comment UTUH + sisipkan ID pelanggan di depan (kalau belum ada).
                $rawComment = $secret['comment'] ?? null;
                $cid        = trim((string) $customer->customer_id);
                $comment    = $rawComment;
                if ($cid !== '') {
                    // Banding ternormalisasi (buang non-alfanumerik) supaya id ber-dash
                    // yang di router jadi spasi (mis. "PLG-001"→"PLG 001") tetap terdeteksi.
                    $norm = fn($s) => preg_replace('/[^a-z0-9]/i', '', (string) $s);
                    if ($rawComment === null || stripos($norm($rawComment), $norm($cid)) === false) {
                        $comment = $cid . ($rawComment ? ' - ' . $rawComment : '');
                    }
                }

                $secretPayload = [
                    'comment'                => $comment,
                    'last_logged_out'        => $secret['last_logged_out']        ?? null,
                    'last_caller_id'         => $secret['last_caller_id']         ?? null,
                    'last_disconnect_reason' => $secret['last_disconnect_reason'] ?? null,
                ];

                if ($s) {
                    $bytesIn  = (int) ($s['bytes-in']  ?? 0);
                    $bytesOut = (int) ($s['bytes-out'] ?? 0);
                    $mac      = $s['caller-id'] ?? null;   // caller-id PPPoE = MAC ONT/router

                    // Akumulasi pemakaian bulanan (tahan reconnect & reset tiap bulan).
                    $usage = \App\Models\CustomerUsage::accumulate($customer->id, $bytesIn, $bytesOut, [
                        'uptime'     => $s['uptime']  ?? null,
                        'ip_address' => $s['address'] ?? null,
                        'caller_id'  => $mac,
                    ]);

                    // Simpan MAC ke data pelanggan (untuk ditampilkan & dipakai ulang).
                    if (!empty($mac) && $customer->mac_address !== $mac) {
                        $customer->forceFill(['mac_address' => $mac])->saveQuietly();
                    }

                    return response()->json(array_merge([
                        'online'            => true,
                        'address'           => $s['address']   ?? null,
                        'uptime'            => $s['uptime']    ?? null,
                        'caller'            => $mac,
                        'mac'               => $mac,
                        'bytes_in'          => $bytesIn,          // sesi saat ini
                        'bytes_out'         => $bytesOut,         // sesi saat ini
                        'stored_bytes_in'   => $usage->bytes_in,  // akumulasi bulan ini
                        'stored_bytes_out'  => $usage->bytes_out, // akumulasi bulan ini
                    ], $secretPayload));
                }

                // Tidak ada sesi aktif → offline, tapi tetap kirim info secret bila ada.
                if ($secret) {
                    return response()->json(array_merge(['online' => false], $secretPayload));
                }
            } catch (\Throwable) {}
        }

        return response()->json(['online' => false]);
    }

    /**
     * Ping pelanggan via MikroTik. Ambil IP dari sesi PPPoE aktif (dari /ppp/active/print),
     * lalu kirim /ping address={ip} count=4 ke MikroTik yang sama.
     */
    public function pingCustomer(Customer $customer)
    {
        $isStatic = $customer->connection_type === 'static'
                 || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        if (!$isStatic && !$customer->pppoe_username) {
            return response()->json(['success' => false, 'message' => 'Pelanggan tidak punya PPPoE username atau IP statis.'], 422);
        }
        if ($isStatic && !$customer->ip_address) {
            return response()->json(['success' => false, 'message' => 'Pelanggan static tapi IP address belum diatur.'], 422);
        }

        $service = new MikrotikService();
        $devices = $customer->mikrotik_device_id
            ? MikrotikDevice::where('id', $customer->mikrotik_device_id)->where('is_active', true)->get()
            : MikrotikDevice::where('is_active', true)->get();

        if ($devices->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada perangkat MikroTik aktif.'], 422);
        }

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;

                if ($isStatic) {
                    // Ping langsung ke IP statis pelanggan
                    $ip = $customer->ip_address;
                    $result = $service->ping($ip, 4);
                    $service->disconnect();
                    $result['ip']         = $ip;
                    $result['mikrotik']   = $device->name;
                    $result['pppoe_user'] = $customer->customer_id ?: $customer->name;
                    return response()->json($result);
                }

                $session = $service->getActivePppoeSession($customer->pppoe_username);
                $ip = $session['address'] ?? null;
                if (!$ip) {
                    $service->disconnect();
                    continue; // tidak ada sesi aktif di device ini, coba next
                }
                $result = $service->ping($ip, 4);
                $service->disconnect();

                $result['ip']          = $ip;
                $result['mikrotik']    = $device->name;
                $result['pppoe_user']  = $customer->pppoe_username;
                return response()->json($result);
            } catch (\Throwable $e) {
                try { $service->disconnect(); } catch (\Throwable) {}
            }
        }

        return response()->json([
            'success' => false,
            'message' => $isStatic
                ? 'Tidak bisa konek ke MikroTik untuk ping IP static.'
                : 'Pelanggan sedang offline atau tidak ada sesi PPPoE aktif.',
        ]);
    }

    /**
     * Reboot ONU via Telnet: kirim `reboot` di mode `pon-onu-mng gpon-onu_{port}:{ontId}`.
     */
    public function onuReboot(Customer $customer)
    {
        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['success' => false, 'message' => 'Port atau ONU ID belum diisi'], 422);
        }
        if (!$customer->olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Pelanggan belum di-assign ke OLT device'], 422);
        }

        $olt = OltDevice::find($customer->olt_device_id);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT device tidak ditemukan'], 404);
        }

        // Telnet diperlukan untuk perintah `reboot`
        $telnetDev = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc = new OltService();
        if (!$svc->connect($telnetDev)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal koneksi Telnet ke OLT: ' . ($svc->getLastError() ?: 'unknown error'),
            ]);
        }

        $result = $svc->rebootOnu($customer->olt_port, $customer->olt_ont_id);
        $svc->disconnect();

        // Bersihkan cache ONU detail supaya next refresh ambil status terbaru
        Cache::forget('onu_detail_' . $customer->id . '_' . md5($customer->olt_port . '|' . $customer->olt_ont_id));

        return response()->json($result);
    }

    /**
     * Push konfigurasi ACS TR-069 ke ONT via OLT CLI.
     */
    public function onuPushAcs(Request $request, Customer $customer)
    {
        $request->validate([
            'acs_url'         => 'required|url|max:255',
            'acs_username'    => 'nullable|string|max:100',
            'acs_password'    => 'nullable|string|max:100',
            'inform_interval' => 'nullable|integer|min:0|max:86400',
        ]);

        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['success' => false, 'message' => 'Port atau ONU ID belum diisi'], 422);
        }
        if (!$customer->olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Pelanggan belum di-assign ke OLT device'], 422);
        }

        $olt = OltDevice::find($customer->olt_device_id);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT device tidak ditemukan'], 404);
        }

        $telnetDev                  = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc = new OltService();
        if (!$svc->connect($telnetDev)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal koneksi Telnet ke OLT: ' . ($svc->getLastError() ?: 'unknown error'),
            ]);
        }

        $onuIface = "gpon-onu_{$customer->olt_port}:{$customer->olt_ont_id}";
        $acsUrl   = $request->input('acs_url');
        $acsUser  = trim((string) $request->input('acs_username'));
        $acsPass  = trim((string) $request->input('acs_password'));
        $interval = $request->input('inform_interval');
        $log      = [];
        $outputs  = [];

        $svc->sendCommand('configure terminal', 5);
        $log[] = 'configure terminal';

        $svc->sendCommand("pon-onu-mng {$onuIface}", 10);
        $log[] = "pon-onu-mng {$onuIface}";

        // Perintah ACS (sintaks ZTE ZXAN C320):
        //   tr069-mgmt 1 acs {url} validate basic username {user} password {pass}
        // Kredensial (validate basic ...) hanya disertakan bila username diisi.
        $acsCmd = "tr069-mgmt 1 acs {$acsUrl}"
                . ($acsUser !== '' ? " validate basic username {$acsUser} password {$acsPass}" : '');
        $out = $svc->sendCommand($acsCmd, 10);
        $outputs[] = $out;
        $log[] = "{$acsCmd} → " . trim($out);

        // Interval inform (detik) — aktifkan periodic inform ke ACS.
        if ($interval !== null && $interval !== '') {
            $informCmd = "tr069-mgmt 1 periodic-inform enable interval " . (int) $interval;
            $outInform = $svc->sendCommand($informCmd, 10);
            $outputs[] = $outInform;
            $log[] = "{$informCmd} → " . trim($outInform);
        }

        $svc->sendCommand('end', 5);
        $log[] = 'end';

        $svc->sendCommand('wr', 10);
        $log[] = 'wr';

        $svc->disconnect();

        $lower = strtolower(implode("\n", $outputs));
        if (str_contains($lower, 'error') || str_contains($lower, 'invalid') || str_contains($lower, 'fail')) {
            return response()->json([
                'success' => false,
                'message' => 'Perintah ditolak OLT: ' . trim(implode(' | ', array_map('trim', $outputs))),
                'output'  => implode("\n", $log),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => "Konfigurasi ACS berhasil dikirim ke {$onuIface}.",
            'output'  => implode("\n", $log),
        ]);
    }

    /**
     * Cek power ONU via Telnet: kirim `show pon power attenuation gpon-onu_{port}:{ontId}` ke OLT.
     * Output JSON: rx_power, tx_power, attenuation (dBm/dB), plus raw output untuk debug.
     */
    public function onuPower(Customer $customer)
    {
        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['success' => false, 'message' => 'Port atau ONU ID belum diisi'], 422);
        }
        if (!$customer->olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Pelanggan belum di-assign ke OLT device'], 422);
        }

        $olt = OltDevice::find($customer->olt_device_id);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT device tidak ditemukan'], 404);
        }

        // Paksa telnet untuk show pon power (SNMP biasanya tidak expose perintah ini)
        $telnetDev = $olt->replicate(['id']);
        $telnetDev->id              = $olt->id;
        $telnetDev->connection_type = 'telnet';

        $svc = new OltService();
        if (!$svc->connect($telnetDev)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal koneksi Telnet ke OLT: ' . ($svc->getLastError() ?: 'unknown error'),
            ]);
        }

        $result = $svc->getOnuPowerAttenuation($customer->olt_port, $customer->olt_ont_id);
        $svc->disconnect();

        return response()->json($result);
    }

    public function onuDetail(Request $request, Customer $customer)
    {
        if (!$customer->olt_port || !$customer->olt_ont_id) {
            return response()->json(['error' => 'Port dan ONU ID belum diisi'], 422);
        }

        $cacheKey = 'onu_detail_' . $customer->id . '_' . md5($customer->olt_port . '|' . $customer->olt_ont_id);
        $ttl      = 180; // 3 menit

        // Kembalikan cache jika ada dan bukan force-refresh
        if (!$request->boolean('refresh')) {
            $cached = Cache::get($cacheKey);
            if ($cached) {
                return response()->json(array_merge($cached['detail'], [
                    '_cached'    => true,
                    '_cached_at' => $cached['at'],
                ]));
            }
        }

        // Cari OLT: dari pelanggan atau semua device aktif
        $devices = $customer->olt_device_id
            ? OltDevice::where('id', $customer->olt_device_id)->get()
            : OltDevice::where('is_active', true)->get();

        if ($devices->isEmpty()) {
            return response()->json(['error' => 'Tidak ada OLT aktif'], 404);
        }

        // Paksa Telnet — perintah utamanya `show gpon onu detail-info gpon-onu_{port}:{ontId}`
        // (SNMP tidak punya akses ke output detail-info ZTE/Huawei yang sama).
        $service = new OltService();
        $port    = $customer->olt_port;
        $ontId   = $customer->olt_ont_id;

        foreach ($devices as $device) {
            $telnetDev = $device->replicate(['id']);
            $telnetDev->id              = $device->id;
            $telnetDev->connection_type = 'telnet';

            if (!$service->connect($telnetDev)) continue;

            try {
                $detail = $service->getOntDetail($port, $ontId);

                $service->disconnect();

                if (!empty($detail)) {
                    Cache::put($cacheKey, ['detail' => $detail, 'at' => now()->toDateTimeString()], $ttl);
                    return response()->json(array_merge($detail, ['_cached' => false, '_cached_at' => null]));
                }
            } catch (\Throwable $e) {
                $service->disconnect();
            }
        }

        return response()->json(['error' => "ONU {$port}:{$ontId} tidak ditemukan di OLT"], 404);
    }

    public function activePppoe(Request $request)
    {
        $service  = new MikrotikService();
        $online   = [];
        $sessions = [];

        // Optimasi "Cek Online": bila front-end mengirim device_ids (MikroTik yang
        // dipakai pelanggan di halaman/filter ini), HANYA konek ke MikroTik tsb —
        // jauh lebih cepat daripada konek ke semua MikroTik aktif. usernames dipakai
        // untuk memangkas hasil hanya ke pelanggan yang tampil.
        $deviceIds = array_filter((array) $request->input('device_ids', []), 'is_numeric');
        $wanted    = array_filter((array) $request->input('usernames', []));
        $wantedSet = $wanted ? array_flip($wanted) : null;

        // SUMBER STATUS: RADIUS (radacct) bila aktif — satu query lintas semua NAS,
        // tak perlu login tiap MikroTik. Fallback ke MikroTik bila RADIUS off.
        $radius = app(\App\Services\RadiusService::class);
        if ($radius->enabled()) {
            $sessions = $radius->onlineSessions($wanted);
            $online   = array_keys($sessions);
            // Nama NAS per username, dipindah ke sini dari index() supaya query
            // `radacct` hanya dibayar saat user menekan "Cek Online". WAJIB hanya
            // dijalankan bila $wanted terisi: nasMap([]) tidak memasang whereIn
            // username sehingga akan menarik SELURUH tabel radacct.
            $nas = $wanted ? $radius->nasMap($wanted) : [];
            return response()->json([
                'online'   => $online,
                'sessions' => $sessions,
                'nas'      => $nas,
                'source'   => 'radius',
            ]);
        }

        $devices = MikrotikDevice::where('is_active', true)
            ->when(!empty($deviceIds), fn ($q) => $q->whereIn('id', array_map('intval', $deviceIds)))
            ->get();

        foreach ($devices as $device) {
            try {
                if ($service->connect($device)) {
                    $deviceSessions = $service->getActiveSessions();
                    foreach ($deviceSessions as $s) {
                        if (empty($s['name'])) continue;
                        $username = $s['name'];
                        // Lewati sesi yang bukan milik pelanggan di halaman ini.
                        if ($wantedSet !== null && !isset($wantedSet[$username])) continue;
                        if (!in_array($username, $online)) $online[] = $username;
                        $sessions[$username] = [
                            'address' => $s['address']    ?? null,
                            'uptime'  => $s['uptime']     ?? null,
                            'caller'  => $s['caller-id']  ?? null,
                        ];
                    }
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }

        // Jalur fallback MikroTik: tidak ada data NAS: kirim map kosong supaya
        // bentuk respons tetap sama bagi front-end.
        return response()->json(['online' => $online, 'sessions' => $sessions, 'nas' => []]);
    }

    public function create(Request $request)
    {
        // Admin bisa pilih: pelanggan utama (reseller=null) atau pelanggan reseller tertentu.
        // Load SEMUA paket (admin + reseller) + reseller list untuk dropdown.
        // Exclude paket yang di-hidden admin — tidak bisa dipilih untuk pelanggan baru.
        $packages   = Package::selectable()->orderBy('reseller_id')->orderBy('price')
                        ->get(['id', 'name', 'price', 'reseller_id', 'regional_id', 'billing_cycle', 'speed_limit', 'mikrotik_profile']);
        $resellers  = Reseller::active()->safeMode()->orderBy('name')->get(['id', 'name']);
        // Map reseller_id → daftar package_id miliknya (untuk filter dropdown via JS)
        $packagePivotMap = \DB::table('reseller_packages')->get(['reseller_id', 'package_id'])
            ->groupBy('reseller_id')->map(fn($g) => $g->pluck('package_id')->all())->all();

        $zones      = Zone::active()->safeMode()->orderBy('name')->get();
        $regionals  = \App\Models\Regional::active()->orderBy('name')->get();
        $oltDevices = OltDevice::active()->orderBy('name')->get(['id','name','device_type']);
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->orderBy('name')->get();
        $prospectData    = session('prospect_data', []);
        // Pakai ID yang sudah di-generate saat approve — jangan generate ulang agar tetap sinkron
        $generatedId     = !empty($prospectData['suggested_customer_id'])
                           ? $prospectData['suggested_customer_id']
                           : Customer::generateId();
        $pppoe           = Customer::generatePppoe($generatedId);
        $odps            = Odp::with('zone')->withCount('customers')->where('is_active', true)->orderBy('name')->get();
        $vlans           = \App\Models\Vlan::orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $addons     = \App\Models\Addon::active()->orderBy('sort_order')->orderBy('name')->get();
        $addonsList = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();
        // Daftar user untuk saran kolom Sales (boleh dipilih atau diketik manual)
        $salesUsers = \App\Models\User::orderBy('name')->get(['id', 'name'])->values();
        return view('customers.create', compact(
            'packages', 'resellers', 'packagePivotMap',
            'zones', 'regionals', 'oltDevices', 'mikrotikDevices', 'pppoe', 'generatedId',
            'odps', 'vlans', 'prospectData', 'addons', 'addonsList', 'salesUsers'
        ));
    }

    /**
     * Form tambah pelanggan untuk reseller tertentu (?reseller_id=N).
     * Halaman terpisah dari tambah pelanggan ISP. Semua dropdown (paket, zona,
     * mikrotik, VLAN, addons, OLT, ODP) di-scope HANYA milik reseller terpilih.
     */
    public function createForReseller(Request $request)
    {
        $reseller = Reseller::findOrFail($request->query('reseller_id'));
        $lockedReseller = $reseller;

        // Paket yang ditawarkan reseller: paket official admin (is_official) + paket milik reseller.
        // Exclude paket yang di-hidden admin (tidak bisa dipilih untuk pelanggan baru).
        $officialPackages = Package::whereNull('reseller_id')->where('is_official', true)->where('is_active', true)->where('is_hidden', false)->get();
        $ownPackages      = Package::where('reseller_id', $reseller->id)->where('is_active', true)->where('is_hidden', false)->get();
        $packages         = $officialPackages->merge($ownPackages)->unique('id')->sortBy('price')->values();

        // Resource lain di-scope ke reseller terpilih.
        $zones           = Zone::where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get();
        $oltDevices      = OltDevice::where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);
        $mikrotikDevices = MikrotikDevice::where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get();
        $odps            = Odp::with('zone')->withCount('customers')
                            ->where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get();
        $vlans           = \App\Models\Vlan::where('reseller_id', $reseller->id)->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $addons          = \App\Models\Addon::active()->where('reseller_id', $reseller->id)->orderBy('sort_order')->orderBy('name')->get();

        $resellers       = collect();
        $packagePivotMap = [];
        $prospectData    = ['reseller_id' => $reseller->id];
        $generatedId     = Customer::generateId();
        $pppoe           = Customer::generatePppoe($generatedId, $reseller->id);
        $addonsList      = $addons->map(fn ($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();

        return view('kemitraan.customer-create', compact(
            'lockedReseller', 'packages', 'resellers', 'packagePivotMap',
            'zones', 'oltDevices', 'mikrotikDevices', 'pppoe', 'generatedId',
            'odps', 'vlans', 'prospectData', 'addons', 'addonsList'
        ));
    }

    public function store(Request $request)
    {
        // Normalisasi: empty string "" → null untuk field integer nullable
        // (Laravel validator nullable lulus, tapi MySQL tolak '' di kolom int).
        if ($request->input('vlan') === '') $request->merge(['vlan' => null]);

        // Admin boleh assign reseller_id (opsional). Kosongkan jadi NULL untuk pelanggan utama.
        $data = $request->validate([
            'customer_id'          => ['nullable', 'string', 'max:30', new \App\Rules\UniqueAcrossCompanies('customers', 'customer_id')],
            // Nama boleh SAMA selama nomor HP (whatsapp) berbeda ATAU reseller berbeda.
            // Baru bentrok bila nama + whatsapp + reseller sama (kemungkinan orang yang sama).
            'name'                 => ['required', 'string', 'max:150', new \App\Rules\UniqueAcrossCompanies('customers', 'name', caseInsensitive: true, scope: ['reseller_id' => $request->input('reseller_id') ? (int) $request->input('reseller_id') : null], alsoMatch: ['whatsapp' => Customer::normalizePhoneNumber($request->input('whatsapp', ''))])],
            'email'                => 'nullable|email',
            'whatsapp'             => 'required|string|max:20',
            'id_card'              => 'nullable|string|max:30',
            'address'              => 'required|string',
            'zone_id'              => 'required|exists:zones,id',
            'regional_id'          => 'nullable|exists:regionals,id',
            'reseller_id'          => 'nullable|exists:resellers,id',
            'branch_id'            => 'nullable|exists:branches,id', // MULTI CABANG
            // Sales: boleh pilih user terdaftar (sales_id) ATAU ketik nama manual (sales_name)
            'sales_id'             => 'nullable|exists:users,id',
            'sales_name'           => 'nullable|string|max:150',
            'package_id'           => 'required|exists:packages,id',
            'connection_type'      => 'required|in:pppoe,static',
            // PPPoE username: unik HANYA dalam scope reseller_id yang sama.
            // Reseller lain boleh punya pppoe_username yang sama.
            'pppoe_username'       => ['nullable', 'string', 'required_if:connection_type,pppoe',
                new \App\Rules\UniqueAcrossCompanies('customers', 'pppoe_username',
                    scope: ['reseller_id' => $request->input('reseller_id') ? (int) $request->input('reseller_id') : null]
                ),
            ],
            'pppoe_password'       => 'nullable|string|required_if:connection_type,pppoe',
            // Pakai RADIUS (dari antrian/tiket) ATAU mode RADIUS global → MikroTik tak wajib
            // (pelanggan auth ke RADIUS pusat, tak terkait device).
            'use_radius'           => 'nullable|boolean',
            'mikrotik_device_id'   => ($request->boolean('use_radius') || setting('radius_global_mode', '0') === '1' ? 'nullable' : 'required') . '|exists:mikrotik_devices,id',
            'ip_address'           => 'nullable|ip|required_if:connection_type,static',
            // netmask/gateway/dns opsional untuk static (cukup IP utk Simple Queue MikroTik).
            'netmask'              => 'nullable|string|max:45',
            'gateway'              => 'nullable|string|max:45',
            'dns'                  => 'nullable|string|max:255',
            'odp_id'               => 'nullable|exists:odps,id',
            'olt_device_id'        => 'nullable|exists:olt_devices,id',
            'olt_port'             => 'nullable|string',
            'olt_ont_id'           => 'nullable|string',
            'olt_sn'               => 'nullable|string',
            'modem_sn'             => 'nullable|string|max:100',
            'vlan'                 => 'nullable|integer|min:1|max:4094',
            'status'               => 'required|in:active,inactive,off_sementara',
            'billing_date'         => 'required|integer|min:1|max:28',
            'join_date'            => 'required|date',
            'invoice_due_days'     => 'nullable|integer|min:1|max:60',
            'tax_enabled'          => 'nullable|boolean',
            'notes'                => 'nullable|string',
            'addon_ids'            => 'nullable|array',
            'addon_ids.*'          => 'integer|exists:addons,id',
            'latitude'             => 'nullable|numeric|between:-90,90',
            'longitude'            => 'nullable|numeric|between:-180,180',
            'maps_url'             => 'nullable|string|max:2048',
            'ktp_photo'            => 'nullable|image|max:10240',
            'photo_house'          => 'nullable|image|max:5120',
        ], [
            'whatsapp.required'          => 'No. WhatsApp wajib diisi.',
            'zone_id.required'           => 'Zona wajib dipilih.',
            'mikrotik_device_id.required'=> 'Perangkat Mikrotik wajib dipilih.',
            'pppoe_username.required_if' => 'PPPoE Username wajib diisi untuk tipe koneksi PPPoE.',
            'pppoe_password.required_if' => 'PPPoE Password wajib diisi untuk tipe koneksi PPPoE.',
            'ip_address.required_if'     => 'IP Address wajib diisi untuk tipe koneksi IP Static.',
            'ip_address.ip'              => 'Format IP Address tidak valid.',
            'netmask.required_if'        => 'Subnet/Netmask wajib diisi untuk tipe koneksi IP Static.',
            'gateway.required_if'        => 'Gateway wajib diisi untuk tipe koneksi IP Static.',
            'dns.required_if'            => 'DNS wajib diisi untuk tipe koneksi IP Static.',
        ]);

        // Bersihkan field yang tidak relevan dengan tipe koneksi terpilih
        if ($data['connection_type'] === 'pppoe') {
            $data['ip_address'] = null;
            $data['netmask']    = null;
            $data['gateway']    = null;
            $data['dns']        = null;
        } else {
            $data['pppoe_username'] = null;
            $data['pppoe_password'] = null;
        }

        // Normalisasi tax_enabled & invoice_due_days
        $data['tax_enabled']      = (bool) ($data['tax_enabled'] ?? false);
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;

        // Regional hanya berlaku untuk pelanggan ISP. Pelanggan milik reseller
        // tidak memakai regional — paksa null walau request menyertakan regional_id.
        if (!empty($data['reseller_id'])) {
            $data['regional_id'] = null;
        }

        // Pastikan regional pelanggan ISP konsisten dengan regional paket.
        if ($err = $this->reconcilePackageRegional($data, !empty($data['reseller_id']))) {
            return back()->withInput()->withErrors(['package_id' => $err]);
        }

        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = $this->normalizePhone($data['whatsapp']);
        }

        unset($data['ktp_photo']);
        if ($request->hasFile('ktp_photo')) {
            $data['ktp_photo'] = $this->compressAndStoreKtp($request->file('ktp_photo'));
        }

        unset($data['photo_house']);
        if ($request->hasFile('photo_house')) {
            $data['photo_house'] = $this->storeUpload($request->file('photo_house'), 'customers/field-photos');
        }

        // Sales: bila memilih user terdaftar → simpan via relasi (sales_id), kosongkan teks manual.
        // Bila tidak ada di daftar → simpan nama yang diketik ke sales_name saja.
        if (!empty($data['sales_id'])) {
            $data['sales_name'] = null;
        } else {
            $data['sales_id']   = null;
            $data['sales_name'] = trim($data['sales_name'] ?? '') ?: null;
        }

        // Pakai RADIUS → tak terkait MikroTik: kosongkan device & simpan flag.
        $data['use_radius'] = $request->boolean('use_radius');
        if ($data['use_radius']) $data['mikrotik_device_id'] = null;

        $data['customer_id'] = !empty($data['customer_id']) ? $data['customer_id'] : Customer::generateId();
        $data['created_by']  = auth()->id();

        // Tangkap error tak terduga (mis. gagal simpan DB, DB reseller) agar tidak
        // "gagal senyap" tanpa pesan apa pun bagi admin.
        try {
            $customer = Customer::create($data);
        } catch (\Throwable $e) {
            \App\Services\ActivityLogger::logError('Gagal menambah pelanggan reseller', [
                'error'       => $e->getMessage(),
                'reseller_id' => $data['reseller_id'] ?? null,
            ]);
            return back()->withInput()
                ->with('error', 'Gagal menyimpan pelanggan: ' . $e->getMessage());
        }

        // Sinkronkan ke Mikrotik sesuai mode koneksi
        $mikrotikMsg = '';
        if ($customer->status === 'active') {
            $customer->load(['package', 'mikrotikDevice']);
            $device     = $customer->mikrotikDevice;
            $deviceName = $device?->name ?? 'Mikrotik';

            if ($customer->pppoe_username && $customer->pppoe_password) {
                $profile = $customer->package?->mikrotik_profile ?? 'default';
                $added   = $this->mikrotikAddUser($customer->pppoe_username, $customer->pppoe_password, $profile, $device, $this->pppComment($customer), $customer->reseller_id);
                $mikrotikMsg = $added
                    ? " User PPPoE \"{$customer->pppoe_username}\" dibuat di {$deviceName}."
                    : " Gagal membuat PPPoE di {$deviceName} (periksa koneksi Mikrotik).";
            } elseif ($customer->ip_address) {
                $queued = $this->mikrotikSyncSimpleQueue($customer, $device);
                $mikrotikMsg = $queued
                    ? " Simple queue untuk IP {$customer->ip_address} dibuat sesuai paket di {$deviceName}."
                    : " Gagal membuat simple queue di {$deviceName} (periksa koneksi Mikrotik).";
            }
        }

        return redirect()->route($this->showRouteFor($customer), $customer)
            ->with('success', "Pelanggan {$customer->name} berhasil ditambahkan dengan ID {$customer->customer_id}.{$mikrotikMsg}");
    }

    /**
     * Tentukan route show yang tepat untuk customer:
     * - Customer reseller → 'customers_reseller.show' (highlight menu Pelanggan Reseller)
     * - Customer ISP → 'customers.show' (highlight menu Pelanggan)
     */
    private function showRouteFor(Customer $customer): string
    {
        return $customer->reseller_id ? 'customers_reseller.show' : 'customers.show';
    }

    public function show(Customer $customer)
    {
        $customer->load(['package', 'zone', 'oltDevice', 'odp', 'mikrotikDevice', 'usage', 'reseller']);
        $pointsHistory = $customer->points()->with('invoice')->latest()->take(20)->get();
        $invoices             = $customer->invoices()->with('package')->latest()->limit(12)->get();
        $payments             = $customer->payments()->with('invoice')->latest()->limit(10)->get();
        $oltDevices           = OltDevice::active()->orderBy('name')->get(['id','name','device_type']);
        $mikrotikDevices      = MikrotikDevice::orderBy('name')->get(['id','name','host']);
        $odps                 = Odp::with('zone')->withCount('customers')->orderBy('name')->get();
        // Hanya kategori gudang utama — kategori milik gudang reseller (reseller_id terisi) jangan ikut
        $inventoryCategories  = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get(['id','name']);
        $installationTicket   = \App\Models\Ticket::where('type', 'pemasangan')
                                    ->where('customer_id', $customer->id)
                                    ->with(['technicians', 'prospect'])
                                    ->latest()->first();
        // Riwayat tiket pelanggan (untuk tab "Tiket").
        $tickets              = \App\Models\Ticket::where('customer_id', $customer->id)
                                    ->with(['complaintType', 'repairTypes', 'technicians'])
                                    ->latest()->limit(50)->get();
        $customerAddons = !empty($customer->addon_ids)
            ? \App\Models\Addon::whereIn('id', $customer->addon_ids)->orderBy('sort_order')->orderBy('name')->get()
            : collect();
        // Lookup nama VLAN dari tabel `vlans` untuk display "100 — Internet"
        $vlans = \App\Models\Vlan::orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $vlanName = $customer->vlan
            ? $vlans->firstWhere('vlan_id', $customer->vlan)?->name
            : null;
        // Saat dibuka via /customers_reseller/{id}, tampilkan breadcrumb "Pelanggan Reseller".
        $kemitraanMode = request()->routeIs('customers_reseller.*');
        // Daftar teknisi utk opsi "ambil dari stok teknisi" pada modal Tambah Barang.
        // Pelanggan ISP → teknisi ISP; pelanggan reseller → teknisi mitra reseller tsb.
        $technicians = \App\Models\User::assignableTeknisi(['id', 'name'], $customer->reseller_id ? (int) $customer->reseller_id : null);

        // Snapshot data RADIUS pelanggan (card "Radius" di tab Data Teknis). Diambil bila
        // RADIUS aktif & pelanggan PPPoE (admin & reseller — reseller kini pakai RADIUS);
        // aman bila server mati.
        $radius = app(\App\Services\RadiusService::class);
        $radiusSnapshot = ($radius->enabled() && !empty($customer->pppoe_username))
            ? $radius->customerSnapshot($customer->pppoe_username)
            : null;

        // Riwayat redaman 1 bulan terakhir (rekaman tgl 1,5,10,15,20,25). Aman bila
        // tabel belum di-migrate → koleksi kosong, halaman tetap terbuka.
        try {
            $rxHistory = \App\Models\CustomerRxHistory::on($customer->getConnectionName())
                ->where('customer_id', $customer->id)
                ->where('recorded_on', '>=', now()->subMonth()->toDateString())
                ->orderBy('recorded_on')
                ->get();
        } catch (\Throwable $e) {
            $rxHistory = collect();
        }

        return view('customers.show', compact('customer', 'invoices', 'payments', 'oltDevices', 'mikrotikDevices', 'odps', 'inventoryCategories', 'installationTicket', 'pointsHistory', 'customerAddons', 'vlanName', 'vlans', 'kemitraanMode', 'tickets', 'technicians', 'radiusSnapshot', 'rxHistory'));
    }

    /**
     * AJAX tombol "Update Sesi" di kartu Radius detail pelanggan: cek status online
     * & sesi terbaru dari server RADIUS (radacct). Mengembalikan JSON terformat.
     */
    /**
     * AJAX tombol "Reconnect" di kartu Radius: putus paksa sesi PPPoE aktif pelanggan
     * (lewat API NAS/MikroTik) agar CPE redial & pakai profil terbaru. Admin PPPoE only.
     */
    public function radiusReconnect(Customer $customer)
    {
        $radius = app(\App\Services\RadiusService::class);
        if (!$radius->enabled() || empty($customer->pppoe_username)) {
            return response()->json(['ok' => false, 'message' => 'RADIUS tidak aktif atau bukan PPPoE.']);
        }
        try {
            $kicked = $radius->disconnectUser($customer->pppoe_username, $customer);
            return response()->json([
                'ok' => true, 'kicked' => $kicked,
                'message' => $kicked > 0
                    ? "Sesi diputus ({$kicked}). Pelanggan akan tersambung ulang otomatis."
                    : 'Tidak ada sesi aktif untuk diputus (pelanggan mungkin sedang offline).',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Gagal memutus sesi: ' . $e->getMessage()]);
        }
    }

    public function radiusSession(Customer $customer)
    {
        $radius = app(\App\Services\RadiusService::class);
        if (!$radius->enabled() || empty($customer->pppoe_username)) {
            return response()->json([
                'ok' => false, 'online' => false, 'session' => null,
                'message' => 'Integrasi RADIUS tidak aktif atau bukan PPPoE.',
            ]);
        }

        $snap = $radius->customerSnapshot($customer->pppoe_username);
        $sess = $snap['session'] ?? null;

        $fmtBytes = function ($b) {
            $b = (float) $b; if ($b <= 0) return '0 B';
            $u = ['B', 'KB', 'MB', 'GB', 'TB']; $i = 0;
            while ($b >= 1024 && $i < count($u) - 1) { $b /= 1024; $i++; }
            return round($b, $i ? 2 : 0) . ' ' . $u[$i];
        };
        $fmtDur = function ($s) {
            $s = (int) $s; if ($s <= 0) return '—';
            $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600); $m = intdiv($s % 3600, 60); $sec = $s % 60;
            $o = []; if ($d) $o[] = $d . 'h'; if ($h) $o[] = $h . 'j'; if ($m) $o[] = $m . 'm'; if (!$d && !$h) $o[] = $sec . 'd';
            return implode(' ', $o);
        };

        $session = null;
        if ($sess) {
            $dur = ($sess->acctsessiontime ?? 0) > 0
                ? (int) $sess->acctsessiontime
                : max(0, \Carbon\Carbon::parse($sess->acctstarttime)->diffInSeconds(now()));
            $session = [
                'ip'       => $sess->framedipaddress ?: '—',
                'mac'      => $sess->callingstationid ?: '—',
                'start'    => $sess->acctstarttime ? \Carbon\Carbon::parse($sess->acctstarttime)->format('d/m/Y H:i') : '—',
                'duration' => $fmtDur($dur),
                'download' => $fmtBytes($sess->acctoutputoctets ?? 0),
                'upload'   => $fmtBytes($sess->acctinputoctets ?? 0),
                'protocol' => $sess->framedprotocol ?: '—',
                'called'   => $sess->calledstationid ?: '—',
            ];
        }

        return response()->json([
            'ok'      => (bool) ($snap['ok'] ?? false),
            'online'  => (bool) ($snap['online'] ?? false),
            'message' => $snap['message'] ?? '',
            'session' => $session,
        ]);
    }

    public function updateTechnical(Request $request, Customer $customer)
    {
        $request->validate([
            'connection_type'   => 'nullable|in:pppoe,static',
            // PPPoE username unik per-reseller (pakai pivot reseller_id customer ini, atau request override)
            'pppoe_username'    => ['nullable', 'string', 'max:100',
                \Illuminate\Validation\Rule::unique('customers', 'pppoe_username')
                    ->ignore($customer->id)
                    ->where(fn($q) => $customer->reseller_id ? $q->where('reseller_id', $customer->reseller_id) : $q->whereNull('reseller_id')),
            ],
            'pppoe_password'    => 'nullable|string|max:100',
            'mikrotik_device_id'=> 'nullable|exists:mikrotik_devices,id',
            'use_radius'        => 'nullable|boolean',
            'ip_address'        => 'nullable|ip',
            'netmask'           => 'nullable|string|max:45',
            'gateway'           => 'nullable|string|max:45',
            'dns'               => 'nullable|string|max:255',
            'vlan'              => 'nullable|integer|min:1|max:4094',
            'odp_id'            => 'nullable|exists:odps,id',
            'olt_device_id'     => 'nullable|exists:olt_devices,id',
            'olt_port'          => 'nullable|string|max:50',
            'olt_ont_id'        => 'nullable|string|max:50',
            'olt_sn'            => 'nullable|string|max:100',
            'modem_sn'          => 'nullable|string|max:100',
        ]);

        $oldIp        = $customer->ip_address;
        $oldUsername  = $customer->pppoe_username;
        $oldPassword  = $customer->pppoe_password;
        $oldDeviceId  = $customer->mikrotik_device_id;
        $isNowStatic  = $request->input('connection_type') === 'static';

        $payload = $request->only([
            'connection_type', 'pppoe_username', 'pppoe_password', 'mikrotik_device_id',
            'ip_address', 'netmask', 'gateway', 'dns', 'vlan',
            'odp_id', 'olt_device_id', 'olt_port', 'olt_ont_id', 'olt_sn', 'modem_sn',
        ]);

        // Pakai RADIUS → tak terkait MikroTik: kosongkan device & simpan flag.
        $payload['use_radius'] = $request->boolean('use_radius');
        if ($payload['use_radius']) $payload['mikrotik_device_id'] = null;

        // Saat ganti ke static: bersihkan kredensial PPPoE supaya tidak ambigu
        if ($isNowStatic) {
            $payload['pppoe_username'] = null;
            $payload['pppoe_password'] = null;
        }

        $customer->update($payload);
        $customer->refresh()->load(['mikrotikDevice', 'package']);

        $syncMsg = '';

        // Auto-sync ke MikroTik untuk Static IP — upsert Simple Queue dengan IP + limit paket
        if ($isNowStatic && $customer->mikrotik_device_id && $customer->ip_address) {
            try {
                $svc = new MikrotikService();
                if ($customer->mikrotikDevice && $svc->connect($customer->mikrotikDevice)) {
                    $pkg       = $customer->package;
                    $qd        = \App\Services\MikrotikService::buildQueueDataForPackage($pkg);
                    $maxLimit  = $qd['max_limit'];
                    $queueName = $customer->customer_id ?: ('static-' . $customer->id);

                    // Kalau IP berubah, hapus queue lama dulu agar tidak duplikat di alamat lama
                    if ($oldIp && $oldIp !== $customer->ip_address) {
                        $svc->deleteSimpleQueue($queueName);
                    }
                    $ok = $svc->upsertSimpleQueue($queueName, $customer->ip_address, $maxLimit, $customer->name . ' · ' . ($pkg?->name ?? ''), $qd['opts']);
                    $svc->disconnect();
                    $syncMsg = $ok
                        ? " Simple Queue MikroTik diperbarui (IP {$customer->ip_address}, limit {$maxLimit})."
                        : " Peringatan: gagal sync Simple Queue ke MikroTik.";
                }
            } catch (\Throwable $e) {
                \Log::warning('updateTechnical sync MikroTik gagal: ' . $e->getMessage());
            }
        }

        // Auto-sync PPPoE ke MikroTik — push/update secret (password & profile) ke /ppp/secret.
        // Tanpa ini, ganti password PPPoE dari portal admin hanya tersimpan di DB dan tidak pernah
        // sampai ke router, sehingga pelanggan tetap memakai password lama. Berlaku untuk pelanggan
        // milik ISP maupun reseller (endpoint admin ini dipakai keduanya).
        if (!$isNowStatic) {
            $syncMsg .= $this->syncPppoeCredentialChange($customer, $oldUsername, $oldPassword, $oldDeviceId);
        }

        return back()->with('success', 'Data lapangan pelanggan berhasil diperbarui.' . $syncMsg);
    }

    /**
     * Tulis ulang (force push) konfigurasi koneksi pelanggan ke MikroTik.
     * Dipanggil dari tombol "Sync MikroTik" di detail pelanggan (ISP & reseller).
     * - PPPoE : overwrite /ppp/secret dengan username, password, & profile saat ini di DB.
     * - Static: upsert Simple Queue + address-list sesuai status.
     * Tidak ada deteksi perubahan — selalu menulis ulang state DB ke router, dipakai saat
     * config di MikroTik tidak sinkron dengan database.
     */
    public function pushToMikrotik(Customer $customer)
    {
        if (!$customer->mikrotik_device_id) {
            return back()->with('error', 'Pelanggan belum punya MikroTik device. Set dulu lewat Edit Data Koneksi.');
        }

        $customer->load(['package', 'mikrotikDevice']);
        $device = $customer->mikrotikDevice;
        if (!$device) {
            return back()->with('error', 'MikroTik device tidak ditemukan.');
        }

        $isStatic = $customer->connection_type === 'static'
            || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        try {
            if ($isStatic) {
                if (!$customer->ip_address) {
                    return back()->with('error', 'IP Address belum diisi untuk koneksi static.');
                }
                $ok = $this->mikrotikSyncSimpleQueue($customer, $device);
                if ($ok) {
                    return back()->with('success', "Simple Queue untuk \"{$customer->name}\" berhasil ditulis ulang ke MikroTik {$device->name}.");
                }
                $reason = $this->lastMikrotikError ?: 'cek koneksi router';
                return back()->with('error', "Gagal menulis Simple Queue ke MikroTik {$device->name} — {$reason}.");
            }

            if (!$customer->pppoe_username) {
                return back()->with('error', 'Username PPPoE belum diisi.');
            }

            $isIsolir = $customer->service_status === 'isolir'
                || in_array($customer->status, ['suspended', 'temporarily_off', 'off_sementara'], true);
            $profile  = $isIsolir ? 'ISOLIR' : ($customer->package?->mikrotik_profile ?? 'default');

            $ok = $this->mikrotikAddUser(
                $customer->pppoe_username,
                (string) $customer->pppoe_password,
                $profile,
                $device,
                $this->pppComment($customer),
                $customer->reseller_id
            );

            if ($ok) {
                return back()->with('success', "PPPoE \"{$customer->pppoe_username}\" (profile: {$profile}) berhasil ditulis ulang ke MikroTik {$device->name}.");
            }
            $reason = $this->lastMikrotikError ?: 'cek koneksi router';
            return back()->with('error', "Gagal menulis PPPoE ke MikroTik {$device->name} — {$reason}.");
        } catch (\Throwable $e) {
            \Log::warning('pushToMikrotik gagal cust=' . $customer->id . ': ' . $e->getMessage());
            return back()->with('error', 'Gagal sync ke MikroTik: ' . $e->getMessage());
        }
    }

    /**
     * Upload / replace foto KTP pelanggan. File disimpan di disk private (akses via /secure-file).
     * Dipakai dari tombol upload inline di customer detail.
     */
    public function uploadKtpPhoto(Request $request, Customer $customer)
    {
        $request->validate(['ktp_photo' => 'required|image|max:10240']);

        // Hapus file lama (cek di private & public sebagai legacy fallback)
        if ($customer->ktp_photo) {
            try { \Storage::disk('public')->delete($customer->ktp_photo); } catch (\Throwable) {}
        }

        $path = $this->compressAndStoreKtp($request->file('ktp_photo'));
        $customer->update(['ktp_photo' => $path]);

        return back()->with('success', "Foto KTP {$customer->name} berhasil diperbarui.");
    }

    /**
     * Upload / replace foto rumah pelanggan. Disimpan di disk public agar bisa diakses cepat.
     */
    public function uploadHousePhoto(Request $request, Customer $customer)
    {
        $request->validate(['photo_house' => 'required|image|max:10240']);

        if ($customer->photo_house) {
            try { \Storage::disk('public')->delete($customer->photo_house); } catch (\Throwable) {}
        }

        $path = $this->storeUpload($request->file('photo_house'), 'customers/field-photos');
        $customer->update(['photo_house' => $path]);

        return back()->with('success', "Foto rumah {$customer->name} berhasil diperbarui.");
    }

    public function uploadFieldPhotos(Request $request, Customer $customer)
    {
        $request->validate([
            'photo_house'     => 'nullable|image|max:5120',
            'photo_modem'     => 'nullable|image|max:5120',
            'photo_odp'       => 'nullable|image|max:5120',
            'photo_fo_power'  => 'nullable|image|max:5120',
            'photo_speedtest' => 'nullable|image|max:5120',
        ]);

        $data = [];
        foreach (['photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'] as $field) {
            if ($request->hasFile($field)) {
                if ($customer->$field) \Storage::disk('public')->delete($customer->$field);
                $data[$field] = $this->storeUpload($request->file($field), 'customers/field-photos');
            }
        }

        if (!empty($data)) $customer->update($data);

        return back()->with('success', 'Foto data lapangan berhasil disimpan.');
    }

    public function linkOnt(Request $request, Customer $customer)
    {
        $request->validate([
            'olt_device_id' => 'nullable|exists:olt_devices,id',
            'olt_port'      => 'nullable|string|max:50',
            'olt_ont_id'    => 'nullable|string|max:50',
            'olt_sn'        => 'nullable|string|max:100',
            'modem_sn'      => 'nullable|string|max:100',
        ]);

        // Hapus cache ONU detail lama (sebelum update)
        Cache::forget('onu_detail_' . $customer->id . '_' . md5($customer->olt_port . '|' . $customer->olt_ont_id));

        $data = [
            'olt_device_id' => $request->olt_device_id,
            'olt_port'      => $request->olt_port,
            'olt_ont_id'    => $request->olt_ont_id,
            'olt_sn'        => $request->olt_sn,
        ];
        if ($request->has('modem_sn')) {
            $data['modem_sn'] = $request->modem_sn;
        }

        $customer->update($data);

        return response()->json([
            'success'    => true,
            'olt_name'   => $customer->fresh()->oltDevice?->name,
            'olt_port'   => $request->olt_port,
            'olt_ont_id' => $request->olt_ont_id,
            'olt_sn'     => $request->olt_sn,
            'modem_sn'   => $request->modem_sn,
        ]);
    }

    public function edit(Customer $customer)
    {
        // Exclude hidden, kecuali: (a) paket yang sedang dipakai pelanggan ini, atau
        // (b) paket milik reseller pelanggan ini — paket reseller lazim di-hidden dari daftar
        // admin global, tapi WAJIB tetap bisa dipilih saat edit pelanggan reseller tsb.
        $packages   = Package::active()
                        ->where(function ($q) use ($customer) {
                            $q->where('is_hidden', false)
                              ->orWhere('id', $customer->package_id);
                            if ($customer->reseller_id) {
                                // Paket reseller sendiri + paket official admin (selalu boleh dipilih reseller).
                                $q->orWhere('reseller_id', $customer->reseller_id)
                                  ->orWhere(fn($w) => $w->whereNull('reseller_id')->where('is_official', true));
                            }
                        })
                        ->orderBy('price')->get(['id', 'name', 'price', 'reseller_id', 'regional_id', 'is_official', 'billing_cycle', 'speed_limit', 'mikrotik_profile']);
        $packagePivotMap = \DB::table('reseller_packages')->get(['reseller_id', 'package_id'])
            ->groupBy('reseller_id')->map(fn($g) => $g->pluck('package_id')->all())->all();

        // Pelanggan milik reseller → dropdown teknis (zona, ODP, OLT, Mikrotik, VLAN, addon)
        // dibatasi HANYA ke data milik reseller tsb, mengikuti pola portal admin paket internet.
        // Nilai yang sedang dipakai pelanggan selalu disertakan agar pilihan lama tidak hilang.
        $rid = $customer->reseller_id;
        $zones      = Zone::active()->safeMode()
            ->when($rid, fn($q) => $q->where(fn($w) => $w->where('reseller_id', $rid)->orWhere('id', $customer->zone_id)))
            ->orderBy('name')->get();
        $oltDevices = OltDevice::active()
            ->when($rid, fn($q) => $q->where(fn($w) => $w->where('reseller_id', $rid)->orWhere('id', $customer->olt_device_id)))
            ->orderBy('name')->get(['id','name','device_type']);
        $mikrotikDevices = MikrotikDevice::where('is_active', true)
            ->when($rid, fn($q) => $q->where(fn($w) => $w->where('reseller_id', $rid)->orWhere('id', $customer->mikrotik_device_id)))
            ->orderBy('name')->get();
        $odps       = Odp::with('zone')->withCount('customers')->where('is_active', true)
            ->when($rid, fn($q) => $q->where(fn($w) => $w->where('reseller_id', $rid)->orWhere('id', $customer->odp_id)))
            ->orderBy('name')->get();
        $vlans      = \App\Models\Vlan::query()
            ->when($rid, fn($q) => $q->where(fn($w) => $w->where('reseller_id', $rid)->orWhere('vlan_id', $customer->vlan)))
            ->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $addons     = \App\Models\Addon::active()
            ->when($rid, fn($q) => $q->where('reseller_id', $rid))
            ->orderBy('sort_order')->orderBy('name')->get();
        $addonsList = $addons->map(fn($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();
        // Dibuka via /customers_reseller/{id}/edit → form submit ke rute reseller & breadcrumb "Pelanggan Reseller".
        $kemitraanMode = request()->routeIs('customers_reseller.*') || (bool) $customer->reseller_id;
        $regionals  = \App\Models\Regional::active()->orderBy('name')->get();
        $salesUsers = \App\Models\User::orderBy('name')->get(['id', 'name'])->values();
        return view('customers.edit', compact('customer', 'packages', 'packagePivotMap', 'zones', 'regionals', 'oltDevices', 'mikrotikDevices', 'odps', 'vlans', 'addons', 'addonsList', 'kemitraanMode', 'salesUsers'));
    }

    public function update(Request $request, Customer $customer)
    {
        // Normalisasi: empty string "" → null untuk kolom integer nullable
        if ($request->input('vlan') === '') $request->merge(['vlan' => null]);

        // Scope unik per reseller: nama & pppoe_username boleh sama antar reseller BERBEDA,
        // tapi tetap unik dalam reseller yang sama (NULL = pelanggan ISP). Form edit tidak
        // mengirim reseller_id (reseller tak bisa diubah di sini), jadi pakai milik pelanggan.
        $resellerScope = $request->filled('reseller_id')
            ? (int) $request->input('reseller_id')
            : ($customer->reseller_id ? (int) $customer->reseller_id : null);

        $data = $request->validate([
            // ID Pelanggan boleh diedit HANYA oleh admin ISP (bukan reseller). Unik lintas perusahaan,
            // abaikan diri sendiri. Reseller tak kirim field ini → tetap pakai nilai lama.
            'customer_id'          => ['nullable', 'string', 'max:30', new \App\Rules\UniqueAcrossCompanies('customers', 'customer_id', exceptId: $customer->id)],
            // Nama boleh SAMA selama nomor HP (whatsapp) berbeda ATAU reseller berbeda.
            'name'                 => ['required', 'string', 'max:150', new \App\Rules\UniqueAcrossCompanies('customers', 'name', exceptId: $customer->id, caseInsensitive: true, scope: ['reseller_id' => $resellerScope], alsoMatch: ['whatsapp' => Customer::normalizePhoneNumber($request->input('whatsapp', ''))])],
            'email'                => 'nullable|email',
            'whatsapp'             => 'nullable|string|max:20',
            'id_card'              => 'nullable|string|max:30',
            'address'              => 'required|string',
            'zone_id'              => 'required|exists:zones,id',
            'regional_id'          => 'nullable|exists:regionals,id',
            'reseller_id'          => 'nullable|exists:resellers,id',
            'branch_id'            => 'nullable|exists:branches,id', // MULTI CABANG
            // Sales: boleh pilih user terdaftar (sales_id) ATAU ketik nama manual (sales_name)
            'sales_id'             => 'nullable|exists:users,id',
            'sales_name'           => 'nullable|string|max:150',
            'package_id'           => 'required|exists:packages,id',
            // PPPoE username: unik HANYA dalam scope reseller_id (boleh sama antar reseller berbeda)
            'pppoe_username'       => ['nullable', 'string',
                new \App\Rules\UniqueAcrossCompanies('customers', 'pppoe_username',
                    exceptId: $customer->id,
                    scope: ['reseller_id' => $resellerScope]
                ),
            ],
            'pppoe_password'       => 'nullable|string',
            'mikrotik_device_id'   => 'nullable|exists:mikrotik_devices,id',
            'connection_type'      => 'nullable|in:pppoe,static',
            'ip_address'           => 'nullable|ip|required_if:connection_type,static',
            'netmask'              => 'nullable|string|max:45',
            'gateway'              => 'nullable|string|max:45',
            'dns'                  => 'nullable|string|max:255',
            'odp_id'               => 'nullable|exists:odps,id',
            'olt_device_id'        => 'nullable|exists:olt_devices,id',
            'olt_port'             => 'nullable|string',
            'olt_ont_id'           => 'nullable|string',
            'olt_sn'               => 'nullable|string',
            'modem_sn'             => 'nullable|string|max:100',
            'vlan'                 => 'nullable|integer|min:1|max:4094',
            'status'               => 'required|in:active,inactive,off_sementara',
            'billing_date'         => 'required|integer|min:1|max:28',
            'join_date'            => 'required|date',
            'invoice_due_days'     => 'nullable|integer|min:1|max:60',
            'tax_enabled'          => 'nullable|boolean',
            'notes'                => 'nullable|string',
            'addon_ids'            => 'nullable|array',
            'addon_ids.*'          => 'integer|exists:addons,id',
            'latitude'             => 'nullable|numeric',
            'longitude'            => 'nullable|numeric',
            'maps_url'             => 'nullable|string|max:2048',
            'ktp_photo'            => 'nullable|image|max:10240',
            'photo_house'          => 'nullable|image|max:10240',
            // ─── Diskon Pelanggan (admin only) ────────────────────────────────
            'discount_type'              => 'nullable|in:fixed,percentage',
            'discount_value'             => 'nullable|numeric|min:0',
            'discount_period_from_month' => 'nullable|integer|between:1,12',
            'discount_period_from_year'  => 'nullable|integer|min:2020|max:2100',
            'discount_period_to_month'   => 'nullable|integer|between:1,12',
            'discount_period_to_year'    => 'nullable|integer|min:2020|max:2100',
            'discount_note'              => 'nullable|string|max:255',
        ]);

        $data['addon_ids']   = $request->input('addon_ids', []);

        // ID Pelanggan: hanya boleh diubah untuk pelanggan ISP, dan tak boleh dikosongkan.
        // Untuk pelanggan reseller, buang dari data agar tak berubah.
        if ($customer->reseller_id || empty($data['customer_id'])) {
            unset($data['customer_id']);
        }

        // Regional hanya berlaku untuk pelanggan ISP. Pelanggan milik reseller tidak
        // memakai regional — paksa null & jangan ubah dari nilai existing via request.
        $isReseller = (bool) ($customer->reseller_id || $request->filled('reseller_id'));
        if ($isReseller) {
            $data['regional_id'] = null;
        }

        // Persetujuan Berjenjang (mati = tanpa efek): pindah ke paket LEBIH MURAH lewat edit langsung ditahan;
        // paket tetap yang lama, isian lain tetap disimpan.
        $gHold = [];   // permintaan persetujuan, dikirim tepat sebelum simpan (setelah semua validasi lolos)
        if (\App\Support\Features\Approval\Approval::enabled() && !empty($data['package_id']) && $customer->package_id
            && (int) $data['package_id'] !== (int) $customer->package_id
            && ($gFrom = Package::find($customer->package_id)) && ($gTo = Package::find($data['package_id']))
            && (float) $gTo->price < (float) $gFrom->price
            && \App\Support\Features\Approval\ActionRegistry::needs('package_downgrade', (float) $gFrom->price > 0 ? round(((float) $gFrom->price - (float) $gTo->price) / (float) $gFrom->price * 100, 2) : null)) {
            $data['package_id'] = $customer->package_id;
            $gHold[] = ['package_downgrade', "Pindah paket {$gFrom->name} → {$gTo->name}",
                ['mode' => 'single', 'customer_id' => $customer->id, 'from_package_id' => $gFrom->id, 'to_package_id' => $gTo->id,
                 'sync' => $request->boolean('sync_mikrotik'),
                 'details' => ['Pelanggan' => "{$customer->name} ({$customer->customer_id})",
                     'Paket lama' => $gFrom->name . ' — ' . \App\Support\Features\Approval\ActionRegistry::rp((float) $gFrom->price),
                     'Paket baru' => $gTo->name . ' — ' . \App\Support\Features\Approval\ActionRegistry::rp((float) $gTo->price)]],
                (float) $gFrom->price - (float) $gTo->price];
        }

        // Pastikan regional pelanggan ISP konsisten dengan regional paket.
        if (array_key_exists('package_id', $data)) {
            if ($err = $this->reconcilePackageRegional($data, $isReseller)) {
                return back()->withInput()->withErrors(['package_id' => $err]);
            }
        }

        // Bersihkan field tidak relevan menurut tipe koneksi. Kalau connection_type tidak
        // dikirim, pertahankan nilai existing customer supaya tidak ke-reset.
        $data['connection_type'] = $data['connection_type'] ?? $customer->connection_type;
        if ($data['connection_type'] === 'static') {
            $data['pppoe_username'] = null;
            $data['pppoe_password'] = null;
        } elseif ($data['connection_type'] === 'pppoe') {
            $data['ip_address'] = null;
            $data['netmask']    = null;
            $data['gateway']    = null;
            $data['dns']        = null;
        }

        // Pakai RADIUS → auth ke server RADIUS pusat; kosongkan MikroTik device.
        // (checkbox: tidak tercentang = tak terkirim → boolean() mengembalikan false)
        $data['use_radius'] = $request->boolean('use_radius');
        if ($data['use_radius']) {
            $data['mikrotik_device_id'] = null;
        }

        // Gabung dropdown bulan+tahun jadi tanggal YYYY-MM-01.
        // Kedua field (bulan & tahun) wajib diisi pasangan; kalau salah satu kosong → null.
        $fromM = $data['discount_period_from_month'] ?? null;
        $fromY = $data['discount_period_from_year']  ?? null;
        $toM   = $data['discount_period_to_month']   ?? null;
        $toY   = $data['discount_period_to_year']    ?? null;
        $data['discount_period_from'] = ($fromM && $fromY) ? sprintf('%04d-%02d-01', $fromY, $fromM) : null;
        $data['discount_period_to']   = ($toM   && $toY)   ? sprintf('%04d-%02d-01', $toY,   $toM)   : null;
        unset($data['discount_period_from_month'], $data['discount_period_from_year'],
              $data['discount_period_to_month'],   $data['discount_period_to_year']);

        // Normalisasi diskon: kalau type kosong → reset semua field diskon
        if (empty($data['discount_type']) || empty($data['discount_value'])) {
            $data['discount_type']        = null;
            $data['discount_value']       = null;
            $data['discount_period_from'] = null;
            $data['discount_period_to']   = null;
            $data['discount_note']        = $data['discount_note'] ?? null;
        } else {
            // Validasi nilai persentase 0-100
            if ($data['discount_type'] === 'percentage' && $data['discount_value'] > 100) {
                return back()->withErrors(['discount_value' => 'Persentase diskon maksimum 100%.'])->withInput();
            }
            // Validasi from <= to (kalau keduanya diisi)
            if ($data['discount_period_from'] && $data['discount_period_to']
                && $data['discount_period_from'] > $data['discount_period_to']) {
                return back()->withErrors(['discount_period_to' => 'Bulan akhir harus sama atau setelah bulan mulai.'])->withInput();
            }
        }

        // Persetujuan Berjenjang (mati = tanpa efek): set / naikkan diskon (persen efektif ≥ ambang) ditahan;
        // diskon lama dipertahankan, isian lain tetap disimpan. Menghapus / menurunkan diskon tidak ditahan.
        if (\App\Support\Features\Approval\Approval::enabled()) {
            $gDH    = \App\Support\Features\Approval\Handlers\CustomerDiscountHandler::class;
            $gOldD  = $gDH::snapshot($customer);
            $gNewD  = ['discount_type' => $data['discount_type'] ?: null, 'discount_value' => $data['discount_value'] !== null ? round((float) $data['discount_value'], 2) : null,
                'discount_period_from' => $data['discount_period_from'], 'discount_period_to' => $data['discount_period_to'], 'discount_note' => $data['discount_note'] ?? null];
            $gPrice = (float) (Package::find($data['package_id'] ?? $customer->package_id)?->price ?? 0);
            $gOldE  = $gDH::effectivePercent($gOldD['discount_type'], $gOldD['discount_value'], $gPrice);
            $gNewE  = $gDH::effectivePercent($gNewD['discount_type'], $gNewD['discount_value'], $gPrice);
            $gSame  = fn (array $keys) => collect($keys)->every(fn ($k) => (string) ($gOldD[$k] ?? '') === (string) ($gNewD[$k] ?? ''));
            if ($gNewE > 0 && !$gSame(['discount_type', 'discount_value', 'discount_period_from', 'discount_period_to'])
                && !($gNewE <= $gOldE && $gSame(['discount_period_from', 'discount_period_to']))
                && \App\Support\Features\Approval\ActionRegistry::needs('customer_discount', $gNewE)) {
                $gLabel = fn (array $d) => $d['discount_type'] ? ($d['discount_type'] === 'percentage' ? $d['discount_value'] . '%' : \App\Support\Features\Approval\ActionRegistry::rp((float) $d['discount_value']))
                    . ' (' . ($d['discount_period_from'] ?: '∞') . ' – ' . ($d['discount_period_to'] ?: '∞') . ')' : 'tanpa diskon';
                $gHold[] = ['customer_discount', 'Diskon pelanggan ' . $gLabel($gNewD),
                    ['customer_id' => $customer->id, 'fields' => $gNewD, 'old' => $gOldD,
                     'details' => ['Pelanggan' => "{$customer->name} ({$customer->customer_id})", 'Diskon lama' => $gLabel($gOldD),
                         'Diskon baru' => $gLabel($gNewD), 'Persen efektif' => $gNewE . '%', 'Harga paket' => \App\Support\Features\Approval\ActionRegistry::rp($gPrice),
                         'Catatan' => $gNewD['discount_note']]],
                    $gPrice > 0 ? round($gPrice * $gNewE / 100, 2) : null];
                foreach ($gOldD as $k => $v) $data[$k] = $v;
            }
        }

        // Normalisasi tax_enabled & invoice_due_days
        $data['tax_enabled']      = (bool) ($data['tax_enabled'] ?? false);
        $data['invoice_due_days'] = !empty($data['invoice_due_days']) ? (int) $data['invoice_due_days'] : null;

        if (!empty($data['whatsapp'])) {
            $data['whatsapp'] = $this->normalizePhone($data['whatsapp']);
        }

        unset($data['ktp_photo']);
        if ($request->hasFile('ktp_photo')) {
            if ($customer->ktp_photo) {
                Storage::disk('public')->delete($customer->ktp_photo);
            }
            $data['ktp_photo'] = $this->compressAndStoreKtp($request->file('ktp_photo'));
        }
        if ($request->input('remove_ktp')) {
            if ($customer->ktp_photo) {
                Storage::disk('public')->delete($customer->ktp_photo);
            }
            $data['ktp_photo'] = null;
        }

        // Foto Rumah — pola sama dengan ktp_photo (upload ganti / hapus).
        unset($data['photo_house']);
        if ($request->hasFile('photo_house')) {
            if ($customer->photo_house) {
                Storage::disk('public')->delete($customer->photo_house);
            }
            $data['photo_house'] = $this->storeUpload($request->file('photo_house'), 'customers/field-photos');
        }
        if ($request->input('remove_house')) {
            if ($customer->photo_house) {
                Storage::disk('public')->delete($customer->photo_house);
            }
            $data['photo_house'] = null;
        }

        // Marketing/Sales: bila pilih user terdaftar → simpan via relasi (sales_id),
        // kosongkan teks manual; bila ketik manual → sales_id null + sales_name teks.
        // Di-guard array_key_exists agar tak menimpa saat field tak ikut terkirim.
        if (array_key_exists('sales_id', $data) || array_key_exists('sales_name', $data)) {
            if (!empty($data['sales_id'])) {
                $data['sales_name'] = null;
            } else {
                $data['sales_id']   = null;
                $data['sales_name'] = trim((string) ($data['sales_name'] ?? '')) ?: null;
            }
        }

        $oldStatus    = $customer->status;
        $newStatus    = $data['status'];
        $oldUsername  = $customer->pppoe_username;
        $oldPassword  = $customer->pppoe_password;
        $oldDeviceId  = $customer->mikrotik_device_id;
        $oldPackageId = $customer->package_id;
        $gHoldMsg = '';
        foreach ($gHold as [$gK, $gS, $gP, $gA]) {
            $gHoldMsg .= \App\Support\Features\Approval\ActionRegistry::submit($gK, $customer, $gS, $gP, $gA);
        }
        $customer->update($data);

        // Sinkron ke MikroTik HANYA bila admin menekan tombol "Simpan & Sinkron ke MikroTik"
        // (sync_mikrotik=1). Tombol "Simpan" biasa TIDAK menyentuh MikroTik sama sekali...
        // KECUALI bila perangkat MikroTik pelanggan DIGANTI: secret otomatis dibuat di
        // MikroTik yang baru dipilih. Secret di MikroTik lama SENGAJA dibiarkan (tidak dihapus).
        // Sinkron menyesuaikan status pelanggan: off permanen (inactive) → hapus dari MikroTik;
        // isolir / off sementara → set profil ISOLIR; aktif → profil paket (dibuat bila belum ada).
        $syncMsg = '';
        $deviceChanged = (int) $oldDeviceId !== (int) $customer->mikrotik_device_id;
        if ($request->boolean('sync_mikrotik')) {
            $customer->load(['package', 'mikrotikDevice', 'oltDevice']);
            $syncMsg = $this->syncCustomerToMikrotik($customer);
        } elseif ($deviceChanged && $customer->mikrotik_device_id) {
            // Perangkat MikroTik dipindah → buat secret di device baru (status-aware).
            // syncCustomerToMikrotik hanya menulis ke $customer->mikrotikDevice (device BARU),
            // tidak pernah menyentuh device lama, jadi secret lama dibiarkan utuh.
            $customer->load(['package', 'mikrotikDevice']);
            $syncMsg = ' Perangkat MikroTik diganti —' . $this->syncCustomerToMikrotik($customer);
        }

        // Dual-DB: pertahankan konteks Perusahaan B di redirect agar halaman tujuan
        // membaca DB yang benar (tidak balik ke DB A).
        $params = app(\App\Services\CompanyContext::class)->isCompanyB() ? [$customer, 'c' => 'b'] : [$customer];
        return redirect()->route($this->showRouteFor($customer), $params)
            ->with('success', 'Data pelanggan berhasil diperbarui.' . $syncMsg . $gHoldMsg);
    }

    public function destroy(Customer $customer)
    {
        $messages = [];

        // Hapus PPPoE secret di MikroTik
        if ($customer->pppoe_username && $customer->mikrotik_device_id) {
            $mikrotikDevice = MikrotikDevice::find($customer->mikrotik_device_id);
            if ($mikrotikDevice) {
                $mtSvc = new MikrotikService();
                if ($mtSvc->connect($mikrotikDevice)) {
                    $deleted = $mtSvc->deleteUser($customer->pppoe_username);
                    $mtSvc->disconnect();
                    if ($deleted) {
                        $messages[] = 'PPPoE secret dihapus dari MikroTik.';
                    }
                }
            }
        }

        // Unregister ONU di OLT
        if ($customer->olt_device_id && $customer->olt_port && $customer->olt_ont_id) {
            $oltDevice = OltDevice::find($customer->olt_device_id);
            if ($oltDevice) {
                $telnetDevice = $oltDevice->replicate(['id']);
                $telnetDevice->id = $oltDevice->id;
                $telnetDevice->connection_type = 'telnet';

                $oltSvc = new OltService();
                if ($oltSvc->connect($telnetDevice)) {
                    $result = $oltSvc->unregisterOnt($customer->olt_port, $customer->olt_ont_id);
                    $oltSvc->disconnect();
                    if ($result['success'] ?? false) {
                        $messages[] = 'ONU di-unregister dari OLT.';
                    }
                }
                Cache::forget('onu_detail_' . $customer->id . '_' . md5($customer->olt_port . '|' . $customer->olt_ont_id));
            }
        }

        $customer->delete();

        $note = !empty($messages) ? ' (' . implode(', ', $messages) . ')' : '';
        return redirect()->route('customers.index')
            ->with('success', "Pelanggan {$customer->name} berhasil dihapus.{$note}");
    }

    public function bulkAction(Request $request)
    {
        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');
        switch ($action) {
            case 'delete':
                Customer::whereIn('id', $ids)->delete();
                return back()->with('success', count($ids) . ' pelanggan dihapus.');
            case 'suspend':
            case 'suspend_wa':
                $customers = Customer::whereIn('id', $ids)->with('mikrotikDevice')->get();
                // Notifikasi WA hanya dikirim bila admin pilih "Isolir & Kirim Notifikasi"
                // (action=suspend_wa). Isolir biasa (action=suspend) TIDAK broadcast WA.
                $sendWa    = $action === 'suspend_wa';
                $waEnabled = (bool) setting('whatsapp_enabled');
                $waSent = 0;
                foreach ($customers as $c) {
                    $c->update(['service_status' => 'isolir']);
                    $cIsStatic = $c->connection_type === 'static'
                              || (empty($c->pppoe_username) && !empty($c->ip_address));
                    if ($cIsStatic && $c->ip_address) {
                        $this->mikrotikIsolateStaticIp($c->ip_address, $c->mikrotikDevice, $c->name);
                    } elseif ($c->pppoe_username) {
                        $this->mikrotikSetProfile($c->pppoe_username, 'ISOLIR', $c->mikrotikDevice, $c);
                    }
                    if ($sendWa && $waEnabled && $c->whatsapp_number) {
                        try {
                            $inv = \App\Models\Invoice::where('customer_id', $c->id)
                                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                                ->orderBy('due_date')->first()
                                ?: \App\Models\Invoice::where('customer_id', $c->id)->latest('invoice_date')->first();
                            if ($inv && app(\App\Services\WhatsappService::class)->sendSuspensionNotice($c, $inv)) {
                                $waSent++;
                            }
                        } catch (\Throwable $e) {
                            \Log::warning('WA suspension bulk gagal id=' . $c->id . ': ' . $e->getMessage());
                        }
                    }
                }
                $msg = count($ids) . ' pelanggan diisolir';
                if ($waSent > 0) $msg .= ", {$waSent} notifikasi WA terkirim";
                return back()->with('success', $msg . '.');
            case 'set_inactive':
                $customers = Customer::whereIn('id', $ids)->with(['mikrotikDevice', 'oltDevice'])->get();
                foreach ($customers as $c) {
                    $c->update(['status' => 'inactive', 'service_status' => 'aktif']);
                    if ($c->pppoe_username) $this->mikrotikDeleteUser($c->pppoe_username, $c->mikrotikDevice);
                    if ($c->ip_address)     $this->mikrotikRestoreStaticIp($c->ip_address, $c->mikrotikDevice);
                    // Remove ONT from OLT
                    if ($c->olt_device_id && $c->olt_port && $c->olt_ont_id) {
                        try {
                            $olt = new OltService();
                            if ($c->oltDevice && $olt->connect($c->oltDevice)) {
                                $olt->unregisterOnt($c->olt_port, $c->olt_ont_id);
                                $olt->disconnect();
                            }
                        } catch (\Throwable) {}
                    }
                }
                return back()->with('success', count($ids) . ' pelanggan dinonaktifkan (PPPoE & ONT dihapus).');
            case 'activate':
                $customers = Customer::whereIn('id', $ids)->with(['package', 'mikrotikDevice'])->get();
                foreach ($customers as $c) {
                    $c->update(['service_status' => 'aktif']);
                    if ($c->pppoe_username) {
                        $profile = $c->package?->mikrotik_profile ?? 'default';
                        $changed = $this->mikrotikSetProfile($c->pppoe_username, $profile, $c->mikrotikDevice, $c);
                        if (!$changed && $c->pppoe_password) {
                            $this->mikrotikAddUser($c->pppoe_username, $c->pppoe_password, $profile, $c->mikrotikDevice, $this->pppComment($c), $c->reseller_id);
                        }
                    } elseif ($c->ip_address) {
                        $this->mikrotikRestoreStaticIp($c->ip_address, $c->mikrotikDevice);
                    }
                }
                return back()->with('success', count($ids) . ' pelanggan diaktifkan kembali.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    /**
     * Pindah router MikroTik MASSAL untuk pelanggan ISP terpilih.
     * Untuk tiap pelanggan PPPoE: tulis secret ke router BARU dulu (layanan tetap
     * jalan), lalu hapus secret di router LAMA. Bila tulis ke router baru gagal,
     * secret lama TIDAK dihapus (cegah pelanggan putus). Static IP hanya di-reassign
     * device (tak punya secret) — dijaga monitoring/isolir seperti biasa.
     */
    public function bulkMoveRouter(Request $request)
    {
        // Pindah router memanggil MikroTik 2x per pelanggan (tulis di tujuan +
        // hapus di lama) lewat jaringan. Batch besar bisa melewati
        // max_execution_time / timeout web server → request mati di tengah
        // (sebagian pindah, tanpa ringkasan). Frontend memecah ids jadi chunk
        // kecil & memanggil endpoint ini berulang (JSON). Di sisi server tetap
        // kita lepas batas waktu & abaikan abort browser agar chunk yang sedang
        // diproses TUNTAS meski koneksi klien putus (tak ada pindah separuh).
        @set_time_limit(0);
        @ignore_user_abort(true);

        $data = $request->validate([
            'ids'                => 'required|array|min:1',
            'ids.*'              => 'integer',
            'target_mikrotik_id' => 'required|exists:mikrotik_devices,id',
            'isolir_synced'      => 'sometimes|boolean',
        ], [
            'target_mikrotik_id.required' => 'Pilih router MikroTik tujuan.',
        ]);

        // Deteksi mode chunk (AJAX) → balas JSON, bukan redirect.
        $wantsJson = $request->boolean('chunk') || $request->wantsJson();

        // Router tujuan wajib milik admin (bukan reseller) & aktif.
        $target = MikrotikDevice::whereNull('reseller_id')->where('id', $data['target_mikrotik_id'])->first();
        if (!$target) {
            return $wantsJson
                ? response()->json(['ok' => false, 'message' => 'Router tujuan tidak valid.'], 422)
                : back()->with('error', 'Router tujuan tidak valid.');
        }
        if (!$target->is_active) {
            $msg = "Router tujuan \"{$target->name}\" sedang nonaktif.";
            return $wantsJson ? response()->json(['ok' => false, 'message' => $msg], 422) : back()->with('error', $msg);
        }

        // Hanya pelanggan ISP (reseller_id NULL) di perusahaan aktif.
        $customers = Customer::whereIn('id', $data['ids'])->whereNull('reseller_id')
            ->with(['package', 'mikrotikDevice'])->get();

        // Bila ada pelanggan ISOLIR ber-PPPoE di batch → pastikan skema ISOLIR
        // (profile + IP pool) sudah ada di router tujuan, supaya isolir tetap
        // terjaga setelah pindah (profile ISOLIR bisa dipakai secret-nya).
        // Saat mode chunk, cukup sekali — frontend meneruskan isolir_synced=1
        // hanya setelah server melapor skema sudah terpasang (ensuredIsolir),
        // sehingga chunk yang baru memuat pelanggan isolir tetap men-sync dulu.
        $ensuredIsolir = $request->boolean('isolir_synced'); // sudah dipastikan chunk sebelumnya?
        $hasIsolir = $customers->contains(fn($c) => $c->service_status === 'isolir' && !empty($c->pppoe_username));
        if ($hasIsolir && !$ensuredIsolir) {
            try {
                app(\App\Services\IsolirSyncService::class)->syncToDevice($target);
                $ensuredIsolir = true;
            } catch (\Throwable $e) {
                // Gagal → biarkan ensuredIsolir tetap false agar chunk berikut mencoba lagi.
                \Log::warning('[bulkMoveRouter] Sync ISOLIR ke ' . $target->name . ' gagal: ' . $e->getMessage());
            }
        }

        $moved = 0; $skipped = 0; $failed = 0; $isolirKept = 0; $errors = [];

        foreach ($customers as $c) {
            // Sudah di router tujuan → lewati.
            if ((int) $c->mikrotik_device_id === (int) $target->id) { $skipped++; continue; }

            $oldDevice = $c->mikrotikDevice; // sebelum di-update

            // Static IP (tanpa PPPoE): cukup reassign device, tak ada secret dipindah.
            if (empty($c->pppoe_username)) {
                $c->forceFill(['mikrotik_device_id' => $target->id])->saveQuietly();
                $moved++;
                continue;
            }

            // Pertahankan status ISOLIR: pelanggan isolir ditulis dgn profile ISOLIR
            // (bukan profile paket) supaya tidak "lepas isolir" / online lagi di router
            // baru. Pelanggan normal pakai profile paket.
            $isIsolir = $c->service_status === 'isolir';
            $profile  = $isIsolir ? 'ISOLIR' : ($c->package?->mikrotik_profile ?? 'default');

            // 1) Tulis secret ke router BARU dulu (comment "ID - Nama - Zona").
            // Bila profile tak tersedia di router tujuan & tak ada di DB → mikrotikAddUser
            // gagal (secret TIDAK ditulis) → pindah DITOLAK utk pelanggan ini (secret lama utuh).
            $added = $this->mikrotikAddUser(
                $c->pppoe_username, (string) $c->pppoe_password, $profile,
                $target, $this->pppComment($c), $c->reseller_id
            );
            if (!$added) {
                $failed++;
                $errors[] = "\"{$c->name}\": gagal tulis secret di {$target->name}" .
                    ($this->lastMikrotikError ? " ({$this->lastMikrotikError})" : '') . ' — router tidak dipindah';
                continue; // JANGAN hapus di lama bila gagal di baru.
            }

            // 2) Update device pelanggan (saveQuietly: tak picu observer comment/dll).
            $c->forceFill(['mikrotik_device_id' => $target->id])->saveQuietly();

            // 3) Hapus secret di router LAMA (best-effort; kegagalan tak batalkan pindah).
            if ($oldDevice) {
                $ok = $this->mikrotikDeleteUser($c->pppoe_username, $oldDevice);
                if (!$ok) $errors[] = "\"{$c->name}\": pindah OK, tapi gagal hapus secret di router lama ({$oldDevice->name}) — hapus manual";
            }
            $moved++;
            if ($isIsolir) $isolirKept++;
        }

        $skippedNonIsp = count($data['ids']) - $customers->count();

        // Mode chunk: balas ringkasan chunk ini apa adanya (frontend
        // mengakumulasi seluruh chunk lalu menampilkan total di akhir).
        if ($wantsJson) {
            return response()->json([
                'ok'             => true,
                'target'         => $target->name,
                'moved'          => $moved,
                'skipped'        => $skipped,          // sudah di router itu
                'skippedNonIsp'  => $skippedNonIsp,    // pelanggan reseller
                'failed'         => $failed,
                'isolirKept'     => $isolirKept,
                'ensuredIsolir'  => $ensuredIsolir,    // skema ISOLIR sudah terpasang di tujuan
                'errors'         => $errors,
            ]);
        }

        $msg = "{$moved} pelanggan dipindah ke router \"{$target->name}\".";
        if ($isolirKept)     $msg .= " {$isolirKept} tetap isolir (profile ISOLIR).";
        if ($skipped)        $msg .= " {$skipped} sudah di router itu.";
        if ($skippedNonIsp)  $msg .= " {$skippedNonIsp} dilewati (pelanggan reseller).";
        if ($failed)         $msg .= " {$failed} gagal.";
        if ($errors)         $msg .= ' — ' . implode('; ', array_slice($errors, 0, 8)) . (count($errors) > 8 ? '…' : '');

        return back()->with($failed ? 'error' : 'success', $msg);
    }

    /**
     * Guard fitur pindah pelanggan: hanya Administrator/Developer, fitur aktif,
     * dan hanya pelanggan ISP (bukan reseller).
     */
    private function guardTransfer(CustomerTransferService $svc, ?Customer $customer = null): void
    {
        $u = auth()->user();
        abort_unless($u && ($u->hasRole('Administrator') || $u->isDeveloper()), 403, 'Hanya Administrator/Developer yang dapat memindahkan pelanggan.');
        abort_unless($svc->isEnabled(), 403, 'Fitur pindah pelanggan sedang dinonaktifkan.');
        if ($customer) abort_if($customer->reseller_id, 403, 'Hanya pelanggan ISP yang dapat dipindah.');
    }

    /** Pindahkan satu pelanggan ke perusahaan lawan (A⇄B). */
    public function transfer(Customer $customer, CustomerTransferService $svc)
    {
        $this->guardTransfer($svc, $customer);
        try {
            $res = $svc->transfer($customer);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memindahkan: ' . self::friendlyTransferError($e));
        }
        // Pelanggan kini berada di DB lawan → kembali ke daftar perusahaan saat ini.
        return redirect()->route('customers.index')
            ->with('success', "Pelanggan \"{$customer->name}\" beserta seluruh riwayatnya dipindahkan ke {$res['label']}.");
    }

    /** Pindah massal pelanggan terpilih ke perusahaan lawan. */
    public function bulkTransfer(Request $request, CustomerTransferService $svc)
    {
        $this->guardTransfer($svc);
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if (empty($ids)) return back()->with('error', 'Tidak ada pelanggan dipilih.');

        // Hanya pelanggan ISP (reseller_id NULL) di perusahaan aktif.
        $customers = Customer::whereIn('id', $ids)->whereNull('reseller_id')->get();
        $ok = 0; $fail = 0; $label = ''; $errors = [];
        foreach ($customers as $c) {
            try {
                $res = $svc->transfer($c);
                $ok++; $label = $res['label'];
            } catch (\Throwable $e) {
                $fail++;
                // Tampilkan alasan konkret ke admin (mis. "Duplicate entry ... customer_id"),
                // jangan cuma "1 gagal" — akar sebenarnya tetap dicatat di log.
                $errors[] = "\"{$c->name}\": " . self::friendlyTransferError($e);
                \Log::warning('[CustomerTransfer] bulk gagal id=' . $c->id . ': ' . $e->getMessage());
            }
        }
        $skipped = count($ids) - $customers->count();
        $msg = "{$ok} pelanggan dipindahkan" . ($label ? " ke {$label}" : '') . '.';
        if ($fail)    $msg .= " {$fail} gagal — " . implode('; ', $errors);
        if ($skipped) $msg .= " {$skipped} dilewati (pelanggan reseller).";
        return back()->with($fail ? 'error' : 'success', $msg);
    }

    /**
     * Terjemahkan exception pindah pelanggan jadi pesan yang bisa ditindaklanjuti admin.
     * Penyebab tersering: nilai kolom UNIK (customer_id/pppoe_username/email/username/
     * invoice_number/payment_number) sudah dipakai di DB perusahaan tujuan, jadi
     * seluruh salinan dibatalkan (asal tetap utuh). Bisa juga kolom beda skema (DB B
     * belum di-migrate) → "Unknown column".
     */
    private static function friendlyTransferError(\Throwable $e): string
    {
        $msg = $e->getMessage();

        // Duplicate entry '<value>' for key '<table>.<index>'
        if (preg_match("/Duplicate entry '(.*?)' for key '([^']+)'/", $msg, $m)) {
            $value = $m[1];
            $key   = $m[2];
            $fieldMap = [
                'customer_id'    => 'ID Pelanggan',
                'pppoe_username' => 'Username PPPoE',
                'email'          => 'Email',
                'username'       => 'Username',
                'invoice_number' => 'Nomor Invoice',
                'payment_number' => 'Nomor Pembayaran',
                'public_token'   => 'Token publik',
            ];
            $label = 'data unik';
            foreach ($fieldMap as $col => $human) {
                if (str_contains($key, $col)) { $label = $human; break; }
            }
            return "{$label} \"{$value}\" sudah dipakai di perusahaan tujuan — ubah/kosongkan dulu di data pelanggan sebelum dipindah (data asal tidak berubah).";
        }

        if (preg_match('/Unknown column\s+\'([^\']+)\'/', $msg, $m)) {
            return "kolom \"{$m[1]}\" tidak ada di database perusahaan tujuan (skema belum disamakan — jalankan migrasi DB tujuan).";
        }

        if (str_contains($msg, 'foreign key constraint')) {
            return 'referensi data (foreign key) tidak valid di perusahaan tujuan.';
        }

        return $msg;
    }

    /**
     * Edit massal field sederhana (email, zona, paket) untuk pelanggan terpilih.
     * Hanya field yang dicentang ("ubah") yang diterapkan.
     */
    public function bulkEdit(Request $request)
    {
        $validated = $request->validate([
            'ids'         => 'required|array|min:1',
            'ids.*'       => 'integer',
            'fields'      => 'required|array|min:1',
            'fields.*'    => 'in:email,regional_id,zone_id,package_id,vlan,mikrotik_device_id',
            'email'       => 'nullable|email|max:100',
            'regional_id' => 'nullable|exists:regionals,id',
            'zone_id'     => 'nullable|exists:zones,id',
            'package_id'  => 'nullable|exists:packages,id',
            'vlan'        => 'nullable|integer|exists:vlans,vlan_id',
            'mikrotik_device_id' => 'nullable|exists:mikrotik_devices,id',
        ]);

        $ids     = $validated['ids'];
        $fields  = $validated['fields'];
        $payload = [];
        if (in_array('email', $fields))       $payload['email']       = $request->input('email');
        if (in_array('regional_id', $fields)) $payload['regional_id'] = $request->input('regional_id');
        if (in_array('zone_id', $fields))     $payload['zone_id']     = $request->input('zone_id');
        if (in_array('package_id', $fields))  $payload['package_id']  = $request->input('package_id');
        if (in_array('vlan', $fields))        $payload['vlan']        = $request->input('vlan');

        $changeMikrotik = in_array('mikrotik_device_id', $fields);
        $newMikrotikId  = $request->input('mikrotik_device_id') ?: null;

        if (empty($payload) && !$changeMikrotik) {
            return back()->with('error', 'Tidak ada field yang dipilih untuk diubah.');
        }

        // Persetujuan Berjenjang (mati = tanpa efek): bila ada pelanggan yang turun ke paket lebih murah,
        // ganti paket massal ditahan (field lain tetap diterapkan).
        $gHoldMsg = '';
        if (!empty($payload['package_id']) && \App\Support\Features\Approval\Approval::enabled()
            && ($gTo = Package::find($payload['package_id']))) {
            $gMax = (float) Customer::whereIn('customers.id', $ids)->join('packages', 'packages.id', '=', 'customers.package_id')
                ->where('customers.package_id', '!=', $gTo->id)->max('packages.price');
            if ($gMax > (float) $gTo->price
                && \App\Support\Features\Approval\ActionRegistry::needs('package_downgrade', round(($gMax - (float) $gTo->price) / $gMax * 100, 2))) {
                unset($payload['package_id']);
                $gHoldMsg = \App\Support\Features\Approval\ActionRegistry::submit('package_downgrade', null,
                    'Ganti paket ' . count($ids) . " pelanggan ke {$gTo->name}",
                    ['mode' => 'bulk', 'customer_ids' => array_values(array_map('intval', $ids)), 'to_package_id' => $gTo->id,
                     'details' => ['Jumlah pelanggan' => count($ids), 'Paket baru' => $gTo->name . ' — ' . \App\Support\Features\Approval\ActionRegistry::rp((float) $gTo->price),
                         'Harga paket lama tertinggi' => \App\Support\Features\Approval\ActionRegistry::rp($gMax),
                         'Pelanggan' => Customer::whereIn('id', $ids)->limit(20)->pluck('name')->implode(', ')]],
                    $gMax - (float) $gTo->price);
                $fields = array_values(array_diff($fields, ['package_id']));
            }
        }

        // Field sederhana → mass update satu query.
        if (!empty($payload)) {
            Customer::whereIn('id', $ids)->update($payload);
        }

        // Router MikroTik → per pelanggan: simpan device baru + buat secret di device
        // baru (status-aware). Secret di MikroTik lama SENGAJA dibiarkan (tidak dihapus).
        $mtSynced = 0;
        $mtFailed = 0;
        if ($changeMikrotik) {
            Customer::whereIn('id', $ids)->get()->each(function (Customer $customer) use ($newMikrotikId, &$mtSynced, &$mtFailed) {
                $oldDeviceId = $customer->mikrotik_device_id;
                $customer->mikrotik_device_id = $newMikrotikId;
                $customer->save();

                if ($newMikrotikId && (int) $oldDeviceId !== (int) $newMikrotikId) {
                    $customer->load(['package', 'mikrotikDevice']);
                    $msg = $this->syncCustomerToMikrotik($customer);
                    str_contains($msg, 'gagal') ? $mtFailed++ : $mtSynced++;
                }
            });
        }

        $count   = count($ids);
        $labels  = ['email' => 'Email', 'regional_id' => 'Regional', 'zone_id' => 'Zona', 'package_id' => 'Paket', 'vlan' => 'VLAN', 'mikrotik_device_id' => 'Router MikroTik'];
        $changed = implode(', ', array_map(fn ($f) => $labels[$f], $fields));

        $extra = '';
        if ($changeMikrotik && $newMikrotikId) {
            $extra = " Secret MikroTik: {$mtSynced} berhasil"
                . ($mtFailed ? ", {$mtFailed} gagal" : '')
                . ' (secret router lama tidak dihapus).';
        }

        return back()->with('success', "{$count} pelanggan diperbarui ({$changed})." . $extra . $gHoldMsg);
    }

    public function map()
    {
        $customers = \App\Support\Features\Branch\BranchAccess::applyToCustomers(Customer::with(['package', 'zone', 'mikrotikDevice'])) // MULTI CABANG
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('latitude', '!=', '')->where('longitude', '!=', '')
            ->get()
            ->map(function ($c) {
                return [
                    'id'             => $c->id,
                    'name'           => $c->name,
                    'lat'            => (float) $c->latitude,
                    'lng'            => (float) $c->longitude,
                    'status'         => $c->status,
                    'phone'          => $c->whatsapp,
                    'package'        => $c->package?->name ?? '-',
                    'zone'           => $c->zone?->name ?? '-',
                    'url'            => route($c->reseller_id ? 'customers_reseller.show' : 'customers.show', $c->id),
                    'pppoe_username' => $c->pppoe_username ?? '',
                    'mikrotik_id'       => $c->mikrotik_device_id,
                    'mikrotik_name'     => $c->mikrotikDevice?->name ?? '-',
                    'odp_id'            => $c->odp_id,
                    'genieacs_device_id'=> $c->genieacs_device_id ?? null,
                ];
            });

        $odps = Odp::whereNotNull('latitude')->whereNotNull('longitude')
            ->where('is_active', true)
            ->get()
            ->map(fn($o) => [
                'id'        => $o->id,
                'name'      => $o->name,
                'lat'       => (float) $o->latitude,
                'lng'       => (float) $o->longitude,
                'odc_id'    => $o->odc_id,
                'address'   => $o->address,
                'photo_url' => $o->photo_url,
            ]);

        $odcs = Odc::whereNotNull('latitude')->whereNotNull('longitude')
            ->where('is_active', true)
            ->get()
            ->map(fn($o) => [
                'id'        => $o->id,
                'name'      => $o->name,
                'lat'       => (float) $o->latitude,
                'lng'       => (float) $o->longitude,
                'address'   => $o->address,
                'photo_url' => $o->photo_url,
            ]);

        return view('customers.map', compact('customers', 'odps', 'odcs'));
    }

    public function setInactive(\Illuminate\Http\Request $request, Customer $customer)
    {
        $inactiveDate = $request->input('inactive_date')
            ? \Carbon\Carbon::parse($request->input('inactive_date'))->startOfDay()
            : now()->startOfDay();

        // Jika tanggal di masa depan → jadwalkan, jangan langsung inactive
        if ($inactiveDate->gt(now()->startOfDay())) {
            $customer->update(['inactive_scheduled_at' => $inactiveDate->toDateString()]);
            return back()->with('success', "Pelanggan {$customer->name} dijadwalkan inactive mulai {$inactiveDate->format('d M Y')}.");
        }

        // Tanggal hari ini atau lewat → langsung inactive.
        // PERUBAHAN: off permanen kini DI-ISOLIR (bukan hapus secret/ONT), supaya bisa
        // diaktifkan kembali tanpa registrasi ulang. service_status='isolir'.
        $customer->load(['mikrotikDevice', 'package']);
        $customer->update(['status' => 'inactive', 'service_status' => 'isolir', 'inactive_scheduled_at' => null]);

        $msgs = [];
        $isStatic = $customer->connection_type === 'static'
            || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        if ($isStatic && $customer->ip_address) {
            $changed = $this->mikrotikIsolateStaticIp($customer->ip_address, $customer->mikrotikDevice, $customer->name);
            $msgs[] = $changed ? "IP static \"{$customer->ip_address}\" diisolir" : "Gagal mengisolir IP static";
        } elseif ($customer->pppoe_username) {
            $changed = $this->mikrotikSetProfile($customer->pppoe_username, 'ISOLIR', $customer->mikrotikDevice, $customer);
            $msgs[] = $changed ? "Profile PPPoE \"{$customer->pppoe_username}\" → ISOLIR" : "Gagal set profile ISOLIR";
        }

        try {
            app(\App\Services\WhatsappService::class)->sendCustomerStatusNotification($customer, 'customer_inactive');
        } catch (\Throwable) {}

        $mikrotikMsg = $msgs ? ' ' . implode('. ', $msgs) . '.' : '';
        return back()->with('success', "Pelanggan {$customer->name} dinonaktifkan (isolir).{$mikrotikMsg}");
    }

    public function cancelScheduledInactive(Customer $customer)
    {
        $customer->update(['inactive_scheduled_at' => null]);
        return back()->with('success', "Jadwal inactive {$customer->name} dibatalkan.");
    }

    public function setActive(Customer $customer)
    {
        $wasInactive = $customer->status === 'inactive';
        $customer->load(['package', 'mikrotikDevice', 'oltDevice']);

        // Masih ada tagihan jatuh tempo? → aktifkan status tapi TETAP ISOLIR sampai lunas.
        $hasOverdue = \App\Models\Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where(function ($q) {
                $q->where(fn($qq) => $qq->whereNotNull('due_at')->where('due_at', '<', now()))
                  ->orWhere(fn($qq) => $qq->whereNull('due_at')->where('due_date', '<', today()));
            })
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->exists();

        $profile = $hasOverdue ? 'ISOLIR' : ($customer->package?->mikrotik_profile ?? 'default');
        $customer->update(['status' => 'active', 'service_status' => $hasOverdue ? 'isolir' : 'aktif']);

        $msgs = [];

        if ($customer->pppoe_username) {
            $device = $customer->mikrotikDevice;
            // Secret masih ada (off permanen baru = isolir) → cukup ganti profile.
            $changed = $this->mikrotikSetProfile($customer->pppoe_username, $profile, $device, $customer);
            if (!$changed && $customer->pppoe_password) {
                // Fallback (data lama yang secret-nya terlanjur dihapus) → buat ulang.
                $this->mikrotikAddUser($customer->pppoe_username, $customer->pppoe_password, $profile, $device, $this->pppComment($customer), $customer->reseller_id);
            }
            $msgs[] = "Profile PPPoE → {$profile}";
        } elseif ($customer->ip_address) {
            // Static: aktif → masuk localnet; masih nunggak → tetap ISOLIR.
            if ($hasOverdue) $this->mikrotikIsolateStaticIp($customer->ip_address, $customer->mikrotikDevice, $customer->name);
            else $this->mikrotikRestoreStaticIp($customer->ip_address, $customer->mikrotikDevice);
        }
        if ($hasOverdue) $msgs[] = 'masih ada tagihan jatuh tempo → tetap ISOLIR sampai lunas';

        // Jika dari inactive, coba provision OLT kembali jika data tersedia
        if ($wasInactive && $customer->olt_device_id && $customer->olt_port && $customer->olt_ont_id && $customer->olt_sn) {
            try {
                $olt = new OltService();
                $oltDevice = $customer->oltDevice;
                if ($oltDevice && $olt->connect($oltDevice)) {
                    $result = $olt->registerOnt(
                        $customer->olt_port,
                        $customer->olt_ont_id,
                        $customer->olt_sn,
                        'ZTE-F660', // type default
                        $customer->name
                    );
                    $msgs[] = ($result['success'] ?? false)
                        ? "ONT diregistrasi ulang di OLT {$oltDevice->name}"
                        : "Gagal registrasi ONT di OLT (lakukan manual)";
                    $olt->disconnect();
                }
            } catch (\Throwable) {}
        }

        try {
            app(\App\Services\WhatsappService::class)->sendCustomerStatusNotification($customer, 'customer_active');
        } catch (\Throwable) {}

        $mikrotikMsg = $msgs ? ' ' . implode('. ', $msgs) . '.' : '';
        return back()->with('success', "Pelanggan {$customer->name} diaktifkan kembali.{$mikrotikMsg}");
    }

    public function setTemporarilyOff(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'off_date' => 'required|date|after_or_equal:today',
        ], [
            'off_date.required'       => 'Tanggal off sementara wajib diisi.',
            'off_date.after_or_equal' => 'Tanggal tidak boleh sebelum hari ini.',
        ]);

        $offDate = \Carbon\Carbon::parse($data['off_date'])->startOfDay();
        $customer->load('mikrotikDevice');
        $customer->update([
            'status'                => 'off_sementara',
            'temp_off_scheduled_at' => $offDate,
        ]);

        $isStatic = $customer->connection_type === 'static'
            || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        $mikrotikMsg = '';
        if ($offDate->isToday()) {
            $device     = $customer->mikrotikDevice;
            $deviceName = $device?->name ?? 'Mikrotik';
            if ($isStatic && $customer->ip_address) {
                $changed = $this->mikrotikIsolateStaticIp($customer->ip_address, $device, $customer->name);
                $mikrotikMsg = $changed
                    ? " IP static \"{$customer->ip_address}\" diisolir di {$deviceName}."
                    : " Gagal mengisolir IP static di {$deviceName} (periksa koneksi).";
                if ($changed) $customer->update(['service_status' => 'isolir', 'temp_off_scheduled_at' => null]);
            } elseif ($customer->pppoe_username) {
                $changed = $this->mikrotikSetProfile($customer->pppoe_username, 'ISOLIR', $device, $customer);
                $mikrotikMsg = $changed
                    ? " Profile PPPoE \"{$customer->pppoe_username}\" diganti ke ISOLIR di {$deviceName}."
                    : " Gagal mengubah profile di {$deviceName} (periksa koneksi).";
                if ($changed) $customer->update(['service_status' => 'isolir', 'temp_off_scheduled_at' => null]);
            }
        } elseif ($customer->pppoe_username || $isStatic) {
            $mikrotikMsg = " Akses Mikrotik akan diisolir pada {$offDate->format('d/m/Y')}.";
        }

        return back()->with('success', "Pelanggan {$customer->name} ditandai Temporarily Off.{$mikrotikMsg}");
    }

    public function unsetTemporarilyOff(Customer $customer)
    {
        $customer->load(['package', 'mikrotikDevice']);

        // Masih ada tagihan jatuh tempo? → aktifkan status tapi TETAP ISOLIR sampai lunas.
        $hasOverdue = \App\Models\Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where(function ($q) {
                $q->where(fn($qq) => $qq->whereNotNull('due_at')->where('due_at', '<', now()))
                  ->orWhere(fn($qq) => $qq->whereNull('due_at')->where('due_date', '<', today()));
            })
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->exists();
        $customer->update(['status' => 'active', 'service_status' => $hasOverdue ? 'isolir' : 'aktif', 'temp_off_scheduled_at' => null]);

        $mikrotikMsg = '';
        if ($customer->pppoe_username) {
            $profile    = $hasOverdue ? 'ISOLIR' : ($customer->package?->mikrotik_profile ?? 'default');
            $device     = $customer->mikrotikDevice;
            $deviceName = $device?->name ?? 'Mikrotik';
            // Coba kembalikan profile (jika secret masih ada = pakai ISOLIR)
            $changed = $this->mikrotikSetProfile($customer->pppoe_username, $profile, $device, $customer);
            if ($changed) {
                $mikrotikMsg = " Profile PPPoE \"{$customer->pppoe_username}\" dikembalikan ke {$profile} di {$deviceName}.";
            } elseif ($customer->pppoe_password) {
                // Fallback: buat ulang secret (kasus lama yg dihapus)
                $added = $this->mikrotikAddUser($customer->pppoe_username, $customer->pppoe_password, $profile, $device, $this->pppComment($customer), $customer->reseller_id);
                $mikrotikMsg = $added
                    ? " User PPPoE \"{$customer->pppoe_username}\" dibuat ulang di {$deviceName}."
                    : " Gagal memulihkan PPPoE di {$deviceName} (periksa koneksi).";
            }
        }

        return back()->with('success', "Pelanggan {$customer->name} diaktifkan kembali dari Temporarily Off.{$mikrotikMsg}");
    }

    public function suspend(Request $request, Customer $customer)
    {
        $customer->load('mikrotikDevice');
        $customer->update(['service_status' => 'isolir']);

        $mikrotikMsg = '';
        $device      = $customer->mikrotikDevice;
        $deviceName  = $device?->name ?? 'Mikrotik';

        $isStatic = $customer->connection_type === 'static'
                 || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        if ($isStatic && $customer->ip_address) {
            $isolated = $this->mikrotikIsolateStaticIp($customer->ip_address, $device, $customer->name);
            $mikrotikMsg = $isolated
                ? " IP statis {$customer->ip_address} dimasukkan ke address-list ISOLIR di {$deviceName}."
                : " Gagal isolir IP statis di {$deviceName} (periksa koneksi).";
        } elseif ($customer->pppoe_username) {
            $changed = $this->mikrotikSetProfile($customer->pppoe_username, 'ISOLIR', $device, $customer);
            $mikrotikMsg = $changed
                ? " Profile PPPoE \"{$customer->pppoe_username}\" diganti ke ISOLIR di {$deviceName}."
                : " Gagal mengubah profile di {$deviceName} (periksa koneksi).";
        }

        // Kirim notifikasi WA ke pelanggan: layanan ditangguhkan.
        // HANYA dikirim bila admin memilih "Isolir & Kirim Notifikasi" (send_wa=1).
        // Tanpa flag ini isolir disimpan TANPA broadcast WA — bisa dikirim manual
        // belakangan lewat tombol "Kirim WA Isolir".
        // Ambil invoice unpaid/overdue terbaru untuk template (template suspension
        // butuh nomor_invoice & total).
        $waMsg = '';
        if ($request->boolean('send_wa') && setting('whatsapp_enabled') && $customer->whatsapp_number) {
            try {
                $invoice = \App\Models\Invoice::where('customer_id', $customer->id)
                    ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                    ->orderBy('due_date')
                    ->first();
                // Kalau tidak ada invoice unpaid, pakai invoice terbaru sebagai placeholder
                $invoice ??= \App\Models\Invoice::where('customer_id', $customer->id)
                    ->latest('invoice_date')->first();
                if ($invoice) {
                    $sent = app(\App\Services\WhatsappService::class)->sendSuspensionNotice($customer, $invoice);
                    $waMsg = $sent ? ' Notifikasi WA dikirim ke pelanggan.' : '';
                }
            } catch (\Throwable $e) {
                \Log::warning('WA suspension manual gagal: ' . $e->getMessage());
            }
        }

        return back()->with('success', "Layanan {$customer->name} ditangguhkan.{$mikrotikMsg}{$waMsg}");
    }

    /**
     * Kirim ulang notifikasi WA isolir ke pelanggan yang sudah berstatus isolir.
     * Tidak mengubah status apapun — hanya re-send template suspension.
     */
    public function notifySuspension(Customer $customer)
    {
        abort_unless($customer->service_status === 'isolir', 422, 'Pelanggan tidak dalam status isolir.');

        if (!setting('whatsapp_enabled')) {
            return back()->with('error', 'WhatsApp belum diaktifkan di pengaturan.');
        }
        if (!$customer->whatsapp_number) {
            return back()->with('error', "Pelanggan {$customer->name} belum punya nomor WhatsApp.");
        }

        // Ambil invoice unpaid/overdue terbaru sebagai konteks (template butuh nomor_invoice & total)
        $invoice = \App\Models\Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->orderBy('due_date')
            ->first();
        $invoice ??= \App\Models\Invoice::where('customer_id', $customer->id)
            ->latest('invoice_date')->first();

        if (!$invoice) {
            return back()->with('error', "Pelanggan {$customer->name} tidak punya invoice untuk dijadikan referensi notifikasi.");
        }

        try {
            $sent = app(\App\Services\WhatsappService::class)->sendSuspensionNotice($customer, $invoice);
            return $sent
                ? back()->with('success', "Notifikasi isolir untuk {$customer->name} berhasil dikirim ke WhatsApp.")
                : back()->with('error',   "Notifikasi WA untuk {$customer->name} gagal dikirim. Cek log WhatsApp.");
        } catch (\Throwable $e) {
            \Log::warning('Manual WA isolir notif gagal: ' . $e->getMessage(), ['customer_id' => $customer->id]);
            return back()->with('error', "Gagal kirim WA: " . $e->getMessage());
        }
    }

    public function activate(Customer $customer)
    {
        $customer->load(['package', 'mikrotikDevice']);
        $customer->update(['service_status' => 'aktif']);

        $mikrotikMsg = '';
        $device      = $customer->mikrotikDevice;
        $deviceName  = $device?->name ?? 'Mikrotik';

        if ($customer->pppoe_username) {
            $profile = $customer->package?->mikrotik_profile ?? 'default';
            // Coba pulihkan profile (kasus suspend)
            $changed = $this->mikrotikSetProfile($customer->pppoe_username, $profile, $device, $customer);
            // Kalau gagal (secret tidak ada), buat ulang (kasus inactive)
            if (!$changed && $customer->pppoe_password) {
                $changed = $this->mikrotikAddUser($customer->pppoe_username, $customer->pppoe_password, $profile, $device, $this->pppComment($customer), $customer->reseller_id);
            }
            $mikrotikMsg = $changed
                ? " PPPoE \"{$customer->pppoe_username}\" dipulihkan ke profile \"{$profile}\" di {$deviceName}."
                : " Gagal memulihkan PPPoE di {$deviceName} (periksa koneksi).";
        } elseif ($customer->ip_address) {
            $customer->load('package');
            $restored = $this->mikrotikRestoreStaticIp($customer->ip_address, $device);
            $queued   = $this->mikrotikSyncSimpleQueue($customer, $device);
            $bits     = [];
            if ($restored) $bits[] = "IP statis {$customer->ip_address} dikeluarkan dari address-list ISOLIR";
            if ($queued)   $bits[] = "simple queue dibuat sesuai paket";
            $mikrotikMsg = empty($bits)
                ? " Gagal memulihkan IP statis di {$deviceName} (periksa koneksi)."
                : ' ' . implode(' & ', $bits) . " di {$deviceName}.";
        }

        return back()->with('success', "Layanan {$customer->name} diaktifkan.{$mikrotikMsg}");
    }

    /**
     * Reconnect pelanggan ISOLIR: pastikan profil ISOLIR terpasang (RADIUS group ISOLIR
     * + MikroTik) lalu KICK sesi aktif agar redial & benar-benar masuk profil isolir.
     * Berguna saat isolir "terlewat" — sesi lama masih jalan di profil lama.
     */
    public function reconnectIsolir(Customer $customer)
    {
        if ($customer->service_status !== 'isolir') {
            return back()->with('error', "Pelanggan {$customer->name} tidak dalam status isolir.");
        }
        $customer->load(['package', 'mikrotikDevice']);
        $msg = '';

        if ($customer->pppoe_username) {
            // Set profil ISOLIR (MikroTik non-radius) + group ISOLIR di RADIUS; keduanya kick sesi.
            $this->mikrotikSetProfile($customer->pppoe_username, 'ISOLIR', $customer->mikrotikDevice, $customer);
            // Kick ekstra via RADIUS/API NAS (jaga-jaga untuk NAS radius-only).
            try {
                $kicked = app(\App\Services\RadiusService::class)->disconnectUser($customer->pppoe_username, $customer);
                $msg = $kicked > 0 ? " Sesi diputus ({$kicked})." : '';
            } catch (\Throwable $e) {}
        } elseif ($customer->ip_address) {
            $this->mikrotikIsolateStaticIp($customer->ip_address, $customer->mikrotikDevice, $customer->name);
        }

        return back()->with('success', "Reconnect isolir {$customer->name} — profil ISOLIR diterapkan ulang & sesi di-kick.{$msg}");
    }

    /**
     * Bulk "Sinkron Isolir": kick + terapkan ulang profil ISOLIR untuk SEMUA pelanggan
     * berstatus isolir (hanya yang punya PPPoE / IP static). Berguna saat isolir terlewat.
     */
    public function bulkReconnectIsolir(Request $request)
    {
        // Cakupan opsional dari modal: Regional / Area(Zona) / Router(MikroTik).
        $filters = [
            'regional_id'        => $request->filled('regional_id') ? (int) $request->input('regional_id') : null,
            'zone_id'            => $request->filled('zone_id') ? (int) $request->input('zone_id') : null,
            'mikrotik_device_id' => $request->filled('mikrotik_device_id') ? (int) $request->input('mikrotik_device_id') : null,
        ];
        $applyScope = function ($q) use ($filters) {
            if ($filters['regional_id'])        $q->where('regional_id', $filters['regional_id']);
            if ($filters['zone_id'])            $q->where('zone_id', $filters['zone_id']);
            if ($filters['mikrotik_device_id']) $q->where('mikrotik_device_id', $filters['mikrotik_device_id']);
            return $q;
        };

        // Hitung total lintas-DB untuk badge awal (hormati cakupan filter).
        $total = 0;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $total += $applyScope(Customer::on($conn)
                    ->where('service_status', 'isolir')
                    ->where(fn($q) => $q->whereNotNull('pppoe_username')->orWhereNotNull('ip_address')))
                    ->count();
            } catch (\Throwable) {}
        }

        // Set progress awal agar UI langsung menampilkan badge "Antri".
        \Illuminate\Support\Facades\Cache::put(\App\Jobs\ReconnectIsolirAllJob::PROGRESS_KEY, [
            'status'      => 'queued',
            'total'       => $total,
            'ok'          => 0,
            'kicked'      => 0,
            'failed'      => 0,
            'started_at'  => now()->toDateTimeString(),
            'finished_at' => null,
            'user'        => auth()->user()?->name,
        ], 86400);

        \App\Jobs\ReconnectIsolirAllJob::dispatch($filters);

        $scopeLabel = ($filters['regional_id'] || $filters['zone_id'] || $filters['mikrotik_device_id'])
            ? ' (cakupan terfilter)' : '';

        return back()->with('success',
            "Sinkron Isolir dijadwalkan untuk {$total} pelanggan{$scopeLabel} dan berjalan di background. " .
            "Status ditampilkan di atas tabel — pastikan queue worker aktif."
        );
    }

    /** AJAX: polling status Sinkron Isolir. */
    public function bulkReconnectIsolirStatus()
    {
        $p = \Illuminate\Support\Facades\Cache::get(\App\Jobs\ReconnectIsolirAllJob::PROGRESS_KEY);
        return response()->json($p ?: ['status' => 'idle']);
    }

    // ── Status transition side-effects ─────────────────────────────────────

    private function applyStatusTransition(Customer $customer, string $from, string $to): void
    {
        // inactive: hapus PPPoE dari MikroTik + unregister ONT dari OLT
        if ($to === 'inactive') {
            if ($customer->pppoe_username) {
                $this->mikrotikDeleteUser($customer->pppoe_username, $customer->mikrotikDevice);
            }
            if ($customer->olt_device_id && $customer->olt_port && $customer->olt_ont_id) {
                try {
                    $olt = new OltService();
                    if ($customer->oltDevice && $olt->connect($customer->oltDevice)) {
                        $olt->unregisterOnt($customer->olt_port, $customer->olt_ont_id);
                        $olt->disconnect();
                    }
                } catch (\Throwable) {}
            }
            return;
        }

        // active dari inactive: buat ulang PPPoE di MikroTik + registrasi ONT di OLT
        if ($to === 'active' && $from === 'inactive') {
            if ($customer->pppoe_username && $customer->pppoe_password) {
                $profile = $customer->package?->mikrotik_profile ?? 'default';
                $this->mikrotikAddUser($customer->pppoe_username, $customer->pppoe_password, $profile, $customer->mikrotikDevice, $this->pppComment($customer), $customer->reseller_id);
            }
            if ($customer->olt_device_id && $customer->olt_port && $customer->olt_ont_id && $customer->olt_sn) {
                try {
                    $olt = new OltService();
                    if ($customer->oltDevice && $olt->connect($customer->oltDevice)) {
                        $olt->registerOnt($customer->olt_port, $customer->olt_ont_id, $customer->olt_sn, 'ZTE-F660', $customer->name);
                        $olt->disconnect();
                    }
                } catch (\Throwable) {}
            }
            return;
        }

        // off_sementara: set MikroTik ke profil ISOLIR
        if ($to === 'off_sementara') {
            if ($customer->pppoe_username) {
                $this->mikrotikSetProfile($customer->pppoe_username, 'ISOLIR', $customer->mikrotikDevice, $customer);
            } elseif ($customer->ip_address) {
                $this->mikrotikIsolateStaticIp($customer->ip_address, $customer->mikrotikDevice, $customer->name);
            }
            return;
        }

        // active dari off_sementara: kembalikan profil MikroTik ke paket
        if ($to === 'active' && $from === 'off_sementara') {
            if ($customer->pppoe_username) {
                $profile = $customer->package?->mikrotik_profile ?? 'default';
                $this->mikrotikSetProfile($customer->pppoe_username, $profile, $customer->mikrotikDevice, $customer);
            } elseif ($customer->ip_address) {
                $this->mikrotikRestoreStaticIp($customer->ip_address, $customer->mikrotikDevice);
            }
        }
    }

    /**
     * Sinkron kondisi pelanggan SAAT INI ke MikroTik (dipakai tombol "Simpan & Sinkron").
     * Menyesuaikan status (bukan berbasis transisi):
     *   - off permanen (status=inactive) → HAPUS dari MikroTik (PPPoE secret / Simple Queue)
     *   - isolir (service_status=isolir) atau off sementara → set profil ISOLIR / isolir IP static
     *   - aktif → profil paket (buat PPPoE bila belum ada) / tulis ulang Simple Queue
     * Return potongan pesan untuk digabung ke flash success.
     */
    private function syncCustomerToMikrotik(Customer $customer): string
    {
        if (!$customer->mikrotik_device_id) {
            return ' (Sinkron MikroTik dilewati: pelanggan belum punya MikroTik device.)';
        }
        $device = $customer->mikrotikDevice;
        if (!$device) {
            return ' (Sinkron MikroTik dilewati: device tidak ditemukan.)';
        }

        $isStatic = $customer->connection_type === 'static'
            || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        $isOffPermanen = $customer->status === 'inactive';
        $isIsolir      = $customer->service_status === 'isolir'
            || in_array($customer->status, ['off_sementara', 'suspended', 'temporarily_off'], true);

        try {
            if ($isStatic) {
                if (!$customer->ip_address) {
                    return ' (Sinkron MikroTik dilewati: IP static belum diisi.)';
                }
                if ($isOffPermanen) {
                    $ok = $this->mikrotikRemoveSimpleQueue($customer, $device);
                    return $ok ? ' MikroTik: Simple Queue dihapus (off permanen).' : ' Sinkron MikroTik gagal (hapus Simple Queue).';
                }
                if ($isIsolir) {
                    $ok = $this->mikrotikIsolateStaticIp($customer->ip_address, $device, $customer->name);
                    return $ok ? ' MikroTik: IP static diisolir.' : ' Sinkron MikroTik gagal (isolir IP static).';
                }
                $this->mikrotikRestoreStaticIp($customer->ip_address, $device);
                $ok = $this->mikrotikSyncSimpleQueue($customer, $device);
                return $ok ? ' MikroTik: Simple Queue disinkron (aktif).' : ' Sinkron MikroTik gagal (tulis Simple Queue).';
            }

            // PPPoE
            if (!$customer->pppoe_username) {
                return ' (Sinkron MikroTik dilewati: username PPPoE belum diisi.)';
            }
            if ($isOffPermanen) {
                $ok = $this->mikrotikDeleteUser($customer->pppoe_username, $device);
                return $ok
                    ? " MikroTik: PPPoE \"{$customer->pppoe_username}\" dihapus (off permanen)."
                    : ' Sinkron MikroTik gagal (hapus PPPoE).';
            }
            if ($isIsolir) {
                $ok = $this->mikrotikSetProfile($customer->pppoe_username, 'ISOLIR', $device, $customer);
                return $ok ? ' MikroTik: profil PPPoE diubah ke ISOLIR.' : ' Sinkron MikroTik gagal (set ISOLIR).';
            }
            // aktif → profil paket, buat/replace secret bila belum ada
            $profile = $customer->package?->mikrotik_profile ?? 'default';
            $ok = $this->mikrotikAddUser(
                $customer->pppoe_username,
                (string) $customer->pppoe_password,
                $profile,
                $device,
                $this->pppComment($customer),
                $customer->reseller_id
            );
            if ($ok) {
                return " MikroTik: PPPoE disinkron (profil: {$profile}).";
            }
            $reason = $this->lastMikrotikError ?: 'cek koneksi router';
            return ' Sinkron MikroTik gagal (tulis PPPoE — ' . $reason . ').';
        } catch (\Throwable $e) {
            \Log::warning('syncCustomerToMikrotik gagal cust=' . $customer->id . ': ' . $e->getMessage());
            return ' (Sinkron MikroTik gagal: ' . $e->getMessage() . ')';
        }
    }

    // ── Set Portal Password (dari admin) ────────────────────────────────────

    public function setPortalPassword(Request $request, Customer $customer)
    {
        $request->validate([
            'portal_password' => 'required|string|min:6|confirmed',
        ], [
            'portal_password.required'  => 'Password wajib diisi.',
            'portal_password.min'       => 'Password minimal 6 karakter.',
            'portal_password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $customer->update(['portal_password' => $request->portal_password]);

        return back()->with('success', 'Password portal pelanggan berhasil diatur.');
    }

    // ── Phone normalization ─────────────────────────────────────────────────
    // Delegate ke Customer::normalizePhoneNumber (single source of truth).
    // Handles: 08xxx → 628xxx | 628xxx → passthrough | 8xxx → 628xxx |
    //          empty → empty | format lain → 62 di-prepend

    private function normalizePhone(string $phone): string
    {
        return Customer::normalizePhoneNumber($phone);
    }

    // ── KTP Photo helper ────────────────────────────────────────────────────

    private function compressAndStoreKtp(\Illuminate\Http\UploadedFile $file): string
    {
        // Disimpan di disk PUBLIC supaya akses via /storage/ktp/... (lewat symlink) langsung
        // tanpa harus melewati SecureFileController. Lebih reliable di produksi.
        return $this->compressAndStore($file, 'ktp', 1200, 70, 'public');
    }

    // ── Mikrotik helpers ────────────────────────────────────────────────────

    private function mikrotikSetProfile(string $username, string $profile, ?MikrotikDevice $device = null, ?Customer $customer = null): bool
    {
        // Skema isolir RADIUS (admin & reseller — reseller kini pakai RADIUS bila device
        // use_radius; appliesTo() yang memutuskan). Samakan group RADIUS dgn profile MikroTik
        // (ISOLIR saat isolir / profile paket saat buka). Silent-fail.
        if ($customer && app(\App\Services\RadiusService::class)->appliesTo($customer)) {
            if (strcasecmp($profile, \App\Services\RadiusService::ISOLIR_GROUP) === 0) {
                app(\App\Services\RadiusService::class)->isolir($customer);
            } else {
                app(\App\Services\RadiusService::class)->openIsolir($customer);
            }
        }

        $service = new MikrotikService();
        if ($device) {
            // MikroTik use_radius → PPPoE ditangani RADIUS, JANGAN push ke MikroTik ini.
            if ($device->use_radius) return true;
            try {
                if ($service->connect($device)) {
                    $result = $service->setUserProfile($username, $profile);
                    $service->disconnect();
                    return $result;
                }
            } catch (\Throwable) {}
            return false;
        }
        // Mode RADIUS global: tanpa device = RADIUS murni (group sudah di-set di atas via appliesTo).
        if (setting('radius_global_mode', '0') === '1') return true;
        $changed = false;
        foreach (MikrotikDevice::where('is_active', true)->where('use_radius', false)->get() as $dev) {
            try {
                if ($service->connect($dev)) {
                    if ($service->setUserProfile($username, $profile)) $changed = true;
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }
        return $changed;
    }

    /**
     * Buat/sync Simple Queue di Mikrotik untuk pelanggan static IP.
     * Format max-limit Mikrotik: "<upload>/<download>" (Kbps + suffix M/K).
     */
    private function mikrotikSyncSimpleQueue(Customer $customer, ?MikrotikDevice $device): bool
    {
        if (!$customer->ip_address || !$customer->package) return false;
        $qd       = MikrotikService::buildQueueDataForPackage($customer->package);
        $maxLimit = $qd['max_limit'];
        $name     = $customer->customer_id ?: ('static-' . $customer->id);
        $service  = new MikrotikService();
        $devices  = $device ? collect([$device]) : MikrotikDevice::where('is_active', true)->get();
        // Pelanggan aktif → masuk address-list localnet; isolir → ISOLIR.
        $isActive = $customer->status === 'active' && ($customer->service_status ?? 'aktif') !== 'isolir';
        $ok = false;
        $this->lastMikrotikError = null;
        foreach ($devices as $dev) {
            try {
                if ($service->connect($dev)) {
                    if ($service->upsertSimpleQueue($name, $customer->ip_address, $maxLimit, $customer->name, $qd['opts'])) $ok = true;
                    // Firewall address-list sesuai status layanan
                    $service->applyStaticAddressList($customer->ip_address, $isActive, $customer->name);
                    $service->disconnect();
                } else {
                    $this->lastMikrotikError = $service->getLastError();
                }
            } catch (\Throwable $e) {
                $this->lastMikrotikError = $e->getMessage();
            }
        }
        return $ok;
    }

    private function mikrotikRemoveSimpleQueue(Customer $customer, ?MikrotikDevice $device): bool
    {
        $name    = $customer->customer_id ?: ('static-' . $customer->id);
        $service = new MikrotikService();
        $devices = $device ? collect([$device]) : MikrotikDevice::where('is_active', true)->get();
        $ok = false;
        foreach ($devices as $dev) {
            try {
                if ($service->connect($dev)) {
                    if ($service->deleteSimpleQueue($name)) $ok = true;
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }
        return $ok;
    }

    private function mikrotikIsolateStaticIp(string $ip, ?MikrotikDevice $device, string $comment = ''): bool
    {
        if (!$ip) return false;
        $service = new MikrotikService();
        $devices = $device ? collect([$device]) : MikrotikDevice::where('is_active', true)->get();
        $ok = false;
        foreach ($devices as $dev) {
            try {
                if ($service->connect($dev)) {
                    // Isolir: masuk ISOLIR, keluar localnet
                    if ($service->applyStaticAddressList($ip, false, $comment)) $ok = true;
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }
        return $ok;
    }

    private function mikrotikRestoreStaticIp(string $ip, ?MikrotikDevice $device): bool
    {
        if (!$ip) return false;
        $service = new MikrotikService();
        $devices = $device ? collect([$device]) : MikrotikDevice::where('is_active', true)->get();
        $ok = false;
        foreach ($devices as $dev) {
            try {
                if ($service->connect($dev)) {
                    // Reaktif: keluar ISOLIR, masuk localnet
                    if ($service->applyStaticAddressList($ip, true)) $ok = true;
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }
        return $ok;
    }

    private function mikrotikDeleteUser(string $username, ?MikrotikDevice $device = null): bool
    {
        $service = new MikrotikService();

        // Hapus hanya dari device yang ditugaskan ke pelanggan
        if ($device) {
            // MikroTik use_radius → secret dikelola RADIUS, JANGAN hapus /ppp/secret (tak ada
            // secret lokal / akan bentrok). Cukup kick sesi aktif agar pelanggan terputus.
            if ($device->use_radius) {
                try { if ($service->connect($device)) { $service->kickActiveSession($username); $service->disconnect(); } } catch (\Throwable) {}
                return true;
            }
            try {
                if ($service->connect($device)) {
                    $result = $service->deleteUser($username);
                    $service->disconnect();
                    return $result;
                }
            } catch (\Throwable) {}
            return false;
        }

        // Tidak ada device spesifik — coba semua device aktif (fallback untuk kasus lama).
        // Device radius hanya di-kick (tak dihapus secret-nya).
        $deleted = false;
        foreach (MikrotikDevice::where('is_active', true)->get() as $dev) {
            try {
                if ($service->connect($dev)) {
                    if ($dev->use_radius) $service->kickActiveSession($username);
                    elseif ($service->deleteUser($username)) $deleted = true;
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }
        return $deleted;
    }

    /**
     * Dorong perubahan kredensial PPPoE (username/password/device) ke MikroTik /ppp/secret.
     * Dipakai saat admin edit data koneksi pelanggan (updateTechnical & update).
     * - Kalau username/device berubah, secret lama dihapus dulu dari device lama.
     * - Profile mengikuti paket, atau "ISOLIR" bila pelanggan sedang terisolir.
     * Pemanggil WAJIB memuat relasi mikrotikDevice & package yang fresh sebelum memanggil.
     * Return potongan pesan status untuk flash message (kosong kalau tidak ada perubahan).
     */
    private function syncPppoeCredentialChange(Customer $customer, ?string $oldUsername, ?string $oldPassword, $oldDeviceId, $oldPackageId = null): string
    {
        if (!$customer->pppoe_username || !$customer->mikrotik_device_id) return '';

        $usernameChanged = $oldUsername !== $customer->pppoe_username;
        $passwordChanged = $oldPassword !== $customer->pppoe_password;
        $deviceChanged   = (int) $oldDeviceId !== (int) $customer->mikrotik_device_id;
        $packageChanged  = $oldPackageId !== null && (int) $oldPackageId !== (int) $customer->package_id;
        if (!$usernameChanged && !$passwordChanged && !$deviceChanged && !$packageChanged) return '';

        $isIsolir = $customer->service_status === 'isolir'
            || in_array($customer->status, ['suspended', 'temporarily_off', 'off_sementara'], true);
        $profile  = $isIsolir ? 'ISOLIR' : ($customer->package?->mikrotik_profile ?? 'default');

        // MikroTik use_radius → kredensial/profil DIKELOLA RADIUS. JANGAN push /ppp/secret
        // (bentrok). Observer sudah dual-write ke RADIUS; di sini cukup KICK sesi aktif
        // (username lama & baru) agar pelanggan redial & langsung pakai data/profil baru.
        $dev = $customer->mikrotikDevice;
        if ($dev && $dev->use_radius) {
            try {
                $radius = app(\App\Services\RadiusService::class);
                $radius->disconnectUser($customer->pppoe_username, $customer);
                if ($oldUsername && $usernameChanged) $radius->disconnectUser($oldUsername, $customer);
            } catch (\Throwable) {}
            return " Perubahan PPPoE \"{$customer->pppoe_username}\" diterapkan via RADIUS (sesi di-kick) — MikroTik " . ($dev->name ?? '') . " tidak disentuh.";
        }

        try {
            // Kalau HANYA paket (profile) yang berubah — username/password/device tetap —
            // cukup ubah profile pada secret yang sudah ada, tak perlu hapus+buat ulang.
            if ($packageChanged && !$usernameChanged && !$passwordChanged && !$deviceChanged) {
                $ok = $this->mikrotikSetProfile($customer->pppoe_username, $profile, $customer->mikrotikDevice, $customer);
                // Secret belum ada di MikroTik → buat baru dengan profile terbaru.
                if (!$ok) {
                    $ok = $this->mikrotikAddUser(
                        $customer->pppoe_username,
                        (string) $customer->pppoe_password,
                        $profile,
                        $customer->mikrotikDevice,
                        $this->pppComment($customer)
                    );
                }
                return $ok
                    ? " Profile PPPoE \"{$customer->pppoe_username}\" diubah ke \"{$profile}\" di MikroTik " . ($customer->mikrotikDevice?->name ?? '') . "."
                    : " Peringatan: gagal ubah profile PPPoE di MikroTik — cek koneksi.";
            }

            // Kalau username/device berubah, hapus secret lama dari device lama dulu
            if ($oldUsername && ($usernameChanged || $deviceChanged) && $oldDeviceId) {
                $this->mikrotikDeleteUser($oldUsername, MikrotikDevice::find($oldDeviceId));
            }

            $ok = $this->mikrotikAddUser(
                $customer->pppoe_username,
                (string) $customer->pppoe_password,
                $profile,
                $customer->mikrotikDevice,
                $this->pppComment($customer)
            );
            return $ok
                ? " PPPoE \"{$customer->pppoe_username}\" disinkronkan ke MikroTik " . ($customer->mikrotikDevice?->name ?? '') . "."
                : " Peringatan: gagal sync PPPoE ke MikroTik — cek koneksi.";
        } catch (\Throwable $e) {
            \Log::warning('syncPppoeCredentialChange gagal: ' . $e->getMessage());
            return ' Peringatan: gagal sync PPPoE ke MikroTik.';
        }
    }

    /**
     * Rekonsiliasi regional pelanggan ISP dengan regional paket terpilih.
     * Banyak paket bernama sama tapi beda regional, jadi pasangan pelanggan↔paket
     * wajib se-regional supaya profile/harga MikroTik tidak tertukar.
     *
     * - Pelanggan reseller: regional tidak dipakai → lewati.
     * - Paket tanpa regional (free/official): boleh untuk regional manapun → lewati.
     * - Regional pelanggan kosong: ikuti regional paket (auto-set).
     * - Regional pelanggan beda dengan paket: tolak (return pesan error).
     *
     * Mengubah $data['regional_id'] by-reference saat auto-set. Return pesan error / null.
     */
    private function reconcilePackageRegional(array &$data, bool $isReseller): ?string
    {
        if ($isReseller) return null;

        $pkg = Package::find($data['package_id'] ?? null);
        if (!$pkg || !$pkg->regional_id) return null;

        $custReg = $data['regional_id'] ?? null;
        if (empty($custReg)) {
            $data['regional_id'] = $pkg->regional_id;
            return null;
        }
        if ((int) $custReg !== (int) $pkg->regional_id) {
            return 'Paket "' . $pkg->name . '" berada di regional ' . ($pkg->regional?->name ?? '—')
                . ', tidak sesuai regional pelanggan. Pilih paket yang se-regional, atau samakan regional pelanggan.';
        }
        return null;
    }

    /**
     * Comment untuk PPPoE secret di MikroTik: "{ID pelanggan} {Nama}".
     * ID pelanggan disertakan supaya mudah dikenali langsung dari router.
     * (Spasi nanti disanitasi jadi dash oleh MikrotikService::buildComment.)
     */
    private function pppComment($customer): string
    {
        // Sumber tunggal: Customer::pppoeComment() = "ID - Nama - Zona".
        if ($customer instanceof \App\Models\Customer) {
            return $customer->pppoeComment();
        }
        // Fallback utk objek non-Customer (mis. prospect): ID + Nama + Zona bila ada.
        $parts = array_filter([
            trim((string) ($customer->customer_id ?? '')),
            trim((string) ($customer->name ?? '')),
            trim((string) ($customer->zone->name ?? '')),
        ], fn ($v) => $v !== '');
        return implode(' - ', $parts);
    }

    private function mikrotikAddUser(
        string $username,
        string $password,
        string $profile = 'default',
        ?MikrotikDevice $device = null,
        string $comment = '',
        ?int $profileResellerScope = null
    ): bool {
        $service = new MikrotikService();
        $this->lastMikrotikError = null;

        // Tambahkan hanya ke device yang ditugaskan ke pelanggan
        if ($device) {
            // MikroTik use_radius → secret ada di RADIUS, JANGAN push /ppp/secret ke MikroTik ini.
            if ($device->use_radius) return true;
            try {
                if ($service->connect($device)) {
                    $result = $service->addPPPoEUser($username, $password, $profile, 'pppoe', $comment, $profileResellerScope);
                    if (!$result) $this->lastMikrotikError = $service->getLastError();
                    $service->disconnect();
                    return $result;
                }
                $this->lastMikrotikError = $service->getLastError();
            } catch (\Throwable $e) {
                $this->lastMikrotikError = $e->getMessage();
            }
            return false;
        }

        // Mode RADIUS global: pelanggan tanpa device = RADIUS murni → JANGAN sebar secret ke
        // semua MikroTik. Secret sudah di RADIUS (observer). Cukup return true.
        if (setting('radius_global_mode', '0') === '1') return true;

        // Tidak ada device spesifik — coba semua device aktif (fallback untuk kasus lama)
        foreach (MikrotikDevice::where('is_active', true)->where('use_radius', false)->get() as $dev) {
            try {
                if ($service->connect($dev)) {
                    if ($service->addPPPoEUser($username, $password, $profile, 'pppoe', $comment, $profileResellerScope)) {
                        $service->disconnect();
                        return true;
                    }
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }
        return false;
    }
}
