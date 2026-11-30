<?php

namespace App\Support\Features\Poles;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembayaran sewa tiang satu periode (lihat migration 2026_12_01_150000). */
class PoleLeasePayment extends Model
{
    protected $table = 'pole_lease_payments';

    protected $fillable = [
        'lease_id', 'period_start', 'period_end', 'amount', 'paid_at', 'method', 'reference', 'proof_path',
        'finance_transaction_id', 'notes', 'created_by',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end'   => 'date',
        'paid_at'      => 'date',
        'amount'       => 'decimal:2',
    ];

    public function lease(): BelongsTo { return $this->belongsTo(PoleLease::class, 'lease_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function periodLabel(): string
    {
        return $this->period_start?->format('d/m/Y') . ' s/d ' . $this->period_end?->format('d/m/Y');
    }
}
