<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** MODUL PERANGKAT IoT — pembacaan mentah (retensi iot_raw_days). Ditulis HANYA oleh Iot::ingest(). */
class IotReading extends Model
{
    protected $table = 'iot_readings';
    public $timestamps = false;

    protected $fillable = ['device_id', 'metric', 'value', 'recorded_at'];

    protected $casts = [
        'value'       => 'float',
        'recorded_at' => 'datetime',
    ];

    public function device(): BelongsTo { return $this->belongsTo(IotDevice::class, 'device_id'); }
}
