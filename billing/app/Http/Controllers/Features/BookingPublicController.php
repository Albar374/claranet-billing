<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\InstallationRequest;
use App\Services\Signup\SignupService;
use App\Support\Features\Booking\BookingException;
use App\Support\Features\Booking\BookingNotifier;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * BOOKING JADWAL PEMASANGAN — sisi pelanggan (tanpa login).
 *  GET  /jadwal-pasang/slot?lat=&lng=         slot tersedia (JSON) untuk form /daftar
 *  GET  /jadwal-pasang/pilih/{track}          pilih jadwal untuk pendaftaran yang belum punya jadwal
 *  POST /jadwal-pasang/pilih/{track}
 *  GET  /jadwal-pasang/{token}                lihat jadwal (self-service)
 *  POST /jadwal-pasang/{token}/ubah           reschedule
 *  POST /jadwal-pasang/{token}/batal          batalkan
 * Semua 404 bila booking_enabled mati. Halaman hanya menampilkan data booking milik token itu
 * (nama disensor, tanpa alamat/nomor/koordinat).
 */
class BookingPublicController extends Controller
{
    public static function active(): bool
    {
        try {
            return class_exists(InstallBooking::class) && InstallBooking::enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    // ── JSON slot untuk form pendaftaran ─────────────────────────────────────

    public function slots(Request $request)
    {
        abort_unless(self::active() && SignupService::enabled(), 404);

        $v = Validator::make($request->all(), [
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'days' => [], 'message' => 'Tandai lokasi Anda di peta terlebih dahulu.'], 422);
        }
        $lat = (float) $request->input('lat');
        $lng = (float) $request->input('lng');

        if (self::coverageBlocks(SignupService::publicCoverage($lat, $lng)['status'] ?? null)) {
            return response()->json([
                'success' => true, 'days' => [],
                'message' => 'Area Anda belum terjangkau, jadwal pemasangan akan kami tawarkan setelah jaringan tersedia.',
            ]);
        }

        $days = self::group(self::offered($lat, $lng, null));
        return response()->json([
            'success' => true,
            'days'    => $days,
            'message' => $days ? null : 'Belum ada jadwal kosong dalam ' . InstallBooking::windowDays() . ' hari ke depan. Tim kami akan menghubungi Anda untuk menjadwalkan.',
        ]);
    }

    // ── Dipanggil OnlineSignupController::store setelah request dibuat ───────

    /** Kunci tambahan untuk respons JSON pendaftaran: booking / booking_url / booking_error. Tidak pernah melempar. */
    public static function signupBooking(Request $request, InstallationRequest $req): array
    {
        if (!self::active()) return [];
        $date = (string) $request->input('booking_date', '');
        $slot = (int) $request->input('booking_slot_id', 0);
        if ($date === '' || $slot <= 0) return [];

        $fail = 'Jadwal pemasangan belum tersimpan. Anda bisa memilih jadwal lewat link status pendaftaran.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return ['booking_error' => $fail];
        if (self::coverageBlocks($req->coverage_status)) {
            return ['booking_error' => 'Area Anda belum terjangkau, jadwal pemasangan akan kami atur setelah jaringan tersedia.'];
        }

        try {
            $pin = SignupService::parsePin($req->maps_pin);
            if (!self::isOffered($pin[0] ?? null, $pin[1] ?? null, null, $date, $slot)) {
                return ['booking_error' => 'Jadwal yang dipilih sudah tidak tersedia. Silakan pilih jadwal lain lewat link status pendaftaran.'];
            }
            $b = InstallBooking::reserve($req, $date, $slot, 'online');
            return [
                'booking'     => BookingNotifier::info($b)['label'],
                'booking_url' => InstallBooking::selfServiceUrl($b),
            ];
        } catch (BookingException $e) {
            return ['booking_error' => $e->getMessage() . ' Silakan pilih jadwal lain lewat link status pendaftaran.'];
        } catch (\Throwable $e) {
            Log::warning('[Booking] reservasi dari /daftar gagal: ' . $e->getMessage(), ['req_id' => $req->id]);
            return ['booking_error' => $fail];
        }
    }

    // ── Pilih jadwal untuk pendaftaran yang belum terjadwal ──────────────────

    public function pickForm(string $track)
    {
        $req = $this->requestByTrack($track);
        if ($b = BookingNotifier::forRequest($req)) {
            return redirect()->route('booking.public.show', $b->token);
        }
        if ($reason = self::pickBlocked($req)) {
            return redirect()->route('signup.status', $track)->with('error', $reason);
        }

        $pin = SignupService::parsePin($req->maps_pin);
        return view('features.booking.public.pick', [
            'req'        => $req,
            'track'      => $track,
            'maskedName' => SignupService::maskName($req->name),
            'days'       => self::group(self::offered($pin[0] ?? null, $pin[1] ?? null, null)),
        ]);
    }

    public function pick(Request $request, string $track)
    {
        $req = $this->requestByTrack($track);
        if ($b = BookingNotifier::forRequest($req)) {
            return redirect()->route('booking.public.show', $b->token)->with('error', 'Pendaftaran ini sudah punya jadwal pemasangan.');
        }
        if ($reason = self::pickBlocked($req)) {
            return redirect()->route('signup.status', $track)->with('error', $reason);
        }
        [$date, $slot] = $this->slotInput($request);

        $pin = SignupService::parsePin($req->maps_pin);
        if (!self::isOffered($pin[0] ?? null, $pin[1] ?? null, null, $date, $slot)) {
            return back()->with('error', 'Jadwal yang dipilih sudah tidak tersedia. Silakan pilih jadwal lain.');
        }
        try {
            $b = InstallBooking::reserve($req, $date, $slot, 'online');
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('booking.public.show', $b->token)->with('success', 'Jadwal pemasangan tersimpan. Konfirmasi kami kirim via WhatsApp.');
    }

    // ── Self-service per token booking ───────────────────────────────────────

    public function show(string $token)
    {
        $b    = $this->booking($token);
        $info = BookingNotifier::info($b);
        [$canChange, $changeNote] = self::changeState($b, $info);
        $canCancel = in_array($info['status'], ['booked', 'rescheduled'], true)
            && (!$info['starts_at'] || $info['starts_at']->isFuture());

        $days = [];
        if ($canChange) {
            $pin  = SignupService::parsePin($info['request']?->maps_pin);
            $days = self::group(self::offered($pin[0] ?? null, $pin[1] ?? null, self::zoneOf($b)),
                $info['date'], (int) $b->slot_id);
        }

        return view('features.booking.public.show', [
            'b'          => $b,
            'info'       => $info,
            'req'        => $info['request'],
            'maskedName' => SignupService::maskName($info['name']),
            'canChange'  => $canChange,
            'changeNote' => $changeNote,
            'canCancel'  => $canCancel,
            'days'       => $days,
            'statusUrl'  => $info['request'] ? SignupService::trackUrl($info['request']) : null,
        ]);
    }

    public function reschedule(Request $request, string $token)
    {
        $b    = $this->booking($token);
        $info = BookingNotifier::info($b);
        [$canChange, $note] = self::changeState($b, $info);
        if (!$canChange) return back()->with('error', $note ?: 'Jadwal ini tidak dapat diubah.');

        [$date, $slot] = $this->slotInput($request);
        $pin = SignupService::parsePin($info['request']?->maps_pin);
        if (!self::isOffered($pin[0] ?? null, $pin[1] ?? null, self::zoneOf($b), $date, $slot)) {
            return back()->with('error', 'Jadwal yang dipilih sudah tidak tersedia. Silakan pilih jadwal lain.');
        }
        try {
            InstallBooking::reschedule($b, $date, $slot, 'customer');
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('booking.public.show', $token)->with('success', 'Jadwal pemasangan berhasil diubah.');
    }

    public function cancel(Request $request, string $token)
    {
        $b    = $this->booking($token);
        $info = BookingNotifier::info($b);
        if (!in_array($info['status'], ['booked', 'rescheduled'], true)) {
            return back()->with('error', 'Jadwal ini sudah tidak aktif.');
        }
        $data = $request->validate([
            'reason'  => 'nullable|string|max:255',
            'confirm' => 'accepted',
        ], ['confirm.accepted' => 'Centang konfirmasi pembatalan terlebih dahulu.']);

        try {
            InstallBooking::cancel($b, 'customer', trim((string) ($data['reason'] ?? '')) ?: null);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('booking.public.show', $token)->with('success', 'Jadwal pemasangan dibatalkan. Anda bisa memilih jadwal baru kapan saja.');
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function booking(string $token)
    {
        abort_unless(self::active(), 404);
        $b = InstallBooking::findByToken($token);
        abort_unless($b, 404);
        return $b;
    }

    private function requestByTrack(string $track): InstallationRequest
    {
        abort_unless(self::active() && SignupService::trackingReady(), 404);
        return InstallationRequest::with('package')->where('track_token', $track)->firstOrFail();
    }

    private function slotInput(Request $request): array
    {
        $data = $request->validate([
            'booking_date'    => 'required|date_format:Y-m-d',
            'booking_slot_id' => 'required|integer|min:1',
        ], [
            'booking_date.required'    => 'Pilih tanggal & jam pemasangan.',
            'booking_slot_id.required' => 'Pilih tanggal & jam pemasangan.',
        ]);
        return [$data['booking_date'], (int) $data['booking_slot_id']];
    }

    /** Alasan request tidak bisa dijadwalkan sendiri (ditolak / sudah terpasang), atau null. */
    public static function pickBlocked(InstallationRequest $req): ?string
    {
        if ($req->status === 'rejected') return 'Pendaftaran ini tidak dapat dijadwalkan.';
        if (self::coverageBlocks($req->coverage_status)) return 'Area Anda belum terjangkau, jadwal pemasangan akan kami atur setelah jaringan tersedia.';
        try {
            if (SignupService::currentStage($req) === 'terpasang') return 'Internet Anda sudah terpasang.';
        } catch (\Throwable) {}
        return null;
    }

    /** Area "belum terjangkau" tidak ditawari jadwal (setting booking_require_coverage, default 1). */
    public static function coverageBlocks(?string $coverage): bool
    {
        return $coverage === 'belum' && (string) setting('booking_require_coverage', '1') === '1';
    }

    /** [bisaUbah, catatan] — batas jumlah reschedule & jarak minimal sebelum jadwal. */
    public static function changeState($b, array $info): array
    {
        if (!in_array($info['status'], ['booked', 'rescheduled'], true)) return [false, null];
        $max = InstallBooking::maxReschedule();
        if ($max <= 0) return [false, 'Jadwal tidak dapat diubah sendiri. Hubungi kami bila berhalangan.'];
        if ($info['reschedule_count'] >= $max) {
            return [false, 'Jadwal sudah diubah ' . $info['reschedule_count'] . ' kali (batas maksimal). Hubungi kami bila perlu mengubah lagi.'];
        }
        $minHours = InstallBooking::rescheduleMinHours();
        if ($info['starts_at'] && Carbon::now(config('app.timezone'))->addHours($minHours)->greaterThan($info['starts_at'])) {
            return [false, "Jadwal tidak dapat diubah kurang dari {$minHours} jam sebelum pemasangan. Hubungi kami bila berhalangan."];
        }
        return [true, 'Sisa kesempatan ubah jadwal: ' . ($max - $info['reschedule_count']) . ' kali.'];
    }

    private static function zoneOf($b): ?int
    {
        return $b->zone_id ? (int) $b->zone_id : null;
    }

    /** Slot dari engine yang masih bersisa (hanya kunci kontrak; tidak ada data pelanggan lain). */
    public static function offered(?float $lat, ?float $lng, ?int $zoneId): array
    {
        try {
            $rows = InstallBooking::availableSlots($lat, $lng, $zoneId, Carbon::now(config('app.timezone'))->startOfDay(), InstallBooking::windowDays());
        } catch (\Throwable $e) {
            Log::warning('[Booking] availableSlots gagal: ' . $e->getMessage());
            return [];
        }
        $out = [];
        foreach ((array) $rows as $r) {
            if ((int) ($r['remaining'] ?? 0) <= 0 || empty($r['date']) || empty($r['slot_id'])) continue;
            $out[] = [
                'date'      => (string) $r['date'],
                'slot_id'   => (int) $r['slot_id'],
                'start'     => (string) ($r['start'] ?? ''),
                'end'       => (string) ($r['end'] ?? ''),
                'label'     => (string) ($r['label'] ?? ''),
                'remaining' => (int) $r['remaining'],
            ];
        }
        return $out;
    }

    public static function isOffered(?float $lat, ?float $lng, ?int $zoneId, string $date, int $slotId): bool
    {
        foreach (self::offered($lat, $lng, $zoneId) as $s) {
            if ($s['date'] === $date && $s['slot_id'] === $slotId) return true;
        }
        return false;
    }

    /** Kelompokkan per tanggal → [['date','label','slots'=>[...]]]; slot saat ini ($curDate/$curSlot) ditandai & tidak bisa dipilih. */
    public static function group(array $slots, ?string $curDate = null, int $curSlot = 0): array
    {
        $days = [];
        foreach ($slots as $s) {
            $d = $s['date'];
            if (!isset($days[$d])) {
                try {
                    $label = Carbon::parse($d)->locale('id')->isoFormat('dddd, D MMM YYYY');
                } catch (\Throwable) {
                    $label = $d;
                }
                $days[$d] = ['date' => $d, 'label' => $label, 'slots' => []];
            }
            $s['current'] = $curDate === $d && $curSlot === $s['slot_id'];
            $s['time']    = $s['start'] !== '' ? $s['start'] . ($s['end'] !== '' ? '–' . $s['end'] : '') : $s['label'];
            $days[$d]['slots'][] = $s;
        }
        ksort($days);
        return array_values($days);
    }
}
