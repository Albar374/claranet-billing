<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** MODUL PERANGKAT IoT — rollup per jam (avg/min/max/last/samples), dihasilkan iot:rollup, retensi 400 hari. */
class IotReadingHourly extends Model
{
    protected $table = 'iot_readings_hourly';
    public $timestamps = false;

    protected $fillable = ['device_id', 'metric', 'hour', 'avg', 'min', 'max', 'last', 'samples'];

    protected $casts = [
        'hour'    => 'datetime',
        'avg'     => 'float',
        'min'     => 'float',
        'max'     => 'float',
        'last'    => 'float',
        'samples' => 'integer',
    ];

    public function device(): BelongsTo { return $this->belongsTo(IotDevice::class, 'device_id'); }
}
