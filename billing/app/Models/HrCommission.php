<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu item komisi karyawan (dibuat CommissionService::sync). PENDING → diklaim slip REGULAR
 * (payslip_id) → PAID saat periode dibayar; CANCELLED = dibatalkan manual HR.
 */
class HrCommission extends Model
{
    protected $fillable = [
        'employee_id', 'rule_id', 'source_type', 'source_id', 'description',
        'amount', 'earned_date', 'payslip_id', 'status',
    ];

    protected $casts = [
        'amount'      => 'float',
        'earned_date' => 'date',
        'source_id'   => 'integer',
    ];

    public const STATUSES = [
        'PENDING'   => 'Belum dibayar',
        'PAID'      => 'Dibayar',
        'CANCELLED' => 'Dibatalkan',
    ];

    public const SOURCE_TYPES = [
        'customer' => 'Pelanggan',
        'ticket'   => 'Tiket',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(HrCommissionRule::class, 'rule_id');
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(HrPayslip::class, 'payslip_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }
}
