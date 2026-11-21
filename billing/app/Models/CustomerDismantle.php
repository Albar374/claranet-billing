<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerDismantle extends Model
{
    protected $fillable = [
        'customer_id', 'reason', 'total_arrears', 'equipment_status', 'notes',
        'requested_by', 'requested_at', 'approved_by', 'approved_at', 'taken_at',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'approved_at'  => 'datetime',
        'taken_at'     => 'datetime',
        'total_arrears' => 'decimal:2',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function tickets()
    {
        return $this->hasMany(DismantleTicket::class);
    }

    public function latestTicket()
    {
        return $this->hasOne(DismantleTicket::class)->latestOfMany();
    }

    public function getReasonLabelAttribute(): string
    {
        return match($this->reason) {
            'overdue'        => 'Jatuh Tempo',
            'permanently_off' => 'Off Permanen',
            default          => $this->reason,
        };
    }

    public function getEquipmentStatusLabelAttribute(): string
    {
        return match($this->equipment_status) {
            'not_taken'   => 'Belum Diambil',
            'in_progress' => 'Sedang Diproses',
            'taken'       => 'Sudah Diambil',
            default       => $this->equipment_status,
        };
    }

    public function getEquipmentStatusColorAttribute(): string
    {
        return match($this->equipment_status) {
            'not_taken'   => 'gray',
            'in_progress' => 'blue',
            'taken'       => 'green',
            default       => 'gray',
        };
    }
}
