<?php

namespace App\AppModules\Booking;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Booking\Booking;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Isi bersama modul "Jadwal Pemasangan" (admin: BookingModule, portal teknisi: TkBookingModule).
 * Daftar per hari: filter Tanggal (default hari ini), default tanpa booking dibatalkan. Kelas pemakai menyediakan
 * scopeBookings() (cakupan data) dan doneRoute() (route web "selesai" yang dipanggil lewat WebProxy).
 */
trait BookingModuleTrait
{
    abstract protected function scopeBookings(Builder $q, User $user): void;

    abstract protected function doneRoute(): string;

    public function query(User $user, Request $request): Builder
    {
        $q = Booking::query()->with(['assignee:id,name', 'installationRequest:id,name,address,whatsapp,maps_pin']);
        $this->scopeBookings($q, $user);

        $f = $request->query('f', []);
        $f = is_array($f) ? $f : [];
        $listing = $request->route('id') === null;
        if ($listing) {
            $date = (string) ($f['date'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = now()->toDateString();
            $q->whereDate('install_bookings.booking_date', $date);
            $status = (string) ($f['status'] ?? '');
            match ($status) {
                'active' => $q->whereIn('install_bookings.status', InstallBooking::ACTIVE),
                'done', 'no_show', 'cancelled' => $q->where('install_bookings.status', $status),
                'all'   => null,
                default => $q->where('install_bookings.status', '!=', 'cancelled'),
            };
        }
        return $q;
    }

    public function defaultSort(): array { return ['start_time', 'asc']; }

    public function sortable(): array
    {
        return ['start_time' => 'Jam', 'customer_name' => 'Nama', 'booking_date' => 'Tanggal'];
    }

    public function searchable(): array { return ['customer_name', 'customer_phone']; }

    public function filters(): array
    {
        return [
            // Dibaca di query() (default: hari ini, tanpa dibatalkan).
            Field::make('date', 'Tanggal')->type('date')->apply(fn () => null),
            Field::make('status', 'Status')->type('select')
                ->options(['active' => 'Belum dikunjungi', 'done' => 'Selesai', 'no_show' => 'Tidak hadir', 'cancelled' => 'Dibatalkan', 'all' => 'Semua'])
                ->apply(fn () => null),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $rows = (clone $q)->setEagerLoads([])->get(['install_bookings.id', 'install_bookings.status']);
        $open = $rows->whereIn('status', InstallBooking::ACTIVE)->count();
        return [
            ['label' => 'Jadwal', 'value' => $rows->count(), 'type' => 'number'],
            ['label' => 'Belum dikunjungi', 'value' => $open, 'type' => 'number', 'tone' => $open ? 'info' : 'neutral'],
        ];
    }

    public function row(Model $m): array
    {
        /** @var Booking $m */
        return [
            'id'       => $m->id,
            'title'    => $m->timeLabel() . ' · ' . ($m->customer_name ?: ($m->installationRequest?->name ?? '-')),
            'subtitle' => (string) ($m->installationRequest?->address ?? ''),
            'badge'    => ['label' => $m->statusLabel(), 'tone' => $m->statusTone()],
            'meta'     => $m->scheduleLabel() . ' · ' . $m->assigneeLabel(),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('time', 'Jam')->value(fn ($m) => $m->timeLabel()),
            Field::make('customer_name', 'Calon Pelanggan'),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('schedule', 'Jadwal')->value(fn ($m) => $m->scheduleLabel()),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
            Field::make('customer_name', 'Calon Pelanggan'),
            Field::make('customer_phone', 'WhatsApp')->type('phone'),
            Field::make('address', 'Alamat')->type('textarea')->value(fn ($m) => $m->installationRequest?->address),
            Field::make('maps', 'Titik Peta')->value(fn ($m) => $m->installationRequest?->maps_pin),
            Field::make('zone', 'Area')->value(fn ($m) => $m->zone_id ? (InstallBooking::zoneNames()[$m->zone_id] ?? null) : null),
            Field::make('assignee', 'Teknisi / Tim')->value(fn ($m) => $m->assigneeLabel()),
            Field::make('reschedule_count', 'Ubah Jadwal')->type('number'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('selesai', 'Selesai Dipasang')->route($this->doneRoute())->icon('fa-circle-check')->tone('success')
                ->visible(fn ($m) => $m && $m->isActive())
                ->confirm('Tandai pemasangan ini selesai?'),
        ];
    }
}
