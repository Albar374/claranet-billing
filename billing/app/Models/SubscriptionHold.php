<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuti berlangganan (vacation hold) — fitur UPGRADE. */
class SubscriptionHold extends Model
{
    protected $fillable = [
        'customer_id', 'reseller_id', 'months', 'start_date', 'end_date', 'status', 'source',
        'reason', 'admin_note', 'prev_status', 'log', 'processed_by', 'processed_at',
        'started_at', 'resumed_at',
    ];

    protected $casts = [
        'start_date' => 'date', 'end_date' => 'date', 'processed_at' => 'datetime',
        'started_at' => 'datetime', 'resumed_at' => 'datetime', 'months' => 'integer',
    ];

    public const STATUS_LABELS = [
        'pending'   => 'Menunggu',
        'scheduled' => 'Terjadwal',
        'active'    => 'Sedang Cuti',
        'completed' => 'Selesai',
        'rejected'  => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ];

    public const STATUS_BADGES = [
        'pending'   => 'bg-amber-100 text-amber-700',
        'scheduled' => 'bg-blue-100 text-blue-700',
        'active'    => 'bg-purple-100 text-purple-700',
        'completed' => 'bg-emerald-100 text-emerald-700',
        'rejected'  => 'bg-red-100 text-red-700',
        'cancelled' => 'bg-gray-100 text-gray-600',
    ];

    public function customer(): BelongsTo  { return $this->belongsTo(Customer::class); }
    public function reseller(): BelongsTo  { return $this->belongsTo(Reseller::class); }
    public function processor(): BelongsTo { return $this->belongsTo(User::class, 'processed_by'); }

    public function statusLabel(): string { return self::STATUS_LABELS[$this->status] ?? $this->status; }
    public function statusBadge(): string { return self::STATUS_BADGES[$this->status] ?? 'bg-gray-100 text-gray-600'; }

    public function appendLog(string $line): void
    {
        $this->log = trim(($this->log ? $this->log . "\n" : '') . now()->format('Y-m-d H:i') . ' ' . $line);
    }
}
