<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\WhatsappMessage;
use App\Support\Features\AppChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat CS aplikasi pelanggan (Sanctum). Route: routes/features/chat_api.php.
 *
 *  GET  /api/pelanggan/chat?after_id=N  — percakapan + pesan (tanpa after_id: 50 terakhir), tandai terbaca
 *  POST /api/pelanggan/chat             — kirim pesan {"text": "..."} (1..2000 karakter)
 *  POST /api/pelanggan/chat/cs          — minta bicara dengan CS manusia
 *
 * Pelanggan hanya bisa mengakses percakapan miliknya (dicari dari token, tidak ada id di URL).
 * Logika bisnis di App\Support\Features\AppChat.
 */
class CustomerChatApiController extends Controller
{
    private const AFTER_LIMIT = 100;
    private const INITIAL_LIMIT = 50;

    private function me(Request $request): ?Customer
    {
        $c = $request->user('customer');
        return $c instanceof Customer ? $c : null;
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
    }

    private function disabled(): JsonResponse
    {
        return response()->json(['success' => false, 'enabled' => false, 'message' => 'Fitur chat CS sedang tidak aktif.'], 403);
    }

    /** GET /api/pelanggan/chat?after_id=N */
    public function index(Request $request): JsonResponse
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!AppChat::enabled()) return response()->json(['success' => true, 'enabled' => false]);

        $conv = AppChat::conversationFor($c);
        $messages = collect();
        $latest = 0;
        $unread = 0;

        if ($conv) {
            $q = WhatsappMessage::where('conversation_id', $conv->id);
            if ($request->has('after_id')) {
                $after = max(0, (int) $request->query('after_id'));
                $messages = (clone $q)->where('id', '>', $after)->orderBy('id')->limit(self::AFTER_LIMIT)->get();
            } else {
                $messages = (clone $q)->orderByDesc('id')->limit(self::INITIAL_LIMIT)->get()->reverse()->values();
            }
            $latest = (int) ((clone $q)->max('id') ?? 0);
            $unread = AppChat::customerUnread($conv);
            AppChat::markReadByCustomer($conv);
        }
        AppChat::markSeen($c);

        $names = AppChat::userNames($messages);
        return response()->json([
            'success'      => true,
            'enabled'      => true,
            'poll_seconds' => AppChat::POLL_SECONDS,
            'conversation' => AppChat::conversationPayload($conv),
            'unread'       => $unread,
            'latest_id'    => $latest,
            'messages'     => $messages->map(fn (WhatsappMessage $m) => AppChat::formatMessage($m, $names, $c->name))->values()->all(),
        ]);
    }

    /** POST /api/pelanggan/chat {"text": "..."} */
    public function send(Request $request): JsonResponse
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!AppChat::enabled()) return $this->disabled();

        $raw = $request->input('text');
        if (!is_string($raw)) {
            return response()->json(['success' => false, 'message' => 'Pesan wajib diisi.'], 422);
        }
        if (mb_strlen($raw) > AppChat::MAX_CUSTOMER_TEXT) {
            return response()->json(['success' => false, 'message' => 'Pesan maksimal ' . AppChat::MAX_CUSTOMER_TEXT . ' karakter.'], 422);
        }
        $text = AppChat::clean($raw, AppChat::MAX_CUSTOMER_TEXT);
        if ($text === '') {
            return response()->json(['success' => false, 'message' => 'Pesan wajib diisi.'], 422);
        }

        $msg = AppChat::customerSend($c, $text);
        return response()->json([
            'success' => true,
            'message' => AppChat::formatMessage($msg, [], $c->name),
        ]);
    }

    /** POST /api/pelanggan/chat/cs */
    public function requestCs(Request $request): JsonResponse
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!AppChat::enabled()) return $this->disabled();

        $conv = AppChat::conversationFor($c, true);
        AppChat::requestAgent($conv, $c);

        return response()->json([
            'success'      => true,
            'conversation' => AppChat::conversationPayload($conv->fresh()),
        ]);
    }
}
