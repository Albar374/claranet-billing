<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengajuan koreksi jam masuk/pulang untuk satu tanggal (disetujui HR). */
class HrAttendanceCorrection extends Model
{
    protected $fillable = [
        'request_number', 'employee_id', 'date', 'check_in_time', 'check_out_time', 'reason',
        'attachment_path', 'status', 'reviewer_id', 'reviewer_name', 'review_note', 'reviewed_at', 'direct',
    ];

    protected $casts = [
        'date'        => 'date',
        'reviewed_at' => 'datetime',
        'direct'      => 'boolean',
    ];

    public const STATUSES = [
        'PENDING'  => 'Menunggu',
        'APPROVED' => 'Disetujui',
        'REJECTED' => 'Ditolak',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
