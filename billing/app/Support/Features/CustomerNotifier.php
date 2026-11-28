<?php

namespace App\Support\Features;

use App\Models\CustomerNotification;
use App\Services\PushNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * NOTIFIKASI PELANGGAN (lonceng portal + aplikasi pelanggan).
 *
 * Satu pintu untuk membuat baris customer_notifications + (opsional) push FCM. Aplikasi pelanggan
 * baru TIDAK memakai Firebase: ia mengambil notifikasi dengan polling ke
 * GET /api/pelanggan/notifikasi/feed?after_id=N (CustomerAppApiController::notificationFeed).
 *
 * Saklar (setting, default '1'):
 *   customer_notif_enabled            — master; '0' = tidak ada notifikasi baru sama sekali
 *   customer_notif_<type>_enabled     — per tipe, mis. customer_notif_outage_started_enabled
 *   customer_notif_poll_minutes       — interval polling aplikasi (default 15, minimal 15)
 *
 * Cegah duplikat: tipe + target sama untuk pelanggan yang sama dalam DEDUP_MINUTES menit → dilewati
 * (target tanpa id → isi body juga harus sama agar dianggap duplikat).
 *
 * Target = layar aplikasi yang dibuka: {"screen": salah satu SCREENS, "id": int|null}.
 * Tidak pernah melempar exception — kegagalan dicatat di log dan mengembalikan null / 0.
 */
class CustomerNotifier
{
    public const DEDUP_MINUTES = 10;
    public const MIN_POLL_MINUTES = 15;

    public const SCREENS = ['invoice', 'ticket', 'wallet', 'boost', 'contract', 'outage', 'upgrade', 'announcement', 'notifications', 'chat', 'quality', 'prepaid', 'poin', 'fup'];

    /** @var array<string,bool> kolom target ada? per koneksi */
    private static array $targetCol = [];
    /** @var array<string,bool> tabel ada? per koneksi */
    private static array $ready = [];

