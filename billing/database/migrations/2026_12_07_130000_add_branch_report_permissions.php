<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Laporan per Cabang (baca-saja, tanpa .edit):
 *  - branch-reports.index : lihat laporan per cabang + drill-down per area, ekspor Excel
 * Administrator & Developer mendapatnya; role yang sudah punya Laporan Pendapatan / Analitik Bisnis /
 * Laporan Owner ikut mendapat. Daftar pelanggan menunggak tetap butuh customers.index (dicek di controller).
 * Idempotent.
 */
return new class extends Migration
{
    private const READ = 'branch-reports.index';
    private const FROM = ['reports.index', 'analytics.index', 'owner-report.index'];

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
