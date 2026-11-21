<?php

namespace App\Services;

use App\Models\Reseller;
use Illuminate\Support\Facades\Http;

/**
 * Sesi WhatsApp (Baileys, gateway lokal) milik masing-masing reseller/mitra.
 *
 * Tiap reseller punya sesi sendiri di gateway (`reseller-{id}`), terpisah dari
 * sesi "default" milik ISP. Semua pemanggilan gateway dibungkus try/catch —
 * gateway mati tidak pernah melempar exception, cukup status 'unreachable'.
 */
class ResellerWaSession
{
    private const PREFIX = 'reseller-';

    /** Session id reseller di gateway. Selalu berawalan "reseller-". */
    public static function sessionId(Reseller $r): string
    {
        $conn = $r->getConnectionName();
        if ($conn === null || $conn === '' || $conn === config('database.default')) {
            return self::PREFIX . $r->id;
        }
        return self::PREFIX . preg_replace('/[^a-z0-9]/', '', strtolower($conn)) . '-' . $r->id;
    }

    public static function isResellerSession(?string $sid): bool
    {
        return $sid !== null && str_starts_with($sid, self::PREFIX);
    }

    /** Pastikan sesi reseller sudah dibuat di gateway (409 = sudah ada, dianggap ok). */
    public static function ensure(Reseller $r): void
    {
        try {
            self::http(8)->post(self::url() . '/sessions', [
                'session_id' => self::sessionId($r),
                'name'       => 'Mitra ' . $r->name,
            ]);
        } catch (\Throwable) {
            // gateway tidak bisa diakses — abaikan
        }
    }

    /**
     * Status sesi reseller.
     *
     * @return array{status:string, phone:?string, label:string, connected:bool}
     */
    public static function status(Reseller $r): array
    {
        $sid = self::sessionId($r);
        try {
            $res = self::http(5)->get(self::url() . '/sessions');
            if ($res->failed()) {
                return self::payload('unreachable');
            }
            $found = null;
            foreach ((array) ($res->json('sessions') ?? []) as $s) {
                if (is_array($s) && ($s['id'] ?? null) === $sid) {
                    $found = $s;
                    break;
                }
            }
            if (!$found) {
                self::ensure($r);
                return self::payload('initializing');
            }
            return self::payload(self::normalize((string) ($found['status'] ?? '')), $found['phone'] ?? null);
        } catch (\Throwable) {
            return self::payload('unreachable');
        }
    }

    /** QR sesi reseller sebagai data URL (data:image/png;base64,...) atau null bila belum ada. */
    public static function qrDataUrl(Reseller $r): ?string
    {
        try {
            $res = self::http(5)->get(self::url() . '/sessions/' . self::sessionId($r) . '/qr');
            if ($res->failed()) return null;
            $qr = $res->json('qr');
            if (!is_string($qr) || $qr === '') return null;
            return str_starts_with($qr, 'data:') ? $qr : 'data:image/png;base64,' . $qr;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Logout nomor WA reseller dari gateway. */
    public static function logout(Reseller $r): bool
    {
        try {
            $res = self::http(8)->post(self::url() . '/sessions/' . self::sessionId($r) . '/logout');
            $ok  = $res->successful();
        } catch (\Throwable) {
            $ok = false;
        }
        // Hapus sesi + file auth agar scan berikutnya mendapat QR baru yang bersih.
        self::reset($r, false);
        return $ok;
    }

    /**
     * Hapus sesi reseller di gateway (beserta file auth), lalu opsional buat ulang.
     * Dipakai setelah logout / auth_failure (kredensial lama sudah tidak valid).
     */
    public static function reset(Reseller $r, bool $recreate = true): void
    {
        try {
            self::http(8)->delete(self::url() . '/sessions/' . self::sessionId($r));
        } catch (\Throwable) {
            // abaikan
        }
        if ($recreate) {
            self::ensure($r);
        }
    }

    public static function isConnected(Reseller $r): bool
    {
        return self::status($r)['connected'];
    }

    // ── Internal ────────────────────────────────────────────────────────────

    private static function url(): string
    {
        return rtrim((string) config('services.wa_gateway.url', 'http://localhost:3001'), '/');
    }

    private static function http(int $timeout)
    {
        return Http::withHeaders(['x-api-key' => (string) config('services.wa_gateway.key', '')])
            ->acceptJson()
            ->timeout($timeout);
    }

    private static function normalize(string $status): string
    {
        return match (true) {
            in_array($status, ['connected', 'authenticated', 'ready', 'open'], true) => 'connected',
            in_array($status, ['qr', 'qr_code'], true)                             => 'qr',
            in_array($status, ['initializing', 'loading', 'connecting', ''], true) => 'initializing',
            $status === 'auth_failure'                                             => 'auth_failure',
            default                                                                => 'disconnected',
        };
    }

    private static function payload(string $status, ?string $phone = null): array
    {
        $label = match ($status) {
            'connected'    => 'Tersambung dan siap kirim WA' . ($phone ? ' (' . $phone . ')' : ''),
            'qr'           => 'Menunggu scan QR dari WhatsApp',
            'initializing' => 'Sedang menyiapkan sesi WhatsApp...',
            'auth_failure' => 'Sesi WhatsApp keluar (logout). Scan QR ulang.',
            'unreachable'  => 'Gateway WhatsApp tidak bisa diakses',
            default        => 'Belum tersambung',
        };
        return [
            'status'    => $status,
            'phone'     => $status === 'connected' ? ($phone ?: null) : null,
            'label'     => $label,
            'connected' => $status === 'connected',
        ];
    }
}
