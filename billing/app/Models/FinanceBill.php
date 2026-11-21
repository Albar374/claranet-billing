<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hutang / tagihan vendor (supplier) yang wajib dibayar perusahaan. */
class FinanceBill extends Model
{
    protected $fillable = [
        'bill_number', 'supplier_name', 'category_id', 'amount', 'paid_amount',
        'bill_date', 'due_date', 'status', 'description', 'attachment', 'created_by',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'bill_date'   => 'date',
        'due_date'    => 'date',
    ];

    public const STATUSES = [
        'unpaid'  => 'Belum Dibayar',
        'partial' => 'Dibayar Sebagian',
        'paid'    => 'Lunas',
        'void'    => 'Dibatalkan',
    ];

    /** Status yang masih menyisakan hutang. */
    public const OPEN_STATUSES = ['unpaid', 'partial'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinanceBillPayment::class, 'bill_id');
    }

    /** Hutang yang masih terbuka (belum lunas & tidak dibatalkan). */
    public function scopeOpen($q)
    {
        return $q->whereIn('status', self::OPEN_STATUSES);
    }

    /** Terbuka & sudah lewat jatuh tempo (due_date < hari ini). */
    public function scopeOverdue($q)
    {
        return $q->open()->whereDate('due_date', '<', now()->toDateString());
    }

    /** Terbuka & jatuh tempo dalam $days hari ke depan (termasuk hari ini). */
    public function scopeDueSoon($q, int $days = 7)
    {
        return $q->open()
            ->whereDate('due_date', '>=', now()->toDateString())
            ->whereDate('due_date', '<=', now()->addDays($days)->toDateString());
    }

    public function getRemainingAttribute(): float
    {
        if ($this->status === 'void') return 0.0;
        return max(0, round((float) $this->amount - (float) $this->paid_amount, 2));
    }

    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true)
            && $this->due_date && $this->due_date->lt(now()->startOfDay());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'paid'    => 'green',
            'partial' => 'amber',
            'void'    => 'gray',
            default   => 'red',
        };
    }

    /**
     * Hitung ulang paid_amount dari total pembayaran & tentukan status.
     * Dipanggil di dalam DB transaction setiap kali pembayaran ditambah/dibatalkan
     * atau nominal tagihan diubah. Status 'void' tidak diubah.
     */
    public function recalculate(): void
    {
        $paid = round((float) $this->payments()->sum('amount'), 2);
        $this->paid_amount = $paid;

        if ($this->status !== 'void') {
            if ($paid <= 0) {
                $this->status = 'unpaid';
            } elseif ($paid + 0.004 >= (float) $this->amount) {
                $this->status = 'paid';
            } else {
                $this->status = 'partial';
            }
        }

        $this->save();
    }

    /** Nomor tagihan unik: BILL-YYYYMM-#### */
    public static function generateNumber(): string
    {
        $prefix = 'BILL-' . now()->format('Ym') . '-';
        $last = static::where('bill_number', 'like', $prefix . '%')
            ->orderByDesc('bill_number')
            ->value('bill_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Ringkasan hutang untuk kartu (halaman Hutang & dashboard finance):
     * total sisa hutang terbuka, jatuh tempo ≤7 hari, dan lewat jatuh tempo.
     */
    public static function summary(): array
    {
        $remaining = fn ($q) => (float) $q->sum(\Illuminate\Support\Facades\DB::raw('amount - paid_amount'));

        return [
            'open_total'     => $remaining(static::open()),
            'open_count'     => static::open()->count(),
            'due_soon_total' => $remaining(static::dueSoon(7)),
            'due_soon_count' => static::dueSoon(7)->count(),
            'overdue_total'  => $remaining(static::overdue()),
            'overdue_count'  => static::overdue()->count(),
        ];
    }
}
