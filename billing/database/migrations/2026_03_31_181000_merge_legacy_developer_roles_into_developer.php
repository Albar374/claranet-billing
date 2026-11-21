<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles')) {
            return;
        }

        $guardName = 'web';
        $developerRoleId = DB::table('roles')
            ->where('name', 'Developer')
            ->where('guard_name', $guardName)
            ->value('id');

        foreach (['super-admin', 'superadmin'] as $legacyRoleName) {
            $legacyRoleId = DB::table('roles')
                ->where('name', $legacyRoleName)
                ->where('guard_name', $guardName)
                ->value('id');

            if (!$legacyRoleId) {
                continue;
            }

            if (!$developerRoleId) {
                DB::table('roles')
                    ->where('id', $legacyRoleId)
                    ->update([
                        'name' => 'Developer',
                        'updated_at' => now(),
                    ]);

                $developerRoleId = $legacyRoleId;
                continue;
            }

            if ($developerRoleId === $legacyRoleId) {
                continue;
            }

            if (Schema::hasTable('role_has_permissions')) {
                $permissionIds = DB::table('role_has_permissions')
                    ->where('role_id', $legacyRoleId)
                    ->pluck('permission_id');

                foreach ($permissionIds as $permissionId) {
                    DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'role_id' => $developerRoleId,
                    ]);
                }
            }

            if (Schema::hasTable('model_has_roles')) {
                $assignments = DB::table('model_has_roles')
                    ->where('role_id', $legacyRoleId)
                    ->get();

                foreach ($assignments as $assignment) {
                    DB::table('model_has_roles')->insertOrIgnore([
                        'role_id' => $developerRoleId,
                        'model_type' => $assignment->model_type,
                        'model_id' => $assignment->model_id,
                    ]);
                }

                DB::table('model_has_roles')
                    ->where('role_id', $legacyRoleId)
                    ->delete();
            }

            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')
                    ->where('role_id', $legacyRoleId)
                    ->delete();
            }

            DB::table('roles')
                ->where('id', $legacyRoleId)
                ->delete();
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('roles')) {
            return;
        }

        $developerRoleId = DB::table('roles')
            ->where('name', 'Developer')
            ->where('guard_name', 'web')
            ->value('id');

        if ($developerRoleId) {
            DB::table('roles')
                ->where('id', $developerRoleId)
                ->update([
                    'name' => 'super-admin',
                    'updated_at' => now(),
                ]);
        }
    }
};
