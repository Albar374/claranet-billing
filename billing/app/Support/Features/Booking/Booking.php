<?php

namespace App\Support\Features\Booking;

use App\Models\InstallationRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Booking jadwal pemasangan untuk satu request pemasangan (tabel install_bookings).
 * Status: booked | rescheduled | cancelled | done | no_show. Jam (start_time/end_time) disalin dari slot saat dipesan.
 * Dipin ke koneksi yang sama dengan InstallationRequest (DB A) agar admin A/B & halaman publik membaca data yang sama.
 */
class Booking extends Model
{
    protected $connection = 'mysql';

    protected $table = 'install_bookings';

    protected $fillable = [
        'installation_request_id', 'slot_id', 'booking_date', 'start_time', 'end_time', 'zone_id', 'status', 'token', 'source',
        'reschedule_count', 'assigned_user_id', 'assigned_role', 'customer_name', 'customer_phone', 'notes',
        'rescheduled_by', 'rescheduled_at', 'cancelled_by', 'cancel_reason', 'cancelled_at', 'done_at', 'done_by', 'no_show_at',
        'created_by',
    ];

    protected $casts = [
        'booking_date'     => 'date',
        'rescheduled_at'   => 'datetime',
        'cancelled_at'     => 'datetime',
        'done_at'          => 'datetime',
        'no_show_at'       => 'datetime',
        'reschedule_count' => 'integer',
        'slot_id'          => 'integer',
        'zone_id'          => 'integer',
        'assigned_user_id' => 'integer',
        'installation_request_id' => 'integer',
    ];

    protected $hidden = ['token'];

    public function installationRequest(): BelongsTo { return $this->belongsTo(InstallationRequest::class, 'installation_request_id'); }
    public function slot(): BelongsTo { return $this->belongsTo(BookingSlot::class, 'slot_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_user_id'); }
    public function doneByUser(): BelongsTo { return $this->belongsTo(User::class, 'done_by'); }

    public function isActive(): bool { return in_array($this->status, InstallBooking::ACTIVE, true); }

    /** Waktu mulai slot (zona waktu aplikasi). */
    public function startsAt(): ?Carbon
    {
        if (!$this->booking_date) return null;
        try {
            return Carbon::parse($this->booking_date->toDateString() . ' ' . ($this->start_time ?: '00:00'), config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    public function timeLabel(): string
    {
        return $this->start_time . '–' . $this->end_time;
    }

    /** "Senin, 1 Des 2026 · 08:00–10:00" */
    public function scheduleLabel(): string
    {
        return $this->booking_date ? InstallBooking::label($this->booking_date->toDateString(), (string) $this->start_time, (string) $this->end_time) : '-';
    }

    public function statusLabel(): string { return InstallBooking::STATUSES[$this->status] ?? (string) $this->status; }
    public function statusTone(): string { return InstallBooking::STATUS_TONE[$this->status] ?? 'neutral'; }
    public function sourceLabel(): string { return InstallBooking::SOURCES[$this->source] ?? (string) $this->source; }

    public function assigneeLabel(): string
    {
        if ($this->assigned_user_id) return $this->assignee?->name ?? ('User #' . $this->assigned_user_id);
        if ($this->assigned_role) return 'Tim ' . $this->assigned_role;
        return 'Belum ditugaskan';
    }
}
