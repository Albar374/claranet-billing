<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Pengaturan → Notifikasi → Notifikasi Grup
 * (notification-channels.index + .edit). Permission = nama route (CheckMenuAccess).
 * Administrator mendapat Lihat + Edit; role yang sudah punya akses WhatsApp
 * (whatsapp.index) atau Pengaturan Notifikasi (notification-settings.index) mendapat
 * Lihat, dan yang punya Edit-nya mendapat Edit. Developer selalu semua permission.
 * Idempotent (firstOrCreate / givePermissionTo).
 */
return new class extends Migration
{
    private const READ = 'notification-channels.index';
    private const EDIT = 'notification-channels.index.edit';

    private const SOURCE_READ = ['whatsapp.index', 'notification-settings.index'];
    private const SOURCE_EDIT = ['whatsapp.index.edit', 'notification-settings.index.edit'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);
        $edit = Permission::firstOrCreate(['name' => self::EDIT, 'guard_name' => 'web']);

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo([$read, $edit]);
                continue;
            }
            if (array_intersect(self::SOURCE_READ, $names)) {
                $role->givePermissionTo($read);
            }
            if (array_intersect(self::SOURCE_EDIT, $names)) {
                $role->givePermissionTo($edit);
            }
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
