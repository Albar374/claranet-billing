<?php

namespace App\Support\Features\Booking;

use App\Models\InstallationRequest;
use App\Services\Signup\SignupService;
use App\Services\WhatsappService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * BOOKING JADWAL PEMASANGAN — sisi pelanggan: pesan WhatsApp ke calon pelanggan.
 *
 *   BookingNotifier::dispatch('booked'|'rescheduled'|'cancelled', $booking)  — dipanggil InstallBooking setelah perubahan
 *   BookingNotifier::remindDue(bool $dry, ?callable $log): array             — pengingat H-1 (command booking:remind)
 *   BookingNotifier::info($booking): array                                   — ringkasan aman (tanggal, jam, label, status)
 *
 * Template di setting booking_wa_{booked,rescheduled,cancelled,reminder} (kosong = template bawaan),
 * saklar booking_wa_enabled (default 1) + whatsapp_enabled; semua mati bila booking_enabled = 0.
 * Tidak pernah melempar exception. Pengingat idempoten per (booking, tanggal+slot) lewat tabel install_booking_notices
 * (di koneksi data booking = DB A, lihat InstallBooking::conn()).
 */
class BookingNotifier
{
    public const EVENTS = ['booked', 'rescheduled', 'cancelled', 'reminder'];

    public const NOTICE_TABLE = 'install_booking_notices';

    /** Tipe notifikasi WA (Saluran Notifikasi) — channel yang dimatikan admin → tidak dikirim. */
    public const WA_TYPE = 'installation_booking';

    public const DEFAULT_TEMPLATES = [
        'booked' => "Halo {nama},\n\nJadwal pemasangan internet Anda di {nama_isp} sudah kami catat:\n📅 {jadwal}\n\nNomor request: {nomor_request}\nTeknisi kami akan menghubungi Anda sebelum datang.\n\nLihat, ubah, atau batalkan jadwal:\n{link_jadwal}",
        'rescheduled' => "Halo {nama},\n\nJadwal pemasangan Anda di {nama_isp} sudah diubah menjadi:\n📅 {jadwal}\n\nNomor request: {nomor_request}\nLihat / ubah jadwal: {link_jadwal}",
        'cancelled' => "Halo {nama},\n\nJadwal pemasangan Anda ({jadwal}) di {nama_isp} telah dibatalkan.\nAlasan: {alasan}\n\nPilih jadwal baru kapan saja lewat halaman status pendaftaran:\n{link_status}",
        'reminder' => "Halo {nama},\n\nPengingat: besok teknisi {nama_isp} dijadwalkan datang untuk pemasangan internet Anda.\n📅 {jadwal}\n\nMohon pastikan ada yang di rumah. Perlu ubah jadwal? {link_jadwal}",
    ];

    public const EVENT_LABELS = [
        'booked'      => 'Konfirmasi jadwal',
        'rescheduled' => 'Jadwal diubah',
        'cancelled'   => 'Jadwal dibatalkan',
        'reminder'    => 'Pengingat H-1',
    ];

    public const VARIABLES = ['nama', 'jadwal', 'tanggal', 'jam', 'nomor_request', 'paket', 'link_jadwal', 'link_status', 'alasan', 'nama_isp'];

    // ── Saklar & template ────────────────────────────────────────────────────

    public static function waEnabled(): bool
    {
        return (bool) setting('whatsapp_enabled') && (string) setting('booking_wa_enabled', '1') === '1';
    }

    public static function template(string $event): string
    {
        $t = trim((string) setting('booking_wa_' . $event, ''));
        return $t !== '' ? $t : (self::DEFAULT_TEMPLATES[$event] ?? '');
    }

    /** Jam paling awal (zona waktu aplikasi) pengingat H-1 dikirim (setting booking_remind_hour, default 9). */
    public static function remindHour(): int
    {
        $h = (int) setting('booking_remind_hour', 9);
        return ($h >= 0 && $h <= 23) ? $h : 9;
    }

    // ── Event dari engine ────────────────────────────────────────────────────

