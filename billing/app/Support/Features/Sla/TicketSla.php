<?php

namespace App\Support\Features\Sla;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Batas waktu SLA yang sudah dihitung untuk satu tiket (tabel tickets). Koneksi = perusahaan tiket. */
class TicketSla extends Model
{
    protected $table = 'ticket_sla';

    protected $fillable = [
        'ticket_id', 'policy_id', 'response_due_at', 'resolve_due_at', 'response_warn_at', 'resolve_warn_at',
        'responded_at', 'resolved_at', 'response_breached', 'resolve_breached', 'paused_minutes',
        'escalation_level', 'last_escalated_at',
    ];

    protected $casts = [
        'response_due_at'   => 'datetime',
        'resolve_due_at'    => 'datetime',
        'response_warn_at'  => 'datetime',
        'resolve_warn_at'   => 'datetime',
        'responded_at'      => 'datetime',
        'resolved_at'       => 'datetime',
        'last_escalated_at' => 'datetime',
        'response_breached' => 'boolean',
        'resolve_breached'  => 'boolean',
        'paused_minutes'    => 'integer',
        'escalation_level'  => 'integer',
    ];

    public function ticket(): BelongsTo
    {
        // Ticket tidak dipin ke koneksi → Eloquent memakai koneksi baris SLA (A atau B).
        return $this->belongsTo(Ticket::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class, 'policy_id');
    }

    /** on_track | at_risk | breached | met | missed (dua terakhir = tiket sudah selesai). */
    public function state(): string
    {
        return Sla::stateOf($this);
    }
}
