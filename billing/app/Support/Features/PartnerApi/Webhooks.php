<?php

namespace App\Support\Features\PartnerApi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Webhook keluar mitra: antre (emit) → kirim (dispatch/deliver) dengan tanda tangan HMAC-SHA256 + retry backoff.
 *
 * Header yang dikirim:
 *   Content-Type: application/json
 *   X-Partner-Event: invoice.paid
 *   X-Partner-Delivery: <id pengiriman>
 *   X-Partner-Event-Id: <id event — sama untuk semua percobaan, pakai untuk dedup>
 *   X-Partner-Signature: t=<unix detik>,v1=<hex HMAC-SHA256(secret, "<t>.<body>")>
 * Sukses = HTTP 2xx. Selain itu dicoba lagi: 1, 5, 15, 60, 180, 360 menit … sampai partner_webhook_max_attempts,
 * lalu status failed (bisa dikirim ulang manual).
 */
class Webhooks
{
    public const BACKOFF_MINUTES = [1, 5, 15, 60, 180, 360, 720, 1440, 1440, 1440];
    public const SIGNATURE_HEADER = 'X-Partner-Signature';

    /** @var array<string,array{at:int,hooks:array}> */
    private static array $cache = [];

    public static function flushCache(): void
    {
        self::$cache = [];
    }

    public static function generateSecret(): string
    {
        return 'whsec_' . Str::random(40);
    }

    public static function sign(string $secret, string $body, int $timestamp): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /** Webhook aktif per koneksi (cache 60 detik per proses). @return array<int,array{id:int,events:array}> */
    private static function activeHooks(string $conn): array
    {
        $c = self::$cache[$conn] ?? null;
        if ($c && (time() - $c['at']) < 60) return $c['hooks'];
        $hooks = [];
        try {
            if (PartnerApi::ready($conn)) {
                foreach (DB::connection($conn)->table('partner_webhooks')->where('is_active', true)->get(['id', 'events']) as $r) {
                    $hooks[] = ['id' => (int) $r->id, 'events' => (array) (json_decode((string) $r->events, true) ?: [])];
                }
            }
        } catch (\Throwable) {
            $hooks = [];
        }
        self::$cache[$conn] = ['at' => time(), 'hooks' => $hooks];
        return $hooks;
    }

