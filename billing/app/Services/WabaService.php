<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\WhatsappContact;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp Business Cloud API service.
 * Docs: https://developers.facebook.com/docs/whatsapp/cloud-api
 *
 * Outbound:  POST graph.facebook.com/{version}/{phone_number_id}/messages
 * Inbound:   webhook → handleIncoming() di WabaWebhookController
 */
class WabaService
{
    private string $apiVersion;
    private string $phoneNumberId;
    private string $accessToken;
    private string $appSecret;
    private string $verifyToken;

    public function __construct()
    {
        $this->reload();
    }

    public function reload(): void
    {
        $this->apiVersion    = (string) setting('waba_api_version', 'v18.0');
        $this->phoneNumberId = (string) setting('waba_phone_number_id', '');
        $this->accessToken   = (string) setting('waba_access_token', '');
        $this->appSecret     = (string) setting('waba_app_secret', '');
        $this->verifyToken   = (string) setting('waba_verify_token', '');
    }

    public function isEnabled(): bool
    {
        $this->reload();
        return (bool) setting('waba_enabled', false)
            && $this->phoneNumberId !== ''
            && $this->accessToken !== '';
    }

    public function verifyToken(): string
    {
        return $this->verifyToken;
    }

    public function appSecret(): string
    {
        return $this->appSecret;
    }

    /**
     * Verifikasi signature webhook dari Meta (X-Hub-Signature-256 header).
     * Format: "sha256=HEXDIGEST" — HMAC-SHA256 dari raw body pakai app_secret.
     */
    public function verifySignature(string $rawBody, ?string $headerSignature): bool
    {
        if ($this->appSecret === '' || empty($headerSignature)) return false;
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $this->appSecret);
        return hash_equals($expected, $headerSignature);
    }

    /**
     * Kirim text message ke nomor tujuan. Return wa_message_id atau null kalau gagal.
     */
    public function sendText(string $toNumber, string $text): ?array
    {
        $this->reload();
        if (!$this->isEnabled()) {
            throw new \RuntimeException('WhatsApp Business API belum aktif. Aktifkan di Pengaturan → Integrasi WhatsApp Business.');
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to'                => $this->normalizeNumber($toNumber),
            'type'              => 'text',
            'text'              => ['body' => $text],
        ];

        return $this->postGraph("/{$this->phoneNumberId}/messages", $payload);
    }

    /**
     * Mark inbound message as read (centang biru di WA customer).
     */
    public function markAsRead(string $waMessageId): void
    {
        if (!$this->isEnabled()) return;
        try {
            $this->postGraph("/{$this->phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'status'            => 'read',
                'message_id'        => $waMessageId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[WABA] markAsRead failed: ' . $e->getMessage());
        }
    }

    /**
     * Cari atau buat contact + conversation berdasarkan nomor WA.
     * Auto-link ke customer kalau nomor cocok.
     */
    public function findOrCreateContact(string $waNumber, ?string $profileName = null): WhatsappContact
    {
        $normalized = $this->normalizeNumber($waNumber);

        $contact = WhatsappContact::firstOrNew(['wa_number' => $normalized]);
        $needSave = !$contact->exists;

        if ($profileName && $contact->name !== $profileName) {
            $contact->name = $profileName;
            $needSave = true;
        }

        // Auto-link ke customer: cari customer dengan phone matching
        if (!$contact->customer_id) {
            $customerId = $this->findCustomerByPhone($normalized);
            if ($customerId) {
                $contact->customer_id = $customerId;
                $needSave = true;
            }
        }

        if ($needSave) $contact->save();

        return $contact;
    }

    public function findOrCreateConversation(WhatsappContact $contact): WhatsappConversation
    {
        // Percakapan WA saja — percakapan chat aplikasi (channel 'app', AppChat) bisa berbagi kontak.
        $key = ['contact_id' => $contact->id];
        if (\App\Support\Features\AppChat::ready()) $key['channel'] = 'wa';
        return WhatsappConversation::firstOrCreate(
            $key,
            ['status' => 'open', 'unread_count' => 0]
        );
    }

    /**
     * Cari customer ID berdasarkan nomor WA. Cek wa_number atau phone kolom di tabel customers,
     * dengan normalisasi (62 / 0 / +62 prefix).
     */
    private function findCustomerByPhone(string $normalized): ?int
    {
        // Variations: 62xxx, 0xxx, +62xxx
        $variants = [$normalized];
        if (str_starts_with($normalized, '62')) {
            $variants[] = '0' . substr($normalized, 2);
            $variants[] = '+' . $normalized;
        }

        // Coba beberapa kolom yang mungkin nyimpan phone (sesuai schema billing)
        foreach (['wa_number', 'phone', 'whatsapp_number'] as $col) {
            try {
                if (!\Schema::hasColumn('customers', $col)) continue;
                $id = Customer::whereIn($col, $variants)->value('id');
                if ($id) return $id;
            } catch (\Throwable) {
                // kolom tidak ada di koneksi ini, skip
            }
        }

        return null;
    }

    /**
     * Normalisasi nomor ke format E.164 tanpa "+": "08123..." → "628123...", "+628..." → "628...".
     */
    public function normalizeNumber(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        } elseif (str_starts_with($d, '62') === false && str_starts_with($d, '8')) {
            // Mis. user input "8123..." → asumsikan ID
            $d = '62' . $d;
        }
        return $d;
    }

    /**
     * POST ke Graph API. Throw RuntimeException kalau gagal.
     */
    private function postGraph(string $path, array $payload): array
    {
        $url = "https://graph.facebook.com/{$this->apiVersion}" . $path;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->accessToken,
            ],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new \RuntimeException('cURL error: ' . $err);
        }

        $data = json_decode($body ?: '', true) ?: [];

        if ($httpCode < 200 || $httpCode >= 300) {
            $msg = $data['error']['message'] ?? ($body ?: ('HTTP ' . $httpCode));
            Log::warning('[WABA] Graph API error', ['status' => $httpCode, 'response' => mb_substr($body ?: '', 0, 1000)]);
            throw new \RuntimeException("WhatsApp API error: {$msg}");
        }

        return $data;
    }

    /**
     * Generate verify token baru (random hex). Dipanggil saat user enable integrasi.
     */
    public static function generateVerifyToken(): string
    {
        return 'pdwgt_wbk_' . bin2hex(random_bytes(8));
    }
}
