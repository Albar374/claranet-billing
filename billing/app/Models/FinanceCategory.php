<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceCategory extends Model
{
    protected $fillable = ['name', 'type', 'color', 'notes', 'is_active', 'sort_order', 'exclude_from_pl'];

    protected $casts = ['is_active' => 'boolean', 'exclude_from_pl' => 'boolean'];

    /** @return int[] id kategori yang tidak masuk Laba Rugi (aman bila kolom belum dimigrasi). */
    public static function plExcludedIds(): array
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasColumn('finance_categories', 'exclude_from_pl')) {
                return [];
            }
            return static::where('exclude_from_pl', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public const TYPES = [
        'income'  => 'Pemasukan',
        'expense' => 'Pengeluaran',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'category_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function scopeIncome($q)
    {
        return $q->where('type', 'income');
    }

    public function scopeExpense($q)
    {
        return $q->where('type', 'expense');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }
}
