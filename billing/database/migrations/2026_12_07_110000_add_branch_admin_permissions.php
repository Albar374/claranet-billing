<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Cabang (Multi Cabang):
 *  - branches.index       : lihat daftar cabang, penugasan user, pemetaan zona/regional, pratinjau sinkron
 *  - branches.index.edit  : tambah/ubah/hapus cabang, tugaskan user, petakan zona/regional, sinkronkan, pengaturan
 * Hanya Administrator & Developer yang otomatis mendapatkannya (menu ini mengatur hak akses data,
 * jadi tidak diturunkan dari permission lain). Idempotent.
 */
return new class extends Migration
{
    private const READ = 'branches.index';
    private const EDIT = 'branches.index.edit';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->where('name', 'Administrator')->get()
            ->each(fn (Role $role) => $role->givePermissionTo([$read, $edit]));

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
