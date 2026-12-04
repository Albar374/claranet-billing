<?php

namespace App\Support\Features\Traffic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sampel trafik mentah per menit (bps dihitung dari selisih counter byte). */
class UplinkTrafficSample extends Model
{
    protected $connection = 'mysql';
    protected $table = 'uplink_traffic_samples';
    public $timestamps = false;

    protected $fillable = ['interface_id', 'sampled_at', 'rx_bps', 'tx_bps', 'rx_bytes_total', 'tx_bytes_total'];

    protected $casts = [
        'sampled_at'     => 'datetime',
        'rx_bps'         => 'integer',
        'tx_bps'         => 'integer',
        'rx_bytes_total' => 'integer',
        'tx_bytes_total' => 'integer',
    ];

    public function uplink(): BelongsTo { return $this->belongsTo(UplinkInterface::class, 'interface_id'); }
}
