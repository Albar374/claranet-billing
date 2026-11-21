<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Biaya rutin: transaksi pemasukan/pengeluaran berulang tiap bulan pada tanggal tertentu. */
class FinanceRecurring extends Model
{
    protected $fillable = [
        'type', 'account_id', 'category_id', 'amount', 'description',
        'day_of_month', 'is_active', 'last_generated_period', 'created_by',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'day_of_month' => 'integer',
        'is_active'    => 'boolean',
    ];

    public const TYPES = [
        'income'  => 'Pemasukan',
        'expense' => 'Pengeluaran',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /** Sudah dicatat untuk bulan berjalan? */
    public function isGeneratedFor(string $period): bool
    {
        return $this->last_generated_period === $period;
    }
}
