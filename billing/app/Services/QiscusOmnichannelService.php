<?php

namespace App\Services;

use App\Models\WhatsappGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Wrapper API Qiscus Omnichannel Chat.
 *
 * Docs: https://documentation.qiscus.com/omnichannel-chat/getting-started
 *
 * Credential diambil dari WhatsappGateway provider='qiscus' yang sudah ada
 * (extra.app_id, extra.channel_id, api_key = secret_key).
 *
 * NOTE: Service ini HANYA untuk chatroom inbox (kirim/terima percakapan customer).
 * Notifikasi invoice template-based tetap dihandle WhatsappService dan TIDAK
 * dimodifikasi di sini.
 */
class QiscusOmnichannelService
{
    private const BASE_OMNI  = 'https://omnichannel.qiscus.com';
    private const BASE_QISMO = 'https://qismo.qiscus.com';

    private string $appId = '';
    private string $secretKey = '';
    private int $channelId = 0;

    public function __construct()
    {
        $this->load();
    }

    public function load(): void
    {
        $gw = WhatsappGateway::where('provider', 'qiscus')->where('is_active', true)->first()
           ?? WhatsappGateway::where('provider', 'qiscus')->first();

        if (!$gw) return;

        $extra = $gw->extra ?? [];
        $this->appId     = (string) ($extra['app_id'] ?? '');
        $this->secretKey = (string) $gw->getAttributes()['api_key'] ?? '';
        $this->channelId = (int)    ($extra['channel_id'] ?? 0);
    }

    public function isConfigured(): bool
    {
        return $this->appId !== '' && $this->secretKey !== '';
    }

    public function appId(): string { return $this->appId; }
    public function channelId(): int { return $this->channelId; }

    /**
     * List customer chat rooms (inbox utama agent).
     * Endpoint: GET /api/v2/customer_rooms
     */
    public function listRooms(int $limit = 50, int $page = 1, ?string $search = null): array
    {
        $params = [
            'limit'    => $limit,
            'page'     => $page,
        ];
        if ($search) $params['search'] = $search;

        $resp = $this->httpGet(self::BASE_QISMO . '/api/v2/customer_rooms', $params);
        return $this->parseRooms($resp);
    }

    /**
     * Ambil messages dari 1 room.
     * Endpoint: GET /api/v2/customer_rooms/{room_id}/messages
     * Pakai parameter ?last_comment_id untuk delta polling.
     */
    public function getMessages(string $roomId, ?int $lastCommentId = null, int $limit = 50): array
    {
        $params = ['limit' => $limit];
        if ($lastCommentId !== null) $params['last_comment_id'] = $lastCommentId;

        $url  = self::BASE_QISMO . '/api/v2/customer_rooms/' . urlencode($roomId) . '/messages';
        $resp = $this->httpGet($url, $params);
        return $this->parseMessages($resp);
    }

