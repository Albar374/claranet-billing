<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\WhatsappMessage;
use App\Services\WabaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Endpoint webhook untuk WhatsApp Business Cloud API.
 *
 * Routes:
 *   GET  /webhook/waba   → verify (Meta kirim hub.challenge saat setup)
 *   POST /webhook/waba   → terima event (incoming message, status update)
 *
 * Bypass: middleware/auth. Public endpoint. Validasi via X-Hub-Signature-256.
 */
class WabaController extends Controller
{
    public function __construct(private WabaService $waba)
    {
    }

    /**
     * Step verifikasi webhook saat setup di Meta dashboard.
     * Meta call: GET /webhook/waba?hub.mode=subscribe&hub.challenge=NNN&hub.verify_token=XXX
     * Kita echo hub.challenge kalau verify_token cocok dengan yang disimpan di settings.
     */
    public function verify(Request $request)
    {
        $mode      = $request->query('hub_mode')       ?? $request->query('hub.mode');
        $challenge = $request->query('hub_challenge')  ?? $request->query('hub.challenge');
        $token     = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');

        $expected = $this->waba->verifyToken();

        if ($mode === 'subscribe' && $token === $expected && $expected !== '') {
            Log::info('[WabaWebhook] Verify OK');
            return response($challenge, 200);
        }

        Log::warning('[WabaWebhook] Verify FAILED', [
            'mode'             => $mode,
            'expected_present' => $expected !== '',
            'token_match'      => $token === $expected,
        ]);
        return response('Verification failed', 403);
    }

    /**
     * Terima event dari Meta. Validasi signature, lalu parse pesan masuk.
     */
    public function receive(Request $request)
    {
        $rawBody  = $request->getContent();
        $sigHdr   = $request->header('X-Hub-Signature-256');

        // Signature verification (skip kalau app_secret belum diisi — useful saat awal setup test)
        if ($this->waba->appSecret() !== '' && !$this->waba->verifySignature($rawBody, $sigHdr)) {
            Log::warning('[WabaWebhook] Invalid signature');
            return response()->json(['error' => 'invalid signature'], 401);
        }

        $payload = json_decode($rawBody, true) ?: [];
        Cache::put('waba_webhook_last_received', now()->toIso8601String(), 86400 * 7);

        try {
            foreach ($payload['entry'] ?? [] as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $value = $change['value'] ?? [];

                    // Incoming messages
                    foreach ($value['messages'] ?? [] as $msg) {
                        $this->handleIncomingMessage($msg, $value);
                    }

                    // Status updates (delivered/read/failed untuk outbound)
                    foreach ($value['statuses'] ?? [] as $st) {
                        $this->handleStatusUpdate($st);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('[WabaWebhook] Process error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
        }

        // Always 200 to Meta (kalau non-200, Meta akan retry yang bisa flood log)
        return response()->json(['status' => 'ok'], 200);
    }

    private function handleIncomingMessage(array $msg, array $envelope): void
    {
        $waMessageId = $msg['id'] ?? null;
        $fromNumber  = $msg['from'] ?? null;
        $type        = $msg['type'] ?? 'text';
        if (!$waMessageId || !$fromNumber) return;

        // Idempotency: skip kalau wa_message_id sudah pernah disimpan
        if (WhatsappMessage::where('wa_message_id', $waMessageId)->exists()) return;

        // Ambil profile name dari contacts envelope
        $profileName = null;
        foreach ($envelope['contacts'] ?? [] as $c) {
            if (($c['wa_id'] ?? '') === $fromNumber) {
                $profileName = $c['profile']['name'] ?? null;
                break;
            }
        }

        $contact      = $this->waba->findOrCreateContact($fromNumber, $profileName);
        $conversation = $this->waba->findOrCreateConversation($contact);

        // Extract content per type
        $content = null;
        $mediaUrl = null;
        $mediaMime = null;
        $caption = null;

        switch ($type) {
            case 'text':
                $content = $msg['text']['body'] ?? '';
                break;
            case 'image':
            case 'audio':
            case 'video':
            case 'document':
            case 'sticker':
                $mediaId   = $msg[$type]['id'] ?? null;
                $mediaMime = $msg[$type]['mime_type'] ?? null;
                $caption   = $msg[$type]['caption'] ?? null;
                $mediaUrl  = $mediaId ? ('waba://media/' . $mediaId) : null; // bisa di-resolve nanti
                $content   = $caption ?: '[' . $type . ']';
                break;
            case 'location':
                $loc = $msg['location'] ?? [];
                $content = '[location] ' . ($loc['latitude'] ?? '') . ',' . ($loc['longitude'] ?? '');
                break;
            case 'reaction':
                $content = '[reaction] ' . ($msg['reaction']['emoji'] ?? '');
                break;
            default:
                $content = '[' . $type . ']';
                break;
        }

        $timestamp = isset($msg['timestamp']) ? \Carbon\Carbon::createFromTimestamp((int) $msg['timestamp']) : now();

        WhatsappMessage::create([
            'conversation_id' => $conversation->id,
            'contact_id'      => $contact->id,
            'wa_message_id'   => $waMessageId,
            'direction'       => 'in',
            'type'            => $type,
            'content'         => $content,
            'media_url'       => $mediaUrl,
            'media_mime_type' => $mediaMime,
            'media_caption'   => $caption,
            'status'          => 'delivered', // pesan masuk = delivered
            'raw_payload'     => $msg,
            'sent_at'         => $timestamp,
        ]);

        // Update conversation counters
        $conversation->increment('unread_count');
        $conversation->update([
            'status'          => 'open',
            'last_message_at' => $timestamp,
        ]);
        $contact->update(['last_message_at' => $timestamp]);

        Log::info('[WabaWebhook] Incoming saved', [
            'from'    => $fromNumber,
            'type'    => $type,
            'wamid'   => $waMessageId,
        ]);
    }

    private function handleStatusUpdate(array $st): void
    {
        $waMessageId = $st['id'] ?? null;
        $status      = $st['status'] ?? null;
        if (!$waMessageId || !$status) return;

        // Meta status: sent, delivered, read, failed
        $msg = WhatsappMessage::where('wa_message_id', $waMessageId)->first();
        if (!$msg) return;

        $updates = ['status' => $status];
        if ($status === 'failed') {
            $errors = $st['errors'] ?? [];
            $updates['error_message'] = $errors[0]['title'] ?? ($errors[0]['message'] ?? 'unknown error');
        }
        $msg->update($updates);
    }

    /**
     * Health check endpoint untuk diagnose setup.
     * GET /webhook/waba/health (no auth)
     */
    public function health()
    {
        $this->waba->reload();
        return response()->json([
            'webhook_url'       => route('webhook.waba'),
            'verify_token'      => $this->waba->verifyToken() ?: '(belum diisi)',
            'enabled'           => (bool) setting('waba_enabled', false),
            'phone_number_id'   => setting('waba_phone_number_id', '') ? 'configured' : 'missing',
            'access_token'      => setting('waba_access_token', '') ? 'configured' : 'missing',
            'app_secret'        => setting('waba_app_secret', '') ? 'configured (signature check ON)' : 'empty (signature check OFF)',
            'last_received_at'  => \Illuminate\Support\Facades\Cache::get('waba_webhook_last_received'),
            'now'               => now()->toIso8601String(),
        ]);
    }
}
