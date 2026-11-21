<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu CCTV. Permission = nama route (CheckMenuAccess).
 * Read-only: dashboard, live, playback, event. Read+Edit: kamera, akses, pengaturan.
 * Role mesin: settings.edit → admin, cameras.edit → teknisi, lainnya → guest (CctvSso::role).
 */
return new class extends Migration
{
    private array $read = [
        'cctv.dashboard',
        'cctv.live.index',
        'cctv.cameras.index',
        'cctv.playback.index',
        'cctv.events.index',
        'cctv.access.index',
        'cctv.settings.index',
    ];

    private array $editable = [
        'cctv.cameras.index',
        'cctv.access.index',
        'cctv.settings.index',
    ];

    private function names(): array
    {
        $names = $this->read;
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

        // Administrator (bila ada): beri semua permission CCTV.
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