    /**
     * Antre event untuk semua webhook aktif yang berlangganan di koneksi $conn. No-op bila fitur mati.
     * $data boleh closure — baru dievaluasi bila ada webhook yang berlangganan (hemat query).
     * Tidak pernah melempar exception. Mengembalikan jumlah pengiriman yang diantre.
     */
    public static function emit(string $event, array|\Closure $data, string $conn): int
    {
        try {
            if (!PartnerApi::enabled() || !isset(PartnerApi::EVENTS[$event])) return 0;
            $targets = array_filter(self::activeHooks($conn), fn ($h) => in_array($event, $h['events'], true));
            if (!$targets) return 0;
            if ($data instanceof \Closure) $data = (array) $data();

            $eventId = (string) Str::uuid();
            $payload = json_encode([
                'id'         => $eventId,
                'event'      => $event,
                'created_at' => now()->toIso8601String(),
                'company'    => PartnerApi::companyCode($conn),
                'data'       => $data,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $now = now();
            $rows = [];
            foreach ($targets as $h) {
                $rows[] = [
                    'webhook_id' => $h['id'], 'event' => $event, 'event_id' => $eventId, 'payload' => $payload,
                    'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            DB::connection($conn)->table('partner_webhook_deliveries')->insert($rows);
            return count($rows);
        } catch (\Throwable $e) {
            Log::warning('[PartnerApi] gagal mengantre webhook ' . $event . ': ' . $e->getMessage());
            return 0;
        }
    }

    /** Kirim pengiriman yang jatuh tempo di satu koneksi. */
    public static function dispatch(string $conn, int $limit = 100, ?float $deadline = null): array
    {
        $out = ['sent' => 0, 'retry' => 0, 'failed' => 0];
        if (!PartnerApi::ready($conn)) return $out;
        $due = WebhookDelivery::on($conn)->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('next_attempt_at')->orderBy('id')->limit(max(1, $limit))->get();
        foreach ($due as $d) {
            if ($deadline !== null && microtime(true) > $deadline) break;
            // Klaim baris (cegah dua dispatcher mengirim baris yang sama).
            $claimed = DB::connection($conn)->table('partner_webhook_deliveries')
                ->where('id', $d->id)->where('status', 'pending')->where('attempts', $d->attempts)
                ->update(['attempts' => $d->attempts + 1, 'last_attempt_at' => now(), 'updated_at' => now()]);
            if (!$claimed) continue;
            $d->refresh();
            $r = self::deliver($d, false);
            $out[$r]++;
        }
        return $out;
    }

    /**
     * Kirim satu pengiriman sekarang. $countAttempt = true menambah percobaan (dispatcher sudah menambah saat klaim).
     * Mengembalikan 'sent' | 'retry' | 'failed'.
     */
    public static function deliver(WebhookDelivery $d, bool $countAttempt = true): string
    {
        $conn = $d->getConnectionName();
        if ($countAttempt) {
            $d->attempts = (int) $d->attempts + 1;
            $d->last_attempt_at = now();
        }
        $hook = Webhook::on($conn)->find($d->webhook_id);
        if (!$hook) {
            $d->fill(['status' => 'failed', 'error' => 'Webhook sudah dihapus.', 'next_attempt_at' => null])->save();
            return 'failed';
        }
        if (!$hook->is_active && $d->event !== 'ping') {
            $d->fill(['status' => 'failed', 'error' => 'Webhook nonaktif.', 'next_attempt_at' => null])->save();
            return 'failed';
        }

        $result = self::post($hook, $d);
        $d->response_status = $result['status'];
        $d->response_body = $result['body'];
        $d->duration_ms = $result['ms'];
        $d->error = $result['error'];

        $hook->last_delivery_at = now();
        $hook->last_status = $result['status'];
        if ($result['ok']) {
            $d->status = 'sent';
            $d->next_attempt_at = null;
            $hook->failure_count = 0;
            $d->save();
            $hook->save();
            return 'sent';
        }

        $hook->failure_count = (int) $hook->failure_count + 1;
        $hook->save();
        $max = max(1, (int) PartnerApi::setting('partner_webhook_max_attempts'));
        // URL diblokir SSRF / tes ping → tidak ada gunanya diulang otomatis.
        if ($result['permanent'] || $d->event === 'ping' || (int) $d->attempts >= $max) {
            $d->status = 'failed';
            $d->next_attempt_at = null;
            $d->save();
            return 'failed';
        }
        $minutes = self::BACKOFF_MINUTES[min(count(self::BACKOFF_MINUTES) - 1, max(0, (int) $d->attempts - 1))];
        $d->status = 'pending';
        $d->next_attempt_at = now()->addMinutes($minutes);
        $d->save();
        return 'retry';
    }

    /** @return array{ok:bool,status:?int,body:?string,ms:int,error:?string,permanent:bool} */
    private static function post(Webhook $hook, WebhookDelivery $d): array
    {
        $guard = UrlGuard::check((string) $hook->url);
        if (!$guard['ok']) {
            return ['ok' => false, 'status' => null, 'body' => null, 'ms' => 0, 'error' => mb_substr((string) $guard['error'], 0, 255), 'permanent' => true];
        }
        $secret = '';
        try {
            $secret = (string) $hook->secret;
        } catch (\Throwable) {
            return ['ok' => false, 'status' => null, 'body' => null, 'ms' => 0, 'error' => 'Secret webhook tidak bisa didekripsi (APP_KEY berubah?) — buat ulang secret.', 'permanent' => true];
        }

        $body = (string) $d->payload;
        $ts = time();
        $options = ['allow_redirects' => false];
        // Kunci koneksi ke IP yang sudah dicek (anti DNS rebinding). Host IP literal tidak perlu.
        if (!filter_var($guard['host'], FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
            $ip = $guard['ips'][0];
            $options['curl'] = [CURLOPT_RESOLVE => [$guard['host'] . ':' . $guard['port'] . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)]];
        }

        $started = microtime(true);
        try {
            $res = Http::timeout(max(2, (int) PartnerApi::setting('partner_webhook_timeout')))
                ->connectTimeout(5)
                ->withOptions($options)
                ->withHeaders([
                    'User-Agent'             => 'Billing-Webhook/1.0',
                    'X-Partner-Event'        => (string) $d->event,
                    'X-Partner-Event-Id'     => (string) $d->event_id,
                    'X-Partner-Delivery'     => (string) $d->id,
                    self::SIGNATURE_HEADER   => self::sign($secret, $body, $ts),
                ])
                ->withBody($body, 'application/json')
                ->post((string) $hook->url);
            $ms = (int) round((microtime(true) - $started) * 1000);
            $ok = $res->successful();
            return [
                'ok' => $ok, 'status' => $res->status(), 'body' => mb_substr((string) $res->body(), 0, 1000), 'ms' => $ms,
                'error' => $ok ? null : 'HTTP ' . $res->status(), 'permanent' => false,
            ];
        } catch (\Throwable $e) {
            $ms = (int) round((microtime(true) - $started) * 1000);
            return ['ok' => false, 'status' => null, 'body' => null, 'ms' => $ms, 'error' => mb_substr($e->getMessage(), 0, 255), 'permanent' => false];
        }
    }

    /** Tombol "Kirim Tes": event ping dikirim langsung (tanpa menunggu dispatcher), tidak diulang otomatis. */
    public static function sendTest(Webhook $hook): WebhookDelivery
    {
        $conn = $hook->getConnectionName();
        $eventId = (string) Str::uuid();
        $d = new WebhookDelivery();
        $d->setConnection($conn);
        $d->fill([
            'webhook_id' => $hook->id, 'event' => 'ping', 'event_id' => $eventId, 'status' => 'pending', 'attempts' => 0,
            'payload'    => json_encode([
                'id' => $eventId, 'event' => 'ping', 'created_at' => now()->toIso8601String(),
                'company' => PartnerApi::companyCode((string) $conn),
                'data' => ['message' => 'Tes webhook dari ' . (string) setting('company_name', config('app.name')), 'webhook_id' => (int) $hook->id],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $d->save();
        self::deliver($d, true);
        return $d->refresh();
    }

    /** Kirim ulang pengiriman (gagal/menunggu) sekarang juga. */
    public static function retry(WebhookDelivery $d): string
    {
        $d->status = 'pending';
        return self::deliver($d, true);
    }
}
