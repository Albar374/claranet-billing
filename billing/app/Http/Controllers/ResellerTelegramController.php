<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Reseller;
use App\Services\ResellerTelegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Portal Reseller → Integrasi → Telegram Bot.
 *
 * Mitra memasang bot Telegram miliknya sendiri (token dari @BotFather). Pelanggan & teknisi mitra
 * menautkan Telegram mereka lewat deep link `https://t.me/<bot>?start=<kode>`; update bot diambil
 * lewat polling (ResellerTelegram::poll — scheduler tiap menit atau tombol "Sinkronkan").
 * Semua logika bot ada di App\Services\ResellerTelegram; controller ini hanya form & tampilan.
 * Konfigurasi disimpan di resellers.telegram_bot_config, template di resellers.telegram_templates
 * (kosong / sama dengan default = pakai default), tautan di reseller_telegram_links.
 */
class ResellerTelegramController extends Controller
{
    /** Sama dengan ResellerPortalController::reseller(). */
    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    private static function cfg(Reseller $r): array
    {
        return (array) ($r->telegram_bot_config ?? []);
    }

    /** Teks normal untuk perbandingan template (abaikan beda CRLF/LF & spasi tepi). */
    private static function normalize(string $s): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $s));
    }

    // ── Konfigurasi bot ─────────────────────────────────────────────────────

    public function config()
    {
        $r     = $this->reseller();
        $cfg   = self::cfg($r);
        $links = $r->telegramLinks()->orderByDesc('linked_at')->get();
        $counts = [
            'customer' => $links->where('linkable_type', 'customer')->count(),
            'teknisi'  => $links->where('linkable_type', 'teknisi')->count(),
        ];
        $names = $this->linkNames($r, $links);
        return view('reseller_portal.config-telegram', compact('r', 'cfg', 'links', 'counts', 'names'));
    }

    public function save(Request $request)
    {
        $r = $this->reseller();
        $request->validate([
            'token'          => ['nullable', 'string', 'max:100', 'regex:/^\d+:[A-Za-z0-9_-]+$/'],
            'enabled'        => 'nullable|boolean',
            'customer_notif' => 'nullable|boolean',
            'teknisi_notif'  => 'nullable|boolean',
        ], [
            'token.regex' => 'Format token bot tidak valid. Contoh: 123456789:AAH...',
        ]);

        // Pertahankan kunci lain (mis. last_update_id dipakai polling), timpa yang dikelola form ini.
        $cfg      = self::cfg($r);
        $token    = trim((string) $request->input('token', ''));
        $notice   = '';
        $oldUser  = (string) ($cfg['username'] ?? '');

        if ($token !== '' && $token !== (string) ($cfg['token'] ?? '')) {
            $me = ResellerTelegram::verifyToken($token);
            if (!$me) {
                return back()->withInput()->withErrors(['token' => 'Token bot ditolak Telegram. Periksa kembali token dari @BotFather.']);
            }
            $cfg['token']          = $token;
            $cfg['username']       = (string) ($me['username'] ?? '');
            $cfg['bot_name']       = (string) ($me['bot_name'] ?? '');
            $cfg['last_update_id'] = 0; // bot baru → mulai polling dari awal

            // Bot hanya bisa mengirim ke chat yang pernah menekan Start di bot tsb. Ganti bot →
            // tautan lama tidak bisa dipakai lagi, jadi dihapus agar status "tertaut" tidak menyesatkan.
            if ($oldUser !== '' && strcasecmp($oldUser, $cfg['username']) !== 0) {
                $deleted = $r->telegramLinks()->delete();
                if ($deleted > 0) {
                    $notice = " Bot diganti: {$deleted} tautan lama dihapus, pelanggan & teknisi perlu menautkan ulang ke @{$cfg['username']}.";
                }
            }
        }

        $cfg['enabled']        = $request->boolean('enabled');
        $cfg['customer_notif'] = $request->boolean('customer_notif');
        $cfg['teknisi_notif']  = $request->boolean('teknisi_notif');

        if ($cfg['enabled'] && trim((string) ($cfg['token'] ?? '')) === '') {
            return back()->withInput()->withErrors(['token' => 'Isi token bot terlebih dahulu sebelum mengaktifkan Telegram.']);
        }

        $r->update(['telegram_bot_config' => $cfg]);
        return back()->with('success', 'Konfigurasi Telegram bot berhasil disimpan.' . $notice);
    }

    /** Ambil update bot sekarang (tautan baru / /stop) tanpa menunggu scheduler. */
    public function sync()
    {
        $r = $this->reseller();
        if (trim((string) (self::cfg($r)['token'] ?? '')) === '') {
            return back()->with('error', 'Token bot belum diisi.');
        }
        $n = ResellerTelegram::poll($r);
        return back()->with('success', $n > 0
            ? "Sinkronisasi selesai: {$n} pesan baru diproses."
            : 'Sinkronisasi selesai: tidak ada pesan baru.');
    }

    /** Kirim pesan tes ke chat tertaut tertentu (link_id / chat_id) atau ke tautan pertama. */
    public function test(Request $request)
    {
        $r = $this->reseller();
        $request->validate([
            'chat_id' => 'nullable|string|max:40',
            'link_id' => 'nullable|integer',
        ]);
        $cfg = self::cfg($r);
        if (trim((string) ($cfg['token'] ?? '')) === '') {
            return back()->with('error', 'Token bot belum diisi.');
        }

        $q = $r->telegramLinks();
        if ($request->filled('link_id')) {
            $q->whereKey((int) $request->input('link_id'));
        } elseif ($request->filled('chat_id')) {
            $q->where('chat_id', (string) $request->input('chat_id'));
        } else {
            $q->orderByDesc('linked_at');
        }
        $link   = $q->first();
        $chatId = $link?->chat_id ?? ($request->filled('chat_id') ? (string) $request->input('chat_id') : null);
        if (!$chatId) {
            return back()->with('error', 'Belum ada Telegram yang tertaut. Bagikan link tautan ke pelanggan/teknisi lalu klik Sinkronkan.');
        }

        $html = '<b>Pesan tes</b>' . "\n\n"
              . 'Bot Telegram ' . htmlspecialchars($r->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
              . ' berhasil terhubung. Notifikasi akan dikirim ke chat ini.' . "\n"
              . '<i>' . now()->format('d/m/Y H:i') . '</i>';
        $ok = ResellerTelegram::sendTo($r, (string) $chatId, $html);

        return back()->with($ok ? 'success' : 'error', $ok
            ? 'Pesan tes terkirim ke chat ' . $chatId . '.'
            : 'Pesan tes gagal dikirim. Pastikan token benar dan penerima belum memblokir bot.');
    }

    /** Hapus tautan (chat tidak lagi menerima notifikasi). */
    public function unlink(int $link)
    {
        $r   = $this->reseller();
        $row = $r->telegramLinks()->whereKey($link)->first();
        abort_unless($row, 404, 'Tautan tidak ditemukan.');
        $row->delete();
        return back()->with('success', 'Tautan Telegram dihapus.');
    }

    // ── Template pesan ──────────────────────────────────────────────────────

    public function templates()
    {
        $r      = $this->reseller();
        $types  = ResellerTelegram::templateTypes();
        $stored = (array) ($r->telegram_templates ?? []);
        $current = [];
        foreach ($types as $key => $meta) {
            $current[$key] = $stored[$key] ?? $meta['default'];
        }
        $custom = array_keys(array_intersect_key($stored, $types));
        return view('reseller_portal.telegram-templates', compact('r', 'types', 'current', 'custom'));
    }

    public function templatesSave(Request $request)
    {
        $r     = $this->reseller();
        $types = ResellerTelegram::templateTypes();
        $rules = [];
        foreach ($types as $k => $_) $rules["templates.$k"] = 'nullable|string|max:4000';
        $data = $request->validate($rules);

        // Kosong atau sama persis dengan default → tidak disimpan (ikut default, termasuk bila default berubah).
        $clean = [];
        foreach (($data['templates'] ?? []) as $k => $body) {
            if (!array_key_exists($k, $types)) continue;
            $body = self::normalize((string) $body);
            if ($body === '' || $body === self::normalize((string) ($types[$k]['default'] ?? ''))) continue;
            $clean[$k] = $body;
        }
        $r->update(['telegram_templates' => empty($clean) ? null : $clean]);
        return back()->with('success', 'Template Telegram berhasil disimpan.');
    }

    // ── Tautan pelanggan & teknisi ─────────────────────────────────────────

    public function links(Request $request)
    {
        $r     = $this->reseller();
        $cfg   = self::cfg($r);
        $links = $r->telegramLinks()->orderByDesc('linked_at')->get();
        $names = $this->linkNames($r, $links);

        $customers = Customer::where('reseller_id', $r->id)->orderBy('name')
            ->get(['id', 'customer_id', 'name', 'whatsapp']);
        $teknisi = $r->teknisi()->orderBy('name')->get();

        // Generator: ?type=customer|teknisi&id=N → deep link milik target (hanya milik reseller ini).
        $gen  = null;
        $type = (string) $request->query('type', '');
        $id   = (int) $request->query('id', 0);
        if (in_array($type, ['customer', 'teknisi'], true) && $id > 0) {
            $target = $type === 'customer' ? $customers->firstWhere('id', $id) : $teknisi->firstWhere('id', $id);
            if ($target) {
                $phone = $type === 'customer' ? ($target->whatsapp ?? null) : ($target->phone ?? null);
                $gen = [
                    'type'   => $type,
                    'id'     => $id,
                    'name'   => (string) $target->name,
                    'code'   => $type === 'customer' ? ($target->customer_id ?? null) : null,
                    'url'    => ResellerTelegram::deepLink($r, $type, $id),
                    'phone'  => $phone ? preg_replace('/\D+/', '', (string) $phone) : null,
                    'linked' => $links->first(fn ($l) => $l->linkable_type === $type && (int) $l->linkable_id === $id),
                ];
            }
        }

        return view('reseller_portal.telegram-links', compact('r', 'cfg', 'links', 'names', 'customers', 'teknisi', 'gen'));
    }

    /**
     * Nama tampilan tiap tautan: [link_id => ['name' => .., 'sub' => ..]].
     * Pelanggan = customers.reseller_id; teknisi = User di pivot reseller_teknisi ($r->teknisi()).
     */
    private function linkNames(Reseller $r, $links): array
    {
        $custIds = $links->where('linkable_type', 'customer')->pluck('linkable_id')->unique()->all();
        $tekIds  = $links->where('linkable_type', 'teknisi')->pluck('linkable_id')->unique()->all();

        $customers = $custIds
            ? Customer::where('reseller_id', $r->id)->whereIn('id', $custIds)->get(['id', 'customer_id', 'name'])->keyBy('id')
            : collect();
        $teknisi = $tekIds
            ? $r->teknisi()->whereIn('users.id', $tekIds)->get()->keyBy('id')
            : collect();

        $out = [];
        foreach ($links as $l) {
            if ($l->linkable_type === 'customer') {
                $c = $customers->get((int) $l->linkable_id);
                $out[$l->id] = ['name' => $c?->name ?? 'Pelanggan #' . $l->linkable_id, 'sub' => $c?->customer_id, 'missing' => !$c];
            } else {
                $u = $teknisi->get((int) $l->linkable_id);
                $out[$l->id] = ['name' => $u?->name ?? 'Teknisi #' . $l->linkable_id, 'sub' => $u?->email, 'missing' => !$u];
            }
        }
        return $out;
    }
}
