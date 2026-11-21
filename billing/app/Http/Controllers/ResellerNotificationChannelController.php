<?php

namespace App\Http\Controllers;

use App\Models\GroupChannel;
use App\Models\GroupChannelLog;
use App\Models\Reseller;
use App\Services\GroupNotifier;
use App\Services\TelegramService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Portal Mitra → Notifikasi Grup.
 *
 * Mitra mengelola saluran notifikasi (grup Telegram / grup WhatsApp) untuk tiket
 * MILIKNYA SENDIRI + setoran. Semua saluran yang dibuat di sini selalu
 * owner_type='reseller' & reseller_id = mitra yang login; setiap aksi atas
 * {channel} dicek kepemilikannya.
 *
 * WhatsApp grup hanya lewat gateway WA milik mitra (reseller.whatsapp_gateway_config):
 * Fonnte milik mitra atau sesi WhatsApp (scan QR) milik mitra sendiri (ResellerWaSession),
 * dan hanya bila WhatsappService menyediakan forReseller() + dukungan grup.
 */
class ResellerNotificationChannelController extends Controller
{
    /** Jenis tiket yang relevan untuk mitra. */
    public const TICKET_TYPES = [
        'gangguan'   => 'Gangguan',
        'pemasangan' => 'Pemasangan',
        'survey'     => 'Survey',
        'dismantle'  => 'Dismantle',
    ];

    public const PRIORITIES = [
        'low'      => 'Rendah',
        'medium'   => 'Sedang',
        'high'     => 'Tinggi',
        'critical' => 'Kritis',
    ];

    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    /** Koneksi perusahaan aktif — reseller_id hanya unik per database perusahaan. */
    private function conn(): string
    {
        return DB::getDefaultConnection();
    }

    /** Query saluran milik mitra yang login (owner reseller + reseller_id + perusahaan yang sama). */
    private function ownQuery(Reseller $r)
    {
        return GroupChannel::where('owner_type', 'reseller')
            ->where('reseller_id', $r->id)
            ->where('company_conn', $this->conn());
    }

    /** Pastikan saluran milik mitra yang login (404 agar id saluran lain tidak bocor). */
    private function owned(GroupChannel $channel, Reseller $r): GroupChannel
    {
        abort_unless(
            $channel->owner_type === 'reseller'
                && (int) $channel->reseller_id === (int) $r->id
                && (string) $channel->company_conn === $this->conn(),
            404
        );
        return $channel;
    }

