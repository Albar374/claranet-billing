<?php

namespace App\Support\Features\Collector;

use App\Models\Customer;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penugasan kolektor ke area (zone_id) atau pelanggan tertentu (customer_id). */
class CollectorAssignment extends Model
{
    protected $table = 'collector_assignments';

    protected $fillable = ['user_id', 'zone_id', 'customer_id', 'created_by'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
