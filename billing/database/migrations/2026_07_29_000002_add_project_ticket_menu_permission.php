<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Submenu admin baru "Tiket Project" (project-tickets.index) di menu TIKET.
 * Role yang sudah bisa "Tiket Gangguan" (tickets.index) otomatis dapat permission ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perm = Permission::firstOrCreate(['name' => 'project-tickets.index', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($perm) {
            if ($role->permissions->pluck('name')->contains('tickets.index')) {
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
        Permission::where('name', 'project-tickets.index')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