    /** Dipanggil InstallBooking setelah setiap perubahan. Tidak pernah melempar. */
    public static function dispatch(string $event, Booking $b): void
    {
        try {
            if (!in_array($event, ['booked', 'rescheduled', 'cancelled'], true)) return;
            if (!InstallBooking::enabled()) return;
            self::send($event, $b);
        } catch (\Throwable $e) {
            Log::warning("[Booking] notifikasi {$event} #{$b->id} gagal: " . $e->getMessage());
        }
    }

    /** Render + kirim WA satu event. True bila terkirim. */
    public static function send(string $event, Booking $b): bool
    {
        if (!self::waEnabled()) return false;
        $phone = self::info($b)['phone'];
        if ($phone === '') return false;
        $message = self::render($event, $b);
        if ($message === '') return false;

        try {
            return (bool) app(WhatsappService::class)->send($phone, $message, null, self::WA_TYPE);
        } catch (\Throwable $e) {
            Log::warning("[Booking] WA {$event} #{$b->id} gagal: " . $e->getMessage());
            return false;
        }
    }

    public static function render(string $event, Booking $b): string
    {
        $info = self::info($b);
        $req  = $info['request'];

        $linkJadwal = '';
        try {
            if (!empty($b->token)) $linkJadwal = InstallBooking::selfServiceUrl($b);
        } catch (\Throwable) {}
        $linkStatus = '';
        try {
            if ($req) $linkStatus = SignupService::trackUrl($req);
        } catch (\Throwable) {}

        $vars = [
            'nama'          => $info['name'] !== '' ? $info['name'] : 'Bapak/Ibu',
            'jadwal'        => $info['label'],
            'tanggal'       => $info['date_label'],
            'jam'           => $info['time_label'],
            'nomor_request' => $req ? '#' . $req->id : '#' . $b->installation_request_id,
            'paket'         => (string) ($req?->package?->name ?? '-'),
            'link_jadwal'   => $linkJadwal !== '' ? $linkJadwal : $linkStatus,
            'link_status'   => $linkStatus !== '' ? $linkStatus : $linkJadwal,
            'alasan'        => trim((string) $b->cancel_reason) !== '' ? (string) $b->cancel_reason : '-',
            'nama_isp'      => (string) setting('company_name', config('app.name')),
        ];

        $msg = self::template($event);
        foreach ($vars as $k => $v) $msg = str_replace('{' . $k . '}', (string) $v, $msg);
        return trim($msg);
    }

    // ── Pengingat H-1 ────────────────────────────────────────────────────────

    /**
     * Kirim pengingat untuk booking aktif (booked/rescheduled) yang jadwalnya BESOK, sekali per (booking, tanggal+slot);
     * dimulai jam booking_remind_hour. Mengembalikan hitungan.
     */
    public static function remindDue(bool $dry = false, ?callable $log = null, ?Carbon $now = null): array
    {
        $res = ['checked' => 0, 'sent' => 0, 'failed' => 0, 'duplicate' => 0, 'skipped' => 0];
        if (!InstallBooking::enabled()) return $res;
        if (!$dry && !self::waEnabled()) return $res;

        $now = $now ?: Carbon::now(config('app.timezone'));
        if ((int) $now->format('G') < self::remindHour()) return $res;
        $tomorrow = $now->copy()->addDay()->toDateString();

        try {
            $rows = Booking::query()
                ->whereIn('status', InstallBooking::ACTIVE)
                ->whereDate('booking_date', $tomorrow)
                ->orderBy('id')
                ->limit(1000)
                ->get();
        } catch (\Throwable $e) {
            $log && $log('Gagal membaca booking: ' . $e->getMessage());
            return $res;
        }

        foreach ($rows as $b) {
            $res['checked']++;
            $key = self::slotKey($b);
            if (self::noticeExists((int) $b->id, 'reminder', $key)) { $res['duplicate']++; continue; }
            $info = self::info($b);
            if ($info['phone'] === '') { $res['skipped']++; continue; }

            if ($dry) {
                $log && $log("[DRY] #{$b->id} {$info['label']} → {$info['phone']}");
                $res['sent']++;
                continue;
            }
            if (!self::claimNotice((int) $b->id, 'reminder', $key)) { $res['duplicate']++; continue; }

            $ok = self::send('reminder', $b);
            self::markNotice((int) $b->id, 'reminder', $key, $ok);
            $ok ? $res['sent']++ : $res['failed']++;
            $log && $log("#{$b->id} {$info['label']} → " . ($ok ? 'terkirim' : 'gagal'));
        }
        return $res;
    }

