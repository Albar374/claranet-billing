<?php
namespace App\Http\Controllers;

use App\Models\NotificationChannel;
use App\Models\WhatsappGateway;
use App\Models\WhatsappTemplate;
use App\Models\WhatsappLog;
use App\Models\Customer;
use App\Models\Setting;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class WhatsappController extends Controller
{
    /**
     * Sesi WA milik mitra/reseller (`reseller-*`, ResellerWaSession) bukan gateway ISP:
     * disembunyikan dari daftar sesi admin dan tidak dihitung sebagai status "terhubung" ISP.
     * Jumlahnya tetap dilaporkan di `reseller_sessions`.
     */
    private static function isResellerSession($id): bool
    {
        return is_string($id) && str_starts_with($id, 'reseller-');
    }

    private static function withoutResellerSessions(array $status): array
    {
        if (!isset($status['sessions']) || !is_array($status['sessions'])) return $status;
        $all = $status['sessions'];
        $isp = array_values(array_filter($all, fn ($s) => !self::isResellerSession($s['id'] ?? null)));
        $status['sessions']          = $isp;
        $status['reseller_sessions'] = count($all) - count($isp);
        if (in_array($status['status'] ?? null, ['connected', 'qr', 'disconnected'], true)) {
            $active = collect($isp)->firstWhere('status', 'connected');
            $status['status']    = $active ? 'connected' : ($isp ? 'qr' : 'disconnected');
            $status['connected'] = (bool) $active;
            $status['phone']     = $active['phone'] ?? null;
        }
        return $status;
    }

    public function index(Request $request)
    {
        $gateways     = WhatsappGateway::all();
        $templates    = WhatsappTemplate::all();

        $logQuery = WhatsappLog::with(['customer', 'gateway', 'template'])->latest();
        if ($search = $request->input('log_search')) {
            $logQuery->where(fn($q) => $q
                ->where('phone', 'like', "%{$search}%")
                ->orWhere('message', 'like', "%{$search}%")
                ->orWhereHas('customer', fn($q2) => $q2->where('name', 'like', "%{$search}%"))
            );
        }
        $logs = $logQuery->paginate(10, ['*'], 'log_page')->withQueryString();

        // Nama pelanggan di kolom "Ke": kalau log tidak punya relasi customer (customer_id null),
        // cocokkan berdasarkan nomor WhatsApp agar tetap tampil nama, bukan "—".
        $norm = function ($p) { try { return \App\Models\Customer::normalizePhoneNumber($p); } catch (\Throwable) { return $p; } };
        $phonesNeedingName = $logs->getCollection()
            ->filter(fn($l) => !$l->customer && $l->phone)
            ->pluck('phone')->unique()->values()->all();
        $nameByPhone = [];
        if ($phonesNeedingName) {
            $lookup = collect($phonesNeedingName)->flatMap(fn($p) => [$p, $norm($p)])->unique()->all();
            // Map di-key nomor ter-normalisasi supaya cocok apa pun format simpannya.
            $nameByPhone = \App\Models\Customer::whereIn('whatsapp', $lookup)
                ->get(['name', 'whatsapp'])
                ->mapWithKeys(fn($c) => [$norm($c->whatsapp) => $c->name])
                ->all();
        }
        $logs->getCollection()->transform(function ($l) use ($nameByPhone, $norm) {
            $l->resolved_customer_name = $l->customer->name ?? ($nameByPhone[$norm($l->phone)] ?? null);
            return $l;
        });
        $stats        = [
            'sent'   => WhatsappLog::where('status', 'sent')->count(),
            'failed' => WhatsappLog::where('status', 'failed')->count(),
            'today'  => WhatsappLog::whereDate('created_at', today())->count(),
        ];
        $localStatus  = self::withoutResellerSessions(app(WhatsappService::class)->getLocalGatewayStatus());
        $qrDataUrl    = null;

        if (($localStatus['status'] ?? '') === 'qr') {
            try {
                $url = config('services.wa_gateway.url', 'http://localhost:3001');
                $key = config('services.wa_gateway.key', '');
                $r   = Http::withHeaders(['x-api-key' => $key])->timeout(5)->get("{$url}/api/qr");
                $qrDataUrl = $r->json()['qr'] ?? null;
            } catch (\Exception $e) {}
        }

        $waSettings = Setting::getGroup('whatsapp_settings');
        $channels   = NotificationChannel::with('gateway')->orderBy('id')->get();
        return view('whatsapp.index', compact('gateways', 'templates', 'logs', 'stats', 'localStatus', 'qrDataUrl', 'waSettings', 'channels'));
    }

    public function create()
    {
        return view('whatsapp.create-gateway');
    }

    public function store(Request $request)
    {
        $isQiscus = $request->input('provider') === 'qiscus';

        $data = $request->validate([
            'name'          => 'required',
            'provider'      => 'required',
            'api_url'       => $isQiscus ? 'nullable' : 'required|url',
            'api_key'       => 'required',
            'sender_number' => 'nullable',
        ]);

        if ($isQiscus) {
            $data['api_url'] = null;
            $data['extra']   = [
                'app_id'               => $request->input('qiscus_app_id'),
                'channel_id'           => $request->input('qiscus_channel_id'),
                'template_name'        => $request->input('qiscus_template_name', 'generic_notification'),
                'template_namespace'   => $request->input('qiscus_template_namespace', ''),
                'language_code'        => $request->input('qiscus_language_code', 'id'),
            ];
        }

        $data['is_active']  = $request->boolean('is_active', true);
        $data['is_default'] = $request->boolean('is_default');

        if ($data['is_default']) {
            WhatsappGateway::query()->update(['is_default' => false]);
        }

        WhatsappGateway::create($data);
        $this->mirrorGatewaysToB();
        return redirect()->route('whatsapp.index')->with('success', 'Gateway WA berhasil ditambahkan.');
    }

    public function show(WhatsappGateway $whatsapp)
    {
        return redirect()->route('whatsapp.edit', $whatsapp);
    }

    public function edit(WhatsappGateway $whatsapp)
    {
        return view('whatsapp.edit-gateway', ['gateway' => $whatsapp]);
    }

    public function update(Request $request, WhatsappGateway $whatsapp)
    {
        $isQiscus = $request->input('provider') === 'qiscus';

        $data = $request->validate([
            'name'          => 'required',
            'provider'      => 'required',
            'api_url'       => $isQiscus ? 'nullable' : 'required',
            'api_key'       => 'required',
            'sender_number' => 'nullable',
        ]);

        if ($isQiscus) {
            $data['api_url'] = null;
            $data['extra']   = [
                'app_id'             => $request->input('qiscus_app_id'),
                'channel_id'         => $request->input('qiscus_channel_id'),
                'template_name'      => $request->input('qiscus_template_name', 'generic_notification'),
                'template_namespace' => $request->input('qiscus_template_namespace', ''),
                'language_code'      => $request->input('qiscus_language_code', 'id'),
            ];
        }

        $data['is_active']  = $request->boolean('is_active');
        $data['is_default'] = $request->boolean('is_default');

        if ($data['is_default']) {
            WhatsappGateway::where('id', '!=', $whatsapp->id)->update(['is_default' => false]);
        }

        $whatsapp->update($data);
        $this->mirrorGatewaysToB();
        return redirect()->route('whatsapp.index')->with('success', 'Gateway diperbarui.');
    }

    public function destroy(WhatsappGateway $whatsapp)
    {
        $name = $whatsapp->name;

        // Gateway lokal multi-device (pgtwa): hapus JUGA sesi di server gateway
        // supaya sesi yang sedang "menunggu scan QR" benar-benar terhapus — kalau
        // hanya baris DB yang dihapus, sesi tetap hidup di server & bisa muncul lagi.
        if ($whatsapp->provider === 'pgtwa' && $whatsapp->sender_number) {
            try {
                Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                    ->timeout(8)
                    ->delete($this->gatewayUrl() . '/sessions/' . $whatsapp->sender_number);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[WA destroy] gagal hapus sesi server: ' . $e->getMessage());
            }
        }

        $whatsapp->delete();          // fires observer → mirror hapus ke DB B
        $this->mirrorGatewaysToB();   // jaga tabel gateway A & B tetap identik
        return back()->with('success', "Gateway \"{$name}\" berhasil dihapus.");
    }

    public function send(Request $request)
    {
        $data   = $request->validate(['phone' => 'required', 'message' => 'required|string']);
        $result = app(WhatsappService::class)->send($data['phone'], $data['message']);
        return back()->with($result ? 'success' : 'error', $result ? 'Pesan terkirim!' : 'Gagal mengirim pesan.');
    }

    public function broadcast(Request $request)
    {
        $data      = $request->validate(['message' => 'required|string', 'target' => 'required|in:all,active,suspended']);
        $sz = safe_zone_ids(); $sr = safe_reseller_ids();
        $safeFilter = fn($q) => $q->where(fn($q) =>
            $q->where(fn($i) => $i->whereNull('reseller_id')->whereIn('zone_id', $sz))
              ->orWhere(fn($i) => $i->whereNotNull('reseller_id')->whereIn('reseller_id', $sr))
        );
        $customers = match ($data['target']) {
            'all'       => Customer::where(fn($q) => $q->whereNotNull('whatsapp')->orWhereNotNull('phone'))->when($sz !== null, $safeFilter)->get(),
            'active'    => Customer::where('status', 'active')->when($sz !== null, $safeFilter)->get(),
            'suspended' => Customer::where('service_status', 'isolir')->when($sz !== null, $safeFilter)->get(),
        };

        // Mode Aman (gateway tidak resmi): masuk antrian, dikirim bertahap oleh wa:broadcast-run.
        if (\App\Support\Features\WaSafe\WaSafe::appliesTo()) {
            $labels = ['all' => 'Semua Pelanggan', 'active' => 'Pelanggan Aktif', 'suspended' => 'Pelanggan Suspended'];
            $b = \App\Support\Features\WaSafe\WaSafeBroadcast::queue('whatsapp_broadcast',
                'Broadcast WA — ' . $labels[$data['target']], $data['message'],
                $customers->map(fn ($c) => ['customer_id' => $c->id, 'phone' => $c->whatsapp_number, 'name' => $c->name])->all());
            return \App\Support\Features\WaSafe\WaSafeBroadcast::redirectQueued($b);
        }

        $sent = 0;
        foreach ($customers as $c) {
            if (app(WhatsappService::class)->send($c->whatsapp_number, $data['message'])) {
                $sent++;
            }
        }

        return back()->with('success', "Broadcast selesai. $sent pesan terkirim.");
    }

    public function logs(Request $request)
    {
        $q = WhatsappLog::with('customer')->latest();
        if ($search = $request->input('search')) {
            $q->where(fn($q2) => $q2
                ->where('phone', 'like', "%{$search}%")
                ->orWhere('message', 'like', "%{$search}%")
                ->orWhere('status', 'like', "%{$search}%")
                ->orWhereHas('customer', fn($q3) => $q3->where('name', 'like', "%{$search}%"))
            );
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        return view('whatsapp.logs', [
            'logs'   => $q->paginate(10)->withQueryString(),
            'search' => $search ?? '',
            'status' => $status ?? '',
        ]);
    }

    /** JSON detail satu log WA — dipakai tombol "Detail" di histori (robust, tanpa embed JSON di atribut). */
    public function logDetail(WhatsappLog $log)
    {
        $log->loadMissing(['customer', 'gateway', 'template']);

        // Nama penerima: relasi customer, atau cocokkan by nomor.
        $name = $log->customer->name ?? null;
        if (!$name && $log->phone) {
            try { $norm = \App\Models\Customer::normalizePhoneNumber($log->phone); } catch (\Throwable) { $norm = $log->phone; }
            $name = \App\Models\Customer::whereIn('whatsapp', array_unique([$log->phone, $norm]))->value('name');
        }

        return response()->json([
            'time'          => $log->created_at?->format('d M Y H:i:s'),
            'provider'      => $this->providerLabel($log),
            'sender'        => $log->gateway->name ?? '—',
            'sender_number' => $this->senderNumber($log),
            'name'          => $name ?: '—',
            'phone'         => $log->phone,
            'template'      => $this->templateName($log),
            'message'       => $log->message,
            'status'        => $log->status,
            'response'      => $log->response,
        ]);
    }

    /** Label provider gateway: Qiscus / Lokal. */
    public static function providerLabel(WhatsappLog $log): string
    {
        $p = $log->gateway->provider ?? null;
        return match ($p) {
            'qiscus' => 'Qiscus',
            'local'  => 'Lokal',
            'pgtwa'  => 'Lokal',
            null     => '—',
            default  => ucfirst((string) $p),
        };
    }

    /** Nomor pengirim: sender_number gateway, atau app_id Qiscus, fallback '—'. */
    public static function senderNumber(WhatsappLog $log): string
    {
        $gw = $log->gateway;
        if (!$gw) return '—';
        if (!empty($gw->sender_number)) return $gw->sender_number;
        $extra = $gw->extra ?? [];
        return $extra['phone'] ?? $extra['app_id'] ?? '—';
    }

    /** Nama template yang dikirim: relasi template, atau prefix [qiscus-tpl:X] di message, fallback '—'. */
    public static function templateName(WhatsappLog $log): string
    {
        if ($log->template && $log->template->name) return $log->template->name;
        if (preg_match('/^\[qiscus-tpl:([^\]]+)\]/', (string) $log->message, $m)) {
            return trim($m[1]);
        }
        return '—';
    }

    public function templates()
    {
        return view('whatsapp.templates', ['templates' => WhatsappTemplate::all()]);
    }

    public function storeTemplate(Request $request)
    {
        $data = $request->validate([
            'name'         => 'required|string|max:100',
            'type'         => 'required|string|max:50',
            'body'         => 'required|string',
            'is_active'    => 'nullable|in:0,1',
            'message_type' => 'required|in:text,button',
            'image_url'    => 'nullable|string|max:500',
            'footer'       => 'nullable|string|max:200',
            'buttons'      => 'nullable|string',
        ]);
        $data['is_active'] = (int) $request->input('is_active', 0);
        $buttonsRaw = $data['buttons'] ?? '';
        unset($data['buttons']);
        if ($buttonsRaw) {
            $parsed = json_decode($buttonsRaw, true);
            $data['buttons'] = (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) ? $parsed : null;
        } else {
            $data['buttons'] = null;
        }
        // Pastikan type enum mencakup custom type — simpan sebagai 'custom' jika tidak dikenal
        $allowedTypes = ['invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login',
            'item_request_created','item_request_approved','item_request_rejected',
            'installation_request_received','ticket_project_tech','isolir_broadcast',
            'ticket_relocation_tech','ticket_relocation_customer'];
        if (!in_array($data['type'], $allowedTypes)) {
            $data['type'] = 'custom';
        }
        WhatsappTemplate::create($data);
        return back()->with('success', 'Template "' . $data['name'] . '" berhasil ditambahkan.');
    }

    public function updateTemplate(Request $request, WhatsappTemplate $template)
    {
        $data = $request->validate([
            'name'         => 'required|string|max:100',
            'body'         => 'required|string',
            'is_active'    => 'nullable|in:0,1',
            'message_type' => 'required|in:text,button',
            'image_url'    => 'nullable|string|max:500',
            'footer'       => 'nullable|string|max:200',
            'buttons'      => 'nullable|string',
        ]);
        $data['is_active'] = (int) $request->input('is_active', 0);
        // Parse buttons JSON string
        $buttonsRaw = $data['buttons'] ?? '';
        unset($data['buttons']);
        if ($buttonsRaw) {
            $parsed = json_decode($buttonsRaw, true);
            $data['buttons'] = (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) ? $parsed : null;
        } else {
            $data['buttons'] = null;
        }
        $template->update($data);
        return back()->with('success', 'Template "' . $template->name . '" berhasil diperbarui.');
    }

    public function destroyTemplate(WhatsappTemplate $template)
    {
        $name = $template->name;
        $template->delete();
        return back()->with('success', 'Template "' . $name . '" berhasil dihapus.');
    }

    public function localStatus()
    {
        $status = self::withoutResellerSessions(app(WhatsappService::class)->getLocalGatewayStatus());
        return response()->json($status);
    }

    public function qrImage()
    {
        $url = config('services.wa_gateway.url', 'http://localhost:3001');
        $key = config('services.wa_gateway.key', '');

        try {
            // Use ?format=image to get PNG directly without JSON parsing
            $r = \Illuminate\Support\Facades\Http::withHeaders(['x-api-key' => $key])
                ->timeout(5)
                ->get("{$url}/api/qr", ['format' => 'image']);

            if ($r->failed()) {
                return response('', 503);
            }

            return response($r->body(), 200)
                ->header('Content-Type', 'image/png')
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        } catch (\Exception $e) {
            return response('', 503);
        }
    }

    public function localSetup(Request $request)
    {
        $action = $request->input('action');
        $url    = config('services.wa_gateway.url', 'http://localhost:3001');
        $key    = config('services.wa_gateway.key', '');

        try {
            if ($action === 'logout') {
                \Illuminate\Support\Facades\Http::withHeaders(['x-api-key' => $key])
                    ->post("{$url}/api/logout");
                return back()->with('success', 'WhatsApp berhasil logout.');
            }

            if ($action === 'restart') {
                \Illuminate\Support\Facades\Http::withHeaders(['x-api-key' => $key])
                    ->post("{$url}/api/restart");
                return back()->with('success', 'Gateway sedang restart...');
            }

            if ($action === 'register') {
                WhatsappGateway::updateOrCreate(
                    ['provider' => 'local'],
                    [
                        'name'       => 'Local WA Gateway (Node.js)',
                        'provider'   => 'local',
                        'api_url'    => "{$url}/api/send",
                        'api_key'    => $key,
                        'is_active'  => true,
                        'is_default' => true,
                    ]
                );
                WhatsappGateway::where('provider', '!=', 'local')->update(['is_default' => false]);
                $this->mirrorGatewaysToB();
                return back()->with('success', 'Gateway lokal berhasil didaftarkan sebagai default.');
            }
        } catch (\Exception $e) {
            return back()->with('error', 'Error: ' . $e->getMessage());
        }

        return back();
    }

    public function saveSettings(Request $request)
    {
        $keys = ['whatsapp_enabled','whatsapp_send_invoice','whatsapp_send_reminder','whatsapp_reminder_days','wa_send_interval'];
        foreach ($keys as $key) {
            $value = in_array($key, ['whatsapp_enabled','whatsapp_send_invoice','whatsapp_send_reminder'])
                ? ($request->boolean($key) ? '1' : '0')
                : $request->input($key, '0');
            $updated = Setting::where('key', $key)->update(['value' => $value]);
            if (!$updated) {
                Setting::set($key, $value, '', 'number', 'whatsapp_settings');
            }
            Cache::forget("setting.$key");
        }
        return back()->with('success', 'Pengaturan WhatsApp berhasil disimpan.');
    }

    // ── Local WA Device Management ────────────────────────────────────────────

    private function pgtwaGateway(): ?WhatsappGateway
    {
        return WhatsappGateway::where('provider', 'pgtwa')->where('is_active', true)->first();
    }

    /**
     * Duplikat & sinkronkan tabel whatsapp_gateways dari DB A (mysql, pinned) ke
     * DB B (mysql_b) sehingga IDENTIK di kedua perusahaan. Dipanggil setelah aksi
     * yang menyentuh is_default via query-builder bulk update — yang MELEWATI
     * Eloquent event (InventoryMirrorObserver hanya mirror save/delete per-model).
     * Efek: link/scan WA cukup dari salah satu perusahaan; yang lain otomatis sama.
     */
    private function mirrorGatewaysToB(): void
    {
        try {
            $b    = \DB::connection(\App\Services\CompanyContext::CONNECTION_B);
            $rows = WhatsappGateway::all();               // dari mysql (pinned)
            $ids  = [];
            foreach ($rows as $row) {
                $ids[] = $row->id;
                $b->table('whatsapp_gateways')->updateOrInsert(['id' => $row->id], $row->getAttributes());
            }
            // Hapus baris di B yang sudah tak ada di A agar benar-benar identik.
            if (!empty($ids)) {
                $b->table('whatsapp_gateways')->whereNotIn('id', $ids)->delete();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[WAGatewayMirror] gagal sinkron ke DB B: ' . $e->getMessage());
        }
    }

    private function gatewayUrl(): string
    {
        // Priority: settings → pgtwa gateway api_url → config fallback
        $url = setting('wa_gateway_url')
            ?: $this->pgtwaGateway()?->api_url
            ?: config('services.wa_gateway.url', 'http://localhost:3001');
        return rtrim($url, '/');
    }

    private function gatewayKey(): string
    {
        // Priority: settings → pgtwa gateway api_key → config fallback
        return setting('wa_gateway_key')
            ?: $this->pgtwaGateway()?->api_key
            ?: config('services.wa_gateway.key', '');
    }

    public function waServerDetect()
    {
        // Kandidat URL yang dicoba: saved > localhost variants
        $savedUrl   = setting('wa_gateway_url', '');
        $candidates = array_unique(array_filter([
            $savedUrl,
            // Instalasi Docker: gateway jalan di service `wa-gateway` (WA_GATEWAY_URL di .env).
            config('services.wa_gateway.url', ''),
            'http://localhost:3001',
            'http://127.0.0.1:3001',
        ]));

        foreach ($candidates as $baseUrl) {
            $baseUrl = rtrim($baseUrl, '/');
            try {
                $ping = Http::timeout(3)->get("{$baseUrl}/status");
                if (!$ping->successful()) continue;
                $body = $ping->json() ?? [];
                // Dukung dua format: { sessions: [...] } dan { status: 'ok' }
                if (!array_key_exists('sessions', $body) && ($body['status'] ?? '') !== 'ok') continue;

                // Deteksi API key: /config → config.json di disk → saved → default
                $apiKey = null;
                try {
                    $cfg = Http::timeout(2)->get("{$baseUrl}/config");
                    if ($cfg->successful()) $apiKey = $cfg->json()['api_key'] ?? null;
                } catch (\Exception $e) {}

                if (!$apiKey) $apiKey = $this->readWaGatewayKey();
                if (!$apiKey) $apiKey = setting('wa_gateway_key', '');
                if (!$apiKey) $apiKey = config('services.wa_gateway.key', '');

                // Validasi key. (Tidak lagi menebak kunci default lama — kunci itu publik di repo
                // dan gateway kini menolak berjalan dengan kunci default.)
                $keyOk = false;
                if ($apiKey) {
                    $test  = Http::withHeaders(['x-api-key' => $apiKey])->timeout(3)->get("{$baseUrl}/sessions");
                    $keyOk = $test->successful();
                }

                if ($keyOk) {
                    \App\Models\Setting::set('wa_gateway_url', $baseUrl, 'URL Server WA Gateway', 'text', 'whatsapp_settings');
                    \App\Models\Setting::set('wa_gateway_key', $apiKey,  'API Key Server WA Gateway', 'text', 'whatsapp_settings');
                }

                return response()->json([
                    'online' => true,
                    'url'    => $baseUrl,
                    'key_ok' => $keyOk,
                    'saved'  => $keyOk,
                ]);

            } catch (\Exception $e) {
                continue;
            }
        }

        return response()->json(['online' => false]);
    }

    public function waServerSave(\Illuminate\Http\Request $request)
    {
        $data = $request->validate([
            'url' => 'required|url',
            'key' => 'required|string|max:200',
        ]);
        \App\Models\Setting::set('wa_gateway_url', rtrim($data['url'], '/'), 'URL Server WA Gateway', 'text', 'whatsapp_settings');
        \App\Models\Setting::set('wa_gateway_key', $data['key'], 'API Key Server WA Gateway', 'text', 'whatsapp_settings');
        return response()->json(['status' => true, 'msg' => 'Tersimpan.']);
    }

    /**
     * Baca API key langsung dari config.json wa-gateway di disk.
     * Coba beberapa lokasi umum relatif terhadap billing app.
     */
    private function readWaGatewayKey(): ?string
    {
        $candidates = [
            base_path('../wa-gateway/config.json'),          // htdocs/wa-gateway (sibling)
            base_path('../../wa-gateway/config.json'),       // dua level ke atas
            '/var/www/wa-gateway/config.json',               // VPS umum
            '/home/wa-gateway/config.json',
        ];

        foreach ($candidates as $path) {
            if (!file_exists($path)) continue;
            $data = json_decode(file_get_contents($path), true);
            if (!empty($data['api_key'])) {
                return $data['api_key'];
            }
        }

        return null;
    }

    public function waDevices()
    {
        // DB is source of truth — only show sessions that are registered
        $dbIds = WhatsappGateway::where('provider', 'pgtwa')
            ->pluck('sender_number')
            ->all();

        try {
            $r    = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                ->timeout(5)
                ->get($this->gatewayUrl() . '/sessions');
            $data = $r->json();

            if (isset($data['sessions']) && is_array($data['sessions'])) {
                $data['reseller_sessions'] = count(array_filter($data['sessions'], fn($s) => self::isResellerSession($s['id'] ?? null)));
                $data['sessions'] = array_values(array_filter(
                    $data['sessions'],
                    fn($s) => in_array($s['id'] ?? null, $dbIds) && !self::isResellerSession($s['id'] ?? null)
                ));
            }

            return response()->json($data);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'msg' => 'Gateway offline: ' . $e->getMessage()]);
        }
    }

    public function waDeviceCreate(Request $request)
    {
        $data = $request->validate([
            // Awalan "reseller-" dicadangkan untuk sesi WA mitra (ResellerWaSession).
            'session_id' => ['required', 'alpha_dash', 'max:40', 'not_regex:/^reseller-/i'],
            'name'       => 'required|string|max:80',
        ], ['session_id.not_regex' => 'Session ID berawalan "reseller-" dicadangkan untuk WhatsApp mitra.']);

        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                ->timeout(10)
                ->post($this->gatewayUrl() . '/sessions', $data);
            $res = $r->json();
            if ($res['status'] ?? false) {
                $gwUrl = $this->gatewayUrl();
                $gwKey = $this->gatewayKey();

                // Jadikan default jika belum ada default non-qiscus
                $hasDefault = WhatsappGateway::where('is_default', true)
                    ->where('provider', '!=', 'qiscus')
                    ->exists();

                WhatsappGateway::updateOrCreate(
                    ['provider' => 'pgtwa', 'sender_number' => $data['session_id']],
                    [
                        'name'       => $data['name'],
                        'api_url'    => $gwUrl,
                        'api_key'    => $gwKey,
                        'is_active'  => true,
                        'is_default' => !$hasDefault,
                    ]
                );

                // Sync URL & key ke semua gateway pgtwa yang ada
                WhatsappGateway::where('provider', 'pgtwa')
                    ->update(['api_url' => $gwUrl, 'api_key' => $gwKey]);
            }
            return response()->json($res);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'msg' => $e->getMessage()]);
        }
    }

    public function waDeviceDelete(string $id)
    {
        $serverMsg = null;
        // Coba hapus dari server gateway
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                ->timeout(10)
                ->delete($this->gatewayUrl() . '/sessions/' . $id);
            $serverMsg = $r->json()['msg'] ?? null;
        } catch (\Exception $e) {
            $serverMsg = $e->getMessage();
        }

        // Selalu hapus dari DB, terlepas dari respons server
        WhatsappGateway::where('provider', 'pgtwa')->where('sender_number', $id)->delete();
        $this->mirrorGatewaysToB();   // jaga tabel gateway A & B tetap identik

        return response()->json(['status' => true, 'msg' => $serverMsg ?? 'Sesi dihapus.']);
    }

    public function waDeviceQr(string $id)
    {
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                ->timeout(5)
                ->get($this->gatewayUrl() . '/sessions/' . $id . '/qr');
            return response()->json($r->json());
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'msg' => $e->getMessage()]);
        }
    }

    public function waDeviceLogout(string $id)
    {
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                ->timeout(10)
                ->post($this->gatewayUrl() . '/sessions/' . $id . '/logout');
            return response()->json($r->json());
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'msg' => $e->getMessage()]);
        }
    }

    public function waDeviceReconnect(string $id)
    {
        try {
            $r = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                ->timeout(10)
                ->post($this->gatewayUrl() . '/sessions/' . $id . '/reconnect');
            return response()->json($r->json());
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'msg' => $e->getMessage()]);
        }
    }

    public function waDeviceSync(Request $request, string $id)
    {
        $phone = $request->input('phone');

        if (!$phone) {
            try {
                $r     = Http::withHeaders(['x-api-key' => $this->gatewayKey()])
                    ->timeout(5)
                    ->get($this->gatewayUrl() . '/sessions/' . $id . '/qr');
                $phone = $r->json()['phone'] ?? null;
            } catch (\Exception $e) {}
        }

        $gw = WhatsappGateway::where('provider', 'pgtwa')->where('sender_number', $id)->first();
        if ($gw && $phone) {
            $extra          = $gw->extra ?? [];
            $extra['phone'] = $phone;
            $gw->update(['extra' => $extra]);
        }

        return response()->json(['status' => true]);
    }

    public function saveChannels(Request $request)
    {
        $channels   = $request->input('channels', []);
        $qiscusIds  = WhatsappGateway::where('provider', 'qiscus')->pluck('id')->flip()->all();

        foreach ($channels as $id => $data) {
            $gatewayId = $data['gateway_id'] ?: null;
            $isQiscus  = $gatewayId && isset($qiscusIds[$gatewayId]);

            $update = [
                'whatsapp_gateway_id' => $gatewayId,
                'is_active'           => (int) ($data['is_active'] ?? 0),
            ];

            // Jangan timpa qiscus_template_name jika gateway Qiscus dipilih
            // (template Qiscus diatur dari halaman /qiscus)
            if (!$isQiscus) {
                $update['qiscus_template_name'] = trim($data['qiscus_template_name'] ?? '');
            }

            NotificationChannel::where('id', $id)->update($update);
        }
        return back()->with('success', 'Konfigurasi notifikasi berhasil disimpan.');
    }
}
