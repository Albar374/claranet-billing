<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Permission menu "Tiket Survei" (+ varian Edit).
        $read = Permission::firstOrCreate(['name' => 'survey-tickets.index', 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => 'survey-tickets.index.edit', 'guard_name' => 'web']);

        // Teknisi: butuh akses lihat agar bisa membuka & mengisi hasil survei.
        $teknisi = Role::where('guard_name', 'web')
            ->whereRaw('LOWER(name) = ?', ['teknisi'])
            ->first();
        if ($teknisi) {
            $teknisi->givePermissionTo($read);
        }

        // Role yang sudah bisa lihat Tiket Pemasangan otomatis dapat Tiket Survei juga
        // (Lihat + Edit) supaya admin existing tak kehilangan akses menu baru.
        $installRoles = Role::where('guard_name', 'web')
            ->whereHas('permissions', fn ($q) => $q->where('name', 'installation-tickets.index'))
            ->get();
        foreach ($installRoles as $role) {
            $role->givePermissionTo($read);
            if ($role->hasPermissionTo('installation-tickets.index.edit')) {
                $role->givePermissionTo($edit);
            }
        }

        // Re-sync Developer roles agar dapat semua permission baru.
        $allPerms = Permission::where('guard_name', 'web')->get();
        $developerRoles = Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get();
        foreach ($developerRoles as $dev) {
            $dev->syncPermissions($allPerms);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::whereIn('name', ['survey-tickets.index', 'survey-tickets.index.edit'])
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
