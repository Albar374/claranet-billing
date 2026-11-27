<?php

namespace App\Support\Features;

use App\Jobs\RelayAppChatToAssistant;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\CompanyContext;
use App\Services\CsAiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * CHAT CS APLIKASI PELANGGAN — percakapan CS Online dengan channel 'app'.
 *
 * Data memakai tabel CS Online yang sudah ada (whatsapp_contacts / whatsapp_conversations /
 * whatsapp_messages, koneksi `mysql`, dipakai bersama A & B). Percakapan app ditandai
 * kolom `channel`='app' + `customer_id` + `company` ('a'|'b'); satu percakapan per pelanggan
 * (dibuka lagi bila sudah resolve), session_id 'app'.
 *
 * Penanda pesan (whatsapp_messages):
 *  - in  (type text)                               → pesan pelanggan ("me")
 *  - out + raw_payload.ai = true                   → asisten (MyAssistant / AI billing / sapaan)
 *  - out tanpa ai (sent_by user / MA manual)       → CS manusia ("agent")
 *  - type 'system' / raw_payload.system = true     → pesan sistem
 *  - status 'read' pada pesan out                  → sudah dibaca pelanggan (unread_count percakapan
 *                                                     tetap = pesan masuk yang belum dibaca CS)
 *
 * Mesin AI (setting cs_app_ai_engine): 'myassistant' (relay ke MyAssistant, balasan lewat
 * POST /api/integrasi/chat/balas; gagal → fallback billing), 'billing' (CsAiService),
 * 'off' (hanya CS manusia). Kontrak: K1–K3 brief rilis 1.0.54.
 */
class AppChat
{
    public const CHANNEL = 'app';
    public const SESSION = 'app';
    public const ENGINES = ['myassistant', 'billing', 'off'];
    public const MAX_CUSTOMER_TEXT = 2000;
    public const MAX_REPLY_TEXT = 4000;
    public const POLL_SECONDS = 4;
    /** Notifikasi staf CS maks 1 per percakapan per N menit selama AI masih menangani. */
    public const STAFF_NOTIFY_MINUTES = 5;
    /** Pelanggan dianggap sedang membuka layar chat bila polling < N detik lalu → tanpa notifikasi. */
    public const SEEN_SECONDS = 30;
    public const STAFF_NOTIF_TYPE = 'cs_app_chat';
    public const CUSTOMER_NOTIF_TYPE = 'chat_reply';
    public const CS_PERMISSION = 'cs-online.index';

    private static ?bool $ready = null;

    // ── Saklar & konfigurasi ─────────────────────────────────────────────────

