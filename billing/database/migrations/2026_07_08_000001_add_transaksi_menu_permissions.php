<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Section menu baru "TRANSAKSI" (Transaksi + Titip Bayar) kini punya permission tersendiri
 * supaya muncul & bisa diset di Manajemen Role.
 *
 * Pertahankan akses lama:
 *  - Titip Bayar dulu ikut permission `invoices.index` (via fallback route→permission).
 *  - Transaksi dulu tanpa gating (semua role bisa) → dianggap bagian Kemitraan.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $titip     = Permission::firstOrCreate(['name' => 'invoices.titip-bayar', 'guard_name' => 'web']);
        $transaksi = Permission::firstOrCreate(['name' => 'kemitraan.transaksi',  'guard_name' => 'web']);

        Role::where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($titip, $transaksi) {
            $perms = $role->permissions->pluck('name');
            if ($perms->contains('invoices.index'))     $role->givePermissionTo($titip);
            if ($perms->contains('kemitraan.dashboard')) $role->givePermissionTo($transaksi);
        });

        // Developer selalu punya semua permission
        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get()
            ->each(fn($dev) => $dev->syncPermissions($allPerms));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::whereIn('name', ['invoices.titip-bayar', 'kemitraan.transaksi'])
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
