<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Komponen gaji tambahan tetap per karyawan (tunjangan / potongan bulanan). */
class HrSalaryComponent extends Model
{
    protected $fillable = ['employee_id', 'name', 'type', 'amount', 'is_active'];

    protected $casts = [
        'amount'    => 'float',
        'is_active' => 'boolean',
    ];

    public const TYPES = [
        'EARNING'   => 'Tunjangan',
        'DEDUCTION' => 'Potongan',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }
}
