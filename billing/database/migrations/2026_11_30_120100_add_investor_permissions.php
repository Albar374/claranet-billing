<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Bagi Hasil Investor:
 *  - investor.index       : lihat investor, kontrak & laporan bagi hasil
 *  - investor.index.edit  : kelola investor/kontrak, buat/hitung ulang laporan draft, link berbagi, kirim WA, pengaturan
 *  - investor.payout      : setujui & tandai dibayar laporan bagi hasil (terpisah dari lihat/kelola)
 * Administrator & Developer mendapat semuanya; role yang punya finance.transactions.index(.edit) ikut mendapat
 * Lihat(/Edit). Setujui & bayar hanya Administrator (diberikan manual lewat menu Role untuk role lain).
 * Idempotent.
 */
return new class extends Migration
{
    private const READ   = 'investor.index';
    private const EDIT   = 'investor.index.edit';
    private const PAYOUT = 'investor.payout';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read   = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit   = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);
        $payout = Permission::firstOrCreate(['name' => self::PAYOUT, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit, $payout]);
                continue;
            }
            if (in_array('finance.transactions.index', $names, true)) $role->givePermissionTo($read);
            if (in_array('finance.transactions.index.edit', $names, true)) $role->givePermissionTo($edit);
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
        Permission::whereIn('name', [self::READ, self::EDIT, self::PAYOUT])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
