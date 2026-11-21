<?php

use App\Http\Controllers\RoleController;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Akses per-menu dipecah menjadi "Lihat" (permission lama = nama route) & "Edit"
 * (permission baru "{route}.edit"). Ditambah 6 menu yang sebelumnya belum ada di
 * halaman Role (prospects.pending, regionals.index, kemitraan.revenue-report,
 * kemitraan.free-customer-report, reports.titip-bayar, reports.free-customers).
 *
 * Backward-compatible: setiap role yang sudah punya akses Lihat sebuah menu OTOMATIS
 * diberi akses Edit-nya, sehingga role lama tidak kehilangan kemampuan tambah/ubah/hapus.
 * Admin bisa mencabut Edit belakangan untuk membuat role "lihat saja".
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1) Buat semua permission Lihat (read) — termasuk 6 menu baru — dan Edit.
        foreach (RoleController::allManagedPermissionNames() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();

        // 2) Menu baru: warisi akses dari permission "sumber" yang setara sebelumnya.
        $newReadGrants = [
            'prospects.pending'              => 'prospects.index',
            'regionals.index'               => 'packages.index',
            'kemitraan.revenue-report'      => 'kemitraan.commission-report',
            'kemitraan.free-customer-report'=> 'kemitraan.customers',
            'reports.titip-bayar'           => 'reports.index',
            'reports.free-customers'        => 'reports.index',
        ];
        foreach ($roles as $role) {
            $has = $role->permissions->pluck('name');
            foreach ($newReadGrants as $new => $source) {
                if ($has->contains($source)) {
                    $role->givePermissionTo($new);
                }
            }
        }

        // 3) Akses Edit: role yang sudah bisa "Lihat" sebuah menu → beri "Edit"-nya.
        $roles = Role::where('guard_name', 'web')->with('permissions')->get();
        foreach ($roles as $role) {
            if (\App\Models\User::isDeveloperRoleName($role->name)) continue; // developer disync penuh di bawah
            $has = $role->permissions->pluck('name')->all();
            $grant = [];
            foreach (RoleController::allPermissionNames() as $read) {
                if (RoleController::permissionHasEdit($read) && in_array($read, $has, true)) {
                    $grant[] = RoleController::editPermissionName($read);
                }
            }
            if ($grant) $role->givePermissionTo($grant);
        }

        // 4) Developer selalu punya semua permission (read + edit).
        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get()
            ->each(fn ($dev) => $dev->syncPermissions($allPerms));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Hapus semua permission Edit; menu baru dibiarkan (tidak merusak).
        Permission::where('guard_name', 'web')
            ->where('name', 'like', '%.edit')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
