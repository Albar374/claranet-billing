<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** MODUL PERANGKAT IoT — timeline perangkat (online|offline|value|command|alert). */
class IotEvent extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['online' => 'Online', 'offline' => 'Offline', 'value' => 'Nilai', 'command' => 'Perintah', 'alert' => 'Peringatan'];

    protected $table = 'iot_events';

    protected $fillable = ['device_id', 'type', 'message', 'data', 'created_at'];

    protected $casts = [
        'data'       => 'array',
        'created_at' => 'datetime',
    ];

    public function device(): BelongsTo { return $this->belongsTo(IotDevice::class, 'device_id'); }
}
