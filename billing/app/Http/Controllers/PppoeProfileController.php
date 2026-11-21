<?php
namespace App\Http\Controllers;

use App\Exports\PppoeProfileTemplateExport;
use App\Imports\PppoeProfileImport;
use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\PppoeProfile;
use App\Services\MikrotikService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class PppoeProfileController extends Controller
{
    private const RESERVED_NAME = 'ISOLIR';

    private function isReserved(PppoeProfile $profile): bool
    {
        return strcasecmp($profile->name, self::RESERVED_NAME) === 0;
    }

    /**
     * ID MikroTik tujuan sinkron profile ini.
     *  - null  → semua MikroTik aktif (ISOLIR selalu null, atau profile tanpa pilihan)
     *  - array → hanya MikroTik tersebut
     */
    private function profileTargetIds(PppoeProfile $profile): ?array
    {
        if ($this->isReserved($profile)) return null;
        $ids = $profile->mikrotik_ids;
        return !empty($ids) ? array_map('intval', $ids) : null;
    }

    public function index(Request $request)
    {
        // Hanya profile/pool milik admin (reseller_id NULL). Profile/pool reseller
        // dikelola dari menu Kemitraan / Paket di masing-masing portal.
        $q = PppoeProfile::whereNull('reseller_id');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('rate_limit_up', 'like', "%{$search}%")
                  ->orWhere('rate_limit_down', 'like', "%{$search}%");
            });
        }
        if ($request->input('status') === 'active') {
            $q->where('is_active', true);
        } elseif ($request->input('status') === 'inactive') {
            $q->where('is_active', false);
        }

        // Filter MikroTik: tampilkan profile yang tersinkron ke MikroTik terpilih —
        // yaitu yang menarget MikroTik itu ATAU yang "Semua" (mikrotik_ids null/kosong).
        if ($request->filled('mikrotik_id')) {
            $mtId = (int) $request->input('mikrotik_id');
            $q->where(function ($w) use ($mtId) {
                $w->whereNull('mikrotik_ids')
                  ->orWhere('mikrotik_ids', '[]')
                  ->orWhere('mikrotik_ids', '')
                  ->orWhereRaw('JSON_CONTAINS(mikrotik_ids, ?)', [(string) $mtId]);
            });
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 20;

        // Urutkan berdasarkan nilai numerik rate_limit_up (konversi G/M/k ke bytes)
        $speedExpr = "
            CASE
                WHEN rate_limit_up LIKE '%G' OR rate_limit_up LIKE '%g'
                    THEN CAST(SUBSTRING(rate_limit_up, 1, CHAR_LENGTH(rate_limit_up)-1) AS UNSIGNED) * 1073741824
                WHEN rate_limit_up LIKE '%M' OR rate_limit_up LIKE '%m'
                    THEN CAST(SUBSTRING(rate_limit_up, 1, CHAR_LENGTH(rate_limit_up)-1) AS UNSIGNED) * 1048576
                WHEN rate_limit_up LIKE '%k' OR rate_limit_up LIKE '%K'
                    THEN CAST(SUBSTRING(rate_limit_up, 1, CHAR_LENGTH(rate_limit_up)-1) AS UNSIGNED) * 1024
                ELSE CAST(rate_limit_up AS UNSIGNED)
            END
        ";

        $profiles = $q->orderByRaw($speedExpr . ' ASC')->orderBy('name')->paginate($perPage)->withQueryString();
        $ipPools         = IpPool::whereNull('reseller_id')->orderBy('name')->get();
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();

        return view('pppoe_profiles.index', compact('profiles', 'ipPools', 'mikrotikDevices'));
    }

    /** Rules validasi profile. $strict=true dipakai saat request dari modal (semua wajib kecuali deskripsi). */
    private function rules(?int $ignoreId = null, bool $strict = false): array
    {
        // Nama unik HANYA di antara profil ADMIN (reseller_id NULL). Tanpa scope ini,
        // profil RESELLER (atau di company lain) yang namanya SAMA bikin edit profil
        // admin gagal "validation.unique" walau nama admin tak berubah.
        $nameUnique = \Illuminate\Validation\Rule::unique('pppoe_profiles', 'name')->whereNull('reseller_id');
        if ($ignoreId) $nameUnique->ignore($ignoreId);
        $req = $strict ? 'required' : 'nullable';
        return [
            'name'                 => ['required', 'string', 'max:50', $nameUnique],
            'rate_limit_up'        => 'required|string|max:20',
            'rate_limit_down'      => 'required|string|max:20',
            'burst_limit_up'       => $req . '|string|max:20',
            'burst_limit_down'     => $req . '|string|max:20',
            'burst_threshold_up'   => $req . '|string|max:20',
            'burst_threshold_down' => $req . '|string|max:20',
            'burst_time'           => $req . '|string|max:10',
            'priority'             => $req . '|integer|min:1|max:8',
            'limit_at_up'          => $req . '|string|max:20',
            'limit_at_down'        => $req . '|string|max:20',
            'local_address'        => $req . '|string|max:50',
            'remote_address'       => $req . '|string|max:50',
            'dns_1'                => 'nullable|string|max:45',
            'dns_2'                => 'nullable|string|max:45',
            'session_timeout'      => $req . '|string|max:20',
            'idle_timeout'         => $req . '|string|max:20',
            'description'          => 'nullable|string',
            'mikrotik_ids'         => 'nullable|array',
            'mikrotik_ids.*'       => 'integer|exists:mikrotik_devices,id',
        ];
    }

    /** Pesan validasi ramah (app tak punya file lang validation → key mentah). */
    private function messages(): array
    {
        return [
            'name.required'          => 'Nama profil wajib diisi.',
            'name.unique'            => 'Nama profil sudah dipakai profil admin lain. Pakai nama berbeda.',
            'rate_limit_up.required' => 'Max Limit Up wajib diisi.',
            'rate_limit_down.required' => 'Max Limit Down wajib diisi.',
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(null, $request->expectsJson()), $this->messages());
        $data['priority']  = !empty($data['priority'] ?? null) ? (int) $data['priority'] : 8;
        $data['is_active'] = true;
        // Default DNS internal jika kosong
        if (empty($data['dns_1'])) $data['dns_1'] = '103.250.14.251';
        if (empty($data['dns_2'])) $data['dns_2'] = '103.250.14.252';

        // ISOLIR selalu sinkron ke SEMUA MikroTik (kolom mikrotik_ids diabaikan).
        $isIsolir = \App\Services\IsolirSyncService::isIsolirName($data['name']);
        $mtIds    = $isIsolir ? null
                  : (!empty($data['mikrotik_ids']) ? array_map('intval', $data['mikrotik_ids']) : null);
        $data['mikrotik_ids'] = $mtIds;

        $profile = PppoeProfile::create($data);

        [$synced, $failed] = $this->syncToMikrotik(
            fn(MikrotikService $svc) => $svc->addProfile($profile->name, $profile->rate_limit, $this->buildExtra($profile)),
            $mtIds
        );

        $msg = "Profile \"{$profile->name}\" berhasil dibuat.";
        if ($synced)  $msg .= " Tersinkron ke {$synced} Mikrotik.";
        if ($failed)  $msg .= " Gagal di {$failed} Mikrotik.";

        // ISOLIR adalah profile sistem → juga push ke SEMUA MikroTik reseller
        if ($this->isReserved($profile)) {
            [$okR, $failR] = app(\App\Services\IsolirSyncService::class)->syncToAllMikrotiks();
            $msg .= " (ISOLIR juga di-sync ke semua MikroTik termasuk reseller: sukses {$okR}, gagal {$failR}.)";
        }
        // Profile yang dipakai paket Official → push juga ke semua MikroTik reseller
        elseif (($officialSvc = app(\App\Services\OfficialPackageSyncService::class))->isOfficialProfile($profile)) {
            [$okR, $failR] = $officialSvc->syncProfileToAllResellerMikrotiks($profile);
            if ($okR || $failR) {
                $msg .= " (Paket Official: di-sync ke MikroTik reseller — sukses {$okR}, gagal {$failR}.)";
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'name'    => $profile->name,
                'display' => $profile->name . ' — ↑' . $profile->rate_limit_up . ' / ↓' . $profile->rate_limit_down,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function update(Request $request, PppoeProfile $pppoeProfile)
    {
        $data = $request->validate($this->rules($pppoeProfile->id), $this->messages());
        $data['priority'] = !empty($data['priority'] ?? null) ? (int) $data['priority'] : 8;

        // Auto-fill DNS default kalau dikosongkan saat edit
        if (empty($data['dns_1'])) $data['dns_1'] = '103.250.14.251';
        if (empty($data['dns_2'])) $data['dns_2'] = '103.250.14.252';

        // ISOLIR profile: paksa nama tidak berubah + selalu sinkron ke semua MikroTik
        if ($this->isReserved($pppoeProfile)) {
            $data['name'] = $pppoeProfile->name;
        }

        $isIsolir = $this->isReserved($pppoeProfile);
        $mtIds    = $isIsolir ? null
                  : (!empty($data['mikrotik_ids']) ? array_map('intval', $data['mikrotik_ids']) : null);
        $data['mikrotik_ids'] = $mtIds;

        $oldName = $pppoeProfile->name;
        $pppoeProfile->update($data);
        $pppoeProfile->refresh();

        [$synced, $failed] = $this->syncToMikrotik(
            fn(MikrotikService $svc) => $svc->updateProfile($oldName, $pppoeProfile->rate_limit, $this->buildExtra($pppoeProfile)),
            $mtIds
        );

        $msg = "Profile \"{$pppoeProfile->name}\" berhasil diperbarui.";
        if ($synced) $msg .= " Tersinkron ke {$synced} Mikrotik.";
        if ($failed) $msg .= " Gagal di {$failed} Mikrotik.";

        // ISOLIR → push ke semua MikroTik reseller juga
        if ($this->isReserved($pppoeProfile)) {
            [$okR, $failR] = app(\App\Services\IsolirSyncService::class)->syncToAllMikrotiks();
            $msg .= " (ISOLIR juga di-sync ke semua MikroTik termasuk reseller: sukses {$okR}, gagal {$failR}.)";
        }
        // Profile yang dipakai paket Official → push ke MikroTik reseller juga
        elseif (($officialSvc = app(\App\Services\OfficialPackageSyncService::class))->isOfficialProfile($pppoeProfile)) {
            [$okR, $failR] = $officialSvc->syncProfileToAllResellerMikrotiks($pppoeProfile);
            if ($okR || $failR) {
                $msg .= " (Paket Official: di-sync ke MikroTik reseller — sukses {$okR}, gagal {$failR}.)";
            }
        }

        return back()->with('success', $msg);
    }

    public function bulkAction(Request $request)
    {
        $ids    = array_filter((array) $request->input('ids', []), 'is_numeric');
        $action = $request->input('action');

        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu profile.');
        }
        if (!in_array($action, ['enable', 'disable', 'delete', 'set-mikrotik', 'set-remote-pool'])) {
            return back()->with('error', 'Aksi tidak valid.');
        }

        $profiles = PppoeProfile::whereIn('id', $ids)
            ->whereNull('reseller_id')
            ->whereRaw('LOWER(name) != ?', ['isolir'])
            ->get();

        // ── Bulk atur tujuan sinkron MikroTik (mikrotik_ids) ──────────────────
        if ($action === 'set-mikrotik') {
            return $this->bulkSetMikrotik($request, $profiles);
        }

        // ── Bulk atur Remote Address / Pool ──────────────────────────────────
        if ($action === 'set-remote-pool') {
            return $this->bulkSetRemotePool($request, $profiles);
        }

        $count = 0; $failed = 0;

        foreach ($profiles as $profile) {
            $targets = $this->profileTargetIds($profile);
            if ($action === 'disable') {
                $profile->update(['is_active' => false]);
                [, $fail] = $this->syncToMikrotik(fn($svc) => $svc->deleteProfile($profile->name), $targets);
                $failed += $fail;
            } elseif ($action === 'enable') {
                $profile->update(['is_active' => true]);
                [, $fail] = $this->syncToMikrotik(fn($svc) => $svc->updateProfile($profile->name, $profile->rate_limit, $this->buildExtra($profile)), $targets);
                $failed += $fail;
            } else {
                $this->syncToMikrotik(fn($svc) => $svc->deleteProfile($profile->name), $targets);
                $profile->delete();
            }
            $count++;
        }

        $labels = ['disable' => 'Dinonaktifkan', 'enable' => 'Diaktifkan', 'delete' => 'Dihapus'];
        $msg = "{$labels[$action]}: {$count} profile.";
        if ($failed) $msg .= " Gagal sync ke {$failed} Mikrotik.";
        return back()->with($failed ? 'error' : 'success', $msg);
    }

    /**
     * Bulk atur "Sinkron ke MikroTik" (mikrotik_ids) untuk banyak profile sekaligus.
     *  - mikrotik_ids kosong → null = sinkron ke SEMUA MikroTik aktif.
     *  - Profile ISOLIR sudah di-exclude di query pemanggil (selalu ke semua).
     * Setelah update: profile aktif di-upsert ke target baru, dan dihapus dari
     * MikroTik yang tidak lagi jadi target (cleanup biar tidak ada profile basi).
     */
    private function bulkSetMikrotik(Request $request, $profiles)
    {
        $request->validate([
            'mikrotik_ids'   => 'nullable|array',
            'mikrotik_ids.*' => 'integer|exists:mikrotik_devices,id',
        ]);

        if ($profiles->isEmpty()) {
            return back()->with('error', 'Tidak ada profile yang bisa diatur (ISOLIR & profile reseller dilewati).');
        }

        $mtIds = array_filter((array) $request->input('mikrotik_ids', []), 'is_numeric');
        $mtIds = !empty($mtIds) ? array_values(array_unique(array_map('intval', $mtIds))) : null;

        // Daftar semua MikroTik admin aktif — untuk hitung selisih saat cleanup.
        $allAdminIds = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->pluck('id')->all();

        $count = 0; $failed = 0;

        foreach ($profiles as $profile) {
            $oldTargets = $this->profileTargetIds($profile) ?? $allAdminIds;

            $profile->update(['mikrotik_ids' => $mtIds]);
            $profile->refresh();

            $newTargets = $this->profileTargetIds($profile) ?? $allAdminIds;

            // Upsert ke target baru (hanya kalau profile aktif).
            if ($profile->is_active) {
                [, $fail] = $this->syncToMikrotik(
                    fn(MikrotikService $svc) => $svc->updateProfile($profile->name, $profile->rate_limit, $this->buildExtra($profile)),
                    $mtIds
                );
                $failed += $fail;
            }

            // Hapus dari MikroTik yang tidak lagi jadi target (cleanup profile basi).
            $removed = array_values(array_diff($oldTargets, $newTargets));
            if (!empty($removed)) {
                [, $failRm] = $this->syncToMikrotik(
                    fn(MikrotikService $svc) => $svc->deleteProfile($profile->name),
                    $removed
                );
                $failed += $failRm;
            }

            $count++;
        }

        $target = $mtIds === null ? 'semua MikroTik aktif' : (count($mtIds) . ' MikroTik terpilih');
        $msg = "Sinkron MikroTik untuk {$count} profile diatur ke {$target}.";
        if ($failed) $msg .= " Gagal di {$failed} operasi Mikrotik (kemungkinan offline / profile masih dipakai secret).";
        return back()->with($failed ? 'error' : 'success', $msg);
    }

    /**
     * Bulk atur Remote Address / Pool untuk banyak profile sekaligus.
     *  - remote_pool kosong → hapus remote address (— Tidak Diset —).
     *  - Nilai disimpan ke DB (nullable) lalu di-push ke MikroTik target tiap profile
     *    (buildExtra selalu mengirim remote-address, string kosong = clear di router).
     * ISOLIR & profile reseller sudah di-exclude di query pemanggil.
     */
    private function bulkSetRemotePool(Request $request, $profiles)
    {
        $request->validate([
            'remote_pool' => 'nullable|string|max:50',
        ]);

        if ($profiles->isEmpty()) {
            return back()->with('error', 'Tidak ada profile yang bisa diatur (ISOLIR & profile reseller dilewati).');
        }

        $pool = trim((string) $request->input('remote_pool', ''));

        $count = 0; $failed = 0;
        foreach ($profiles as $profile) {
            $profile->update(['remote_address' => $pool !== '' ? $pool : null]);
            $profile->refresh();

            if ($profile->is_active) {
                [, $fail] = $this->syncToMikrotik(
                    fn(MikrotikService $svc) => $svc->updateProfile($profile->name, $profile->rate_limit, $this->buildExtra($profile)),
                    $this->profileTargetIds($profile)
                );
                $failed += $fail;
            }
            $count++;
        }

        $label = $pool !== '' ? "\"{$pool}\"" : 'kosong (Tidak Diset)';
        $msg = "Remote Pool untuk {$count} profile diatur ke {$label}.";
        if ($failed) $msg .= " Gagal sync ke {$failed} Mikrotik.";
        return back()->with($failed ? 'error' : 'success', $msg);
    }

    public function toggle(PppoeProfile $pppoeProfile)
    {
        // ISOLIR profile tidak boleh dinonaktifkan — dipakai sistem untuk skema isolir.
        if ($this->isReserved($pppoeProfile) && $pppoeProfile->is_active) {
            return back()->with('error', "Profile \"{$pppoeProfile->name}\" adalah profile sistem dan tidak dapat dinonaktifkan.");
        }

        $pppoeProfile->update(['is_active' => !$pppoeProfile->is_active]);
        $pppoeProfile->refresh();

        $targets = $this->profileTargetIds($pppoeProfile);

        // RouterOS /ppp/profile tidak punya flag disabled — jadi nonaktif = hapus dari Mikrotik,
        // aktif = tambah/upsert. Kalau ada secret yang masih pakai profile ini, deleteProfile
        // di Mikrotik akan gagal (in-use) → ditangkap di syncToMikrotik sebagai failed.
        if ($pppoeProfile->is_active) {
            [$synced, $failed] = $this->syncToMikrotik(
                fn(MikrotikService $svc) => $svc->updateProfile($pppoeProfile->name, $pppoeProfile->rate_limit, $this->buildExtra($pppoeProfile)),
                $targets
            );
            $msg = "Profile \"{$pppoeProfile->name}\" diaktifkan.";
            if ($synced) $msg .= " Ditambahkan ke {$synced} Mikrotik.";
            if ($failed) $msg .= " Gagal di {$failed} Mikrotik.";
        } else {
            [$synced, $failed] = $this->syncToMikrotik(
                fn(MikrotikService $svc) => $svc->deleteProfile($pppoeProfile->name),
                $targets
            );
            $msg = "Profile \"{$pppoeProfile->name}\" dinonaktifkan.";
            if ($synced) $msg .= " Dihapus dari {$synced} Mikrotik.";
            if ($failed) $msg .= " Gagal di {$failed} Mikrotik (kemungkinan masih dipakai oleh PPPoE secret).";
        }

        return back()->with($failed ? 'error' : 'success', $msg);
    }

    /**
     * Tulis ulang SEMUA profile PPPoE dari database ke MikroTik aktif.
     * Tiap profile hanya didorong ke MikroTik tujuannya (mikrotik_ids); profile
     * tanpa pilihan & ISOLIR didorong ke semua.
     * - Profile is_active=true  → upsert (tambah/update) di Mikrotik
     * - Profile is_active=false → hapus dari Mikrotik (RouterOS /ppp/profile tidak punya disabled flag)
     */
    public function syncAll()
    {
        $profiles = PppoeProfile::whereNull('reseller_id')->get();
        $devices  = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->get();

        if ($profiles->isEmpty()) return back()->with('error', 'Tidak ada profile untuk disinkronkan.');
        if ($devices->isEmpty())  return back()->with('error', 'Tidak ada Mikrotik aktif.');

        $service        = new MikrotikService();
        $devicesSynced  = 0;
        $devicesFailed  = 0;
        $opsPushed      = 0;
        $opsFailed      = 0;
        $failedDevices  = [];

        $activeProfiles   = $profiles->where('is_active', true);
        $inactiveProfiles = $profiles->where('is_active', false);

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) {
                    $devicesFailed++;
                    $failedDevices[] = $device->name;
                    continue;
                }

                $okThisDevice = true;

                // Push profile aktif (upsert) — hanya ke MikroTik tujuannya
                foreach ($activeProfiles as $p) {
                    $targets = $this->profileTargetIds($p);
                    if ($targets !== null && !in_array($device->id, $targets, true)) {
                        continue;
                    }
                    $ok = $service->updateProfile($p->name, $p->rate_limit, $this->buildExtra($p));
                    $ok ? $opsPushed++ : $opsFailed++;
                    if (!$ok) $okThisDevice = false;
                }

                // Hapus profile nonaktif dari Mikrotik.
                // ISOLIR profile dilindungi (reserved) — tidak ikut dihapus walau is_active=false.
                foreach ($inactiveProfiles as $p) {
                    if ($this->isReserved($p)) continue;
                    $targets = $this->profileTargetIds($p);
                    if ($targets !== null && !in_array($device->id, $targets, true)) {
                        continue;
                    }
                    $ok = $service->deleteProfile($p->name);
                    // deleteProfile return false jika profile tidak ada di Mikrotik (sudah bersih) — anggap sukses
                    // atau jika gagal karena masih dipakai secret — anggap failed
                    $ok ? $opsPushed++ : $opsFailed++;
                    if (!$ok) $okThisDevice = false;
                }

                $service->disconnect();

                $okThisDevice ? $devicesSynced++ : $devicesFailed++;
                if (!$okThisDevice) $failedDevices[] = $device->name;
            } catch (\Throwable) {
                $devicesFailed++;
                $failedDevices[] = $device->name;
            }
        }

        $msg = "Sinkronisasi selesai: {$activeProfiles->count()} aktif (upsert) + {$inactiveProfiles->count()} nonaktif (hapus) "
             . "× {$devices->count()} Mikrotik. Berhasil di {$devicesSynced} Mikrotik";
        if ($devicesFailed) {
            $msg .= ", gagal di {$devicesFailed} Mikrotik (" . implode(', ', $failedDevices) . ")";
        }
        $msg .= ". Total operasi: {$opsPushed} sukses, {$opsFailed} gagal.";

        // SETELAH sync ke MikroTik admin: push juga semua paket Official (profile + pool +
        // address-list) ke SEMUA MikroTik reseller. Tujuannya supaya saat reseller dapat
        // pelanggan dengan paket official, secret PPPoE bisa langsung match profile yg sudah
        // ada di sisi MikroTik reseller.
        $officialResult = app(\App\Services\OfficialPackageSyncService::class)->syncAllOfficialToAllResellers();
        if (($officialResult['profiles'] + $officialResult['pools']) > 0) {
            $msg .= ". Paket Official ke MikroTik reseller: {$officialResult['profiles']} profile + "
                  . "{$officialResult['pools']} pool → {$officialResult['devices_ok']} reseller sukses, "
                  . "{$officialResult['devices_fail']} gagal.";
        }

        return back()->with($devicesFailed ? 'error' : 'success', $msg);
    }

    public function template()
    {
        return Excel::download(new PppoeProfileTemplateExport(), 'template-pppoe-profiles.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file'           => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'file.mimes'     => 'Format file harus xlsx, xls, atau csv.',
            'mikrotik_ids'   => 'nullable|array',
            'mikrotik_ids.*' => 'integer|exists:mikrotik_devices,id',
        ]);

        // MikroTik tujuan sinkron untuk seluruh profile di file ini (opsional).
        $targetIds = !empty($request->input('mikrotik_ids'))
            ? array_map('intval', $request->input('mikrotik_ids'))
            : null;

        $importer = new PppoeProfileImport($targetIds);
        Excel::import($importer, $request->file('file'));

        // Sync ke Mikrotik untuk semua profile yang tersimpan
        $officialSvc = app(\App\Services\OfficialPackageSyncService::class);
        $profiles    = PppoeProfile::whereIn('id', $importer->savedIds)->get();

        foreach ($profiles as $profile) {
            $this->syncToMikrotik(
                fn($svc) => $svc->updateProfile($profile->name, $profile->rate_limit, $this->buildExtra($profile)),
                $this->profileTargetIds($profile)
            );
            if ($officialSvc->isOfficialProfile($profile)) {
                $officialSvc->syncProfileToAllResellerMikrotiks($profile);
            }
        }

        $msg = "Import selesai: {$importer->created} dibuat, {$importer->updated} diperbarui";
        if ($importer->skipped) $msg .= ", {$importer->skipped} dilewati (ISOLIR)";
        if ($importer->errors)  $msg .= '. Peringatan: ' . implode('; ', $importer->errors);

        return back()->with($importer->errors ? 'error' : 'success', $msg . '.');
    }

    public function destroy(PppoeProfile $pppoeProfile)
    {
        if ($this->isReserved($pppoeProfile)) {
            return back()->with('error', "Profile \"{$pppoeProfile->name}\" adalah profile sistem dan tidak dapat dihapus.");
        }

        $name    = $pppoeProfile->name;
        $targets = $this->profileTargetIds($pppoeProfile);
        $pppoeProfile->delete();

        [$synced, $failed] = $this->syncToMikrotik(
            fn(MikrotikService $svc) => $svc->deleteProfile($name),
            $targets
        );

        $msg = "Profile \"{$name}\" berhasil dihapus dari sistem.";
        if ($synced) $msg .= " Dihapus dari {$synced} Mikrotik.";
        if ($failed) $msg .= " Gagal hapus di {$failed} Mikrotik.";

        return back()->with('success', $msg);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function buildExtra(PppoeProfile $p): array
    {
        $extra = [];
        // Local/Remote address SELALU dikirim (string kosong = clear di MikroTik).
        // Kalau hanya dikirim saat non-empty, mengubah/menghapus Remote Pool TIDAK
        // terpush ke router (perintah set tak menyertakan field → nilai lama tetap).
        $extra['local-address']  = $p->local_address ?: '';
        $extra['remote-address'] = $p->remote_address ?: '';
        // DNS selalu dikirim — fallback ke default kalau kolom DB kosong.
        $extra['dns-server'] = $p->effectiveDnsServer();
        if ($p->session_timeout) $extra['session-timeout'] = $p->session_timeout;
        if ($p->idle_timeout)    $extra['idle-timeout']    = $p->idle_timeout;
        if ($p->description)     $extra['comment']         = $p->description;
        return $extra;
    }

    /**
     * Jalankan $callback pada MikroTik tujuan, return [synced_count, failed_count].
     *  - $deviceIds null/kosong → semua MikroTik admin aktif
     *  - $deviceIds array       → hanya MikroTik tersebut
     */
    private function syncToMikrotik(callable $callback, ?array $deviceIds = null): array
    {
        $query = MikrotikDevice::where('is_active', true)->whereNull('reseller_id');
        if (!empty($deviceIds)) {
            $query->whereIn('id', $deviceIds);
        }
        $devices = $query->get();

        $synced  = 0;
        $failed  = 0;
        $service = new MikrotikService();

        foreach ($devices as $device) {
            try {
                if ($service->connect($device)) {
                    $result = $callback($service);
                    $service->disconnect();
                    $result ? $synced++ : $failed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable) {
                $failed++;
            }
        }

        return [$synced, $failed];
    }
}
