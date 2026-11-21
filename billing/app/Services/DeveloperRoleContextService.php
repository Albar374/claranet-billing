<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use App\Models\Permission;
use App\Models\Role;

class DeveloperRoleContextService
{
    private const SESSION_KEY = 'developer.active_role_id';

    public function activeRoleFor(User $user): ?Role
    {
        if (!$user->isDeveloper()) {
            $this->clear();

            return null;
        }

        $roleId = session(self::SESSION_KEY);
        if (!$roleId) {
            return null;
        }

        $role = Role::query()
            ->whereKey($roleId)
            ->where('guard_name', 'web')
            ->first();

        if (!$role || User::isDeveloperRoleName($role->name)) {
            $this->clear();

            return null;
        }

        return $role;
    }

    public function isActingAsRole(User $user): bool
    {
        return $this->activeRoleFor($user) !== null;
    }

    public function canUseDeveloperBypass(User $user): bool
    {
        return $user->isDeveloper() && !$this->isActingAsRole($user);
    }

    public function availableRoles(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->whereNotIn('name', User::developerRoleNames())
            ->orderBy('name')
            ->get();
    }

    public function switchToRole(User $user, Role $role): void
    {
        if (!$user->isDeveloper()) {
            return;
        }

        if ($role->guard_name !== 'web' || User::isDeveloperRoleName($role->name)) {
            $this->clear();

            return;
        }

        session([self::SESSION_KEY => $role->id]);
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function currentRoleNameFor(User $user): ?string
    {
        return $this->activeRoleFor($user)?->name;
    }

    public function displayRoleNameFor(User $user): string
    {
        if ($activeRole = $this->activeRoleFor($user)) {
            return $activeRole->name;
        }

        $primaryRoleName = $user->getRoleNames()->first();

        if (User::isDeveloperRoleName($primaryRoleName)) {
            return User::DEVELOPER_ROLE;
        }

        return $primaryRoleName ?? 'User';
    }

    public function hasRole(User $user, string|array $roles): bool
    {
        // Nama role dibandingkan case-insensitive: seeder membuat 'teknisi' sedangkan
        // kode/produksi memakai 'Teknisi' (Spatie hasRole() case-sensitive).
        $roles = is_string($roles) ? explode('|', $roles) : Arr::wrap($roles);

        $activeRole = $this->activeRoleFor($user);
        if (!$activeRole) {
            return $user->hasRoleInsensitive($roles);
        }

        return in_array(mb_strtolower($activeRole->name), array_map('mb_strtolower', $roles), true);
    }

    public function canAccessPermission(User $user, string $permission): bool
    {
        if (!$this->permissionExists($permission)) {
            return false;
        }

        $activeRole = $this->activeRoleFor($user);
        if (!$activeRole) {
            return $user->can($permission);
        }

        return $activeRole->hasPermissionTo($permission);
    }

    private function permissionExists(string $permission): bool
    {
        return Permission::query()
            ->where('name', $permission)
            ->where('guard_name', 'web')
            ->exists();
    }
}
