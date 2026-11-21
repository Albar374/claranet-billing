<?php

namespace App\Http\Controllers;

use App\Models\GroupChannel;
use App\Models\GroupChannelLog;
use App\Models\Reseller;
use App\Models\WhatsappGateway;
use App\Models\Zone;
use App\Services\GroupNotifier;
use App\Services\TelegramService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan → Notifikasi → Notifikasi Grup.
 * Saluran (channel) = satu grup tujuan (Telegram / WhatsApp grup) yang menerima
 * notifikasi tiket & pemberitahuan dari GroupNotifier.
 */
class NotificationChannelController extends Controller
{
    public const MENU = 'notification-channels.index';

    public const TICKET_TYPES = [
        'gangguan'   => 'Gangguan',
        'pemasangan' => 'Pemasangan',
        'survey'     => 'Survey',
        'dismantle'  => 'Dismantle',
        'relokasi'   => 'Relokasi',
        'project'    => 'Project',
    ];

    public const PRIORITIES = [
        'low'      => 'Rendah',
        'medium'   => 'Sedang',
        'high'     => 'Tinggi',
        'critical' => 'Kritis',
    ];

    /** Provider yang diketahui mendukung kirim ke grup bila WhatsappService::supportsGroups belum ada. */
    private const GROUP_PROVIDERS_FALLBACK = ['local', 'pgtwa', 'fonnte'];

