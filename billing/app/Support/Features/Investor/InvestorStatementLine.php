<?php

namespace App\Support\Features\Investor;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rincian laporan: satu pembayaran (basis paid) atau satu invoice (basis billed) pelanggan dalam cakupan. */
class InvestorStatementLine extends Model
{
    protected $table = 'investor_statement_lines';

    protected $fillable = [
        'statement_id', 'customer_id', 'customer_name', 'area_name', 'invoice_id', 'invoice_number', 'payment_id',
        'ref_date', 'amount', 'tax_amount', 'base_amount', 'share_amount',
    ];

    protected $casts = [
        'ref_date'     => 'date',
        'amount'       => 'decimal:2',
        'tax_amount'   => 'decimal:2',
        'base_amount'  => 'decimal:2',
        'share_amount' => 'decimal:2',
    ];

    public function statement(): BelongsTo { return $this->belongsTo(InvestorStatement::class, 'statement_id'); }
}
