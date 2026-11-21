<?php

namespace App\Http\Controllers;

use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\Package;
use App\Models\PaketChangeRequest;
use App\Models\PppoeProfile;
use App\Models\Reseller;
use App\Services\MikrotikService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ResellerPaketController extends Controller
{
    private function reseller(): Reseller
    {
        $user = Auth::user();
        $r    = Reseller::where('user_id', $user->id)->first();
        abort_unless($r, 404, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    /** Buat change request — reseller tidak modify data langsung. */
    private function createChangeRequest(string $entityType, string $action, ?int $entityId, ?array $newData, ?array $oldData = null): PaketChangeRequest
    {
        $r   = $this->reseller();
        $req = PaketChangeRequest::create([
            'reseller_id' => $r->id,
            'entity_type' => $entityType,
            'action'      => $action,
            'entity_id'   => $entityId,
            'new_data'    => $newData,
            'old_data'    => $oldData,
            'status'      => 'pending',
            'created_by'  => Auth::id(),
        ]);

        // Notifikasi ke admin — klik akan membuka halaman approval & highlight baris ini.
        try {
            $entityName = $newData['name'] ?? $newData['package']['name'] ?? $oldData['name'] ?? '';
            $url = route('kemitraan.paket.request.index', ['focus' => $req->id]);
            app(\App\Services\AppNotificationService::class)->notifyAdminPaketRequest(
                $r->name, $entityType, $action, $entityName, $url, $r->id
            );
        } catch (\Throwable) {}

        return $req;
    }

    /** Pending change requests by entity untuk indikator UI. */
    private function pendingMap(string $entityType): array
    {
        return PaketChangeRequest::where('reseller_id', $this->reseller()->id)
            ->where('entity_type', $entityType)
            ->where('status', 'pending')
            ->get(['id', 'action', 'entity_id'])
            ->keyBy(fn($r) => $r->entity_id ?? ('new_' . $r->id))
            ->toArray();
    }

    // ═══ PAKET INTERNET ═══════════════════════════════════════════════════════

    public function packageIndex()
    {
        $r             = $this->reseller();
        // Paket milik reseller sendiri. Hidden paket (oleh admin/sistem) tidak ditampilkan.
        $packages      = Package::where('reseller_id', $r->id)
            ->where('is_hidden', false)
            ->orderBy('price')
            ->get();
        // Paket resmi (official) — paket admin yang ditandai is_official=true (auto-share ke semua reseller).
        // Exclude is_hidden=true: paket yang di-hidden admin tidak boleh tampil di portal reseller.
        $officialPackages = Package::whereNull('reseller_id')
            ->where('is_official', true)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->orderBy('price')
            ->get();
        $pppoeProfiles = PppoeProfile::where('reseller_id', $r->id)->where('is_active', true)->orderBy('name')->get();
        $ipPools       = IpPool::where('reseller_id', $r->id)->orderBy('name')->get();
        $pendingMap    = $this->pendingMap('package');
        $pendingNew    = PaketChangeRequest::where('reseller_id', $r->id)
            ->whereIn('entity_type', ['package', 'bundled'])
            ->where('action', 'create')->where('status', 'pending')->latest()->get();

        // Pelanggan reseller per paket — untuk modal Detail
        $allPackageIds = $packages->pluck('id')->merge($officialPackages->pluck('id'))->unique()->all();
        $customersByPackage = \App\Models\Customer::where('reseller_id', $r->id)
            ->whereIn('package_id', $allPackageIds)
            ->orderBy('name')
            ->get(['id', 'name', 'customer_id', 'package_id', 'status', 'service_status'])
            ->groupBy('package_id');

        return view('reseller_portal.paket.package-index', compact(
            'packages', 'officialPackages', 'pppoeProfiles', 'ipPools', 'pendingMap', 'pendingNew', 'customersByPackage'
        ));
    }

    private function packageRules(): array
    {
        return [
            'name'             => 'required|string|max:150',
            'description'      => 'nullable|string|max:500',
            'type'             => 'required|in:pppoe,static,hotspot',
            'price'            => 'required|numeric|min:0',
            'billing_cycle'    => 'required|integer|min:1',
            'mikrotik_profile' => 'nullable|string|max:100',
            'speed_limit'      => 'nullable|string|max:100',
            'is_active'        => 'nullable|boolean',
        ];
    }

    public function packageStore(Request $request)
    {
        $hasPool    = !empty($request->input('pool.name'));
        $hasProfile = !empty($request->input('profile.name'));

        if ($hasPool || $hasProfile) {
            $pkgData          = $request->validate($this->packageRules());
            $pkgData['is_active'] = (bool) ($pkgData['is_active'] ?? true);

            $bundledData = ['package' => $pkgData];

            if ($hasPool) {
                $poolValidated = $request->validate([
                    'pool.name'    => 'required|string|max:100',
                    'pool.ranges'  => 'required|string|max:1000',
                    'pool.comment' => 'nullable|string|max:500',
                ]);
                $bundledData['pool'] = $poolValidated['pool'];
            }

            if ($hasProfile) {
                $profRules = [];
                foreach ($this->profileRules(true) as $field => $rule) {
                    $profRules["profile.{$field}"] = $rule;
                }
                $profValidated = $request->validate($profRules);
                $profData = $profValidated['profile'];
                $profData['priority'] = !empty($profData['priority'] ?? null) ? (int) $profData['priority'] : 8;
                $bundledData['profile'] = $profData;
            }

            $this->createChangeRequest('bundled', 'create', null, $bundledData);
            return redirect()->route('reseller.paket.package.index')->with('success', 'Permintaan tambah paket (beserta profile dan pool) dikirim ke admin untuk persetujuan.');
        }

        $data = $request->validate($this->packageRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $this->createChangeRequest('package', 'create', null, $data);
        return redirect()->route('reseller.paket.package.index')->with('success', 'Permintaan tambah paket dikirim ke admin untuk persetujuan.');
    }

    public function packageUpdate(Request $request, Package $package)
    {
        $r = $this->reseller();
        abort_unless($package->reseller_id === $r->id, 403);
        $data = $request->validate($this->packageRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $this->createChangeRequest('package', 'update', $package->id, $data, $package->only(array_keys($this->packageRules())));
        return redirect()->route('reseller.paket.package.index')->with('success', "Permintaan edit paket {$package->name} dikirim ke admin.");
    }

    public function packageDestroy(Package $package)
    {
        $r = $this->reseller();
        abort_unless($package->reseller_id === $r->id, 403);
        $this->createChangeRequest('package', 'delete', $package->id, null, $package->only(array_keys($this->packageRules())));
        return redirect()->route('reseller.paket.package.index')->with('success', "Permintaan hapus paket {$package->name} dikirim ke admin.");
    }

    // ═══ PROFILE MIKROTIK ═════════════════════════════════════════════════════

    public function profileIndex()
    {
        $r          = $this->reseller();
        $profiles   = PppoeProfile::where('reseller_id', $r->id)->orderBy('name')->get();
        $ipPools    = IpPool::where('reseller_id', $r->id)->orderBy('name')->get();

        // Gabungkan dengan profile/pool sistem (ISOLIR) + dari Paket Official.
        // Semua read-only di portal reseller; dikelola admin.
        $isolirSvc   = app(\App\Services\IsolirSyncService::class);
        $officialSvc = app(\App\Services\OfficialPackageSyncService::class);

        $sysProfiles = collect();
        if ($isolirProfile = $isolirSvc->getIsolirProfile()) $sysProfiles->push($isolirProfile);
        $sysProfiles = $sysProfiles->merge($officialSvc->officialProfiles());

        $sysPools = collect();
        if ($isolirPool = $isolirSvc->getIsolirPool()) $sysPools->push($isolirPool);
        $sysPools = $sysPools->merge($officialSvc->officialPools());

        $profiles = $sysProfiles->merge($profiles)->unique('id')->values();
        $ipPools  = $sysPools->merge($ipPools)->unique('id')->values();

        $pendingMap = $this->pendingMap('profile');
        $pendingNew = PaketChangeRequest::where('reseller_id', $r->id)->where('entity_type', 'profile')->where('action', 'create')->where('status', 'pending')->latest()->get();
        return view('reseller_portal.paket.profile-index', compact('profiles', 'ipPools', 'pendingMap', 'pendingNew'));
    }

    private function profileRules(bool $strict = false): array
    {
        $req = $strict ? 'required' : 'nullable';
        return [
            'name'                  => 'required|string|max:100',
            'rate_limit_up'         => 'required|string|max:30',
            'rate_limit_down'       => 'required|string|max:30',
            'burst_limit_up'        => $req . '|string|max:30',
            'burst_limit_down'      => $req . '|string|max:30',
            'burst_threshold_up'    => $req . '|string|max:30',
            'burst_threshold_down'  => $req . '|string|max:30',
            'burst_time'            => $req . '|string|max:20',
            'priority'              => $req . '|integer|min:1|max:8',
            'limit_at_up'           => $req . '|string|max:30',
            'limit_at_down'         => $req . '|string|max:30',
            'local_address'         => $req . '|string|max:45',
            'remote_address'        => $req . '|string|max:100',
            'dns_1'                 => 'nullable|string|max:45',
            'dns_2'                 => 'nullable|string|max:45',
            'session_timeout'       => $req . '|string|max:30',
            'idle_timeout'          => $req . '|string|max:30',
            'description'           => 'nullable|string|max:500',
            'is_active'             => 'nullable|boolean',
        ];
    }

    public function profileStore(Request $request)
    {
        $data = $request->validate($this->profileRules(true));
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['priority']  = !empty($data['priority'] ?? null) ? (int) $data['priority'] : 8;
        if (empty($data['dns_1'])) $data['dns_1'] = '103.250.14.251';
        if (empty($data['dns_2'])) $data['dns_2'] = '103.250.14.252';
        $this->createChangeRequest('profile', 'create', null, $data);
        return back()->with('success', 'Permintaan tambah profile dikirim ke admin untuk persetujuan.');
    }

    public function profileUpdate(Request $request, PppoeProfile $profile)
    {
        $r = $this->reseller();
        abort_unless($profile->reseller_id === $r->id, 403);
        $data = $request->validate($this->profileRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        // Auto-fill DNS default kalau dikosongkan saat edit
        if (empty($data['dns_1'])) $data['dns_1'] = '103.250.14.251';
        if (empty($data['dns_2'])) $data['dns_2'] = '103.250.14.252';
        $this->createChangeRequest('profile', 'update', $profile->id, $data, $profile->only(array_keys($this->profileRules())));
        return back()->with('success', "Permintaan edit profile {$profile->name} dikirim ke admin.");
    }

    public function profileDestroy(PppoeProfile $profile)
    {
        $r = $this->reseller();
        abort_unless($profile->reseller_id === $r->id, 403);
        $this->createChangeRequest('profile', 'delete', $profile->id, null, $profile->only(array_keys($this->profileRules())));
        return back()->with('success', "Permintaan hapus profile {$profile->name} dikirim ke admin.");
    }

    /** Sync tetap langsung (bukan ubah data, hanya push existing). */
    public function profileSync()
    {
        $r        = $this->reseller();
        $profiles = PppoeProfile::where('reseller_id', $r->id)->where('is_active', true)->get();
        $devices  = MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->get();

        // Sertakan ISOLIR + profile Official (dari paket admin is_official=true) — wajib ada di setiap MikroTik reseller
        $sysProfiles = collect();
        if ($isolirProfile = app(\App\Services\IsolirSyncService::class)->getIsolirProfile()) {
            $sysProfiles->push($isolirProfile);
        }
        $sysProfiles = $sysProfiles->merge(app(\App\Services\OfficialPackageSyncService::class)->officialProfiles());
        $profiles    = $sysProfiles->merge($profiles)->unique('id')->values();

        if ($profiles->isEmpty()) return back()->with('error', 'Tidak ada profile aktif.');
        if ($devices->isEmpty())  return back()->with('error', 'Tidak ada MikroTik aktif milik Anda.');

        $svc = new MikrotikService();
        $synced = 0; $failed = 0; $failedNames = [];
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) { $failed++; $failedNames[] = $dev->name; continue; }
                foreach ($profiles as $p) {
                    $rateLimit = $p->rate_limit;
                    $extra = array_filter([
                        'local-address'   => $p->local_address,
                        'remote-address'  => $p->remote_address,
                        'dns-server'      => $p->effectiveDnsServer(),
                        'session-timeout' => $p->session_timeout,
                        'idle-timeout'    => $p->idle_timeout,
                        'comment'         => $p->description,
                    ]);
                    $svc->updateProfile($p->name, $rateLimit, $extra);
                }
                $svc->disconnect();
                $synced++;
            } catch (\Throwable) { $failed++; $failedNames[] = $dev->name; }
        }
        $msg = "Sinkronisasi profile: {$profiles->count()} profile × {$devices->count()} MikroTik. Sukses {$synced}, gagal {$failed}.";
        if ($failedNames) $msg .= ' (' . implode(', ', $failedNames) . ')';
        return back()->with($failed ? 'error' : 'success', $msg);
    }

    // ═══ IP POOL ══════════════════════════════════════════════════════════════

    public function poolIndex()
    {
        $r          = $this->reseller();
        $pools      = IpPool::where('reseller_id', $r->id)->orderBy('name')->get();
        $devices    = MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->orderBy('name')->get();

        // Gabungkan dengan pool sistem (ISOLIR) + dari Paket Official — read-only.
        $isolirSvc   = app(\App\Services\IsolirSyncService::class);
        $officialSvc = app(\App\Services\OfficialPackageSyncService::class);

        $sysPools = collect();
        if ($isolirPool = $isolirSvc->getIsolirPool()) $sysPools->push($isolirPool);
        $sysPools = $sysPools->merge($officialSvc->officialPools());

        $pools = $sysPools->merge($pools)->unique('id')->values();

        $pendingMap = $this->pendingMap('pool');
        $pendingNew = PaketChangeRequest::where('reseller_id', $r->id)->where('entity_type', 'pool')->where('action', 'create')->where('status', 'pending')->latest()->get();
        return view('reseller_portal.paket.pool-index', compact('pools', 'devices', 'pendingMap', 'pendingNew'));
    }

    private function poolRules(): array
    {
        return [
            'name'    => 'required|string|max:100',
            'ranges'  => 'required|string|max:1000',
            'comment' => 'nullable|string|max:500',
        ];
    }

    public function poolStore(Request $request)
    {
        $data = $request->validate($this->poolRules());
        $this->createChangeRequest('pool', 'create', null, $data);
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'name' => $data['name'], 'message' => 'Permintaan tambah IP Pool dikirim ke admin untuk persetujuan.', 'pending' => true]);
        }
        return back()->with('success', 'Permintaan tambah IP Pool dikirim ke admin untuk persetujuan.');
    }

    public function poolUpdate(Request $request, IpPool $pool)
    {
        $r = $this->reseller();
        abort_unless($pool->reseller_id === $r->id, 403);
        $data = $request->validate($this->poolRules());
        $this->createChangeRequest('pool', 'update', $pool->id, $data, $pool->only(['name', 'ranges', 'comment']));
        return back()->with('success', "Permintaan edit pool {$pool->name} dikirim ke admin.");
    }

    public function poolDestroy(IpPool $pool)
    {
        $r = $this->reseller();
        abort_unless($pool->reseller_id === $r->id, 403);
        $this->createChangeRequest('pool', 'delete', $pool->id, null, $pool->only(['name', 'ranges', 'comment']));
        return back()->with('success', "Permintaan hapus pool {$pool->name} dikirim ke admin.");
    }

    public function poolSync()
    {
        $r       = $this->reseller();
        $pools   = IpPool::where('reseller_id', $r->id)->get();
        $devices = MikrotikDevice::where('reseller_id', $r->id)->where('is_active', true)->get();

        // Sertakan ISOLIR + pool Official (dari paket admin is_official=true) — wajib ada di setiap MikroTik reseller
        $sysPools = collect();
        if ($isolirPool = app(\App\Services\IsolirSyncService::class)->getIsolirPool()) {
            $sysPools->push($isolirPool);
        }
        $sysPools = $sysPools->merge(app(\App\Services\OfficialPackageSyncService::class)->officialPools());
        $pools    = $sysPools->merge($pools)->unique('id')->values();

        if ($pools->isEmpty())   return back()->with('error', 'Tidak ada IP Pool untuk disinkronkan.');
        if ($devices->isEmpty()) return back()->with('error', 'Tidak ada MikroTik aktif milik Anda.');

        $svc = new MikrotikService();
        $synced = 0; $failed = 0; $failedNames = [];
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) { $failed++; $failedNames[] = $dev->name; continue; }
                foreach ($pools as $p) {
                    $ok = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                    if ($ok) {
                        // Address-list target: ISOLIR pool → ISOLIR, lainnya → localnet
                        $listName = \App\Services\IsolirSyncService::isIsolirName($p->name)
                            ? MikrotikService::LIST_ISOLIR
                            : MikrotikService::LIST_ACTIVE;
                        $svc->addPoolRangesToAddressList($listName, $p->ranges, 'pool ' . $p->name);
                    }
                }
                $svc->disconnect();
                $synced++;
            } catch (\Throwable) { $failed++; $failedNames[] = $dev->name; }
        }
        $msg = "Sinkronisasi IP Pool: {$pools->count()} pool × {$devices->count()} MikroTik. Sukses {$synced}, gagal {$failed}.";
        if ($failedNames) $msg .= ' (' . implode(', ', $failedNames) . ')';
        return back()->with($failed ? 'error' : 'success', $msg);
    }

    // ═══ ADDONS RESELLER ══════════════════════════════════════════════════════
    // CRUD addon milik reseller pemilik. Berbeda dari paket/profile/pool yang
    // butuh approval admin, addon di-edit langsung oleh reseller (lokal data).

    public function addonIndex()
    {
        $r      = $this->reseller();
        $addons = \App\Models\Addon::where('reseller_id', $r->id)
            ->orderBy('sort_order')->orderBy('name')->get();
        return view('reseller_portal.paket.addons', compact('addons'));
    }

    private function addonRules(): array
    {
        return [
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'price'       => 'required|numeric|min:0',
            'is_active'   => 'nullable|boolean',
            'sort_order'  => 'nullable|integer|min:0',
        ];
    }

    public function addonStore(Request $request)
    {
        $r    = $this->reseller();
        $data = $request->validate($this->addonRules());
        $data['reseller_id'] = $r->id;
        $data['is_active']   = (bool) ($data['is_active'] ?? true);
        $data['sort_order']  = $data['sort_order'] ?? 0;
        \App\Models\Addon::create($data);
        return back()->with('success', "Addon \"{$data['name']}\" berhasil ditambahkan.");
    }

    public function addonUpdate(Request $request, \App\Models\Addon $addon)
    {
        $r = $this->reseller();
        abort_unless($addon->reseller_id === $r->id, 403);
        $data = $request->validate($this->addonRules());
        $data['is_active']  = (bool) ($data['is_active'] ?? false);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $addon->update($data);
        return back()->with('success', "Addon \"{$addon->name}\" diperbarui.");
    }

    public function addonDestroy(\App\Models\Addon $addon)
    {
        $r = $this->reseller();
        abort_unless($addon->reseller_id === $r->id, 403);
        $name = $addon->name;
        $addon->delete();
        return back()->with('success', "Addon \"{$name}\" dihapus.");
    }
}
