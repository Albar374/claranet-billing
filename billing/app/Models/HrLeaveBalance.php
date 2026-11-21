<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Saldo cuti tahunan per karyawan per tahun (jatah + sisa tahun lalu + penyesuaian HR). */
class HrLeaveBalance extends Model
{
    protected $fillable = [
        'employee_id', 'year', 'quota', 'carried_over', 'adjustment', 'notes', 'updated_by',
    ];

    protected $casts = [
        'year'         => 'integer',
        'quota'        => 'integer',
        'carried_over' => 'integer',
        'adjustment'   => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Total hak cuti tahun ini. */
    public function getEntitlementAttribute(): int
    {
        return (int) $this->quota + (int) $this->carried_over + (int) $this->adjustment;
    }
}
