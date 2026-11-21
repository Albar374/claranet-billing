<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Survei kepuasan pelanggan (CSAT per tiket / NPS periodik). Lihat App\Support\Features\Csat.
 * Tabel ada per DB perusahaan (mysql / mysql_b) — ikut koneksi tiket/pelanggan.
 */
class CustomerSurvey extends Model
{
    protected $table = 'customer_surveys';

    protected $fillable = [
        'kind', 'token', 'ticket_id', 'ticket_type', 'customer_id', 'prospect_id', 'reseller_id',
        'technician_ids', 'period', 'name', 'phone', 'sent_at', 'wa_sent', 'opened_at', 'responded_at',
        'expires_at', 'rating', 'aspect_speed', 'aspect_friendliness', 'aspect_quality', 'nps_score',
        'comment', 'followup_ticket_id',
    ];

    protected $casts = [
        'technician_ids' => 'array',
        'wa_sent'        => 'boolean',
        'sent_at'        => 'datetime',
        'opened_at'      => 'datetime',
        'responded_at'   => 'datetime',
        'expires_at'     => 'datetime',
    ];

    public function ticket()   { return $this->belongsTo(Ticket::class); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function reseller() { return $this->belongsTo(Reseller::class); }

    public function isNps(): bool       { return $this->kind === 'nps'; }
    public function isResponded(): bool { return $this->responded_at !== null; }
    public function isExpired(): bool   { return !$this->isResponded() && $this->expires_at && $this->expires_at->isPast(); }

    public function publicUrl(): string
    {
        return url('/survei/' . $this->token);
    }
}
