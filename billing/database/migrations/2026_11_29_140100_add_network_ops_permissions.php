<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu IPAM, Kapasitas Jaringan, Kesehatan Integrasi:
 *  - ipam.index (+ .edit = pengaturan)                     ← role yang punya ip-pools.index(.edit)
 *  - capacity.index (+ .edit = pengaturan)                 ← role yang punya odps.index(.edit)
 *  - integration-health.index (+ .edit = periksa & atur)   ← role yang punya radius.index / mikrotik.index (.edit)
 * Administrator & Developer mendapat semuanya. Idempotent.
 */
return new class extends Migration
{
    /** permission baru => permission sumber (role yang punya sumber ikut mendapat). */
    private const MAP = [
        'ipam.index'               => ['ip-pools.index'],
        'capacity.index'           => ['odps.index'],
        'integration-health.index' => ['radius.index', 'mikrotik.index'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perms = [];
        foreach (array_keys(self::MAP) as $name) {
            $perms[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $perms[$name . '.edit'] = Permission::firstOrCreate(['name' => $name . '.edit', 'guard_name' => 'web']);
        }

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            if ($role->name === 'Administrator') {
                $role->givePermissionTo(array_values($perms));
                continue;
            }
            $names = $role->permissions->pluck('name')->all();
            foreach (self::MAP as $name => $sources) {
                foreach ($sources as $src) {
                    if (in_array($src, $names, true)) $role->givePermissionTo($perms[$name]);
                    if (in_array($src . '.edit', $names, true)) $role->givePermissionTo($perms[$name . '.edit']);
                }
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
        $names = [];
        foreach (array_keys(self::MAP) as $n) { $names[] = $n; $names[] = $n . '.edit'; }
        Permission::whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
