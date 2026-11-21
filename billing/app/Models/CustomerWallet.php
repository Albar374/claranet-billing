<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerWallet extends Model
{
    protected $fillable = ['customer_id', 'balance', 'auto_pay'];
    protected $casts    = ['balance' => 'decimal:2', 'auto_pay' => 'boolean'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