    // ── Saklar ───────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return (string) setting('customer_notif_enabled', '1') !== '0';
    }

    public static function typeEnabled(string $type): bool
    {
        return self::enabled() && (string) setting('customer_notif_' . $type . '_enabled', '1') !== '0';
    }

    public static function pollMinutes(): int
    {
        return max(self::MIN_POLL_MINUTES, (int) setting('customer_notif_poll_minutes', self::MIN_POLL_MINUTES));
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!array_key_exists($conn, self::$ready)) {
            try {
                self::$ready[$conn] = Schema::connection($conn)->hasTable('customer_notifications');
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$ready[$conn];
    }

    public static function hasTargetColumn(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!array_key_exists($conn, self::$targetCol)) {
            try {
                self::$targetCol[$conn] = Schema::connection($conn)->hasColumn('customer_notifications', 'target');
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$targetCol[$conn];
    }

    /** Untuk tes / setelah migrasi berjalan di proses yang sama. */
    public static function flushCache(): void
    {
        self::$targetCol = [];
        self::$ready = [];
    }

    // ── Kirim ────────────────────────────────────────────────────────────────

    /**
     * Buat notifikasi untuk satu pelanggan (+ push FCM bila $push dan FCM dikonfigurasi).
     *
     * @param array $target ['screen' => ..., 'id' => ...]; kosong → diturunkan dari $type / $url.
     * @param string|null $conn koneksi DB pelanggan (null = koneksi default).
     * @param array $pushData data tambahan payload FCM (mis. invoice_number) — hanya untuk push.
     * @return CustomerNotification|null null bila mati / duplikat / gagal.
     */
    public static function send(
        int $customerId,
        string $type,
        string $title,
        string $body,
        ?string $url = null,
        array $target = [],
        bool $push = true,
        ?string $conn = null,
        array $pushData = [],
    ): ?CustomerNotification {
        $conn ??= DB::getDefaultConnection();
        try {
            if ($customerId <= 0 || !self::typeEnabled($type) || !self::ready($conn)) return null;

            $target = self::normalizeTarget($target) ?? self::deriveTarget($type, $url);
            $encoded = self::encodeTarget($target);
            $title = mb_substr($title, 0, 200);
            $body = mb_substr($body, 0, 500);
            $url = $url !== null ? mb_substr($url, 0, 300) : null;

            if (self::isDuplicate($conn, $customerId, $type, $encoded, $target, $body, $url)) return null;

            $n = new CustomerNotification();
            $n->setConnection($conn);
            $n->forceFill(['customer_id' => $customerId, 'type' => $type, 'title' => $title, 'body' => $body, 'url' => $url]);
            if (self::hasTargetColumn($conn)) $n->forceFill(['target' => $encoded]);
            $n->save();
        } catch (\Throwable $e) {
            Log::warning("[CustomerNotifier] gagal simpan {$type} cust={$customerId}: " . $e->getMessage());
            return null;
        }

        if ($push) {
            self::push($conn, [$customerId], $type, $title, $body, $url, $target, $pushData + ['notification_id' => $n->id]);
        }
        return $n;
    }

    /**
     * Notifikasi massal (mis. insiden gangguan) — insert per 500 baris, duplikat dilewati per pelanggan
     * (kecuali $dedup = false).
     *
     * @param iterable<int> $customerIds
     * @return int jumlah notifikasi yang dibuat
     */
    public static function sendMany(
        iterable $customerIds,
        string $type,
        string $title,
        string $body,
        ?string $url = null,
        array $target = [],
        bool $push = true,
        ?string $conn = null,
        bool $dedup = true,
    ): int {
        $conn ??= DB::getDefaultConnection();
        try {
            if (!self::typeEnabled($type) || !self::ready($conn)) return 0;
        } catch (\Throwable) {
            return 0;
        }

        $target = self::normalizeTarget($target) ?? self::deriveTarget($type, $url);
        $encoded = self::encodeTarget($target);
        $hasTarget = self::hasTargetColumn($conn);
        $title = mb_substr($title, 0, 200);
        $body = mb_substr($body, 0, 500);
        $url = $url !== null ? mb_substr($url, 0, 300) : null;

        $total = 0;
        $flush = function (array $ids) use ($conn, $type, $title, $body, $url, $target, $encoded, $hasTarget, $push, $dedup, &$total) {
            if (!$ids) return;
            try {
                if ($dedup) {
                    $dupes = self::dedupQuery($conn, $type, $encoded, $target, $body, $url)
                        ->whereIn('customer_id', $ids)->pluck('customer_id')->map(fn ($v) => (int) $v)->all();
                    $ids = array_values(array_diff($ids, $dupes));
                }
                if (!$ids) return;
                $now = now();
                $rows = array_map(fn ($id) => [
                    'customer_id' => $id, 'type' => $type, 'title' => $title, 'body' => $body, 'url' => $url,
                    'created_at' => $now, 'updated_at' => $now,
                ] + ($hasTarget ? ['target' => $encoded] : []), $ids);
                DB::connection($conn)->table('customer_notifications')->insert($rows);
                $total += count($rows);
                if ($push) self::push($conn, $ids, $type, $title, $body, $url, $target);
            } catch (\Throwable $e) {
                Log::warning("[CustomerNotifier] gagal kirim massal {$type}: " . $e->getMessage());
            }
        };

        $buf = [];
        foreach ($customerIds as $id) {
            $id = (int) $id;
            if ($id <= 0) continue;
            $buf[$id] = $id;
            if (count($buf) >= 500) {
                $flush(array_values($buf));
                $buf = [];
            }
        }
        $flush(array_values($buf));
        return $total;
    }

    // ── Target ───────────────────────────────────────────────────────────────

    /** Target eksplisit → bentuk baku, atau null bila tidak valid / kosong. */
    public static function normalizeTarget(array $target): ?array
    {
        $screen = (string) ($target['screen'] ?? '');
        if (!in_array($screen, self::SCREENS, true)) return null;
        $id = $target['id'] ?? null;
        $id = is_numeric($id) && (int) $id > 0 ? (int) $id : null;
        return ['screen' => $screen, 'id' => $id];
    }

    /** Turunkan target dari tipe (+ id dari URL bila ada) — dipakai untuk notifikasi lama tanpa kolom target. */
    public static function deriveTarget(string $type, ?string $url = null): array
    {
        $t = strtolower($type);
        $screen = match (true) {
            str_starts_with($t, 'invoice')                                    => 'invoice',
            str_starts_with($t, 'ticket'), $t === 'progress_added'            => 'ticket',
            str_starts_with($t, 'wallet')                                     => 'wallet',
            str_starts_with($t, 'boost')                                      => 'boost',
            str_starts_with($t, 'contract')                                   => 'contract',
            str_starts_with($t, 'outage'), str_starts_with($t, 'incident')    => 'outage',
            str_starts_with($t, 'package_change'), str_starts_with($t, 'hold'),
            str_starts_with($t, 'upgrade')                                    => 'upgrade',
            str_starts_with($t, 'announcement'), str_starts_with($t, 'promo'),
            str_starts_with($t, 'broadcast')                                  => 'announcement',
            str_starts_with($t, 'chat')                                       => 'chat',
            default                                                           => 'notifications',
        };

        $id = null;
        if ($url) {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $pattern = match ($screen) {
                'invoice' => '#/(?:invoices?|tagihan)/(\d+)(?:/|$)#i',
                'ticket'  => '#/(?:tickets?|tiket)/(\d+)(?:/|$)#i',
                'outage'  => '#/(?:insiden|incidents?|gangguan)/(\d+)(?:/|$)#i',
                default   => null,
            };
            if ($pattern && preg_match($pattern, $path, $m)) $id = (int) $m[1];
            if ($id === null && $screen === 'invoice') {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                if (isset($q['invoice_id']) && is_numeric($q['invoice_id'])) $id = (int) $q['invoice_id'];
            }
        }
        return ['screen' => $screen, 'id' => $id ?: null];
    }

    /** Target notifikasi tersimpan (kolom target, atau diturunkan dari type/url). */
    public static function targetFor(CustomerNotification $n): array
    {
        $raw = $n->getAttribute('target');
        if (is_string($raw) && $raw !== '') {
            $dec = json_decode($raw, true);
            if (is_array($dec) && ($t = self::normalizeTarget($dec))) return $t;
        }
        return self::deriveTarget((string) $n->type, $n->url);
    }

    private static function encodeTarget(array $target): string
    {
        return json_encode(['screen' => $target['screen'], 'id' => $target['id']], JSON_UNESCAPED_SLASHES);
    }

    // ── Internal ─────────────────────────────────────────────────────────────

    private static function dedupQuery(string $conn, string $type, string $encoded, array $target, string $body, ?string $url)
    {
        $q = DB::connection($conn)->table('customer_notifications')
            ->where('type', $type)
            ->where('created_at', '>=', now()->subMinutes(self::DEDUP_MINUTES));
        if (self::hasTargetColumn($conn)) {
            $q->where('target', $encoded);
        } elseif ($target['id'] !== null) {
            // Tanpa kolom target: id hanya bisa dikenali dari url → bandingkan url.
            $url === null ? $q->whereNull('url') : $q->where('url', $url);
        }
        // Target tanpa id (mis. layar saldo umum) → hanya duplikat bila isinya juga sama.
        if ($target['id'] === null) $q->where('body', $body);
        return $q;
    }

    private static function isDuplicate(string $conn, int $customerId, string $type, string $encoded, array $target, string $body, ?string $url): bool
    {
        return self::dedupQuery($conn, $type, $encoded, $target, $body, $url)->where('customer_id', $customerId)->exists();
    }

    /** Push FCM (opsional; aplikasi tanpa Firebase tetap mendapat notifikasi lewat feed). */
    private static function push(string $conn, array $customerIds, string $type, string $title, string $body, ?string $url, array $target, array $extra = []): void
    {
        try {
            $svc = app(PushNotificationService::class);
            if (!$svc->isEnabled()) return;
        } catch (\Throwable) {
            return;
        }

        $data = array_merge($extra, [
            'url'       => (string) ($url ?? ''),
            'screen'    => (string) $target['screen'],
            'target_id' => $target['id'] !== null ? (string) $target['id'] : '',
        ]);

        // Token FCM dibaca dari koneksi default → samakan dengan koneksi pelanggan.
        $original = DB::getDefaultConnection();
        try {
            if ($conn !== $original) DB::setDefaultConnection($conn);
            foreach ($customerIds as $id) {
                try {
                    $svc->notifyCustomer((int) $id, $title, $body, $data, $type);
                } catch (\Throwable $e) {
                    Log::info("[CustomerNotifier] FCM gagal cust={$id}: " . $e->getMessage());
                }
            }
        } finally {
            if ($conn !== $original) DB::setDefaultConnection($original);
        }
    }
}
