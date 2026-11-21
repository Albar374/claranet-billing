<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrAttendanceRecord extends Model
{
    protected $fillable = [
        'employee_id', 'office_location_id', 'shift_id', 'attendance_type', 'status', 'note',
        'latitude', 'longitude', 'accuracy', 'distance_meters', 'face_confidence', 'liveness_score',
        'fake_gps_detected', 'branch_code', 'user_agent', 'ip_address', 'captured_at',
    ];

    protected $casts = [
        'latitude'          => 'float',
        'longitude'         => 'float',
        'accuracy'          => 'float',
        'distance_meters'   => 'float',
        'face_confidence'   => 'float',
        'liveness_score'    => 'float',
        'fake_gps_detected' => 'boolean',
        'captured_at'       => 'datetime',
    ];

    public const TYPES = [
        'CHECK_IN'  => 'Check-in',
        'CHECK_OUT' => 'Check-out',
    ];

    public const STATUSES = [
        'PRESENT'     => 'Hadir',
        'LATE'        => 'Terlambat',
        'EARLY_LEAVE' => 'Pulang Cepat',
        'ABSENT'      => 'Tidak Hadir',
        'PENDING'     => 'Menunggu',
        'REJECTED'    => 'Ditolak',
    ];

    /** Kelas badge Tailwind per status. */
    public const STATUS_BADGE = [
        'PRESENT'     => 'bg-green-100 text-green-700',
        'LATE'        => 'bg-amber-100 text-amber-700',
        'EARLY_LEAVE' => 'bg-orange-100 text-orange-700',
        'ABSENT'      => 'bg-red-100 text-red-700',
        'PENDING'     => 'bg-gray-100 text-gray-600',
        'REJECTED'    => 'bg-red-100 text-red-700',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(HrOfficeLocation::class, 'office_location_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(HrShift::class, 'shift_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->attendance_type] ?? $this->attendance_type;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }
}
