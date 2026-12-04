<?php

namespace App\Support\Features\PartnerApi;

use App\Models\Setting;
use App\Services\CompanyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * WEBHOOK & API KEY MITRA — integrasi pihak ketiga (aplikasi akuntansi, CRM, payment aggregator, dsb.).
 *
 *  (a) API baca-saja REST di /api/partner/v1/* (customers, invoices, payments, tickets + buat tiket), autentikasi
 *      `Authorization: Bearer <kunci>`. Kunci per mitra per perusahaan (disimpan di DB perusahaan tempat dibuat:
 *      data yang terlihat = perusahaan itu saja), hanya hash SHA-256 yang disimpan, scope, kedaluwarsa, allowlist IP,
 *      batas permintaan per menit per kunci, log permintaan dengan retensi.
 *  (b) Webhook keluar: event invoice.created / invoice.paid / customer.created / customer.isolated /
 *      customer.reactivated / ticket.created / ticket.resolved dari observer Eloquent (PartnerEventObserver) →
 *      antrian partner_webhook_deliveries → partner:webhooks-dispatch (tiap menit) mengirim dengan tanda tangan
 *      HMAC-SHA256, retry dengan backoff, proteksi SSRF.
 *
 * Saklar: setting partner_api_enabled (default '0'). Saat mati: API menjawab 503, observer tidak mengantre apa pun,
 * dispatcher tidak mengirim, dokumentasi publik 404. Halaman admin tetap bisa dibuka untuk menyiapkan kunci/webhook.
 */
class PartnerApi
{
    public const PERMISSION = 'partner-api.index';
    public const PERMISSION_EDIT = 'partner-api.index.edit';

    public const KEY_PREFIX = 'mk_';

    /** Scope kunci API. `nominal.read` = sertakan field nominal (harga/tagihan/pembayaran) di respons. */
    public const SCOPES = [
        'customers.read' => 'Baca pelanggan',
        'invoices.read'  => 'Baca tagihan',
        'payments.read'  => 'Baca pembayaran',
        'tickets.read'   => 'Baca tiket',
        'tickets.create' => 'Buat tiket gangguan',
        'nominal.read'   => 'Sertakan nominal (harga, tagihan, pembayaran)',
    ];

    public const EVENTS = [
        'invoice.created'      => 'Tagihan dibuat',
        'invoice.paid'         => 'Tagihan lunas',
        'customer.created'     => 'Pelanggan baru',
        'customer.isolated'    => 'Pelanggan diisolir',
        'customer.reactivated' => 'Pelanggan dibuka kembali (lepas isolir)',
        'ticket.created'       => 'Tiket dibuat',
        'ticket.resolved'      => 'Tiket selesai',
    ];

    public const DEFAULTS = [
        'partner_api_enabled'            => '0',
        'partner_api_rate_limit'         => '60',
        'partner_api_log_days'           => '30',
        'partner_webhook_max_attempts'   => '6',
        'partner_webhook_timeout'        => '10',
        'partner_webhook_allow_private'  => '0',
        'partner_webhook_log_days'       => '30',
    ];

    /** @var array<string,bool> */
    private static array $ready = [];

    // ── Saklar & pengaturan ─────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('partner_api_enabled', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function setting(string $key): string
    {
        return (string) setting($key, self::DEFAULTS[$key] ?? '');
    }

