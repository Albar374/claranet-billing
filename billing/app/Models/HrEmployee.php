<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Profil absensi milik satu user billing (role wajib absen): kode karyawan,
 * jabatan, shift, lokasi kantor & data wajah. Login memakai akun billing.
 * full_name/phone disalin dari user agar pencarian & export tetap cepat.
 */
class HrEmployee extends Model
{
    protected $fillable = [
        'user_id', 'full_name', 'employee_code', 'phone', 'title',
        'is_active', 'shift_id', 'office_location_id', 'last_active_at',
        'department_id', 'position_id', 'manager_id', 'hr_group', 'coordinator_level',
        'employment_status', 'joined_at', 'contract_end_date', 'timezone', 'leave_balance',
        'bank_name', 'bank_account_number', 'bank_account_holder',
        // Data kepegawaian (docs/hr-finance-v2-contract.md §7)
        'nik', 'npwp', 'birth_place', 'birth_date', 'gender', 'address', 'marital_status',
        'emergency_contact', 'resigned_at',
    ];

    protected $casts = [
        'is_active'         => 'boolean',
        'last_active_at'    => 'datetime',
        'joined_at'         => 'date',
        'contract_end_date' => 'date',
        'leave_balance'     => 'integer',
        'birth_date'        => 'date',
        'resigned_at'       => 'date',
    ];

    public const GENDERS = [
        'L' => 'Laki-laki',
        'P' => 'Perempuan',
    ];

    /** Status perkawinan (selaras kode PTKP: TK = tidak kawin, K = kawin). */
    public const MARITAL_STATUSES = [
        'TK' => 'Belum Kawin',
        'K'  => 'Kawin',
        'CH' => 'Cerai Hidup',
        'CM' => 'Cerai Mati',
    ];

    public const EMPLOYMENT_STATUSES = [
        'TETAP'     => 'Karyawan Tetap',
        'KONTRAK'   => 'Kontrak',
        'FREELANCE' => 'Freelance',
        'MAGANG'    => 'Magang',
    ];

    /** KETUA menyetujui anggota kelompoknya; WAKIL juga, tetapi pengajuan WAKIL disetujui KETUA. */
    public const COORDINATOR_LEVELS = [
        'KETUA' => 'Koordinator (Ketua)',
        'WAKIL' => 'Wakil Koordinator',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrDepartment::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(HrPosition::class, 'position_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(HrAttendanceCorrection::class, 'employee_id');
    }

    public function reimbursements(): HasMany
    {
        return $this->hasMany(HrReimbursement::class, 'employee_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(HrShift::class, 'shift_id');
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(HrOfficeLocation::class, 'office_location_id');
    }

    public function faceProfile(): HasOne
    {
        return $this->hasOne(HrFaceProfile::class, 'employee_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(HrAttendanceRecord::class, 'employee_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(HrLeaveRequest::class, 'employee_id');
    }

    /** Profil gaji (penggajian). */
    public function salaryProfile(): HasOne
    {
        return $this->hasOne(HrSalaryProfile::class, 'employee_id');
    }

    /** Komponen gaji tambahan tetap (tunjangan / potongan). */
    public function salaryComponents(): HasMany
    {
        return $this->hasMany(HrSalaryComponent::class, 'employee_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(HrPayslip::class, 'employee_id');
    }

    /** Kasbon / pinjaman karyawan. */
    public function loans(): HasMany
    {
        return $this->hasMany(HrLoan::class, 'employee_id');
    }

    /** Saldo cuti tahunan per tahun. */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(HrLeaveBalance::class, 'employee_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(HrEmployeeContract::class, 'employee_id');
    }

    /** Kontrak ACTIVE terbaru (berdasarkan tanggal mulai). */
    public function activeContract(): HasOne
    {
        return $this->hasOne(HrEmployeeContract::class, 'employee_id')
            ->where('status', 'ACTIVE')->orderByDesc('start_date')->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(HrEmployeeDocument::class, 'employee_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(HrEmployeeHistory::class, 'employee_id');
    }

    public function offboardings(): HasMany
    {
        return $this->hasMany(HrOffboarding::class, 'employee_id');
    }

    /** Masa kerja, mis. "2 tahun 3 bulan" (dari joined_at s/d resigned_at atau hari ini). */
    public function getTenureLabelAttribute(): ?string
    {
        if (!$this->joined_at) return null;
        $end  = $this->resigned_at && $this->resigned_at->lt(today()) ? $this->resigned_at : today();
        $diff = $this->joined_at->diff($end);
        $parts = [];
        if ($diff->y) $parts[] = $diff->y . ' tahun';
        if ($diff->m) $parts[] = $diff->m . ' bulan';
        return $parts ? implode(' ', $parts) : ($diff->d . ' hari');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Wajib absen saat ini: tidak dibebaskan admin, akun user aktif, role termasuk role wajib absen. */
    public function scopeAttending($q)
    {
        $roles = \App\Services\AbsensiService::effectiveRoles();

        // Teknisi mitra (staf reseller) bukan karyawan ISP walau role-nya wajib absen.
        $mitraIds = \App\Models\User::teknisiMitraUserIds();

        return $q->where('is_active', true)
            ->when($mitraIds, fn ($w) => $w->whereNotIn('user_id', $mitraIds))
            ->whereHas('user', fn ($u) => $u->where('is_active', true)
            ->whereHas('roles', fn ($r) => $r->whereIn('name', $roles ?: ['__none__'])));
    }

    /** Nama role billing user (mis. "Teknisi, Helpdesk"). */
    public function getRoleLabelAttribute(): string
    {
        return $this->user?->roles->pluck('name')->implode(', ') ?: '-';
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->full_name)) ?: [];
        return strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
    }
}
