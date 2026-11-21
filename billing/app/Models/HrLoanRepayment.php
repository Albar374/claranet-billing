<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu cicilan kasbon: dipotong slip gaji (PAYROLL) atau pelunasan manual Finance (MANUAL). */
class HrLoanRepayment extends Model
{
    protected $fillable = [
        'loan_id', 'amount', 'paid_date', 'source', 'payslip_id', 'finance_transaction_id', 'notes', 'created_by',
    ];

    protected $casts = [
        'amount'    => 'float',
        'paid_date' => 'date',
    ];

    public const SOURCES = [
        'PAYROLL' => 'Potong gaji',
        'MANUAL'  => 'Pelunasan manual',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(HrLoan::class, 'loan_id');
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(HrPayslip::class, 'payslip_id');
    }

    public function financeTransaction(): BelongsTo
    {
        return $this->belongsTo(FinanceTransaction::class, 'finance_transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? (string) $this->source;
    }

    /** Label periode gaji asal potongan (PAYROLL), mis. "Desember 2026". */
    public function getPeriodLabelAttribute(): ?string
    {
        $period = $this->payslip?->period?->period;
        return $period ? HrPayrollPeriod::labelFor($period) : null;
    }
}
