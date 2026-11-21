<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Snapshot redaman ONU pelanggan (lihat command customers:record-rx-history). */
class CustomerRxHistory extends Model
{
    protected $fillable = ['customer_id', 'recorded_on', 'rx_power', 'tx_power', 'onu_status', 'synced_at'];

    protected $casts = [
        'recorded_on' => 'date',
        'rx_power'    => 'float',
        'tx_power'    => 'float',
        'synced_at'   => 'datetime',
    ];

    /** Tanggal perekaman dalam sebulan. */
    public const RECORD_DAYS = [1, 5, 10, 15, 20, 25];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
