<?php

namespace App\Http\Controllers;

use App\Services\QiscusOmnichannelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Chat inbox berbasis Qiscus Omnichannel.
 * Pure proxy ke Qiscus REST API — tidak menyimpan data percakapan di DB lokal.
 *
 * Catatan penting:
 *   Rule notifikasi invoice yang sudah ada (WhatsappService::sendInvoiceNotification +
 *   template Qiscus dari NotificationChannel) TIDAK disentuh di controller ini.
 *   Controller ini hanya untuk chat 2-arah customer ↔ admin.
 */
class QiscusChatController extends Controller
{
    public function __construct(private QiscusOmnichannelService $qiscus)
    {
    }

    public function index()
    {
        return view('qiscus-chat.index', [
            'configured' => $this->qiscus->isConfigured(),
        ]);
    }

    /**
     * Diagnostic: test multiple Qiscus endpoint variants & tampilkan response status.
     * URL: GET /chat-whatsapp/diag (admin only).
     *
     * Untuk identify endpoint yang BERFUNGSI di Qiscus account user.
     */
    public function diag(Request $request)
    {
        if (!$this->qiscus->isConfigured()) {
            return response()->json([
                'configured' => false,
                'error'      => 'Qiscus belum dikonfigurasi. Atur di /qiscus dulu.',
            ]);
        }

        $appId  = $this->qiscus->appId();
        $secret = (string) setting('qiscus_dummy', '');   // jangan expose secret
        $headers = [
            'Qiscus-App-Id'     => $appId,
            'Qiscus-Secret-Key' => '*** redacted ***',
        ];

        $room = trim((string) $request->query('room', ''));

        // List endpoint: kalau di-call tanpa ?room=, hanya test list-rooms.
        // Kalau dengan ?room=ID, test messages + send endpoints juga.
        $endpoints = [
            ['method' => 'GET', 'url' => 'https://omnichannel.qiscus.com/api/v2/customer_rooms', 'desc' => 'List rooms (omnichannel)'],
            ['method' => 'GET', 'url' => 'https://qismo.qiscus.com/api/v2/customer_rooms',       'desc' => 'List rooms (qismo)'],
            ['method' => 'GET', 'url' => 'https://multichannel.qiscus.com/api/v2/customer_rooms','desc' => 'List rooms (multichannel)'],
        ];

        if ($room !== '') {
            $r        = urlencode($room);
            $appId    = $this->qiscus->appId();
            $chanId   = $this->qiscus->channelId();

            // GET messages — coba banyak variant
            $endpoints[] = ['method' => 'GET', 'url' => "https://omnichannel.qiscus.com/api/v2/customer_rooms/{$r}/messages",          'desc' => 'Get messages v2'];
            $endpoints[] = ['method' => 'GET', 'url' => "https://omnichannel.qiscus.com/api/v2/customer_rooms/{$r}/load_comments",     'desc' => 'Get load_comments v2'];
            $endpoints[] = ['method' => 'GET', 'url' => "https://omnichannel.qiscus.com/api/v2/messages?room_id={$r}",                 'desc' => 'Get /messages?room_id'];
            $endpoints[] = ['method' => 'GET', 'url' => "https://omnichannel.qiscus.com/api/v1/admin/room/{$r}/comments",              'desc' => 'Get /admin/room/{id}/comments'];
            $endpoints[] = ['method' => 'GET', 'url' => "https://omnichannel.qiscus.com/whatsapp/v1/{$appId}/{$chanId}/customer_rooms/{$r}/messages", 'desc' => 'Get whatsapp/v1/.../messages'];
            $endpoints[] = ['method' => 'GET', 'url' => "https://qismo.qiscus.com/api/v2/customer_rooms/{$r}/messages",                'desc' => 'Get messages qismo'];

            // SEND — fokus ke WhatsApp endpoint yg sudah PROVEN dari WhatsappService
            $endpoints[] = ['method' => 'POST', 'url' => "https://omnichannel.qiscus.com/whatsapp/v1/{$appId}/{$chanId}/messages",
                            'desc' => 'Send WhatsApp text (proven)',
                            'body' => ['to' => '628999999999', 'type' => 'text', 'text' => ['body' => '__diag_test_ignore__']]];
        }

        $secretKey = (string) (\App\Models\WhatsappGateway::where('provider', 'qiscus')->first()?->getAttributes()['api_key'] ?? '');

        $results = [];
        foreach ($endpoints as $ep) {
            $start = microtime(true);
            try {
                $http = \Illuminate\Support\Facades\Http::withHeaders([
                    'Qiscus-App-Id'     => $appId,
                    'Qiscus-Secret-Key' => $secretKey,
                    'Content-Type'      => 'application/json',
                ])->timeout(8);

                if ($ep['method'] === 'POST') {
                    $r = $http->asJson()->post($ep['url'], $ep['body'] ?? []);
                } else {
                    $r = $http->get($ep['url']);
                }

                $body   = $r->body();
                $jsonOk = is_array($r->json() ?? null);

                $results[] = [
                    'method'       => $ep['method'],
                    'url'          => $ep['url'],
                    'desc'         => $ep['desc'],
                    'status'       => $r->status(),
                    'ok'           => $r->successful(),
                    'is_json'      => $jsonOk,
                    'body_preview' => mb_substr($body, 0, 350),
                    'elapsed_ms'   => round((microtime(true) - $start) * 1000),
                ];

                // jeda kecil antar request untuk mengurangi 429
                usleep(300_000);
            } catch (\Throwable $e) {
                $results[] = [
                    'method'   => $ep['method'],
                    'url'      => $ep['url'],
                    'desc'     => $ep['desc'],
                    'error'    => $e->getMessage(),
                    'elapsed_ms' => round((microtime(true) - $start) * 1000),
                ];
            }
        }

        return response()->json([
            'configured'   => true,
            'app_id'       => $appId,
            'channel_id'   => $this->qiscus->channelId(),
            'auth_headers' => $headers,
            'tested_room'  => $room ?: '(tambahkan ?room=ROOM_ID untuk test messages + send)',
            'endpoints'    => $results,
            'tips'         => [
                'Endpoint dengan status 200 + ok:true → BERFUNGSI',
                'Status 429 = rate limit, endpoint exist tapi sedang ditolak — coba lagi setelah 1-2 menit',
                'Status 404 dgn HTML body = endpoint tidak exist',
                'Status 404 dgn JSON body = path salah',
                'Kalau semua 429 → tunggu 2 menit lalu refresh halaman ini',
            ],
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** Body dummy untuk test endpoint send. */
    private function sendBody(string $roomId): array
    {
        return [
            'sender_email' => 'system@billing.local',
            'room_id'      => $roomId,
            'message'      => '__diag_test__',
            'type'         => 'text',
            'payload'      => '{}',
        ];
    }

    /**
     * AJAX: list customer rooms (inbox utama agent).
     * Cache 8 detik per query agar polling banyak admin/tab tidak nabrak rate-limit Qiscus.
     */
    public function rooms(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $page   = max(1, (int) $request->query('page', 1));
        $cacheKey = "qiscus.rooms:p={$page}:q=" . md5($search);

        $result = Cache::remember($cacheKey, 25, function () use ($page, $search) {
            return $this->qiscus->listRooms(50, $page, $search ?: null);
        });

        if (!($result['ok'] ?? false)) {
            // Jangan cache error supaya recovery cepat — drop cache yang barusan disimpan
            Cache::forget($cacheKey);
            return response()->json([
                'data'  => [],
                'error' => $result['error'] ?? 'Gagal load rooms',
            ], 200);
        }

        return response()->json(['data' => $result['rooms']]);
    }

    /**
     * AJAX: ambil messages 1 room. Pakai ?room=xxx&after_id=N.
     * Room ID dikirim via query param (bukan URL segment) untuk hindari masalah
     * URL encoding kalau Qiscus room_id punya karakter aneh.
     */
    public function messages(Request $request)
    {
        $roomId  = trim((string) $request->query('room', ''));
        $afterId = (int) $request->query('after_id', 0);

        if ($roomId === '') {
            Log::warning('[QiscusChat] messages: room param kosong');
            return response()->json(['data' => [], 'error' => 'Room ID kosong'], 200);
        }

        $cacheKey = 'qiscus.msgs:' . md5($roomId) . ":after={$afterId}";

        $result = Cache::remember($cacheKey, 8, function () use ($roomId, $afterId) {
            return $this->qiscus->getMessages($roomId, $afterId > 0 ? $afterId : null, 50);
        });

        if (!($result['ok'] ?? false)) {
            Cache::forget($cacheKey);
            Log::warning('[QiscusChat] messages error', ['room' => $roomId, 'error' => $result['error'] ?? null]);
            return response()->json([
                'data'  => [],
                'error' => $result['error'] ?? 'Gagal load messages',
            ], 200);
        }

        return response()->json(['data' => $result['messages']]);
    }

    /**
     * AJAX: kirim pesan ke room. Body: { room: "xxx", phone: "62xxx", text: "..." }
     *
     * Saat ini kirim via WhatsApp endpoint pakai nomor (room_id Qiscus tidak punya
     * REST API send-as-admin yang berfungsi di akun ini). Phone wajib di-pass
     * dari UI (didapat dari last_comment_sender saat list rooms).
     */
    public function send(Request $request)
    {
        $data = $request->validate([
            'room'  => 'nullable|string|max:191',
            'phone' => 'required|string|max:32',
            'text'  => 'required|string|max:4000',
        ]);

        $phone = trim($data['phone']);
        if ($phone === '') {
            return response()->json(['success' => false, 'message' => 'Nomor WhatsApp tujuan tidak ada'], 422);
        }

        try {
            $user = auth()->user();
            $resp = $this->qiscus->sendWhatsApp($phone, $data['text']);

            // Bust cache messages untuk room ini agar refresh berikutnya dapat data fresh
            if (!empty($data['room'])) {
                \Illuminate\Support\Facades\Cache::forget('qiscus.msgs:' . md5($data['room']) . ':after=0');
            }

            return response()->json([
                'success' => true,
                'data'    => [
                    'id'        => $resp['messages'][0]['id'] ?? null,
                    'direction' => 'out',
                    'content'   => $data['text'],
                    'sender'    => $user?->name ?: 'Admin',
                    'status'    => 'sent',
                    'sent_at'   => now()->toIso8601String(),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
