<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * MODUL PERANGKAT IoT — perangkat (relay/plug/power meter/sensor/UPS). Tabel per perusahaan.
 * capabilities = list metric key (+ 'switch' bila bisa dikendalikan); boleh juga berisi pengaturan driver
 * berbentuk key => nilai (mis. 'energy_divisor' => 1000) — gunakan capabilityList() untuk daftar metric.
 * last_values = metric => nilai terakhir. hook_token = token webhook (POST /api/iot/hook/{token}).
 * Status online/last_seen_at/last_values HANYA ditulis lewat Iot::ingest().
 */
class IotDevice extends Model
{
    public const TYPES = [
        'relay'        => 'Relay / Saklar',
        'plug'         => 'Smart Plug',
        'power_meter'  => 'Power Meter (kWh)',
        'sensor_th'    => 'Sensor Suhu & Kelembapan',
        'sensor_door'  => 'Sensor Pintu',
        'sensor_smoke' => 'Sensor Asap',
        'sensor_water' => 'Sensor Kebocoran Air',
        'ups'          => 'UPS',
        'generic'      => 'Lainnya',
    ];

    public const LOCATION_TYPES = [
        'pop'      => 'POP',
        'odc'      => 'ODC',
        'odp'      => 'ODP',
        'office'   => 'Kantor',
        'customer' => 'Pelanggan',
        'other'    => 'Lainnya',
    ];

    protected $table = 'iot_devices';

    protected $fillable = [
        'account_id', 'external_id', 'name', 'type', 'capabilities', 'location_type', 'location_id', 'branch_id',
        'notes', 'is_active', 'online', 'last_seen_at', 'last_values', 'hook_token',
    ];

    protected $casts = [
        'capabilities' => 'array',
        'last_values'  => 'array',
        'is_active'    => 'boolean',
        'online'       => 'boolean',
        'last_seen_at' => 'datetime',
        'location_id'  => 'integer',
        'branch_id'    => 'integer',
    ];

    public function account(): BelongsTo { return $this->belongsTo(IotAccount::class, 'account_id'); }
    public function readings(): HasMany  { return $this->hasMany(IotReading::class, 'device_id'); }
    public function events(): HasMany    { return $this->hasMany(IotEvent::class, 'device_id'); }
    public function commands(): HasMany  { return $this->hasMany(IotCommand::class, 'device_id'); }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /** Daftar string di capabilities (metric key + 'switch'). */
    public function capabilityList(): array
    {
        $c = is_array($this->capabilities) ? $this->capabilities : [];
        return array_values(array_filter($c, fn ($v, $k) => is_int($k) && is_string($v), ARRAY_FILTER_USE_BOTH));
    }

    /** Pengaturan berbentuk key => nilai di capabilities (mis. pembagi energi). */
    public function capabilitySetting(string $key, $default = null)
    {
        $c = is_array($this->capabilities) ? $this->capabilities : [];
        return array_key_exists($key, $c) ? $c[$key] : $default;
    }

    public function controllable(): bool
    {
        return in_array('switch', $this->capabilityList(), true);
    }

    public function value(string $metric): ?float
    {
        $v = (is_array($this->last_values) ? $this->last_values : [])[$metric] ?? null;
        return is_numeric($v) ? (float) $v : null;
    }

    public function typeLabel(): string { return self::TYPES[$this->type] ?? ucfirst((string) $this->type); }

    public function locationTypeLabel(): ?string
    {
        return $this->location_type ? (self::LOCATION_TYPES[$this->location_type] ?? $this->location_type) : null;
    }

    /** Buat token webhook acak baru (belum disimpan). */
    public static function newHookToken(): string
    {
        return Str::random(40);
    }
}
