<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Submenu PENGATURAN › Integrasi › "MyAsistant" (route integrasi-myasistant.index).
 * Sidebar admin menyembunyikan item yang permission-nya belum ada di DB, jadi
 * permission (Lihat + Edit) wajib dibuat. Menyangkut kunci & akses data pelanggan
 * lewat bot, jadi sengaja TIDAK otomatis diberikan ke role lain: Developer
 * (sinkron semua) dan Administrator (bypass) saja; role lain diatur di Manajemen Role.
 */
return new class extends Migration
{
    private const PERMS = ['integrasi-myasistant.index', 'integrasi-myasistant.index.edit'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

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
        Permission::where('guard_name', 'web')->whereIn('name', self::PERMS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
