<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Audit & Anti-Kecurangan:
 *  - audit-findings.index       : lihat temuan, detail, ekspor CSV
 *  - audit-findings.index.edit  : tandai ditinjau (wajar / ditindaklanjuti), pindai sekarang, pengaturan
 * Sengaja HANYA Administrator & Developer (fitur ini mengawasi kasir/admin lain — tidak diwariskan dari
 * permission lain). Owner bisa memberikannya ke role lain lewat halaman Role. Idempotent.
 */
return new class extends Migration
{
    private const READ = 'audit-findings.index';
    private const EDIT = 'audit-findings.index.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->where('name', 'Administrator')->get() as $role) {
            $role->givePermissionTo([$read, $edit]);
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
