<?php

namespace App\Support\Features\Fup\Models;

use App\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Produk tambahan kuota FUP (GB) dibeli dari Saldo. days = 0 → berlaku sampai akhir periode tagihan. */
class FupTopup extends Model
{
    protected $table = 'fup_topups';

    protected $fillable = ['name', 'description', 'package_id', 'gb', 'price', 'days', 'is_active', 'sort'];

    protected $casts = [
        'gb'        => 'decimal:2',
        'price'     => 'decimal:2',
        'days'      => 'integer',
        'is_active' => 'boolean',
        'sort'      => 'integer',
    ];

    public function package(): BelongsTo { return $this->belongsTo(Package::class); }

    public function scopeActive($query) { return $query->where('is_active', true); }
}
