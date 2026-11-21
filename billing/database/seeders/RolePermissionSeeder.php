<?php

namespace Database\Seeders;

use App\Http\Controllers\RoleController;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Clear permission cache
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permNames = RoleController::allPermissionNames();

        // Create all menu permissions
        $perms = [];
        foreach ($permNames as $name) {
            $perms[] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // Create Developer role and give it all permissions
        $developer = Role::firstOrCreate(['name' => User::DEVELOPER_ROLE, 'guard_name' => 'web']);
        $developer->syncPermissions($perms);

        $this->command->info('Developer role created with ' . count($perms) . ' permissions.');
    }
}
