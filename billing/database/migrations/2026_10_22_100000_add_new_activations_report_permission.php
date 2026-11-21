<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Submenu LAPORAN › "Laporan Pelanggan Baru" (route reports.new-activations).
 * Sidebar admin menyembunyikan item yang permission-nya belum ada di DB, jadi
 * permission wajib dibuat. Diberikan ke role yang sudah bisa membuka laporan
 * sejenis (reports.new-customers / reports.index). Read-only → tanpa ".edit".
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::firstOrCreate(['name' => 'reports.new-activations', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($perm) {
            $has = $role->permissions->pluck('name');
            if ($has->contains('reports.new-customers') || $has->contains('reports.index')) {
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
        Permission::where('guard_name', 'web')->where('name', 'reports.new-activations')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
