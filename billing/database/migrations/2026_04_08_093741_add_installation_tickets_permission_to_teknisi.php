<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::firstOrCreate([
            'name'       => 'installation-tickets.index',
            'guard_name' => 'web',
        ]);

        // Assign to Teknisi role
        $teknisi = Role::where('guard_name', 'web')
            ->whereRaw('LOWER(name) = ?', ['teknisi'])
            ->first();

        if ($teknisi) {
            $teknisi->givePermissionTo($perm);
        }

        // Re-sync Developer roles to ensure they get the new permission
        $allPerms = Permission::where('guard_name', 'web')->get();
        $developerRoles = Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get();
        foreach ($developerRoles as $dev) {
            $dev->syncPermissions($allPerms);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::where('name', 'installation-tickets.index')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
