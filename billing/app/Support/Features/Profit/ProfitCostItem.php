<?php

namespace App\Support\Features\Profit;

use Illuminate\Database\Eloquent\Model;

/**
 * Item biaya per POP / ODC / Area / Regional (lihat migration 2026_12_01_120000_create_profit_tables).
 * Nominal per bulan dihitung Profit::itemAmount().
 */
class ProfitCostItem extends Model
{
    public const CATEGORIES = [
        'bandwidth' => 'Bandwidth Upstream',
        'listrik'   => 'Listrik',
        'sewa'      => 'Sewa Tempat',
        'lainnya'   => 'Lainnya',
    ];

    public const SOURCES = [
        'fixed'             => 'Nominal tetap / bulan',
        'finance_recurring' => 'Biaya Rutin (Finance)',
        'finance_category'  => 'Kategori Transaksi Kas (pengeluaran bulan itu)',
        'finance_bill'      => 'Hutang Vendor per supplier (tagihan bulan itu)',
    ];

    protected $table = 'profit_cost_items';

    protected $fillable = [
        'scope_type', 'scope_id', 'scope_name', 'category', 'name', 'source', 'amount', 'source_id', 'source_text',
        'allocation_percent', 'start_period', 'end_period', 'is_active', 'notes', 'created_by',
    ];

    protected $casts = [
        'scope_id'           => 'integer',
        'amount'             => 'decimal:2',
        'source_id'          => 'integer',
        'allocation_percent' => 'decimal:2',
        'is_active'          => 'boolean',
    ];

    public function categoryLabel(): string { return self::CATEGORIES[$this->category] ?? (string) $this->category; }
    public function sourceLabel(): string { return self::SOURCES[$this->source] ?? (string) $this->source; }
    public function scopeLabel(): string
    {
        return (Profit::DIMENSIONS[$this->scope_type] ?? strtoupper((string) $this->scope_type)) . ' ' . ($this->scope_name ?: '#' . $this->scope_id);
    }

    /** Berlaku pada periode YYYY-MM (aktif + di dalam masa berlaku). */
    public function activeIn(string $period): bool
    {
        if (!$this->is_active) return false;
        if ($this->start_period && strcmp($period, (string) $this->start_period) < 0) return false;
        if ($this->end_period && strcmp($period, (string) $this->end_period) > 0) return false;
        return true;
    }
}
