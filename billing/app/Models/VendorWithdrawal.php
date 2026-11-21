<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorWithdrawal extends Model
{
    // Di-pin ke DB A (mysql) sebagai kanonik — vendor teknisi = shared staff,
    // agar pencairan tak "hilang" saat konteks perusahaan berpindah A/B.
    protected $connection = 'mysql';

    public const STATUS_PENDING    = 'pending';     // menunggu — vendor masih bisa batalkan
    public const STATUS_PROCESSING = 'processing';  // diproses admin — vendor TERKUNCI (tak bisa batal)
    public const STATUS_COMPLETED  = 'completed';   // selesai (dana ditransfer)
    public const STATUS_REJECTED   = 'rejected';    // ditolak — final

    /** Status yang mengunci pencairan dari pembatalan oleh vendor. */
    public const LOCKED_STATUSES = [self::STATUS_PROCESSING, self::STATUS_COMPLETED];

    protected $fillable = [
        'vendor_id', 'amount', 'status', 'notes', 'proof_image',
        'created_by', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Vendor hanya boleh batalkan saat status = pending. */
    public function isCancelable(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING    => 'Menunggu',
            self::STATUS_PROCESSING => 'Diproses',
            self::STATUS_COMPLETED  => 'Selesai',
            self::STATUS_REJECTED   => 'Ditolak',
            default                 => ucfirst($this->status),
        };
    }
}
