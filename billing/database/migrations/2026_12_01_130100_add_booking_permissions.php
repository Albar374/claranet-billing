<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Jadwal Pemasangan (Booking):
 *  - booking.index      : lihat kalender booking (hari/minggu), detail booking, template slot & tanggal tutup
 *  - booking.index.edit : kelola slot/tanggal tutup/pengaturan, booking manual, ubah jadwal, batalkan,
 *                         tugaskan teknisi/tim, tandai selesai / tidak hadir
 * Administrator & Developer mendapat semuanya; role yang punya installation-requests.index(.edit) ikut mendapat Lihat(/Edit).
 * Teknisi portal (portal:teknisi) melihat booking miliknya di /teknisi/jadwal-pasang tanpa permission menu admin.
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'booking.index';
    private const EDIT = 'booking.index.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit]);
                continue;
            }
            if (in_array('installation-requests.index', $names, true)) $role->givePermissionTo($read);
            if (in_array('installation-requests.index.edit', $names, true)) $role->givePermissionTo($edit);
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
