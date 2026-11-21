<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kasbon / pinjaman karyawan. Alur: karyawan ajukan → HR setujui (nominal, cicilan, periode mulai)
 * → Finance cairkan (transaksi kas "Kasbon Karyawan") → dipotong otomatis di slip gaji REGULAR
 * per bulan (atau dilunasi manual di Finance) → Lunas.
 */
class HrLoan extends Model
{
    protected $fillable = [
        'loan_number', 'employee_id', 'amount', 'approved_amount', 'installments', 'installment_amount',
        'paid_amount', 'remaining', 'purpose', 'status', 'start_period',
        'approved_by', 'approved_at', 'rejected_reason',
        'disbursed_by', 'disbursed_at', 'finance_account_id', 'finance_transaction_id', 'notes',
    ];

    protected $casts = [
        'amount'             => 'float',
        'approved_amount'    => 'float',
        'installments'       => 'integer',
        'installment_amount' => 'float',
        'paid_amount'        => 'float',
        'remaining'          => 'float',
        'approved_at'        => 'datetime',
        'disbursed_at'       => 'datetime',
    ];

    public const STATUSES = [
        'PENDING'   => 'Menunggu Persetujuan',
        'APPROVED'  => 'Disetujui (belum cair)',
        'ACTIVE'    => 'Berjalan',
        'PAID_OFF'  => 'Lunas',
        'REJECTED'  => 'Ditolak',
        'CANCELLED' => 'Dibatalkan',
    ];

    public const STATUS_BADGE = [
        'PENDING'   => 'bg-amber-100 text-amber-700',
        'APPROVED'  => 'bg-blue-100 text-blue-700',
        'ACTIVE'    => 'bg-indigo-100 text-indigo-700',
        'PAID_OFF'  => 'bg-green-100 text-green-700',
        'REJECTED'  => 'bg-red-100 text-red-700',
        'CANCELLED' => 'bg-gray-100 text-gray-600',
    ];

    /** Status yang dihitung "masih berjalan / menunggu" (batas loan_max_active). */
    public const OPEN = ['PENDING', 'APPROVED', 'ACTIVE'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(HrLoanRepayment::class, 'loan_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function disburser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    public function financeAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id');
    }

    public function financeTransaction(): BelongsTo
    {
        return $this->belongsTo(FinanceTransaction::class, 'finance_transaction_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }

    /** Pokok yang berlaku: disetujui HR bila ada, kalau belum = diajukan. */
    public function getPrincipalAttribute(): float
    {
        return (float) ($this->approved_amount ?? $this->amount);
    }

    /** "2026-12" → "Desember 2026". */
    public function getStartPeriodLabelAttribute(): ?string
    {
        return $this->start_period ? HrPayrollPeriod::labelFor($this->start_period) : null;
    }
}
