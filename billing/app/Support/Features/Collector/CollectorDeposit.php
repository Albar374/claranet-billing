<?php

namespace App\Support\Features\Collector;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Setoran tunai kolektor ke kasir. status: pending | approved | rejected. */
class CollectorDeposit extends Model
{
    public const STATUSES = [
        'pending'  => 'Menunggu',
        'approved' => 'Diterima',
        'rejected' => 'Ditolak',
    ];

    public const STATUS_TONE = [
        'pending'  => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
    ];

    protected $table = 'collector_deposits';

    protected $fillable = [
        'number', 'user_id', 'deposit_date', 'collections_count', 'expected_amount', 'declared_amount',
        'received_amount', 'variance', 'status', 'note', 'review_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'deposit_date'      => 'date',
        'collections_count' => 'integer',
        'expected_amount'   => 'decimal:2',
        'declared_amount'   => 'decimal:2',
        'received_amount'   => 'decimal:2',
        'variance'          => 'decimal:2',
        'reviewed_at'       => 'datetime',
    ];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function visits(): HasMany { return $this->hasMany(CollectorVisit::class, 'deposit_id'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }

    /** Selisih yang diakui kolektor terhadap tertagih (declared - expected). */
    public function declaredVariance(): float
    {
        return round((float) $this->declared_amount - (float) $this->expected_amount, 2);
    }
}
