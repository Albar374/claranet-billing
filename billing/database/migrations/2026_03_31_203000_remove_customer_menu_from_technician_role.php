<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $technicianRole = Role::query()
            ->where('name', 'teknisi')
            ->where('guard_name', 'web')
            ->first();

        if ($technicianRole && $technicianRole->hasPermissionTo('customers.index')) {
            $technicianRole->revokePermissionTo('customers.index');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $technicianRole = Role::query()
            ->where('name', 'teknisi')
            ->where('guard_name', 'web')
            ->first();

        if ($technicianRole && !$technicianRole->hasPermissionTo('customers.index')) {
            $technicianRole->givePermissionTo('customers.index');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
