<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Peta Sebaran & Heatmap (baca-saja, tanpa .edit):
 *  - geo-insight.index : lihat peta sebaran (sel grid teragregasi), tabel per area, ekspor Excel
 * Administrator & Developer mendapatnya; role yang sudah punya Map Pelanggan / Peta Jaringan / Kapasitas Jaringan ikut mendapat.
 * Marker pelanggan individual tetap butuh customers.index (dicek di controller). Idempotent.
 */
return new class extends Migration
{
    private const READ = 'geo-insight.index';
    private const FROM = ['customers.map', 'network-map.index', 'capacity.index'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate(['name' => self::READ, 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator' || array_intersect(self::FROM, $names)) {
                $role->givePermissionTo($read);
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
        Permission::where('name', self::READ)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
