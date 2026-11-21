<?php

namespace App\AppModules\Operasional\Hr;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** hr_loans (baca-saja, modul native). */
class Loan extends HrTable
{
    protected $table = 'hr_loans';

    public const STATUSES = [
        'PENDING'   => 'Menunggu Persetujuan',
        'APPROVED'  => 'Disetujui (belum cair)',
        'ACTIVE'    => 'Berjalan',
        'PAID_OFF'  => 'Lunas',
        'REJECTED'  => 'Ditolak',
        'CANCELLED' => 'Dibatalkan',
    ];

    public const TONES = ['PENDING' => 'warning', 'APPROVED' => 'info', 'ACTIVE' => 'info', 'PAID_OFF' => 'success', 'REJECTED' => 'danger', 'CANCELLED' => 'neutral'];

    protected $casts = [
        'amount' => 'float', 'approved_amount' => 'float', 'installment_amount' => 'float',
        'paid_amount' => 'float', 'remaining' => 'float', 'installments' => 'integer',
        'approved_at' => 'datetime', 'disbursed_at' => 'datetime',
    ];

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class, 'loan_id')->orderBy('paid_date')->orderBy('id');
    }

    /** Pokok yang berlaku (disetujui, atau diajukan bila belum disetujui). */
    public function principal(): float
    {
        return (float) ($this->approved_amount ?? $this->amount);
    }
}
