<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migrasi data: pelanggan reseller yang masih pakai paket admin global
     * (reseller_id NULL) dipindah ke salinan paket milik reseller masing-masing.
     *
     * Untuk setiap reseller:
     *   1. Cari semua paket admin yang dipakai oleh pelanggan reseller tsb
     *   2. Untuk tiap paket itu, find-or-create salinan paket reseller-owned (match by name)
     *   3. Update customer.package_id (dan prospect_customers.package_id) ke salinan
     *
     * Idempotent: kalau salinan sudah ada (dari run sebelumnya), reuse.
     */
    public function up(): void
    {
        if (!Schema::hasTable('resellers') || !Schema::hasTable('packages') || !Schema::hasTable('customers')) {
            return;
        }

        $resellers = DB::table('resellers')->get();

        foreach ($resellers as $reseller) {
            // Cari paket admin (reseller_id NULL) yang dipakai pelanggan reseller ini
            $packageIds = DB::table('customers')
                ->where('reseller_id', $reseller->id)
                ->whereNotNull('package_id')
                ->pluck('package_id')
                ->unique();

            // Plus paket yang dipakai prospect_customers
            if (Schema::hasTable('prospect_customers')) {
                $prospectPackageIds = DB::table('prospect_customers')
                    ->where('reseller_id', $reseller->id)
                    ->whereNotNull('package_id')
                    ->pluck('package_id');
                $packageIds = $packageIds->merge($prospectPackageIds)->unique();
            }

            if ($packageIds->isEmpty()) continue;

            $adminPackages = DB::table('packages')
                ->whereIn('id', $packageIds)
                ->whereNull('reseller_id')
                ->get();

            foreach ($adminPackages as $adminPkg) {
                // Find-or-create salinan reseller-owned dengan nama yang sama
                $resellerPkg = DB::table('packages')
                    ->where('reseller_id', $reseller->id)
                    ->where('name', $adminPkg->name)
                    ->first();

                if (!$resellerPkg) {
                    // Tentukan harga: pakai pivot reseller_packages kalau ada, else price asli
                    $pivotPrice = Schema::hasTable('reseller_packages')
                        ? DB::table('reseller_packages')
                            ->where('reseller_id', $reseller->id)
                            ->where('package_id', $adminPkg->id)
                            ->value('price')
                        : null;

                    $newId = DB::table('packages')->insertGetId([
                        'reseller_id'      => $reseller->id,
                        'name'             => $adminPkg->name,
                        'description'      => $adminPkg->description ?? null,
                        'type'             => $adminPkg->type ?? 'pppoe',
                        'speed_download'   => $adminPkg->speed_download ?? 0,
                        'speed_upload'     => $adminPkg->speed_upload ?? 0,
                        'price'            => $pivotPrice ?? $adminPkg->price,
                        'billing_cycle'    => $adminPkg->billing_cycle ?? 1,
                        'mikrotik_profile' => $adminPkg->mikrotik_profile ?? null,
                        'speed_limit'      => $adminPkg->speed_limit ?? null,
                        'is_active'        => $adminPkg->is_active ?? 1,
                        'show_on_landing'  => 0,
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ]);
                    $newPkgId = $newId;
                } else {
                    $newPkgId = $resellerPkg->id;
                }

                // Update customer pakai package_id baru
                DB::table('customers')
                    ->where('reseller_id', $reseller->id)
                    ->where('package_id', $adminPkg->id)
                    ->update(['package_id' => $newPkgId]);

                // Update prospect_customers
                if (Schema::hasTable('prospect_customers')) {
                    DB::table('prospect_customers')
                        ->where('reseller_id', $reseller->id)
                        ->where('package_id', $adminPkg->id)
                        ->update(['package_id' => $newPkgId]);
                }
            }
        }
    }

    public function down(): void
    {
        // Tidak diturunkan otomatis — perlu manual restore jika ingin rollback.
        // Salinan paket reseller dibiarkan tetap ada (tidak destructive).
    }
};
