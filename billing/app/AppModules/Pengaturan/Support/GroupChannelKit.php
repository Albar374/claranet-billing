<?php

namespace App\AppModules\Pengaturan\Support;

use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Helper bersama modul native Notifikasi Grup (admin: Pengaturan\NotificationChannelModule,
 * mitra: Reseller\NotifGroupModule). Model App\Models\GroupChannel / GroupChannelLog dan
 * App\Services\GroupNotifier / TelegramService / WhatsappService::listGroups dipanggil
 * dengan penjaga class_exists/method_exists — modul tetap aman bila fitur belum terpasang.
 */
final class GroupChannelKit
{
    public const MODEL = 'App\\Models\\GroupChannel';
    public const LOG_MODEL = 'App\\Models\\GroupChannelLog';
    public const NOTIFIER = 'App\\Services\\GroupNotifier';
    public const TELEGRAM = 'App\\Services\\TelegramService';

    public const TYPES = ['telegram' => 'Grup Telegram', 'whatsapp_group' => 'Grup WhatsApp'];

    public const TICKET_TYPES = [
        'gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan', 'survey' => 'Survey',
        'dismantle' => 'Dismantle', 'relokasi' => 'Relokasi', 'project' => 'Project',
    ];

    public const PRIORITIES = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis'];

    /** Katalog cadangan bila GroupNotifier belum tersedia (key => [label, group]). */
    private const FALLBACK_EVENTS = [
        'ticket.created'          => ['label' => 'Tiket baru dibuat', 'group' => 'Tiket'],
        'ticket.assigned'         => ['label' => 'Teknisi ditugaskan', 'group' => 'Tiket'],
        'ticket.progress'         => ['label' => 'Progres tiket', 'group' => 'Tiket'],
        'ticket.status'           => ['label' => 'Status tiket berubah', 'group' => 'Tiket'],
        'ticket.resolved'         => ['label' => 'Tiket selesai', 'group' => 'Tiket'],
        'ticket.closed'           => ['label' => 'Tiket ditutup', 'group' => 'Tiket'],
        'ticket.overdue'          => ['label' => 'Tiket melewati SLA', 'group' => 'Tiket'],
        'announcement.published'  => ['label' => 'Pengumuman diterbitkan', 'group' => 'Pemberitahuan'],
        'install_request.created' => ['label' => 'Permintaan pasang baru', 'group' => 'Pemberitahuan'],
        'network.alert'           => ['label' => 'Gangguan jaringan', 'group' => 'Pemberitahuan'],
        'payment.daily_summary'   => ['label' => 'Ringkasan pembayaran harian', 'group' => 'Pemberitahuan'],
        'customer.isolir_summary' => ['label' => 'Ringkasan isolir harian', 'group' => 'Pemberitahuan'],
        'setoran.submitted'       => ['label' => 'Setoran mitra masuk', 'group' => 'Pemberitahuan'],
    ];

    /** Nama kelas (string) untuk panggilan statis dinamis. */
    public static function cls(string $class): string
    {
        return $class;
    }

    public static function available(): bool
    {
        return class_exists(self::MODEL);
    }

    /** event_key => ['label','group','vars'?] dari GroupNotifier::eventCatalog() (atau cadangan). */
    public static function catalog(): array
    {
        if (class_exists(self::NOTIFIER) && method_exists(self::NOTIFIER, 'eventCatalog')) {
            try {
                $c = (array) self::cls(self::NOTIFIER)::eventCatalog();
                if ($c) return $c;
            } catch (\Throwable) {
            }
        }
        return self::FALLBACK_EVENTS;
    }

    /** Hanya event tiket.* + setoran.* (portal mitra). */
    public static function resellerCatalog(): array
    {
        return array_filter(self::catalog(), fn ($_, $k) => str_starts_with((string) $k, 'ticket.') || str_starts_with((string) $k, 'setoran.'), ARRAY_FILTER_USE_BOTH);
    }

    /** Opsi multiselect event: "Tiket · Tiket baru dibuat". */
    public static function eventOptions(array $catalog): array
    {
        $out = [];
        foreach ($catalog as $k => $meta) {
            $label = is_array($meta) ? (string) ($meta['label'] ?? $k) : (string) $meta;
            $group = is_array($meta) ? (string) ($meta['group'] ?? '') : '';
            $out[] = ['value' => $k, 'label' => ($group !== '' ? $group . ' · ' : '') . $label];
        }
        return $out;
    }

