<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Kemitraan → Kanban Teknisi Mitra (kemitraan.kanban + .edit = pindah kartu).
 * Permission = nama route (CheckMenuAccess). Role yang sudah bisa melihat tiket gangguan
 * reseller / dashboard kemitraan mendapat akses Lihat; yang punya Edit tiket gangguan reseller
 * mendapat Edit. Administrator & Developer mendapat semuanya. Idempotent.
 */
return new class extends Migration
{
    private const READ = 'kemitraan.kanban';
    private const EDIT = 'kemitraan.kanban.edit';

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
            if (array_intersect(['kemitraan.complaint-tickets', 'kemitraan.installation-tickets', 'kemitraan.dashboard'], $names)) {
                $role->givePermissionTo($read);
            }
            if (array_intersect(['kemitraan.complaint-tickets.edit', 'kemitraan.installation-tickets.edit'], $names)) {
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
