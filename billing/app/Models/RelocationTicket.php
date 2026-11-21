<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RelocationTicket extends Model
{
    protected $fillable = [
        'customer_id', 'ticket_number', 'technician_id', 'technician_ids', 'created_by', 'status',
        'old_address', 'old_latitude', 'old_longitude',
        'new_address', 'new_latitude', 'new_longitude',
        'move_olt', 'new_olt_device_id', 'new_olt_port', 'new_olt_ont_id',
        'new_olt_sn', 'new_olt_type', 'new_olt_category', 'new_olt_config',
        'move_odp', 'new_odp_id',
        'move_zone', 'new_zone_id',
        'new_pppoe_username', 'new_pppoe_password', 'new_ip_address', 'new_pppoe_profile',
        'move_mikrotik', 'new_mikrotik_device_id', 'new_house_photo', 'field_photos',
        'notes', 'completed_at', 'olt_provisioned_at', 'mikrotik_provisioned_at',
    ];

    protected $casts = [
        'move_olt'               => 'boolean',
        'move_odp'               => 'boolean',
        'move_zone'              => 'boolean',
        'move_mikrotik'          => 'boolean',
        'technician_ids'         => 'array',
        'field_photos'           => 'array',
        'new_olt_config'         => 'array',
        'completed_at'           => 'datetime',
        'olt_provisioned_at'     => 'datetime',
        'mikrotik_provisioned_at'=> 'datetime',
        'old_latitude'           => 'float',
        'old_longitude'          => 'float',
        'new_latitude'           => 'float',
        'new_longitude'          => 'float',
    ];

    /** Notifikasi Grup (Telegram/WA): tiket baru & perubahan status — lihat App\Services\GroupNotifier. */
    protected static function booted(): void
    {
        static::created(function (self $m) {
            \App\Services\GroupNotifier::ticketCreated($m);
        });
        static::updated(function (self $m) {
            if ($m->wasChanged('status')) {
                \App\Services\GroupNotifier::ticketStatusChanged($m, $m->getOriginal('status'));
            }
        });
    }

    public static function generateNumber(): string
    {
        $prefix = 'RLK-' . date('Ymd') . '-';
        $last   = static::where('ticket_number', 'like', $prefix . '%')
                        ->orderByDesc('ticket_number')
                        ->value('ticket_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function newOltDevice(): BelongsTo
    {
        return $this->belongsTo(OltDevice::class, 'new_olt_device_id');
    }

    public function newOdp(): BelongsTo
    {
        return $this->belongsTo(Odp::class, 'new_odp_id');
    }

    public function newMikrotik(): BelongsTo
    {
        return $this->belongsTo(MikrotikDevice::class, 'new_mikrotik_device_id');
    }

    public function newZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'new_zone_id');
    }

    public function getNewHousePhotoUrlAttribute(): ?string
    {
        return $this->new_house_photo ? asset('storage/' . $this->new_house_photo) : null;
    }

    public function getFieldPhotosLabeledAttribute(): array
    {
        $photos = $this->field_photos ?? [];
        $labels = [
            'rumah'     => 'Rumah Baru',
            'modem'     => 'Modem',
            'odp'       => 'ODP',
            'fo_power'  => 'FO Power',
            'speedtest' => 'Speedtest',
        ];
        $result = [];
        foreach ($photos as $key => $path) {
            if ($path) {
                $result[$key] = ['label' => $labels[$key] ?? $key, 'url' => asset('storage/' . $path)];
            }
        }
        return $result;
    }

    public function getTechniciansListAttribute()
    {
        $ids = $this->technician_ids ?? [];
        if (empty($ids)) {
            return $this->technician ? collect([$this->technician]) : collect();
        }
        return User::whereIn('id', $ids)->get(['id', 'name']);
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'pending'     => 'Pending',
            'in_progress' => 'Dalam Proses',
            'done'        => 'Selesai',
            'cancelled'   => 'Dibatalkan',
            default       => $this->status,
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'pending'     => 'yellow',
            'in_progress' => 'blue',
            'done'        => 'green',
            'cancelled'   => 'gray',
            default       => 'gray',
        };
    }
}
