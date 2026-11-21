<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kupon / kode promo. Global (pin ke DB A), lihat migrasi 2026_11_20_220000. */
class PromoCoupon extends Model
{
    protected $connection = 'mysql';
    protected $table = 'promo_coupons';
    protected $fillable = [
        'code', 'name', 'description', 'type', 'value', 'max_discount', 'valid_from', 'valid_until',
        'quota_total', 'quota_per_customer', 'package_ids', 'new_customer_only', 'months',
        'is_active', 'used_count', 'created_by',
    ];
    protected $casts = [
        'value' => 'decimal:2', 'max_discount' => 'decimal:2',
        'valid_from' => 'date', 'valid_until' => 'date',
        'package_ids' => 'array', 'new_customer_only' => 'boolean', 'is_active' => 'boolean',
        'quota_total' => 'integer', 'quota_per_customer' => 'integer', 'months' => 'integer', 'used_count' => 'integer',
    ];

    public function redemptions() { return $this->hasMany(PromoRedemption::class, 'coupon_id'); }

    public function setCodeAttribute($v): void { $this->attributes['code'] = strtoupper(trim((string) $v)); }

    public function valueLabel(): string
    {
        if ($this->type === 'percent') {
            $l = rtrim(rtrim(number_format((float) $this->value, 2, ',', '.'), '0'), ',') . '%';
            if ($this->max_discount) $l .= ' (maks Rp ' . number_format((float) $this->max_discount, 0, ',', '.') . ')';
            return $l;
        }
        return 'Rp ' . number_format((float) $this->value, 0, ',', '.');
    }

    public function statusLabel(): string
    {
        if (!$this->is_active) return 'nonaktif';
        if ($this->valid_until && $this->valid_until->lt(today())) return 'kadaluarsa';
        if ($this->valid_from && $this->valid_from->gt(today())) return 'terjadwal';
        if ($this->quota_total !== null && $this->used_count >= $this->quota_total) return 'habis';
        return 'aktif';
    }
}
