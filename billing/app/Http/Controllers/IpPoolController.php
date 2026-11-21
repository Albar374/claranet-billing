<?php

namespace App\Http\Controllers;

use App\Exports\IpPoolTemplateExport;
use App\Imports\IpPoolImport;
use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Services\MikrotikService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class IpPoolController extends Controller
{
    private const RESERVED_NAME = 'ISOLIR';

    private function isReserved(IpPool $pool): bool
    {
        return strcasecmp($pool->name, self::RESERVED_NAME) === 0;
    }

    /**
     * ID MikroTik tujuan sinkron pool ini.
     *  - null  → semua MikroTik aktif (ISOLIR selalu null, atau pool tanpa pilihan)
     *  - array → hanya MikroTik tersebut
     */
    private function poolTargetIds(IpPool $pool): ?array
    {
        if ($this->isReserved($pool)) return null;
        $ids = $pool->mikrotik_ids;
        return !empty($ids) ? array_map('intval', $ids) : null;
    }

    public function index(Request $request)
    {
        // Hanya pool milik admin (reseller_id NULL). Pool reseller dikelola
        // dari menu Kemitraan / Paket / IP Pool.
        $q = IpPool::whereNull('reseller_id');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('ranges', 'like', "%{$search}%")
                  ->orWhere('comment', 'like', "%{$search}%");
            });
        }

        $perPage         = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $ipPools         = $q->orderBy('name')->paginate($perPage)->withQueryString();
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        return view('ip_pools.index', compact('ipPools', 'mikrotikDevices'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100',
            'ranges'         => 'required|string|max:255',
            'comment'        => 'nullable|string|max:255',
            'mikrotik_ids'   => 'nullable|array',
            'mikrotik_ids.*' => 'integer|exists:mikrotik_devices,id',
        ]);

        // ISOLIR selalu sinkron ke SEMUA MikroTik (kolom mikrotik_ids diabaikan).
        $isIsolir = \App\Services\IsolirSyncService::isIsolirName($data['name']);
        $mtIds    = $isIsolir ? null
                  : (!empty($data['mikrotik_ids']) ? array_map('intval', $data['mikrotik_ids']) : null);

        // Address-list target: ISOLIR pool → ISOLIR, lainnya → localnet
        $targetList = $isIsolir ? MikrotikService::LIST_ISOLIR : MikrotikService::LIST_ACTIVE;

        [$synced, $failed] = $this->syncToMikrotik(
            function (MikrotikService $svc) use ($data, $targetList) {
                $ok = $svc->addIpPool($data['name'], $data['ranges'], $data['comment'] ?? '');
                if ($ok) $svc->addPoolRangesToAddressList($targetList, $data['ranges'], 'pool ' . $data['name']);
                return $ok;
            },
            $mtIds
        );

        if ($synced === 0 && $failed > 0) {
            return back()->with('error', "Gagal menambahkan pool \"{$data['name']}\" ke Mikrotik.");
        }

        $pool = IpPool::updateOrCreate(
            ['name' => $data['name']],
            ['ranges' => $data['ranges'], 'comment' => $data['comment'] ?? null, 'mikrotik_ids' => $mtIds]
        );

        $msg = "IP Pool \"{$data['name']}\" berhasil ditambahkan.";
        if ($synced) $msg .= " Tersinkron ke {$synced} Mikrotik.";
        if ($failed) $msg .= " Gagal di {$failed} Mikrotik.";

        // ISOLIR pool → juga push ke semua MikroTik reseller
        if ($this->isReserved($pool)) {
            [$okR, $failR] = app(\App\Services\IsolirSyncService::class)->syncToAllMikrotiks();
            $msg .= " (ISOLIR juga di-sync ke semua MikroTik termasuk reseller: sukses {$okR}, gagal {$failR}.)";
        }
        // Pool yang dipakai profile paket Official → push ke MikroTik reseller juga
        elseif (($officialSvc = app(\App\Services\OfficialPackageSyncService::class))->isOfficialPool($pool)) {
            [$okR, $failR] = $officialSvc->syncPoolToAllResellerMikrotiks($pool);
            if ($okR || $failR) {
                $msg .= " (Paket Official: di-sync ke MikroTik reseller — sukses {$okR}, gagal {$failR}.)";
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'name' => $pool->name, 'message' => $msg]);
        }
        return back()->with('success', $msg);
    }

    public function update(Request $request, IpPool $ipPool)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100',
            'ranges'         => 'required|string|max:255',
            'comment'        => 'nullable|string|max:255',
            'mikrotik_ids'   => 'nullable|array',
            'mikrotik_ids.*' => 'integer|exists:mikrotik_devices,id',
        ]);

        // ISOLIR pool: paksa nama tidak berubah + selalu sinkron ke semua MikroTik
        if ($this->isReserved($ipPool)) {
            $data['name'] = $ipPool->name;
        }

        $isIsolir = $this->isReserved($ipPool);
        $mtIds    = $isIsolir ? null
                  : (!empty($data['mikrotik_ids']) ? array_map('intval', $data['mikrotik_ids']) : null);

        // Address-list target: ISOLIR pool → ISOLIR, lainnya → localnet
        $targetList = $isIsolir ? MikrotikService::LIST_ISOLIR : MikrotikService::LIST_ACTIVE;

        $oldName = $ipPool->name;

        [$synced, $failed] = $this->syncToMikrotik(function (MikrotikService $svc) use ($oldName, $data, $targetList) {
            if ($oldName !== $data['name']) {
                $svc->deleteIpPool($oldName);
            }
            $ok = $svc->addIpPool($data['name'], $data['ranges'], $data['comment'] ?? '');
            if ($ok) $svc->addPoolRangesToAddressList($targetList, $data['ranges'], 'pool ' . $data['name']);
            return $ok;
        }, $mtIds);

        $ipPool->update([
            'name'         => $data['name'],
            'ranges'       => $data['ranges'],
            'comment'      => $data['comment'] ?? null,
            'mikrotik_ids' => $mtIds,
        ]);

        $msg = "IP Pool \"{$data['name']}\" berhasil diperbarui.";
        if ($synced) $msg .= " Tersinkron ke {$synced} Mikrotik.";
        if ($failed) $msg .= " Gagal di {$failed} Mikrotik.";

        // ISOLIR pool → juga push ke semua MikroTik reseller
        if ($this->isReserved($ipPool)) {
            [$okR, $failR] = app(\App\Services\IsolirSyncService::class)->syncToAllMikrotiks();
            $msg .= " (ISOLIR juga di-sync ke semua MikroTik termasuk reseller: sukses {$okR}, gagal {$failR}.)";
        }
        // Pool yang dipakai profile paket Official → push ke MikroTik reseller juga
        elseif (($officialSvc = app(\App\Services\OfficialPackageSyncService::class))->isOfficialPool($ipPool)) {
            [$okR, $failR] = $officialSvc->syncPoolToAllResellerMikrotiks($ipPool);
            if ($okR || $failR) {
                $msg .= " (Paket Official: di-sync ke MikroTik reseller — sukses {$okR}, gagal {$failR}.)";
            }
        }

        return back()->with('success', $msg);
    }

    /**
     * Tulis ulang SEMUA IP Pool dari database ke MikroTik aktif.
     * Tiap pool hanya didorong ke MikroTik tujuannya (mikrotik_ids); pool
     * tanpa pilihan & ISOLIR didorong ke semua.
     */
    public function syncAll()
    {
        $pools   = IpPool::whereNull('reseller_id')->orderBy('name')->get();
        $devices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->get();

        if ($pools->isEmpty())   return back()->with('error', 'Tidak ada IP Pool untuk disinkronkan.');
        if ($devices->isEmpty()) return back()->with('error', 'Tidak ada Mikrotik aktif.');

        $service       = new MikrotikService();
        $devicesSynced = 0;
        $devicesFailed = 0;
        $poolsPushed   = 0;
        $poolsFailed   = 0;
        $failedDevices = [];

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) {
                    $devicesFailed++;
                    $failedDevices[] = $device->name;
                    continue;
                }

                $okThisDevice = true;
                foreach ($pools as $p) {
                    // Lewati pool yang tidak menyasar device ini
                    $targets = $this->poolTargetIds($p);
                    if ($targets !== null && !in_array($device->id, $targets, true)) {
                        continue;
                    }
                    $ok = $service->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                    if ($ok) {
                        // Address-list target: ISOLIR pool → ISOLIR, lainnya → localnet
                        $listName = \App\Services\IsolirSyncService::isIsolirName($p->name)
                            ? MikrotikService::LIST_ISOLIR
                            : MikrotikService::LIST_ACTIVE;
                        $service->addPoolRangesToAddressList($listName, $p->ranges, 'pool ' . $p->name);
                    }
                    $ok ? $poolsPushed++ : $poolsFailed++;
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

        $msg = "Sinkronisasi selesai: {$pools->count()} pool × {$devices->count()} Mikrotik. "
             . "Berhasil di {$devicesSynced} Mikrotik";
        if ($devicesFailed) {
            $msg .= ", gagal di {$devicesFailed} Mikrotik (" . implode(', ', $failedDevices) . ")";
        }
        $msg .= ". Total operasi: {$poolsPushed} sukses, {$poolsFailed} gagal.";

        return back()->with($devicesFailed ? 'error' : 'success', $msg);
    }

    public function template()
    {
        return Excel::download(new IpPoolTemplateExport(), 'template-ip-pools.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file'       => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'file.mimes' => 'Format file harus xlsx, xls, atau csv.',
        ]);

        $importer = new IpPoolImport();
        Excel::import($importer, $request->file('file'));

        // Sync ke Mikrotik untuk semua pool yang tersimpan
        $officialSvc = app(\App\Services\OfficialPackageSyncService::class);
        $pools       = IpPool::whereIn('id', $importer->savedIds)->get();

        foreach ($pools as $pool) {
            $this->syncToMikrotik(
                fn(MikrotikService $svc) => $svc->addIpPool($pool->name, $pool->ranges, $pool->comment ?? ''),
                $this->poolTargetIds($pool)
            );
            if ($officialSvc->isOfficialPool($pool)) {
                $officialSvc->syncPoolToAllResellerMikrotiks($pool);
            }
        }

        $msg = "Import selesai: {$importer->created} dibuat, {$importer->updated} diperbarui";
        if ($importer->skipped) $msg .= ", {$importer->skipped} dilewati (ISOLIR)";
        if ($importer->errors)  $msg .= '. Peringatan: ' . implode('; ', $importer->errors);

        return back()->with($importer->errors ? 'error' : 'success', $msg . '.');
    }

    public function bulkAction(Request $request)
    {
        $ids    = array_filter((array) $request->input('ids', []), 'is_numeric');
        $action = $request->input('action');

        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu pool.');
        }
        if ($action !== 'delete') {
            return back()->with('error', 'Aksi tidak valid.');
        }

        $pools = IpPool::whereIn('id', $ids)
            ->whereNull('reseller_id')
            ->whereRaw('LOWER(name) != ?', ['isolir'])
            ->get();

        $count = 0; $failed = 0;

        foreach ($pools as $pool) {
            [, $fail] = $this->syncToMikrotik(fn($svc) => $svc->deleteIpPool($pool->name), $this->poolTargetIds($pool));
            $failed += $fail;
            $pool->delete();
            $count++;
        }

        $msg = "Dihapus: {$count} IP Pool.";
        if ($failed) $msg .= " Gagal hapus dari {$failed} Mikrotik.";
        return back()->with($failed ? 'error' : 'success', $msg);
    }

    public function destroy(IpPool $ipPool)
    {
        if ($this->isReserved($ipPool)) {
            return back()->with('error', "IP Pool \"{$ipPool->name}\" adalah pool sistem dan tidak dapat dihapus.");
        }

        $name    = $ipPool->name;
        $targets = $this->poolTargetIds($ipPool);

        [$synced, $failed] = $this->syncToMikrotik(
            fn(MikrotikService $svc) => $svc->deleteIpPool($name),
            $targets
        );

        $ipPool->delete();

        $msg = "IP Pool \"{$name}\" berhasil dihapus.";
        if ($synced) $msg .= " Dihapus dari {$synced} Mikrotik.";
        if ($failed) $msg .= " Gagal hapus di {$failed} Mikrotik.";

        return back()->with('success', $msg);
    }

    /**
     * Jalankan $callback pada MikroTik tujuan.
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
