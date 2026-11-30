<?php

namespace App\AppModules\Booking;

use App\AppModules\Portal\PortalModule;
use App\Models\User;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Database\Eloquent\Builder;

/**
 * Portal teknisi → "Jadwal Pasang" (menu teknisi.booking.index): booking yang ditugaskan ke teknisi yang login
 * (InstallBooking::scopeAssigned — langsung atau ke tim/role-nya). Aksi Selesai → route web teknisi.booking.done.
 */
class TkBookingModule extends PortalModule
{
    use BookingModuleTrait;

    protected function portal(): string { return 'teknisi'; }

    public function key(): string { return 'tk-jadwal-pasang'; }
    public function title(): string { return 'Jadwal Pasang'; }
    public function icon(): string { return 'fa-calendar-plus'; }
    public function menuRoutes(): array { return ['teknisi.booking.index']; }

    public function canView(User $user): bool
    {
        return InstallBooking::enabled() && parent::canView($user);
    }

    protected function scopeBookings(Builder $q, User $user): void
    {
        InstallBooking::scopeAssigned($q, $user);
    }

    protected function doneRoute(): string { return 'teknisi.booking.done'; }
}
