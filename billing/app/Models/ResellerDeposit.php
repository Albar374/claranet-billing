<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Setoran mitra ke ISP (mode reseller "setoran").
 * Alur: mitra kirim (pending) -> admin approve / reject. Admin juga bisa
 * mencatat setoran langsung (status approved).
 */
class ResellerDeposit extends Model
{
    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const METHOD_TRANSFER = 'transfer';
    public const METHOD_CASH     = 'cash';
    public const METHOD_GATEWAY  = 'gateway';
    public const METHODS = [self::METHOD_TRANSFER, self::METHOD_CASH, self::METHOD_GATEWAY];

    protected $fillable = [
        'reseller_id', 'period', 'amount', 'method', 'bank_name', 'reference', 'proof_path',
        'notes', 'status', 'submitted_by', 'approved_by', 'approved_at', 'reject_reason',
    ];
    protected $casts = ['amount' => 'decimal:2', 'approved_at' => 'datetime'];

    public function reseller(): BelongsTo  { return $this->belongsTo(Reseller::class); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function approver(): BelongsTo  { return $this->belongsTo(User::class, 'approved_by'); }

    public function scopePending($q)  { return $q->where('status', self::STATUS_PENDING); }
    public function scopeApproved($q) { return $q->where('status', self::STATUS_APPROVED); }
    public function scopeRejected($q) { return $q->where('status', self::STATUS_REJECTED); }

    public function isPending(): bool { return $this->status === self::STATUS_PENDING; }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING  => 'Menunggu Verifikasi',
            self::STATUS_APPROVED => 'Diterima',
            self::STATUS_REJECTED => 'Ditolak',
            default               => ucfirst((string) $this->status),
        };
    }

    public function methodLabel(): string
    {
        return match ($this->method) {
            self::METHOD_TRANSFER => 'Transfer Bank',
            self::METHOD_CASH     => 'Tunai',
            self::METHOD_GATEWAY  => 'Payment Gateway',
            default               => ucfirst((string) $this->method),
        };
    }
}
