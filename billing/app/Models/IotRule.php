<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * MODUL PERANGKAT IoT — aturan peringatan (tabel iot_rules, per perusahaan / koneksi aktif).
 * Lihat App\Support\Features\Iot\Rules\IotRules.
 */
class IotRule extends Model
{
    protected $table = 'iot_rules';

    protected $fillable = [
        'name', 'template_key', 'device_id', 'device_type', 'location_type', 'location_id', 'metric', 'operator',
        'threshold', 'duration_minutes', 'schedule', 'severity', 'actions', 'cooldown_minutes', 'auto_resolve', 'is_active',
    ];

    protected $casts = [
        'schedule'         => 'array',
        'actions'          => 'array',
        'threshold'        => 'float',
        'duration_minutes' => 'integer',
        'cooldown_minutes' => 'integer',
        'auto_resolve'     => 'boolean',
        'is_active'        => 'boolean',
    ];

    public function action(string $key, mixed $default = null): mixed
    {
        return ($this->actions ?? [])[$key] ?? $default;
    }
}
