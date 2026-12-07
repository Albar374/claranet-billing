<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu MODUL PERANGKAT IoT:
 *  - iot.index       : lihat dasbor, akun, perangkat, grafik, peringatan, energi
 *  - iot.index.edit  : kelola akun, perangkat, aturan, pengaturan
 *  - iot.control     : kirim perintah ke perangkat (ON/OFF/Reboot) — izin tunggal tanpa Edit
 * Administrator & Developer mendapat semuanya; role yang punya traffic-setup.index(.edit) ikut mendapat Lihat(/Edit + Perintah).
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'iot.index';
    private const EDIT = 'iot.index.edit';
    private const CONTROL = 'iot.control';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);
        $control = Permission::firstOrCreate(['name' => self::CONTROL, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit, $control]);
                continue;
            }
            if (in_array('traffic-setup.index', $names, true)) $role->givePermissionTo($read);
            if (in_array('traffic-setup.index.edit', $names, true)) $role->givePermissionTo([$edit, $control]);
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
        Permission::whereIn('name', [self::READ, self::EDIT, self::CONTROL])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
