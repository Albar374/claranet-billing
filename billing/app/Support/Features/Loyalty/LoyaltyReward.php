<?php

namespace App\Support\Features\Loyalty;

use App\Models\SpeedBoost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Katalog hadiah Poin Loyalitas. type: saldo | boost | invoice_discount. Lihat Loyalty. */
class LoyaltyReward extends Model
{
    public const TYPES = [
        'saldo'            => 'Saldo',
        'boost'            => 'Voucher Speed Boost',
        'invoice_discount' => 'Potongan Tagihan',
    ];

    protected $table = 'loyalty_rewards';

    protected $fillable = ['name', 'description', 'type', 'points', 'value', 'speed_boost_id', 'is_active', 'sort'];

    protected $casts = [
        'points'         => 'integer',
        'value'          => 'integer',
        'speed_boost_id' => 'integer',
        'is_active'      => 'boolean',
        'sort'           => 'integer',
    ];

    public function speedBoost(): BelongsTo
    {
        return $this->belongsTo(SpeedBoost::class, 'speed_boost_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }
}
