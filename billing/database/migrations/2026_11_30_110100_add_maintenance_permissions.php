<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Perawatan Berkala Aset:
 *  - maintenance.index      : lihat dashboard, rencana, tugas, kalender, riwayat aset, kepatuhan
 *  - maintenance.index.edit : kelola rencana, buat/batalkan/alihkan tugas, isi checklist atas nama teknisi, pengaturan
 * Administrator & Developer mendapat semuanya; role yang punya pops.index / odps.index ikut mendapat maintenance.index
 * (lihat), role yang punya odps.index.edit mendapat maintenance.index.edit.
 * Teknisi portal (portal:teknisi) mengerjakan tugasnya di /teknisi/perawatan tanpa permission menu admin.
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'maintenance.index';
    private const EDIT = 'maintenance.index.edit';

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
