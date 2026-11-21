<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pola shift mingguan permanen (satu baris per karyawan per hari; shift null = libur). */
class HrShiftPattern extends Model
{
    protected $fillable = ['employee_id', 'weekday', 'shift_id', 'updated_by'];

    protected $casts = ['weekday' => 'integer'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(HrShift::class, 'shift_id');
    }
}
