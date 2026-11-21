<?php

namespace App\Jobs;

use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\CsAiService;
use App\Services\WhatsappService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * Balasan AI Customer Service untuk satu percakapan WhatsApp. Dijalankan
 * SETELAH response webhook dikirim (dispatchAfterResponse) supaya gateway tidak
 * menunggu proses AI yang bisa belasan detik — tanpa perlu queue worker.
 */
class ProcessCsAiReply
{
    use Dispatchable, Queueable;

    public function __construct(public int $conversationId, public ?string $inboundSession = null)
    {
    }

    public function handle(CsAiService $ai, WhatsappService $wa): void
    {
        if (!$ai->enabled()) return;

        $conv = WhatsappConversation::with('contact')->find($this->conversationId);
        if (!$conv || !$conv->ai_enabled || $conv->status === 'closed') return;

        $contact = $conv->contact;
        if (!$contact || !$contact->wa_number) return;

        $reply = $ai->generateReply($conv);
        if (!$reply || trim($reply['text']) === '') return;

        try {
            // Balas via gateway yang di-set (cs_wa_session); bila kosong (Otomatis),
            // balas via sesi yang menerima pesan agar konsisten dgn nomor tujuan.
            $session = setting('cs_wa_session') ?: $this->inboundSession;
            $ok = $wa->sendLocalText($contact->wa_number, $reply['text'], $session ?: null);

            WhatsappMessage::create([
                'conversation_id' => $conv->id,
                'contact_id'      => $contact->id,
                'direction'       => 'out',
                'type'            => 'text',
                'content'         => $reply['text'],
                'status'          => $ok ? 'sent' : 'failed',
                'error_message'   => $ok ? null : 'Gagal kirim balasan AI via gateway lokal.',
                'sent_at'         => now(),
                'raw_payload'     => ['ai' => true],
            ]);

            $conv->update(['last_message_at' => now()]);
            $contact->update(['last_message_at' => now()]);

            // AI minta dialihkan ke agen manusia → matikan AI utk percakapan ini.
            if (!empty($reply['handoff'])) {
                $conv->update([
                    'ai_enabled'    => false,
                    'ai_handoff_at' => now(),
                    'status'        => 'open',
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[CS AI] gagal kirim balasan: ' . $e->getMessage());
        }
    }
}
