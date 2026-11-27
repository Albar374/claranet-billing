<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Inventaris → Stok Menipis (inventory.low-stock + .edit = buat draft pembelian,
 * ubah status, tandai diterima, pengaturan). Administrator & Developer mendapat semuanya; role
 * yang sudah punya Stok Barang (inventory.index / .edit) ikut mendapat akses yang setara. Idempotent.
 */
return new class extends Migration
{
    private const READ = 'inventory.low-stock';
    private const EDIT = 'inventory.low-stock.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->where('name', 'Administrator')->get()
            ->each(fn (Role $r) => $r->givePermissionTo([$read, $edit]));

        // Role yang sudah boleh melihat / mengubah Stok Barang → akses setara di Stok Menipis.
        foreach (['inventory.index' => $read, 'inventory.index.edit' => $edit] as $src => $perm) {
            $p = Permission::where('name', $src)->where('guard_name', 'web')->first();
            if (!$p) continue;
            Role::where('guard_name', 'web')->get()
                ->filter(fn (Role $r) => $r->hasPermissionTo($p))
                ->each(fn (Role $r) => $r->givePermissionTo($perm));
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
