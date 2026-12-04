<?php

namespace App\Support\Features\Sla;

use Illuminate\Database\Eloquent\Model;

/** Kebijakan SLA per jenis tiket × prioritas (lihat migration 2026_12_05_130000). Koneksi = perusahaan aktif. */
class SlaPolicy extends Model
{
    protected $table = 'sla_policies';

    protected $fillable = [
        'name', 'ticket_type', 'priority', 'response_hours', 'resolve_hours', 'business_hours',
        'warn_percent', 'l3_after_hours', 'l2_role', 'is_active',
    ];

    protected $casts = [
        'response_hours' => 'float',
        'resolve_hours'  => 'float',
        'l3_after_hours' => 'float',
        'warn_percent'   => 'integer',
        'business_hours' => 'boolean',
        'is_active'      => 'boolean',
    ];

    public function responseMinutes(): int { return max(1, (int) round($this->response_hours * 60)); }
    public function resolveMinutes(): int { return max(1, (int) round($this->resolve_hours * 60)); }
    public function l3AfterMinutes(): int { return max(0, (int) round($this->l3_after_hours * 60)); }
    public function warnPercent(): int { return max(1, min(99, (int) ($this->warn_percent ?: 75))); }

    public function typeLabel(): string
    {
        return $this->ticket_type ? (Sla::TICKET_TYPES[$this->ticket_type] ?? $this->ticket_type) : 'Semua jenis';
    }

    public function priorityLabel(): string
    {
        return $this->priority ? (Sla::PRIORITIES[$this->priority] ?? $this->priority) : 'Semua prioritas';
    }

    /** Skor kecocokan (semakin spesifik semakin tinggi): jenis = 2, prioritas = 1. */
    public function specificity(): int
    {
        return ($this->ticket_type ? 2 : 0) + ($this->priority ? 1 : 0);
    }
}
