<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Template isi Kontrak Digital (placeholder {nama_pelanggan} dst. — lihat Contract::PLACEHOLDERS). */
class ContractTemplate extends Model
{
    protected $fillable = ['name', 'body', 'is_default', 'is_active'];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active'  => 'boolean',
    ];

    public function contracts(): HasMany { return $this->hasMany(CustomerContract::class, 'template_id'); }

    public function scopeActive($query) { return $query->where('is_active', true); }
}
