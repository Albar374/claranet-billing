<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Profil gaji karyawan (satu baris per karyawan) — di-set sekali, berlaku terus sampai diubah. */
class HrSalaryProfile extends Model
{
    protected $fillable = [
        'employee_id', 'salary_type', 'base_salary', 'daily_rate', 'fixed_allowance',
        'transport_per_day', 'meal_per_day', 'overtime_rate_per_hour',
        'late_deduction_per_occurrence', 'late_deduction_per_minute',
        'absent_deduction_mode', 'absent_deduction_amount', 'bpjs_percent', 'tax_percent',
        'is_active', 'notes', 'updated_by',
        // v2: PPh21 TER & BPJS resmi
        'ptkp_status', 'tax_method', 'tax_borne_by_company', 'bpjs_mode',
        'bpjs_kesehatan', 'bpjs_jht', 'bpjs_jp', 'bpjs_jkk_jkm', 'jkk_rate', 'bpjs_wage_base',
    ];

    protected $casts = [
        'base_salary'                   => 'float',
        'daily_rate'                    => 'float',
        'fixed_allowance'               => 'float',
        'transport_per_day'             => 'float',
        'meal_per_day'                  => 'float',
        'overtime_rate_per_hour'        => 'float',
        'late_deduction_per_occurrence' => 'float',
        'late_deduction_per_minute'     => 'float',
        'absent_deduction_amount'       => 'float',
        'bpjs_percent'                  => 'float',
        'tax_percent'                   => 'float',
        'is_active'                     => 'boolean',
        'tax_borne_by_company'          => 'boolean',
        'bpjs_kesehatan'                => 'boolean',
        'bpjs_jht'                      => 'boolean',
        'bpjs_jp'                       => 'boolean',
        'bpjs_jkk_jkm'                  => 'boolean',
        'jkk_rate'                      => 'float',
        'bpjs_wage_base'                => 'float',
    ];

    public const SALARY_TYPES = [
        'MONTHLY' => 'Bulanan',
        'DAILY'   => 'Harian',
    ];

    public const ABSENT_MODES = [
        'PRORATE' => 'Prorata gaji pokok',
        'FIXED'   => 'Nominal tetap per hari',
    ];

    /** Metode PPh 21: NONE tanpa pajak, PERCENT = % sederhana (tax_percent, lama), TER = PP 58/2023. */
    public const TAX_METHODS = [
        'NONE'    => 'Tidak dipotong',
        'PERCENT' => 'Persentase tetap',
        'TER'     => 'TER PP 58/2023',
    ];

    /** Mode BPJS: NONE, PERCENT = % gaji pokok (bpjs_percent, lama), OFFICIAL = tarif resmi per program. */
    public const BPJS_MODES = [
        'NONE'     => 'Tidak ada',
        'PERCENT'  => 'Persentase gaji pokok',
        'OFFICIAL' => 'Tarif resmi BPJS',
    ];

    public const PTKP_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getSalaryTypeLabelAttribute(): string
    {
        return self::SALARY_TYPES[$this->salary_type] ?? (string) $this->salary_type;
    }
}
