<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Submenu admin baru di INVENTARIS: "Permintaan Teknisi" (inventory.teknisi-requests)
 * & "Stok Teknisi" (inventory.teknisi-stock). Beri permission tersendiri supaya muncul
 * di sidebar & bisa diatur di Manajemen Role.
 *
 * Akses lama dipertahankan: role yang sudah bisa "Stok Barang" (inventory.index)
 * otomatis dapat kedua permission baru ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $reqPerm   = Permission::firstOrCreate(['name' => 'inventory.teknisi-requests', 'guard_name' => 'web']);
        $stockPerm = Permission::firstOrCreate(['name' => 'inventory.teknisi-stock',    'guard_name' => 'web']);

        Role::where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($reqPerm, $stockPerm) {
            if ($role->permissions->pluck('name')->contains('inventory.index')) {
                $role->givePermissionTo([$reqPerm, $stockPerm]);
            }
        });

        // Developer selalu punya semua permission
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

        Permission::whereIn('name', ['inventory.teknisi-requests', 'inventory.teknisi-stock'])
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
