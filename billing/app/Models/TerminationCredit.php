<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kredit sisa masa aktif saat pelanggan berhenti di tengah periode (lihat App\Support\Features\Churn\TerminationCredit). */
class TerminationCredit extends Model
{
    public const STATUS_LABELS = [
        'pending'       => 'Menunggu',
        'credited'      => 'Masuk saldo',
        'refunded_cash' => 'Dikembalikan tunai',
        'rejected'      => 'Ditolak',
    ];

    public const STATUS_BADGES = [
        'pending'       => 'bg-amber-100 text-amber-700',
        'credited'      => 'bg-emerald-100 text-emerald-700',
        'refunded_cash' => 'bg-blue-100 text-blue-700',
        'rejected'      => 'bg-gray-100 text-gray-600',
    ];

    protected $fillable = [
        'customer_id', 'invoice_id', 'stop_date', 'period_start', 'period_end', 'total_days', 'days_unused',
        'base_amount', 'amount', 'status', 'wallet_transaction_id', 'decided_by', 'decided_at', 'note',
    ];

    protected $casts = [
        'stop_date' => 'date', 'period_start' => 'date', 'period_end' => 'date', 'decided_at' => 'datetime',
        'base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'total_days' => 'integer', 'days_unused' => 'integer',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }

    public function statusLabel(): string { return self::STATUS_LABELS[$this->status] ?? $this->status; }
    public function statusBadge(): string { return self::STATUS_BADGES[$this->status] ?? 'bg-gray-100 text-gray-600'; }
}
