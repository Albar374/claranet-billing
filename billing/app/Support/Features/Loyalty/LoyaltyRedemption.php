<?php

namespace App\Support\Features\Loyalty;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat penukaran poin. status: pending | done | failed. */
class LoyaltyRedemption extends Model
{
    public const STATUSES = ['pending' => 'Diproses', 'done' => 'Berhasil', 'failed' => 'Gagal (poin dikembalikan)'];

    protected $table = 'loyalty_redemptions';

    protected $fillable = [
        'customer_id', 'reward_id', 'reward_name', 'type', 'points', 'value',
        'status', 'source', 'result_ref', 'error', 'created_by',
    ];

    protected $casts = [
        'points' => 'integer',
        'value'  => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }
}
