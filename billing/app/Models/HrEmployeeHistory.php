<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat perubahan jabatan/departemen/status/gaji/kontrak/resign karyawan (dicatat otomatis). */
class HrEmployeeHistory extends Model
{
    protected $fillable = [
        'employee_id', 'change_type', 'effective_date', 'old_value', 'new_value', 'notes', 'created_by',
    ];

    protected $casts = [
        'effective_date' => 'date',
    ];

    public const TYPES = [
        'POSITION'   => 'Jabatan',
        'DEPARTMENT' => 'Departemen',
        'STATUS'     => 'Status Kerja',
        'SALARY'     => 'Gaji',
        'CONTRACT'   => 'Kontrak',
        'RESIGN'     => 'Resign / Keluar',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->change_type] ?? (string) $this->change_type;
    }
}
