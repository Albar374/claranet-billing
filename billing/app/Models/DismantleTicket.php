<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DismantleTicket extends Model
{
    protected $fillable = [
        'customer_dismantle_id', 'ticket_number', 'technician_id', 'technician_ids',
        'status', 'notes', 'equipment_list', 'completed_at',
        'pickup_at', 'pickup_action', 'pickup_notes',
        'action_resolution', 'action_resolved_by', 'action_resolved_at', 'action_resolution_notes',
    ];

    protected $casts = [
        'technician_ids'     => 'array',
        'equipment_list'     => 'array',
        'completed_at'       => 'datetime',
        'pickup_at'          => 'datetime',
        'action_resolved_at' => 'datetime',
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
        $prefix = 'DMT-' . date('Ymd') . '-';
        $last   = static::where('ticket_number', 'like', $prefix . '%')
                        ->orderByDesc('ticket_number')
                        ->value('ticket_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    public function dismantle()
    {
        return $this->belongsTo(CustomerDismantle::class, 'customer_dismantle_id');
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'action_resolved_by');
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
            'pending'        => 'Pending',
            'in_progress'    => 'Dalam Proses',
            'taking'         => 'Sedang Diambil',
            'pending_return' => 'Menunggu Serah Gudang',
            'done'           => 'Selesai',
            'cancelled'      => 'Dibatalkan',
            default          => $this->status,
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'pending'        => 'yellow',
            'in_progress'    => 'blue',
            'taking'         => 'indigo',
            'pending_return' => 'orange',
            'done'           => 'green',
            'cancelled'      => 'gray',
            default          => 'gray',
        };
    }

    public function isPendingAction(): bool
    {
        return $this->status === 'pending_return';
    }
}
