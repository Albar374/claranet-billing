<?php

use Illuminate\Database\Migrations\Migration;
use App\Models\Permission;
use App\Models\Role;

return new class extends Migration {
    public function up(): void
    {
        // Permission di-pin ke DB A (mysql). Buat permission menu Log Tracking,
        // lalu beri ke role Developer & Administrator agar menu langsung tampil.
        $perm = Permission::firstOrCreate(['name' => 'tracking.index', 'guard_name' => 'web']);

        foreach (['Developer', 'super-admin', 'superadmin', 'Administrator'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && !$role->hasPermissionTo($perm)) {
                $role->givePermissionTo($perm);
            }
        }
    }

    public function down(): void
    {
        $perm = Permission::where('name', 'tracking.index')->where('guard_name', 'web')->first();
        if ($perm) $perm->delete();
    }
};
