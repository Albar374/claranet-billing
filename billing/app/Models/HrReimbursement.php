<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Klaim penggantian uang karyawan. Alur: koordinator kelompok → finance ACC →
 * finance transfer (nominal final + bukti) yang dicatat sebagai pengeluaran di Keuangan.
 */
class HrReimbursement extends Model
{
    protected $fillable = [
        'request_number', 'employee_id', 'category', 'transaction_date', 'amount', 'approved_amount',
        'description', 'attachment_path', 'bank_name', 'account_number', 'account_holder', 'status',
        'coordinator_id', 'coordinator_at', 'finance_id', 'finance_at', 'decision_note',
        'transfer_proof_path', 'transferred_at', 'finance_account_id', 'finance_transaction_id',
        'payout_method', 'payslip_id',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount'           => 'decimal:2',
        'approved_amount'  => 'decimal:2',
        'coordinator_at'   => 'datetime',
        'finance_at'       => 'datetime',
        'transferred_at'   => 'datetime',
    ];

    public const STATUSES = [
        'PENDING_COORDINATOR' => 'Menunggu Koordinator',
        'PENDING_FINANCE'     => 'Menunggu Finance',
        'APPROVED_FINANCE'    => 'Disetujui Finance',
        'TRANSFERRED'         => 'Sudah Ditransfer',
        'REJECTED'            => 'Ditolak',
    ];

    /** Status yang masih bisa diproses (disetujui / ditolak). */
    public const OPEN = ['PENDING_COORDINATOR', 'PENDING_FINANCE', 'APPROVED_FINANCE'];

    /** Cara pembayaran setelah disetujui Finance. */
    public const PAYOUT_METHODS = [
        'TRANSFER' => 'Transfer langsung',
        'PAYROLL'  => 'Dibayar bersama gaji',
    ];

    public const CATEGORIES = ['Transportasi', 'BBM', 'Makan', 'Parkir & Tol', 'Material', 'Peralatan', 'Pulsa & Internet', 'Akomodasi', 'Lainnya'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function finance(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finance_id');
    }

    public function financeAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id');
    }

    public function financeTransaction(): BelongsTo
    {
        return $this->belongsTo(FinanceTransaction::class, 'finance_transaction_id');
    }

    /** Slip gaji yang memuat reimburse ini (payout_method PAYROLL). */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(HrPayslip::class, 'payslip_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Nominal yang dibayar: final dari finance bila ada, kalau belum = nominal diajukan. */
    public function getPayableAmountAttribute(): float
    {
        return (float) ($this->approved_amount ?? $this->amount);
    }
}
