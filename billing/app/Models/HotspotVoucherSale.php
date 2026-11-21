<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penjualan voucher hotspot (admin/kasir atau mitra) — Fitur Voucher. */
class HotspotVoucherSale extends Model
{
    protected $table = 'hotspot_voucher_sales';

    protected $fillable = [
        'sale_number', 'channel', 'profile_id', 'reseller_id', 'buyer_name', 'buyer_phone', 'qty', 'unit_price',
        'total', 'payment_status', 'payment_method', 'paid_at', 'finance_transaction_id', 'sold_by', 'notes',
    ];

    protected $casts = [
        'qty'        => 'integer',
        'unit_price' => 'decimal:2',
        'total'      => 'decimal:2',
        'paid_at'    => 'datetime',
    ];

    public const CHANNELS = ['admin' => 'Kasir / Admin', 'mitra' => 'Mitra'];

    public function profile(): BelongsTo  { return $this->belongsTo(HotspotVoucherProfile::class, 'profile_id'); }
    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function seller(): BelongsTo   { return $this->belongsTo(User::class, 'sold_by'); }
    public function vouchers(): HasMany   { return $this->hasMany(HotspotVoucher::class, 'sale_id'); }

    public function isPaid(): bool { return $this->payment_status === 'paid'; }
}
