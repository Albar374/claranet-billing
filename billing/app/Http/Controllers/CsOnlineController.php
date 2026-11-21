<?php

namespace App\Http\Controllers;

use App\Http\Controllers\AiSettingController;
use App\Models\Setting;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\CsAiService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * CS Online — pengaduan pelanggan via WhatsApp gateway LOKAL, chat awal di-handle
 * AI. Beroperasi di atas model chat yang sama (WhatsappConversation/Message),
 * ditambah layer AI (toggle per-percakapan + auto-reply via ProcessCsAiReply).
 */
class CsOnlineController extends Controller
{
    /** session_id default untuk WhatsApp CS Online bila belum diatur. */
    private const DEFAULT_SESSION = 'cs-online';

    public function __construct(private WhatsappService $wa, private CsAiService $ai)
    {
    }

    /** session_id gateway lokal khusus CS Online (dari Setting, fallback default). */
    private function csSession(): string
    {
        $sid = trim((string) setting('cs_wa_session', ''));
        // Sesi `reseller-*` = WhatsApp milik mitra, tidak pernah dipakai sebagai sesi CS ISP.
        return ($sid !== '' && !self::isResellerSession($sid)) ? $sid : self::DEFAULT_SESSION;
    }

    private static function isResellerSession($id): bool
    {
        return is_string($id) && str_starts_with($id, 'reseller-');
    }

    private function gatewayUrl(): string
    {
        return rtrim((string) (setting('wa_gateway_url') ?: config('services.wa_gateway.url', 'http://localhost:3001')), '/');
    }

    private function gatewayKey(): string
    {
        return (string) (setting('wa_gateway_key') ?: config('services.wa_gateway.key', ''));
    }

    public function index(Request $request)
    {
        $status  = $this->wa->getLocalGatewayStatus();
        $aiCfg   = AiSettingController::config();

        // Sesi/gateway yang terdaftar di gateway LOKAL (Baileys) → untuk dipilih
        // sebagai pengirim CS Online. Sesi mitra (`reseller-*`) tidak ditawarkan/dihitung.
        $allSessions      = collect($status['sessions'] ?? []);
        $ispSessions      = $allSessions->reject(fn ($s) => self::isResellerSession($s['id'] ?? null));
        $resellerSessions = $allSessions->count() - $ispSessions->count();
        $sessions = $ispSessions->map(fn ($s) => [
            'id'        => $s['id'] ?? ($s['name'] ?? ''),
            'name'      => $s['name'] ?? ($s['id'] ?? ''),
            'phone'     => $s['phone'] ?? null,
            'connected' => ($s['status'] ?? '') === 'connected',
        ])->filter(fn ($s) => $s['id'] !== '')->values();

        return view('cs-online.index', [
            'gatewayConnected' => isset($status['sessions'])
                ? $ispSessions->contains(fn ($s) => ($s['status'] ?? '') === 'connected')
                : (($status['connected'] ?? false) || (($status['status'] ?? '') === 'connected')),
            'aiEnabled'        => $this->ai->enabled(),
            'aiConfigured'     => $aiCfg['enabled'] && ($aiCfg['api_key'] !== '' || str_contains($aiCfg['base_url'], 'localhost')),
            'csAiOn'           => (string) setting('cs_ai_enabled', '0') === '1',
            'models'           => $aiCfg['models'],
            'currentModel'     => $this->ai->model(),
            'systemPrompt'     => (string) setting('cs_ai_system_prompt', ''),
            'sessions'         => $sessions,
            'currentSession'   => self::isResellerSession((string) setting('cs_wa_session', '')) ? '' : (string) setting('cs_wa_session', ''),
            'csSession'        => $this->csSession(),
            'resellerSessions' => $resellerSessions,
        ]);
    }

    // ── Scan WhatsApp khusus CS Online (sesi gateway lokal terpisah) ──────────

