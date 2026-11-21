<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengajuan ubah paket (upgrade/downgrade) — fitur UPGRADE. */
class PackageChangeRequest extends Model
{
    protected $fillable = [
        'customer_id', 'reseller_id', 'from_package_id', 'to_package_id', 'direction',
        'old_price', 'new_price', 'period_start', 'period_end', 'remaining_days', 'total_days',
        'prorata_amount', 'status', 'source', 'customer_note', 'admin_note', 'invoice_id',
        'credit_ref', 'apply_log', 'processed_by', 'processed_at',
    ];

    protected $casts = [
        'old_price' => 'decimal:2', 'new_price' => 'decimal:2', 'prorata_amount' => 'decimal:2',
        'period_start' => 'date', 'period_end' => 'date', 'processed_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'pending'   => 'Menunggu',
        'applied'   => 'Diterapkan',
        'rejected'  => 'Ditolak',
        'cancelled' => 'Dibatalkan',
        'failed'    => 'Gagal',
    ];

    public const STATUS_BADGES = [
        'pending'   => 'bg-amber-100 text-amber-700',
        'applied'   => 'bg-emerald-100 text-emerald-700',
        'rejected'  => 'bg-red-100 text-red-700',
        'cancelled' => 'bg-gray-100 text-gray-600',
        'failed'    => 'bg-red-100 text-red-700',
    ];

    public function customer(): BelongsTo    { return $this->belongsTo(Customer::class); }
    public function reseller(): BelongsTo    { return $this->belongsTo(Reseller::class); }
    public function fromPackage(): BelongsTo { return $this->belongsTo(Package::class, 'from_package_id'); }
    public function toPackage(): BelongsTo   { return $this->belongsTo(Package::class, 'to_package_id'); }
    public function invoice(): BelongsTo     { return $this->belongsTo(Invoice::class); }
    public function processor(): BelongsTo   { return $this->belongsTo(User::class, 'processed_by'); }

    public function statusLabel(): string { return self::STATUS_LABELS[$this->status] ?? $this->status; }
    public function statusBadge(): string { return self::STATUS_BADGES[$this->status] ?? 'bg-gray-100 text-gray-600'; }
    public function directionLabel(): string
    {
        return match ($this->direction) { 'upgrade' => 'Upgrade', 'downgrade' => 'Downgrade', default => 'Ganti Paket' };
    }
}
