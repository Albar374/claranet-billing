<?php

namespace App\Support\Features\Approval\Handlers;

use App\Models\Customer;
use App\Models\Package;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalRequest;

/**
 * Pindah pelanggan ke paket lebih murah lewat EDIT LANGSUNG (di luar alur pengajuan Ubah Paket).
 *
 * payload mode 'single' (CustomerController::update): customer_id, from_package_id, to_package_id, sync (bool —
 *   admin menekan "Simpan & Sinkron ke MikroTik"). Menerapkan package_id (+ regional ISP kosong ikut paket,
 *   sama dgn reconcilePackageRegional), CustomerObserver menyinkron RADIUS; sync → PackageChange::pushNetwork.
 * payload mode 'bulk' (CustomerController::bulkEdit): customer_ids, to_package_id — mass update persis seperti bulkEdit.
 */
class PackageDowngradeHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Pindah ke paket lebih murah';
    }

    public function execute(ApprovalRequest $r): string
    {
        $p  = (array) $r->payload;
        $to = Package::query()->find($p['to_package_id'] ?? null);
        if (!$to) throw new ApprovalException('Paket tujuan sudah tidak ada.');

        if (($p['mode'] ?? 'single') === 'bulk') {
            $ids = array_values(array_filter(array_map('intval', (array) ($p['customer_ids'] ?? []))));
            if (!$ids) throw new ApprovalException('Tidak ada pelanggan dalam permintaan.');
            $n = Customer::query()->whereIn('id', $ids)->update(['package_id' => $to->id]);
            return "{$n} pelanggan dipindah ke paket {$to->name}.";
        }

        $c = Customer::query()->with(['package', 'mikrotikDevice'])->find($p['customer_id'] ?? null);
        if (!$c) throw new ApprovalException('Pelanggan sudah tidak ada.');
        if ((int) $c->package_id !== (int) ($p['from_package_id'] ?? 0)) {
            throw new ApprovalException('Paket pelanggan sudah berubah sejak permintaan dibuat — ajukan ulang.');
        }
        if (!$c->reseller_id && $to->regional_id && $c->regional_id && (int) $c->regional_id !== (int) $to->regional_id) {
            throw new ApprovalException('Paket "' . $to->name . '" berada di regional lain dari pelanggan.');
        }

        $oldUser = $c->pppoe_username;
        $oldPass = $c->pppoe_password;
        $oldDev  = $c->mikrotik_device_id;
        $oldPkg  = $c->package_id;

        $upd = ['package_id' => $to->id];
        if (!$c->reseller_id && !$c->regional_id && $to->regional_id) $upd['regional_id'] = $to->regional_id;
        $c->update($upd); // CustomerObserver → sinkron RADIUS (sama dengan simpan form edit)

        $msg = "Paket {$c->name} diubah ke {$to->name}.";
        if (!empty($p['sync']) && class_exists(\App\Support\Features\Upgrade\PackageChange::class)) {
            $c->load(['package', 'mikrotikDevice']);
            $net = \App\Support\Features\Upgrade\PackageChange::pushNetwork($c, $oldUser, $oldPass, $oldDev, $oldPkg);
            if ($net !== '') $msg .= ' ' . trim($net);
        }
        return $msg;
    }
}
