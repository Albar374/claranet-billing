<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Booking\Booking;
use App\Support\Features\Booking\InstallBooking;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel Jadwal Pemasangan (route booking.export → izin booking.index lewat menu.access; nama *.export →
 * GuardNominalExport untuk akun bersensor nominal). Filter sama dengan kalender (view hari/minggu + date, area, teknisi,
 * status); rentang bebas lewat ?from=&to= (maks 366 hari) menggantikan rentang kalender. Data di DB booking
 * (InstallBooking::conn()), sama dengan halaman.
 */
class BookingExportController extends Controller
{
    public const MAX_ROWS = 50000;
    public const MAX_DAYS = 366;

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(Request $request): array
    {
        $parse = function ($v): ?Carbon {
            try {
                return $v ? Carbon::createFromFormat('Y-m-d', (string) $v)->startOfDay() : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $parse($request->input('from'));
        $to = $parse($request->input('to'));
        if ($from || $to) {
            $from ??= $to->copy();
            $to ??= $from->copy();
            if ($to->lt($from)) [$from, $to] = [$to, $from];
            if ($from->diffInDays($to) > self::MAX_DAYS) $to = $from->copy()->addDays(self::MAX_DAYS);
            return [$from, $to];
        }
        // Sama dengan BookingAdminController::index().
        $view = $request->input('view') === 'week' ? 'week' : 'day';
        $date = $parse($request->input('date', now()->toDateString())) ?? now()->startOfDay();
        return $view === 'week'
            ? [$date->copy()->startOfWeek(Carbon::MONDAY), $date->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()]
            : [$date->copy(), $date->copy()];
    }

    public function __invoke(Request $request)
    {
        if (!InstallBooking::ready()) {
            return redirect()->route('dashboard')->with('error', 'Tabel Jadwal Pemasangan belum ada. Jalankan php artisan migrate.');
        }
        @set_time_limit(300);
        [$from, $to] = self::range($request);
        $zoneId = (int) $request->input('zone_id') ?: null;
        $uid = (int) $request->input('user_id') ?: null;
        $status = (string) $request->input('status', '');

        $q = Booking::with(['assignee:id,name', 'doneByUser:id,name', 'installationRequest:id,name,address,whatsapp,status'])
            ->whereDate('booking_date', '>=', $from->toDateString())->whereDate('booking_date', '<=', $to->toDateString());
        if ($zoneId) $q->where('zone_id', $zoneId);
        if ($uid) $q->where('assigned_user_id', $uid);
        match ($status) {
            'active' => $q->whereIn('status', InstallBooking::ACTIVE),
            'done', 'no_show', 'cancelled' => $q->where('status', $status),
            ''      => $q->where('status', '!=', 'cancelled'),
            default => null, // 'all'
        };
        $zones = InstallBooking::zoneNames();
        $rows = $q->orderBy('booking_date')->orderBy('start_time')->orderBy('id')->limit(self::MAX_ROWS)->get()
            ->map(fn (Booking $b) => [
                $b->id, $b->booking_date, $b->start_time, $b->end_time, $b->statusLabel(), $b->sourceLabel(),
                $b->customer_name ?: $b->installationRequest?->name, $b->customer_phone ?: $b->installationRequest?->whatsapp,
                $b->installationRequest?->address, $b->zone_id ? ($zones[$b->zone_id] ?? ('#' . $b->zone_id)) : null, $b->assigneeLabel(),
                (int) $b->reschedule_count, $b->rescheduled_at, $b->rescheduled_by, $b->cancelled_at, $b->cancelled_by, $b->cancel_reason,
                $b->done_at, $b->doneByUser?->name, $b->no_show_at, $b->notes, $b->installation_request_id,
                $b->installationRequest?->status, $b->created_at,
            ]);

        return Excel::download(new RowsExport('Jadwal Pemasangan', [
            'ID', 'Tanggal', 'Jam Mulai', 'Jam Selesai', 'Status', 'Sumber', 'Pelanggan', 'No. WA', 'Alamat', 'Area',
            'Penanggung Jawab', 'Jumlah Ubah Jadwal', 'Diubah Pada', 'Diubah Oleh', 'Dibatalkan Pada', 'Dibatalkan Oleh',
            'Alasan Batal', 'Selesai Pada', 'Diselesaikan Oleh', 'Tidak Hadir Pada', 'Catatan', 'ID Request', 'Status Request', 'Dibuat',
        ], $rows), 'jadwal-pemasangan-' . now()->format('Ymd-His') . '.xlsx');
    }
}
