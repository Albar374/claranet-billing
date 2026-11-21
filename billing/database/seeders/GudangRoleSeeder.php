<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class GudangRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Inventory-related permissions for gudang role
        $permNames = [
            'dashboard',
            'inventory.index',
            'inventory.damaged',
            'inventory.checks',
            'inventory-categories.index',
            'inventory-units.index',
        ];

        $perms = [];
        foreach ($permNames as $name) {
            $perms[] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $role = Role::firstOrCreate(['name' => 'Gudang', 'guard_name' => 'web']);
        $role->syncPermissions($perms);

        // Ensure Teknisi role exists (if not yet created)
        Role::firstOrCreate(['name' => 'Teknisi', 'guard_name' => 'web']);

        $this->command->info("Role 'Gudang' siap dengan " . count($perms) . " permissions.");
    }
}
