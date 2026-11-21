<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bagan akun (Chart of Accounts) akuntansi double-entry.
 * Akun kas/bank ditautkan ke FinanceAccount (finance_account_id), akun pendapatan/beban ke
 * FinanceCategory (finance_category_id). Akun sistem punya system_key (lihat SYSTEM_KEYS).
 */
class AccAccount extends Model
{
    protected $fillable = [
        'code', 'name', 'type', 'normal_balance', 'parent_id', 'finance_account_id',
        'finance_category_id', 'system_key', 'is_active', 'opening_balance', 'description',
    ];

    protected $casts = [
        'is_active'       => 'boolean',
        'opening_balance' => 'decimal:2',
    ];

    public const TYPES = [
        'ASSET'     => 'Aset',
        'LIABILITY' => 'Kewajiban',
        'EQUITY'    => 'Ekuitas',
        'REVENUE'   => 'Pendapatan',
        'EXPENSE'   => 'Beban',
    ];

    public const TYPE_TONES = [
        'ASSET' => 'info', 'LIABILITY' => 'warning', 'EQUITY' => 'neutral', 'REVENUE' => 'success', 'EXPENSE' => 'danger',
    ];

    /** Akun sistem bawaan (system_key => label). */
    public const SYSTEM_KEYS = [
        'cash_bank'             => 'Kas & Bank',
        'accounts_receivable'   => 'Piutang Usaha',
        'employee_receivable'   => 'Piutang Karyawan',
        'accounts_payable'      => 'Hutang Usaha',
        'salary_payable'        => 'Hutang Gaji',
        'tax_payable'           => 'Hutang BPJS & PPh21',
        'equity'                => 'Modal',
        'retained_earnings'     => 'Laba Ditahan',
        'opening_equity'        => 'Saldo Awal',
        'revenue'               => 'Pendapatan',
        'uncategorized_income'  => 'Pendapatan Lain (Tanpa Kategori)',
        'expense'               => 'Beban',
        'uncategorized_expense' => 'Beban Lain (Tanpa Kategori)',
    ];

    /** Saldo normal per tipe akun. */
    public static function normalFor(string $type): string
    {
        return in_array($type, ['ASSET', 'EXPENSE'], true) ? 'DEBIT' : 'CREDIT';
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function financeAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id');
    }

    public function financeCategory(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'finance_category_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AccJournalLine::class, 'account_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }

    /** "1-1101 Kas Utama" */
    public function getLabelAttribute(): string
    {
        return trim($this->code . ' ' . $this->name);
    }

    /** Akun kas/bank (tertaut ke Akun Kas & Bank finance) — hanya diisi lewat Transaksi Kas. */
    public function getIsCashAttribute(): bool
    {
        return !empty($this->finance_account_id);
    }

    public function getIsSystemAttribute(): bool
    {
        return !empty($this->system_key);
    }

    /** Saldo bertanda sesuai saldo normal: DEBIT → debit − kredit; CREDIT → kredit − debit. */
    public function signed(float $debit, float $credit): float
    {
        return $this->normal_balance === 'DEBIT' ? $debit - $credit : $credit - $debit;
    }
}
