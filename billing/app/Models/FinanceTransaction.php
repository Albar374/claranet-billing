<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceTransaction extends Model
{
    protected $fillable = [
        'trx_number', 'type', 'account_id', 'to_account_id', 'category_id',
        'amount', 'trx_date', 'description', 'reference', 'payment_id',
        'attachment', 'created_by',
    ];

    protected $casts = [
        'amount'   => 'decimal:2',
        'trx_date' => 'date',
    ];

    public const TYPES = [
        'income'   => 'Pemasukan',
        'expense'  => 'Pengeluaran',
        'transfer' => 'Transfer',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'to_account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeIncome($q)   { return $q->where('type', 'income'); }
    public function scopeExpense($q)  { return $q->where('type', 'expense'); }
    public function scopeTransfer($q) { return $q->where('type', 'transfer'); }

    /**
     * Hanya transaksi yang masuk Laba Rugi: kategori ber-flag exclude_from_pl (mis. "Kasbon Karyawan",
     * "Pelunasan Kasbon" — perpindahan neraca, bukan pendapatan/beban) dikecualikan.
     */
    public function scopeProfitLoss($q)
    {
        $excluded = FinanceCategory::plExcludedIds();
        if ($excluded) {
            $q->where(fn ($w) => $w->whereNull('category_id')->orWhereNotIn('category_id', $excluded));
        }
        return $q;
    }

    public function scopePeriod($q, ?string $from, ?string $to)
    {
        if ($from) $q->whereDate('trx_date', '>=', $from);
        if ($to)   $q->whereDate('trx_date', '<=', $to);
        return $q;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getTypeColorAttribute(): string
    {
        return match ($this->type) {
            'income'   => 'green',
            'expense'  => 'red',
            'transfer' => 'blue',
            default    => 'gray',
        };
    }

    /** Nomor transaksi unik: FIN-YYYYMM-#### */
    public static function generateNumber(): string
    {
        $prefix = 'FIN-' . now()->format('Ym') . '-';
        $last = static::where('trx_number', 'like', $prefix . '%')
            ->orderByDesc('trx_number')
            ->value('trx_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
