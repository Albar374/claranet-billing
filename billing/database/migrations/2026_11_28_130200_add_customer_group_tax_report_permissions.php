<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu:
 *  - customer-groups.index (+ .edit)  — Akun Induk (PELANGGAN). Lihat: role yang punya customers.index.
 *  - tax-reports.index (+ .edit)      — Laporan Pajak & Regulasi (FINANCE → Laporan Finance). Lihat: role
 *    yang punya finance.reports.laba-rugi atau reports.index. Edit (ubah tarif) hanya Administrator.
 * Administrator & Developer mendapat semuanya. Idempotent.
 */
return new class extends Migration
{
    private const MAP = [
        'customer-groups.index' => ['customers.index'],
        'tax-reports.index'     => ['finance.reports.laba-rugi', 'reports.index'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perms = [];
        foreach (array_keys(self::MAP) as $read) {
            $perms[$read] = Permission::firstOrCreate(['name' => $read, 'guard_name' => 'web']);
            $perms[$read . '.edit'] = Permission::firstOrCreate(['name' => $read . '.edit', 'guard_name' => 'web']);
        }

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            foreach (self::MAP as $read => $sources) {
                if ($role->name === 'Administrator') {
                    foreach ([$read, $read . '.edit'] as $p) {
                        if (!in_array($p, $names, true)) $role->givePermissionTo($perms[$p]);
                    }
                    continue;
                }
                if (array_intersect($sources, $names) && !in_array($read, $names, true)) {
                    $role->givePermissionTo($perms[$read]);
                }
                // Akun Induk: role yang boleh edit pelanggan ikut boleh kelola akun induk.
                if ($read === 'customer-groups.index' && in_array('customers.index.edit', $names, true)
                    && !in_array('customer-groups.index.edit', $names, true)) {
                    $role->givePermissionTo($perms['customer-groups.index.edit']);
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
        foreach (array_keys(self::MAP) as $read) { $names[] = $read; $names[] = $read . '.edit'; }
        Permission::whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
