<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** MODUL PERANGKAT IoT — log perintah ke perangkat (on|off|toggle|reboot|custom → ok|failed). */
class IotCommand extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['on' => 'Nyalakan', 'off' => 'Matikan', 'toggle' => 'Toggle', 'reboot' => 'Reboot', 'custom' => 'Kustom'];

    protected $table = 'iot_commands';

    protected $fillable = ['device_id', 'user_id', 'action', 'payload', 'status', 'response'];

    protected $casts = [
        'payload'    => 'array',
        'created_at' => 'datetime',
    ];

    public function device(): BelongsTo { return $this->belongsTo(IotDevice::class, 'device_id'); }

    /** User di-pin ke koneksi mysql (model User). */
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
