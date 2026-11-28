<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Kolektor Lapangan:
 *  - collector.index       : lihat rekap kolektor, penugasan & setoran
 *  - collector.index.edit  : atur penugasan, terima/tolak setoran, pengaturan
 *  - collector.tasks       : "Tagih Lapangan" — daftar tagihan milik kolektor (hanya pelanggan yang ditugaskan)
 *  - collector.tasks.edit  : catat bayar tunai, hasil kunjungan, ajukan setoran
 * Administrator & Developer mendapat semuanya; role yang punya invoices.titip-bayar(.edit) ikut mendapat
 * collector.index(.edit). Role baru "Kolektor" (bila belum ada) mendapat collector.tasks + .edit.
 * Idempotent.
 */
return new class extends Migration
{
    private const ADMIN_READ = 'collector.index';
    private const ADMIN_EDIT = 'collector.index.edit';
    private const TASK_READ  = 'collector.tasks';
    private const TASK_EDIT  = 'collector.tasks.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perms = [];
        foreach ([self::ADMIN_READ, self::ADMIN_EDIT, self::TASK_READ, self::TASK_EDIT] as $name) {
            $perms[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo(array_values($perms));
                continue;
            }
            if (in_array('invoices.titip-bayar', $names, true)) $role->givePermissionTo($perms[self::ADMIN_READ]);
            if (in_array('invoices.titip-bayar.edit', $names, true)) $role->givePermissionTo($perms[self::ADMIN_EDIT]);
        }

        // Role siap pakai untuk staf kolektor (tidak mengubah role yang sudah ada bila namanya sama).
        $kolektor = Role::where('guard_name', 'web')->where('name', 'Kolektor')->first();
        if (!$kolektor) {
            $kolektor = Role::create(['name' => 'Kolektor', 'guard_name' => 'web']);
            $kolektor->givePermissionTo([$perms[self::TASK_READ], $perms[self::TASK_EDIT]]);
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
        Permission::whereIn('name', [self::ADMIN_READ, self::ADMIN_EDIT, self::TASK_READ, self::TASK_EDIT])
            ->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
