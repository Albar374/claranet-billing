<?php
namespace App\Services;

use App\Models\CustomerFcmToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Kirim push notification via FCM HTTP v1 API.
 * Menggunakan Service Account JSON (bukan Legacy Server Key).
 * Konfigurasi di Settings: fcm_service_account_json
 */
class PushNotificationService
{
    private const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
    private const FCM_V1_URL = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    private array $serviceAccount = [];

    public function __construct()
    {
        $json = setting('fcm_service_account_json', '');
        if (!empty($json)) {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $this->serviceAccount = $decoded;
            }
        }
    }

    public function isEnabled(): bool
    {
        return !empty($this->serviceAccount['private_key'])
            && !empty($this->serviceAccount['client_email'])
            && !empty($this->serviceAccount['project_id']);
    }

    /**
     * Kirim notifikasi ke satu pelanggan berdasarkan customer_id.
     */
    public function notifyCustomer(int $customerId, string $title, string $body, array $data = [], string $type = ''): void
    {
        if (!$this->isEnabled()) return;

        $tokens = CustomerFcmToken::tokensFor($customerId);
        if (empty($tokens)) return;

        foreach ($tokens as $token) {
            $this->sendToToken($token, $title, $body, $data, $type);
        }
    }

    /**
     * Broadcast ke semua pelanggan yang punya token.
     */
    public function broadcast(string $title, string $body, array $data = [], string $type = ''): void
    {
        if (!$this->isEnabled()) return;

        $tokens = CustomerFcmToken::pluck('token')->all();
        if (empty($tokens)) return;

        foreach ($tokens as $token) {
            $this->sendToToken($token, $title, $body, $data, $type);
        }
    }

    // ── Private ──────────────────────────────────────────────────────────────

    private function sendToToken(string $token, string $title, string $body, array $data, string $type): void
    {
        try {
            $accessToken = $this->getAccessToken();
            $projectId   = $this->serviceAccount['project_id'];

            $channelId = match($type) {
                'invoice_created', 'invoice_paid' => 'mypandawa_invoice',
                'ticket_updated',  'progress_added' => 'mypandawa_ticket',
                default => 'mypandawa_default',
            };

            // Favicon sebagai icon notifikasi Android
            $faviconPath = setting('company_favicon') ?: setting('company_logo');
            $iconUrl     = $faviconPath
                ? (str_starts_with($faviconPath, 'http') ? $faviconPath : url('storage/' . $faviconPath))
                : null;

            $androidNotif = [
                'channel_id'   => $channelId,
                'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                'sound'        => 'default',
            ];
            if ($iconUrl) {
                $androidNotif['icon']       = $iconUrl;
                $androidNotif['image']      = $iconUrl;
            }

            $payload = [
                'message' => [
                    'token'        => $token,
                    'notification' => array_filter([
                        'title'     => $title,
                        'body'      => $body,
                        'image_url' => $iconUrl,
                    ]),
                    'data'    => array_map('strval', array_merge($data, ['type' => $type])),
                    'android' => [
                        'priority'     => 'high',
                        'notification' => $androidNotif,
                    ],
                ],
            ];

            $url = sprintf(self::FCM_V1_URL, $projectId);
            Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, $payload);

        } catch (\Throwable $e) {
            Log::warning('FCM send failed: ' . $e->getMessage());
        }
    }

    /**
     * Generate atau ambil dari cache OAuth2 access token
     * menggunakan JWT Grant (Service Account).
     */
    private function getAccessToken(): string
    {
        $cacheKey = 'fcm_access_token_' . md5($this->serviceAccount['client_email']);

        return Cache::remember($cacheKey, 55 * 60, function () {
            $header  = $this->base64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $now     = time();
            $payload = $this->base64url(json_encode([
                'iss'   => $this->serviceAccount['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => self::TOKEN_URL,
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

            $signature = '';
            openssl_sign("$header.$payload", $signature, $this->serviceAccount['private_key'], OPENSSL_ALGO_SHA256);

            $jwt = "$header.$payload." . $this->base64url($signature);

            $response = Http::asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]);

            $token = $response->json('access_token');
            if (empty($token)) {
                throw new \RuntimeException('Gagal mendapatkan FCM access token: ' . $response->body());
            }

            return $token;
        });
    }

    private function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
