<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Integrasi WhatsApp Business Cloud API (Meta resmi).
 *
 *   Doc: https://developers.facebook.com/docs/whatsapp/cloud-api
 *
 * Konfigurasi disimpan di tabel `settings` (group 'wa_meta'):
 *  - wa_meta_phone_id     : Phone Number ID (numeric, dari dashboard Meta)
 *  - wa_meta_waba_id      : WhatsApp Business Account ID (numeric)
 *  - wa_meta_token        : Access Token (System User Token — long-lived recommended)
 *  - wa_meta_version      : Graph API version, default 'v22.0'
 *  - wa_meta_enabled      : '1' / '0'
 */
class WaMetaService
{
    public const DEFAULT_VERSION = 'v22.0';
    private const GRAPH = 'https://graph.facebook.com';

    /** Nilai efektif konfigurasi. */
    public static function config(): array
    {
        return [
            'phone_id' => (string) setting('wa_meta_phone_id', ''),
            'waba_id'  => (string) setting('wa_meta_waba_id', ''),
            'token'    => (string) setting('wa_meta_token', ''),
            'version'  => (string) (setting('wa_meta_version') ?: self::DEFAULT_VERSION),
            'enabled'  => (string) (setting('wa_meta_enabled', '0')) === '1',
        ];
    }

    /** Cek konfigurasi minimum: phone_id + token. */
    public static function isConfigured(): bool
    {
        $c = self::config();
        return $c['enabled'] && $c['phone_id'] !== '' && $c['token'] !== '';
    }

    /**
     * Normalisasi nomor: hapus 0/+/spasi/dash, paksa awalan 62 untuk nomor ID.
     * Meta API menerima format E.164 tanpa '+' (mis. 6281234567890).
     */
    public static function normalize(string $to): string
    {
        $n = preg_replace('/[^0-9]/', '', $to);
        if ($n === '') return '';
        if (str_starts_with($n, '0'))  $n = '62' . substr($n, 1);
        if (str_starts_with($n, '8'))  $n = '62' . $n;       // 8xxx → 628xxx
        return $n;
    }

    /**
     * Kirim pesan teks bebas. HANYA bekerja dalam jendela 24 jam setelah
     * customer mengirim pesan ke nomor bisnis. Di luar jendela itu wajib pakai
     * template (sendTemplate).
     */
    public function sendText(string $to, string $message): array
    {
        return $this->post([
            'messaging_product' => 'whatsapp',
            'to'                => self::normalize($to),
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => $message],
        ]);
    }

    /**
     * Kirim template (HSM). Untuk pesan pertama / di luar jendela 24 jam,
     * WAJIB pakai template yang sudah di-approve Meta.
     *
     * @param  string  $to        Nomor tujuan
     * @param  string  $template  Nama template (sudah approved)
     * @param  string  $language  Kode bahasa (mis. 'id', 'en', 'en_US')
     * @param  array   $bodyVars  Parameter posisional body, mis. ['Ragil', 'Rp 250.000']
     */
    public function sendTemplate(string $to, string $template, string $language = 'id', array $bodyVars = []): array
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'to'                => self::normalize($to),
            'type'              => 'template',
            'template'          => [
                'name'     => $template,
                'language' => ['code' => $language],
            ],
        ];

        if (!empty($bodyVars)) {
            $payload['template']['components'] = [[
                'type'       => 'body',
                'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], $bodyVars),
            ]];
        }

        return $this->post($payload);
    }

    /** Internal: POST ke /{phone_id}/messages. */
    private function post(array $payload): array
    {
        $cfg = self::config();
        if ($cfg['phone_id'] === '' || $cfg['token'] === '') {
            return ['ok' => false, 'error' => 'WhatsApp Business belum dikonfigurasi (phone_id / access token kosong).'];
        }

        $url = self::GRAPH . '/' . $cfg['version'] . '/' . $cfg['phone_id'] . '/messages';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $cfg['token'],
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($body === false) {
            Log::warning('[WaMeta] curl error: ' . $err);
            return ['ok' => false, 'error' => 'Gagal menghubungi Meta: ' . ($err ?: 'koneksi gagal')];
        }
        $json = json_decode((string) $body, true) ?: [];

        if ($code >= 400 || isset($json['error'])) {
            $msg = $json['error']['message'] ?? "HTTP {$code}";
            Log::warning('[WaMeta] send failed', ['code' => $code, 'error' => $json['error'] ?? $body]);
            return ['ok' => false, 'error' => $msg, 'http' => $code, 'response' => $json];
        }

        $mid = $json['messages'][0]['id'] ?? null;
        Log::info('[WaMeta] sent', ['message_id' => $mid, 'to' => $payload['to'] ?? '']);
        return ['ok' => true, 'message_id' => $mid, 'response' => $json];
    }

    /** Cek validitas token + akses ke phone_id. */
    public function ping(): array
    {
        $cfg = self::config();
        if ($cfg['phone_id'] === '' || $cfg['token'] === '') {
            return ['ok' => false, 'error' => 'Phone Number ID dan Access Token wajib diisi.'];
        }
        $url = self::GRAPH . '/' . $cfg['version'] . '/' . $cfg['phone_id'] . '?fields=verified_name,display_phone_number,quality_rating';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $cfg['token']],
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);

        if ($body === false) return ['ok' => false, 'error' => $err ?: 'koneksi gagal'];
        $json = json_decode((string) $body, true) ?: [];
        if ($code >= 400 || isset($json['error'])) {
            return ['ok' => false, 'error' => $json['error']['message'] ?? "HTTP {$code}"];
        }
        return ['ok' => true, 'info' => $json];
    }
}
