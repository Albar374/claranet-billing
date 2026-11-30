<?php

namespace App\Support\Features\Booking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Template slot mingguan jadwal pemasangan (tabel install_booking_slots): weekday 1=Senin … 7=Minggu, jam HH:MM, kuota per
 * tanggal. Cakupan: zone_id (area) / regional_id / umum (keduanya null). Penanggung jawab default: assigned_user_id / team_role.
 */
class BookingSlot extends Model
{
    protected $connection = 'mysql';

    protected $table = 'install_booking_slots';

    protected $fillable = [
        'weekday', 'start_time', 'end_time', 'quota', 'zone_id', 'regional_id', 'team_role', 'assigned_user_id', 'is_active', 'notes',
    ];

    protected $casts = [
        'weekday'          => 'integer',
        'quota'            => 'integer',
        'zone_id'          => 'integer',
        'regional_id'      => 'integer',
        'assigned_user_id' => 'integer',
        'is_active'        => 'boolean',
    ];

    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_user_id'); }

    public function weekdayLabel(): string { return InstallBooking::WEEKDAYS[$this->weekday] ?? (string) $this->weekday; }

    public function timeLabel(): string { return $this->start_time . '–' . $this->end_time; }

    public function areaLabel(): string
    {
        if ($this->zone_id) return 'Area: ' . (InstallBooking::zoneNames()[$this->zone_id] ?? ('#' . $this->zone_id));
        if ($this->regional_id) return 'Regional: ' . (InstallBooking::regionalNames()[$this->regional_id] ?? ('#' . $this->regional_id));
        return 'Semua area';
    }

    public function teamLabel(): string
    {
        if ($this->assigned_user_id) return $this->assignee?->name ?? ('User #' . $this->assigned_user_id);
        if ($this->team_role) return 'Tim ' . $this->team_role;
        return '-';
    }
}
