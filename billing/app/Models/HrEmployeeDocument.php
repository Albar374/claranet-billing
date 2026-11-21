<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dokumen karyawan (KTP, NPWP, BPJS, ijazah, …). File di disk local (privat), diunduh lewat route ber-izin. */
class HrEmployeeDocument extends Model
{
    protected $fillable = [
        'employee_id', 'doc_type', 'doc_number', 'file_path', 'expires_at', 'notes', 'uploaded_by',
    ];

    protected $casts = [
        'expires_at' => 'date',
    ];

    public const TYPES = [
        'KTP'        => 'KTP',
        'NPWP'       => 'NPWP',
        'KK'         => 'Kartu Keluarga',
        'BPJS_KES'   => 'BPJS Kesehatan',
        'BPJS_TK'    => 'BPJS Ketenagakerjaan',
        'IJAZAH'     => 'Ijazah',
        'REKENING'   => 'Buku Rekening',
        'KONTRAK'    => 'Kontrak Kerja',
        'SERTIFIKAT' => 'Sertifikat',
        'LAINNYA'    => 'Lainnya',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->doc_type] ?? (string) $this->doc_type;
    }

    /** 'expired' | 'soon' (≤ 30 hari) | 'ok' | null (tanpa masa berlaku). */
    public function getExpiryStateAttribute(): ?string
    {
        if (!$this->expires_at) return null;
        if ($this->expires_at->lt(today())) return 'expired';
        return $this->expires_at->lte(today()->addDays(30)) ? 'soon' : 'ok';
    }
}
