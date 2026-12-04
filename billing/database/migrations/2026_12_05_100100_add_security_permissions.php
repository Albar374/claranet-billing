<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Keamanan Login:
 *  - security.index       : lihat halaman Keamanan Login (status 2FA & kunci per user)
 *  - security.index.edit  : ubah pengaturan, buka kunci akun, reset 2FA, paksa logout
 *  - security.logins      : Riwayat Login (baca-saja + ekspor Excel)
 * Administrator & Developer mendapat semuanya; role yang punya users.index ikut mendapat Riwayat Login.
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'security.index';
    private const EDIT = 'security.index.edit';
    private const LOGINS = 'security.logins';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);
        $logins = Permission::firstOrCreate(['name' => self::LOGINS, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit, $logins]);
                continue;
            }
            if (in_array('users.index', $names, true)) $role->givePermissionTo($logins);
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
        Permission::whereIn('name', [self::READ, self::EDIT, self::LOGINS])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
