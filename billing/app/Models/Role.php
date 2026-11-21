<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

/**
 * RBAC (roles + permissions + pivot model_has_roles/permissions + role_has_permissions)
 * adalah data SHARED untuk multi-company. Wajib di DB A (mysql).
 *
 * Tanpa pin, ketika user Perusahaan B membuka halaman /roles default DB adalah
 * mysql_b. Subquery cross-DB ke `billgate.users` ditolak MySQL karena user
 * `billing_isp_b` tidak punya grant pada DB A.
 */
class Role extends SpatieRole
{
    protected $connection = 'mysql';

    protected $casts = ['hide_nominal' => 'boolean'];

    /**
     * Sama dengan Spatie, tetapi bila guard (atribut guard_name / guard default) tidak punya
     * provider model — mis. guard default `sanctum` setelah request API di proses yang sama —
     * jatuh ke model guard `web`, bukan error "Class name must be a valid object or a string"
     * pada Role::withCount('users') (halaman /roles).
     */
    public function users(): BelongsToMany
    {
        return $this->morphedByMany(
            self::userModelForGuard($this->attributes['guard_name'] ?? config('auth.defaults.guard')),
            'model',
            config('permission.table_names.model_has_roles'),
            app(PermissionRegistrar::class)->pivotRole,
            config('permission.column_names.model_morph_key')
        );
    }

    /** Model user untuk guard; fallback ke guard web lalu provider users. */
    public static function userModelForGuard(?string $guard): string
    {
        return ($guard ? getModelForGuard($guard) : null)
            ?: getModelForGuard('web')
            ?: config('auth.providers.users.model', User::class);
    }
}
