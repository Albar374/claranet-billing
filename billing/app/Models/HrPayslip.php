<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Slip gaji satu karyawan untuk satu periode (status mengikuti periode). */
class HrPayslip extends Model
{
    protected $fillable = [
        'payroll_period_id', 'employee_id', 'slip_number', 'status', 'salary_type', 'base_salary',
        'scheduled_days', 'present_days', 'late_count', 'late_minutes', 'early_leave_count',
        'paid_leave_days', 'unpaid_leave_days', 'absent_days', 'overtime_hours',
        'earnings', 'deductions', 'adjustments', 'gross', 'total_deductions', 'net',
        'bank_name', 'bank_account_number', 'bank_account_holder', 'calculated_at', 'notes',
        // v2
        'employer_contributions', 'tax_details', 'tenure_months',
    ];

    protected $casts = [
        'base_salary'       => 'float',
        'scheduled_days'    => 'integer',
        'present_days'      => 'integer',
        'late_count'        => 'integer',
        'late_minutes'      => 'integer',
        'early_leave_count' => 'integer',
        'paid_leave_days'   => 'integer',
        'unpaid_leave_days' => 'integer',
        'absent_days'       => 'integer',
        'overtime_hours'    => 'float',
        'earnings'          => 'array',
        'deductions'        => 'array',
        'adjustments'       => 'array',
        'gross'             => 'float',
        'total_deductions'  => 'float',
        'net'               => 'float',
        'calculated_at'     => 'datetime',
        'employer_contributions' => 'array',
        'tax_details'            => 'array',
        'tenure_months'          => 'integer',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(HrPayrollPeriod::class, 'payroll_period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    /** Komisi yang diklaim slip ini. */
    public function commissions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(HrCommission::class, 'payslip_id');
    }

    /** Σ iuran/biaya perusahaan (BPJS perusahaan + PPh ditanggung) — informasi, tidak mengurangi net. */
    public function getEmployerTotalAttribute(): float
    {
        return (float) array_sum(array_map(fn ($i) => (float) ($i['amount'] ?? 0), $this->employer_contributions ?? []));
    }

    public function getStatusLabelAttribute(): string
    {
        return HrPayrollPeriod::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return HrPayrollPeriod::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }
}
