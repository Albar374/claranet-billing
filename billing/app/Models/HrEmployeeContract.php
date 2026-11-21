<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kontrak kerja karyawan (PKWT/PKWTT/probation/magang/harian). File di disk local (privat). */
class HrEmployeeContract extends Model
{
    protected $fillable = [
        'employee_id', 'contract_type', 'contract_number', 'start_date', 'end_date', 'file_path',
        'notes', 'status', 'reminded_at', 'created_by',
    ];

    protected $casts = [
        'start_date'  => 'date',
        'end_date'    => 'date',
        'reminded_at' => 'date',
    ];

    public const TYPES = [
        'PROBATION' => 'Masa Percobaan',
        'PKWT'      => 'PKWT (Kontrak)',
        'PKWTT'     => 'PKWTT (Tetap)',
        'MAGANG'    => 'Magang',
        'HARIAN'    => 'Harian Lepas',
    ];

    public const STATUSES = [
        'ACTIVE'  => 'Aktif',
        'ENDED'   => 'Berakhir',
        'RENEWED' => 'Diperpanjang',
    ];

    public const STATUS_BADGE = [
        'ACTIVE'  => 'bg-green-100 text-green-700',
        'ENDED'   => 'bg-gray-100 text-gray-600',
        'RENEWED' => 'bg-blue-100 text-blue-700',
    ];

    /** Pemetaan jenis kontrak → hr_employees.employment_status (nilai yang dipakai form karyawan). */
    public const EMPLOYMENT_STATUS_MAP = [
        'PKWTT'     => 'TETAP',
        'PKWT'      => 'KONTRAK',
        'PROBATION' => 'KONTRAK',
        'MAGANG'    => 'MAGANG',
        'HARIAN'    => 'FREELANCE',
    ];

    /** Ambang pengingat (hari sebelum kontrak berakhir). */
    public const REMIND_DAYS = [30, 14, 7, 1];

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
        return self::TYPES[$this->contract_type] ?? (string) $this->contract_type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }

    /** Sisa hari sampai berakhir (null = tanpa batas waktu; negatif = sudah lewat). */
    public function getDaysLeftAttribute(): ?int
    {
        return $this->end_date
            ? (int) today()->diffInDays($this->end_date->copy()->startOfDay(), false)
            : null;
    }
}
