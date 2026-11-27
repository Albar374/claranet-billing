<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission RETENSI:
 *  - churn.index (+ .edit)               : Pelanggan Berisiko (lihat / tindak lanjut, hitung ulang, pengaturan)
 *  - termination-credits.index (+ .edit) : Kredit Berhenti Langganan (lihat / putuskan, pengaturan)
 * Administrator & Developer mendapat semuanya; role dengan customers.index(.edit) ikut mendapat churn Lihat(/Edit);
 * role dengan saldo.index(.edit) ikut mendapat Kredit Berhenti Lihat(/Edit). Idempotent.
 */
return new class extends Migration
{
    private const NAMES = [
        'churn.index', 'churn.index.edit',
        'termination-credits.index', 'termination-credits.index.edit',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $p = [];
        foreach (self::NAMES as $name) {
            $p[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo(array_values($p));
                continue;
            }
            if (in_array('customers.index', $names, true)) $role->givePermissionTo($p['churn.index']);
            if (in_array('customers.index.edit', $names, true)) $role->givePermissionTo($p['churn.index.edit']);
            if (in_array('saldo.index', $names, true)) $role->givePermissionTo($p['termination-credits.index']);
            if (in_array('saldo.index.edit', $names, true)) $role->givePermissionTo($p['termination-credits.index.edit']);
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
        Permission::whereIn('name', self::NAMES)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