    public static function settings(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $d) $out[$k] = self::setting($k);
        return $out;
    }

    public static function saveSettings(array $in): void
    {
        $bool = fn ($v) => in_array((string) $v, ['1', 'on', 'true'], true) ? '1' : '0';
        $int = fn ($v, int $min, int $max, int $def) => (string) max($min, min($max, is_numeric($v) ? (int) $v : $def));
        Setting::set('partner_api_enabled', $bool($in['partner_api_enabled'] ?? '0'), 'API & Webhook Mitra aktif', 'boolean', 'partner_api');
        Setting::set('partner_api_rate_limit', $int($in['partner_api_rate_limit'] ?? null, 1, 6000, 60), 'Batas default permintaan API mitra per menit per kunci', 'number', 'partner_api');
        Setting::set('partner_api_log_days', $int($in['partner_api_log_days'] ?? null, 1, 365, 30), 'Retensi log permintaan API mitra (hari)', 'number', 'partner_api');
        Setting::set('partner_webhook_max_attempts', $int($in['partner_webhook_max_attempts'] ?? null, 1, 10, 6), 'Maks. percobaan kirim webhook', 'number', 'partner_api');
        Setting::set('partner_webhook_timeout', $int($in['partner_webhook_timeout'] ?? null, 2, 30, 10), 'Timeout kirim webhook (detik)', 'number', 'partner_api');
        Setting::set('partner_webhook_allow_private', $bool($in['partner_webhook_allow_private'] ?? '0'), 'Izinkan webhook ke IP privat/lokal', 'boolean', 'partner_api');
        Setting::set('partner_webhook_log_days', $int($in['partner_webhook_log_days'] ?? null, 1, 365, 30), 'Retensi log pengiriman webhook (hari)', 'number', 'partner_api');
        Webhooks::flushCache();
    }

    public static function defaultRateLimit(): int
    {
        return max(1, (int) self::setting('partner_api_rate_limit'));
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('partner_api_keys') && $s->hasTable('partner_api_logs')
                && $s->hasTable('partner_webhooks') && $s->hasTable('partner_webhook_deliveries');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function flush(): void
    {
        self::$ready = [];
        Webhooks::flushCache();
    }

    /** Koneksi perusahaan yang siap (tabel ada). */
    public static function connections(): array
    {
        $conns = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        $out = [];
        foreach (array_unique($conns) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (self::ready($conn)) $out[] = $conn;
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** 'a' | 'b' — label perusahaan untuk payload. */
    public static function companyCode(string $conn): string
    {
        return $conn === CompanyContext::CONNECTION_B ? 'b' : 'a';
    }

    // ── Kunci API ───────────────────────────────────────────────────────────
    public static function hashKey(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function normalizeScopes(array $scopes): array
    {
        return array_values(array_intersect(array_keys(self::SCOPES), array_map('strval', $scopes)));
    }

    /**
     * Buat kunci baru di koneksi $conn. Mengembalikan [ApiKey, kunci-asli]; kunci asli hanya ada di nilai kembali ini.
     * @param array{name:string,scopes?:array,ip_allowlist?:?string,rate_limit?:int,expires_at?:mixed,note?:?string,created_by?:?int} $attrs
     */
    public static function createKey(array $attrs, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $plain = self::generatePlainKey();
        $key = new ApiKey();
        $key->setConnection($conn);
        $key->fill([
            'name'         => mb_substr(trim((string) ($attrs['name'] ?? 'Mitra')), 0, 120),
            'key_prefix'   => substr($plain, 0, 11),
            'key_hash'     => self::hashKey($plain),
            'scopes'       => self::normalizeScopes((array) ($attrs['scopes'] ?? [])),
            'ip_allowlist' => self::cleanAllowlist($attrs['ip_allowlist'] ?? null),
            'rate_limit'   => max(0, min(6000, (int) ($attrs['rate_limit'] ?? 0))),
            'expires_at'   => $attrs['expires_at'] ?? null,
            'is_active'    => (bool) ($attrs['is_active'] ?? true),
            'note'         => isset($attrs['note']) ? mb_substr(trim((string) $attrs['note']), 0, 255) : null,
            'created_by'   => $attrs['created_by'] ?? null,
        ]);
        $key->save();
        return [$key, $plain];
    }

    /** Ganti kunci (kunci lama langsung tidak berlaku). Mengembalikan kunci asli baru. */
    public static function rotateKey(ApiKey $key): string
    {
        $plain = self::generatePlainKey();
        $key->forceFill(['key_prefix' => substr($plain, 0, 11), 'key_hash' => self::hashKey($plain)])->save();
        return $plain;
    }

    public static function generatePlainKey(): string
    {
        return self::KEY_PREFIX . Str::random(40);
    }

    /** Hanya IP / CIDR yang valid, satu per baris. */
    public static function cleanAllowlist(?string $raw): ?string
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', (string) $raw) ?: [] as $item) {
            $item = trim($item);
            if ($item === '') continue;
            [$ip, $mask] = array_pad(explode('/', $item, 2), 2, null);
            if (!filter_var($ip, FILTER_VALIDATE_IP)) continue;
            if ($mask !== null) {
                $max = str_contains($ip, ':') ? 128 : 32;
                if (!ctype_digit($mask) || (int) $mask > $max) continue;
            }
            $out[] = $item;
        }
        $out = array_values(array_unique($out));
        return $out ? implode("\n", array_slice($out, 0, 50)) : null;
    }

    /**
     * Cari kunci (hash) di semua koneksi perusahaan. Mengembalikan [ApiKey, koneksi] atau null.
     * Urutan A lalu B; hash unik per tabel — tabrakan antar-DB praktis mustahil (40 karakter acak).
     */
    public static function findKey(string $plain): ?array
    {
        $plain = trim($plain);
        if ($plain === '' || strlen($plain) > 200) return null;
        $hash = self::hashKey($plain);
        foreach (self::connections() as $conn) {
            try {
                $key = ApiKey::on($conn)->where('key_hash', $hash)->first();
                if ($key && hash_equals((string) $key->key_hash, $hash)) return [$key, $conn];
            } catch (\Throwable) {
                continue;
            }
        }
        return null;
    }

    // ── Log permintaan ──────────────────────────────────────────────────────
    public static function log(string $conn, ?int $keyId, string $method, string $path, int $status, int $ms, ?string $ip): void
    {
        try {
            if (!self::ready($conn)) return;
            DB::connection($conn)->table('partner_api_logs')->insert([
                'key_id'      => $keyId,
                'method'      => mb_substr(strtoupper($method), 0, 10),
                'path'        => mb_substr($path, 0, 255),
                'status'      => max(0, min(999, $status)),
                'duration_ms' => max(0, $ms),
                'ip'          => $ip ? mb_substr($ip, 0, 45) : null,
                'created_at'  => now(),
            ]);
        } catch (\Throwable) {
            // log tidak boleh menggagalkan permintaan
        }
    }

    /** Pangkas log permintaan & pengiriman webhook lama (semua perusahaan). */
    public static function prune(?int $apiDays = null, ?int $webhookDays = null): array
    {
        $apiDays ??= max(1, (int) self::setting('partner_api_log_days'));
        $webhookDays ??= max(1, (int) self::setting('partner_webhook_log_days'));
        $out = ['logs' => 0, 'deliveries' => 0];
        foreach (self::connections() as $conn) {
            try {
                $out['logs'] += DB::connection($conn)->table('partner_api_logs')
                    ->where('created_at', '<', now()->subDays($apiDays))->delete();
                $out['deliveries'] += DB::connection($conn)->table('partner_webhook_deliveries')
                    ->whereIn('status', ['sent', 'failed'])
                    ->where('created_at', '<', now()->subDays($webhookDays))->delete();
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }
}
