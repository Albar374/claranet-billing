<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Integrasi Mitra (Webhook & API Key):
 *  - partner-api.index       : lihat kunci API, webhook, log permintaan & pengiriman, dokumentasi
 *  - partner-api.index.edit  : buat/ubah/cabut kunci, kelola webhook, kirim tes, kirim ulang, pengaturan
 * Hanya Administrator & Developer (kunci API membuka data pelanggan ke pihak luar). Idempotent.
 */
return new class extends Migration
{
    private const READ = 'partner-api.index';
    private const EDIT = 'partner-api.index.edit';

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
