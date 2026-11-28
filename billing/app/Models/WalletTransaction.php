<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const TYPES = [
        'topup'        => 'Top Up',
        'payment'      => 'Bayar Tagihan',
        'refund'       => 'Refund',
        'adjustment'   => 'Penyesuaian',
        'compensation' => 'Kompensasi',
        'credit'       => 'Kredit',
        'withdraw'     => 'Penarikan',
        'boost'        => 'Speed Boost',
        'prepaid'      => 'Paket Prabayar',
        'fup'          => 'Top-up Kuota',
        'loyalty'      => 'Tukar Poin',
    ];

    protected $fillable = ['customer_id', 'type', 'amount', 'balance_after', 'invoice_id', 'reference', 'note', 'proof_path', 'created_by'];
    protected $casts    = ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function typeLabel(): string { return self::TYPES[$this->type] ?? ucfirst((string) $this->type); }
    public function isCredit(): bool { return (float) $this->amount >= 0; }
}