    /**
     * Kirim text message ke nomor WhatsApp (free-text dalam 24-hour window).
     * Endpoint yg PROVEN bekerja (sama dengan WhatsappService::sendQiscus):
     *   POST /whatsapp/v1/{app_id}/{channel_id}/messages
     *
     * Catatan WABA 24-hour window:
     *  - Bebas balas text dalam 24 jam terakhir customer kirim pesan
     *  - Di luar 24 jam → harus pakai template (belum di-handle disini)
     */
    public function sendWhatsApp(string $toPhone, string $text): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Qiscus belum dikonfigurasi.');
        }
        if ($this->channelId <= 0) {
            throw new \RuntimeException('Qiscus channel_id belum diisi.');
        }

        $phone = $this->normalizePhone($toPhone);
        if ($phone === '') {
            throw new \RuntimeException('Nomor tujuan tidak valid.');
        }

        $url  = self::BASE_OMNI . "/whatsapp/v1/{$this->appId}/{$this->channelId}/messages";
        $body = [
            'to'   => $phone,
            'type' => 'text',
            'text' => ['body' => $text],
        ];

        $resp = $this->httpPost($url, $body);
        if (!($resp['ok'] ?? false)) {
            throw new \RuntimeException($resp['error'] ?? 'Qiscus: gagal kirim pesan.');
        }
        return $resp['data'] ?? [];
    }

    /**
     * Alias untuk backward compat — controller lama pakai sendMessage(roomId, text).
     * Sekarang dianggap deprecated; gunakan sendWhatsApp(phone, text).
     */
    public function sendMessage(string $roomIdOrPhone, string $text, string $senderEmail = 'system@billing.local'): array
    {
        // Kalau parameter terlihat seperti nomor HP, route ke sendWhatsApp
        if (preg_match('/^\+?\d{6,}$/', $roomIdOrPhone)) {
            return $this->sendWhatsApp($roomIdOrPhone, $text);
        }
        throw new \RuntimeException('sendMessage(roomId) tidak didukung di akun Qiscus ini. Gunakan sendWhatsApp(phone, text).');
    }

    /**
     * Normalisasi nomor ke format E.164 tanpa +: "08xxx" → "628xxx".
     */
    public function normalizePhone(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);
        if ($d === '') return '';
        if (str_starts_with($d, '0')) return '62' . substr($d, 1);
        if (str_starts_with($d, '8')) return '62' . $d;
        return $d;
    }

    /**
     * Cek status koneksi (untuk health endpoint).
     */
    public function ping(): array
    {
        try {
            $r = Http::withHeaders($this->authHeaders())
                ->timeout(8)
                ->get(self::BASE_OMNI . '/api/v1/auth/verify');
            return [
                'ok'     => $r->successful(),
                'status' => $r->status(),
                'body'   => $r->body(),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function authHeaders(): array
    {
        return [
            'Qiscus-App-Id'     => $this->appId,
            'Qiscus-Secret-Key' => $this->secretKey,
            'Content-Type'      => 'application/json',
        ];
    }

    private function httpGet(string $url, array $params = []): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'error' => 'Qiscus belum dikonfigurasi. Atur di Pengaturan → Integrasi → Qiscus Omnichannel.'];
        }

        // Retry up to 2x pada HTTP 429 (rate limit) dengan jeda 1s, 2s.
        for ($attempt = 0; $attempt <= 2; $attempt++) {
            try {
                $r = Http::withHeaders($this->authHeaders())
                    ->timeout(15)
                    ->get($url, $params);

                if ($r->status() === 429 && $attempt < 2) {
                    sleep(1 + $attempt);
                    continue;
                }

                if (!$r->successful()) {
                    Log::warning('[Qiscus] GET error', ['url' => $url, 'status' => $r->status(), 'attempt' => $attempt + 1, 'body' => mb_substr($r->body(), 0, 500)]);
                    return ['ok' => false, 'status' => $r->status(), 'error' => $r->status() === 429 ? 'Rate limit Qiscus tercapai, coba lagi nanti.' : 'HTTP ' . $r->status(), 'body' => $r->body()];
                }
                return ['ok' => true, 'data' => $r->json() ?? []];
            } catch (\Throwable $e) {
                Log::warning('[Qiscus] GET exception: ' . $e->getMessage());
                return ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        return ['ok' => false, 'error' => 'Qiscus tidak merespons setelah 3x percobaan.'];
    }

    private function httpPost(string $url, array $body): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'error' => 'Qiscus belum dikonfigurasi.'];
        }

        for ($attempt = 0; $attempt <= 2; $attempt++) {
            try {
                $r = Http::withHeaders($this->authHeaders())
                    ->timeout(15)
                    ->asJson()
                    ->post($url, $body);

                if ($r->status() === 429 && $attempt < 2) {
                    sleep(1 + $attempt);
                    continue;
                }

                if (!$r->successful()) {
                    Log::warning('[Qiscus] POST error', ['url' => $url, 'status' => $r->status(), 'attempt' => $attempt + 1, 'body' => mb_substr($r->body(), 0, 500)]);
                    return ['ok' => false, 'status' => $r->status(), 'error' => $r->status() === 429 ? 'Rate limit Qiscus tercapai, tunggu sebentar.' : ($r->json('message') ?? ('HTTP ' . $r->status())), 'body' => $r->body()];
                }
                return ['ok' => true, 'data' => $r->json() ?? []];
            } catch (\Throwable $e) {
                Log::warning('[Qiscus] POST exception: ' . $e->getMessage());
                return ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        return ['ok' => false, 'error' => 'Qiscus tidak merespons setelah 3x percobaan.'];
    }

    /**
     * Normalisasi response /customer_rooms ke format konsisten untuk UI.
     */
    private function parseRooms(array $resp): array
    {
        if (!($resp['ok'] ?? false)) {
            return ['ok' => false, 'error' => $resp['error'] ?? 'Gagal load rooms', 'rooms' => []];
        }
        $payload = $resp['data'] ?? [];
        $rawRooms = $payload['data']['customer_rooms'] ?? $payload['data']['rooms'] ?? $payload['rooms'] ?? [];

        $rooms = [];
        foreach ($rawRooms as $r) {
            // Qiscus return field bisa berbeda-beda — coba banyak fallback untuk preview
            $lastMsg = $r['last_comment_text']
                ?? $r['last_comment_message']
                ?? $r['last_message']
                ?? $r['last_message_text']
                ?? '';
            // Kalau type bukan text (gambar/file), tampilkan label
            if (empty($lastMsg) && !empty($r['last_comment_type'])) {
                $lastMsg = '[' . strtolower($r['last_comment_type']) . ']';
            }

            // wa_number: prioritas explicit field, lalu last_comment_sender (kalau sender adalah customer)
            $waNumber = $r['contact_phone']
                ?? $r['contact']['phone']
                ?? '';
            if ($waNumber === '' && (($r['last_comment_sender_type'] ?? '') === 'customer')) {
                $candidate = (string) ($r['last_comment_sender'] ?? '');
                if (preg_match('/^\d{6,}$/', $candidate)) {
                    $waNumber = $candidate;
                }
            }

            // Name: kalau Qiscus tidak kirim name, fallback ke phone number
            $name = $r['name']
                ?? $r['contact']['name']
                ?? $r['user_name']
                ?? $waNumber
                ?? '-';

            $rooms[] = [
                'room_id'         => (string) ($r['room_id'] ?? $r['id'] ?? ''),
                'name'            => (string) $name,
                'avatar'          => (string) ($r['avatar_url'] ?? $r['contact']['avatar_url'] ?? $r['user_avatar_url'] ?? ''),
                'wa_number'       => (string) $waNumber,
                'last_message'    => (string) $lastMsg,
                'last_sender'     => (string) ($r['last_comment_sender'] ?? $r['last_comment_sender_type'] ?? ''),
                'last_message_at' => $r['last_comment_timestamp'] ?? $r['last_message_at'] ?? $r['last_customer_timestamp'] ?? null,
                'unread_count'    => (int) ($r['unread_count'] ?? $r['count_notif'] ?? 0),
                'channel'         => (string) ($r['source'] ?? $r['channel'] ?? $r['source_type'] ?? 'whatsapp'),
            ];
        }
        return ['ok' => true, 'rooms' => $rooms];
    }

    /**
     * Normalisasi response /messages ke format konsisten untuk UI.
     */
    private function parseMessages(array $resp): array
    {
        if (!($resp['ok'] ?? false)) {
            return ['ok' => false, 'error' => $resp['error'] ?? 'Gagal load messages', 'messages' => []];
        }
        $payload = $resp['data'] ?? [];
        $raw = $payload['data']['comments'] ?? $payload['comments'] ?? [];

        $messages = [];
        foreach ($raw as $m) {
            $senderType = strtolower((string) ($m['type'] ?? $m['user_type'] ?? ''));
            $isAgent    = in_array($senderType, ['agent', 'bot', 'system']) || ($m['email'] ?? '') === 'system@billing.local';

            $messages[] = [
                'id'        => (int) ($m['id'] ?? 0),
                'direction' => $isAgent ? 'out' : 'in',
                'sender'    => (string) ($m['username'] ?? $m['user_name'] ?? ''),
                'type'      => (string) ($m['type'] ?? 'text'),
                'content'   => (string) ($m['message'] ?? $m['payload']['text'] ?? ''),
                'sent_at'   => $m['timestamp'] ?? $m['created_at'] ?? null,
                'status'    => (string) ($m['status'] ?? 'sent'),
            ];
        }

        // Qiscus biasanya return desc; sort ascending by id agar oldest-first
        usort($messages, fn($a, $b) => $a['id'] <=> $b['id']);

        return ['ok' => true, 'messages' => $messages];
    }
}