    /** Fitur chat aplikasi aktif (setting cs_app_chat_enabled, default 1) DAN kolom channel sudah ada. */
    public static function enabled(): bool
    {
        try {
            return (string) setting('cs_app_chat_enabled', '1') !== '0' && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Migrasi channel sudah berjalan? (di-cache per proses). */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::connection('mysql')->hasColumn('whatsapp_conversations', 'channel')
                    && Schema::connection('mysql')->hasColumn('whatsapp_conversations', 'customer_id');
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$ready;
    }

    /** Untuk tes / setelah migrasi di proses yang sama. */
    public static function flushCache(): void
    {
        self::$ready = null;
    }

    public static function baseUrl(): string
    {
        return rtrim(trim((string) setting('myassistant_base_url', '')), '/');
    }

    public static function apiKey(): string
    {
        try {
            return trim((string) Setting::getSecret('myassistant_api_key', ''));
        } catch (\Throwable) {
            return '';
        }
    }

    public static function assistantConfigured(): bool
    {
        return self::baseUrl() !== '' && self::apiKey() !== '';
    }

    /**
     * Mesin AI yang dipilih admin: myassistant | billing | off.
     * Belum di-set → 'myassistant' bila base_url + key MyAssistant terisi, selain itu 'billing'.
     */
    public static function engine(): string
    {
        $e = strtolower(trim((string) setting('cs_app_ai_engine', '')));
        if (in_array($e, self::ENGINES, true)) return $e;
        return self::assistantConfigured() ? 'myassistant' : 'billing';
    }

    /** Mesin yang benar-benar dipakai: 'myassistant' tanpa kredensial → 'billing'. */
    public static function effectiveEngine(): string
    {
        $e = self::engine();
        return ($e === 'myassistant' && !self::assistantConfigured()) ? 'billing' : $e;
    }

    /** Ada asisten yang akan menjawab pesan pelanggan? */
    public static function aiAvailable(): bool
    {
        return match (self::effectiveEngine()) {
            'myassistant' => true,
            'billing'     => self::billingAiEnabled(),
            default       => false,
        };
    }

    public static function assistantName(): string
    {
        $n = trim((string) setting('cs_app_assistant_name', ''));
        return $n !== '' ? mb_substr($n, 0, 60) : 'MyAssistant';
    }

    public static function greeting(): string
    {
        return trim((string) setting('cs_app_greeting', ''));
    }

    private static function billingAiEnabled(): bool
    {
        try {
            return app(CsAiService::class)->enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Util perusahaan ──────────────────────────────────────────────────────

    public static function companyCode(?string $conn): string
    {
        return $conn === CompanyContext::CONNECTION_B ? 'b' : 'a';
    }

    public static function connectionFor(?string $company): string
    {
        return $company === 'b' ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
    }

    public static function customerConnection(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    public static function isApp(WhatsappConversation $c): bool
    {
        return (string) ($c->getAttribute('channel') ?? 'wa') === self::CHANNEL;
    }

    /** Pelanggan pemilik percakapan app (dari DB perusahaannya). */
    public static function customerOf(WhatsappConversation $conv): ?Customer
    {
        $id = (int) $conv->getAttribute('customer_id');
        if ($id <= 0) return null;
        try {
            return Customer::on(self::connectionFor($conv->getAttribute('company')))->find($id);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Bersihkan teks: buang tag HTML & karakter kontrol, rapikan, potong. */
    public static function clean(?string $text, int $max): string
    {
        $t = strip_tags((string) $text);
        $t = preg_replace('/[^\P{Cc}\n\t]/u', '', $t) ?? '';
        $t = trim(str_replace(["\r\n", "\r"], "\n", $t));
        return mb_substr($t, 0, $max);
    }

    // ── Percakapan ───────────────────────────────────────────────────────────

    /** Percakapan app milik pelanggan (terbaru); $create → buat bila belum ada. */
    public static function conversationFor(Customer $c, bool $create = false): ?WhatsappConversation
    {
        $company = self::companyCode(self::customerConnection($c));
        $conv = WhatsappConversation::where('channel', self::CHANNEL)
            ->where('customer_id', $c->id)
            ->where('company', $company)
            ->orderByDesc('id')
            ->first();
        if ($conv || !$create) return $conv;

        $contact = self::contactFor($c, $company);
        $conv = new WhatsappConversation();
        $conv->forceFill([
            'contact_id'      => $contact->id,
            'session_id'      => self::SESSION,
            'channel'         => self::CHANNEL,
            'customer_id'     => $c->id,
            'company'         => $company,
            'status'          => 'open',
            'ai_enabled'      => self::aiAvailable(),
            'unread_count'    => 0,
            'last_message_at' => now(),
        ])->save();
        $conv->setRelation('contact', $contact);
        return $conv;
    }

    /** Kontak CS untuk pelanggan: nomor WA/HP ternormalisasi (atau penanda app-<co>-<id> bila kosong). */
    private static function contactFor(Customer $c, string $company): WhatsappContact
    {
        $phone = Customer::normalizePhoneNumber((string) ($c->whatsapp ?: $c->getAttribute('phone')));
        $wa = $phone !== '' ? mb_substr($phone, 0, 32) : "app-{$company}-{$c->id}";

        try {
            $contact = WhatsappContact::firstOrCreate(['wa_number' => $wa], ['name' => $c->name ?: null]);
        } catch (\Illuminate\Database\QueryException) {
            // Balapan unique wa_number → ambil yang sudah dibuat proses lain.
            $contact = WhatsappContact::where('wa_number', $wa)->firstOrFail();
        }

        // customer_id kontak dipakai bersama alur WA (dibaca di koneksi A) → hanya isi untuk perusahaan A.
        if (!$contact->customer_id && $company === 'a') $contact->customer_id = $c->id;
        if (!$contact->name && $c->name) $contact->name = $c->name;
        $contact->last_message_at = now();
        $contact->save();
        return $contact;
    }

    // ── Pesan dari pelanggan ─────────────────────────────────────────────────

    /** Simpan pesan pelanggan (teks sudah dibersihkan), sapaan pertama, relay AI / notifikasi CS. */
    public static function customerSend(Customer $c, string $text): WhatsappMessage
    {
        $conv = self::conversationFor($c, true);
        $isNew = $conv->wasRecentlyCreated;

        if ($conv->status === 'closed') {
            // Dibuka lagi = masalah baru → kembali ditangani asisten (bila tersedia).
            $conv->forceFill([
                'status'        => 'open',
                'resolved_at'   => null,
                'ai_enabled'    => self::aiAvailable(),
                'ai_handoff_at' => null,
            ]);
        }

        if ($isNew && ($greet = self::greeting()) !== '') {
            self::storeOut($conv, self::clean($greet, self::MAX_REPLY_TEXT), [
                'ai' => true, 'source' => 'greeting', 'sender_name' => self::assistantName(),
            ], null, null, false);
        }

        $msg = WhatsappMessage::create([
            'conversation_id' => $conv->id,
            'contact_id'      => $conv->contact_id,
            'direction'       => 'in',
            'type'            => 'text',
            'content'         => $text,
            'status'          => 'delivered',
            'sent_at'         => now(),
            'raw_payload'     => ['channel' => self::CHANNEL, 'company' => $conv->company, 'customer_id' => $c->id],
        ]);

        $conv->unread_count = (int) ($conv->unread_count ?? 0) + 1;
        $conv->last_message_at = now();
        $conv->save();
        self::touchContact($conv);

        $aiActive = (bool) $conv->ai_enabled && self::aiAvailable();
        if ($aiActive) {
            RelayAppChatToAssistant::dispatchAfterResponse($conv->id, $msg->id);
        }
        self::notifyStaff($conv, $c, $text, !$aiActive);

        return $msg;
    }

    /**
     * Proses AI untuk satu pesan masuk (dipanggil job setelah response). Idempoten:
     * raw_payload.relay pesan masuk menandai sudah diproses.
     */
    public static function processInbound(int $conversationId, int $messageId): void
    {
        $msg = WhatsappMessage::find($messageId);
        if (!$msg || (int) $msg->conversation_id !== $conversationId || $msg->direction !== 'in') return;
        $raw = is_array($msg->raw_payload) ? $msg->raw_payload : [];
        if (!empty($raw['relay'])) return;

        $conv = WhatsappConversation::with('contact')->find($conversationId);
        if (!$conv || !self::isApp($conv) || !$conv->ai_enabled || $conv->status === 'closed') return;

        $mark = function (array $extra) use ($msg, &$raw) {
            $raw = array_merge($raw, $extra);
            $msg->raw_payload = $raw;
            $msg->save();
        };
        $mark(['relay' => 'pending']);

        $engine = self::effectiveEngine();
        if ($engine === 'myassistant') {
            $err = self::relayToAssistant($conv, $msg);
            if ($err === null) {
                $mark(['relay' => 'myassistant']);
                return;
            }
            $mark(['relay_error' => mb_substr($err, 0, 200)]);
            $engine = 'billing'; // fallback untuk pesan ini
        }

        if ($engine === 'billing' && self::billingReply($conv)) {
            $mark(['relay' => 'billing']);
            return;
        }

        $mark(['relay' => 'none']);
        self::notifyStaff($conv, self::customerOf($conv), (string) $msg->content, true);
    }

    /** Kirim pesan ke MyAssistant (K2). Return null bila diterima, atau pesan error. */
    public static function relayToAssistant(WhatsappConversation $conv, WhatsappMessage $msg): ?string
    {
        $base = self::baseUrl();
        $key = self::apiKey();
        if ($base === '' || $key === '') return 'MyAssistant belum dikonfigurasi';

        $customer = self::customerOf($conv);
        $payload = [
            'channel'         => self::CHANNEL,
            'company'         => (string) ($conv->company ?: 'a'),
            'conversation_id' => (int) $conv->id,
            'customer_id'     => (int) $conv->customer_id,
            'customer_code'   => (string) ($customer?->customer_id ?? ''),
            'phone'           => Customer::normalizePhoneNumber((string) ($customer?->whatsapp ?: $customer?->getAttribute('phone'))),
            'name'            => (string) ($customer?->name ?? ''),
            'text'            => (string) $msg->content,
            'message_id'      => (int) $msg->id,
        ];

        try {
            $r = Http::withHeaders(['X-API-Key' => $key])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post($base . '/api/v1/inbound', $payload);
            if (!$r->successful()) return 'HTTP ' . $r->status();
            if ($r->json('accepted') === false) return 'ditolak MyAssistant';
            return null;
        } catch (\Throwable $e) {
            Log::warning('[AppChat] relay MyAssistant gagal: ' . $e->getMessage());
            return $e->getMessage() ?: 'koneksi gagal';
        }
    }

    /** Jawab dengan AI billing (CsAiService). true bila balasan tersimpan. */
    public static function billingReply(WhatsappConversation $conv): bool
    {
        try {
            $ai = app(CsAiService::class);
            if (!$ai->enabled()) return false;

            // Konteks pelanggan yang benar (perusahaan A/B) untuk system prompt.
            $conv->loadMissing('contact');
            if ($conv->contact && ($cust = self::customerOf($conv))) {
                $conv->contact->setRelation('customer', $cust);
            }

            $reply = $ai->generateReply($conv);
        } catch (\Throwable $e) {
            Log::warning('[AppChat] AI billing gagal: ' . $e->getMessage());
            return false;
        }

        $text = self::clean((string) ($reply['text'] ?? ''), self::MAX_REPLY_TEXT);
        if ($text === '') return false;

        self::storeOut($conv, $text, ['ai' => true, 'source' => 'billing', 'sender_name' => self::assistantName()]);
        if (!empty($reply['handoff'])) self::handoff($conv, false);
        return true;
    }

    // ── Balasan ──────────────────────────────────────────────────────────────

    /**
     * Balasan dari MyAssistant (callback /api/integrasi/chat/balas).
     *
     * @return array{message_id:?int, duplicate:bool, conflict:bool}
     */
    public static function assistantReply(
        WhatsappConversation $conv,
        string $text,
        string $source,
        ?string $senderName,
        bool $handoff,
        ?string $externalId,
        ?int $replyTo = null,
    ): array {
        $ext = $externalId !== null && trim($externalId) !== '' ? mb_substr(trim($externalId), 0, 191) : null;
        if ($ext !== null && ($dup = self::byExternalId($ext))) {
            return ['message_id' => (int) $dup->id, 'duplicate' => true, 'conflict' => (int) $dup->conversation_id !== (int) $conv->id];
        }

        $source = in_array($source, ['ai', 'rule', 'manual'], true) ? $source : 'ai';
        $name = trim((string) $senderName);
        $name = $name !== '' ? mb_substr($name, 0, 100) : ($source === 'manual' ? 'CS' : self::assistantName());

        $id = null;
        $text = self::clean($text, self::MAX_REPLY_TEXT);
        if ($text !== '') {
            $raw = ['ai' => $source !== 'manual', 'source' => $source, 'sender_name' => $name];
            if ($replyTo) $raw['reply_to'] = $replyTo;
            if ($ext !== null) $raw['external_id'] = $ext;
            try {
                $id = (int) self::storeOut($conv, $text, $raw, null, $ext)->id;
            } catch (\Illuminate\Database\QueryException $e) {
                // Balapan external_id (unique wa_message_id) → anggap duplikat.
                if ($ext !== null && ($dup = self::byExternalId($ext))) {
                    return ['message_id' => (int) $dup->id, 'duplicate' => true, 'conflict' => (int) $dup->conversation_id !== (int) $conv->id];
                }
                throw $e;
            }
        }

        if ($handoff && $conv->ai_enabled) self::handoff($conv, false);

        return ['message_id' => $id, 'duplicate' => false, 'conflict' => false];
    }

    private static function byExternalId(string $ext): ?WhatsappMessage
    {
        return WhatsappMessage::where('wa_message_id', $ext)->first();
    }

    /**
     * Balasan CS manusia dari CS Online untuk percakapan app: simpan out (sent_by), AI dimatikan
     * (mode agent), notifikasi pelanggan, beri tahu MyAssistant mode manual.
     */
    public static function agentReply(WhatsappConversation $c, string $text, ?int $userId): WhatsappMessage
    {
        $text = self::clean($text, self::MAX_REPLY_TEXT);
        if ($text === '') throw new \InvalidArgumentException('Pesan wajib diisi');

        if ($c->ai_enabled) {
            self::setAi($c, false);
        } elseif (!$c->ai_handoff_at) {
            $c->forceFill(['ai_handoff_at' => now()])->save();
        }

        $name = null;
        if ($userId) {
            try { $name = User::whereKey($userId)->value('name'); } catch (\Throwable) {}
        }
        return self::storeOut($c, $text, ['ai' => false, 'source' => 'agent', 'sender_name' => $name ?: 'CS'], $userId);
    }

    /** Nyalakan / matikan AI untuk percakapan (takeover / kembalikan ke AI) + beri tahu MyAssistant. */
    public static function setAi(WhatsappConversation $c, bool $on): void
    {
        $was = (bool) $c->ai_enabled;
        $c->forceFill([
            'ai_enabled'    => $on,
            'ai_handoff_at' => $on ? null : ($was ? now() : ($c->ai_handoff_at ?? now())),
        ])->save();

        if (self::isApp($c) && $was !== $on) {
            self::notifyAssistantMode($c, $on ? 'auto' : 'manual');
        }
    }

    /** Pelanggan minta bicara dengan CS manusia (POST chat/cs). */
    public static function requestAgent(WhatsappConversation $c, ?Customer $customer = null): void
    {
        $customer ??= self::customerOf($c);
        if ($c->status === 'closed') {
            $c->forceFill(['status' => 'open', 'resolved_at' => null])->save();
        }

        $alreadyWaiting = !$c->ai_enabled && $c->ai_handoff_at && !self::latestAgentMessage($c);
        if ($alreadyWaiting) {
            self::notifyStaff($c, $customer, 'Pelanggan meminta bicara dengan CS.', false);
            return;
        }

        if ($c->ai_enabled) {
            self::setAi($c, false);
        } else {
            $c->forceFill(['ai_handoff_at' => now()])->save();
        }
        self::storeSystem($c, 'Permintaan diteruskan ke CS. Mohon tunggu, petugas kami akan segera membalas.');
        self::notifyStaff($c, $customer, 'Pelanggan meminta bicara dengan CS.', true);
    }

    /** AI menyerahkan ke CS manusia: AI mati (mode waiting), pesan sistem, notifikasi CS. */
    public static function handoff(WhatsappConversation $c, bool $notifyAssistant = false): void
    {
        if ($notifyAssistant) {
            self::setAi($c, false);
        } else {
            $c->forceFill(['ai_enabled' => false, 'ai_handoff_at' => now()])->save();
        }
        if ($c->status === 'closed') $c->forceFill(['status' => 'open', 'resolved_at' => null])->save();
        self::storeSystem($c, 'Percakapan diteruskan ke CS. Mohon tunggu, petugas kami akan segera membalas.');
        self::notifyStaff($c, self::customerOf($c), 'Asisten meneruskan percakapan ke CS.', true);
    }

    /** Simpan pesan keluar (balasan) + notifikasi pelanggan. */
    private static function storeOut(
        WhatsappConversation $conv,
        string $text,
        array $raw,
        ?int $userId = null,
        ?string $externalId = null,
        bool $notify = true,
    ): WhatsappMessage {
        $msg = WhatsappMessage::create([
            'conversation_id' => $conv->id,
            'contact_id'      => $conv->contact_id,
            'wa_message_id'   => $externalId,
            'direction'       => 'out',
            'type'            => 'text',
            'content'         => $text,
            'status'          => 'sent',
            'raw_payload'     => $raw,
            'sent_by'         => $userId,
            'sent_at'         => now(),
        ]);
        $conv->forceFill(['last_message_at' => now()])->save();
        self::touchContact($conv);
        if ($notify) self::notifyCustomer($conv, $text);
        return $msg;
    }

    private static function storeSystem(WhatsappConversation $conv, string $text): WhatsappMessage
    {
        $msg = WhatsappMessage::create([
            'conversation_id' => $conv->id,
            'contact_id'      => $conv->contact_id,
            'direction'       => 'out',
            'type'            => 'system',
            'content'         => $text,
            'status'          => 'sent',
            'raw_payload'     => ['system' => true],
            'sent_at'         => now(),
        ]);
        $conv->forceFill(['last_message_at' => now()])->save();
        return $msg;
    }

    private static function touchContact(WhatsappConversation $conv): void
    {
        try {
            WhatsappContact::whereKey($conv->contact_id)->update(['last_message_at' => now()]);
        } catch (\Throwable) {
        }
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────

    private static function seenKey(string $company, int $customerId): string
    {
        return "appchat:seen:{$company}:{$customerId}";
    }

    /** Dipanggil saat pelanggan polling GET chat. */
    public static function markSeen(Customer $c): void
    {
        try {
            Cache::put(self::seenKey(self::companyCode(self::customerConnection($c)), (int) $c->id), time(), self::SEEN_SECONDS * 2);
        } catch (\Throwable) {
        }
    }

    /** Notifikasi feed/push "Balasan CS" — dilewati bila pelanggan sedang membuka layar chat. */
    public static function notifyCustomer(WhatsappConversation $conv, string $text): void
    {
        $cid = (int) $conv->customer_id;
        if ($cid <= 0) return;
        $company = (string) ($conv->company ?: 'a');
        try {
            $seen = (int) Cache::get(self::seenKey($company, $cid), 0);
            if ($seen > 0 && time() - $seen < self::SEEN_SECONDS) return;
        } catch (\Throwable) {
        }

        $body = mb_strlen($text) > 120 ? mb_substr($text, 0, 117) . '…' : $text;
        CustomerNotifier::send($cid, self::CUSTOMER_NOTIF_TYPE, 'Balasan CS', $body, null,
            ['screen' => 'chat', 'id' => null], true, self::connectionFor($company));
    }

    /**
     * Notifikasi staf CS (pemilik izin cs-online.index) di perusahaan pelanggan.
     * $force = false → maks 1 per percakapan per STAFF_NOTIFY_MINUTES menit.
     */
    public static function notifyStaff(WhatsappConversation $conv, ?Customer $customer, string $text, bool $force): void
    {
        try {
            $key = "appchat:staffnotif:{$conv->id}";
            if ($force) {
                Cache::put($key, 1, now()->addMinutes(self::STAFF_NOTIFY_MINUTES));
            } elseif (!Cache::add($key, 1, now()->addMinutes(self::STAFF_NOTIFY_MINUTES))) {
                return;
            }

            $conn = self::connectionFor($conv->company);
            $name = $customer?->name ?: ('Pelanggan #' . $conv->customer_id);
            $title = mb_substr('Chat aplikasi: ' . $name, 0, 190);
            $body = mb_strlen($text) > 140 ? mb_substr($text, 0, 137) . '…' : $text;
            $url = Route::has('cs-online.index') ? route('cs-online.index', ['conversation' => $conv->id]) : '#';

            foreach (self::csStaffIds($conn) as $uid) {
                $n = new StaffNotification();
                $n->setConnection($conn);
                $n->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => $title, 'body' => $body, 'url' => $url])->save();
            }
        } catch (\Throwable $e) {
            Log::info('[AppChat] notifikasi staf gagal: ' . $e->getMessage());
        }
    }

    /** User aktif dengan izin CS Online yang ada di koneksi tujuan staff_notifications. */
    private static function csStaffIds(string $conn): array
    {
        try {
            $ids = User::permission(self::CS_PERMISSION)->where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            $ids = [];
        }
        if (!$ids) return [];
        return DB::connection($conn)->table('users')->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    // ── MyAssistant: mode & tes koneksi ─────────────────────────────────────

    /** Best-effort: beri tahu MyAssistant percakapan diambil alih CS (manual) / dikembalikan (auto). */
    public static function notifyAssistantMode(WhatsappConversation $c, string $mode): bool
    {
        if (self::effectiveEngine() !== 'myassistant') return false;
        try {
            $r = Http::withHeaders(['X-API-Key' => self::apiKey()])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::baseUrl() . '/api/v1/inbound/mode', [
                    'channel'         => self::CHANNEL,
                    'company'         => (string) ($c->company ?: 'a'),
                    'conversation_id' => (int) $c->id,
                    'customer_id'     => (int) $c->customer_id,
                    'mode'            => $mode === 'auto' ? 'auto' : 'manual',
                ]);
            return $r->successful();
        } catch (\Throwable $e) {
            Log::info('[AppChat] mode MyAssistant gagal: ' . $e->getMessage());
            return false;
        }
    }

    /** @return array{ok:bool, message:string} */
    public static function testConnection(): array
    {
        $base = self::baseUrl();
        if ($base === '') return ['ok' => false, 'message' => 'URL MyAssistant belum diisi.'];
        if (self::apiKey() === '') return ['ok' => false, 'message' => 'API key MyAssistant belum diisi.'];
        try {
            $r = Http::withHeaders(['X-API-Key' => self::apiKey()])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(8)
                ->get($base . '/api/v1/status');
            if ($r->successful()) return ['ok' => true, 'message' => 'Terhubung ke MyAssistant.'];
            if (in_array($r->status(), [401, 403], true)) return ['ok' => false, 'message' => 'API key ditolak MyAssistant (HTTP ' . $r->status() . ').'];
            return ['ok' => false, 'message' => 'MyAssistant membalas HTTP ' . $r->status() . '.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Tidak dapat terhubung: ' . mb_substr($e->getMessage(), 0, 150)];
        }
    }

    // ── Format API pelanggan (K1) ────────────────────────────────────────────

    /** Pesan out terakhir dari CS manusia setelah handoff (null bila belum ada). */
    public static function latestAgentMessage(WhatsappConversation $c): ?WhatsappMessage
    {
        $rows = WhatsappMessage::where('conversation_id', $c->id)
            ->where('direction', 'out')
            ->where('type', '!=', 'system')
            ->when($c->ai_handoff_at, fn ($q) => $q->where('created_at', '>=', $c->ai_handoff_at))
            ->orderByDesc('id')
            ->limit(30)
            ->get();
        return $rows->first(fn (WhatsappMessage $m) => self::fromOf($m) === 'agent');
    }

    public static function mode(?WhatsappConversation $c): string
    {
        if (!$c) return self::aiAvailable() ? 'ai' : 'waiting';
        if ($c->ai_enabled && self::aiAvailable()) return 'ai';
        return self::latestAgentMessage($c) ? 'agent' : 'waiting';
    }

    public static function fromOf(WhatsappMessage $m): string
    {
        $raw = is_array($m->raw_payload) ? $m->raw_payload : [];
        if ($m->type === 'system' || !empty($raw['system'])) return 'system';
        if ($m->direction === 'in') return 'me';
        return !empty($raw['ai']) ? 'ai' : 'agent';
    }

    /** Objek conversation K1. */
    public static function conversationPayload(?WhatsappConversation $c): array
    {
        $mode = self::mode($c);
        $agentName = null;
        if ($c && $mode === 'agent' && ($m = self::latestAgentMessage($c))) {
            $agentName = self::senderName($m, self::userNames([$m]), null);
        }
        return [
            'id'             => $c?->id,
            'status'         => $c ? (string) $c->status : 'open',
            'mode'           => $mode,
            'assistant_name' => self::assistantName(),
            'agent_name'     => $agentName,
        ];
    }

    /** @param iterable<WhatsappMessage> $messages @return array<int,string> id user → nama */
    public static function userNames(iterable $messages): array
    {
        $ids = [];
        foreach ($messages as $m) if ($m->sent_by) $ids[(int) $m->sent_by] = true;
        if (!$ids) return [];
        try {
            return User::whereIn('id', array_keys($ids))->pluck('name', 'id')->map(fn ($v) => (string) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function senderName(WhatsappMessage $m, array $userNames, ?string $customerName): string
    {
        $raw = is_array($m->raw_payload) ? $m->raw_payload : [];
        return match (self::fromOf($m)) {
            'me'     => (string) ($customerName ?: 'Saya'),
            'system' => 'Sistem',
            'ai'     => (string) (($raw['sender_name'] ?? '') ?: self::assistantName()),
            default  => (string) (($m->sent_by ? ($userNames[(int) $m->sent_by] ?? '') : '') ?: (($raw['sender_name'] ?? '') ?: 'CS')),
        };
    }

    public static function formatMessage(WhatsappMessage $m, array $userNames = [], ?string $customerName = null): array
    {
        $text = (string) ($m->content ?? '');
        if ($text === '' && $m->media_caption) $text = (string) $m->media_caption;
        if ($text === '' && $m->type === 'image') $text = '[gambar]';
        $at = $m->sent_at ?? $m->created_at;
        return [
            'id'          => (int) $m->id,
            'from'        => self::fromOf($m),
            'sender_name' => self::senderName($m, $userNames, $customerName),
            'text'        => $text,
            'created_at'  => $at?->toIso8601String(),
        ];
    }

    /** Jumlah balasan (asisten/CS) yang belum dibaca pelanggan. */
    public static function customerUnread(WhatsappConversation $c): int
    {
        return WhatsappMessage::where('conversation_id', $c->id)
            ->where('direction', 'out')
            ->where('type', '!=', 'system')
            ->whereIn('status', ['queued', 'sent', 'delivered'])
            ->count();
    }

    /** Tandai semua balasan sudah dibaca pelanggan (status out → read). */
    public static function markReadByCustomer(WhatsappConversation $c): void
    {
        WhatsappMessage::where('conversation_id', $c->id)
            ->where('direction', 'out')
            ->whereIn('status', ['queued', 'sent', 'delivered'])
            ->update(['status' => 'read', 'updated_at' => now()]);
    }
}
