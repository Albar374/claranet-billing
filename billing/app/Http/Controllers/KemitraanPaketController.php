<?php

namespace App\Http\Controllers;

use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\Package;
use App\Models\PaketChangeRequest;
use App\Models\PppoeProfile;
use App\Models\Reseller;
use App\Models\Zone;
use App\Services\MikrotikService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KemitraanPaketController extends Controller
{
    private function resellerList()
    {
        return Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
    }

    // ═══ PAKET INTERNET RESELLER ══════════════════════════════════════════════

    public function packageIndex(Request $request)
    {
        $resellerId = $request->input('reseller_id');
        $search     = trim((string) $request->input('q', ''));
        $status     = $request->input('status'); // 'active' | 'inactive' | null
        $type       = $request->input('type');   // 'pppoe' | 'static' | 'hotspot' | null
        $perPage    = in_array((int) $request->input('per_page'), [10, 25, 50, 100]) ? (int) $request->input('per_page') : 10;

        $packages = Package::with('reseller')
            ->whereNotNull('reseller_id')
            ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
            ->when($status === 'active',   fn($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($type,                  fn($q) => $q->where('type', $type))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('speed_limit', 'like', "%{$search}%")
                      ->orWhere('mikrotik_profile', 'like', "%{$search}%")
                      ->orWhereHas('reseller', fn($r) => $r->where('name', 'like', "%{$search}%"));
                });
            })
            ->withCount('customers')
            ->orderBy('reseller_id')
            ->orderBy('price')
            ->paginate($perPage)
            ->withQueryString();

        $resellers     = $this->resellerList();
        // Profile per-reseller untuk dropdown di modal (di-group via JS)
        $pppoeProfiles = PppoeProfile::whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->get();
        return view('kemitraan.paket.package-index', compact(
            'packages', 'resellers', 'resellerId', 'pppoeProfiles',
            'search', 'status', 'type', 'perPage'
        ));
    }

    private function packageRules(): array
    {
        return [
            'reseller_id'      => 'required|exists:resellers,id',
            'name'             => 'required|string|max:150',
            'description'      => 'nullable|string|max:500',
            'type'             => 'required|in:pppoe,static,hotspot',
            'price'            => 'required|numeric|min:0',
            'billing_cycle'    => 'required|integer|min:1',
            'mikrotik_profile' => 'nullable|string|max:100',
            'speed_limit'      => 'nullable|string|max:100',
            'is_active'        => 'nullable|boolean',
            'is_hidden'        => 'nullable|boolean',
        ];
    }

    /**
     * Detail satu paket reseller — tampilkan info paket, pemilik reseller, dan pelanggan terkait.
     */
    public function packageShow(Package $package)
    {
        abort_if(!$package->reseller_id, 422, 'Paket ini bukan milik reseller.');
        $package->load('reseller');

        $customers = \App\Models\Customer::with(['zone', 'mikrotikDevice'])
            ->where('package_id', $package->id)
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'customers' => \App\Models\Customer::where('package_id', $package->id)->count(),
            'active'    => \App\Models\Customer::where('package_id', $package->id)->where('status', 'active')->count(),
            'isolir'    => \App\Models\Customer::where('package_id', $package->id)->where('service_status', 'isolir')->count(),
            'invoices'  => \App\Models\Invoice::where('package_id', $package->id)->count(),
            'revenue'   => \App\Models\Invoice::where('package_id', $package->id)->where('status', 'paid')->sum('total_amount'),
        ];

        return view('kemitraan.paket.package-show', compact('package', 'customers', 'stats'));
    }

    public function packageStore(Request $request)
    {
        $data = $request->validate($this->packageRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['is_hidden'] = (bool) ($data['is_hidden'] ?? false);
        Package::create($data);
        return redirect()->route('kemitraan.paket.package.index')->with('success', 'Paket reseller berhasil ditambahkan.');
    }

    public function packageUpdate(Request $request, Package $package)
    {
        abort_if(!$package->reseller_id, 422, 'Paket ini bukan milik reseller.');
        $data = $request->validate($this->packageRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['is_hidden'] = (bool) ($data['is_hidden'] ?? false);
        $package->update($data);
        return redirect()->route('kemitraan.paket.package.index')->with('success', "Paket {$package->name} diperbarui.");
    }

    public function packageDestroy(Package $package)
    {
        abort_if(!$package->reseller_id, 422, 'Bukan paket reseller.');
        [$ok, $msg] = $this->tryDeletePackage($package);
        return back()->with($ok ? 'success' : 'error', $msg);
    }

    public function packageBulkDestroy(Request $request)
    {
        $ids = collect($request->input('ids', []))->filter()->map(fn($id) => (int) $id)->all();
        if (empty($ids)) return back()->with('error', 'Tidak ada paket yang dipilih.');

        $packages = Package::whereIn('id', $ids)->whereNotNull('reseller_id')->get();
        $okCount = 0; $blocked = [];
        foreach ($packages as $pkg) {
            [$ok, $msg] = $this->tryDeletePackage($pkg);
            if ($ok) {
                $okCount++;
            } else {
                $blocked[] = "{$pkg->name}: {$msg}";
            }
        }

        $summary = "{$okCount} paket dihapus.";
        if ($blocked) $summary .= ' Tidak bisa dihapus: ' . implode(' | ', $blocked);
        return back()->with($okCount > 0 ? 'success' : 'error', $summary);
    }

    /**
     * Coba hapus paket reseller. Tolak jika masih dipakai customer/prospect/invoice/installation request.
     * Saat dihapus: detach dari pivot reseller_packages biar tidak gantung.
     */
    private function tryDeletePackage(Package $package): array
    {
        $custCount    = \App\Models\Customer::where('package_id', $package->id)->count();
        $prospectCnt  = \App\Models\ProspectCustomer::where('package_id', $package->id)->count();
        $invoiceCnt   = \App\Models\Invoice::where('package_id', $package->id)->count();
        $installCnt   = \DB::table('installation_requests')->where('package_id', $package->id)->count();

        $usage = [];
        if ($custCount)   $usage[] = "{$custCount} pelanggan";
        if ($prospectCnt) $usage[] = "{$prospectCnt} prospek";
        if ($invoiceCnt)  $usage[] = "{$invoiceCnt} invoice";
        if ($installCnt)  $usage[] = "{$installCnt} permintaan instalasi";

        if ($usage) {
            return [false, 'masih dipakai ' . implode(', ', $usage)];
        }

        try {
            \DB::table('reseller_packages')->where('package_id', $package->id)->delete();
            $package->delete();
            return [true, "Paket {$package->name} dihapus."];
        } catch (\Throwable $e) {
            return [false, $e->getMessage()];
        }
    }

    /** Download template paket reseller. */
    public function packageTemplate(Request $request)
    {
        // Admin bisa pre-filter reseller untuk export data existing
        $resellerId = $request->input('reseller_id');
        $mode       = $resellerId ? 'reseller' : 'kemitraan';
        $fname      = $resellerId
            ? 'paket-reseller-' . $resellerId . '.xlsx'
            : 'paket-reseller-template.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\PackageTemplateExport($mode, $resellerId ? (int) $resellerId : null),
            $fname
        );
    }

    /**
     * Import paket reseller.
     * Jika reseller_id dipilih di form → semua baris di-assign ke reseller itu.
     * Jika tidak dipilih → wajib ada kolom "reseller" di tiap baris.
     */
    public function packageImport(Request $request)
    {
        $request->validate([
            'file'        => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'reseller_id' => 'nullable|exists:resellers,id',
        ]);

        $resellerId = $request->input('reseller_id') ? (int) $request->input('reseller_id') : null;
        $importer   = new \App\Imports\PackageImport(
            forcedResellerId: $resellerId,
            allowResellerColumn: $resellerId === null,
        );
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $msg = "{$importer->created} paket reseller berhasil ditambahkan.";
        if ($importer->skipped > 0) {
            $msg .= " {$importer->skipped} dilewati: " . implode(' | ', array_slice($importer->errors, 0, 5));
        }
        return redirect()->route('kemitraan.paket.package.index')->with($importer->created > 0 ? 'success' : 'error', $msg);
    }

    // ═══ PROFILE MIKROTIK RESELLER ════════════════════════════════════════════

    public function profileIndex(Request $request)
    {
        $resellerId = $request->input('reseller_id');
        $search     = trim((string) $request->input('q', ''));
        $status     = $request->input('status'); // 'active' | 'inactive' | null
        $perPage    = in_array((int) $request->input('per_page'), [10, 25, 50, 100]) ? (int) $request->input('per_page') : 15;

        $profiles = PppoeProfile::with('reseller')
            ->whereNotNull('reseller_id')
            ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
            ->when($status === 'active',   fn($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('rate_limit_up', 'like', "%{$search}%")
                      ->orWhere('rate_limit_down', 'like', "%{$search}%")
                      ->orWhere('remote_address', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('reseller', fn($r) => $r->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('reseller_id')->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $resellers = $this->resellerList();
        $ipPools   = IpPool::whereNotNull('reseller_id')->orderBy('name')->get();
        $mikrotikByReseller = MikrotikDevice::whereNotNull('reseller_id')
            ->where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'reseller_id'])
            ->groupBy('reseller_id')
            ->map(fn($devs) => $devs->map(fn($d) => ['id' => $d->id, 'name' => $d->name])->values());

        // ISOLIR system profile (admin canonical) — di-push otomatis ke setiap Mikrotik reseller
        $isolirProfile = app(\App\Services\IsolirSyncService::class)->getIsolirProfile();

        return view('kemitraan.paket.profile-index', compact(
            'profiles', 'resellers', 'resellerId', 'ipPools', 'mikrotikByReseller', 'isolirProfile',
            'search', 'status', 'perPage'
        ));
    }

    private function profileRules(): array
    {
        return [
            'reseller_id'           => 'required|exists:resellers,id',
            'name'                  => 'required|string|max:100',
            'rate_limit_up'         => 'required|string|max:30',
            'rate_limit_down'       => 'required|string|max:30',
            'burst_limit_up'        => 'nullable|string|max:30',
            'burst_limit_down'      => 'nullable|string|max:30',
            'burst_threshold_up'    => 'nullable|string|max:30',
            'burst_threshold_down'  => 'nullable|string|max:30',
            'burst_time'            => 'nullable|string|max:20',
            'priority'              => 'nullable|integer|min:1|max:8',
            'limit_at_up'           => 'nullable|string|max:30',
            'limit_at_down'         => 'nullable|string|max:30',
            'local_address'         => 'nullable|string|max:45',
            'remote_address'        => 'nullable|string|max:100',
            'dns_1'                 => 'nullable|string|max:45',
            'dns_2'                 => 'nullable|string|max:45',
            'session_timeout'       => 'nullable|string|max:30',
            'idle_timeout'          => 'nullable|string|max:30',
            'description'           => 'nullable|string|max:500',
            'is_active'             => 'nullable|boolean',
        ];
    }

    public function profileStore(Request $request)
    {
        $data = $request->validate($this->profileRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        if (empty($data['dns_1'])) $data['dns_1'] = '103.250.14.251';
        if (empty($data['dns_2'])) $data['dns_2'] = '103.250.14.252';
        $profile = PppoeProfile::create($data);
        return back()->with('success', 'Profile Mikrotik berhasil ditambahkan.' . $this->autoSyncProfileToReseller($profile));
    }

    public function profileUpdate(Request $request, PppoeProfile $profile)
    {
        abort_if(!$profile->reseller_id, 422);
        $data = $request->validate($this->profileRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $profile->update($data);
        return back()->with('success', "Profile {$profile->name} diperbarui." . $this->autoSyncProfileToReseller($profile));
    }

    public function profileDestroy(PppoeProfile $profile)
    {
        if (!$profile->reseller_id) {
            return back()->with('error', 'Profile ini bukan milik reseller — tidak bisa dihapus dari halaman kemitraan.');
        }
        if (\App\Services\IsolirSyncService::isIsolirName($profile->name)) {
            return back()->with('error', 'Profile ISOLIR adalah profile sistem dan tidak boleh dihapus.');
        }
        try {
            $name    = $profile->name;
            $syncMsg = $this->autoSyncProfileToReseller($profile, delete: true);
            $profile->delete();
            return back()->with('success', "Profile {$name} dihapus." . $syncMsg);
        } catch (\Throwable $e) {
            \Log::warning('Profile reseller destroy failed', ['profile_id' => $profile->id, 'error' => $e->getMessage()]);
            return back()->with('error', 'Gagal menghapus profile: ' . $e->getMessage());
        }
    }

    public function profileBulkDestroy(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu profile untuk dihapus.');
        }
        $profiles = PppoeProfile::whereNotNull('reseller_id')
            ->whereIn('id', $ids)
            ->whereRaw('UPPER(name) <> ?', [\App\Services\IsolirSyncService::ISOLIR_NAME])
            ->get();
        if ($profiles->isEmpty()) {
            return back()->with('error', 'Tidak ada profile reseller yang cocok untuk dihapus (ISOLIR & profile admin diabaikan).');
        }

        $deleted = 0; $failed = 0; $errors = [];
        foreach ($profiles as $p) {
            try {
                $this->autoSyncProfileToReseller($p, delete: true);
                $p->delete();
                $deleted++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = "{$p->name}: " . $e->getMessage();
                \Log::warning('Profile bulk delete failed', ['profile_id' => $p->id, 'error' => $e->getMessage()]);
            }
        }
        $msg = "{$deleted} profile dihapus.";
        if ($failed > 0) $msg .= " {$failed} gagal: " . implode('; ', array_slice($errors, 0, 3));
        return back()->with($deleted > 0 ? 'success' : 'error', $msg);
    }

    public function profileTemplate()
    {
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\PppoeProfileTemplateExport(),
            'template-profile-reseller.xlsx'
        );
    }

    public function profileImport(Request $request)
    {
        $request->validate([
            'reseller_id' => 'required|exists:resellers,id',
            'file'        => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $resellerId = (int) $request->reseller_id;
        $importer   = new \App\Imports\ResellerPppoeProfileImport($resellerId);
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $profiles = PppoeProfile::whereIn('id', $importer->savedIds)->get();
        foreach ($profiles as $profile) {
            $this->autoSyncProfileToReseller($profile);
        }

        $msg = "Import selesai: {$importer->created} dibuat, {$importer->updated} diperbarui.";
        if ($importer->errors) $msg .= ' Peringatan: ' . implode('; ', $importer->errors);
        return back()->with($importer->errors ? 'error' : 'success', $msg);
    }

    public function profileSync(Request $request)
    {
        \Log::info('[profileSync] start', [
            'user_id'       => auth()->id(),
            'company_id'    => auth()->user()->company_id ?? null,
            'c_flag'        => $request->input('c') ?? $request->query('c'),
            'default_db'    => \DB::getDefaultConnection(),
            'reseller_id'   => $request->input('reseller_id'),
        ]);

        $request->validate(['reseller_id' => 'nullable|exists:resellers,id']);
        $resellerId = $request->input('reseller_id');

        // Bulk mode: tidak pilih reseller → sync SEMUA reseller aktif
        if (empty($resellerId)) {
            return $this->profileSyncBulk();
        }

        $resellerId = (int) $resellerId;
        $reseller   = Reseller::find($resellerId);
        if (!$reseller) return back()->with('error', 'Reseller tidak ditemukan.');

        $profiles   = PppoeProfile::where('reseller_id', $resellerId)->where('is_active', true)->get();
        $devices    = MikrotikDevice::where('reseller_id', $resellerId)->where('is_active', true)->get();

        // Pool reseller WAJIB ada di Mikrotik SEBELUM profile, karena profile
        // punya remote_address yang reference nama pool. Tanpa pool, push profile
        // akan gagal "no such item" di Mikrotik.
        $pools = IpPool::where('reseller_id', $resellerId)->get();

        if ($devices->isEmpty())  return back()->with('error', "[{$reseller->name}] Belum ada MikroTik aktif. Tambahkan device dulu.");
        if ($profiles->isEmpty() && $pools->isEmpty()) return back()->with('error', "[{$reseller->name}] Tidak ada profile / pool untuk di-sync.");

        $svc = new MikrotikService();
        $devOk = 0; $devFail = 0;
        $profOk = 0; $profFail = 0;
        $poolOk = 0; $poolFail = 0;
        $errors = [];

        // 1️⃣ ISOLIR push dulu (profile + pool sistem) supaya skema isolir tersedia
        $isolirRes = app(\App\Services\IsolirSyncService::class)->syncToResellerMikrotiks($resellerId);

        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $devFail++;
                    $errors[] = "{$dev->name} ({$dev->host}:{$dev->port}): " . ($svc->getLastError() ?: 'gagal konek');
                    \Log::warning('[profileSync] connect failed', ['device' => $dev->id, 'host' => $dev->host, 'reason' => $svc->getLastError()]);
                    continue;
                }

                $perDeviceFail = 0;

                // 2️⃣ Push pool dulu (dependency profile)
                foreach ($pools as $p) {
                    $ok = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                    if ($ok) {
                        $svc->addPoolRangesToAddressList($this->poolAddressList($p), $p->ranges, 'pool ' . $p->name);
                        $poolOk++;
                    } else {
                        $poolFail++;
                        $perDeviceFail++;
                        $errors[] = "{$dev->name} → pool {$p->name}: " . ($svc->getLastError() ?: 'unknown');
                    }
                }

                // 3️⃣ Push profile setelah pool tersedia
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
                    $ok = $svc->updateProfile($p->name, $rateLimit, $extra);
                    if ($ok) {
                        $profOk++;
                    } else {
                        $profFail++;
                        $perDeviceFail++;
                        $errors[] = "{$dev->name} → profile {$p->name}: " . ($svc->getLastError() ?: 'unknown');
                    }
                }
                $svc->disconnect();
                $perDeviceFail > 0 ? $devFail++ : $devOk++;
            } catch (\Throwable $e) {
                $devFail++;
                $errors[] = "{$dev->name}: " . $e->getMessage();
                \Log::warning('[profileSync] error', ['device' => $dev->id, 'host' => $dev->host, 'error' => $e->getMessage()]);
            }
        }

        $msg = "[{$reseller->name}] Sync ke {$devices->count()} MikroTik: profile {$profOk}/" . ($profOk + $profFail)
            . ", pool {$poolOk}/" . ($poolOk + $poolFail) . " berhasil.";
        if ($errors) $msg .= ' Detail: ' . implode(' | ', array_slice($errors, 0, 5));
        $msg .= " ISOLIR: {$isolirRes['ok']}/{$isolirRes['total']}.";
        return back()->with(($profFail > 0 || $poolFail > 0 || $devFail > 0) ? 'error' : 'success', $msg);
    }

    /**
     * Sync Profile PPPoE + Pool + ISOLIR untuk SEMUA reseller aktif yang punya MikroTik aktif.
     */
    private function profileSyncBulk()
    {
        $resellers = Reseller::where('is_active', true)
            ->whereHas('mikrotikDevices', fn($q) => $q->where('is_active', true))
            ->get();

        if ($resellers->isEmpty()) {
            return back()->with('error', 'Tidak ada reseller aktif yang punya MikroTik aktif untuk di-sync.');
        }

        $isolirSvc = app(\App\Services\IsolirSyncService::class);

        $totalResOk = 0; $totalResFail = 0;
        $totalProfOk = 0; $totalProfFail = 0;
        $totalPoolOk = 0; $totalPoolFail = 0;
        $totalDevOk = 0; $totalDevFail = 0;
        $totalIsolirOk = 0; $totalIsolirAll = 0;
        $allErrors = [];

        foreach ($resellers as $reseller) {
            $rid      = $reseller->id;
            $profiles = PppoeProfile::where('reseller_id', $rid)->where('is_active', true)->get();
            $pools    = IpPool::where('reseller_id', $rid)->get();
            $devices  = MikrotikDevice::where('reseller_id', $rid)->where('is_active', true)->get();

            $isolirRes = $isolirSvc->syncToResellerMikrotiks($rid);
            $totalIsolirOk  += $isolirRes['ok'];
            $totalIsolirAll += $isolirRes['total'];

            if ($devices->isEmpty()) continue;

            $svc = new MikrotikService();
            $resHasFail = false;

            foreach ($devices as $dev) {
                try {
                    if (!$svc->connect($dev)) {
                        $totalDevFail++;
                        $resHasFail = true;
                        $allErrors[] = "[{$reseller->name}] {$dev->name} ({$dev->host}:{$dev->port}): " . ($svc->getLastError() ?: 'gagal konek');
                        continue;
                    }

                    $perDeviceFail = 0;
                    // Pool dulu (dependency profile)
                    foreach ($pools as $p) {
                        $ok = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                        if ($ok) {
                            $svc->addPoolRangesToAddressList($this->poolAddressList($p), $p->ranges, 'pool ' . $p->name);
                            $totalPoolOk++;
                        } else {
                            $totalPoolFail++;
                            $perDeviceFail++;
                            $allErrors[] = "[{$reseller->name}] {$dev->name} → pool {$p->name}: " . ($svc->getLastError() ?: '?');
                        }
                    }
                    // Profile setelah pool
                    foreach ($profiles as $p) {
                        $extra = array_filter([
                            'local-address'   => $p->local_address,
                            'remote-address'  => $p->remote_address,
                            'dns-server'      => $p->effectiveDnsServer(),
                            'session-timeout' => $p->session_timeout,
                            'idle-timeout'    => $p->idle_timeout,
                            'comment'         => $p->description,
                        ]);
                        $ok = $svc->updateProfile($p->name, $p->rate_limit, $extra);
                        if ($ok) {
                            $totalProfOk++;
                        } else {
                            $totalProfFail++;
                            $perDeviceFail++;
                            $allErrors[] = "[{$reseller->name}] {$dev->name} → profile {$p->name}: " . ($svc->getLastError() ?: '?');
                        }
                    }
                    $svc->disconnect();
                    if ($perDeviceFail > 0) { $totalDevFail++; $resHasFail = true; }
                    else                    { $totalDevOk++; }
                } catch (\Throwable $e) {
                    $totalDevFail++;
                    $resHasFail = true;
                    $allErrors[] = "[{$reseller->name}] {$dev->name}: " . $e->getMessage();
                    \Log::warning('[profileSyncBulk] error', ['device' => $dev->id, 'error' => $e->getMessage()]);
                }
            }
            $resHasFail ? $totalResFail++ : $totalResOk++;
        }

        $msg = "Sync SEMUA reseller ({$resellers->count()} reseller): "
             . "{$totalResOk} ok, {$totalResFail} ada error. "
             . "Profile {$totalProfOk}/" . ($totalProfOk + $totalProfFail) . ", "
             . "Pool {$totalPoolOk}/" . ($totalPoolOk + $totalPoolFail) . ". "
             . "MikroTik: {$totalDevOk} ok / {$totalDevFail} fail. "
             . "ISOLIR: {$totalIsolirOk}/{$totalIsolirAll} device.";
        if ($allErrors) $msg .= ' Detail: ' . implode(' | ', array_slice($allErrors, 0, 6));

        return back()->with(($totalProfFail > 0 || $totalPoolFail > 0 || $totalDevFail > 0) ? 'error' : 'success', $msg);
    }

    // ═══ IP POOL RESELLER ═════════════════════════════════════════════════════

    public function poolIndex(Request $request)
    {
        $resellerId = $request->input('reseller_id');
        $search     = trim((string) $request->input('q', ''));
        $perPage    = in_array((int) $request->input('per_page'), [10, 25, 50, 100]) ? (int) $request->input('per_page') : 15;

        $pools = IpPool::with(['reseller'])
            ->whereNotNull('reseller_id')
            ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('ranges', 'like', "%{$search}%")
                      ->orWhere('comment', 'like', "%{$search}%")
                      ->orWhereHas('reseller', fn($r) => $r->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('reseller_id')->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $resellers = $this->resellerList();

        // ISOLIR system pool (admin canonical) — di-push otomatis ke setiap Mikrotik reseller
        $isolirPool = app(\App\Services\IsolirSyncService::class)->getIsolirPool();

        return view('kemitraan.paket.pool-index', compact('pools', 'resellers', 'resellerId', 'search', 'perPage', 'isolirPool'));
    }

    public function poolStore(Request $request)
    {
        $data = $request->validate([
            'reseller_id' => 'required|exists:resellers,id',
            'name'        => 'required|string|max:100',
            'ranges'      => 'required|string|max:1000',
            'comment'     => 'nullable|string|max:500',
        ]);
        $deviceIds = !empty($request->input('mikrotik_ids')) ? array_map('intval', $request->input('mikrotik_ids')) : null;
        $pool = IpPool::create(array_merge($data, ['mikrotik_ids' => $deviceIds]));
        $msg  = 'IP Pool reseller berhasil ditambahkan.';
        $msg .= $this->autoSyncPoolToReseller($pool, false, $deviceIds);
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'name' => $pool->name, 'message' => $msg]);
        }
        return back()->with('success', $msg);
    }

    public function poolUpdate(Request $request, IpPool $pool)
    {
        abort_if(!$pool->reseller_id, 422);
        $data = $request->validate([
            'reseller_id' => 'required|exists:resellers,id',
            'name'        => 'required|string|max:100',
            'ranges'      => 'required|string|max:1000',
            'comment'     => 'nullable|string|max:500',
        ]);
        $pool->update($data);
        $msg  = "Pool {$pool->name} diperbarui.";
        $msg .= $this->autoSyncPoolToReseller($pool);
        return back()->with('success', $msg);
    }

    public function poolDestroy(IpPool $pool)
    {
        if (!$pool->reseller_id) {
            return back()->with('error', 'Pool ini bukan milik reseller — tidak dapat dihapus dari sini.');
        }
        if (\App\Services\IsolirSyncService::isIsolirName($pool->name)) {
            return back()->with('error', 'Pool ISOLIR adalah pool sistem dan tidak boleh dihapus.');
        }
        try {
            $name    = $pool->name;
            $syncMsg = $this->autoSyncPoolToReseller($pool, delete: true);
            $pool->delete();
            return back()->with('success', "Pool {$name} dihapus." . $syncMsg);
        } catch (\Throwable $e) {
            \Log::warning('Pool reseller destroy failed', ['pool_id' => $pool->id, 'error' => $e->getMessage()]);
            return back()->with('error', 'Gagal menghapus pool: ' . $e->getMessage());
        }
    }

    public function poolBulkDestroy(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu pool untuk dihapus.');
        }

        $pools = IpPool::with('reseller')
            ->whereNotNull('reseller_id')
            ->whereIn('id', $ids)
            ->get();

        if ($pools->isEmpty()) {
            return back()->with('error', 'Tidak ada pool yang cocok untuk dihapus.');
        }

        $deleted = 0;
        $failed  = 0;
        $errors  = [];

        foreach ($pools as $pool) {
            try {
                $this->autoSyncPoolToReseller($pool, delete: true);
                $pool->delete();
                $deleted++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = "{$pool->name}: " . $e->getMessage();
                \Log::warning('Pool reseller bulk delete failed', ['pool_id' => $pool->id, 'error' => $e->getMessage()]);
            }
        }

        $msg = "{$deleted} pool dihapus.";
        if ($failed > 0) $msg .= " {$failed} gagal: " . implode('; ', array_slice($errors, 0, 3));

        return back()->with($deleted > 0 ? 'success' : 'error', $msg);
    }

    public function poolTemplate()
    {
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\IpPoolTemplateExport(),
            'template-ip-pool-reseller.xlsx'
        );
    }

    public function poolImport(Request $request)
    {
        $request->validate([
            'reseller_id' => 'required|exists:resellers,id',
            'file'        => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $resellerId = (int) $request->reseller_id;
        $importer   = new \App\Imports\ResellerIpPoolImport($resellerId);
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $pools = IpPool::whereIn('id', $importer->savedIds)->get();
        foreach ($pools as $pool) {
            $this->autoSyncPoolToReseller($pool);
        }

        $msg = "Import selesai: {$importer->created} dibuat, {$importer->updated} diperbarui.";
        if ($importer->errors) $msg .= ' Peringatan: ' . implode('; ', $importer->errors);
        return back()->with($importer->errors ? 'error' : 'success', $msg);
    }

    public function poolSync(Request $request)
    {
        // Log diagnostic agar bisa trace di production: tahu request masuk + konteks DB
        \Log::info('[poolSync] start', [
            'user_id'       => auth()->id(),
            'company_id'    => auth()->user()->company_id ?? null,
            'c_flag'        => $request->input('c') ?? $request->query('c'),
            'default_db'    => \DB::getDefaultConnection(),
            'reseller_id'   => $request->input('reseller_id'),
        ]);

        $request->validate(['reseller_id' => 'nullable|exists:resellers,id']);
        $resellerId = $request->input('reseller_id');

        // Jika reseller_id kosong → sync SEMUA reseller aktif (bulk mode).
        if (empty($resellerId)) {
            return $this->poolSyncBulk();
        }

        return $this->poolSyncForReseller((int) $resellerId);
    }

    /**
     * Sync IP Pool + ISOLIR untuk satu reseller ke semua MikroTik miliknya.
     */
    private function poolSyncForReseller(int $resellerId)
    {
        $reseller = Reseller::find($resellerId);
        if (!$reseller) return back()->with('error', 'Reseller tidak ditemukan.');

        $pools      = IpPool::where('reseller_id', $resellerId)->get();
        $devices    = MikrotikDevice::where('reseller_id', $resellerId)->where('is_active', true)->get();

        // ISOLIR otomatis ikut di-push ke setiap Mikrotik reseller
        $isolirRes = app(\App\Services\IsolirSyncService::class)->syncToResellerMikrotiks($resellerId);

        if ($devices->isEmpty()) {
            return back()->with('error', "[{$reseller->name}] Belum ada MikroTik aktif. Tambahkan device dulu di menu MikroTik milik reseller ini.");
        }
        if ($pools->isEmpty() && $isolirRes['total'] === 0) {
            return back()->with('error', "[{$reseller->name}] Tidak ada IP Pool reseller untuk di-sync.");
        }

        $svc = new MikrotikService();
        $devOk = 0; $devFail = 0;
        $poolOk = 0; $poolFail = 0;
        $errors = [];

        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $devFail++;
                    $errors[] = "{$dev->name} ({$dev->host}:{$dev->port}): " . ($svc->getLastError() ?: 'gagal konek');
                    \Log::warning('[poolSync] connect failed', ['device' => $dev->id, 'host' => $dev->host, 'reason' => $svc->getLastError()]);
                    continue;
                }

                $perDeviceFail = 0;
                foreach ($pools as $p) {
                    $ok = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                    if ($ok) {
                        $svc->addPoolRangesToAddressList($this->poolAddressList($p), $p->ranges, 'pool ' . $p->name);
                        $poolOk++;
                    } else {
                        $poolFail++;
                        $perDeviceFail++;
                        $errors[] = "{$dev->name} → {$p->name}: " . ($svc->getLastError() ?: 'unknown error');
                    }
                }
                $svc->disconnect();
                $perDeviceFail > 0 ? $devFail++ : $devOk++;
            } catch (\Throwable $e) {
                $devFail++;
                $errors[] = "{$dev->name}: " . $e->getMessage();
                \Log::warning('[poolSync] error', ['device' => $dev->id, 'host' => $dev->host, 'error' => $e->getMessage()]);
            }
        }

        $msg = "[{$reseller->name}] Sync IP Pool: {$poolOk} berhasil, {$poolFail} gagal "
            . "({$pools->count()} pool × {$devices->count()} MikroTik). "
            . "ISOLIR: {$isolirRes['ok']}/{$isolirRes['total']} device.";
        if ($errors) $msg .= ' Detail: ' . implode(' | ', array_slice($errors, 0, 5));

        return back()->with(($poolFail > 0 || $devFail > 0) ? 'error' : 'success', $msg);
    }

    /**
     * Sync IP Pool + ISOLIR untuk SEMUA reseller aktif yang punya MikroTik aktif.
     */
    private function poolSyncBulk()
    {
        $resellers = Reseller::where('is_active', true)
            ->whereHas('mikrotikDevices', fn($q) => $q->where('is_active', true))
            ->get();

        if ($resellers->isEmpty()) {
            return back()->with('error', 'Tidak ada reseller aktif yang punya MikroTik aktif untuk di-sync.');
        }

        $totalResOk = 0; $totalResFail = 0;
        $totalPoolOk = 0; $totalPoolFail = 0;
        $totalDevOk = 0; $totalDevFail = 0;
        $totalIsolirOk = 0; $totalIsolirAll = 0;
        $allErrors = [];

        $isolirSvc = app(\App\Services\IsolirSyncService::class);

        foreach ($resellers as $reseller) {
            $pools   = IpPool::where('reseller_id', $reseller->id)->get();
            $devices = MikrotikDevice::where('reseller_id', $reseller->id)->where('is_active', true)->get();

            $isolirRes = $isolirSvc->syncToResellerMikrotiks($reseller->id);
            $totalIsolirOk  += $isolirRes['ok'];
            $totalIsolirAll += $isolirRes['total'];

            if ($devices->isEmpty()) continue;

            $svc = new MikrotikService();
            $resHasFail = false;

            foreach ($devices as $dev) {
                try {
                    if (!$svc->connect($dev)) {
                        $totalDevFail++;
                        $resHasFail = true;
                        $allErrors[] = "[{$reseller->name}] {$dev->name} ({$dev->host}:{$dev->port}): " . ($svc->getLastError() ?: 'gagal konek');
                        continue;
                    }
                    $perDeviceFail = 0;
                    foreach ($pools as $p) {
                        $ok = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                        if ($ok) {
                            $svc->addPoolRangesToAddressList($this->poolAddressList($p), $p->ranges, 'pool ' . $p->name);
                            $totalPoolOk++;
                        } else {
                            $totalPoolFail++;
                            $perDeviceFail++;
                            $allErrors[] = "[{$reseller->name}] {$dev->name} → {$p->name}: " . ($svc->getLastError() ?: '?');
                        }
                    }
                    $svc->disconnect();
                    if ($perDeviceFail > 0) { $totalDevFail++; $resHasFail = true; }
                    else                    { $totalDevOk++; }
                } catch (\Throwable $e) {
                    $totalDevFail++;
                    $resHasFail = true;
                    $allErrors[] = "[{$reseller->name}] {$dev->name}: " . $e->getMessage();
                    \Log::warning('[poolSyncBulk] error', ['device' => $dev->id, 'error' => $e->getMessage()]);
                }
            }
            $resHasFail ? $totalResFail++ : $totalResOk++;
        }

        $msg = "Sync IP Pool SEMUA reseller ({$resellers->count()} reseller): "
             . "{$totalResOk} ok, {$totalResFail} ada error. "
             . "Pool: {$totalPoolOk} berhasil, {$totalPoolFail} gagal. "
             . "MikroTik: {$totalDevOk} ok / {$totalDevFail} fail. "
             . "ISOLIR: {$totalIsolirOk}/{$totalIsolirAll} device.";
        if ($allErrors) $msg .= ' Detail: ' . implode(' | ', array_slice($allErrors, 0, 6));

        return back()->with(($totalPoolFail > 0 || $totalDevFail > 0) ? 'error' : 'success', $msg);
    }

    // ═══ AUTO-SYNC HELPERS ═══════════════════════════════════════════════════
    // Address-list target untuk pool: ISOLIR pool → ISOLIR, lainnya → localnet.
    private function poolAddressList(IpPool $pool): string
    {
        return \App\Services\IsolirSyncService::isIsolirName($pool->name)
            ? MikrotikService::LIST_ISOLIR
            : MikrotikService::LIST_ACTIVE;
    }

    // Helper: push satu IP Pool ke semua MikroTik aktif milik reseller pemilik.
    private function autoSyncPoolToReseller(IpPool $pool, bool $delete = false, ?array $deviceIds = null): string
    {
        $q = MikrotikDevice::where('reseller_id', $pool->reseller_id)->where('is_active', true);
        if ($deviceIds !== null) $q->whereIn('id', $deviceIds);
        $devices = $q->get();
        if ($devices->isEmpty()) return ' (Tidak ada MikroTik aktif untuk auto-sync.)';

        $svc = new MikrotikService();
        $ok = 0; $fail = 0; $errors = [];
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $fail++;
                    $errors[] = "{$dev->name} ({$dev->host}:{$dev->port}): " . ($svc->getLastError() ?: 'gagal konek');
                    \Log::warning('[autoSyncPool] connect failed', ['device' => $dev->id, 'host' => $dev->host, 'pool' => $pool->name, 'reason' => $svc->getLastError()]);
                    continue;
                }
                $opOk = $delete
                    ? $svc->deleteIpPool($pool->name)
                    : $svc->addIpPool($pool->name, $pool->ranges, $pool->comment ?? '');
                if (!$delete && $opOk) {
                    $svc->addPoolRangesToAddressList($this->poolAddressList($pool), $pool->ranges, 'pool ' . $pool->name);
                }
                $svc->disconnect();
                if ($opOk) {
                    $ok++;
                } else {
                    $fail++;
                    $errors[] = "{$dev->name}: " . ($svc->getLastError() ?: 'gagal push pool');
                }
            } catch (\Throwable $e) {
                $fail++;
                $errors[] = "{$dev->name}: " . $e->getMessage();
                \Log::warning('[autoSyncPool] error', [
                    'device' => $dev->id, 'host' => $dev->host, 'pool' => $pool->name,
                    'connection' => $pool->getConnectionName(), 'error' => $e->getMessage(),
                ]);
            }
        }
        $msg = " Auto-sync ke {$devices->count()} MikroTik (sukses {$ok}, gagal {$fail}).";
        if ($errors) $msg .= ' Detail: ' . implode(' | ', array_slice($errors, 0, 3));
        return $msg;
    }

    // Helper: push satu Profile PPPoE ke semua MikroTik aktif milik reseller pemilik.
    private function autoSyncProfileToReseller(PppoeProfile $profile, bool $delete = false): string
    {
        $devices = MikrotikDevice::where('reseller_id', $profile->reseller_id)->where('is_active', true)->get();
        if ($devices->isEmpty()) return ' (Tidak ada MikroTik aktif untuk auto-sync.)';

        $svc = new MikrotikService();
        $ok = 0; $fail = 0; $errors = [];
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $fail++;
                    $errors[] = "{$dev->name} ({$dev->host}:{$dev->port}): " . ($svc->getLastError() ?: 'gagal konek');
                    \Log::warning('[autoSyncProfile] connect failed', ['device' => $dev->id, 'host' => $dev->host, 'profile' => $profile->name, 'reason' => $svc->getLastError()]);
                    continue;
                }
                if ($delete) {
                    $opOk = $svc->deleteProfile($profile->name);
                } else {
                    $rateLimit = $profile->rate_limit;
                    $extra = array_filter([
                        'local-address'   => $profile->local_address,
                        'remote-address'  => $profile->remote_address,
                        'dns-server'      => $profile->effectiveDnsServer(),
                        'session-timeout' => $profile->session_timeout,
                        'idle-timeout'    => $profile->idle_timeout,
                        'comment'         => $profile->description,
                    ]);
                    $opOk = $svc->updateProfile($profile->name, $rateLimit, $extra);
                }
                $svc->disconnect();
                if ($opOk) {
                    $ok++;
                } else {
                    $fail++;
                    $errors[] = "{$dev->name}: " . ($svc->getLastError() ?: 'gagal push profile');
                }
            } catch (\Throwable $e) {
                $fail++;
                $errors[] = "{$dev->name}: " . $e->getMessage();
                \Log::warning('[autoSyncProfile] error', [
                    'device' => $dev->id, 'host' => $dev->host, 'profile' => $profile->name,
                    'connection' => $profile->getConnectionName(), 'error' => $e->getMessage(),
                ]);
            }
        }
        $msg = " Auto-sync ke {$devices->count()} MikroTik (sukses {$ok}, gagal {$fail}).";
        if ($errors) $msg .= ' Detail: ' . implode(' | ', array_slice($errors, 0, 3));
        return $msg;
    }

    // ═══ REQUEST APPROVAL (reseller → admin) ═════════════════════════════════

    public function requestIndex(Request $request)
    {
        $status     = $request->input('status', 'pending');
        $resellerId = $request->input('reseller_id');
        $entityType = $request->input('entity_type');

        $sr = safe_reseller_ids();
        $q = PaketChangeRequest::with(['reseller', 'reviewer', 'creator'])
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
            ->when($entityType, fn($q) => $q->where('entity_type', $entityType))
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 25;
        $requests = $q->paginate($perPage)->withQueryString();
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $pendingCount = PaketChangeRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'pending')->count();

        return view('kemitraan.paket.request-index', compact('requests', 'resellers', 'status', 'resellerId', 'entityType', 'pendingCount'));
    }

    public function requestApprove(Request $request, PaketChangeRequest $paketChangeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($paketChangeRequest->reseller_id, $sr), 404);
        abort_if($paketChangeRequest->status !== 'pending', 422, 'Permintaan sudah diproses.');
        $request->validate(['admin_notes' => 'nullable|string|max:500']);

        $syncMsg = '';
        DB::beginTransaction();
        try {
            $syncMsg = $this->applyChangeRequest($paketChangeRequest);
            $paketChangeRequest->update([
                'status'      => 'approved',
                'admin_notes' => $request->input('admin_notes'),
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menerapkan permintaan: ' . $e->getMessage());
        }

        // Notifikasi ke reseller
        $notifSvc = app(\App\Services\AppNotificationService::class);
        $notifSvc->notifyResellerPaketRequestApproved(
            $paketChangeRequest->reseller_id,
            $paketChangeRequest->entityLabel(),
            $paketChangeRequest->actionLabel(),
            $paketChangeRequest->new_data['name'] ?? '',
            route('reseller.paket.package.index')
        );

        return back()->with('success', 'Permintaan disetujui dan diterapkan.' . $syncMsg);
    }

    public function requestReject(Request $request, PaketChangeRequest $paketChangeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($paketChangeRequest->reseller_id, $sr), 404);
        abort_if($paketChangeRequest->status !== 'pending', 422, 'Permintaan sudah diproses.');
        $request->validate(['admin_notes' => 'nullable|string|max:500']);
        $paketChangeRequest->update([
            'status'      => 'rejected',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        // Notifikasi ke reseller
        app(\App\Services\AppNotificationService::class)->notifyResellerPaketRequestRejected(
            $paketChangeRequest->reseller_id,
            $paketChangeRequest->entityLabel(),
            $paketChangeRequest->actionLabel(),
            $paketChangeRequest->new_data['name'] ?? ($paketChangeRequest->old_data['name'] ?? ''),
            route('reseller.paket.package.index'),
            (string) $request->input('admin_notes', '')
        );

        return back()->with('success', 'Permintaan ditolak.');
    }

    /**
     * Hapus permintaan dari riwayat (semua status). Hanya menghapus record request —
     * tidak menyentuh data paket/profile/pool aslinya.
     */
    public function requestDestroy(PaketChangeRequest $paketChangeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($paketChangeRequest->reseller_id, $sr), 404);
        $label = $paketChangeRequest->actionLabel() . ' ' . $paketChangeRequest->entityLabel();
        $paketChangeRequest->delete();
        return back()->with('success', "Permintaan {$label} dihapus dari riwayat.");
    }

    /**
     * Terapkan change request ke entitas asli.
     * Mengembalikan pesan auto-sync (string kosong jika tidak ada sync).
     */
    private function applyChangeRequest(PaketChangeRequest $req): string
    {
        if ($req->entity_type === 'bundled') {
            return $this->applyBundledRequest($req);
        }

        $modelClass = match ($req->entity_type) {
            'package' => Package::class,
            'profile' => PppoeProfile::class,
            'pool'    => IpPool::class,
            default   => throw new \RuntimeException('Entity type tidak dikenal.'),
        };

        switch ($req->action) {
            case 'create':
                $data = (array) $req->new_data;
                $data['reseller_id'] = $req->reseller_id;
                $row = $modelClass::create($data);
                return $this->syncAfterApply($row, $req->entity_type, false);

            case 'update':
                $row = $modelClass::find($req->entity_id);
                if (!$row || $row->reseller_id !== $req->reseller_id) {
                    throw new \RuntimeException('Data target tidak ditemukan atau bukan milik reseller pengaju.');
                }
                $row->update((array) $req->new_data);
                return $this->syncAfterApply($row->fresh(), $req->entity_type, false);

            case 'delete':
                $row = $modelClass::find($req->entity_id);
                if (!$row || $row->reseller_id !== $req->reseller_id) {
                    throw new \RuntimeException('Data target tidak ditemukan atau bukan milik reseller pengaju.');
                }

                $detachMsg = '';

                // Lepas semua referensi SEBELUM delete supaya tidak kena FK constraint.
                if ($req->entity_type === 'package') {
                    $custCount    = \App\Models\Customer::where('package_id', $row->id)->count();
                    $prospectCnt  = \App\Models\ProspectCustomer::where('package_id', $row->id)->count();
                    $invoiceCnt   = \App\Models\Invoice::where('package_id', $row->id)->count();
                    $installCnt   = \DB::table('installation_requests')->where('package_id', $row->id)->count();

                    // Set NULL semua referensi (kolom nullable — tidak hilangkan data lain)
                    if ($custCount)    \App\Models\Customer::where('package_id', $row->id)->update(['package_id' => null]);
                    if ($prospectCnt)  \App\Models\ProspectCustomer::where('package_id', $row->id)->update(['package_id' => null]);
                    if ($invoiceCnt)   \App\Models\Invoice::where('package_id', $row->id)->update(['package_id' => null]);
                    if ($installCnt)   \DB::table('installation_requests')->where('package_id', $row->id)->update(['package_id' => null]);
                    // Detach pivot reseller_packages
                    \DB::table('reseller_packages')->where('package_id', $row->id)->delete();

                    $detached = [];
                    if ($custCount)    $detached[] = "{$custCount} pelanggan";
                    if ($prospectCnt)  $detached[] = "{$prospectCnt} prospek";
                    if ($invoiceCnt)   $detached[] = "{$invoiceCnt} invoice";
                    if ($installCnt)   $detached[] = "{$installCnt} permintaan instalasi";
                    if ($detached) $detachMsg = ' Referensi di-detach: ' . implode(', ', $detached) . '.';
                } elseif ($req->entity_type === 'profile') {
                    // Profile dipakai paket via field mikrotik_profile (string by name)
                    $affected = \App\Models\Package::where('mikrotik_profile', $row->name)
                        ->where('reseller_id', $req->reseller_id);
                    $cnt = $affected->count();
                    if ($cnt > 0) {
                        $affected->update(['mikrotik_profile' => null]);
                        $detachMsg = " Field mikrotik_profile pada {$cnt} paket di-clear.";
                    }
                }
                // pool: tidak ada FK DB; aman langsung hapus

                $syncMsg = $this->syncAfterApply($row, $req->entity_type, true);
                try {
                    $row->delete();
                } catch (\Throwable $e) {
                    throw new \RuntimeException("Gagal hapus dari database: " . $e->getMessage());
                }
                return $syncMsg . $detachMsg;

            default:
                throw new \RuntimeException('Action tidak dikenal: ' . $req->action);
        }
    }

    private function applyBundledRequest(PaketChangeRequest $req): string
    {
        $data    = (array) $req->new_data;
        $syncMsg = '';

        // 1. Buat IP Pool dulu (jika ada) — supaya bisa ditautkan ke profile
        $poolRow = null;
        if (!empty($data['pool'])) {
            $poolData = (array) $data['pool'];
            $poolData['reseller_id'] = $req->reseller_id;
            $poolRow = IpPool::create($poolData);
            $syncMsg .= $this->syncAfterApply($poolRow, 'pool', false);
        }

        // 2. Buat Profile PPPoE (jika ada), otomatis link remote_address ke pool yang baru dibuat
        $profileRow = null;
        if (!empty($data['profile'])) {
            $profileData = (array) $data['profile'];
            $profileData['reseller_id'] = $req->reseller_id;
            if ($poolRow && empty($profileData['remote_address'])) {
                $profileData['remote_address'] = $poolRow->name;
            }
            $profileData['priority'] = !empty($profileData['priority'] ?? null) ? (int) $profileData['priority'] : 8;
            $profileRow = PppoeProfile::create($profileData);
            $syncMsg .= $this->syncAfterApply($profileRow, 'profile', false);
        }

        // 3. Buat Paket, otomatis link mikrotik_profile ke profile yang baru dibuat
        $pkgData = (array) $data['package'];
        $pkgData['reseller_id'] = $req->reseller_id;
        if ($profileRow && empty($pkgData['mikrotik_profile'])) {
            $pkgData['mikrotik_profile'] = $profileRow->name;
        }
        Package::create($pkgData);

        return $syncMsg;
    }

    private function syncAfterApply($row, string $entityType, bool $delete): string
    {
        return match ($entityType) {
            'profile' => $this->autoSyncProfileToReseller($row, delete: $delete),
            'pool'    => $this->autoSyncPoolToReseller($row, delete: $delete),
            default   => '', // package tidak perlu push ke MikroTik
        };
    }

    // ═══ ADDONS RESELLER (READ-ONLY untuk admin) ═════════════════════════════
    // Admin bisa lihat daftar semua addon milik reseller. CRUD-nya dilakukan
    // oleh masing-masing reseller di portal mereka.

    public function addonIndex(Request $request)
    {
        $resellerId = $request->input('reseller_id');
        $addons     = \App\Models\Addon::with('reseller')
            ->whereNotNull('reseller_id')
            ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
            ->orderBy('reseller_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $resellers = $this->resellerList();
        return view('kemitraan.paket.addons', compact('addons', 'resellers', 'resellerId'));
    }

    // ═══ ZONA RESELLER ═══════════════════════════════════════════════════════
    //
    // Zona milik reseller (zones.reseller_id IS NOT NULL). Admin bisa
    // input/edit/hapus untuk setiap reseller dari menu Kemitraan → Paket → Zona.

    public function zoneIndex(Request $request)
    {
        $resellerId = $request->input('reseller_id');
        $search     = trim((string) $request->input('q', ''));
        $status     = $request->input('status'); // active|inactive|null
        $perPage    = in_array((int) $request->input('per_page'), [10, 25, 50, 100]) ? (int) $request->input('per_page') : 15;

        $zones = Zone::with('reseller')
            ->whereNotNull('reseller_id')
            ->withCount('customers')
            ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
            ->when($status === 'active',   fn($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('reseller', fn($r) => $r->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('reseller_id')->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $resellers = $this->resellerList();
        return view('kemitraan.paket.zone-index', compact(
            'zones', 'resellers', 'resellerId', 'search', 'status', 'perPage'
        ));
    }

    private function zoneRules(?Zone $existing = null): array
    {
        // Nama zona unik per reseller (boleh sama nama untuk reseller berbeda).
        return [
            'reseller_id' => 'required|exists:resellers,id',
            'name'        => [
                'required', 'string', 'max:100',
                \Illuminate\Validation\Rule::unique('zones', 'name')
                    ->where(fn($q) => $q->where('reseller_id', request('reseller_id')))
                    ->ignore($existing?->id),
            ],
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
        ];
    }

    public function zoneStore(Request $request)
    {
        $data = $request->validate($this->zoneRules());
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        Zone::create($data);
        return redirect()->route('kemitraan.paket.zona.index')
            ->with('success', 'Zona reseller berhasil ditambahkan.');
    }

    public function zoneUpdate(Request $request, Zone $zone)
    {
        abort_if(!$zone->reseller_id, 422, 'Zona ini bukan milik reseller.');
        $data = $request->validate($this->zoneRules($zone));
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $zone->update($data);
        return redirect()->route('kemitraan.paket.zona.index')
            ->with('success', "Zona {$zone->name} diperbarui.");
    }

    public function zoneDestroy(Zone $zone)
    {
        abort_if(!$zone->reseller_id, 422, 'Bukan zona reseller.');
        $custCnt = \App\Models\Customer::where('zone_id', $zone->id)->count();
        if ($custCnt > 0) {
            return back()->with('error', "Zona {$zone->name} masih dipakai {$custCnt} pelanggan — tidak bisa dihapus.");
        }
        $name = $zone->name;
        $zone->delete();
        return back()->with('success', "Zona {$name} dihapus.");
    }

    public function zoneBulkDestroy(Request $request)
    {
        $ids = collect($request->input('ids', []))->filter()->map(fn($id) => (int) $id)->all();
        if (empty($ids)) return back()->with('error', 'Tidak ada zona yang dipilih.');

        $zones = Zone::whereIn('id', $ids)->whereNotNull('reseller_id')->get();
        $okCount = 0; $blocked = [];
        foreach ($zones as $z) {
            $custCnt = \App\Models\Customer::where('zone_id', $z->id)->count();
            if ($custCnt > 0) {
                $blocked[] = "{$z->name} ({$custCnt} pelanggan)";
                continue;
            }
            $z->delete();
            $okCount++;
        }
        $msg = "{$okCount} zona dihapus.";
        if ($blocked) $msg .= ' Tidak bisa dihapus: ' . implode(' | ', $blocked);
        return back()->with($okCount > 0 ? 'success' : 'error', $msg);
    }
}
