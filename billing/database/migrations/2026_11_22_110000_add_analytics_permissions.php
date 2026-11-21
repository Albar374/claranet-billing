<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Analitik Bisnis (analytics.index — baca saja, tanpa varian .edit).
 * Administrator & Developer mendapatkannya; role yang sudah punya reports.index (Laporan Pendapatan)
 * ikut mendapat akses Lihat. Idempotent.
 */
return new class extends Migration
{
    private const READ = 'analytics.index';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator' || in_array('reports.index', $names, true)) {
                if (!in_array(self::READ, $names, true)) $role->givePermissionTo($read);
            }
        }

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
        Permission::where('name', self::READ)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
