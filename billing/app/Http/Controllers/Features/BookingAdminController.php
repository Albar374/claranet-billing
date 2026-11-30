<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\InstallationRequest;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Booking\Booking;
use App\Support\Features\Booking\BookingClosedDate;
use App\Support\Features\Booking\BookingException;
use App\Support\Features\Booking\BookingSlot;
use App\Support\Features\Booking\InstallBooking;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

/**
 * Admin: Jadwal Pemasangan (Booking) — kalender hari/minggu, detail booking (tugaskan teknisi/tim, ubah jadwal, batalkan,
 * tandai selesai / tidak hadir), template slot mingguan, tanggal tutup, pengaturan, booking manual dari detail request.
 * Permission: booking.index (lihat); aksi tulis wajib booking.index.edit (menu.access untuk route *.store/update/destroy +
 * dicek ulang di sini).
 */
class BookingAdminController extends Controller
{
    private function canManage(): bool
    {
        return InstallBooking::canManage(auth()->user());
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Jadwal Pemasangan.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Jadwal Pemasangan belum ada. Jalankan php artisan migrate.');
    }

    private function settings(): array
    {
        return [
            'booking_enabled'              => (string) setting('booking_enabled', '0') === '1',
            'booking_lead_days'            => InstallBooking::leadDays(),
            'booking_window_days'          => InstallBooking::windowDays(),
            'booking_max_reschedule'       => InstallBooking::maxReschedule(),
            'booking_reschedule_min_hours' => InstallBooking::rescheduleMinHours(),
            'booking_zone_radius_m'        => InstallBooking::zoneRadius(),
            'booking_notify_technician'    => InstallBooking::notifyTechnician(),
        ];
    }

