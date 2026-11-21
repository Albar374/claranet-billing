<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Submenu admin baru "Laporan Pencairan Dana" (vendor.report.withdrawals) di
 * VENDOR › Laporan. Read-only → tak ada varian .edit. Role yang sudah bisa
 * "Pencairan Vendor" (vendor.withdrawals) atau "Laporan Bagi Hasil"
 * (vendor.report.commission) otomatis dapat permission ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::firstOrCreate(['name' => 'vendor.report.withdrawals', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($perm) {
            $has = $role->permissions->pluck('name');
            if ($has->contains('vendor.withdrawals') || $has->contains('vendor.report.commission')) {
                $role->givePermissionTo($perm);
            }
        });

        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get()
            ->each(fn ($dev) => $dev->syncPermissions($allPerms));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('name', 'vendor.report.withdrawals')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
