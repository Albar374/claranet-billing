<?php

namespace App\Support\Features\Fup\Models;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Meteran pemakaian FUP satu pelanggan untuk satu periode tagihan [period_start, period_end). */
class FupUsage extends Model
{
    protected $table = 'fup_usages';

    protected $fillable = ['customer_id', 'period_start', 'period_end', 'counted_bytes', 'night_bytes', 'warned_at', 'throttled_at'];

    protected $casts = [
        'period_start'  => 'date',
        'period_end'    => 'date',
        'counted_bytes' => 'integer',
        'night_bytes'   => 'integer',
        'warned_at'     => 'datetime',
        'throttled_at'  => 'datetime',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
