<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Sewa Tiang & Izin Jaringan:
 *  - poles.index      : lihat ringkasan, tiang, peta, kontrak sewa, pembayaran, izin, unduh foto/bukti/dokumen
 *  - poles.index.edit : kelola tiang (+ impor CSV), kontrak sewa, catat/hapus pembayaran, izin, pengaturan
 * Administrator & Developer mendapat semuanya; role yang punya pops.index / odps.index ikut mendapat poles.index
 * (lihat), role yang punya odps.index.edit mendapat poles.index.edit.
 * Teknisi portal (portal:teknisi) menambah/memperbarui tiang di /teknisi/tiang tanpa permission menu admin.
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'poles.index';
    private const EDIT = 'poles.index.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit]);
                continue;
            }
            if (in_array('pops.index', $names, true) || in_array('odps.index', $names, true)) $role->givePermissionTo($read);
            if (in_array('odps.index.edit', $names, true)) $role->givePermissionTo($edit);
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
