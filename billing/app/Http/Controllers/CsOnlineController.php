<?php

namespace App\Http\Controllers;

use App\Http\Controllers\AiSettingController;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\CompanyContext;
use App\Services\CsAiService;
use App\Services\WhatsappService;
use App\Support\Features\AppChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * CS Online — pengaduan pelanggan via WhatsApp gateway LOKAL, chat awal di-handle
 * AI. Beroperasi di atas model chat yang sama (WhatsappConversation/Message),
 * ditambah layer AI (toggle per-percakapan + auto-reply via ProcessCsAiReply).
 *
 * Kanal "app" (chat dari Aplikasi Pelanggan, kolom whatsapp_conversations.channel)
 * tampil di inbox yang sama. Balasan & toggle AI percakapan app lewat
 * App\Support\Features\AppChat (TIDAK lewat gateway WA); percakapan WA tetap jalur lama.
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

    // ── Kanal Aplikasi Pelanggan ──────────────────────────────────────────────

    private static ?bool $hasChannelCol = null;

    /** Kolom channel sudah dimigrasi? (fitur chat aplikasi bisa belum terpasang). */
    private static function hasChannelColumn(): bool
    {
        if (self::appChatAvailable()) {
            try {
                return (bool) AppChat::ready();
            } catch (\Throwable $e) {
                // fallback cek kolom langsung
            }
        }
        if (self::$hasChannelCol === null) {
            try {
                self::$hasChannelCol = Schema::connection('mysql')->hasColumn('whatsapp_conversations', 'channel');
            } catch (\Throwable $e) {
                self::$hasChannelCol = false;
            }
        }
        return self::$hasChannelCol;
    }

    private static function appChatAvailable(): bool
    {
        return class_exists(AppChat::class);
    }

    /** Percakapan ini berasal dari Aplikasi Pelanggan? */
    private static function isApp(WhatsappConversation $c): bool
    {
        if (self::appChatAvailable()) {
            try {
                return (bool) AppChat::isApp($c);
            } catch (\Throwable $e) {
                // jatuh ke pemeriksaan kolom
            }
        }
        return (string) ($c->getAttribute('channel') ?? 'wa') === 'app';
    }

    /** Mesin AI yang benar-benar dipakai percakapan aplikasi: myassistant | billing | off. */
    private static function appEngine(): string
    {
        if (self::appChatAvailable()) {
            try {
                return (string) AppChat::effectiveEngine();
            } catch (\Throwable $e) {
            }
        }
        $e = (string) setting('cs_app_ai_engine', '');
        return in_array($e, ['myassistant', 'billing', 'off'], true) ? $e : 'billing';
    }

    /** Jenis pengirim sebuah pesan: customer | ai | agent | system. */
    private static function senderKind(WhatsappMessage $m): string
    {
        if ($m->direction !== 'out') return 'customer';
        $raw = is_array($m->raw_payload) ? $m->raw_payload : [];
        if (!empty($raw['system']) || $m->type === 'system' || ($raw['source'] ?? null) === 'system') return 'system';
        if (!empty($raw['ai']) || in_array($raw['source'] ?? null, ['ai', 'rule'], true)) return 'ai';
        return 'agent';
    }

    /** Label pengirim untuk bubble (nama AI / agen). */
    private static function senderLabel(WhatsappMessage $m, string $kind): ?string
    {
        $raw  = is_array($m->raw_payload) ? $m->raw_payload : [];
        $name = trim((string) ($raw['sender_name'] ?? ''));
        return match ($kind) {
            'ai'     => $name !== '' ? $name : ((($raw['engine'] ?? null) === 'myassistant') ? 'MyAssistant' : 'AI'),
            'agent'  => ($m->sender?->name ?: ($name !== '' ? $name : 'Agen'))
                . ((($raw['source'] ?? null) === 'manual') ? ' (via MyAssistant)' : ''),
            'system' => 'Sistem',
            default  => null,
        };
    }

    /**
     * Mode percakapan aplikasi (sama dengan kontrak API pelanggan):
     * ai = dijawab asisten, waiting = menunggu CS, agent = CS manusia sudah membalas.
     */
    private static function appMode(WhatsappConversation $c): string
    {
        if (self::appChatAvailable()) {
            try {
                return (string) AppChat::mode($c);
            } catch (\Throwable $e) {
                // fallback lokal di bawah
            }
        }
        if ($c->ai_enabled && self::appEngine() !== 'off') return 'ai';
        $outs = WhatsappMessage::where('conversation_id', $c->id)->where('direction', 'out')
            ->orderByDesc('id')->limit(30)->get();
        foreach ($outs as $m) {
            if ($c->ai_handoff_at && $m->created_at && $m->created_at->lt($c->ai_handoff_at)) break;
            if (self::senderKind($m) === 'agent') return 'agent';
        }
        return 'waiting';
    }

    private static function modeLabel(string $mode): string
    {
        return match ($mode) {
            'ai'    => self::appEngine() === 'billing' ? 'Dijawab AI Billing' : 'Dijawab MyAssistant',
            'agent' => 'Ditangani CS',
            default => 'Menunggu CS',
        };
    }

    /** Perusahaan (1|2) percakapan bila tercatat (kolom company/company_id: 'a'|'b'|1|2). */
    private static function companyOf(WhatsappConversation $c): ?int
    {
        $v = $c->getAttribute('company') ?? $c->getAttribute('company_id');
        if ($v === null || $v === '') return null;
        return match (strtolower((string) $v)) {
            'a', '1' => CompanyContext::COMPANY_A,
            'b', '2' => CompanyContext::COMPANY_B,
            default  => null,
        };
    }

    /** Info pelanggan tertaut (nama, kode, link profil) — mengikuti perusahaan percakapan bila tercatat. */
    private static function customerInfo(WhatsappConversation $c): array
    {
        $empty = ['customer_id' => null, 'customer_name' => null, 'customer_code' => null, 'customer_url' => null, 'customer_company' => null];
        $single  = CompanyContext::singleCompany();
        $company = self::companyOf($c);
        $customer = null;
        try {
            if (self::isApp($c)) {
                // Percakapan app: pemilik = kolom customer_id + company di percakapan.
                $cid = (int) $c->getAttribute('customer_id');
                if ($cid <= 0) return $empty;
                $conn = CompanyContext::connectionFor($company ?? CompanyContext::COMPANY_A) ?? CompanyContext::CONNECTION_A;
                $customer = Customer::on($single ? CompanyContext::CONNECTION_A : $conn)
                    ->select(['id', 'name', 'customer_id'])->find($cid);
            } else {
                $contact = $c->contact;
                if (!$contact || !$contact->customer_id) return $empty;
                $customer = $contact->customer;
            }
        } catch (\Throwable $e) {
            $customer = null;
        }
        if (!$customer) return $empty;

        $current = app(CompanyContext::class)->id() ?? CompanyContext::COMPANY_A;
        $sameCompany = $single || !$company || $company === $current;

        return [
            'customer_id'      => $customer->id,
            'customer_name'    => $customer->name,
            'customer_code'    => $customer->customer_id,
            'customer_url'     => ($sameCompany && Route::has('customers.show')) ? route('customers.show', $customer->id) : null,
            'customer_company' => ($company && !$single) ? CompanyContext::nameFor($company) : null,
        ];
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
            'appChatReady'     => self::appChatAvailable() && self::hasChannelColumn(),
            'appChatOn'        => self::appChatAvailable() && self::hasChannelColumn() && (string) setting('cs_app_chat_enabled', '1') === '1',
            'appEngine'        => self::appEngine(),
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

    /** JSON: daftar percakapan (polling sidebar). Filter ?status, ?q & ?channel (all|wa|app). */
    public function conversations(Request $request)
    {
        $q = WhatsappConversation::with([
            'contact:id,wa_number,name,customer_id,last_message_at',
            'contact.customer:id,name,customer_id',
        ])->orderByDesc('last_message_at');

        // HANYA percakapan dari sesi WhatsApp milik CS Online (terpisah dari gateway
        // lain). Percakapan lama tanpa session_id (sebelum fitur ini) ikut ditampilkan
        // agar tak hilang. Percakapan kanal Aplikasi tidak terikat sesi WA → selalu ikut.
        $csSession    = $this->csSession();
        $hasChannel   = self::hasChannelColumn();
        $sessionScope = fn ($w) => $w->where('session_id', $csSession)->orWhereNull('session_id');
        $waOnly       = fn ($w) => $w->whereNull('channel')->orWhere('channel', '!=', 'app');
        if ($hasChannel) {
            $q->where(fn ($w) => $w->where('channel', 'app')
                ->orWhere(fn ($x) => $x->where($waOnly)->where($sessionScope)));
        } else {
            $q->where($sessionScope);
        }

        $channel = (string) $request->query('channel', 'all');
        if ($hasChannel && $channel === 'app') {
            $q->where('channel', 'app');
        } elseif ($hasChannel && $channel === 'wa') {
            $q->where($waOnly);
        }

        $status = $request->query('status', 'open');
        if (in_array($status, ['open', 'closed'], true)) $q->where('status', $status);

        if ($search = trim((string) $request->query('q', ''))) {
            $q->whereHas('contact', fn ($qq) => $qq->where('wa_number', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"));
        }

        $list = $q->limit(100)->get()->map(function (WhatsappConversation $c) {
            $contact = $c->contact;
            $lastMsg = WhatsappMessage::where('conversation_id', $c->id)->latest('id')->first();
            $isApp   = self::isApp($c);
            $mode    = $isApp ? self::appMode($c) : null;
            return [
                'id'              => $c->id,
                'channel'         => $isApp ? 'app' : 'wa',
                'wa_number'       => $contact?->wa_number,
                'name'            => $contact?->displayName() ?? '-',
                'status'          => $c->status,
                'ai_enabled'      => (bool) $c->ai_enabled,
                'mode'            => $mode,
                'mode_label'      => $mode ? self::modeLabel($mode) : null,
                'unread_count'    => $c->unread_count,
                'last_message'    => $lastMsg ? mb_substr((string) $lastMsg->content, 0, 80) : '',
                'last_direction'  => $lastMsg?->direction,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ] + self::customerInfo($c);
        });

        return response()->json(['data' => $list]);
    }

    /** JSON: pesan satu percakapan (delta polling via ?after_id). */
    public function messages(Request $request, WhatsappConversation $conversation)
    {
        $afterId = (int) $request->query('after_id', 0);
        $query   = $conversation->messages()->with('sender:id,name')->orderBy('id');
        $afterId > 0 ? $query->where('id', '>', $afterId) : $query->limit(200);

        $messages = $query->get()->map(function (WhatsappMessage $m) {
            $kind = self::senderKind($m);
            return [
                'id'          => $m->id,
                'direction'   => $m->direction,
                'type'        => $m->type,
                'content'     => $m->content,
                'media_url'   => $m->media_url,
                'caption'     => $m->media_caption,
                'status'      => $m->status,
                'is_ai'       => $kind === 'ai',
                'sender_kind' => $kind, // customer | ai | agent | system
                'sender_name' => self::senderLabel($m, $kind),
                'sent_at'     => $m->sent_at?->toIso8601String() ?? $m->created_at?->toIso8601String(),
                'error'       => $m->error_message,
            ];
        });

        if ($afterId === 0 && $conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
        }

        $isApp = self::isApp($conversation);
        $mode  = $isApp ? self::appMode($conversation) : null;

        return response()->json([
            'data'        => $messages,
            'ai_enabled'  => (bool) $conversation->ai_enabled,
            'status'      => $conversation->status,
            'channel'     => $isApp ? 'app' : 'wa',
            'mode'        => $mode,
            'mode_label'  => $mode ? self::modeLabel($mode) : null,
            'name'        => $conversation->contact?->displayName(),
            'wa_number'   => $conversation->contact?->wa_number,
        ] + self::customerInfo($conversation) + ($afterId === 0 ? ['quality' => self::qualityChip($conversation)] : []));
    }

    /** KUALITAS KONEKSI: ringkasan chip pelanggan tertaut (hanya saat muat awal). Null = tak ada/fitur mati. */
    private static function qualityChip(WhatsappConversation $c): ?array
    {
        try {
            if (!class_exists(\App\Support\Features\Quality\ConnectionQuality::class)) return null;
            $info = self::customerInfo($c);
            if (empty($info['customer_id'])) return null;
            $conn = null;
            if (self::isApp($c) && !CompanyContext::singleCompany()) {
                $conn = CompanyContext::connectionFor(self::companyOf($c) ?? CompanyContext::COMPANY_A);
            }
            return \App\Support\Features\Quality\ConnectionQuality::chip((int) $info['customer_id'], $conn);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Agen kirim balasan manual → otomatis mengambil alih (AI dimatikan). */
    public function send(Request $request, WhatsappConversation $conversation)
    {
        $data = $request->validate(['text' => 'required|string|max:4000']);
        $text = trim($data['text']);
        if ($text === '') return response()->json(['success' => false, 'message' => 'Pesan wajib diisi'], 422);

        // Kanal Aplikasi Pelanggan → simpan & beri tahu pelanggan lewat AppChat (TANPA gateway WA).
        if (self::isApp($conversation)) {
            return $this->sendApp($conversation, $text);
        }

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

    /** Balasan agen untuk percakapan kanal Aplikasi (AppChat::agentReply, tidak lewat WA). */
    private function sendApp(WhatsappConversation $conversation, string $text)
    {
        if (!self::appChatAvailable()) {
            return response()->json(['success' => false, 'message' => 'Fitur chat aplikasi belum terpasang.'], 422);
        }
        try {
            $msg = AppChat::agentReply($conversation, $text, auth()->id());
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Gagal mengirim balasan ke aplikasi pelanggan.'], 422);
        }
        $conversation->refresh();
        $mode = self::appMode($conversation);

        return response()->json([
            'success'    => true,
            'ai_enabled' => (bool) $conversation->ai_enabled,
            'channel'    => 'app',
            'mode'       => $mode,
            'mode_label' => self::modeLabel($mode),
            'data'       => [
                'id' => $msg->id, 'direction' => 'out', 'content' => $msg->content,
                'status' => $msg->status, 'sent_at' => ($msg->sent_at ?? $msg->created_at)?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Nyalakan/matikan AI untuk satu percakapan (takeover / kembalikan ke AI).
     * Body opsional `on` (1/0) = set eksplisit (tombol "Ambil alih" / "Serahkan ke MyAssistant");
     * tanpa `on` = toggle seperti sebelumnya.
     */
    public function toggleAi(Request $request, WhatsappConversation $conversation)
    {
        $on = $request->has('on') ? $request->boolean('on') : !$conversation->ai_enabled;

        if (self::isApp($conversation)) {
            if (!self::appChatAvailable()) {
                return response()->json(['success' => false, 'message' => 'Fitur chat aplikasi belum terpasang.'], 422);
            }
            try {
                AppChat::setAi($conversation, $on);
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['success' => false, 'message' => 'Gagal mengubah mode percakapan.'], 422);
            }
            $conversation->refresh();
            $mode = self::appMode($conversation);
            return response()->json([
                'success'    => true,
                'ai_enabled' => (bool) $conversation->ai_enabled,
                'channel'    => 'app',
                'mode'       => $mode,
                'mode_label' => self::modeLabel($mode),
            ]);
        }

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
