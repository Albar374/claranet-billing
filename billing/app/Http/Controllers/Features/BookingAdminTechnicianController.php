<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Booking\Booking;
use App\Support\Features\Booking\BookingException;
use App\Support\Features\Booking\InstallBooking;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Portal teknisi: Jadwal Pasang — booking pemasangan yang ditugaskan ke teknisi (langsung / tim role-nya) per hari,
 * tandai selesai. Middleware ['auth', 'portal:teknisi']. Disembunyikan saat fitur nonaktif.
 */
class BookingAdminTechnicianController extends Controller
{
    private function unavailable()
    {
        if (!InstallBooking::ready()) return redirect()->route('teknisi.dashboard')->with('error', 'Tabel Jadwal Pemasangan belum ada.');
        if (!InstallBooking::enabled()) return redirect()->route('teknisi.dashboard')->with('error', 'Fitur Jadwal Pemasangan sedang nonaktif.');
        return null;
    }

    public function index(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        try {
            $date = Carbon::createFromFormat('Y-m-d', (string) $request->input('date', now()->toDateString()))->startOfDay();
        } catch (\Throwable) {
            $date = now()->startOfDay();
        }
        $u = auth()->user();
        $q = Booking::with('installationRequest:id,name,address,whatsapp,maps_pin')
            ->whereDate('booking_date', $date->toDateString())->where('status', '!=', 'cancelled');
        InstallBooking::scopeAssigned($q, $u);
        $bookings = $q->orderBy('start_time')->orderBy('id')->get();

        $up = Booking::query()->whereIn('status', InstallBooking::ACTIVE)
            ->whereDate('booking_date', '>', $date->toDateString())
            ->whereDate('booking_date', '<=', $date->copy()->addDays(7)->toDateString());
        InstallBooking::scopeAssigned($up, $u);
        $upcoming = $up->selectRaw('booking_date, COUNT(*) as n')->groupBy('booking_date')->orderBy('booking_date')->get()
            ->mapWithKeys(fn ($r) => [Carbon::parse($r->booking_date)->toDateString() => (int) $r->n]);

        return view('features.booking.admin.teknisi', compact('date', 'bookings', 'upcoming'));
    }

    public function done(int $booking)
    {
        if ($r = $this->unavailable()) return $r;
        $b = Booking::find($booking);
        if (!$b || !InstallBooking::isAssigned(auth()->user(), $b)) {
            return back()->with('error', 'Jadwal pemasangan tidak ditemukan.');
        }
        try {
            InstallBooking::markDone($b, auth()->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Pemasangan ditandai selesai.');
    }
}
