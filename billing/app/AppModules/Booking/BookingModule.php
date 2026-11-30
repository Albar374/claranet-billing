<?php

namespace App\AppModules\Booking;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Database\Eloquent\Builder;

/**
 * Jadwal Pemasangan (menu web booking.index, admin): semua booking per hari. Aksi Selesai / Tidak Hadir → route web
 * booking.done.update / booking.no-show.update (butuh booking.index.edit). Tersembunyi saat fitur nonaktif.
 */
class BookingModule extends AppModule
{
    use BookingModuleTrait { actions as baseActions; }

    public function key(): string { return 'jadwal-pemasangan'; }
    public function title(): string { return 'Jadwal Pemasangan'; }
    public function icon(): string { return 'fa-calendar-plus'; }
    public function menuRoutes(): array { return ['booking.index']; }
    public function permission(): string { return InstallBooking::PERMISSION; }

    public function canView(User $user): bool
    {
        return InstallBooking::enabled() && parent::canView($user);
    }

    protected function scopeBookings(Builder $q, User $user): void
    {
        // Admin: semua booking (sama dengan halaman web /jadwal-pemasangan).
    }

    protected function doneRoute(): string { return 'booking.done.update'; }

    public function actions(): array
    {
        return array_merge($this->baseActions(), [
            Action::make('tidak-hadir', 'Tidak Hadir')->route('booking.no-show.update')->icon('fa-user-xmark')->tone('danger')
                ->visible(fn ($m) => $m && $m->isActive())
                ->fields([Field::make('note', 'Catatan')->type('textarea')->max(255)->placeholder('Opsional')])
                ->confirm('Tandai pelanggan tidak hadir / tidak di tempat?'),
        ]);
    }
}
