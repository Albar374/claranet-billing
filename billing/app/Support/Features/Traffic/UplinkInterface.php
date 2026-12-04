<?php

namespace App\Support\Features\Traffic;

use App\Models\MikrotikDevice;
use App\Models\NetworkRouter;
use App\Models\Pop;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Interface uplink (WAN) yang dipantau trafiknya (CONTRACT T).
 * Infrastruktur dipakai bersama A & B → dipin ke mysql (sama dengan NetworkRouter/Pop).
 *
 * router_id          → network_routers.id (router peta jaringan; POP default diambil dari sini)
 * mikrotik_device_id → mikrotik_devices.id di koneksi device_connection (kredensial API RouterOS)
 */
class UplinkInterface extends Model
{
    protected $connection = 'mysql';
    protected $table = 'uplink_interfaces';

    protected $fillable = [
        'router_id', 'mikrotik_device_id', 'device_connection', 'interface_name', 'label', 'pop_id',
        'capacity_mbps', 'direction_hint', 'is_active', 'warn_percent',
        'last_rx_bytes', 'last_tx_bytes', 'last_counter_at', 'last_polled_at', 'last_error',
        'last_alert_level', 'last_alert_date',
    ];

    protected $casts = [
        'is_active'        => 'boolean',
        'router_id'        => 'integer',
        'mikrotik_device_id' => 'integer',
        'pop_id'           => 'integer',
        'capacity_mbps'    => 'integer',
        'warn_percent'     => 'integer',
        'last_rx_bytes'    => 'integer',
        'last_tx_bytes'    => 'integer',
        'last_counter_at'  => 'datetime',
        'last_polled_at'   => 'datetime',
        'last_alert_date'  => 'date',
    ];

    public function router(): BelongsTo { return $this->belongsTo(NetworkRouter::class, 'router_id'); }
    public function pop(): BelongsTo    { return $this->belongsTo(Pop::class, 'pop_id'); }
    public function samples(): HasMany  { return $this->hasMany(UplinkTrafficSample::class, 'interface_id'); }
    public function hourly(): HasMany   { return $this->hasMany(UplinkTrafficHourly::class, 'interface_id'); }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /** Nama tampilan: label, atau "router · interface". */
    public function getDisplayNameAttribute(): string
    {
        $label = trim((string) $this->label);
        if ($label !== '') return $label;
        $router = $this->relationLoaded('router') ? $this->router?->name : null;
        return trim(($router ? $router . ' · ' : '') . $this->interface_name);
    }

    /** Ambang peringatan efektif (%) — per interface atau setting global. */
    public function effectiveWarnPercent(): int
    {
        return $this->warn_percent ? max(1, min(100, (int) $this->warn_percent)) : UplinkTraffic::warnPercent();
    }

    /** Koneksi DB perangkat MikroTik (hanya koneksi yang terkonfigurasi yang diterima). */
    public function deviceConnection(): string
    {
        $c = (string) ($this->device_connection ?: CompanyContext::CONNECTION_A);
        return in_array($c, [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B], true) ? $c : CompanyContext::CONNECTION_A;
    }

    /** Perangkat MikroTik (kredensial API) — null bila tidak ada / koneksi tak tersedia. */
    public function mikrotikDevice(): ?MikrotikDevice
    {
        if (!$this->mikrotik_device_id) return null;
        try {
            return MikrotikDevice::on($this->deviceConnection())->find($this->mikrotik_device_id);
        } catch (\Throwable) {
            return null;
        }
    }
}
