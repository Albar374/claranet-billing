<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Proses resign / offboarding karyawan: checklist, pengembalian aset, settlement akhir. */
class HrOffboarding extends Model
{
    protected $fillable = [
        'employee_id', 'type', 'notice_date', 'last_working_date', 'reason', 'status',
        'checklist', 'assets', 'settlement', 'created_by', 'completed_by', 'completed_at',
    ];

    protected $casts = [
        'notice_date'       => 'date',
        'last_working_date' => 'date',
        'checklist'         => 'array',
        'assets'            => 'array',
        'settlement'        => 'array',
        'completed_at'      => 'datetime',
    ];

    public const TYPES = [
        'RESIGN'        => 'Resign (mengundurkan diri)',
        'PHK'           => 'PHK',
        'KONTRAK_HABIS' => 'Kontrak Habis',
        'PENSIUN'       => 'Pensiun',
        'MENINGGAL'     => 'Meninggal Dunia',
        'LAINNYA'       => 'Lainnya',
    ];

    public const STATUSES = [
        'PROCESS'   => 'Diproses',
        'DONE'      => 'Selesai',
        'CANCELLED' => 'Dibatalkan',
    ];

    public const STATUS_BADGE = [
        'PROCESS'   => 'bg-amber-100 text-amber-700',
        'DONE'      => 'bg-green-100 text-green-700',
        'CANCELLED' => 'bg-gray-100 text-gray-600',
    ];

    /** Checklist default (key => label). Key "account" = Nonaktifkan akun login. */
    public const DEFAULT_CHECKLIST = [
        'handover'    => 'Serah terima pekerjaan',
        'assets'      => 'Pengembalian aset',
        'account'     => 'Nonaktifkan akun',
        'loan'        => 'Pelunasan kasbon',
        'last_salary' => 'Gaji terakhir',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600';
    }

    /** Persentase checklist + aset yang sudah selesai. */
    public function getProgressAttribute(): int
    {
        $items = collect($this->checklist ?? [])->map(fn ($c) => !empty($c['done']))
            ->merge(collect($this->assets ?? [])->map(fn ($a) => !empty($a['returned'])));

        return $items->count() ? (int) round($items->filter()->count() / $items->count() * 100) : 100;
    }
}
