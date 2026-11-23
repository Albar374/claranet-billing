<?php

namespace App\Services;

use App\Models\Reseller;
use App\Models\ResellerTelegramLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi Telegram per reseller — bot milik reseller sendiri (token @BotFather).
 *
 * Telegram tidak punya nomor: pelanggan & teknisi reseller MENAUTKAN chat pribadinya
 * lewat deep link `https://t.me/<bot_username>?start=<kode>`. Update bot diambil lewat
 * POLLING getUpdates (command reseller:telegram-poll tiap menit), tanpa webhook.
 *
 * Pemodelan pemilik link (reseller_telegram_links.linkable_type / linkable_id):
 *  - 'customer' → customers.id, milik reseller bila customers.reseller_id = reseller.id
 *                 (tabel customers di koneksi yang SAMA dengan Reseller: mysql / mysql_b).
 *  - 'teknisi'  → users.id (model User di-pin ke koneksi 'mysql', staf bersama A & B).
 *                 Teknisi milik reseller bila ada baris pivot reseller_teknisi
 *                 (reseller_id, user_id) — pivot ada di koneksi Reseller, lihat
 *                 Reseller::teknisi()/attachTeknisi(). Tidak ada kolom users.reseller_id.
 *
 * Multi-company: semua query link/customer/pivot memakai $r->getConnectionName()
 * (fallback koneksi default). pollAll() memakai koneksi DEFAULT — command memanggilnya
 * sekali per koneksi company setelah DB::setDefaultConnection().
 *
 * Semua method static dan TIDAK PERNAH melempar exception ke pemanggil.
 *
 * Config (resellers.telegram_bot_config): token, username (tanpa @), bot_name, enabled,
 * customer_notif, teknisi_notif, last_update_id.
 */
class ResellerTelegram
{
    public const DEFAULTS = [
        'token'          => '',
        'username'       => '',
        'bot_name'       => '',
        'enabled'        => false,
        'customer_notif' => false,
        'teknisi_notif'  => false,
        'last_update_id' => 0,
    ];

    private static ?array $typesCache = null;

    // ── Config ──────────────────────────────────────────────────────────────

    public static function config(Reseller $r): array
    {
        $cfg = (array) ($r->telegram_bot_config ?? []);
        $out = array_merge(self::DEFAULTS, $cfg);
        $out['token']          = trim((string) $out['token']);
        $out['username']       = ltrim(trim((string) $out['username']), '@');
        $out['bot_name']       = (string) $out['bot_name'];
        $out['enabled']        = (bool) $out['enabled'];
        $out['customer_notif'] = (bool) $out['customer_notif'];
        $out['teknisi_notif']  = (bool) $out['teknisi_notif'];
        $out['last_update_id'] = (int) $out['last_update_id'];
        return $out;
    }

    public static function isActive(Reseller $r): bool
    {
        $cfg = self::config($r);
        return $cfg['enabled'] && $cfg['token'] !== '';
    }

