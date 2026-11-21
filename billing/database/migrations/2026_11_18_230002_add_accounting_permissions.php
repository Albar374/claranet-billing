<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission menu Finance → Akuntansi: Bagan Akun & Jurnal Umum (lihat + edit), laporan
 * Buku Besar, Neraca Saldo, Neraca, Laba Rugi (read-only). Permission = nama route (CheckMenuAccess).
 */
return new class extends Migration
{
    private array $read = [
        'finance.accounting.accounts.index',
        'finance.accounting.journals.index',
        'finance.accounting.ledger',
        'finance.accounting.trial-balance',
        'finance.accounting.balance-sheet',
        'finance.accounting.income-statement',
    ];

    /** Menu yang bisa menulis (punya varian .edit). Laporan read-only. */
    private array $editable = [
        'finance.accounting.accounts.index',
        'finance.accounting.journals.index',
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

        // Administrator (bila ada): beri semua permission akuntansi.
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
