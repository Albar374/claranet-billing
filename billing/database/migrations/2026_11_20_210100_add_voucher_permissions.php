<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Voucher Hotspot:
 *  - vouchers.index (+ .edit) : profil, generate batch, kirim ke router, sync, cetak, penjualan
 *  - vouchers.report          : laporan penjualan voucher (read-only)
 * Administrator & Developer mendapat semuanya. Idempotent.
 */
return new class extends Migration
{
    private const PERMS = ['vouchers.index', 'vouchers.index.edit', 'vouchers.report'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perms = collect(self::PERMS)->map(fn ($n) => Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']));

        [$read, $edit, $report] = $perms->all();
        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit, $report]);
                continue;
            }
            // Yang sudah mengelola Router MikroTik → ikut melihat (Edit bila punya edit router).
            if (in_array('mikrotik.index', $names, true)) {
                $role->givePermissionTo([$read, $report]);
            }
            if (in_array('mikrotik.index.edit', $names, true)) {
                $role->givePermissionTo($edit);
            }
            // Finance → laporan penjualan voucher.
            if (in_array('finance.index', $names, true)) {
                $role->givePermissionTo($report);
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
        Permission::whereIn('name', self::PERMS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
