<?php

namespace App\Models;

use App\Support\Features\OwnerReport as OwnerReportFeature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arsip Laporan Owner Otomatis (per perusahaan — koneksi default, seperti tabel fitur lain).
 *
 * summary  = data ringkas hasil OwnerReport::build() (tanggal sebagai string ISO; lihat OwnerReport::hydrate()).
 * sent_to  = [{channel: 'wa'|'email', to, ok, error?}]
 * file_path = PDF di disk privat 'local' (owner-reports/{conn}/...), dilayani lewat controller.
 */
class OwnerReport extends Model
{
    protected $table = 'owner_reports';

    protected $fillable = [
        'period', 'period_start', 'period_end', 'file_path', 'summary', 'status', 'sent_to', 'error', 'created_by',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end'   => 'date',
        'summary'      => 'array',
        'sent_to'      => 'array',
    ];

    public const PERIODS = ['weekly' => 'Mingguan', 'monthly' => 'Bulanan'];

    public const STATUSES = [
        'generated' => 'Dibuat',
        'sent'      => 'Terkirim',
        'partial'   => 'Terkirim sebagian',
        'failed'    => 'Gagal',
    ];

    /** Label periode, mis. "16–22 November 2026" / "November 2026". */
    public function getPeriodLabelAttribute(): string
    {
        if (!$this->period_start || !$this->period_end) return '';
        return OwnerReportFeature::periodLabel((string) $this->period, $this->period_start, $this->period_end);
    }

    public function getPeriodTypeLabelAttribute(): string
    {
        return self::PERIODS[$this->period] ?? (string) $this->period;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
