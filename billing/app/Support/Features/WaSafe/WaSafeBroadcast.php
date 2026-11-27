<?php

namespace App\Support\Features\WaSafe;

use App\Models\Customer;
use App\Models\WaBroadcast;
use App\Models\WaBroadcastItem;
use App\Models\WhatsappGateway;
use App\Models\WhatsappLog;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Antrian broadcast WA Mode Aman.
 *  - queue():     dipanggil sumber broadcast massal → simpan penerima + teks acak (tanpa kirim).
 *  - run():       dipanggil command wa:broadcast-run tiap menit → kirim sesuai aturan
 *                 (kuota harian, jeda acak global, gate balasan per batch).
 *  - markReply(): dipanggil saat ada pesan masuk → tandai penerima sudah membalas.
 * Antrian per perusahaan (koneksi mysql / mysql_b); kuota & jeda dihitung gabungan karena
 * nomor pengirim (gateway) sama untuk kedua perusahaan.
 */
final class WaSafeBroadcast
{
    /** Batas waktu satu run (detik) — scheduler tiap menit. */
    public const RUN_BUDGET = 50;

    /** false → runner tidak pernah tidur (tes); berhenti bila harus menunggu jeda. */
    public static bool $sleepEnabled = true;

    /** Penidur yang bisa diganti (detik). null → sleep() asli. */
    public static ?\Closure $sleeper = null;

    public const SOURCES = [
        'whatsapp_broadcast' => 'Broadcast WhatsApp',
        'announcement'       => 'Pengumuman',
        'isolir'             => 'Broadcast Isolir',
        'incident'           => 'Insiden / Gangguan',
    ];

    // ── Antrian ──────────────────────────────────────────────────────────────

