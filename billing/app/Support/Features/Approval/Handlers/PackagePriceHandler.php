<?php

namespace App\Support\Features\Approval\Handlers;

use App\Models\Package;
use App\Support\Features\Approval\ActionRegistry;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalRequest;

/**
 * Penurunan harga paket yang ditahan dari PackageController::update (field lain sudah tersimpan).
 * payload: package_id, old_price, new_price. Ditolak bila harga sudah diubah sejak diajukan.
 */
class PackagePriceHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Turunkan harga paket';
    }

    public function execute(ApprovalRequest $r): string
    {
        $p = Package::query()->find($r->payload['package_id'] ?? null);
        if (!$p) throw new ApprovalException('Paket sudah tidak ada.');

        $old = round((float) ($r->payload['old_price'] ?? 0), 2);
        $new = round((float) ($r->payload['new_price'] ?? 0), 2);
        if (round((float) $p->price, 2) !== $old) {
            throw new ApprovalException('Harga paket sudah berubah sejak permintaan dibuat (sekarang ' . ActionRegistry::rp((float) $p->price) . ') — ajukan ulang.');
        }
        $p->update(['price' => $new]);

        return 'Harga paket ' . $p->name . ' diubah ' . ActionRegistry::rp($old) . ' → ' . ActionRegistry::rp($new) . '.';
    }
}
