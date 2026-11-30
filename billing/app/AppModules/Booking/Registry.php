<?php

// Modul native grup JADWAL PEMASANGAN (booking slot pemasangan). Dibaca oleh App\AppModules\Registry.
// Admin = booking.index (semua booking per hari), teknisi = teknisi.booking.index (booking miliknya).
// Tersembunyi saat fitur nonaktif (InstallBooking::enabled).
use App\AppModules\Booking as B;

return [
    B\BookingModule::class,
    B\TkBookingModule::class,
];