    public static function eventLabel(string $key): string
    {
        $meta = self::catalog()[$key] ?? null;
        return is_array($meta) ? (string) ($meta['label'] ?? $key) : ($meta ? (string) $meta : $key);
    }

    public static function vars(string $key): array
    {
        $meta = self::catalog()[$key] ?? null;
        return is_array($meta) ? array_values((array) ($meta['vars'] ?? [])) : [];
    }

    public static function defaultTemplate(string $key): ?string
    {
        if (class_exists(self::NOTIFIER) && method_exists(self::NOTIFIER, 'defaultTemplates')) {
            try {
                return ((array) self::cls(self::NOTIFIER)::defaultTemplates())[$key] ?? null;
            } catch (\Throwable) {
            }
        }
        return null;
    }

    // ── Nilai baris ──────────────────────────────────────────────────────────
    public static function cfg(Model $m): array
    {
        try {
            return (array) ($m->config ?? []);
        } catch (\Throwable) {
            return []; // APP_KEY berubah → config terenkripsi tak terbaca
        }
    }

    public static function arr(Model $m, string $attr): array
    {
        $v = $m->{$attr} ?? null;
        if (is_string($v)) $v = json_decode($v, true);
        return is_array($v) ? $v : [];
    }

    public static function target(Model $m): string
    {
        $c = self::cfg($m);
        if ($m->type === 'telegram') {
            return 'Chat ' . ($c['chat_id'] ?? '-') . (!empty($c['thread_id']) ? ' · topik ' . $c['thread_id'] : '');
        }
        return ($c['group_name'] ?? null) ?: ($c['group_jid'] ?? '-');
    }

    public static function typeLabel(?string $type): string
    {
        return self::TYPES[$type] ?? (string) $type;
    }

    /** Badge: nonaktif / error terakhir / aktif. */
    public static function badge(Model $m): array
    {
        if (!$m->is_active) return ['label' => 'Nonaktif', 'tone' => 'neutral'];
        if (!empty($m->last_error)) return ['label' => 'Error', 'tone' => 'danger'];
        return ['label' => 'Aktif', 'tone' => 'success'];
    }

    public static function lastStatus(Model $m): string
    {
        if (!empty($m->last_error)) return 'Gagal: ' . mb_strimwidth((string) $m->last_error, 0, 160, '…');
        if (!empty($m->last_sent_at)) return 'Terkirim ' . Field::formatDate($m->last_sent_at);
        return 'Belum pernah mengirim';
    }

    public static function eventsDisplay(Model $m): string
    {
        $ev = self::arr($m, 'events');
        return $ev ? implode(', ', array_map(fn ($k) => self::eventLabel((string) $k), $ev)) : '-';
    }

    /** Bagian detail "Log Terakhir" (15 baris terbaru). */
    public static function logSection(Model $m, int $limit = 15): array
    {
        $fields = [];
        if (class_exists(self::LOG_MODEL)) {
            try {
                $logs = self::cls(self::LOG_MODEL)::where('channel_id', $m->getKey())->orderByDesc('id')->limit($limit)->get();
                foreach ($logs as $l) {
                    $st = match ((string) $l->status) { 'sent' => 'Terkirim', 'failed' => 'Gagal', 'skipped' => 'Dilewati', default => (string) $l->status };
                    $body = $l->status === 'failed' && $l->error ? (string) $l->error : (string) $l->message;
                    $fields[] = [
                        'label'   => ($l->created_at ? Field::formatDate($l->created_at) : '-') . ' · ' . self::eventLabel((string) $l->event),
                        'value'   => $st,
                        'display' => $st . ' — ' . mb_strimwidth(trim(preg_replace('/\s+/', ' ', strip_tags($body))), 0, 200, '…'),
                    ];
                }
            } catch (\Throwable) {
            }
        }
        if (!$fields) $fields[] = ['label' => 'Log', 'value' => null, 'display' => 'Belum ada log pengiriman.'];
        return ['title' => 'Log Terakhir', 'fields' => $fields];
    }

    /** Bagian detail "Template" (kustom vs default) untuk event yang dipilih. */
    public static function templateSection(Model $m): array
    {
        $tpl = self::arr($m, 'templates');
        $fields = [];
        foreach (self::arr($m, 'events') as $k) {
            $custom = trim((string) ($tpl[$k] ?? ''));
            $fields[] = ['label' => self::eventLabel((string) $k), 'value' => $custom ?: null, 'display' => $custom !== '' ? $custom : 'Default'];
        }
        return ['title' => 'Template Pesan', 'fields' => $fields ?: [['label' => 'Template', 'value' => null, 'display' => '-']]];
    }

