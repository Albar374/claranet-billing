<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Kontrak Digital:
 *  - contracts.index            : lihat daftar kontrak
 *  - contracts.index.edit       : akses Edit standar halaman Role (route *.store/*.update/*.destroy)
 *  - contracts.manage           : buat & kirim, kirim ulang, batalkan kontrak, pengaturan
 *  - contracts.templates (+.edit): kelola template kontrak
 * Administrator & Developer mendapat semuanya; role yang punya customers.index(.edit) ikut mendapat Lihat(/Kelola).
 * Idempotent.
 */
return new class extends Migration
{
    private const NAMES = [
        'contracts.index', 'contracts.index.edit', 'contracts.manage',
        'contracts.templates', 'contracts.templates.edit',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $p = [];
        foreach (self::NAMES as $name) {
            $p[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo(array_values($p));
                continue;
            }
            if (in_array('customers.index', $names, true)) {
                $role->givePermissionTo($p['contracts.index']);
            }
            if (in_array('customers.index.edit', $names, true)) {
                $role->givePermissionTo([$p['contracts.index.edit'], $p['contracts.manage']]);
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
        Permission::whereIn('name', self::NAMES)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
