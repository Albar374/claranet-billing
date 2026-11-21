<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Aturan komisi: pelanggan baru (sales — customers.sales_id) atau tiket selesai (teknisi — tickets.resolved_by).
 * Nominal FIXED per item atau PERCENT_PACKAGE = amount% × harga paket pelanggan.
 */
class HrCommissionRule extends Model
{
    protected $fillable = ['name', 'source', 'ticket_type', 'amount_type', 'amount', 'is_active'];

    protected $casts = [
        'amount'    => 'float',
        'is_active' => 'boolean',
    ];

    public const SOURCES = [
        'NEW_CUSTOMER'    => 'Pelanggan baru (sales)',
        'TICKET_RESOLVED' => 'Tiket selesai (teknisi)',
    ];

    public const AMOUNT_TYPES = [
        'FIXED'           => 'Nominal tetap per item',
        'PERCENT_PACKAGE' => 'Persen harga paket',
    ];

    public function commissions(): HasMany
    {
        return $this->hasMany(HrCommission::class, 'rule_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? (string) $this->source;
    }

    public function getAmountTypeLabelAttribute(): string
    {
        return self::AMOUNT_TYPES[$this->amount_type] ?? (string) $this->amount_type;
    }
}
