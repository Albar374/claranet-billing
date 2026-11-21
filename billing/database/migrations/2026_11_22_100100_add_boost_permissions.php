<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Speed Boost:
 *  - boosts.index       : lihat produk & daftar boost
 *  - boosts.index.edit  : akses Edit standar halaman Role (route *.store/*.update/*.destroy)
 *  - boosts.manage      : kelola produk, beri boost, hentikan boost, pengaturan
 * Administrator & Developer mendapat semuanya; role yang punya saldo.index(.edit) ikut mendapat Lihat(/Kelola).
 * Idempotent.
 */
return new class extends Migration
{
    private const READ   = 'boosts.index';
    private const EDIT   = 'boosts.index.edit';
    private const MANAGE = 'boosts.manage';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read   = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit   = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);
        $manage = Permission::firstOrCreate(['name' => self::MANAGE, 'guard_name' => 'web']);

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit, $manage]);
                continue;
            }
            if (in_array('saldo.index', $names, true)) {
                $role->givePermissionTo($read);
            }
            if (in_array('saldo.index.edit', $names, true)) {
                $role->givePermissionTo([$edit, $manage]);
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
        Permission::whereIn('name', [self::READ, self::EDIT, self::MANAGE])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
