<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Produk masa aktif Paket Prabayar. Lihat App\Support\Features\Prepaid\Prepaid. */
class PrepaidProduct extends Model
{
    protected $fillable = ['name', 'description', 'package_id', 'days', 'price', 'is_active', 'sort'];

    protected $casts = [
        'package_id' => 'integer',
        'days'       => 'integer',
        'price'      => 'decimal:2',
        'is_active'  => 'boolean',
        'sort'       => 'integer',
    ];

    public function package(): BelongsTo { return $this->belongsTo(Package::class); }
    public function periods(): HasMany { return $this->hasMany(PrepaidPeriod::class, 'product_id'); }

    public function scopeActive($query) { return $query->where('is_active', true); }
}
