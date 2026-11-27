<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CompressesWaImages;
use App\Models\WhatsappContact;
use App\Models\WhatsappConversation;
use App\Models\WhatsappGateway;
use App\Models\WhatsappMessage;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WabaChatController extends Controller
{
    use CompressesWaImages;

    public function __construct(private WhatsappService $wa)
    {
    }

    public function index(Request $request)
    {
        $status = $this->wa->getLocalGatewayStatus();
        return view('whatsapp.chat', [
            'enabled' => ($status['connected'] ?? false) || (($status['status'] ?? '') === 'connected'),
            'popup'   => $request->boolean('popup'), // ?popup=1 → layout bare tanpa sidebar/menu
        ]);
    }

    /**
     * AJAX: list conversations urut by last_message_at DESC. Untuk polling sidebar.
     * Filter ?status=open|closed|all (default open = tiket belum resolve).
     */
    public function conversations(Request $request)
    {
        $q = WhatsappConversation::with([
            'contact:id,wa_number,name,customer_id,last_message_at',
            'contact.customer:id,name',
        ])
            ->orderByDesc('last_message_at');
        // Chat aplikasi pelanggan (channel 'app') dilayani di CS Online, bukan Chat WA.
        if (\App\Support\Features\AppChat::ready()) $q->where('channel', 'wa');

        $status = $request->query('status', 'open');
        if (in_array($status, ['open', 'closed'], true)) {
            $q->where('status', $status);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $q->whereHas('contact', function ($qq) use ($search) {
                $qq->where('wa_number', 'like', "%{$search}%")
                   ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $list = $q->limit(100)->get()->map(function (WhatsappConversation $c) {
            $contact = $c->contact;
            $lastMsg = WhatsappMessage::where('conversation_id', $c->id)
                ->latest('created_at')->first();

            return [
                'id'              => $c->id,
                'contact_id'      => $contact?->id,
                'wa_number'       => $contact?->wa_number,
                'name'            => $contact?->displayName() ?? '-',
                'customer_id'     => $contact?->customer_id,
                'customer_name'   => $contact?->customer?->name,
                'status'          => $c->status,
                'unread_count'    => $c->unread_count,
                'last_message'    => $lastMsg ? mb_substr((string) $lastMsg->content, 0, 80) : '',
                'last_direction'  => $lastMsg?->direction,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        });

        return response()->json(['data' => $list]);
    }

    /**
     * AJAX: ambil messages untuk 1 conversation. Optional ?after_id=N untuk delta polling.
     */
    public function messages(Request $request, WhatsappConversation $conversation)
    {
        $afterId = (int) $request->query('after_id', 0);

        $q = $conversation->messages()->orderBy('id');
        if ($afterId > 0) {
            $q->where('id', '>', $afterId);
        } else {
            $q->limit(200); // initial load: max 200 pesan terakhir
        }

        $messages = $q->get()->map(function (WhatsappMessage $m) {
            $raw = is_array($m->raw_payload) ? $m->raw_payload : [];
            return [
                'id'           => $m->id,
                'direction'    => $m->direction,
                'type'         => $m->type,
                'content'      => $m->content,
                'media_url'    => $m->media_url,
                'caption'      => $m->media_caption,
                'status'       => $m->status,
                'sent_at'      => $m->sent_at?->toIso8601String() ?? $m->created_at?->toIso8601String(),
                'error'        => $m->error_message,
                'reply_to'     => $raw['reply_to'] ?? null,
            ];
        });

        // Auto-mark read: kalau initial load, reset unread_count
        if ($afterId === 0 && $conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
        }

        return response()->json(['data' => $messages]);
    }

    /**
     * AJAX: kirim pesan baru.
     */
    public function send(Request $request, WhatsappConversation $conversation)
    {
        $data = $request->validate([
            'text'             => 'nullable|string|max:4000',
            'image'            => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:8192', // 8 MB
            'reply_to_id'      => 'nullable|integer',
            'reply_to_who'     => 'nullable|string|max:100',
            'reply_to_snippet' => 'nullable|string|max:200',
        ]);

        $text  = trim((string) ($data['text'] ?? ''));
        $image = $request->file('image');
        if ($text === '' && !$image) {
            return response()->json(['success' => false, 'message' => 'Pesan atau gambar wajib diisi'], 422);
        }

        // Konteks balasan (disimpan di raw_payload, tak perlu kolom baru).
        $replyPayload = null;
        $quotePrefix  = '';
        if (!empty($data['reply_to_id'])) {
            $replyPayload = [
                'reply_to' => [
                    'id'      => (int) $data['reply_to_id'],
                    'who'     => $data['reply_to_who'] ?? '',
                    'snippet' => $data['reply_to_snippet'] ?? '',
                ],
            ];
            // Kutipan ikut dikirim ke WA agar pelanggan lihat konteksnya.
            $quotePrefix = '> ' . trim(($data['reply_to_who'] ?? '') . ': ' . ($data['reply_to_snippet'] ?? '')) . "\n\n";
        }

        $contact = $conversation->contact;
        if (!$contact) {
            return response()->json(['success' => false, 'message' => 'Contact tidak ditemukan'], 404);
        }

        try {
            $gateway = WhatsappGateway::where('provider', 'local')->first();

            if ($image) {
                // Kompres gambar (resize + WebP q82) lalu kirim gambar terkompres via gateway.
                $stored = $this->compressAndStoreWaImage($image->get(), $image->getMimeType());
                $bin    = Storage::disk('public')->get($stored['path']);
                $this->wa->sendLocalImage($contact->wa_number, base64_encode($bin), $quotePrefix . $text);

                $msg = WhatsappMessage::create([
                    'conversation_id' => $conversation->id,
                    'contact_id'      => $contact->id,
                    'direction'       => 'out',
                    'type'            => 'image',
                    'content'         => $text ?: null,
                    'media_url'       => $stored['url'], // relatif → jalan di lokal & produksi
                    'media_mime_type' => $stored['mime'],
                    'media_caption'   => $text ?: null,
                    'status'          => 'sent',
                    'sent_by'         => auth()->id(),
                    'sent_at'         => now(),
                    'raw_payload'     => $replyPayload,
                ]);
            } else {
                // Kirim teks via gateway lokal (Baileys). Gateway lokal tak balikan message id.
                $ok = $this->wa->send($contact->wa_number, $quotePrefix . $text, $gateway);
                if (!$ok) {
                    return response()->json(['success' => false, 'message' => 'Gagal kirim via gateway lokal. Cek koneksi WhatsApp.'], 422);
                }

                $msg = WhatsappMessage::create([
                    'conversation_id' => $conversation->id,
                    'contact_id'      => $contact->id,
                    'direction'       => 'out',
                    'type'            => 'text',
                    'content'         => $text,
                    'status'          => 'sent',
                    'sent_by'         => auth()->id(),
                    'sent_at'         => now(),
                    'raw_payload'     => $replyPayload,
                ]);
            }

            // Balasan admin tidak mengubah status resolve tiket — hanya perbarui waktu.
            $conversation->update(['last_message_at' => now()]);
            $contact->update(['last_message_at' => now()]);

            return response()->json([
                'success' => true,
                'data'    => [
                    'id'        => $msg->id,
                    'direction' => 'out',
                    'type'      => $msg->type,
                    'content'   => $msg->content,
                    'media_url' => $msg->media_url,
                    'caption'   => $msg->media_caption,
                    'status'    => $msg->status,
                    'sent_at'   => $msg->sent_at?->toIso8601String(),
                    'reply_to'  => $replyPayload['reply_to'] ?? null,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /** Tandai tiket resolve (status=closed). */
    public function resolve(WhatsappConversation $conversation)
    {
        $conversation->update(['status' => 'closed', 'resolved_at' => now()]);
        return response()->json(['success' => true, 'status' => 'closed']);
    }

    /** Buka lagi tiket (status=open). */
    public function reopen(WhatsappConversation $conversation)
    {
        $conversation->update(['status' => 'open', 'resolved_at' => null]);
        return response()->json(['success' => true, 'status' => 'open']);
    }

    /** Hapus seluruh percakapan (pesan + file media + kontak bila tak terpakai lagi). */
    public function destroyConversation(WhatsappConversation $conversation)
    {
        $contactId = $conversation->contact_id;

        // Hapus file media milik pesan-pesan ini dari disk.
        WhatsappMessage::where('conversation_id', $conversation->id)
            ->whereNotNull('media_url')
            ->get(['media_url'])
            ->each(fn ($m) => $this->deleteMediaFile($m->media_url));

        WhatsappMessage::where('conversation_id', $conversation->id)->delete();
        $conversation->delete();

        // Bersihkan kontak bila tak punya percakapan lain.
        if ($contactId && !WhatsappConversation::where('contact_id', $contactId)->exists()) {
            WhatsappContact::where('id', $contactId)->delete();
        }

        return response()->json(['success' => true]);
    }

    /** Hapus satu pesan (bubble). Media file ikut dihapus. */
    public function destroyMessage(WhatsappConversation $conversation, WhatsappMessage $message)
    {
        if ($message->conversation_id !== $conversation->id) {
            return response()->json(['success' => false, 'message' => 'Pesan bukan milik percakapan ini'], 422);
        }

        if ($message->media_url) {
            $this->deleteMediaFile($message->media_url);
        }
        $message->delete();

        return response()->json(['success' => true]);
    }

    /** Hapus file media dari disk public berdasar URL relatif (/storage/...). */
    private function deleteMediaFile(?string $mediaUrl): void
    {
        if (!$mediaUrl) return;
        $rel = preg_replace('#^https?://[^/]+#', '', $mediaUrl); // buang host bila absolut
        $rel = ltrim(str_replace('/storage/', '', $rel), '/');
        if ($rel !== '') {
            Storage::disk('public')->delete($rel);
        }
    }
}
