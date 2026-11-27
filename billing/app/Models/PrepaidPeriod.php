<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Masa aktif Paket Prabayar milik pelanggan. status: active | expired | cancelled. */
class PrepaidPeriod extends Model
{
    public const STATUSES = [
        'active'    => 'Aktif',
        'expired'   => 'Berakhir',
        'cancelled' => 'Dibatalkan',
    ];

    public const SOURCES = ['portal' => 'Portal', 'app' => 'Aplikasi', 'admin' => 'Admin'];

    protected $fillable = [
        'customer_id', 'product_id', 'product_name', 'days', 'price', 'started_at', 'expires_at',
        'status', 'source', 'wallet_transaction_id', 'created_by', 'note', 'reminded_at',
    ];

    protected $casts = [
        'days'        => 'integer',
        'price'       => 'decimal:2',
        'started_at'  => 'datetime',
        'expires_at'  => 'datetime',
        'reminded_at' => 'datetime',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function product(): BelongsTo { return $this->belongsTo(PrepaidProduct::class, 'product_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst((string) $this->status); }
    public function sourceLabel(): string { return self::SOURCES[$this->source] ?? (string) $this->source; }
}
