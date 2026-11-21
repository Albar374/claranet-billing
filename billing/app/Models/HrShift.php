<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrShift extends Model
{
    protected $fillable = [
        'name', 'type', 'start_time', 'end_time', 'grace_period_minutes',
        'early_leave_tolerance_minutes', 'working_days', 'is_active',
    ];

    protected $casts = [
        'working_days'                  => 'array',
        'grace_period_minutes'          => 'integer',
        'early_leave_tolerance_minutes' => 'integer',
        'is_active'                     => 'boolean',
    ];

    public const TYPES = [
        'MORNING' => 'Pagi',
        'NIGHT'   => 'Malam',
        'FLEX'    => 'Fleksibel',
    ];

    public const DAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    public function employees(): HasMany
    {
        return $this->hasMany(HrEmployee::class, 'shift_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function getDaysLabelAttribute(): string
    {
        $days = collect($this->working_days ?? [])->sort()->map(fn ($d) => self::DAYS[$d] ?? $d);
        return $days->isEmpty() ? '-' : $days->implode(', ');
    }

    /** Shift melewati tengah malam (mis. 22:00 → 06:00). */
    public function isOvernight(): bool
    {
        return $this->end_time < $this->start_time;
    }
}
