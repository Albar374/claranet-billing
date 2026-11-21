<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menu HRIS tahap 1: Koreksi Absensi, Reimbursement, Departemen & Jabatan.
 * - absensi.corrections.index.edit    = HR yang menyetujui / menerapkan koreksi.
 * - absensi.reimbursements.index.edit = Finance (ACC finance, transfer + catat ke kas).
 * Role baru "finance" dibuat agar bisa langsung ditugaskan ke staf keuangan.
 */
return new class extends Migration
{
    private array $read = ['absensi.corrections.index', 'absensi.reimbursements.index', 'absensi.org.index'];

    private function names(): array
    {
        return array_merge($this->read, array_map(fn ($p) => $p . '.edit', $this->read));
    }

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $all = Permission::whereIn('name', $this->names())->where('guard_name', 'web')->get();

        Role::where('guard_name', 'web')->where('name', 'Administrator')->get()
            ->each(fn (Role $r) => $r->givePermissionTo($all));

        $finance = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finance->givePermissionTo(['absensi.reimbursements.index', 'absensi.reimbursements.index.edit']);

        // HRD memantau reimbursement (tanpa wewenang uang) & menyetujui koreksi.
        Role::where('guard_name', 'web')->where('name', 'hrd')->get()->each(fn (Role $r) => $r->givePermissionTo([
            'absensi.corrections.index', 'absensi.corrections.index.edit',
            'absensi.reimbursements.index', 'absensi.org.index', 'absensi.org.index.edit',
        ]));

        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')->whereIn('name', \App\Models\User::developerRoleNames())->get()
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
