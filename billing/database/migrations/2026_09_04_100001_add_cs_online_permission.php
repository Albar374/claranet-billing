<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menu admin baru "CS Online" (cs-online.index). Role yang sudah bisa
 * "Chat WA (Gateway)" (wachat.index) otomatis dapat permission ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::firstOrCreate(['name' => 'cs-online.index', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($perm) {
            if ($role->permissions->pluck('name')->contains('wachat.index')) {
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
        Permission::where('name', 'cs-online.index')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
