<?php

namespace App\Support;

use App\Models\NotificationChannel;
use App\Models\Reseller;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AppNotificationService;
use App\Services\WhatsappService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Notifikasi alur Teknisi Mitra (tiket milik reseller):
 *  - assigned()      → teknisi yang (baru) ditugaskan: in-app/aplikasi (StaffNotification,
 *                      dibaca bell portal teknisi & APK) + WhatsApp memakai template
 *                      reseller (Konfigurasi → Template WA: ticket_assigned / ticket_install_tech)
 *                      + Telegram bot reseller bila teknisi sudah menautkan Telegram-nya.
 *  - ticketUpdated() → reseller pemilik tiket saat teknisi mulai/menambah progress/menyelesaikan:
 *                      in-app ke user reseller (+ WhatsApp ke nomor reseller saat selesai).
 *
 * Tiket tanpa reseller_id (tiket ISP) diabaikan — perilaku teknisi ISP tidak berubah.
 * Setiap kirim dibungkus try/catch — notifikasi TIDAK BOLEH menggagalkan request.
 */
class ResellerTeknisiNotifier
{
    /**
     * Kirim notifikasi penugasan ke teknisi.
     *
     * @param int[] $techIds  ID user teknisi yang perlu dikabari (mis. hanya yang baru ditambahkan).
     */
    public static function assigned(Ticket $ticket, array $techIds, ?Reseller $reseller = null): void
    {
        $techIds = array_values(array_unique(array_filter(array_map('intval', $techIds))));
        if (empty($techIds)) return;

        $reseller ??= self::reseller($ticket);
        $isInstall = $ticket->type === 'pemasangan';
        $subject   = self::subjectName($ticket);
        $url       = self::teknisiUrl($ticket);

        // 1) In-app (bell portal teknisi + daftar notifikasi APK).
        try {
            $title = $isInstall ? 'Tugas Pemasangan Baru' : 'Tiket Gangguan Ditugaskan ke Anda';
            $body  = "Tiket {$ticket->ticket_number} untuk " . ($isInstall ? 'calon pelanggan ' : 'pelanggan ') . $subject
                . ($reseller ? " (mitra {$reseller->name})" : '') . '.';
            app(AppNotificationService::class)->notifyTechnicians($techIds, 'ticket_assigned', $title, $body, $url);
        } catch (\Throwable $e) {
            Log::warning('[Teknisi mitra] notif in-app penugasan gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }

        // 2) WhatsApp ke nomor teknisi.
        try {
            self::waTechnicians($ticket, $techIds, $reseller, $url);
        } catch (\Throwable $e) {
            Log::warning('[Teknisi mitra] WA penugasan gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }

        // 3) Telegram bot reseller ke teknisi yang sudah menautkan Telegram (tambahan WA).
        try {
            self::telegramTechnicians($ticket, $techIds, $reseller, $url);
        } catch (\Throwable $e) {
            Log::warning('[Teknisi mitra] Telegram penugasan gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }
    }

    /**
     * Kabari reseller bahwa teknisi meng-update tiketnya. Dipanggil dari sisi teknisi
     * (portal web / API aplikasi) setelah aksi berhasil.
     *
     * @param string      $event  'started' | 'on_the_way' | 'in_progress' | 'progress' | 'resolved' | 'closed' | lainnya
     * @param User|null   $actor  teknisi pelaku (default: user login)
     * @param string|null $note   catatan/progress singkat (opsional, dipotong 160 karakter)
     */
    public static function ticketUpdated(Ticket $ticket, string $event, ?User $actor = null, ?string $note = null): void
    {
        if (!$ticket->reseller_id) return;
        $reseller = self::reseller($ticket);
        if (!$reseller) return;

        $actor   ??= auth()->user();
        $who       = $actor?->name ?: 'Teknisi';
        $isInstall = $ticket->type === 'pemasangan';
        $kind      = $isInstall ? 'pemasangan' : 'gangguan';
        $subject   = self::subjectName($ticket);
        $no        = $ticket->ticket_number;

        [$title, $body] = match ($event) {
            'started', 'in_progress' => ['Tiket Mulai Dikerjakan', "{$who} mulai mengerjakan tiket {$kind} {$no} ({$subject})."],
            'on_the_way'             => ['Teknisi Dalam Perjalanan', "{$who} sedang menuju lokasi untuk tiket {$no} ({$subject})."],
            'resolved'               => ['Tiket Selesai Dikerjakan', "{$who} menandai tiket {$kind} {$no} ({$subject}) selesai. Silakan cek laporan & tutup tiket."],
            'closed'                 => ['Tiket Ditutup', "Tiket {$kind} {$no} ({$subject}) telah ditutup."],
            default                  => ['Update Progress ' . $no, "{$who} menambahkan update pada tiket {$kind} {$no} ({$subject})."],
        };
        if ($note !== null && trim($note) !== '') {
            $body .= ' "' . mb_strimwidth(trim($note), 0, 160, '…') . '"';
        }

        $url = self::resellerUrl($ticket);
        try {
            // Tipe khusus (tidak ada di pengaturan role notifikasi admin) → tidak ikut tersaring.
            app(AppNotificationService::class)->notifyReseller($reseller->id, $event === 'resolved' ? 'reseller_ticket_resolved' : 'reseller_ticket_progress', $title, $body, $url);
        } catch (\Throwable $e) {
            Log::warning('[Teknisi mitra] notif reseller gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }

        // WhatsApp ke reseller hanya untuk penyelesaian (hindari spam tiap progress).
        if ($event === 'resolved') {
            try {
                if (!setting('whatsapp_enabled', true)) return;
                $phone = self::normalizePhone($reseller->whatsapp ?: $reseller->phone);
                if ($phone === '') return;
                $msg = "Halo *{$reseller->name}*,\n\nTeknisi *{$who}* telah menyelesaikan tiket {$kind} *{$no}*"
                    . " untuk *{$subject}*.\n\nSilakan cek foto & laporan lalu tutup tiket di portal mitra:\n{$url}"
                    . "\n\n— " . setting('company_name', config('app.name'));
                app(WhatsappService::class)->send($phone, $msg);
            } catch (\Throwable $e) {
                Log::warning('[Teknisi mitra] WA reseller gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
            }
        }
    }

    /** URL tiket di portal teknisi (fallback '#'). */
    public static function teknisiUrl(Ticket $ticket): string
    {
        if (!Route::has('teknisi.tickets.show')) return '#';
        // Tiket Perusahaan B: bawa ?c=b supaya route-model binding di portal teknisi pakai DB B.
        $isB = false;
        try {
            $conn = $ticket->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
            $isB  = $conn === \App\Services\CompanyContext::CONNECTION_B;
        } catch (\Throwable) {}
        return route('teknisi.tickets.show', $isB ? [$ticket, 'c' => 'b'] : [$ticket]);
    }

    /** URL tiket di portal reseller sesuai jenisnya. */
    public static function resellerUrl(Ticket $ticket): string
    {
        if ($ticket->type === 'pemasangan' && Route::has('reseller.installation.show')) {
            return route('reseller.installation.show', $ticket);
        }
        return Route::has('reseller.tickets.show') ? route('reseller.tickets.show', $ticket) : '#';
    }

    // ── internal ────────────────────────────────────────────────────────────

    private static function waTechnicians(Ticket $ticket, array $techIds, ?Reseller $reseller, string $url): void
    {
        if (!setting('whatsapp_enabled', true)) return;

        $isInstall = $ticket->type === 'pemasangan';
        $channel   = $isInstall ? 'ticket_install' : 'ticket_complaint';
        $tplKey    = $isInstall ? 'ticket_install_tech' : 'ticket_assigned';

        $ticket->loadMissing(['customer.package', 'customer.zone', 'prospect.package', 'prospect.zone', 'complaintType', 'technicians']);

        $gateway = NotificationChannel::gatewayFor($channel);
        if (!$gateway) return; // channel dimatikan admin

        $wa = app(WhatsappService::class);

        // Qiscus wajib template terdaftar → pakai jalur template ISP yang sudah ada.
        if ($gateway->provider === 'qiscus') {
            $wa->sendTicketTechNotification($ticket, $techIds);
            return;
        }

        $template = self::resellerTemplate($reseller, $tplKey);
        if ($template === null) {
            $wa->sendTicketTechNotification($ticket, $techIds);
            return;
        }

        $vars = self::ticketVars($ticket, $reseller, $url);
        foreach ($ticket->technicians as $tech) {
            if (!in_array((int) $tech->id, $techIds, true)) continue;
            $phone = self::normalizePhone($tech->phone);
            if ($phone === '') continue;
            $v   = array_merge($vars, ['nama_teknisi' => $tech->name]);
            $msg = self::render($template, $v);
            $wa->send($phone, $msg, $gateway, $channel, $v);
        }
    }

    /**
     * Telegram ke teknisi tertaut (ResellerTelegram::notify cek bot aktif, teknisi_notif,
     * link chat & template Telegram reseller). Hanya tiket milik reseller.
     */
    private static function telegramTechnicians(Ticket $ticket, array $techIds, ?Reseller $reseller, string $url): void
    {
        if (!$reseller || !class_exists(\App\Services\ResellerTelegram::class)) return;
        if (!\App\Services\ResellerTelegram::isActive($reseller)) return;

        $tplKey = $ticket->type === 'pemasangan' ? 'ticket_install_tech' : 'ticket_assigned';
        $ticket->loadMissing(['customer.package', 'customer.zone', 'prospect.package', 'prospect.zone', 'complaintType', 'technicians']);

        $vars = self::ticketVars($ticket, $reseller, $url);
        foreach ($ticket->technicians as $tech) {
            if (!in_array((int) $tech->id, $techIds, true)) continue;
            try {
                \App\Services\ResellerTelegram::notify($reseller, 'teknisi', (int) $tech->id, $tplKey,
                    array_merge($vars, ['nama_teknisi' => $tech->name]));
            } catch (\Throwable $e) {
                Log::warning('[Teknisi mitra] Telegram teknisi gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id, 'user_id' => $tech->id]);
            }
        }
    }

    /** Template reseller (kustom) atau default dari ResellerPortalController::templateTypes(). */
    private static function resellerTemplate(?Reseller $reseller, string $key): ?string
    {
        $stored = (array) ($reseller?->whatsapp_templates ?? []);
        if (!empty($stored[$key]) && is_string($stored[$key])) return $stored[$key];

        try {
            $ctrl  = app(\App\Http\Controllers\ResellerPortalController::class);
            $types = (new \ReflectionMethod($ctrl, 'templateTypes'))->invoke($ctrl);
            return $types[$key]['default'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function ticketVars(Ticket $ticket, ?Reseller $reseller, string $url): array
    {
        $c = $ticket->customer;
        $p = $ticket->prospect;

        $priority = match ($ticket->priority) {
            'low' => 'Rendah', 'medium' => 'Normal', 'high' => 'Tinggi', 'critical' => 'KRITIS',
            default => (string) $ticket->priority,
        };
        $address = $c?->installation_address ?: $c?->address ?: $p?->installation_address ?: $p?->address ?: '-';
        $lat = $c?->latitude ?: $p?->latitude;
        $lng = $c?->longitude ?: $p?->longitude;

        return [
            'nomor_tiket'      => $ticket->ticket_number,
            'judul_gangguan'   => $ticket->title,
            'judul_tiket'      => $ticket->title,
            'jenis_gangguan'   => $ticket->complaintType?->name ?? '-',
            'prioritas'        => $priority,
            'deskripsi'        => $ticket->description ?: '-',
            'waktu_lapor'      => $ticket->created_at?->isoFormat('D MMM YYYY, HH:mm') ?? '-',
            'tanggal_pasang'   => $ticket->created_at?->isoFormat('D MMM YYYY') ?? '-',
            'nama_pelanggan'   => $c?->name ?? $p?->name ?? '-',
            'id_pelanggan'     => $c?->customer_id ?? $p?->suggested_customer_id ?? '-',
            'no_hp_pelanggan'  => $c?->whatsapp_number ?: ($c?->phone ?: ($p?->whatsapp ?: ($p?->phone ?: '-'))),
            'alamat_pelanggan' => $address,
            'alamat_pasang'    => $address,
            'zona'             => $c?->zone?->name ?? $p?->zone?->name ?? '-',
            'paket'            => $c?->package?->name ?? $p?->package?->name ?? '-',
            'pppoe_username'   => $c?->pppoe_username ?? $p?->pppoe_username ?? '-',
            'koordinat'        => ($lat && $lng) ? "{$lat},{$lng}" : '-',
            'link_maps'        => ($c?->maps_share_url ?? $p?->maps_share_url) ?: (($lat && $lng) ? "https://maps.google.com/?q={$lat},{$lng}" : '-'),
            'link_tiket'       => $url,
            'nama_reseller'    => $reseller?->name ?? setting('company_name', config('app.name')),
            'nama_isp'         => setting('company_name', config('app.name')),
        ];
    }

    private static function render(string $template, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) $map['{' . $k . '}'] = (string) $v;
        return strtr($template, $map);
    }

    private static function normalizePhone(?string $raw): string
    {
        $p = preg_replace('/\D+/', '', (string) $raw);
        if ($p === '' || strlen($p) < 8) return '';
        if (str_starts_with($p, '0')) $p = '62' . substr($p, 1);
        elseif (str_starts_with($p, '8')) $p = '62' . $p;
        return $p;
    }

    private static function reseller(Ticket $ticket): ?Reseller
    {
        if (!$ticket->reseller_id) return null;
        try {
            return $ticket->relationLoaded('reseller') ? $ticket->reseller : Reseller::find($ticket->reseller_id);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function subjectName(Ticket $ticket): string
    {
        return $ticket->customer?->name ?? $ticket->prospect?->name ?? '—';
    }
}
