<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = collect([
            'tickets.index',
            'complaint-types.index',
        ])->map(fn (string $name) => Permission::firstOrCreate([
            'name' => $name,
            'guard_name' => 'web',
        ]));

        $developerRole = Role::query()
            ->where('name', User::DEVELOPER_ROLE)
            ->where('guard_name', 'web')
            ->first();

        if ($developerRole) {
            $developerRole->givePermissionTo($permissions);
        }

        $technicianRole = Role::query()
            ->where('name', 'teknisi')
            ->where('guard_name', 'web')
            ->first();

        if ($technicianRole) {
            $technicianRole->givePermissionTo('tickets.index');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissions = Permission::query()
            ->whereIn('name', ['tickets.index', 'complaint-types.index'])
            ->where('guard_name', 'web')
            ->get();

        if ($permissions->isEmpty()) {
            return;
        }

        $permissionsByName = $permissions->pluck('name')->all();

        Role::query()
            ->where('guard_name', 'web')
            ->each(function (Role $role) use ($permissionsByName) {
                $role->revokePermissionTo($permissionsByName);
            });

        Permission::query()
            ->whereIn('name', $permissionsByName)
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