    /** Event yang boleh dipilih mitra: hanya tiket.* + setoran.* dari katalog CORE. */
    private function eventCatalog(): array
    {
        $all = [];
        try {
            $all = (array) GroupNotifier::eventCatalog();
        } catch (\Throwable) {
            $all = [];
        }
        return array_filter(
            $all,
            fn ($meta, $key) => (str_starts_with((string) $key, 'ticket.') || str_starts_with((string) $key, 'setoran.'))
                && (!is_array($meta) || !array_key_exists('reseller', $meta) || !empty($meta['reseller'])),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Status ketersediaan WA grup untuk mitra.
     * @return array{ok:bool, reason:string, provider:?string, gateway:mixed}
     */
    private function waAvailability(Reseller $r): array
    {
        $cfg      = (array) ($r->whatsapp_gateway_config ?? []);
        $provider = $cfg['provider'] ?? null;
        $out = ['ok' => false, 'reason' => '', 'provider' => $provider, 'gateway' => null];

        $notReady = 'Gateway WhatsApp mitra belum diatur / tidak mendukung grup. WhatsApp grup untuk mitra memerlukan WhatsApp milik mitra sendiri (scan QR / Lokal) atau Fonnte — atur di menu Integrasi → WhatsApp Gateway, atau gunakan Telegram.';
        if (!method_exists(WhatsappService::class, 'forReseller')
            || !method_exists(WhatsappService::class, 'supportsGroups')
            || !method_exists(WhatsappService::class, 'listGroups')) {
            $out['reason'] = 'Notifikasi ke grup WhatsApp untuk mitra belum tersedia di versi ini.';
            return $out;
        }

        // Fonnte (token/perangkat milik mitra) atau 'local' = sesi Baileys MILIK MITRA sendiri
        // (session id reseller-*, lihat ResellerWaSession) — tidak pernah sesi/gateway ISP.
        $prov = strtolower(trim((string) $provider));
        if (!in_array($prov, ['fonnte', 'local'], true)) {
            $out['reason'] = $notReady;
            return $out;
        }
        if ($prov === 'local') {
            if (!class_exists(\App\Services\ResellerWaSession::class)) {
                $out['reason'] = 'WhatsApp milik mitra (scan QR) belum tersedia di versi ini. Gunakan Telegram atau Fonnte.';
                return $out;
            }
            if (!\App\Services\ResellerWaSession::isConnected($r)) {
                $out['reason'] = 'WhatsApp milik Anda belum terhubung. Scan QR di menu Integrasi → WhatsApp Gateway terlebih dahulu, atau gunakan Telegram.';
                return $out;
            }
        }

        try {
            $gw = WhatsappService::forReseller($r);
            if (!$gw || strtolower((string) $gw->provider) !== $prov || !app(WhatsappService::class)->supportsGroups($gw)) {
                $out['reason'] = $notReady;
                return $out;
            }
            if ($prov === 'local') {
                // Paksa sesi milik mitra (jangan pernah jatuh ke sesi ISP / sesi connected pertama).
                $gw->extra = array_merge((array) ($gw->extra ?? []), [
                    'session_id'  => \App\Services\ResellerWaSession::sessionId($r),
                    'reseller_id' => $r->id,
                ]);
            }
            $out['ok'] = true;
            $out['gateway'] = $gw;
        } catch (\Throwable $e) {
            $out['reason'] = 'Gateway WhatsApp mitra tidak bisa dipakai: ' . $e->getMessage();
        }
        return $out;
    }

    // ── Halaman ──────────────────────────────────────────────────────────────

    public function index()
    {
        $r = $this->reseller();
        $channels = $this->ownQuery($r)
            ->orderBy('name')
            ->get();

        $logs = collect();
        if ($channels->isNotEmpty()) {
            $logs = GroupChannelLog::whereIn('channel_id', $channels->pluck('id'))
                ->orderByDesc('id')
                ->limit(30)
                ->get();
        }

        $wa = $this->waAvailability($r);
        unset($wa['gateway']);

        return view('reseller_portal.notif-groups', [
            'r'           => $r,
            'channels'    => $channels,
            'logs'        => $logs,
            'catalog'     => $this->eventCatalog(),
            'ticketTypes' => self::TICKET_TYPES,
            'priorities'  => self::PRIORITIES,
            'wa'          => $wa,
        ]);
    }

    private function validated(Request $request, Reseller $r, ?GroupChannel $existing = null): array
    {
        $wa = $this->waAvailability($r);
        $types = ['telegram'];
        if ($wa['ok']) $types[] = 'whatsapp_group'; // Fonnte / WA scan QR milik mitra (lihat waAvailability)

        $catalog = $this->eventCatalog();

        $data = $request->validate([
            'name'                 => 'required|string|max:100',
            'type'                 => ['required', Rule::in($types)],
            'bot_token'            => [Rule::requiredIf(fn () => $request->input('type') === 'telegram' && !($existing && $existing->type === 'telegram')), 'nullable', 'string', 'max:200'],
            'chat_id'              => ['required_if:type,telegram', 'nullable', 'string', 'max:50', 'regex:/^(-?\d+|@[A-Za-z0-9_]{4,})$/'],
            'thread_id'            => 'nullable|integer|min:1',
            'group_jid'            => ['required_if:type,whatsapp_group', 'nullable', 'string', 'max:100', 'regex:/^[0-9\-]+@g\.us$/'],
            'group_name'           => 'nullable|string|max:150',
            'events'               => 'required|array|min:1',
            'events.*'             => ['string', Rule::in(array_keys($catalog))],
            'ticket_types'         => 'nullable|array',
            'ticket_types.*'       => ['string', Rule::in(array_keys(self::TICKET_TYPES))],
            'priorities'           => 'nullable|array',
            'priorities.*'         => ['string', Rule::in(array_keys(self::PRIORITIES))],
            'overdue_hours'        => 'nullable|integer|min:1|max:720',
            'include_link'         => 'nullable|boolean',
            'is_active'            => 'nullable|boolean',
            'templates'            => 'nullable|array',
            'templates.*'          => 'nullable|string|max:3000',
        ], [
            'events.required'      => 'Pilih minimal satu event.',
            'chat_id.regex'        => 'Chat ID Telegram berupa angka (mis. -1001234567890) atau @username channel.',
            'group_jid.regex'      => 'ID grup WhatsApp harus berakhiran @g.us.',
            'bot_token.required'   => 'Bot token Telegram wajib diisi.',
            'type.in'              => $wa['ok'] ? 'Jenis saluran tidak tersedia.' : ($wa['reason'] ?: 'Jenis saluran tidak tersedia.'),
        ]);

        $old = [];
        if ($existing) {
            try { $old = (array) ($existing->config ?? []); } catch (\Throwable) { $old = []; }
        }

        if ($data['type'] === 'telegram') {
            $token = trim((string) ($data['bot_token'] ?? ''));
            if ($token === '' && ($old['bot_token'] ?? '') !== '' && $existing?->type === 'telegram') {
                $token = $old['bot_token']; // kosong = pertahankan token lama
            }
            $config = array_filter([
                'bot_token' => $token,
                'chat_id'   => trim((string) $data['chat_id']),
                'thread_id' => !empty($data['thread_id']) ? (int) $data['thread_id'] : null,
            ], fn ($v) => $v !== null && $v !== '');
        } else {
            // Hanya group_jid/group_name (+provider utk tampilan). Gateway dibangun ulang
            // oleh CORE via WhatsappService::forReseller() saat kirim — tanpa gateway_id.
            $config = array_filter([
                'provider'   => $wa['provider'] ?? ($old['provider'] ?? null),
                'group_jid'  => trim((string) $data['group_jid']),
                'group_name' => trim((string) ($data['group_name'] ?? '')) ?: null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        $templates = [];
        foreach ((array) ($data['templates'] ?? []) as $k => $v) {
            if (isset($catalog[$k]) && in_array($k, $data['events'], true) && trim((string) $v) !== '') {
                $templates[$k] = (string) $v;
            }
        }

        return [
            'name'       => $data['name'],
            'type'       => $data['type'],
            'owner_type' => 'reseller',
            'reseller_id'=> $r->id,
            'company_conn' => $this->conn(),
            'config'     => $config,
            'events'     => array_values(array_unique($data['events'])),
            'filters'    => [
                'ticket_types'   => array_values($data['ticket_types'] ?? []),
                'priorities'     => array_values($data['priorities'] ?? []),
                'zone_ids'       => [],
                'reseller_scope' => 'reseller',
                'reseller_ids'   => [$r->id],
            ],
            'templates'  => $templates ?: null,
            'options'    => [
                'overdue_hours' => (int) ($data['overdue_hours'] ?? 24),
                'include_link'  => $request->boolean('include_link', true),
                'silent'        => false,
            ],
            'is_active'  => $request->boolean('is_active', true),
        ];
    }

    public function store(Request $request)
    {
        $r = $this->reseller();
        session()->forget('notif_edit_id');
        $attrs = $this->validated($request, $r);
        $attrs['created_by'] = Auth::id();
        GroupChannel::create($attrs);
        return redirect()->route('reseller.notif-groups')->with('success', 'Saluran notifikasi "' . $attrs['name'] . '" ditambahkan.');
    }

    public function update(Request $request, GroupChannel $channel)
    {
        $r = $this->reseller();
        $this->owned($channel, $r);
        session()->flash('notif_edit_id', $channel->id); // agar modal edit terbuka lagi bila validasi gagal
        $channel->update($this->validated($request, $r, $channel));
        return redirect()->route('reseller.notif-groups')->with('success', 'Saluran notifikasi diperbarui.');
    }

    public function destroy(GroupChannel $channel)
    {
        $r = $this->reseller();
        $this->owned($channel, $r)->delete();
        return redirect()->route('reseller.notif-groups')->with('success', 'Saluran notifikasi dihapus.');
    }

    public function test(Request $request, GroupChannel $channel)
    {
        $r = $this->reseller();
        $this->owned($channel, $r);

        if ($channel->type === 'whatsapp_group' && !$this->waAvailability($r)['ok']) {
            $res = ['ok' => false, 'error' => 'Gateway WhatsApp mitra tidak tersedia / tidak mendukung grup.'];
        } else {
            try {
                $res = (array) GroupNotifier::sendTest($channel);
            } catch (\Throwable $e) {
                $res = ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        $ok  = (bool) ($res['ok'] ?? false);
        $msg = $ok ? 'Pesan tes terkirim ke "' . $channel->name . '".' : 'Gagal kirim tes: ' . ($res['error'] ?? 'tidak diketahui');
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $msg]);
        }
        return back()->with($ok ? 'success' : 'error', $msg);
    }

    /** Deteksi chat dari bot Telegram (getUpdates). Token dari input, atau token saluran milik sendiri. */
    public function detectTelegram(Request $request)
    {
        $r = $this->reseller();
        $request->validate([
            'bot_token'  => 'nullable|string|max:200',
            'channel_id' => 'nullable|integer',
        ]);

        $token = trim((string) $request->input('bot_token', ''));
        if ($token === '' && $request->filled('channel_id')) {
            $ch = $this->ownQuery($r)
                ->where('type', 'telegram')
                ->find((int) $request->input('channel_id'));
            $token = (string) ($ch?->configValue('bot_token', '') ?? '');
        }
        if ($token === '') {
            return response()->json(['ok' => false, 'error' => 'Isi bot token terlebih dahulu.'], 422);
        }

        try {
            $svc   = app(TelegramService::class);
            $me    = method_exists($svc, 'getMe') ? (array) $svc->getMe($token) : [];
            $chats = (array) $svc->detectChats($token);
            return response()->json([
                'ok'    => true,
                'bot'   => $me['username'] ?? ($me['result']['username'] ?? null),
                'chats' => array_values($chats),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Daftar grup WA dari gateway milik mitra. */
    public function waGroups()
    {
        $r  = $this->reseller();
        $wa = $this->waAvailability($r);
        if (!$wa['ok']) {
            return response()->json(['ok' => false, 'error' => $wa['reason'], 'groups' => []], 422);
        }
        try {
            $svc    = app(WhatsappService::class);
            $gw     = $wa['gateway'];
            $sid    = strtolower((string) $gw->provider) === 'local'
                ? \App\Services\ResellerWaSession::sessionId($r)
                : null;
            $groups = $svc->listGroups($gw, $sid);
            return response()->json(['ok' => true, 'groups' => array_values((array) $groups)]);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '404')) {
                $msg = 'Gateway WhatsApp belum mendukung daftar grup (perlu pembaruan wa-gateway). Anda tetap bisa mengetik ID grup secara manual.';
            }
            return response()->json(['ok' => false, 'error' => $msg, 'groups' => []], 422);
        }
    }
}
