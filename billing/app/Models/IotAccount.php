<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * MODUL PERANGKAT IoT — akun/koneksi ekosistem (Tuya, eWeLink, Shelly, MQTT, SNMP, webhook).
 * Tabel per perusahaan (koneksi aktif). config = field non-rahasia (json); secret = json field rahasia
 * terenkripsi (Crypt::encryptString) — baca/tulis HANYA via Iot::secret() / Iot::setSecrets(), jangan tampilkan.
 * fail_count / next_poll_at = backoff iot:poll untuk akun yang sedang error.
 */
class IotAccount extends Model
{
    protected $table = 'iot_accounts';

    protected $fillable = [
        'driver', 'name', 'config', 'secret', 'is_active', 'last_sync_at', 'last_error', 'fail_count', 'next_poll_at',
    ];

    protected $hidden = ['secret'];

    protected $casts = [
        'config'       => 'array',
        'is_active'    => 'boolean',
        'last_sync_at' => 'datetime',
        'next_poll_at' => 'datetime',
        'fail_count'   => 'integer',
    ];

    public function devices(): HasMany
    {
        return $this->hasMany(IotDevice::class, 'account_id');
    }

    /** Nilai config non-rahasia. */
    public function cfg(string $key, $default = null)
    {
        $c = is_array($this->config) ? $this->config : [];
        return array_key_exists($key, $c) && $c[$key] !== '' && $c[$key] !== null ? $c[$key] : $default;
    }

    public function driverLabel(): string
    {
        return \App\Support\Features\Iot\IotDriverRegistry::labels()[$this->driver] ?? (string) $this->driver;
    }
}
