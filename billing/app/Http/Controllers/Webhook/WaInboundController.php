<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\CompressesWaImages;
use App\Models\Customer;
use App\Models\WhatsappContact;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Terima pesan masuk dari gateway WhatsApp LOKAL (Baileys wa-gateway/server.js).
 *
 * POST /webhook/wa-inbound   (CSRF-exempt via bootstrap/app.php → webhook/*)
 * Auth: header x-api-key harus == config('services.wa_gateway.key').
 * Body: { from, push_name, message, wa_id, session_id, timestamp }
 */
class WaInboundController extends Controller
{
    use CompressesWaImages;

    public function receive(Request $request)
    {
        $key = $request->header('x-api-key');
        if (!$key || !hash_equals((string) config('services.wa_gateway.key'), (string) $key)) {
            return response()->json(['ok' => false, 'msg' => 'Invalid API key'], 403);
        }

        $from  = $this->normalizePhone((string) $request->input('from', ''));
        $text  = trim((string) $request->input('message', ''));
        $waId  = $request->input('wa_id');
        $media = $request->input('media'); // { data(base64), mime } | null

        // Simpan gambar masuk ke storage publik (bila ada).
        $mediaUrl = null;
        $mediaMime = null;
        $type = 'text';
        if (is_array($media) && !empty($media['data'])) {
            $bin = base64_decode($media['data'], true);
            if ($bin !== false) {
                $stored    = $this->compressAndStoreWaImage($bin, $media['mime'] ?? 'image/jpeg');
                $mediaUrl  = $stored['url']; // relatif → jalan di domain mana pun (lokal & produksi)
                $mediaMime = $stored['mime'];
                $type      = 'image';
            }
        }

        if ($from === '' || ($text === '' && !$mediaUrl)) {
            return response()->json(['ok' => false, 'msg' => 'from dan message/media wajib diisi'], 422);
        }

        // Dedupe: pesan dengan wa_message_id yang sama sudah pernah tersimpan.
        if ($waId && WhatsappMessage::where('wa_message_id', $waId)->exists()) {
            return response()->json(['ok' => true, 'dedupe' => true]);
        }

        // Mode Aman Broadcast: balasan penerima broadcast membuka gate batch berikutnya (tak pernah melempar).
        \App\Support\Features\WaSafe\WaSafeBroadcast::markReply($from);

        $contact = WhatsappContact::firstOrCreate(
            ['wa_number' => $from],
            ['name' => $request->input('push_name') ?: null]
        );

        // Best-effort link ke pelanggan (kalau belum ter-link).
        if (!$contact->customer_id) {
            $cust = Customer::where('whatsapp', $from)->orWhere('phone', $from)->first();
            if ($cust) $contact->customer_id = $cust->id;
        }
        if (!$contact->name && $request->input('push_name')) {
            $contact->name = $request->input('push_name');
        }
        $contact->last_message_at = now();
        $contact->save();

        $inboundSession = trim((string) $request->input('session_id', ''));

        // Percakapan WA saja — percakapan chat aplikasi (channel 'app', AppChat) bisa berbagi kontak.
        $convKey = ['contact_id' => $contact->id];
        if (\App\Support\Features\AppChat::ready()) $convKey['channel'] = 'wa';
        $conv = WhatsappConversation::firstOrCreate(
            $convKey,
            ['status' => 'open', 'session_id' => $inboundSession ?: null]
        );
        // Tandai/segarkan sesi gateway asal (dipakai CS Online untuk filter sesi miliknya).
        if ($inboundSession !== '' && $conv->session_id !== $inboundSession) {
            $conv->session_id = $inboundSession;
        }
        // Pesan baru masuk saat tiket sudah resolve → buka lagi (kembali ke antrian).
        if ($conv->status === 'closed') {
            $conv->status      = 'open';
            $conv->resolved_at = null;
        }
        $conv->unread_count    = ($conv->unread_count ?? 0) + 1;
        $conv->last_message_at = now();
        $conv->save();

        WhatsappMessage::create([
            'conversation_id' => $conv->id,
            'contact_id'      => $contact->id,
            'wa_message_id'   => $waId,
            'direction'       => 'in',
            'type'            => $type,
            'content'         => $text,
            'media_url'       => $mediaUrl,
            'media_mime_type' => $mediaMime,
            'media_caption'   => ($type === 'image' && $text !== '') ? $text : null,
            'status'          => 'delivered',
            'sent_at'         => now(),
            'raw_payload'     => ['from' => $from, 'wa_id' => $waId, 'type' => $type], // jangan simpan base64 (besar)
        ]);

        // CS Online: balasan otomatis AI (chat awal). Jalankan SETELAH response
        // dikirim agar gateway tidak menunggu proses AI. AI hanya menjawab bila:
        // toggle CS AI aktif, percakapan belum diambil alih agen, DAN pesan masuk
        // dari sesi/gateway lokal yang di-set (cs_wa_session) — sesi lain diabaikan.
        $sessForAi = $inboundSession !== '' ? $inboundSession : null;
        $csAi = app(\App\Services\CsAiService::class);
        if ($conv->ai_enabled && $csAi->enabled() && $csAi->handlesSession($sessForAi)) {
            \App\Jobs\ProcessCsAiReply::dispatchAfterResponse($conv->id, $sessForAi);
        }

        return response()->json(['ok' => true, 'conversation_id' => $conv->id]);
    }

    /** Normalisasi ke E.164 tanpa '+', prefix 62 (Indonesia). */
    private function normalizePhone(string $phone): string
    {
        $p = preg_replace('/\D/', '', $phone);
        if ($p === '') return '';
        if (str_starts_with($p, '0'))  $p = '62' . substr($p, 1);
        if (!str_starts_with($p, '62')) $p = '62' . $p;
        return $p;
    }
}