    /** Verifikasi token via getMe → ['username'=>..,'bot_name'=>..] atau null. */
    public static function verifyToken(string $token): ?array
    {
        try {
            $res = app(TelegramService::class)->getMe(trim($token));
            if (!($res['ok'] ?? false) || empty($res['username'])) return null;
            return [
                'username' => (string) $res['username'],
                'bot_name' => (string) ($res['name'] ?? $res['username']),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Kode tautan & deep link ─────────────────────────────────────────────

    /** Kode /start: 'c'|'t' . id . '-' . 10 hex HMAC. Hanya [A-Za-z0-9_-], ≤ 64 char. */
    public static function linkCode(Reseller $r, string $type, int $id): string
    {
        $type = self::normalizeType($type) ?? 'customer';
        return $type[0] . $id . '-' . self::hmac($r, $type, $id);
    }

    /** @return array{type:string,id:int}|null */
    public static function parseLinkCode(Reseller $r, string $code): ?array
    {
        try {
            if (!preg_match('/^([ct])(\d{1,19})-([0-9a-f]{10})$/', trim($code), $m)) return null;
            $type = $m[1] === 'c' ? ResellerTelegramLink::TYPE_CUSTOMER : ResellerTelegramLink::TYPE_TEKNISI;
            $id   = (int) $m[2];
            if ($id <= 0) return null;
            if (!hash_equals(self::hmac($r, $type, $id), $m[3])) return null;
            return ['type' => $type, 'id' => $id];
        } catch (\Throwable) {
            return null;
        }
    }

    public static function deepLink(Reseller $r, string $type, int $id): ?string
    {
        $username = self::config($r)['username'];
        if ($username === '') return null;
        return 'https://t.me/' . $username . '?start=' . self::linkCode($r, $type, $id);
    }

    /** Query link Telegram reseller di koneksi Reseller. */
    public static function links(Reseller $r)
    {
        return ResellerTelegramLink::on(self::conn($r))->where('reseller_id', $r->id);
    }

    public static function chatIdFor(Reseller $r, string $type, int $id): ?string
    {
        try {
            $type = self::normalizeType($type);
            if ($type === null) return null;
            $chat = self::links($r)->where('linkable_type', $type)->where('linkable_id', $id)->value('chat_id');
            $chat = trim((string) $chat);
            return $chat !== '' ? $chat : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Template ────────────────────────────────────────────────────────────

    /** Jenis template — SAMA dengan ResellerPortalController::templateTypes(). */
    public static function templateTypes(): array
    {
        if (self::$typesCache !== null) return self::$typesCache;
        try {
            $ctrl  = app(\App\Http\Controllers\ResellerPortalController::class);
            $types = (array) (new \ReflectionMethod($ctrl, 'templateTypes'))->invoke($ctrl);
            return self::$typesCache = $types;
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] templateTypes gagal: ' . $e->getMessage());
            return [];
        }
    }

    /** Template kustom Telegram reseller, else default WA (format *tebal*). Null bila key tidak dikenal. */
    public static function template(Reseller $r, string $key): ?string
    {
        $stored = (array) ($r->telegram_templates ?? []);
        if (!empty($stored[$key]) && is_string($stored[$key]) && trim($stored[$key]) !== '') {
            return $stored[$key];
        }
        $types = self::templateTypes();
        $def = $types[$key]['default'] ?? null;
        return is_string($def) ? $def : null;
    }

    /**
     * Render ke HTML Telegram: escape, ganti {var}, `*x*` → <b>x</b>, `_x_` → <i>x</i>.
     * Placeholder diamankan dulu supaya underscore di nama variabel / isi nilai tidak
     * dianggap markup.
     */
    public static function render(Reseller $r, string $key, array $vars): ?string
    {
        try {
            $tpl = self::template($r, $key);
            if ($tpl === null) return null;

            $slots = [];
            $text = preg_replace_callback('/\{([A-Za-z0-9_]+)\}/', function ($m) use ($vars, &$slots) {
                $name = $m[1];
                $val  = array_key_exists($name, $vars) && is_scalar($vars[$name]) ? (string) $vars[$name]
                      : (array_key_exists($name, $vars) && $vars[$name] === null ? '' : $m[0]);
                $slots[] = self::esc($val);
                return "\x01" . (count($slots) - 1) . "\x02";
            }, $tpl);

            $text = self::esc($text);
            $text = preg_replace('/\*([^*\n]+)\*/u', '<b>$1</b>', $text);
            $text = preg_replace('/(?<![\p{L}\p{N}])_([^_\n]+)_(?![\p{L}\p{N}])/u', '<i>$1</i>', $text);

            return preg_replace_callback('/\x01(\d+)\x02/', fn ($m) => $slots[(int) $m[1]] ?? '', $text);
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] render gagal: ' . $e->getMessage(), ['reseller_id' => $r->id, 'key' => $key]);
            return null;
        }
    }

    // ── Kirim ───────────────────────────────────────────────────────────────

    public static function sendTo(Reseller $r, string $chatId, string $html): bool
    {
        try {
            $token = self::config($r)['token'];
            if ($token === '' || trim($chatId) === '' || trim($html) === '') return false;
            $res = app(TelegramService::class)->send($token, $chatId, $html);
            if (!($res['ok'] ?? false)) {
                Log::warning('[Reseller Telegram] kirim gagal: ' . ($res['error'] ?? '-'), ['reseller_id' => $r->id, 'chat_id' => $chatId]);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] kirim gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
            return false;
        }
    }

    /** Kirim notifikasi template ke pelanggan/teknisi yang tertaut. False bila tidak memenuhi syarat/gagal. */
    public static function notify(Reseller $r, string $type, int $id, string $key, array $vars): bool
    {
        try {
            $type = self::normalizeType($type);
            if ($type === null || !self::isActive($r)) return false;

            $cfg  = self::config($r);
            $flag = $type === ResellerTelegramLink::TYPE_CUSTOMER ? $cfg['customer_notif'] : $cfg['teknisi_notif'];
            if (!$flag) return false;

            $chatId = self::chatIdFor($r, $type, $id);
            if ($chatId === null) return false;

            $html = self::render($r, $key, $vars);
            if ($html === null || trim($html) === '') return false;

            return self::sendTo($r, $chatId, $html);
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] notify gagal: ' . $e->getMessage(), ['reseller_id' => $r->id, 'key' => $key]);
            return false;
        }
    }

    // ── Polling ─────────────────────────────────────────────────────────────

    /** getUpdates → proses /start <kode> & /stop di chat pribadi. Return jumlah update diproses. */
    public static function poll(Reseller $r): int
    {
        try {
            $cfg = self::config($r);
            $token = $cfg['token'];
            // Bot nonaktif: jangan tarik update (getUpdates juga meng-ack & membalas chat) — selaras dengan isActive().
            if (!$cfg['enabled'] || $token === '' ||!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $token)) return 0;

            try {
                $resp = Http::timeout(TelegramService::TIMEOUT)->connectTimeout(5)->asForm()
                    ->post(TelegramService::API . "/bot{$token}/getUpdates", [
                        'offset'          => $cfg['last_update_id'] + 1,
                        'timeout'         => 0,
                        'limit'           => 100,
                        'allowed_updates' => json_encode(['message']),
                    ]);
            } catch (\Throwable $e) {
                Log::warning('[Reseller Telegram] getUpdates gagal: ' . str_replace($token, '***', $e->getMessage()), ['reseller_id' => $r->id]);
                return 0;
            }

            $json = (array) ($resp->json() ?? []);
            if (!$resp->successful() || !($json['ok'] ?? false)) {
                Log::warning('[Reseller Telegram] getUpdates ditolak: ' . ($json['description'] ?? ('HTTP ' . $resp->status())), ['reseller_id' => $r->id]);
                return 0;
            }

            $updates = (array) ($json['result'] ?? []);
            if (!$updates) return 0;

            $maxId = $cfg['last_update_id'];
            $count = 0;
            foreach ($updates as $u) {
                $uid = (int) ($u['update_id'] ?? 0);
                if ($uid > $maxId) $maxId = $uid;
                $count++;
                try {
                    self::handleMessage($r, (array) ($u['message'] ?? []));
                } catch (\Throwable $e) {
                    Log::warning('[Reseller Telegram] proses update gagal: ' . $e->getMessage(), ['reseller_id' => $r->id, 'update_id' => $uid]);
                }
            }

            if ($maxId > $cfg['last_update_id']) {
                self::saveLastUpdateId($r, $maxId);
            }
            return $count;
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] poll gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
            return 0;
        }
    }

