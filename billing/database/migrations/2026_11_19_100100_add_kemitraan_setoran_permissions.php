<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Kemitraan → Setoran Mitra (kemitraan.setoran.index + .edit).
 * Permission = nama route (CheckMenuAccess). Role yang sudah punya akses Pencairan Dana
 * (kemitraan.pencairan) otomatis mendapat akses Lihat; yang punya Edit pencairan mendapat
 * Edit setoran. Idempotent (firstOrCreate / givePermissionTo).
 */
return new class extends Migration
{
    private const READ = 'kemitraan.setoran.index';
    private const EDIT = 'kemitraan.setoran.index.edit';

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
            if (in_array('kemitraan.pencairan', $names, true)) {
                $role->givePermissionTo($read);
            }
            if (in_array('kemitraan.pencairan.edit', $names, true)) {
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
