<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Header jurnal umum. Sumber: transaksi kas (otomatis), manual, atau saldo awal akun. */
class AccJournal extends Model
{
    protected $fillable = [
        'journal_number', 'journal_date', 'description', 'source_type', 'source_id',
        'status', 'total', 'created_by',
    ];

    protected $casts = [
        'journal_date' => 'date',
        'total'        => 'decimal:2',
    ];

    public const SOURCE_FINANCE = 'finance_transaction';
    public const SOURCE_MANUAL  = 'manual';
    public const SOURCE_OPENING = 'opening';

    public const SOURCES = [
        self::SOURCE_FINANCE => 'Transaksi Kas',
        self::SOURCE_MANUAL  => 'Jurnal Manual',
        self::SOURCE_OPENING => 'Saldo Awal',
    ];

    public const STATUSES = [
        'POSTED' => 'Diposting',
        'VOID'   => 'Dibatalkan',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(AccJournalLine::class, 'journal_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Transaksi kas sumber (hanya bermakna untuk source_type finance_transaction). */
    public function financeTransaction(): BelongsTo
    {
        return $this->belongsTo(FinanceTransaction::class, 'source_id');
    }

    public function scopePosted($q)
    {
        return $q->where('status', 'POSTED');
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source_type] ?? 'Lainnya';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getIsManualAttribute(): bool
    {
        return $this->source_type === self::SOURCE_MANUAL;
    }

    /** Nomor jurnal unik per bulan tanggal jurnal: JU-YYYYMM-#### */
    public static function generateNumber(?string $date = null): string
    {
        $ym = $date ? date('Ym', strtotime($date)) : now()->format('Ym');
        $prefix = 'JU-' . $ym . '-';
        $last = static::where('journal_number', 'like', $prefix . '%')
            ->orderByDesc('journal_number')
            ->value('journal_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
