<?php

namespace App\AppModules\Portal;

use App\Models\User;
use App\Models\Vendor;

/**
 * Basis Portal Vendor (VendorPortalController): menu hanya untuk teknisi yang ditandai Vendor aktif
 * (vendor kanonik di mysql) — sama dengan WebMenu::staffPortal & VendorPortalController::vendor().
 * Pelanggan vendor diambil dari DB konteks aktif (engine belum bisa gabung DB A & B).
 */
abstract class TkVendorBase extends TeknisiBase
{
    protected static function vendorOf(?User $user): ?Vendor
    {
        if (!$user) return null;
        return Vendor::on('mysql')->where('user_id', $user->id)->where('is_active', true)->first();
    }

    public function canView(User $user): bool
    {
        return parent::canView($user) && self::vendorOf($user) !== null;
    }
}
