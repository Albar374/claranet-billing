<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Penarikan Perangkat:
 *  - device-retrieval.index       : lihat tugas tarik, perangkat belum kembali, laporan & ekspor
 *  - device-retrieval.index.edit  : buat tugas tarik, tugaskan teknisi, catat hasil perangkat, pengaturan
 * Administrator & Developer mendapat semuanya; role yang punya customer-dismantles.index ikut mendapat Lihat,
 * customer-dismantles.index.edit ikut mendapat Edit. Idempotent.
 */
return new class extends Migration
{
    private const READ = 'device-retrieval.index';
    private const EDIT = 'device-retrieval.index.edit';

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
            if (in_array('customer-dismantles.index', $names, true)) $role->givePermissionTo($read);
            if (in_array('customer-dismantles.index.edit', $names, true)) $role->givePermissionTo($edit);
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