    /** Status koneksi sesi WhatsApp CS Online. */
    public function waStatus()
    {
        $sid = $this->csSession();
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])->timeout(5)
                ->get($this->gatewayUrl() . '/status');
            $sessions = $r->json('sessions') ?? [];
            $me = collect($sessions)->first(fn ($s) => (($s['id'] ?? $s['name'] ?? '')) === $sid);
            return response()->json([
                'ok'        => true,
                'session'   => $sid,
                'exists'    => (bool) $me,
                'connected' => ($me['status'] ?? '') === 'connected',
                'phone'     => $me['phone'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'session' => $sid, 'connected' => false, 'msg' => $e->getMessage()]);
        }
    }

    /** Pastikan sesi CS Online ada di gateway (buat bila belum) lalu simpan ke Setting. */
    public function waConnect()
    {
        $sid = $this->csSession();
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])->timeout(10)
                ->post($this->gatewayUrl() . '/sessions', ['session_id' => $sid, 'name' => 'CS Online']);
            // Simpan sebagai sesi CS (agar inbound & AI terikat ke sesi ini).
            Setting::set('cs_wa_session', $sid, 'CS Online — Gateway Lokal (session_id)', 'text', 'cs');
            return response()->json(['ok' => true, 'session' => $sid, 'result' => $r->json()]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'session' => $sid, 'msg' => $e->getMessage()], 200);
        }
    }

    /** QR untuk scan sesi CS Online. */
    public function waQr()
    {
        $sid = $this->csSession();
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])->timeout(8)
                ->get($this->gatewayUrl() . '/sessions/' . $sid . '/qr');
            return response()->json($r->json() + ['session' => $sid]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'session' => $sid, 'msg' => $e->getMessage()], 200);
        }
    }

    /** Putuskan (logout) sesi WhatsApp CS Online. */
    public function waLogout()
    {
        $sid = $this->csSession();
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])->timeout(10)
                ->post($this->gatewayUrl() . '/sessions/' . $sid . '/logout');
            return response()->json($r->json() + ['session' => $sid]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'session' => $sid, 'msg' => $e->getMessage()], 200);
        }
    }

    /** JSON: daftar percakapan (polling sidebar). Filter ?status & ?q. */
    public function conversations(Request $request)
    {
        $q = WhatsappConversation::with([
            'contact:id,wa_number,name,customer_id,last_message_at',
            'contact.customer:id,name',
        ])->orderByDesc('last_message_at');

        // HANYA percakapan dari sesi WhatsApp milik CS Online (terpisah dari gateway
        // lain). Percakapan lama tanpa session_id (sebelum fitur ini) ikut ditampilkan
        // agar tak hilang.
        $csSession = $this->csSession();
        $q->where(fn ($w) => $w->where('session_id', $csSession)->orWhereNull('session_id'));

        $status = $request->query('status', 'open');
        if (in_array($status, ['open', 'closed'], true)) $q->where('status', $status);

        if ($search = trim((string) $request->query('q', ''))) {
            $q->whereHas('contact', fn ($qq) => $qq->where('wa_number', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"));
        }

        $list = $q->limit(100)->get()->map(function (WhatsappConversation $c) {
            $contact = $c->contact;
            $lastMsg = WhatsappMessage::where('conversation_id', $c->id)->latest('id')->first();
            return [
                'id'              => $c->id,
                'wa_number'       => $contact?->wa_number,
                'name'            => $contact?->displayName() ?? '-',
                'customer_name'   => $contact?->customer?->name,
                'status'          => $c->status,
                'ai_enabled'      => (bool) $c->ai_enabled,
                'unread_count'    => $c->unread_count,
                'last_message'    => $lastMsg ? mb_substr((string) $lastMsg->content, 0, 80) : '',
                'last_direction'  => $lastMsg?->direction,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        });

        return response()->json(['data' => $list]);
    }

    /** JSON: pesan satu percakapan (delta polling via ?after_id). */
    public function messages(Request $request, WhatsappConversation $conversation)
    {
        $afterId = (int) $request->query('after_id', 0);
        $query   = $conversation->messages()->orderBy('id');
        $afterId > 0 ? $query->where('id', '>', $afterId) : $query->limit(200);

        $messages = $query->get()->map(fn (WhatsappMessage $m) => [
            'id'        => $m->id,
            'direction' => $m->direction,
            'type'      => $m->type,
            'content'   => $m->content,
            'media_url' => $m->media_url,
            'caption'   => $m->media_caption,
            'status'    => $m->status,
            'is_ai'     => (bool) (is_array($m->raw_payload) ? ($m->raw_payload['ai'] ?? false) : false),
            'sent_at'   => $m->sent_at?->toIso8601String() ?? $m->created_at?->toIso8601String(),
            'error'     => $m->error_message,
        ]);

        if ($afterId === 0 && $conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
        }

        return response()->json([
            'data'        => $messages,
            'ai_enabled'  => (bool) $conversation->ai_enabled,
            'status'      => $conversation->status,
        ]);
    }

    /** Agen kirim balasan manual → otomatis mengambil alih (AI dimatikan). */
    public function send(Request $request, WhatsappConversation $conversation)
    {
        $data = $request->validate(['text' => 'required|string|max:4000']);
        $text = trim($data['text']);
        if ($text === '') return response()->json(['success' => false, 'message' => 'Pesan wajib diisi'], 422);

        $contact = $conversation->contact;
        if (!$contact) return response()->json(['success' => false, 'message' => 'Kontak tidak ditemukan'], 404);

        try {
            $ok = $this->wa->sendLocalText($contact->wa_number, $text, setting('cs_wa_session') ?: null);
            if (!$ok) return response()->json(['success' => false, 'message' => 'Gagal kirim via gateway lokal. Cek koneksi WhatsApp.'], 422);

            $msg = WhatsappMessage::create([
                'conversation_id' => $conversation->id,
                'contact_id'      => $contact->id,
                'direction'       => 'out',
                'type'            => 'text',
                'content'         => $text,
                'status'          => 'sent',
                'sent_by'         => auth()->id(),
                'sent_at'         => now(),
            ]);

            // Balasan agen manual → ambil alih dari AI supaya tak dobel jawaban.
            $update = ['last_message_at' => now()];
            if ($conversation->ai_enabled) {
                $update['ai_enabled']    = false;
                $update['ai_handoff_at'] = now();
            }
            $conversation->update($update);
            $contact->update(['last_message_at' => now()]);

            return response()->json(['success' => true, 'ai_enabled' => false, 'data' => [
                'id' => $msg->id, 'direction' => 'out', 'content' => $msg->content,
                'status' => $msg->status, 'sent_at' => $msg->sent_at?->toIso8601String(),
            ]]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Nyalakan/matikan AI untuk satu percakapan (takeover / kembalikan ke AI). */
    public function toggleAi(WhatsappConversation $conversation)
    {
        $on = !$conversation->ai_enabled;
        $conversation->update([
            'ai_enabled'    => $on,
            'ai_handoff_at' => $on ? null : now(),
        ]);
        return response()->json(['success' => true, 'ai_enabled' => $on]);
    }

    public function resolve(WhatsappConversation $conversation)
    {
        $conversation->update(['status' => 'closed', 'resolved_at' => now()]);
        return response()->json(['success' => true, 'status' => 'closed']);
    }

    public function reopen(WhatsappConversation $conversation)
    {
        $conversation->update(['status' => 'open', 'resolved_at' => null]);
        return response()->json(['success' => true, 'status' => 'open']);
    }

    /** Simpan pengaturan CS AI (toggle global, model, system prompt). */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'cs_ai_enabled'       => 'nullable|boolean',
            'cs_ai_model'         => 'nullable|string|max:100',
            'cs_ai_system_prompt' => 'nullable|string|max:5000',
            'cs_wa_session'       => ['nullable', 'string', 'max:100', 'not_regex:/^reseller-/i'],
        ], ['cs_wa_session.not_regex' => 'Sesi WhatsApp mitra (reseller-*) tidak bisa dipakai untuk CS Online.']);

        Setting::set('cs_ai_enabled', $request->boolean('cs_ai_enabled') ? '1' : '0', 'CS Online — AI Auto Reply Aktif', 'text', 'cs');
        Setting::set('cs_ai_model', trim((string) ($data['cs_ai_model'] ?? '')), 'CS Online — Model AI', 'text', 'cs');
        Setting::set('cs_ai_system_prompt', trim((string) ($data['cs_ai_system_prompt'] ?? '')), 'CS Online — Instruksi AI', 'text', 'cs');
        Setting::set('cs_wa_session', trim((string) ($data['cs_wa_session'] ?? '')), 'CS Online — Gateway Lokal (session_id)', 'text', 'cs');

        return back()->with('success', 'Pengaturan CS Online disimpan.');
    }
}
