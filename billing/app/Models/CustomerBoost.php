<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Speed Boost milik pelanggan. status: active | expired | cancelled | failed. */
class CustomerBoost extends Model
{
    public const STATUSES = [
        'active'    => 'Aktif',
        'expired'   => 'Selesai',
        'cancelled' => 'Dihentikan',
        'failed'    => 'Gagal',
    ];

    public const SOURCES = ['portal' => 'Portal', 'app' => 'Aplikasi', 'admin' => 'Admin'];

    protected $fillable = [
        'customer_id', 'speed_boost_id', 'status', 'starts_at', 'ends_at', 'price',
        'wallet_transaction_id', 'source', 'created_by', 'network_mode', 'network_target',
        'error', 'reverted_at',
    ];

    protected $casts = [
        'starts_at'   => 'datetime',
        'ends_at'     => 'datetime',
        'reverted_at' => 'datetime',
        'price'       => 'decimal:2',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function boost(): BelongsTo { return $this->belongsTo(SpeedBoost::class, 'speed_boost_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function walletTransaction(): BelongsTo { return $this->belongsTo(WalletTransaction::class); }

    public function scopeActive($query) { return $query->where('status', 'active'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst((string) $this->status); }

    /** Sedang berjalan (status aktif & belum lewat waktu berakhir). */
    public function isRunning(): bool
    {
        return $this->status === 'active' && $this->ends_at && $this->ends_at->isFuture();
    }
}
