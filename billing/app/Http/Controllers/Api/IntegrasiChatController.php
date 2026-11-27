<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsappConversation;
use App\Support\Features\AppChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Balasan MyAssistant untuk chat aplikasi pelanggan (K2).
 *
 * POST /api/integrasi/chat/balas — middleware throttle:integrasi + service.key (X-Service-Key,
 * perusahaan dari header X-Company a|b, lihat EnsureServiceKey).
 * Body: {conversation_id, customer_id, text, source: ai|rule|manual, sender_name, handoff, reply_to, external_id}
 * → 200 {"success":true,"message_id":121}. Idempoten per external_id.
 */
class IntegrasiChatController extends Controller
{
    public function balas(Request $request): JsonResponse
    {
        if (!AppChat::ready()) {
            return response()->json(['success' => false, 'message' => 'Chat aplikasi belum tersedia (migrasi belum dijalankan).'], 503);
        }

        $v = Validator::make($request->all(), [
            'conversation_id' => 'required|integer|min:1',
            'customer_id'     => 'required|integer|min:1',
            'text'            => 'nullable|string|max:' . AppChat::MAX_REPLY_TEXT,
            'source'          => 'nullable|string|in:ai,rule,manual',
            'sender_name'     => 'nullable|string|max:100',
            'handoff'         => 'nullable|boolean',
            'reply_to'        => 'nullable|integer',
            'external_id'     => 'nullable|string|max:150',
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'message' => $v->errors()->first()], 422);
        }

        $handoff = $request->boolean('handoff');
        $text = AppChat::clean((string) $request->input('text', ''), AppChat::MAX_REPLY_TEXT);
        if ($text === '' && !$handoff) {
            return response()->json(['success' => false, 'message' => 'Teks balasan wajib diisi.'], 422);
        }

        $company = (string) ($request->attributes->get('integrasi_company') ?: 'a');
        $conv = WhatsappConversation::where('id', (int) $request->input('conversation_id'))
            ->where('channel', AppChat::CHANNEL)
            ->where('customer_id', (int) $request->input('customer_id'))
            ->where('company', $company)
            ->first();
        if (!$conv) {
            return response()->json(['success' => false, 'message' => 'Percakapan tidak ditemukan.'], 404);
        }

        $res = AppChat::assistantReply(
            $conv,
            $text,
            (string) ($request->input('source') ?: 'ai'),
            $request->input('sender_name'),
            $handoff,
            $request->input('external_id'),
            $request->filled('reply_to') ? (int) $request->input('reply_to') : null,
        );

        if ($res['conflict']) {
            return response()->json(['success' => false, 'message' => 'external_id sudah dipakai percakapan lain.'], 409);
        }

        return response()->json(['success' => true, 'message_id' => $res['message_id']]
            + ($res['duplicate'] ? ['duplicate' => true] : []));
    }
}
