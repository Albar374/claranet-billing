<?php

namespace App\Support\Features\Fup\Models;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Status jaringan FUP per pelanggan. applied: null (kecepatan paket) | throttle | night.
 * network_mode/network_target = apa yang dipasang FUP (dipakai revert compare-and-swap).
 * cursor = JSON {radacctid: total bytes terakhir} untuk menghitung delta pemakaian.
 */
class CustomerFupState extends Model
{
    protected $table = 'customer_fup_states';

    protected $fillable = [
        'customer_id', 'applied', 'network_mode', 'network_target', 'applied_rate', 'applied_package_id',
        'applied_at', 'cursor', 'sampled_at', 'error',
    ];

    protected $casts = [
        'applied_at' => 'datetime',
        'sampled_at' => 'datetime',
        'cursor'     => 'array',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
