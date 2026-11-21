<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Saldo Pelanggan (saldo.index + saldo.index.edit = top up/penyesuaian/bayar dari saldo).
 * Administrator & Developer mendapat semuanya; role yang punya payments.index(.edit) ikut mendapat Lihat(/Edit).
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'saldo.index';
    private const EDIT = 'saldo.index.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit]);
                continue;
            }
            if (in_array('payments.index', $names, true)) {
                $role->givePermissionTo($read);
            }
            if (in_array('payments.index.edit', $names, true)) {
                $role->givePermissionTo($edit);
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
        Permission::whereIn('name', [self::READ, self::EDIT])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
