<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTopup extends Model
{
    protected $fillable = ['customer_id', 'order_id', 'amount', 'gateway', 'status', 'payment_url', 'gateway_transaction_id', 'channel', 'expires_at', 'paid_at', 'wallet_transaction_id'];
    protected $casts    = ['amount' => 'decimal:2', 'expires_at' => 'datetime', 'paid_at' => 'datetime'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