    private function technicians()
    {
        try {
            $users = User::withRoleScoped(User::TEKNISI_ROLE, ['id', 'name']);
        } catch (\Throwable) {
            $users = collect();
        }
        $used = Booking::whereNotNull('assigned_user_id')->whereIn('status', InstallBooking::ACTIVE)->distinct()->pluck('assigned_user_id')
            ->merge(BookingSlot::whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id'))
            ->map(fn ($v) => (int) $v)->unique()->diff($users->pluck('id')->map(fn ($v) => (int) $v))->values();
        if ($used->isNotEmpty()) {
            $users = $users->concat(User::whereIn('id', $used)->get(['id', 'name']));
        }
        return $users->sortBy('name')->values();
    }

    private function roleOptions(): array
    {
        try {
            return Role::on('mysql')->where('guard_name', 'web')->orderBy('name')->pluck('name')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function staffName(): string
    {
        return mb_substr('staf:' . (auth()->user()?->name ?? 'admin'), 0, 50);
    }

    /** "Y-m-d|slot_id" dari form → [date, slotId]. */
    private function parseChoice(?string $choice): ?array
    {
        if (!$choice || !preg_match('/^(\d{4}-\d{2}-\d{2})\|(\d+)$/', trim($choice), $m)) return null;
        return [$m[1], (int) $m[2]];
    }

    // ── Kalender ─────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        if (!InstallBooking::ready()) return $this->notReady();
        $view = $request->input('view') === 'week' ? 'week' : 'day';
        try {
            $date = Carbon::createFromFormat('Y-m-d', (string) $request->input('date', now()->toDateString()))->startOfDay();
        } catch (\Throwable) {
            $date = now()->startOfDay();
        }
        $zoneId = (int) $request->input('zone_id') ?: null;
        $uid = (int) $request->input('user_id') ?: null;
        $status = (string) $request->input('status', '');

        [$from, $to] = $view === 'week'
            ? [$date->copy()->startOfWeek(Carbon::MONDAY), $date->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()]
            : [$date->copy(), $date->copy()];

        $q = Booking::with(['assignee:id,name', 'installationRequest:id,name,address,whatsapp,status'])
            ->whereDate('booking_date', '>=', $from->toDateString())->whereDate('booking_date', '<=', $to->toDateString());
        if ($zoneId) $q->where('zone_id', $zoneId);
        if ($uid) $q->where('assigned_user_id', $uid);
        match ($status) {
            'active' => $q->whereIn('status', InstallBooking::ACTIVE),
            'done', 'no_show', 'cancelled' => $q->where('status', $status),
            ''      => $q->where('status', '!=', 'cancelled'),
            default => null, // 'all'
        };
        $bookings = $q->orderBy('booking_date')->orderBy('start_time')->orderBy('id')->limit(2000)->get();
        $byDate = $bookings->groupBy(fn ($b) => $b->booking_date->toDateString());

        $closed = BookingClosedDate::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->get()->groupBy(fn ($c) => $c->date->toDateString());
        $summary = InstallBooking::daySummary($date->toDateString());
        $zones = InstallBooking::zoneNames();
        $users = $this->technicians();
        $settings = $this->settings();
        $canManage = $this->canManage();
        $slotCount = BookingSlot::where('is_active', true)->count();

        return view('features.booking.admin.index', compact(
            'view', 'date', 'from', 'to', 'zoneId', 'uid', 'status', 'bookings', 'byDate', 'closed', 'summary', 'zones', 'users',
            'settings', 'canManage', 'slotCount'
        ));
    }

    // ── Detail & aksi ────────────────────────────────────────────────────────
    public function show(int $booking)
    {
        if (!InstallBooking::ready()) return $this->notReady();
        $b = Booking::with(['assignee:id,name', 'doneByUser:id,name', 'installationRequest.package', 'slot'])->find($booking);
        if (!$b) return redirect()->route('booking.index')->with('error', 'Jadwal pemasangan tidak ditemukan.');
        $canManage = $this->canManage();
        $choices = [];
        $users = collect();
        $roles = [];
        $load = [];
        if ($canManage && $b->isActive()) {
            $zone = $b->zone_id ? InstallBooking::resolveZone(null, null, $b->zone_id) : null;
            $choices = InstallBooking::slotsFor($zone, now(), InstallBooking::windowDays(), 0);
            $users = $this->technicians();
            $roles = $this->roleOptions();
            $load = Booking::whereDate('booking_date', $b->booking_date->toDateString())->whereIn('status', InstallBooking::ACTIVE)
                ->whereNotNull('assigned_user_id')->selectRaw('assigned_user_id, COUNT(*) as n')->groupBy('assigned_user_id')
                ->pluck('n', 'assigned_user_id')->map(fn ($v) => (int) $v)->all();
        }
        $history = Booking::where('installation_request_id', $b->installation_request_id)->whereKeyNot($b->id)->latest('id')->limit(10)->get();
        $selfUrl = InstallBooking::selfServiceUrl($b);
        $hasPublic = \Illuminate\Support\Facades\Route::has('booking.public.show');
        return view('features.booking.admin.show', compact('b', 'canManage', 'choices', 'users', 'roles', 'load', 'history', 'selfUrl', 'hasPublic'));
    }

    private function findOrBack(int $booking): ?Booking
    {
        return Booking::find($booking);
    }

    public function assign(Request $request, int $booking)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $data = $request->validate(['assigned_user_id' => 'nullable|integer', 'assigned_role' => 'nullable|string|max:100']);
        $b = $this->findOrBack($booking);
        if (!$b) return back()->with('error', 'Jadwal pemasangan tidak ditemukan.');
        $uid = (int) ($data['assigned_user_id'] ?? 0) ?: null;
        if ($uid && !User::whereKey($uid)->exists()) return back()->with('error', 'Teknisi tidak ditemukan.');
        try {
            InstallBooking::assign($b, $uid, $data['assigned_role'] ?? null);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Booking] user=' . auth()->id() . " tugaskan booking #{$b->id}");
        return back()->with('success', 'Penanggung jawab diperbarui: ' . $b->fresh()->assigneeLabel() . '.');
    }

    public function reschedule(Request $request, int $booking)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $request->validate(['slot' => 'required|string|max:40'], ['slot.required' => 'Pilih jadwal baru.']);
        $b = $this->findOrBack($booking);
        if (!$b) return back()->with('error', 'Jadwal pemasangan tidak ditemukan.');
        $choice = $this->parseChoice($request->input('slot'));
        if (!$choice) return back()->with('error', 'Pilihan jadwal tidak valid.');
        try {
            $b = InstallBooking::reschedule($b, $choice[0], $choice[1], $this->staffName());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Booking] user=' . auth()->id() . " ubah jadwal booking #{$b->id}");
        return back()->with('success', 'Jadwal diubah ke ' . $b->scheduleLabel() . '.');
    }