    /** Field textarea template per event (tpl_<event dengan titik → __>). */
    public static function templateFields(array $catalog): array
    {
        $out = [];
        foreach ($catalog as $k => $_) {
            $vars = self::vars((string) $k);
            $out[] = Field::make(self::tplKey((string) $k), self::eventLabel((string) $k))->type('textarea')->max(3000)
                ->help('Kosongkan untuk memakai template default.' . ($vars ? ' Variabel: ' . implode(', ', array_map(fn ($v) => '{' . $v . '}', $vars)) : ''));
        }
        return $out;
    }

    public static function tplKey(string $event): string
    {
        return 'tpl_' . str_replace('.', '__', $event);
    }

    /** Data aksi template → templates[event] (hanya event yang dikirim). */
    public static function templatesFromData(array $catalog, array $data, array $current): array
    {
        $out = $current;
        foreach ($catalog as $k => $_) {
            $key = self::tplKey((string) $k);
            if (array_key_exists($key, $data)) $out[$k] = trim((string) $data[$key]);
        }
        return array_filter($out, fn ($v) => is_string($v) && $v !== '');
    }

    // ── Opsi remote (dibaca saat select dibuka; cache singkat) ───────────────
    /**
     * Chat Telegram terdeteksi (getUpdates) dari bot token saluran Telegram yang sudah tersimpan.
     * @param iterable<Model> $channels saluran telegram dalam scope user
     */
    public static function telegramChatOptions(iterable $channels, string $q): array
    {
        if (!class_exists(self::TELEGRAM) || !method_exists(self::TELEGRAM, 'detectChats')) return [];
        $out = [];
        $seen = [];
        foreach ($channels as $ch) {
            $token = (string) (self::cfg($ch)['bot_token'] ?? '');
            if ($token === '' || isset($seen[$token])) continue;
            $seen[$token] = true;
            $chats = Cache::remember('grpnotif:tg:' . sha1($token), 60, function () use ($token) {
                try {
                    return array_values((array) app(self::TELEGRAM)->detectChats($token));
                } catch (\Throwable) {
                    return [];
                }
            });
            foreach ($chats as $c) {
                $id = (string) ($c['id'] ?? '');
                if ($id === '') continue;
                $label = trim((string) ($c['title'] ?? '')) ?: $id;
                $out[$id] = ['value' => $id, 'label' => $label . ' (' . ($c['type'] ?? 'chat') . ') · ' . $id];
            }
        }
        return self::filterOptions(array_values($out), $q);
    }

    /** Grup WA dari satu gateway (WhatsappService::listGroups) → opsi; $valueFn(group) = value. */
    public static function waGroupOptions(?Model $gateway, ?string $sessionId, string $cacheKey, \Closure $valueFn, string $suffix = ''): array
    {
        $svc = \App\Services\WhatsappService::class;
        if (!method_exists($svc, 'listGroups')) return [];
        $groups = Cache::remember('grpnotif:wa:' . $cacheKey, 60, function () use ($svc, $gateway, $sessionId) {
            try {
                return array_values((array) app($svc)->listGroups($gateway, $sessionId));
            } catch (\Throwable) {
                return [];
            }
        });
        $out = [];
        foreach ($groups as $g) {
            $jid = (string) ($g['id'] ?? '');
            if ($jid === '') continue;
            $name = trim((string) ($g['name'] ?? '')) ?: $jid;
            $out[] = ['value' => $valueFn($g), 'label' => $name . (isset($g['participants']) ? ' · ' . (int) $g['participants'] . ' anggota' : '') . $suffix];
        }
        return $out;
    }

    public static function filterOptions(array $opts, string $q): array
    {
        if ($q === '') return $opts;
        return array_values(array_filter($opts, fn ($o) => mb_stripos((string) $o['label'], $q) !== false || mb_stripos((string) $o['value'], $q) !== false));
    }

    public static function supportsGroups(?Model $gateway): bool
    {
        $svc = \App\Services\WhatsappService::class;
        if (!method_exists($svc, 'supportsGroups')) {
            return $gateway === null || in_array((string) ($gateway->provider ?? ''), ['local', 'fonnte'], true);
        }
        try {
            return (bool) app($svc)->supportsGroups($gateway);
        } catch (\Throwable) {
            return false;
        }
    }
}
