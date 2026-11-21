<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Klien minimal Telegram Bot API untuk Notifikasi Grup.
 * Semua method TIDAK melempar exception; hasil berupa array ['ok'=>bool, 'error'=>?string, ...].
 */
class TelegramService
{
    public const API = 'https://api.telegram.org';
    public const TIMEOUT = 10;

    /**
     * Kirim pesan HTML ke chat/grup/channel (opsional ke topik forum).
     * $buttons: [['text' => 'Buka Tiket', 'url' => 'https://…'], …] → satu tombol per baris.
     * @return array{ok:bool, error:?string, message_id?:int}
     */
    public function send(string $botToken, string $chatId, string $text, ?int $threadId = null, array $buttons = [], bool $silent = false): array
    {
        $botToken = trim($botToken);
        $chatId   = trim($chatId);
        if ($botToken === '' || $chatId === '') {
            return ['ok' => false, 'error' => 'Bot token / Chat ID Telegram belum diisi.'];
        }

        $payload = [
            'chat_id'                  => $chatId,
            'text'                     => mb_substr($text, 0, 4096),
            'parse_mode'               => 'HTML',
            'disable_web_page_preview' => true,
        ];
        if ($threadId) $payload['message_thread_id'] = $threadId;
        if ($silent)   $payload['disable_notification'] = true;

        $rows = [];
        foreach ($buttons as $b) {
            $label = trim((string) ($b['text'] ?? ''));
            $url   = trim((string) ($b['url'] ?? ''));
            // Telegram menolak seluruh pesan bila URL tombol bukan http(s) publik.
            if ($label === '' || !preg_match('#^https?://[^/\s]+\.[^/\s]+#i', $url)) continue;
            if (preg_match('#^https?://(localhost|127\.|10\.|192\.168\.)#i', $url)) continue;
            $rows[] = [['text' => mb_substr($label, 0, 64), 'url' => $url]];
        }
        if ($rows) $payload['reply_markup'] = json_encode(['inline_keyboard' => $rows]);

        $res = $this->call($botToken, 'sendMessage', $payload);

        // Gagal parse HTML (template custom rusak) → ulangi sebagai teks polos.
        if (!$res['ok'] && str_contains((string) $res['error'], "can't parse entities")) {
            $payload['text'] = mb_substr(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 4096);
            unset($payload['parse_mode']);
            $res = $this->call($botToken, 'sendMessage', $payload);
        }

        if ($res['ok']) {
            return ['ok' => true, 'error' => null, 'message_id' => (int) ($res['result']['message_id'] ?? 0)];
        }
        return ['ok' => false, 'error' => $res['error']];
    }

    /** @return array{ok:bool, error:?string, result?:array, username?:string, name?:string} */
    public function getMe(string $token): array
    {
        $res = $this->call($token, 'getMe');
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error']];
        $r = (array) ($res['result'] ?? []);
        return [
            'ok'       => true,
            'error'    => null,
            'result'   => $r,
            'username' => $r['username'] ?? null,
            'name'     => $r['first_name'] ?? null,
        ];
    }

    /**
     * Daftar chat (grup/supergroup/channel) yang terlihat dari getUpdates — bot harus
     * sudah dimasukkan ke grup & ada pesan baru di sana. Melempar exception bila API gagal
     * (supaya UI bisa menampilkan alasannya).
     * @return array<int, array{id:string, title:string, type:string, thread_id?:int}>
     */
    public function detectChats(string $token): array
    {
        $res = $this->call($token, 'getUpdates', ['limit' => 100, 'allowed_updates' => json_encode(['message', 'channel_post', 'my_chat_member'])]);
        if (!$res['ok']) {
            $err = (string) $res['error'];
            if (str_contains($err, 'webhook')) {
                $err = 'Bot memakai webhook — getUpdates tidak tersedia. Hapus webhook bot atau isi Chat ID manual.';
            }
            throw new \RuntimeException($err);
        }

        $chats = [];
        foreach ((array) ($res['result'] ?? []) as $u) {
            $m = $u['message'] ?? $u['channel_post'] ?? $u['my_chat_member'] ?? $u['edited_message'] ?? null;
            $chat = $m['chat'] ?? null;
            if (!$chat || !isset($chat['id'])) continue;
            $id = (string) $chat['id'];
            $chats[$id] = [
                'id'    => $id,
                'title' => (string) ($chat['title'] ?? trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? '')) ?: ($chat['username'] ?? $id)),
                'type'  => (string) ($chat['type'] ?? ''),
            ];
            if (!empty($m['message_thread_id']) && !empty($m['is_topic_message'])) {
                $chats[$id]['thread_id'] = (int) $m['message_thread_id'];
            }
        }
        // Grup dulu, chat pribadi terakhir.
        uasort($chats, fn ($a, $b) => ($a['type'] === 'private') <=> ($b['type'] === 'private'));
        return array_values($chats);
    }

    /** Escape untuk parse_mode HTML Telegram. */
    public function escape(string $s): string
    {
        return str_replace(['&', '<', '>', '"'], ['&amp;', '&lt;', '&gt;', '&quot;'], $s);
    }

    /** @return array{ok:bool, error:?string, result?:mixed} */
    private function call(string $token, string $method, array $params = []): array
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $token)) {
            return ['ok' => false, 'error' => 'Format bot token Telegram tidak valid.'];
        }
        try {
            $resp = Http::timeout(self::TIMEOUT)->connectTimeout(5)->asForm()
                ->post(self::API . "/bot{$token}/{$method}", $params);
            $json = (array) ($resp->json() ?? []);
            if ($resp->successful() && ($json['ok'] ?? false)) {
                return ['ok' => true, 'error' => null, 'result' => $json['result'] ?? null];
            }
            $desc = $json['description'] ?? ('HTTP ' . $resp->status());
            return ['ok' => false, 'error' => 'Telegram: ' . $desc];
        } catch (\Throwable $e) {
            // Jangan bocorkan token dari pesan exception (URL berisi token).
            return ['ok' => false, 'error' => 'Telegram: ' . str_replace($token, '***', $e->getMessage())];
        }
    }
}
