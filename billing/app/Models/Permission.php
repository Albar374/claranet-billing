<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission shared lintas perusahaan — pin ke mysql sama seperti Role.
 * Lihat App\Models\Role untuk alasan lengkap.
 */
class Permission extends SpatiePermission
{
    protected $connection = 'mysql';

    /** Sama dengan Spatie; guard tanpa provider (mis. sanctum) jatuh ke model guard web. */
    public function users(): BelongsToMany
    {
        return $this->morphedByMany(
            Role::userModelForGuard($this->attributes['guard_name'] ?? config('auth.defaults.guard')),
            'model',
            config('permission.table_names.model_has_permissions'),
            app(PermissionRegistrar::class)->pivotPermission,
            config('permission.column_names.model_morph_key')
        );
    }
}
