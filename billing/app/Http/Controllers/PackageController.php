<?php
namespace App\Http\Controllers;

use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\Package;
use App\Models\PppoeProfile;
use App\Models\Regional;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    public function index(Request $request)
    {
        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        // Paket admin global TIDAK menampilkan paket milik reseller (yang punya reseller_id)
        $q = Package::with('regional')->withCount('customers')->whereNull('reseller_id');

        // Pencarian paket (server-side, lintas halaman) berdasarkan nama/tipe/harga.
        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhere('price', 'like', "%{$search}%");
            });
        }

        // Filter regional: tampilkan paket regional terpilih + paket tanpa regional
        // (regional kosong = berlaku di semua regional, mis. paket free/official).
        if ($request->filled('regional_id')) {
            $regId = (int) $request->input('regional_id');
            $q->where(fn($w) => $w->where('regional_id', $regId)->orWhereNull('regional_id'));
        }

        $packages  = $q->orderBy('price')->paginate($perPage)->withQueryString();
        $regionals = Regional::active()->orderBy('name')->get();
        // Untuk tombol "Set Profile" inline — hanya profile PPPoE milik ISP (reseller_id NULL).
        $pppoeProfiles = PppoeProfile::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        return view('packages.index', compact('packages', 'regionals', 'pppoeProfiles'));
    }

    /**
     * Set mikrotik_profile sebuah paket langsung dari daftar paket (tanpa buka form edit).
     * Kalau paket official, profile baru ikut di-sync ke MikroTik semua reseller.
     */
    public function setProfile(Request $request, Package $package)
    {
        // Hanya paket admin/ISP (bukan milik reseller).
        abort_if($package->reseller_id !== null, 403);

        $data = $request->validate([
            'mikrotik_profile' => 'nullable|string|max:100',
        ]);

        $package->update(['mikrotik_profile' => $data['mikrotik_profile'] ?: null]);

        $label = $data['mikrotik_profile'] ?: '(kosong)';
        $msg   = "Profile MikroTik paket \"{$package->name}\" di-set ke {$label}.";
        if ($package->is_official && $package->mikrotik_profile) {
            $msg .= ' ' . $this->syncOfficialToAllResellers($package);
        }
        return back()->with('success', $msg);
    }

    public function bulkAction(Request $request)
    {
        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');
        switch ($action) {
            case 'delete':
                $blocked = Package::whereIn('id', $ids)
                    ->where(function ($q) {
                        $q->whereHas('customers')->orWhereHas('invoices');
                    })->pluck('name')->toArray();

                if (!empty($blocked)) {
                    return back()->with('error', 'Paket tidak bisa dihapus karena masih digunakan: ' . implode(', ', $blocked) . '.');
                }

                Package::whereIn('id', $ids)->delete();
                return back()->with('success', count($ids) . ' paket dihapus.');
            case 'disable':
                Package::whereIn('id', $ids)->update(['is_active' => false]);
                return back()->with('success', count($ids) . ' paket dinonaktifkan.');
            case 'enable':
                Package::whereIn('id', $ids)->update(['is_active' => true]);
                return back()->with('success', count($ids) . ' paket diaktifkan.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    /** Export data paket internet ISP (menghormati filter q/regional_id) ke Excel. */
    public function export(Request $request)
    {
        $search = trim((string) $request->input('q', '')) ?: null;
        $regId  = $request->filled('regional_id') ? (int) $request->input('regional_id') : null;
        $file   = 'paket-internet-' . now()->format('Ymd-His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\PackageExport($search, $regId), $file);
    }

    public function create()
    {
        // Paket admin global → hanya tampilkan resource milik ISP (reseller_id = NULL).
        // Tanpa filter ini, profile/pool/mikrotik milik reseller akan muncul juga di dropdown.
        $pppoeProfiles   = PppoeProfile::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $ipPools         = IpPool::whereNull('reseller_id')->orderBy('name')->get();
        $regionals       = Regional::active()->orderBy('name')->get();
        return view('packages.create', compact('pppoeProfiles', 'mikrotikDevices', 'ipPools', 'regionals'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'description'      => 'nullable|string',
            'type'             => 'required|in:pppoe,static,hotspot',
            'price'            => 'required|numeric|min:0',
            'billing_cycle'    => 'required|integer|min:1',
            'mikrotik_profile' => 'required|string',
            // Regional TIDAK wajib bila paket official (berlaku semua regional/reseller).
            'regional_id'      => 'nullable|exists:regionals,id|required_unless:is_official,1',
            'speed_limit'      => 'nullable|string|max:100',
            'is_active'        => 'boolean',
            'is_official'      => 'boolean',
        ], [
            'regional_id.required_unless' => 'Regional wajib dipilih (kecuali paket official).',
            'mikrotik_profile.required' => 'Profile Mikrotik PPPoE wajib dipilih.',
        ]);

        $data['is_active']       = $request->boolean('is_active', true);
        $data['is_official']     = $request->boolean('is_official');
        $data['show_on_landing'] = $request->boolean('show_on_landing');
        // Paket official → tidak terikat regional.
        if ($data['is_official']) $data['regional_id'] = null;
        $package = Package::create($data);

        $msg = 'Paket berhasil ditambahkan.';
        if ($package->is_official) {
            $msg .= ' ' . $this->syncOfficialToAllResellers($package);
        }
        return redirect()->route('packages.index')->with('success', $msg);
    }

    public function show(Package $package)
    {
        return redirect()->route('packages.edit', $package);
    }

    public function edit(Package $package)
    {
        // Paket admin global → hanya tampilkan profile PPPoE milik ISP (reseller_id = NULL).
        $pppoeProfiles = PppoeProfile::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $regionals     = Regional::active()->orderBy('name')->get();
        return view('packages.edit', compact('package', 'pppoeProfiles', 'regionals'));
    }

    public function update(Request $request, Package $package)
    {
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'description'      => 'nullable|string',
            'type'             => 'required|in:pppoe,static,hotspot',
            'price'            => 'required|numeric|min:0',
            'billing_cycle'    => 'required|integer|min:1',
            'mikrotik_profile' => 'required|string',
            // Regional TIDAK wajib bila paket official (berlaku semua regional/reseller).
            'regional_id'      => 'nullable|exists:regionals,id|required_unless:is_official,1',
            'speed_limit'      => 'nullable|string|max:100',
        ], [
            'regional_id.required_unless' => 'Regional wajib dipilih (kecuali paket official).',
            'mikrotik_profile.required' => 'Profile Mikrotik PPPoE wajib dipilih.',
        ]);

        $wasOfficial = (bool) $package->is_official;
        $data['is_active']       = $request->boolean('is_active');
        $data['is_official']     = $request->boolean('is_official');
        $data['show_on_landing'] = $request->boolean('show_on_landing');
        // Paket official → tidak terikat regional.
        if ($data['is_official']) $data['regional_id'] = null;

        // Persetujuan Berjenjang (mati = tanpa efek): penurunan harga ditahan; field lain tetap disimpan.
        $gHold = '';
        $gOld = (float) $package->price;
        $gNew = (float) $data['price'];
        if ($gNew < $gOld && \App\Support\Features\Approval\ActionRegistry::needs('package_price_down', $gOld > 0 ? round(($gOld - $gNew) / $gOld * 100, 2) : null)) {
            $data['price'] = $package->price;
            $gHold = \App\Support\Features\Approval\ActionRegistry::submit('package_price_down', $package,
                'Penurunan harga paket ' . $package->name . ' ' . \App\Support\Features\Approval\ActionRegistry::rp($gOld) . ' → ' . \App\Support\Features\Approval\ActionRegistry::rp($gNew),
                ['package_id' => $package->id, 'old_price' => $gOld, 'new_price' => $gNew,
                 'details' => ['Paket' => $package->name, 'Harga lama' => \App\Support\Features\Approval\ActionRegistry::rp($gOld),
                     'Harga baru' => \App\Support\Features\Approval\ActionRegistry::rp($gNew),
                     'Turun' => ($gOld > 0 ? round(($gOld - $gNew) / $gOld * 100, 2) : 100) . '%',
                     'Pelanggan memakai paket' => $package->customers()->count()]],
                $gOld - $gNew);
        }

        $package->update($data);

        $msg = 'Paket berhasil diperbarui.' . $gHold;
        // Trigger sync kalau jadi official (baru), atau sudah official tapi profile/spec berubah
        if ($package->is_official) {
            $msg .= ' ' . $this->syncOfficialToAllResellers($package);
        }
        return redirect()->route('packages.index')->with('success', $msg);
    }

    /**
     * Push profile MikroTik & IP Pool yang dipakai paket official ke
     * semua MikroTik aktif milik SEMUA reseller — supaya saat reseller
     * pakai paket ini untuk pelanggan, secret PPPoE langsung match.
     */
    private function syncOfficialToAllResellers(Package $package): string
    {
        if (empty($package->mikrotik_profile)) {
            return '(Paket tidak punya profile MikroTik — tidak ada yang di-sync.)';
        }

        // Cari profile admin yang nama-nya match
        $adminProfile = PppoeProfile::whereNull('reseller_id')
            ->where('name', $package->mikrotik_profile)
            ->where('is_active', true)
            ->first();
        if (!$adminProfile) {
            return "(Profile \"{$package->mikrotik_profile}\" tidak ditemukan — pastikan dibuat lebih dulu di Pengaturan PPPoE Profile.)";
        }

        // Cari IP Pool admin kalau profile reference pool via remote-address
        $adminPool = null;
        if (!empty($adminProfile->remote_address)) {
            $adminPool = \App\Models\IpPool::whereNull('reseller_id')
                ->where('name', $adminProfile->remote_address)
                ->first();
        }

        $devices = \App\Models\MikrotikDevice::whereNotNull('reseller_id')
            ->where('is_active', true)->get();
        if ($devices->isEmpty()) {
            return '(Belum ada MikroTik reseller aktif.)';
        }

        $svc = new \App\Services\MikrotikService();
        $okDev = 0; $failDev = 0;
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) { $failDev++; continue; }
                if ($adminPool) {
                    $svc->addIpPool($adminPool->name, $adminPool->ranges, $adminPool->comment ?? '');
                }
                $rateLimit = $adminProfile->rate_limit;
                $extra = array_filter([
                    'session-timeout' => $adminProfile->session_timeout,
                    'idle-timeout'    => $adminProfile->idle_timeout,
                    'comment'         => $adminProfile->description,
                ]);
                $svc->updateProfile($adminProfile->name, $rateLimit, $extra);
                $svc->disconnect();
                $okDev++;
            } catch (\Throwable) {
                $failDev++;
            }
        }
        $poolMsg = $adminPool ? ' + IP Pool "' . $adminPool->name . '"' : '';
        return "Auto-sync profile \"{$adminProfile->name}\"{$poolMsg} ke {$devices->count()} MikroTik reseller (sukses {$okDev}, gagal {$failDev}).";
    }

    public function destroy(Package $package)
    {
        if ($package->customers()->count() > 0) {
            return back()->with('error', "Paket \"{$package->name}\" tidak bisa dihapus karena masih digunakan pelanggan.");
        }
        if ($package->invoices()->count() > 0) {
            return back()->with('error', "Paket \"{$package->name}\" tidak bisa dihapus karena sudah memiliki invoice.");
        }
        $package->delete();
        return redirect()->route('packages.index')->with('success', 'Paket berhasil dihapus.');
    }

    /** Download template Excel + data export paket admin global. */
    public function template()
    {
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\PackageTemplateExport('admin'),
            'paket-internet-admin.xlsx'
        );
    }

    /** Import paket admin global dari file Excel. */
    public function import(\Illuminate\Http\Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);

        $importer = new \App\Imports\PackageImport(forcedResellerId: null, allowResellerColumn: false);
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $msg = "{$importer->created} paket berhasil ditambahkan.";
        if ($importer->skipped > 0) {
            $msg .= " {$importer->skipped} dilewati: " . implode(' | ', array_slice($importer->errors, 0, 5));
        }
        return redirect()->route('packages.index')->with($importer->created > 0 ? 'success' : 'error', $msg);
    }
}
