<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ProspectCustomer extends Model
{
    protected $fillable = [
        'reseller_id',
        'name', 'email', 'whatsapp', 'id_card', 'id_card_photo', 'house_photo', 'htp_photo',
        'address', 'zone_id', 'regional_id', 'package_id', 'connection_type', 'installation_address',
        'latitude', 'longitude', 'maps_url', 'notes',
        'status', 'suggested_customer_id', 'approved_by', 'approved_at', 'created_by', 'sales_id', 'sales_name', 'technician_id',
        'pppoe_username', 'pppoe_password', 'ip_address', 'netmask', 'gateway', 'dns',
        'mikrotik_device_id', 'use_radius', 'olt_device_id', 'olt_type', 'olt_port', 'olt_ont_id',
        'vlan', 'user_vlan',
        'modem_sn', 'odp_id', 'billing_date', 'join_date', 'addon_ids',
        'tax_enabled', 'invoice_due_days', 'branch_id',
    ];

    protected $casts = [
        'approved_at'      => 'datetime',
        'latitude'         => 'float',
        'longitude'        => 'float',
        'join_date'        => 'date',
        'addon_ids'        => 'array',
        'tax_enabled'      => 'boolean',
        'invoice_due_days' => 'integer',
    ];

    protected $appends = ['id_card_photo_url', 'house_photo_url', 'htp_photo_url'];

    /** Notifikasi Grup: calon pelanggan baru (admin / untuk mitra / portal mitra). */
    protected static function booted(): void
    {
        static::created(function (self $p) {
            try {
                \Illuminate\Support\Facades\DB::connection($p->getConnectionName())
                    ->afterCommit(fn () => \App\Support\GroupNotifyEvents::prospect($p));
            } catch (\Throwable) {
            }
        });
    }

    /**
     * Link Google Maps untuk dibagikan: utamakan link asli yang di-paste
     * (maps_url); fallback ke link dari koordinat hasil ekstraksi.
     */
    public function getMapsShareUrlAttribute(): ?string
    {
        if (!empty($this->maps_url)) return $this->maps_url;
        if ($this->latitude && $this->longitude) {
            return 'https://maps.google.com/?q=' . $this->latitude . ',' . $this->longitude;
        }
        return null;
    }

    public function getIdCardPhotoUrlAttribute(): ?string
    {
        // KTP = data sensitif → akses lewat SecureFileController (auth required)
        return $this->id_card_photo ? url('secure-file/' . $this->id_card_photo) : null;
    }

    public function getHousePhotoUrlAttribute(): ?string
    {
        return $this->house_photo ? url('secure-file/' . $this->house_photo) : null;
    }

    public function getHtpPhotoUrlAttribute(): ?string
    {
        return $this->htp_photo ? url('secure-file/' . $this->htp_photo) : null;
    }

    public function reseller()
    {
        return $this->belongsTo(\App\Models\Reseller::class);
    }

    public function tickets()
    {
        return $this->hasMany(\App\Models\Ticket::class, 'prospect_id');
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sales()
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    /** Nama sales yang ditampilkan: prefer user relation, fallback ke teks manual (sales_name). */
    public function getSalesDisplayAttribute(): ?string
    {
        return $this->sales?->name ?? ($this->sales_name ?: null);
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function mikrotikDevice()
    {
        return $this->belongsTo(\App\Models\MikrotikDevice::class, 'mikrotik_device_id');
    }

    public function oltDevice()
    {
        return $this->belongsTo(\App\Models\OltDevice::class, 'olt_device_id');
    }

    public function odp()
    {
        return $this->belongsTo(\App\Models\Odp::class, 'odp_id');
    }
}
