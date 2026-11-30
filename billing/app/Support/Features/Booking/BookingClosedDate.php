<?php

namespace App\Support\Features\Booking;

use Illuminate\Database\Eloquent\Model;

/** Tanggal tutup / libur jadwal pemasangan (tabel install_booking_closed_dates). zone_id null = semua area. */
class BookingClosedDate extends Model
{
    protected $connection = 'mysql';

    protected $table = 'install_booking_closed_dates';

    protected $fillable = ['date', 'zone_id', 'reason', 'created_by'];

    protected $casts = [
        'date'    => 'date',
        'zone_id' => 'integer',
    ];

    public function areaLabel(): string
    {
        return $this->zone_id ? (InstallBooking::zoneNames()[$this->zone_id] ?? ('Area #' . $this->zone_id)) : 'Semua area';
    }
}
