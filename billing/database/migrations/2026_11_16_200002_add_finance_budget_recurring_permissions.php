<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu FINANCE baru: "Anggaran" & "Biaya Rutin" (read + .edit).
 * Diberikan ke Administrator; role developer disinkron ke semua permission.
 */
return new class extends Migration
{
    private array $names = [
        'finance.budgets.index',
        'finance.budgets.index.edit',
        'finance.recurrings.index',
        'finance.recurrings.index.edit',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $perms = Permission::whereIn('name', $this->names)->where('guard_name', 'web')->get();

        // Administrator: beri semua permission baru.
        Role::where('guard_name', 'web')->where('name', 'Administrator')->get()
            ->each(fn (Role $r) => $r->givePermissionTo($perms));

        // Developer: selalu punya SEMUA permission.
        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get()
            ->each(fn (Role $dev) => $dev->syncPermissions($allPerms));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', $this->names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
