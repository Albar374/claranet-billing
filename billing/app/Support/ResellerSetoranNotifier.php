<?php

namespace App\Support;

use App\Models\Reseller;
use App\Models\ResellerDeposit;
use App\Services\AppNotificationService;
use App\Services\WhatsappService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Notifikasi alur Setoran Mitra (mode reseller "Setoran ke ISP"):
 *  - submitted → admin (StaffNotification, tipe `setoran_request`)
 *  - approved / rejected → reseller (StaffNotification ke user reseller + WhatsApp via gateway default ISP)
 *  - reminder (dipakai `reseller:setoran-reminder`) → reseller (+ admin saat terlambat)
 *
 * Setiap kirim dibungkus try/catch — notifikasi TIDAK BOLEH menggagalkan request.
 */
class ResellerSetoranNotifier
{
    public static function submitted(ResellerDeposit $d): void
    {
        $r = self::reseller($d);
        if (!$r) return;

        self::admins(
            'setoran_request',
            'Setoran Mitra Baru',
            "Mitra {$r->name} mengirim setoran " . self::rp($d->amount) . ' untuk periode ' . self::periodLabel($d->period) . '. Mohon diverifikasi.',
            self::adminUrl(['status' => 'pending', 'reseller_id' => $r->id]),
            $r->id
        );

        // Notifikasi Grup (Telegram / grup WA) — event `setoran.submitted`.
        try {
            if (class_exists(\App\Services\GroupNotifier::class)) {
                $link = self::adminUrl(['status' => 'pending', 'reseller_id' => $r->id]);
                \App\Services\GroupNotifier::notify('setoran.submitted', [
                    'subject'     => $d,
                    'reseller_id' => (int) $r->id,
                    'vars'        => [
                        'mitra'   => (string) $r->name,
                        'periode' => self::periodLabel($d->period),
                        'jumlah'  => self::rp($d->amount),
                        'metode'  => method_exists($d, 'methodLabel') ? $d->methodLabel() : (string) $d->method,
                        'catatan' => trim((string) ($d->notes ?? '')) ?: '-',
                        'link'    => $link,
                    ],
                    'url'        => $link !== '#' ? $link : null,
                    'dedupe_key' => 'setoran:' . $d->id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[Setoran notif] grup gagal: ' . $e->getMessage(), ['deposit_id' => $d->id ?? null]);
        }
    }

    public static function approved(ResellerDeposit $d): void
    {
        $r = self::reseller($d);
        if (!$r) return;

        $period = self::periodLabel($d->period);
        $body = 'Setoran ' . self::rp($d->amount) . " periode {$period} telah diterima & disetujui.";
        self::toReseller($r, 'setoran_approved', 'Setoran Disetujui', $body);

        $outstanding = self::outstanding($r, (string) $d->period);
        $wa = "Halo {$r->name},\n\nSetoran Anda sebesar *" . self::rp($d->amount) . "* untuk periode *{$period}* telah kami terima dan disetujui."
            . ($outstanding !== null ? ($outstanding > 0
                ? "\nSisa kewajiban setoran periode ini: *" . self::rp($outstanding) . '*.'
                : "\nKewajiban setoran periode ini sudah *LUNAS*.") : '')
            . "\n\nTerima kasih.\n— " . self::company();
        self::wa($r, $wa);
    }

    public static function rejected(ResellerDeposit $d): void
    {
        $r = self::reseller($d);
        if (!$r) return;

        $period = self::periodLabel($d->period);
        $reason = trim((string) ($d->reject_reason ?? ''));
        $body = 'Setoran ' . self::rp($d->amount) . " periode {$period} ditolak." . ($reason !== '' ? " Alasan: {$reason}" : '');
        self::toReseller($r, 'setoran_rejected', 'Setoran Ditolak', $body);

        $wa = "Halo {$r->name},\n\nMohon maaf, setoran Anda sebesar *" . self::rp($d->amount) . "* untuk periode *{$period}* *DITOLAK*."
            . ($reason !== '' ? "\nAlasan: {$reason}" : '')
            . "\n\nSilakan kirim ulang setoran beserta bukti yang benar melalui portal mitra.\n— " . self::company();
        self::wa($r, $wa);
    }

    /**
     * Pengingat kewajiban setoran. $kind: 'due_soon' (H-3) | 'overdue' (hari H / lewat jatuh tempo).
     * $summary = ResellerSetoran::periodSummary().
     */
    public static function reminder(Reseller $r, array $summary, string $kind): void
    {
        $period  = (string) ($summary['label'] ?? self::periodLabel((string) ($summary['period'] ?? '')));
        $amount  = (int) ($summary['outstanding'] ?? 0);
        $due     = ($summary['due_date'] ?? null) instanceof Carbon ? $summary['due_date'] : null;
        $dueText = $due ? $due->locale('id')->isoFormat('D MMMM YYYY') : '-';
        $overdue = $kind === 'overdue';
        $isToday = $due && $due->isToday();

        $title = $overdue ? ($isToday ? 'Setoran Jatuh Tempo Hari Ini' : 'Setoran Terlambat') : 'Pengingat Setoran';
        $body  = "Sisa setoran periode {$period} " . self::rp($amount) . ($overdue
            ? ($isToday ? " jatuh tempo hari ini ({$dueText})." : " telah lewat jatuh tempo ({$dueText}).")
            : " jatuh tempo {$dueText}.");
        self::toReseller($r, $overdue ? 'setoran_overdue' : 'setoran_reminder', $title, $body);

        $wa = "Halo {$r->name},\n\n"
            . ($overdue
                ? ($isToday
                    ? "Kewajiban setoran periode *{$period}* sebesar *" . self::rp($amount) . "* jatuh tempo *hari ini* ({$dueText})."
                    : "Kewajiban setoran periode *{$period}* sebesar *" . self::rp($amount) . "* telah *melewati jatuh tempo* ({$dueText}).")
                : "Mengingatkan kewajiban setoran periode *{$period}* sebesar *" . self::rp($amount) . "* akan jatuh tempo pada *{$dueText}*.")
            . "\n\nSilakan lakukan setoran dan unggah buktinya melalui portal mitra. Abaikan pesan ini bila sudah menyetor.\n— " . self::company();
        self::wa($r, $wa);

        // Terlambat (lewat hari H) → admin juga diberi tahu.
        if ($overdue && !$isToday) {
            self::admins(
                'setoran_overdue',
                'Setoran Mitra Terlambat',
                "Mitra {$r->name} belum melunasi setoran periode {$period}: sisa " . self::rp($amount) . " (jatuh tempo {$dueText}).",
                self::adminUrl(['reseller_id' => $r->id]),
                $r->id
            );
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    private static function reseller(ResellerDeposit $d): ?Reseller
    {
        try {
            return $d->reseller ?? Reseller::find($d->reseller_id);
        } catch (\Throwable $e) {
            Log::warning('[Setoran notif] reseller tidak ditemukan: ' . $e->getMessage(), ['deposit_id' => $d->id ?? null]);
            return null;
        }
    }

    private static function admins(string $type, string $title, string $body, string $url, int $resellerId): void
    {
        try {
            $svc = app(AppNotificationService::class);
            if (method_exists($svc, 'notifyAdmins')) {
                $svc->notifyAdmins($type, $title, $body, $url, $resellerId);
            }
        } catch (\Throwable $e) {
            Log::warning("[Setoran notif] admin ({$type}) gagal: " . $e->getMessage());
        }
    }

    private static function toReseller(Reseller $r, string $type, string $title, string $body): void
    {
        try {
            app(AppNotificationService::class)->notifyReseller($r->id, $type, $title, $body, self::resellerUrl());
        } catch (\Throwable $e) {
            Log::warning("[Setoran notif] reseller ({$type}) gagal: " . $e->getMessage(), ['reseller_id' => $r->id]);
        }
    }

    private static function wa(Reseller $r, string $message): void
    {
        try {
            if (!setting('whatsapp_enabled', true)) return;
            $phone = preg_replace('/\D+/', '', (string) ($r->whatsapp ?: $r->phone));
            if ($phone === '' || strlen($phone) < 8) return;
            if (str_starts_with($phone, '0')) $phone = '62' . substr($phone, 1);
            app(WhatsappService::class)->send($phone, $message);
        } catch (\Throwable $e) {
            Log::warning('[Setoran notif] WA gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
        }
    }

    private static function outstanding(Reseller $r, string $period): ?int
    {
        try {
            if (!class_exists(ResellerSetoran::class) || !preg_match('/^\d{4}-\d{2}$/', $period)) return null;
            return (int) (ResellerSetoran::periodSummary($r, $period)['outstanding'] ?? 0);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function adminUrl(array $params = []): string
    {
        try {
            if (Route::has('kemitraan.setoran.index')) return route('kemitraan.setoran.index', $params);
            if (Route::has('kemitraan.dashboard')) return route('kemitraan.dashboard');
        } catch (\Throwable) {
        }
        return '#';
    }

    private static function resellerUrl(): string
    {
        try {
            if (Route::has('reseller.setoran')) return route('reseller.setoran');
        } catch (\Throwable) {
        }
        return '#';
    }

    public static function periodLabel(?string $period): string
    {
        try {
            if ($period && preg_match('/^\d{4}-\d{2}$/', $period)) {
                return Carbon::createFromFormat('Y-m-d', $period . '-01')->locale('id')->isoFormat('MMMM YYYY');
            }
        } catch (\Throwable) {
        }
        return (string) $period;
    }

    private static function rp($amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    private static function company(): string
    {
        try {
            return (string) (setting('company_name') ?: config('app.name'));
        } catch (\Throwable) {
            return (string) config('app.name');
        }
    }
}
