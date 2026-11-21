<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceAccount extends Model
{
    protected $fillable = [
        'name', 'type', 'bank_name', 'account_number', 'account_holder',
        'opening_balance', 'notes', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'is_active'       => 'boolean',
    ];

    public const TYPES = [
        'cash'    => 'Kas Tunai',
        'bank'    => 'Rekening Bank',
        'ewallet' => 'E-Wallet',
        'other'   => 'Lainnya',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'account_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /**
     * Saldo berjalan akun = saldo awal + pemasukan − pengeluaran
     * + transfer masuk − transfer keluar, sampai tanggal $until (inklusif).
     */
    public function balance(?string $until = null): float
    {
        return (float) $this->opening_balance + static::movement($this->id, $until);
    }

    /** Mutasi bersih (tanpa saldo awal) untuk satu akun. */
    public static function movement(int $accountId, ?string $until = null): float
    {
        $in = FinanceTransaction::query()
            ->where(function ($q) use ($accountId) {
                $q->where('type', 'income')->where('account_id', $accountId);
            })
            ->when($until, fn ($q) => $q->whereDate('trx_date', '<=', $until))
            ->sum('amount');

        $transferIn = FinanceTransaction::query()
            ->where('type', 'transfer')->where('to_account_id', $accountId)
            ->when($until, fn ($q) => $q->whereDate('trx_date', '<=', $until))
            ->sum('amount');

        $out = FinanceTransaction::query()
            ->where('type', 'expense')->where('account_id', $accountId)
            ->when($until, fn ($q) => $q->whereDate('trx_date', '<=', $until))
            ->sum('amount');

        $transferOut = FinanceTransaction::query()
            ->where('type', 'transfer')->where('account_id', $accountId)
            ->when($until, fn ($q) => $q->whereDate('trx_date', '<=', $until))
            ->sum('amount');

        return (float) $in + (float) $transferIn - (float) $out - (float) $transferOut;
    }
}
