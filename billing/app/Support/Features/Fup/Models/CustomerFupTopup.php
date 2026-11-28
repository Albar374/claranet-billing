<?php

namespace App\Support\Features\Fup\Models;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tambahan kuota milik pelanggan untuk satu periode tagihan (period_start). */
class CustomerFupTopup extends Model
{
    protected $table = 'customer_fup_topups';

    public const SOURCES = ['portal' => 'Portal', 'app' => 'Aplikasi', 'admin' => 'Admin'];

    protected $fillable = [
        'customer_id', 'fup_topup_id', 'name', 'period_start', 'gb', 'price', 'expires_at',
        'source', 'wallet_transaction_id', 'created_by', 'note',
    ];

    protected $casts = [
        'period_start' => 'date',
        'gb'           => 'decimal:2',
        'price'        => 'decimal:2',
        'expires_at'   => 'datetime',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function product(): BelongsTo { return $this->belongsTo(FupTopup::class, 'fup_topup_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function sourceLabel(): string { return self::SOURCES[$this->source] ?? ucfirst((string) $this->source); }
}