    /** "Y-m-d|slot_id" — jadwal baru setelah reschedule = kunci baru (pengingat dikirim lagi untuk jadwal baru). */
    public static function slotKey(Booking $b): string
    {
        $date = $b->booking_date ? $b->booking_date->toDateString() : '-';
        return substr($date . '|' . ($b->slot_id ?: $b->start_time), 0, 40);
    }

    private static function notices()
    {
        $conn = InstallBooking::conn();
        try {
            if (!Schema::connection($conn)->hasTable(self::NOTICE_TABLE)) return null;
        } catch (\Throwable) {
            return null;
        }
        return DB::connection($conn)->table(self::NOTICE_TABLE);
    }

    private static function noticeExists(int $bookingId, string $event, string $key): bool
    {
        try {
            $q = self::notices();
            return $q ? $q->where('booking_id', $bookingId)->where('event', $event)->where('slot_key', $key)->exists() : false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Klaim baris unik sebelum kirim → dua proses paralel tidak mengirim ganda. Tabel belum ada → tidak dikirim. */
    private static function claimNotice(int $bookingId, string $event, string $key): bool
    {
        try {
            $q = self::notices();
            if (!$q) return false;
            return $q->insertOrIgnore([
                'booking_id' => $bookingId,
                'event'      => $event,
                'slot_key'   => $key,
                'status'     => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function markNotice(int $bookingId, string $event, string $key, bool $ok): void
    {
        try {
            self::notices()?->where('booking_id', $bookingId)->where('event', $event)->where('slot_key', $key)
                ->update(['status' => $ok ? 'sent' : 'failed', 'sent_at' => $ok ? now() : null, 'updated_at' => now()]);
        } catch (\Throwable) {}
    }

    // ── Ringkasan booking ────────────────────────────────────────────────────

    /**
     * ['date'=>'Y-m-d','start','end','label'=>'Senin, 1 Des 2026 · 08:00–10:00','date_label','time_label','status',
     *  'status_label','reschedule_count','starts_at'=>?Carbon,'request'=>?InstallationRequest,'name','phone']
     */
    public static function info(Booking $b): array
    {
        $date  = $b->booking_date ? $b->booking_date->toDateString() : null;
        $start = $b->start_time ? substr((string) $b->start_time, 0, 5) : null;
        $end   = $b->end_time ? substr((string) $b->end_time, 0, 5) : null;

        $req = null;
        try {
            $req = $b->installationRequest;
            $req?->loadMissing('package');
        } catch (\Throwable) {
            $req = null;
        }

        return [
            'date'             => $date,
            'start'            => $start,
            'end'              => $end,
            'date_label'       => $date ? InstallBooking::dateLabel($date) : '-',
            'time_label'       => $start ? $start . ($end ? '–' . $end : '') : '',
            'label'            => $b->scheduleLabel(),
            'status'           => (string) $b->status,
            'status_label'     => $b->statusLabel(),
            'reschedule_count' => (int) $b->reschedule_count,
            'starts_at'        => $b->startsAt(),
            'request'          => $req,
            'name'             => (string) ($req?->name ?: $b->customer_name),
            'phone'            => (string) ($req?->whatsapp ?: $b->customer_phone),
        ];
    }

    /** Booking aktif terakhir untuk request, atau null. */
    public static function forRequest(InstallationRequest $r): ?Booking
    {
        try {
            return InstallBooking::activeFor($r);
        } catch (\Throwable) {
            return null;
        }
    }
}
