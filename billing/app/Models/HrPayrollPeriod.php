<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Periode gaji 'YYYY-MM': DRAFT → APPROVED → PAID. Jenis REGULAR (gaji bulanan — mengunci absensi
 * saat APPROVED/PAID), THR atau BONUS (tidak mengunci absensi). Unik per (period, type).
 */
class HrPayrollPeriod extends Model
{
    protected $fillable = [
        'period', 'start_date', 'end_date', 'status', 'employee_count',
        'total_gross', 'total_deductions', 'total_net', 'calculated_at',
        'approved_by', 'approved_at', 'paid_by', 'paid_at',
        'finance_account_id', 'finance_transaction_id', 'notes', 'created_by',
        // v2
        'type', 'label', 'pay_date', 'bonus_multiplier',
        'total_reimburse', 'total_loan_deduction', 'total_employer_cost',
    ];

    protected $casts = [
        'start_date'       => 'date',
        'end_date'         => 'date',
        'employee_count'   => 'integer',
        'total_gross'      => 'float',
        'total_deductions' => 'float',
        'total_net'        => 'float',
        'calculated_at'    => 'datetime',
        'approved_at'      => 'datetime',
        'paid_at'          => 'datetime',
        'pay_date'             => 'date',
        'bonus_multiplier'     => 'float',
        'total_reimburse'      => 'float',
        'total_loan_deduction' => 'float',
        'total_employer_cost'  => 'float',
    ];

    /** Jenis periode. */
    public const TYPES = [
        'REGULAR' => 'Gaji Bulanan',
        'THR'     => 'THR Keagamaan',
        'BONUS'   => 'Bonus',
    ];

    /** Cache Schema::hasColumn('hr_payroll_periods','type') — aman sebelum migration v2 dijalankan. */
    private static ?bool $hasType = null;

    public static function hasTypeColumn(): bool
    {
        if (self::$hasType === null) {
            try {
                self::$hasType = \Illuminate\Support\Facades\Schema::hasColumn('hr_payroll_periods', 'type');
            } catch (\Throwable $e) {
                return false;
            }
        }
        return self::$hasType;
    }

    public const STATUSES = [
        'DRAFT'    => 'Draf',
        'APPROVED' => 'Disetujui',
        'PAID'     => 'Dibayar',
    ];

    public const STATUS_BADGE = [
        'DRAFT'    => 'bg-gray-100 text-gray-600',
        'APPROVED' => 'bg-blue-100 text-blue-700',
        'PAID'     => 'bg-green-100 text-green-700',
    ];

    /** Status yang mengunci absensi/izin/koreksi pada tanggal periode. */
    public const LOCKED_STATUSES = ['APPROVED', 'PAID'];

    public const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /** Hanya periode gaji bulanan (REGULAR) — yang mengunci absensi & dipakai pencarian per bulan. */
    public function scopeRegular($query)
    {
        return self::hasTypeColumn() ? $query->where($query->qualifyColumn('type'), 'REGULAR') : $query;
    }

    /** Filter jenis periode (REGULAR | THR | BONUS). */
    public function scopeOfType($query, string $type)
    {
        if (!self::hasTypeColumn()) {
            return $type === 'REGULAR' ? $query : $query->whereRaw('1 = 0');
        }
        return $query->where($query->qualifyColumn('type'), $type);
    }

    public function isRegular(): bool
    {
        return ($this->type ?? 'REGULAR') === 'REGULAR';
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type ?? 'REGULAR'] ?? (string) $this->type;
    }

    /** Judul lengkap: "November 2026" (REGULAR) / label HR atau "THR Keagamaan Maret 2026". */
    public function getDisplayLabelAttribute(): string
    {
        if ($this->isRegular()) {
            return $this->period_label;
        }
        return $this->label ?: ($this->type_label . ' ' . $this->period_label);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(HrPayslip::class, 'payroll_period_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function financeAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id');
    }

    public function financeTransaction(): BelongsTo
    {
        return $this->belongsTo(FinanceTransaction::class, 'finance_transaction_id');
    }

    /** 'YYYY-MM' → 'November 2026'. */
    public static function labelFor(string $period): string
    {
        [$y, $m] = array_map('intval', explode('-', $period) + [0, 0]);
        return (self::MONTHS[$m] ?? $period) . ($y ? " {$y}" : '');
    }

    public function getPeriodLabelAttribute(): string
    {
        return self::labelFor((string) $this->period);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }

    public function isLocked(): bool
    {
        return in_array($this->status, self::LOCKED_STATUSES, true);
    }
}
