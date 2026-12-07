<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MODUL PERANGKAT IoT — peringatan aturan × perangkat (tabel iot_alerts, per perusahaan / koneksi aktif).
 * Status: open | acknowledged | resolved. Lihat App\Support\Features\Iot\Rules\IotRules.
 */
class IotAlert extends Model
{
    protected $table = 'iot_alerts';

    protected $fillable = [
        'rule_id', 'device_id', 'status', 'severity', 'message', 'started_at', 'resolved_at', 'last_value',
        'acknowledged_by', 'acknowledged_at', 'ticket_id', 'incident_id', 'notified_at',
    ];

    protected $casts = [
        'started_at'      => 'datetime',
        'resolved_at'     => 'datetime',
        'acknowledged_at' => 'datetime',
        'notified_at'     => 'datetime',
        'last_value'      => 'float',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(IotRule::class, 'rule_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(IotDevice::class, 'device_id');
    }
}