    // ─────────────────────────────────────────────────────────── helpers

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
    }

    /** Katalog event: GroupNotifier::eventCatalog() bila tersedia, else fallback statis. */
    public static function eventCatalog(): array
    {
        if (class_exists(GroupNotifier::class) && method_exists(GroupNotifier::class, 'eventCatalog')) {
            try {
                $cat = GroupNotifier::eventCatalog();
                if (is_array($cat) && $cat) return $cat;
            } catch (\Throwable $e) {
                Log::warning('[NotifGrup] eventCatalog gagal: ' . $e->getMessage());
            }
        }
        $tv = ['nomor_tiket', 'jenis', 'judul', 'prioritas', 'status', 'pelanggan', 'no_hp', 'alamat', 'zona', 'odp', 'teknisi', 'pelapor', 'dibuat', 'mitra', 'catatan', 'link'];
        return [
            'ticket.created'          => ['label' => 'Tiket baru dibuat',            'group' => 'Tiket', 'vars' => $tv],
            'ticket.assigned'         => ['label' => 'Teknisi ditugaskan',           'group' => 'Tiket', 'vars' => $tv],
            'ticket.progress'         => ['label' => 'Progress ditambahkan',         'group' => 'Tiket', 'vars' => $tv],
            'ticket.status'           => ['label' => 'Status tiket berubah',         'group' => 'Tiket', 'vars' => array_merge($tv, ['status_lama'])],
            'ticket.resolved'         => ['label' => 'Tiket selesai (resolved)',     'group' => 'Tiket', 'vars' => $tv],
            'ticket.closed'           => ['label' => 'Tiket ditutup (closed)',       'group' => 'Tiket', 'vars' => $tv],
            'ticket.overdue'          => ['label' => 'Tiket melewati batas waktu',   'group' => 'Tiket', 'vars' => array_merge($tv, ['umur_jam'])],
            'announcement.published'  => ['label' => 'Pengumuman diterbitkan',       'group' => 'Pemberitahuan', 'vars' => ['judul', 'isi', 'link']],
            'install_request.created' => ['label' => 'Permintaan pasang baru',       'group' => 'Pemberitahuan', 'vars' => ['nama', 'no_hp', 'alamat', 'paket', 'sumber', 'link']],
            'network.alert'           => ['label' => 'Peringatan jaringan',          'group' => 'Pemberitahuan', 'vars' => ['perangkat', 'pesan', 'waktu']],
            'payment.daily_summary'   => ['label' => 'Ringkasan pembayaran harian',  'group' => 'Pemberitahuan', 'vars' => ['tanggal', 'jumlah', 'total']],
            'customer.isolir_summary' => ['label' => 'Ringkasan isolir harian',      'group' => 'Pemberitahuan', 'vars' => ['tanggal', 'jumlah']],
            'setoran.submitted'       => ['label' => 'Setoran mitra masuk',          'group' => 'Pemberitahuan', 'vars' => ['mitra', 'nominal', 'tanggal', 'link']],
        ];
    }

    public static function defaultTemplates(): array
    {
        if (class_exists(GroupNotifier::class) && method_exists(GroupNotifier::class, 'defaultTemplates')) {
            try {
                $t = GroupNotifier::defaultTemplates();
                if (is_array($t)) return $t;
            } catch (\Throwable $e) {
                Log::warning('[NotifGrup] defaultTemplates gagal: ' . $e->getMessage());
            }
        }
        return [];
    }

    /** Gateway WA yang bisa dipilih: baris WhatsappGateway (non-qiscus) + sesi gateway Lokal. */
    private function waGatewayOptions(): array
    {
        $opts = [];
        $wa   = app(WhatsappService::class);

        foreach (WhatsappGateway::where('provider', '!=', 'qiscus')->orderByDesc('is_default')->orderBy('name')->get() as $gw) {
            $opts[] = [
                'value'     => 'gw:' . $gw->id,
                'label'     => $gw->name . ' (' . $gw->provider . ')' . ($gw->is_active ? '' : ' — nonaktif'),
                'provider'  => $gw->provider,
                'supported' => $this->gatewaySupportsGroups($wa, $gw),
            ];
        }

        // Sesi gateway lokal (Baileys). Timeout pendek — halaman tidak boleh lambat bila gateway mati.
        $localSupported = $this->gatewaySupportsGroups($wa, $this->localGateway());
        $opts[] = ['value' => 'local:', 'label' => 'Lokal — sesi terhubung pertama', 'provider' => 'local', 'supported' => $localSupported];
        try {
            $url = rtrim((string) config('services.wa_gateway.url', 'http://localhost:3001'), '/');
            $r   = Http::withHeaders(['x-api-key' => (string) config('services.wa_gateway.key', '')])
                ->timeout(2)->connectTimeout(2)->get($url . '/status');
            foreach ((array) ($r->json('sessions') ?? []) as $s) {
                $sid = (string) ($s['id'] ?? '');
                if ($sid === '') continue;
                $opts[] = [
                    'value'     => 'local:' . $sid,
                    'label'     => 'Lokal — ' . $sid . (!empty($s['phone']) ? ' (' . $s['phone'] . ')' : '') . ' · ' . ($s['status'] ?? '?'),
                    'provider'  => 'local',
                    'supported' => $localSupported,
                ];
            }
        } catch (\Throwable $e) {
            // gateway lokal offline → hanya opsi default
        }

        return $opts;
    }

    /**
     * Gateway lokal (Baileys bawaan) sebagai instance in-memory (tidak disimpan) — WhatsappService
     * memperlakukan $gateway null sebagai "gateway default", jadi lokal harus eksplisit.
     */
    private function localGateway(): WhatsappGateway
    {
        return (new WhatsappGateway())->forceFill(['name' => 'Lokal', 'provider' => 'local', 'is_active' => true]);
    }

    private function gatewaySupportsGroups(WhatsappService $wa, ?WhatsappGateway $gw): bool
    {
        if (method_exists($wa, 'supportsGroups')) {
            try {
                return (bool) $wa->supportsGroups($gw);
            } catch (\Throwable $e) {
                return false;
            }
        }
        return in_array($gw?->provider ?? 'local', self::GROUP_PROVIDERS_FALLBACK, true);
    }

    /** Parse nilai select gateway "gw:<id>" / "local:<session>" → [gateway|null, session|null, provider]. */
    private function parseGateway(?string $value): array
    {
        $value = (string) $value;
        if (str_starts_with($value, 'gw:')) {
            $gw = WhatsappGateway::find((int) substr($value, 3));
            if (!$gw) return [null, null, null];
            return [$gw, null, $gw->provider];
        }
        if (str_starts_with($value, 'local:')) {
            $sid = trim(substr($value, 6));
            return [null, $sid !== '' ? $sid : null, 'local'];
        }
        return [null, null, null];
    }

    private function channelPayload(GroupChannel $c): array
    {
        try {
            $cfg = (array) ($c->config ?? []);
        } catch (\Throwable $e) {
            $cfg = []; // APP_KEY berubah → config tak bisa didekripsi; admin isi ulang
        }
        $gwValue = null;
        if ($c->type === 'whatsapp_group') {
            $gwValue = !empty($cfg['gateway_id']) ? 'gw:' . $cfg['gateway_id'] : 'local:' . ($cfg['session_id'] ?? '');
        }
        return [
            'id'          => $c->id,
            'name'        => $c->name,
            'type'        => $c->type,
            'owner_type'  => $c->owner_type ?? 'isp',
            'reseller_id' => $c->reseller_id,
            'is_active'   => (bool) $c->is_active,
            // bot token TIDAK dikirim ke browser — hanya tanda sudah terisi
            'has_token'   => !empty($cfg['bot_token']),
            'token_hint'  => !empty($cfg['bot_token']) ? '••••' . substr((string) $cfg['bot_token'], -4) : '',
            'chat_id'     => $cfg['chat_id'] ?? '',
            'thread_id'   => $cfg['thread_id'] ?? '',
            'gateway'     => $gwValue,
            'group_jid'   => $cfg['group_jid'] ?? '',
            'group_name'  => $cfg['group_name'] ?? '',
            'events'      => array_values((array) ($c->events ?? [])),
            'filters'     => array_merge([
                'ticket_types' => [], 'priorities' => [], 'zone_ids' => [],
                'reseller_scope' => 'isp', 'reseller_ids' => [],
            ], (array) ($c->filters ?? [])),
            'templates'   => (object) ((array) ($c->templates ?? [])),
            'options'     => array_merge(['overdue_hours' => 24, 'include_link' => true], (array) ($c->options ?? [])),
        ];
    }

    // ─────────────────────────────────────────────────────────── pages

    public function index()
    {
        $channels = GroupChannel::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $catalog   = self::eventCatalog();
        $defaults  = self::defaultTemplates();
        $canEdit   = $this->canEdit();
        $gateways  = $canEdit ? $this->waGatewayOptions() : [];
        $zones     = Zone::orderBy('name')->get(['id', 'name', 'reseller_id']);
        $resellers = Reseller::orderBy('name')->get(['id', 'name']);
        $payloads  = $channels->mapWithKeys(fn ($c) => [$c->id => $this->channelPayload($c)]);
        $resellerNames = $resellers->pluck('name', 'id');

        return view('notification-channels.index', [
            'channels'    => $channels,
            'payloads'    => $payloads,
            'catalog'     => $catalog,
            'defaults'    => $defaults,
            'canEdit'     => $canEdit,
            'gateways'    => $gateways,
            'zones'       => $zones,
            'resellers'   => $resellers,
            'resellerNames' => $resellerNames,
            'ticketTypes' => self::TICKET_TYPES,
            'priorities'  => self::PRIORITIES,
        ]);
    }

    public function logs(Request $request, GroupChannel $channel)
    {
        $q = GroupChannelLog::where('channel_id', $channel->id);
        if (in_array($request->query('status'), ['sent', 'failed', 'skipped'], true)) {
            $q->where('status', $request->query('status'));
        }
        $logs = $q->orderByDesc('id')->paginate(30)->withQueryString();

        return view('notification-channels.logs', [
            'channel' => $channel,
            'logs'    => $logs,
            'catalog' => self::eventCatalog(),
        ]);
    }

    // ─────────────────────────────────────────────────────────── write

    public function store(Request $request)
    {
        $this->authorizeEdit();
        $data = $this->validated($request, null);

        $channel = new GroupChannel();
        $channel->fill($data);
        $channel->owner_type = 'isp';
        $channel->reseller_id = null;
        $channel->is_active = $request->boolean('is_active', true);
        $channel->created_by = auth()->id();
        $channel->save();

        return redirect()->route('notification-channels.index')
            ->with('success', 'Saluran "' . $channel->name . '" berhasil ditambahkan. Klik "Tes" untuk mencoba kirim.');
    }

    public function update(Request $request, GroupChannel $channel)
    {
        $this->authorizeEdit();
        if (($channel->owner_type ?? 'isp') === 'reseller') {
            return back()->with('error', 'Saluran milik mitra hanya bisa diubah dari portal mitra. Admin dapat menonaktifkan, mengetes, atau menghapusnya.');
        }
        $data = $this->validated($request, $channel);

        $channel->fill($data);
        $channel->is_active = $request->boolean('is_active');
        $channel->save();

        return redirect()->route('notification-channels.index')
            ->with('success', 'Saluran "' . $channel->name . '" berhasil diperbarui.');
    }

    public function destroy(GroupChannel $channel)
    {
        $this->authorizeEdit();
        $name = $channel->name;
        $channel->delete();

        return redirect()->route('notification-channels.index')
            ->with('success', 'Saluran "' . $name . '" dihapus.');
    }

    public function toggle(GroupChannel $channel)
    {
        $this->authorizeEdit();
        $channel->is_active = !$channel->is_active;
        $channel->save();

        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'is_active' => (bool) $channel->is_active]);
        }
        return back()->with('success', 'Saluran "' . $channel->name . '" ' . ($channel->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    public function test(GroupChannel $channel)
    {
        $this->authorizeEdit();

        if (!class_exists(GroupNotifier::class) || !method_exists(GroupNotifier::class, 'sendTest')) {
            return response()->json(['ok' => false, 'error' => 'Layanan notifikasi grup belum tersedia.', 'message' => 'Layanan notifikasi grup belum tersedia.'], 503);
        }
        try {
            $res = (array) GroupNotifier::sendTest($channel);
        } catch (\Throwable $e) {
            $res = ['ok' => false, 'error' => $e->getMessage()];
        }
        $ok = (bool) ($res['ok'] ?? false);

        return response()->json([
            'ok'      => $ok,
            'error'   => $ok ? null : ($res['error'] ?? 'Gagal mengirim.'),
            'message' => $ok ? 'Pesan tes terkirim ke ' . $channel->name . '.' : 'Gagal: ' . ($res['error'] ?? 'Gagal mengirim.'),
        ]);
    }

    /** Deteksi chat id dari getUpdates bot (bot_token dari input, atau token tersimpan channel). */
    public function detectTelegram(Request $request)
    {
        $this->authorizeEdit();
        $request->validate([
            'bot_token'  => 'nullable|string|max:120',
            'channel_id' => 'nullable|integer',
        ]);

        $token = trim((string) $request->input('bot_token'));
        if ($token === '' && $request->filled('channel_id')) {
            $c = GroupChannel::find((int) $request->input('channel_id'));
            $token = (string) ($c?->configValue('bot_token', '') ?? '');
        }
        if ($token === '') {
            return response()->json(['ok' => false, 'error' => 'Isi Bot Token terlebih dahulu.'], 422);
        }
        if (!class_exists(TelegramService::class)) {
            return response()->json(['ok' => false, 'error' => 'Layanan Telegram belum tersedia.'], 503);
        }

        try {
            $tg  = app(TelegramService::class);
            $me  = method_exists($tg, 'getMe') ? (array) $tg->getMe($token) : ['ok' => true];
            if (array_key_exists('ok', $me) && !$me['ok']) {
                return response()->json(['ok' => false, 'error' => 'Bot token tidak valid: ' . ($me['error'] ?? 'ditolak Telegram')]);
            }
            $chats = (array) $tg->detectChats($token);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }

        return response()->json([
            'ok'    => true,
            'bot'   => [
                'username' => $me['username'] ?? ($me['result']['username'] ?? null),
                'name'     => $me['name'] ?? ($me['result']['first_name'] ?? null),
            ],
            'chats' => array_values(array_map(fn ($c) => [
                'id'    => (string) ($c['id'] ?? ''),
                'title' => (string) ($c['title'] ?? ($c['username'] ?? '')),
                'type'  => (string) ($c['type'] ?? ''),
                'thread_id' => isset($c['thread_id']) ? (int) $c['thread_id'] : null,
            ], $chats)),
        ]);
    }

    /** Daftar grup WhatsApp dari gateway terpilih (?gateway=gw:ID|local:SESSION). */
    public function waGroups(Request $request)
    {
        $this->authorizeEdit();
        $value = (string) $request->query('gateway', '');
        if ($value === '' && $request->filled('gateway_id')) $value = 'gw:' . (int) $request->query('gateway_id');
        if ($value === '' && $request->has('session_id')) $value = 'local:' . (string) $request->query('session_id');

        [$gw, $sid, $provider] = $this->parseGateway($value);
        if (!$provider) {
            return response()->json(['ok' => false, 'error' => 'Pilih gateway WhatsApp.'], 422);
        }

        $wa = app(WhatsappService::class);
        if ($provider === 'local' && !$gw) $gw = $this->localGateway();
        if (!$this->gatewaySupportsGroups($wa, $gw)) {
            return response()->json(['ok' => false, 'supported' => false, 'error' => 'Gateway ini tidak mendukung kirim ke grup. Gunakan gateway Lokal, PGTWA, atau Fonnte.']);
        }
        if (!method_exists($wa, 'listGroups')) {
            return response()->json(['ok' => false, 'supported' => true, 'error' => 'Ambil daftar grup belum tersedia — ketik JID grup secara manual.']);
        }

        try {
            $groups = (array) $wa->listGroups($gw, $sid);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'supported' => true, 'error' => $e->getMessage()]);
        }

        return response()->json([
            'ok'        => true,
            'supported' => true,
            'groups'    => array_values(array_map(fn ($g) => [
                'id'           => (string) ($g['id'] ?? ''),
                'name'         => (string) ($g['name'] ?? ''),
                'participants' => (int) ($g['participants'] ?? 0),
            ], $groups)),
        ]);
    }

    // ─────────────────────────────────────────────────────────── validation

    /** Validasi + normalisasi input form → atribut channel (config/events/filters/templates/options). */
    private function validated(Request $request, ?GroupChannel $channel): array
    {
        $catalog   = self::eventCatalog();
        $eventKeys = array_keys($catalog);

        $v = $request->validate([
            'name'                     => 'required|string|max:100',
            'type'                     => ['required', Rule::in(['telegram', 'whatsapp_group'])],
            'bot_token'                => 'nullable|string|max:120',
            'chat_id'                  => ['nullable', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{4,})$/'],
            'thread_id'                => 'nullable|integer|min:1',
            'gateway'                  => 'nullable|string|max:80',
            'group_jid'                => 'nullable|string|max:120',
            'group_name'               => 'nullable|string|max:150',
            'events'                   => 'required|array|min:1',
            'events.*'                 => ['string', Rule::in($eventKeys)],
            'filters.ticket_types'     => 'nullable|array',
            'filters.ticket_types.*'   => ['string', Rule::in(array_keys(self::TICKET_TYPES))],
            'filters.priorities'       => 'nullable|array',
            'filters.priorities.*'     => ['string', Rule::in(array_keys(self::PRIORITIES))],
            'filters.zone_ids'         => 'nullable|array',
            'filters.zone_ids.*'       => 'integer',
            'filters.reseller_scope'   => ['nullable', Rule::in(['isp', 'all', 'reseller'])],
            'filters.reseller_ids'     => 'nullable|array',
            'filters.reseller_ids.*'   => 'integer',
            'templates'                => 'nullable|array',
            'templates.*'              => 'nullable|string|max:4000',
            'options.overdue_hours'    => 'nullable|integer|min:1|max:720',
            'options.include_link'     => 'nullable|boolean',
        ], [
            'events.required'  => 'Pilih minimal satu event.',
            'chat_id.regex'    => 'Chat ID harus angka (mis. -1001234567890) atau @username channel.',
        ], [
            'name' => 'nama saluran', 'chat_id' => 'chat ID', 'group_jid' => 'ID grup',
        ]);

        $oldCfg = [];
        if ($channel) {
            try { $oldCfg = (array) ($channel->config ?? []); } catch (\Throwable $e) { $oldCfg = []; }
        }
        $type   = $v['type'];

        if ($type === 'telegram') {
            $token = trim((string) ($v['bot_token'] ?? ''));
            if ($token === '' && $channel && $channel->type === 'telegram') {
                $token = (string) ($oldCfg['bot_token'] ?? '');   // kosong = token lama tetap
            }
            $errors = [];
            if ($token === '') $errors['bot_token'] = 'Bot token wajib diisi.';
            elseif (!preg_match('/^\d{5,}:[A-Za-z0-9_-]{20,}$/', $token)) $errors['bot_token'] = 'Format bot token tidak valid (contoh: 123456789:AAH...).';
            if (trim((string) ($v['chat_id'] ?? '')) === '') $errors['chat_id'] = 'Chat ID wajib diisi. Gunakan tombol "Deteksi Chat ID".';
            if ($errors) throw ValidationException::withMessages($errors);

            $config = array_filter([
                'bot_token' => $token,
                'chat_id'   => trim((string) $v['chat_id']),
                'thread_id' => !empty($v['thread_id']) ? (int) $v['thread_id'] : null,
            ], fn ($x) => $x !== null);
        } else {
            [$gw, $sid, $provider] = $this->parseGateway($v['gateway'] ?? null);
            $errors = [];
            if (!$provider) $errors['gateway'] = 'Pilih gateway WhatsApp.';
            elseif (!$this->gatewaySupportsGroups(app(WhatsappService::class), $gw ?? $this->localGateway())) $errors['gateway'] = 'Gateway ini tidak mendukung kirim ke grup.';
            $jid = trim((string) ($v['group_jid'] ?? ''));
            if ($jid === '') $errors['group_jid'] = 'ID grup wajib diisi (pilih dari daftar grup atau ketik, mis. 1203630xxxx@g.us).';
            elseif (!preg_match('/^[0-9]+(-[0-9]+)?@g\.us$/', $jid)) $errors['group_jid'] = 'Format ID grup tidak valid (contoh: 120363xxxxxxxxxx@g.us).';
            if ($errors) throw ValidationException::withMessages($errors);

            $config = array_filter([
                'gateway_id' => $gw?->id,
                'provider'   => $provider,
                'session_id' => $sid,
                'group_jid'  => $jid,
                'group_name' => trim((string) ($v['group_name'] ?? '')) ?: null,
            ], fn ($x) => $x !== null);
        }

        $f = (array) ($v['filters'] ?? []);
        $scope = $f['reseller_scope'] ?? 'isp';
        $resellerIds = array_values(array_unique(array_map('intval', (array) ($f['reseller_ids'] ?? []))));
        if ($scope === 'reseller' && !$resellerIds) {
            throw ValidationException::withMessages(['filters.reseller_ids' => 'Pilih minimal satu mitra untuk cakupan "Mitra tertentu".']);
        }
        $filters = [
            'ticket_types'   => array_values(array_unique((array) ($f['ticket_types'] ?? []))),
            'priorities'     => array_values(array_unique((array) ($f['priorities'] ?? []))),
            'zone_ids'       => array_values(array_unique(array_map('intval', (array) ($f['zone_ids'] ?? [])))),
            'reseller_scope' => $scope,
            'reseller_ids'   => $scope === 'reseller' ? $resellerIds : [],
        ];
        // Channel milik mitra: cakupan selalu mitra itu sendiri.
        if ($channel && ($channel->owner_type ?? 'isp') === 'reseller' && $channel->reseller_id) {
            $filters['reseller_scope'] = 'reseller';
            $filters['reseller_ids']   = [(int) $channel->reseller_id];
        }

        $events   = array_values(array_unique($v['events']));
        $defaults = self::defaultTemplates();
        $templates = [];
        foreach ((array) ($v['templates'] ?? []) as $key => $text) {
            $text = str_replace("\r\n", "\n", trim((string) $text));
            if ($text === '' || !in_array($key, $eventKeys, true)) continue;
            if (isset($defaults[$key]) && trim(str_replace("\r\n", "\n", (string) $defaults[$key])) === $text) continue; // = default
            $templates[$key] = $text;
        }

        $options = array_merge((array) ($channel?->options ?? []), [
            'overdue_hours' => (int) ($v['options']['overdue_hours'] ?? 24) ?: 24,
            'include_link'  => $request->boolean('options.include_link'),
        ]);

        return [
            'name'      => $v['name'],
            'type'      => $type,
            'config'    => $config,
            'events'    => $events,
            'filters'   => $filters,
            'templates' => $templates ?: null,
            'options'   => $options,
        ];
    }
}
