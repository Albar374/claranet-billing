<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission untuk menu baru "ABSENSI". Dibuat agar muncul & dapat diatur di
 * Manajemen Role, serta tergerbang oleh CheckMenuAccess (permission = nama route).
 */
return new class extends Migration
{
    /** Permission "read" untuk tiap menu absensi. */
    private array $read = [
        'absensi.index',
        'absensi.records.index',
        'absensi.monitoring',
        'absensi.employees.index',
        'absensi.leaves.index',
        'absensi.shifts.index',
        'absensi.locations.index',
        'absensi.notifications.index',
        'absensi.audit.index',
        'absensi.settings.index',
    ];

    /** Menu yang bisa menulis (punya varian .edit). Dashboard, riwayat, monitoring & audit read-only. */
    private array $editable = [
        'absensi.employees.index',
        'absensi.leaves.index',
        'absensi.shifts.index',
        'absensi.locations.index',
        'absensi.notifications.index',
        'absensi.settings.index',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $names = $this->read;
        foreach ($this->editable as $p) {
            $names[] = $p . '.edit';
        }

        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $perms = Permission::whereIn('name', $names)->where('guard_name', 'web')->get();

        // Administrator: beri semua permission absensi.
        Role::where('guard_name', 'web')->where('name', 'Administrator')->get()
            ->each(fn (Role $r) => $r->givePermissionTo($perms));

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

        $names = $this->read;
        foreach ($this->editable as $p) {
            $names[] = $p . '.edit';
        }
        Permission::whereIn('name', $names)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
