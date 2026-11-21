<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrLeaveRequest extends Model
{
    protected $fillable = [
        'employee_id', 'leave_type', 'reason', 'date_start', 'date_end', 'total_days', 'request_hours',
        'request_amount', 'target_date', 'status', 'attachment_path', 'rejection_reason', 'notes',
        'reviewed_by', 'reviewed_at', 'requested_at',
    ];

    protected $casts = [
        'date_start'     => 'date',
        'date_end'       => 'date',
        'target_date'    => 'date',
        'total_days'     => 'integer',
        'request_hours'  => 'float',
        'request_amount' => 'float',
        'reviewed_at'    => 'datetime',
        'requested_at'   => 'datetime',
    ];

    public const TYPES = [
        'SAKIT'              => 'Sakit',
        'TAHUNAN'            => 'Cuti Tahunan',
        'DARURAT'            => 'Darurat',
        'REQUEST_OPS'        => 'Request Operasional',
        'REIMBURSE'          => 'Reimburse',
        'LEMBURAN_JAM'       => 'Lembur (Jam)',
        'TUKAR_LIBUR'        => 'Tukar Libur',
        'KEPERLUAN_KELUARGA' => 'Keperluan Keluarga',
        'LAINNYA'            => 'Lainnya',
    ];

    public const STATUSES = [
        'PENDING'  => 'Menunggu',
        'APPROVED' => 'Disetujui',
        'REJECTED' => 'Ditolak',
    ];

    public const STATUS_BADGE = [
        'PENDING'  => 'bg-amber-100 text-amber-700',
        'APPROVED' => 'bg-green-100 text-green-700',
        'REJECTED' => 'bg-red-100 text-red-700',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->leave_type] ?? $this->leave_type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }
}
