<?php

namespace App\Support\Features\Investor;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Laporan bagi hasil bulanan per kontrak. status: draft → approved → paid. */
class InvestorStatement extends Model
{
    public const STATUSES = [
        'draft'    => 'Draft',
        'approved' => 'Disetujui',
        'paid'     => 'Dibayar',
    ];

    public const STATUS_TONE = [
        'draft'    => 'neutral',
        'approved' => 'warning',
        'paid'     => 'success',
    ];

    public const PAYOUT_METHODS = [
        'transfer' => 'Transfer Bank',
        'cash'     => 'Tunai',
        'ewallet'  => 'E-Wallet',
        'other'    => 'Lainnya',
    ];

    protected $table = 'investor_statements';

    protected $fillable = [
        'number', 'investor_id', 'contract_id', 'period', 'period_start', 'period_end', 'basis', 'share_percent',
        'customers_count', 'items_count', 'gross_amount', 'tax_amount', 'base_amount', 'share_amount', 'cost_amount',
        'net_amount', 'capped', 'status', 'generated_at', 'generated_by', 'approved_at', 'approved_by', 'paid_at',
        'paid_by', 'payout_method', 'payout_reference', 'proof_path', 'finance_transaction_id', 'wa_sent_at', 'notes',
    ];

    protected $casts = [
        'period_start'    => 'date',
        'period_end'      => 'date',
        'share_percent'   => 'decimal:2',
        'customers_count' => 'integer',
        'items_count'     => 'integer',
        'gross_amount'    => 'decimal:2',
        'tax_amount'      => 'decimal:2',
        'base_amount'     => 'decimal:2',
        'share_amount'    => 'decimal:2',
        'cost_amount'     => 'decimal:2',
        'net_amount'      => 'decimal:2',
        'capped'          => 'boolean',
        'generated_at'    => 'datetime',
        'approved_at'     => 'datetime',
        'paid_at'         => 'date',
        'wa_sent_at'      => 'datetime',
    ];

    public function investor(): BelongsTo { return $this->belongsTo(Investor::class, 'investor_id'); }
    public function contract(): BelongsTo { return $this->belongsTo(InvestorContract::class, 'contract_id'); }
    public function lines(): HasMany { return $this->hasMany(InvestorStatementLine::class, 'statement_id'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function payer(): BelongsTo { return $this->belongsTo(User::class, 'paid_by'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }
    public function isDraft(): bool { return $this->status === 'draft'; }

    /** "November 2026". */
    public function periodLabel(): string
    {
        try {
            return \Carbon\Carbon::createFromFormat('Y-m-d', $this->period . '-01')->locale('id')->isoFormat('MMMM YYYY');
        } catch (\Throwable) {
            return (string) $this->period;
        }
    }
}