    /** Poll semua reseller aktif di koneksi DEFAULT (command memanggil per koneksi company). */
    public static function pollAll(): int
    {
        $total = 0;
        try {
            $resellers = Reseller::query()->whereNotNull('telegram_bot_config')->get();
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] pollAll gagal ambil reseller: ' . $e->getMessage());
            return 0;
        }
        foreach ($resellers as $r) {
            if (!self::isActive($r)) continue;
            $total += self::poll($r);
        }
        return $total;
    }

    // ── internal ────────────────────────────────────────────────────────────

    private static function handleMessage(Reseller $r, array $msg): void
    {
        $chat = (array) ($msg['chat'] ?? []);
        if (($chat['type'] ?? '') !== 'private' || !isset($chat['id'])) return;

        $chatId = (string) $chat['id'];
        $text   = trim((string) ($msg['text'] ?? ''));
        if ($text === '' || $text[0] !== '/') return;

        $from      = (array) ($msg['from'] ?? []);
        $username  = isset($from['username']) ? mb_substr((string) $from['username'], 0, 255) : null;
        $firstName = isset($from['first_name']) ? mb_substr((string) $from['first_name'], 0, 255) : null;
        $name      = self::esc((string) $r->name);

        if (preg_match('/^\/start(?:@\w+)?(?:\s+(\S+))?/i', $text, $m)) {
            $code   = $m[1] ?? '';
            $parsed = $code !== '' ? self::parseLinkCode($r, $code) : null;

            if ($parsed === null || !self::ownsLinkable($r, $parsed['type'], $parsed['id'])) {
                $hint = $code === ''
                    ? "Halo! Ini bot notifikasi <b>{$name}</b>.\n\nUntuk menautkan Telegram Anda, buka link tautan yang diberikan oleh {$name} lalu tekan <b>Start</b>."
                    : "Kode tautan tidak valid atau sudah tidak berlaku.\n\nMinta link tautan Telegram terbaru ke <b>{$name}</b>, lalu buka link tersebut dan tekan <b>Start</b>.";
                self::sendTo($r, $chatId, $hint . "\n\nKetik /stop untuk berhenti menerima notifikasi.");
                return;
            }

            self::links($r)->updateOrCreate(
                ['reseller_id' => $r->id, 'linkable_type' => $parsed['type'], 'linkable_id' => $parsed['id']],
                ['chat_id' => $chatId, 'username' => $username, 'first_name' => $firstName, 'linked_at' => now()],
            );

            $who = $parsed['type'] === ResellerTelegramLink::TYPE_CUSTOMER ? 'pelanggan' : 'teknisi';
            self::sendTo($r, $chatId, "✅ Telegram Anda berhasil ditautkan ke notifikasi <b>{$name}</b>.\n\n"
                . "Anda akan menerima notifikasi {$who} melalui chat ini. Ketik /stop untuk berhenti.");
            return;
        }

        if (preg_match('/^\/stop(?:@\w+)?\b/i', $text)) {
            $n = self::links($r)->where('chat_id', $chatId)->delete();
            self::sendTo($r, $chatId, $n > 0
                ? "Tautan Telegram Anda ke notifikasi <b>{$name}</b> sudah dihapus. Anda tidak akan menerima notifikasi lagi."
                : "Chat ini tidak tertaut ke notifikasi <b>{$name}</b>.");
            return;
        }

        if (preg_match('/^\/help(?:@\w+)?\b/i', $text)) {
            self::sendTo($r, $chatId, "Bot notifikasi <b>{$name}</b>.\n\n"
                . "• Buka link tautan dari {$name} lalu tekan <b>Start</b> untuk menautkan.\n"
                . "• /stop — berhenti menerima notifikasi.");
        }
    }

    /** Pastikan id pelanggan/teknisi memang milik reseller ini (koneksi Reseller). */
    private static function ownsLinkable(Reseller $r, string $type, int $id): bool
    {
        try {
            $db = DB::connection(self::conn($r));
            if ($type === ResellerTelegramLink::TYPE_CUSTOMER) {
                return $db->table('customers')->where('id', $id)->where('reseller_id', $r->id)->exists();
            }
            return $db->table('reseller_teknisi')->where('reseller_id', $r->id)->where('user_id', $id)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Simpan last_update_id tanpa mengubah kunci config lain (baca ulang dari DB, hindari menimpa simpanan UI). */
    private static function saveLastUpdateId(Reseller $r, int $updateId): void
    {
        try {
            $table = DB::connection(self::conn($r))->table('resellers')->where('id', $r->id);
            $raw   = $table->value('telegram_bot_config');
            $cfg   = is_array($raw) ? $raw : (array) (json_decode((string) $raw, true) ?: []);
            $cfg['last_update_id'] = $updateId;
            DB::connection(self::conn($r))->table('resellers')->where('id', $r->id)
                ->update(['telegram_bot_config' => json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

            // Selaraskan instance di memori (tanpa memicu observer audit).
            $r->setAttribute('telegram_bot_config', $cfg);
            $r->syncOriginalAttribute('telegram_bot_config');
        } catch (\Throwable $e) {
            Log::warning('[Reseller Telegram] simpan last_update_id gagal: ' . $e->getMessage(), ['reseller_id' => $r->id]);
        }
    }

    private static function normalizeType(string $type): ?string
    {
        $type = strtolower(trim($type));
        return in_array($type, ResellerTelegramLink::TYPES, true) ? $type : null;
    }

    private static function hmac(Reseller $r, string $type, int $id): string
    {
        return substr(hash_hmac('sha256', "{$r->id}|{$type}|{$id}", (string) config('app.key')), 0, 10);
    }

    private static function conn(Reseller $r): string
    {
        return $r->getConnectionName() ?: config('database.default');
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
