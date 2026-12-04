<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Monitoring Trafik Uplink (dashboard, baca-saja — tanpa varian Edit):
 *  - traffic.index : ringkasan uplink, grafik per interface/POP, saran upgrade, ekspor Excel
 * Administrator & Developer mendapatnya; role yang sudah punya network-routers.index, monitoring.pppoe atau mikrotik.index ikut mendapat.
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'traffic.index';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator'
                || in_array('network-routers.index', $names, true)
                || in_array('monitoring.pppoe', $names, true)
                || in_array('mikrotik.index', $names, true)) {
                $role->givePermissionTo($read);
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
        Permission::whereIn('name', [self::READ])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