    /**
     * Masukkan broadcast ke antrian. $recipients: list ['phone','message', 'customer_id'?, 'name'?].
     * Nomor dinormalisasi (62…) & nomor ganda dikirim sekali. Teks final diacak per penerima.
     */
    public static function queue(string $source, string $title, string $message, array $recipients,
        ?WhatsappGateway $gateway = null, string $notificationType = '', ?string $conn = null): WaBroadcast
    {
        $conn ??= DB::getDefaultConnection();
        $cfg  = WaSafe::config();
        $render = WaSafeText::uniqueRenderer($cfg['reply_cta']);

        $rows = [];
        $seen = [];
        $now  = now();
        foreach ($recipients as $r) {
            $phone = Customer::normalizePhoneNumber((string) ($r['phone'] ?? ''));
            if ($phone === '' || strlen($phone) < 9 || isset($seen[$phone])) continue;
            $seen[$phone] = true;
            $name = isset($r['name']) ? (string) $r['name'] : null;
            $rows[] = [
                'customer_id' => $r['customer_id'] ?? null,
                'phone'       => $phone,
                'name'        => $name !== null ? mb_substr($name, 0, 190) : null,
                'message'     => $render((string) ($r['message'] ?? $message), $name),
                'status'      => 'pending',
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $b = WaBroadcast::on($conn)->create([
            'source'            => $source,
            'title'             => mb_substr($title, 0, 190),
            'message'           => $message,
            'gateway_id'        => $gateway?->id,
            'notification_type' => $notificationType !== '' ? $notificationType : null,
            'status'            => $rows ? 'queued' : 'done',
            'total'             => count($rows),
            'current_batch'     => 1,
            'created_by'        => auth()->id(),
            'finished_at'       => $rows ? null : $now,
        ]);
        foreach (array_chunk($rows, 500) as $chunk) {
            foreach ($chunk as &$row) $row['broadcast_id'] = $b->id;
            unset($row);
            DB::connection($conn)->table('wa_broadcast_items')->insert($chunk);
        }
        return $b;
    }

    /** Redirect balik dengan pesan standar "masuk antrian" + tautan ke halaman antrian. */
    public static function redirectQueued(WaBroadcast $b, ?RedirectResponse $to = null): RedirectResponse
    {
        $to ??= back();
        $url = null;
        try { $url = route('whatsapp.safe.queue'); } catch (\Throwable) {}
        return $to->with('success', self::queuedMessage($b))->with('wa_safe_link', $url);
    }

    public static function queuedMessage(WaBroadcast $b): string
    {
        return "Broadcast masuk antrian Mode Aman ({$b->total} penerima). Pantau di Antrian Broadcast.";
    }

    // ── Balasan ──────────────────────────────────────────────────────────────

    /**
     * Pesan masuk dari $phone → tandai item broadcast terbaru (terkirim ≤ 3 hari, belum dibalas).
     * Murah (index phone+sent_at), tidak pernah melempar, no-op bila tabel belum ada.
     */
    public static function markReply(string $phone): bool
    {
        try {
            $phone = Customer::normalizePhoneNumber($phone);
            if ($phone === '') return false;
            foreach (self::connections() as $conn) {
                if (!WaSafe::ready($conn)) continue;
                $db = DB::connection($conn);
                $item = $db->table('wa_broadcast_items')
                    ->where('phone', $phone)
                    ->where('sent_at', '>=', now()->subDays(3))
                    ->where('status', 'sent')
                    ->whereNull('replied_at')
                    ->orderByDesc('sent_at')->orderByDesc('id')
                    ->first(['id', 'broadcast_id']);
                if (!$item) continue;
                $n = $db->table('wa_broadcast_items')->where('id', $item->id)->whereNull('replied_at')
                    ->update(['replied_at' => now(), 'updated_at' => now()]);
                if ($n) $db->table('wa_broadcasts')->where('id', $item->broadcast_id)->increment('replied');
                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('[WaSafe] markReply gagal: ' . $e->getMessage());
        }
        return false;
    }

    // ── Runner ───────────────────────────────────────────────────────────────

    /** Koneksi perusahaan yang dikelola (single-company → hanya A). */
    public static function connections(): array
    {
        $out = [];
        $list = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        foreach ($list as $conn) {
            if (config("database.connections.{$conn}")) $out[] = $conn;
        }
        return $out;
    }

    /** Awal hari ini (WIB) dalam timezone aplikasi. */
    public static function todayStart(): Carbon
    {
        return now('Asia/Jakarta')->startOfDay()->setTimezone(config('app.timezone', 'Asia/Jakarta'));
    }

    /** Jumlah pesan broadcast Mode Aman terkirim hari ini (semua perusahaan). */
    public static function sentToday(): int
    {
        $start = self::todayStart();
        $n = 0;
        foreach (self::connections() as $conn) {
            if (!WaSafe::ready($conn)) continue;
            try {
                $n += DB::connection($conn)->table('wa_broadcast_items')
                    ->where('status', 'sent')->where('sent_at', '>=', $start)->count();
            } catch (\Throwable) {}
        }
        return $n;
    }

    /** Waktu paling awal pesan berikutnya boleh dikirim (jeda acak, gabungan semua perusahaan). */
    public static function globalNextSendAt(): ?Carbon
    {
        $max = null;
        foreach (self::connections() as $conn) {
            if (!WaSafe::ready($conn)) continue;
            try {
                $v = DB::connection($conn)->table('wa_broadcasts')->whereIn('status', ['queued', 'running'])->max('next_send_at');
            } catch (\Throwable) { $v = null; }
            if ($v) {
                $c = Carbon::parse($v);
                if (!$max || $c->gt($max)) $max = $c;
            }
        }
        return $max;
    }

    /**
     * Status batch berjalan suatu broadcast.
     * @return array{batch:int, sent:int, replies:int, need:int, open:bool, resume_at:?Carbon, last_sent_at:?Carbon}
     */
    public static function batchState(WaBroadcast $b, ?array $cfg = null): array
    {
        $cfg ??= WaSafe::config();
        $conn = $b->getConnectionName();
        $batch = max(1, (int) $b->current_batch);
        $q = fn () => WaBroadcastItem::on($conn)->where('broadcast_id', $b->id)->where('batch_no', $batch);
        $sent = $q()->where('status', 'sent')->count();
        $state = ['batch' => $batch, 'sent' => $sent, 'replies' => 0, 'need' => $cfg['min_replies'],
            'open' => true, 'resume_at' => null, 'last_sent_at' => null];
        if ($sent < $cfg['batch_size']) return $state;

        $state['replies'] = $q()->whereNotNull('replied_at')->count();
        $last = $q()->where('status', 'sent')->max('sent_at');
        $state['last_sent_at'] = $last ? Carbon::parse($last) : null;
        if ($state['replies'] >= $cfg['min_replies']) return $state;

        if ($cfg['reply_timeout_min'] > 0 && $state['last_sent_at']) {
            $state['resume_at'] = $state['last_sent_at']->copy()->addMinutes($cfg['reply_timeout_min']);
            if (now()->gte($state['resume_at'])) return $state;
        }
        $state['open'] = false;
        return $state;
    }

    /**
     * Satu putaran runner (scheduler tiap menit). Mengirim selama < RUN_BUDGET detik.
     * @return array{sent:int, failed:int, stop:string}
     */
    public static function run(?callable $log = null): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'stop' => 'idle'];
        $started = microtime(true);
        $cfg = WaSafe::config();
        $conns = array_values(array_filter(self::connections(), fn ($c) => WaSafe::ready($c)));
        if (!$conns) { $stats['stop'] = 'not_ready'; return $stats; }

        $guard = 0;
        while ($guard++ < 500) {
            if (microtime(true) - $started > self::RUN_BUDGET - 5) { $stats['stop'] = 'budget'; break; }

            // Broadcast aktif tertua per perusahaan (yang sudah habis → selesai).
            $candidates = [];
            foreach ($conns as $conn) {
                $b = self::activeBroadcast($conn);
                if ($b) $candidates[] = $b;
            }
            if (!$candidates) { $stats['stop'] = 'idle'; break; }

            if (self::sentToday() >= $cfg['daily_cap']) { $stats['stop'] = 'cap'; break; }

            // Gate balasan per batch; pilih yang paling lama tidak mengirim (bergantian A/B).
            $ready = [];
            foreach ($candidates as $b) {
                if (self::openGate($b, $cfg)) $ready[] = $b;
            }
            if (!$ready) { $stats['stop'] = 'waiting_replies'; break; }
            usort($ready, fn ($x, $y) => ($x->next_send_at?->timestamp ?? 0) <=> ($y->next_send_at?->timestamp ?? 0));
            $b = $ready[0];

            // Jeda acak global (nomor pengirim sama untuk kedua perusahaan).
            $next = self::globalNextSendAt();
            if ($next && now()->lt($next)) {
                $wait = (int) ceil(now()->diffInSeconds($next, true));
                $elapsed = microtime(true) - $started;
                if (!self::$sleepEnabled || $elapsed + $wait > self::RUN_BUDGET) { $stats['stop'] = 'delay'; break; }
                self::sleep(max(1, $wait));
                continue;
            }

            $ok = self::sendNext($b, $cfg, $log);
            if ($ok === null) continue;  // tidak ada item (sudah ditandai selesai)
            $ok ? $stats['sent']++ : $stats['failed']++;
        }
        return $stats;
    }

    /** Gate batch: true bila boleh kirim. Batch penuh & syarat terpenuhi → mulai batch berikutnya. */
    private static function openGate(WaBroadcast $b, array $cfg): bool
    {
        $st = self::batchState($b, $cfg);
        if (!$st['open']) return false;
        if ($st['sent'] >= $cfg['batch_size']) {
            $b->current_batch = $st['batch'] + 1;
            $b->save();
        }
        return true;
    }

    private static function sleep(int $seconds): void
    {
        if (self::$sleeper) { (self::$sleeper)($seconds); return; }
        sleep($seconds);
    }

    /** Broadcast queued/running tertua yang masih punya item pending; tandai selesai bila habis. */
    private static function activeBroadcast(string $conn): ?WaBroadcast
    {
        for ($i = 0; $i < 20; $i++) {
            $b = WaBroadcast::on($conn)->whereIn('status', ['queued', 'running'])->orderBy('id')->first();
            if (!$b) return null;
            $pending = WaBroadcastItem::on($conn)->where('broadcast_id', $b->id)->where('status', 'pending')->exists();
            if ($pending) {
                if ($b->status === 'queued') $b->update(['status' => 'running']);
                return $b;
            }
            self::finish($b);
        }
        return null;
    }

    private static function finish(WaBroadcast $b): void
    {
        $conn = $b->getConnectionName();
        $agg = WaBroadcastItem::on($conn)->where('broadcast_id', $b->id)
            ->selectRaw("SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) s, SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) f, SUM(CASE WHEN replied_at IS NOT NULL THEN 1 ELSE 0 END) r")
            ->first();
        $b->update([
            'status' => 'done', 'finished_at' => now(), 'next_send_at' => null,
            'sent' => (int) ($agg->s ?? $b->sent), 'failed' => (int) ($agg->f ?? $b->failed), 'replied' => (int) ($agg->r ?? $b->replied),
        ]);
    }

    /** Gateway efektif broadcast (tersimpan / default). */
    public static function gatewayFor(WaBroadcast $b): ?WhatsappGateway
    {
        return $b->gateway_id ? (WhatsappGateway::find($b->gateway_id) ?? WhatsappGateway::getDefault()) : WhatsappGateway::getDefault();
    }

    /** Kirim satu item berikutnya. null = tidak ada item; true/false = hasil kirim. */
    private static function sendNext(WaBroadcast $b, array $cfg, ?callable $log): ?bool
    {
        $conn = $b->getConnectionName();
        $item = WaBroadcastItem::on($conn)->where('broadcast_id', $b->id)->where('status', 'pending')->orderBy('id')->first();
        if (!$item) { self::finish($b); return null; }

        $gw = self::gatewayFor($b);
        $batch = max(1, (int) $b->current_batch);

        // Awal batch baru → simpan kontak penerima batch ini (best-effort, gateway lokal saja).
        if ($cfg['save_contact'] && (int) ($b->contacts_batch ?? 0) !== $batch) {
            self::saveContacts($b, $gw, $cfg['batch_size']);
            $b->contacts_batch = $batch;
            $b->save();
        }

        $beforeLogId = (int) (WhatsappLog::max('id') ?? 0);
        $ok = false;
        $error = null;
        try {
            $ok = app(WhatsappService::class)->send($item->phone, $item->message, $gw, (string) ($b->notification_type ?? ''));
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        if (!$ok && $error === null) {
            $error = WhatsappLog::where('id', '>', $beforeLogId)->where('phone', $item->phone)->orderByDesc('id')->value('response')
                ?: ($gw ? 'Gagal mengirim (saluran notifikasi dimatikan / gateway menolak).' : 'Tidak ada gateway WhatsApp aktif.');
        }

        $now = now();
        $item->update([
            'status'   => $ok ? 'sent' : 'failed',
            'batch_no' => $batch,
            'sent_at'  => $ok ? $now : null,
            'error'    => $ok ? null : mb_substr((string) $error, 0, 490),
        ]);

        $b->refresh();
        $b->next_send_at = $now->copy()->addSeconds(random_int($cfg['delay_min'], $cfg['delay_max']));
        if ($ok) {
            $b->sent = (int) $b->sent + 1;
            $b->last_error = null;
        } else {
            $b->failed = (int) $b->failed + 1;
            $b->last_error = mb_substr((string) $error, 0, 490);
        }
        if ($b->status === 'queued') $b->status = 'running';

        // Gateway bermasalah: 3 gagal berturut-turut → jeda otomatis (hindari menghabiskan antrian).
        if (!$ok) {
            $last3 = WaBroadcastItem::on($conn)->where('broadcast_id', $b->id)->whereIn('status', ['sent', 'failed'])
                ->orderByDesc('id')->limit(3)->pluck('status');
            if ($last3->count() === 3 && $last3->every(fn ($s) => $s === 'failed')) {
                $b->status = 'paused';
                $b->last_error = mb_substr('Dijeda otomatis: 3 pesan gagal berturut-turut. ' . $error, 0, 490);
            }
        }
        $b->save();

        $log && $log("[{$conn}] #{$b->id} → {$item->phone}: " . ($ok ? 'terkirim' : 'gagal (' . $error . ')'));
        return $ok;
    }

    /** Simpan nomor penerima batch berikutnya sebagai kontak di WA pengirim (gateway lokal). Tidak pernah melempar. */
    public static function saveContacts(WaBroadcast $b, ?WhatsappGateway $gw, int $limit): array
    {
        if (!$gw || $gw->provider !== 'local') return ['saved' => 0, 'supported' => false];
        try {
            $conn = $b->getConnectionName();
            $items = WaBroadcastItem::on($conn)->where('broadcast_id', $b->id)->where('status', 'pending')
                ->orderBy('id')->limit(max(1, $limit))->get(['customer_id', 'phone', 'name']);
            if ($items->isEmpty()) return ['saved' => 0, 'supported' => true];
            $codes = self::customerCodes($conn, $items->pluck('customer_id')->filter()->all());
            $contacts = $items->map(fn ($i) => [
                'phone' => $i->phone,
                'name'  => self::contactName($i->name, $codes[$i->customer_id] ?? null, $i->phone),
            ])->values()->all();

            $url = rtrim((string) config('services.wa_gateway.url', 'http://localhost:3001'), '/');
            $r = Http::withHeaders(['x-api-key' => (string) config('services.wa_gateway.key', '')])
                ->timeout(10)->post("{$url}/api/contacts", ['contacts' => $contacts]);
            return ['saved' => (int) $r->json('saved', 0), 'supported' => (bool) $r->json('supported', false)];
        } catch (\Throwable $e) {
            Log::info('[WaSafe] simpan kontak dilewati: ' . $e->getMessage());
            return ['saved' => 0, 'supported' => false];
        }
    }

    // ── Tampilan ─────────────────────────────────────────────────────────────

    /** Teks status ramah untuk halaman antrian. */
    public static function stateText(WaBroadcast $b, ?array $cfg = null, ?int $sentToday = null): string
    {
        $cfg ??= WaSafe::config();
        switch ($b->status) {
            case 'done':      return 'Selesai' . ($b->finished_at ? ' pukul ' . $b->finished_at->format('H:i') : '');
            case 'cancelled': return 'Dibatalkan';
            case 'paused':    return 'Dijeda' . ($b->last_error ? ' — ' . $b->last_error : '');
        }
        $sentToday ??= self::sentToday();
        if ($sentToday >= $cfg['daily_cap']) {
            return "Kuota hari ini habis ({$sentToday}/{$cfg['daily_cap']}), lanjut besok";
        }
        $st = self::batchState($b, $cfg);
        if (!$st['open']) {
            $txt = "Menunggu balasan batch {$st['batch']} ({$st['replies']}/{$st['need']})";
            return $txt . ($st['resume_at']
                ? ' — lanjut otomatis pukul ' . $st['resume_at']->format('H:i')
                : ' — menunggu sampai cukup balasan');
        }
        if ($b->status === 'queued') return 'Dalam antrian';
        if ($b->next_send_at && now()->lt($b->next_send_at)) {
            return "Mengirim batch {$st['batch']} — pesan berikutnya ±" . $b->next_send_at->format('H:i:s');
        }
        return "Mengirim batch {$st['batch']}";
    }

    // ── Kontak (.vcf) ────────────────────────────────────────────────────────

    public static function contactName(?string $name, ?string $code, string $phone): string
    {
        $name = trim((string) $name);
        if ($name === '') $name = $phone;
        return $code ? "{$name} ({$code})" : $name;
    }

    /** customers.id → customers.customer_id (kode pelanggan). */
    public static function customerCodes(string $conn, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $out += DB::connection($conn)->table('customers')->whereIn('id', $chunk)->pluck('customer_id', 'id')->all();
        }
        return $out;
    }

    /** vCard 3.0 dari list ['name','phone']. */
    public static function vcard(iterable $contacts): string
    {
        $esc = fn (string $v) => str_replace(["\\", ',', ';', "\r", "\n"], ["\\\\", '\\,', '\\;', '', ' '], $v);
        $out = '';
        foreach ($contacts as $c) {
            $phone = Customer::normalizePhoneNumber((string) ($c['phone'] ?? ''));
            if ($phone === '') continue;
            $name = $esc((string) ($c['name'] ?? $phone));
            $out .= "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:{$name}\r\nN:{$name};;;;\r\nTEL;TYPE=CELL:+{$phone}\r\nEND:VCARD\r\n";
        }
        return $out;
    }
}
