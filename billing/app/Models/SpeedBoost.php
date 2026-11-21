<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Produk Speed Boost (tambahan kecepatan sementara). Lihat App\Support\Features\Boost. */
class SpeedBoost extends Model
{
    protected $fillable = [
        'name', 'description', 'rate_limit_up', 'rate_limit_down', 'mikrotik_profile',
        'duration_hours', 'price', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'duration_hours' => 'integer',
        'price'          => 'decimal:2',
        'is_active'      => 'boolean',
        'sort_order'     => 'integer',
    ];

    public function customerBoosts(): HasMany { return $this->hasMany(CustomerBoost::class); }

    public function scopeActive($query) { return $query->where('is_active', true); }

    /** "upload/download" format MikroTik, mis. "50M/50M" ('' bila belum diisi lengkap). */
    public function rateLimit(): string
    {
        $up   = trim((string) $this->rate_limit_up);
        $down = trim((string) $this->rate_limit_down);
        return ($up !== '' && $down !== '') ? "{$up}/{$down}" : '';
    }
}
