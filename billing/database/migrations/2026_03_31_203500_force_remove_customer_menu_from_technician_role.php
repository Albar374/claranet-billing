<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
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

        if (!$technicianRole) {
            return;
        }

        $permissionIds = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['customers.index'])
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            $technicianRole->permissions()->detach($permissionIds);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $technicianRole = Role::query()
            ->where('name', 'teknisi')
            ->where('guard_name', 'web')
            ->first();

        if (!$technicianRole) {
            return;
        }

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['customers.index'])
            ->pluck('name')
            ->all();

        if ($permissions !== []) {
            $technicianRole->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