    public function cancel(Request $request, int $booking)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $data = $request->validate(['reason' => 'required|string|max:255'], ['reason.required' => 'Alasan pembatalan wajib diisi.']);
        $b = $this->findOrBack($booking);
        if (!$b) return back()->with('error', 'Jadwal pemasangan tidak ditemukan.');
        try {
            InstallBooking::cancel($b, $this->staffName(), (string) $data['reason']);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Booking] user=' . auth()->id() . " batalkan booking #{$b->id}");
        return back()->with('success', 'Jadwal pemasangan dibatalkan.');
    }

    public function done(int $booking)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $b = $this->findOrBack($booking);
        if (!$b) return back()->with('error', 'Jadwal pemasangan tidak ditemukan.');
        try {
            InstallBooking::markDone($b, auth()->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Jadwal ditandai selesai dipasang.');
    }

    public function noShow(Request $request, int $booking)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $data = $request->validate(['note' => 'nullable|string|max:255']);
        $b = $this->findOrBack($booking);
        if (!$b) return back()->with('error', 'Jadwal pemasangan tidak ditemukan.');
        try {
            InstallBooking::markNoShow($b, auth()->user(), $data['note'] ?? null);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Jadwal ditandai tidak hadir (pelanggan tidak di tempat).');
    }

    /** Booking manual dari halaman detail request pemasangan. */
    public function reserve(Request $request, int $installationRequest)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        if (!InstallBooking::enabled()) return back()->with('error', 'Fitur Jadwal Pemasangan sedang nonaktif.');
        $request->validate(['slot' => 'required|string|max:40'], ['slot.required' => 'Pilih slot jadwal.']);
        $req = InstallationRequest::find($installationRequest);
        if (!$req) return back()->with('error', 'Request pemasangan tidak ditemukan.');
        $choice = $this->parseChoice($request->input('slot'));
        if (!$choice) return back()->with('error', 'Pilihan jadwal tidak valid.');
        try {
            $b = InstallBooking::reserve($req, $choice[0], $choice[1], 'admin');
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Booking] user=' . auth()->id() . " booking manual #{$b->id} request #{$req->id}");
        return back()->with('success', 'Jadwal pemasangan dicatat: ' . $b->scheduleLabel() . '.');
    }

    // ── Slot, tanggal tutup, pengaturan ─────────────────────────────────────
    public function slots()
    {
        if (!InstallBooking::ready()) return $this->notReady();
        $slots = BookingSlot::with('assignee:id,name')->orderByDesc('is_active')->orderBy('weekday')->orderBy('start_time')->get();
        $closed = BookingClosedDate::whereDate('date', '>=', now()->subDays(7)->toDateString())->orderBy('date')->limit(200)->get();
        $zones = InstallBooking::zoneNames();
        $regionals = InstallBooking::regionalNames();
        $canManage = $this->canManage();
        $users = $canManage ? $this->technicians() : collect();
        $roles = $canManage ? $this->roleOptions() : [];
        $settings = $this->settings();
        $editSlot = null;
        if ($canManage && ($id = (int) request('edit'))) $editSlot = $slots->firstWhere('id', $id);
        return view('features.booking.admin.slots', compact('slots', 'closed', 'zones', 'regionals', 'canManage', 'users', 'roles', 'settings', 'editSlot'));
    }

    private function validateSlot(Request $request): array
    {
        return $request->validate([
            'weekday'          => 'required|array|min:1',
            'weekday.*'        => 'integer|between:1,7',
            'start_time'       => 'required|string|max:8',
            'end_time'         => 'required|string|max:8',
            'quota'            => 'required|integer|min:1|max:999',
            'zone_id'          => 'nullable|integer',
            'regional_id'      => 'nullable|integer',
            'team_role'        => 'nullable|string|max:100',
            'assigned_user_id' => 'nullable|integer',
            'is_active'        => 'nullable|boolean',
            'notes'            => 'nullable|string|max:255',
        ], ['weekday.required' => 'Pilih minimal satu hari.']);
    }

    public function storeSlot(Request $request)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $request->merge(['weekday' => (array) $request->input('weekday', [])]);
        $data = $this->validateSlot($request);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
        $n = 0;
        try {
            foreach (array_unique(array_map('intval', $data['weekday'])) as $wd) {
                InstallBooking::saveSlot(['weekday' => $wd] + $data);
                $n++;
            }
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Booking] user=' . auth()->id() . " tambah {$n} slot");
        return redirect()->route('booking.slots')->with('success', "{$n} slot jadwal ditambahkan.");
    }

    public function updateSlot(Request $request, int $slot)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $s = BookingSlot::find($slot);
        if (!$s) return redirect()->route('booking.slots')->with('error', 'Slot tidak ditemukan.');
        $request->merge(['weekday' => (array) $request->input('weekday', [])]);
        $data = $this->validateSlot($request);
        $data['is_active'] = $request->boolean('is_active');
        try {
            InstallBooking::saveSlot(['weekday' => (int) $data['weekday'][0]] + $data, $s);
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return redirect()->route('booking.slots')->with('success', 'Slot ' . $s->weekdayLabel() . ' ' . $s->timeLabel() . ' diperbarui. Booking yang sudah ada tidak berubah.');
    }

    public function destroySlot(int $slot)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $s = BookingSlot::find($slot);
        if (!$s) return back()->with('error', 'Slot tidak ditemukan.');
        $r = InstallBooking::deleteSlot($s);
        return redirect()->route('booking.slots')->with('success', $r === 'deleted'
            ? 'Slot dihapus.'
            : 'Slot sudah dipakai booking — dinonaktifkan (booking yang ada tetap berlaku).');
    }

    public function storeClosed(Request $request)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $data = $request->validate([
            'date'    => 'required|date',
            'date_to' => 'nullable|date|after_or_equal:date',
            'zone_id' => 'nullable|integer',
            'reason'  => 'nullable|string|max:150',
        ], ['date.required' => 'Tanggal tutup wajib diisi.']);
        $from = Carbon::parse($data['date'])->startOfDay();
        $to = !empty($data['date_to']) ? Carbon::parse($data['date_to'])->startOfDay() : $from->copy();
        if ($from->diffInDays($to) > 62) return back()->withInput()->with('error', 'Rentang tanggal tutup maksimal 62 hari.');
        $zoneId = (int) ($data['zone_id'] ?? 0) ?: null;
        $affected = 0;
        $n = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $c = InstallBooking::addClosedDate($d->toDateString(), $zoneId, $data['reason'] ?? null, auth()->user());
            $affected += InstallBooking::affectedByClosed($c);
            $n++;
        }
        $msg = "{$n} tanggal tutup disimpan.";
        if ($affected > 0) $msg .= " Perhatian: {$affected} booking aktif jatuh di tanggal tersebut — ubah jadwal atau batalkan dari kalender.";
        return redirect()->route('booking.slots')->with($affected > 0 ? 'warning' : 'success', $msg);
    }

    public function destroyClosed(int $closed)
    {
        $this->authorizeManage();
        if (!InstallBooking::ready()) return $this->notReady();
        $c = BookingClosedDate::find($closed);
        if (!$c) return back()->with('error', 'Tanggal tutup tidak ditemukan.');
        $c->delete();
        return redirect()->route('booking.slots')->with('success', 'Tanggal ' . InstallBooking::dateLabel($c->date->toDateString()) . ' dibuka kembali.');
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate([
            'booking_lead_days'            => 'nullable|integer|min:0|max:30',
            'booking_window_days'          => 'nullable|integer|min:1|max:' . InstallBooking::MAX_DAYS,
            'booking_max_reschedule'       => 'nullable|integer|min:0|max:10',
            'booking_reschedule_min_hours' => 'nullable|integer|min:0|max:168',
            'booking_zone_radius_m'        => 'nullable|integer|min:100|max:20000',
        ]);
        foreach ([
            'booking_enabled'           => 'Jadwal Pemasangan (booking slot) aktif',
            'booking_notify_technician' => 'Notifikasi teknisi saat jadwal pemasangan dibuat/diubah/dibatalkan',
        ] as $key => $label) {
            Setting::set($key, $request->boolean($key) ? '1' : '0', $label, 'boolean', 'booking');
        }
        foreach ([
            'booking_lead_days'            => ['Booking online paling cepat H+N', 1, 0, 30],
            'booking_window_days'          => ['Slot ditawarkan N hari ke depan', 14, 1, InstallBooking::MAX_DAYS],
            'booking_max_reschedule'       => ['Maksimal ubah jadwal oleh pelanggan', 2, 0, 10],
            'booking_reschedule_min_hours' => ['Ubah jadwal ditolak bila kurang dari N jam sebelum kunjungan', 12, 0, 168],
            'booking_zone_radius_m'        => ['Radius ODP terdekat untuk menentukan area (meter)', 1500, 100, 20000],
        ] as $key => [$label, $def, $min, $max]) {
            Setting::set($key, (string) max($min, min($max, (int) $request->input($key, $def))), $label, 'number', 'booking');
        }
        return back()->with('success', 'Pengaturan Jadwal Pemasangan disimpan.');
    }
}
