<?php

namespace App\Jobs;

use App\Support\Features\AppChat;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * Chat aplikasi pelanggan: teruskan satu pesan masuk ke MyAssistant (POST /api/v1/inbound),
 * fallback ke AI billing (CsAiService) bila relay gagal, atau AI billing langsung bila mesin
 * = billing. Dijalankan SETELAH response (dispatchAfterResponse) — tanpa queue worker,
 * seperti ProcessCsAiReply. Idempoten (raw_payload.relay pesan masuk).
 */
class RelayAppChatToAssistant
{
    use Dispatchable, Queueable;

    public function __construct(public int $conversationId, public int $messageId)
    {
    }

    public function handle(): void
    {
        try {
            AppChat::processInbound($this->conversationId, $this->messageId);
        } catch (\Throwable $e) {
            Log::warning("[AppChat] proses pesan {$this->messageId} gagal: " . $e->getMessage());
        }
    }
}
