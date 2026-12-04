<?php

namespace App\Support\Features\Traffic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rollup trafik per jam (avg/max/p95) — dihasilkan traffic:rollup. */
class UplinkTrafficHourly extends Model
{
    protected $connection = 'mysql';
    protected $table = 'uplink_traffic_hourly';
    public $timestamps = false;

    protected $fillable = [
        'interface_id', 'hour', 'avg_rx_bps', 'avg_tx_bps', 'max_rx_bps', 'max_tx_bps', 'p95_rx_bps', 'p95_tx_bps', 'samples',
    ];

    protected $casts = [
        'hour'       => 'datetime',
        'avg_rx_bps' => 'integer',
        'avg_tx_bps' => 'integer',
        'max_rx_bps' => 'integer',
        'max_tx_bps' => 'integer',
        'p95_rx_bps' => 'integer',
        'p95_tx_bps' => 'integer',
        'samples'    => 'integer',
    ];

    public function uplink(): BelongsTo { return $this->belongsTo(UplinkInterface::class, 'interface_id'); }
}
