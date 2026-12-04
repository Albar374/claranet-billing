<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Backup Otomatis:
 *  - backup-auto.index        : lihat riwayat & status backup
 *  - backup-auto.index.edit   : pengaturan, backup sekarang, tes koneksi offsite, uji restore, hapus
 *  - backup-auto.download     : unduh file backup (seluruh data) — sengaja terpisah
 * Administrator & Developer mendapat semuanya; role yang sudah punya backup.index (Backup Database manual)
 * ikut mendapat Lihat + Unduh. Idempotent.
 */
return new class extends Migration
{
    private const READ = 'backup-auto.index';
    private const EDIT = 'backup-auto.index.edit';
    private const DOWNLOAD = 'backup-auto.download';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);
        $download = Permission::firstOrCreate(['name' => self::DOWNLOAD, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit, $download]);
                continue;
            }
            if (in_array('backup.index', $names, true)) $role->givePermissionTo([$read, $download]);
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
        Permission::whereIn('name', [self::READ, self::EDIT, self::DOWNLOAD])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
