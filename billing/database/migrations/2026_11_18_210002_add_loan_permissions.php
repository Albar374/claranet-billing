<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Kasbon: Absensi → Kasbon (HR setujui/tolak), Finance → Kasbon Karyawan
 * (cairkan & pelunasan). Permission = nama route (CheckMenuAccess). Self-service "Kasbon Saya"
 * tidak butuh permission (cukup login + terdaftar karyawan).
 */
return new class extends Migration
{
    /** Menu read + varian .edit. */
    private array $editable = [
        'absensi.loans.index',
        'finance.loans.index',
    ];

    private function names(): array
    {
        $names = $this->editable;
        foreach ($this->editable as $p) {
            $names[] = $p . '.edit';
        }
        return $names;
    }

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $names = $this->names();
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $perms = Permission::whereIn('name', $names)->where('guard_name', 'web')->get();

        // Administrator (bila ada): beri semua permission kasbon.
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
        Permission::whereIn('name', $this->names())->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
