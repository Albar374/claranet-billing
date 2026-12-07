<?php
namespace App\Services;

use App\Models\Invoice;
use App\Models\Customer;
use App\Models\NotificationChannel;
use App\Models\ProjectTicket;
use App\Models\RelocationTicket;
use App\Models\Ticket;
use App\Models\WhatsappGateway;
use App\Models\WhatsappTemplate;
use App\Models\WhatsappLog;
use Illuminate\Support\Facades\Http;

class WhatsappService
{
    /** Detail error terakhir dari sendQiscusWithCustomTemplate/sendQiscusBroadcast
     *  (dipakai broadcast pengumuman untuk menampilkan alasan gagal per pelanggan). */
    public ?string $lastError = null;

    public function send(string $phone, string $message, ?WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        // RESPECT deactivation: kalau caller spesifik tentang notification type DAN
        // gateway null, cek apakah channel-nya memang dimatikan oleh admin. Jangan
        // fallback diam-diam ke default — itu yang sebelumnya bikin notifikasi
        // tetap terkirim meskipun user sudah klik "non-aktifkan" di Saluran Notifikasi.
        if (!$gateway && $notificationType !== '') {
            $channel = NotificationChannel::where('notification_type', $notificationType)->first();
            if ($channel && !$channel->is_active) {
                \Log::info("WA notif skip — channel '{$notificationType}' dimatikan oleh admin.");
                return false;
            }
        }

        // Fallback ke default gateway hanya untuk ad-hoc send (tanpa notification type)
        // atau kalau channel belum pernah dikonfigurasi (row tidak ada).
        $gateway = $gateway ?? WhatsappGateway::getDefault();
        if (!$gateway) return false;

        $log = WhatsappLog::create([
            'phone'      => $phone,
            'message'    => $message,
            'gateway_id' => $gateway->id,
            'status'     => 'pending',
        ]);

        try {
            $response = match ($gateway->provider) {
                'fonnte'   => $this->sendFonnte($gateway, $phone, $message),
                'wablas'   => $this->sendWablas($gateway, $phone, $message),
                'ultramsg' => $this->sendUltramsg($gateway, $phone, $message),
                'pgtwa'    => $this->sendPgtwa($gateway, $phone, $message, $buttons, $image, $footer, $useButtonEndpoint),
                'qiscus'   => $this->sendQiscus($gateway, $phone, $message, $notificationType, $vars),
                'local'    => $this->sendLocal($phone, $message, $this->resellerLocalSessionId($gateway)),
                default    => $this->sendCustom($gateway, $phone, $message),
            };

            $log->update(['status' => 'sent', 'response' => json_encode($response), 'sent_at' => now()]);
            return true;
        } catch (\Throwable $e) {
            // Tangkap \Throwable (bukan hanya \Exception) — \Error/\TypeError di dalam
            // provider send jangan sampai naik & membatalkan operasi pemanggil.
            $log->update(['status' => 'failed', 'response' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Session Baileys utk provider local: HANYA gateway transient milik reseller
     * (extra.reseller_id, dari forReseller) yang meneruskan extra.session_id.
     * Gateway ISP → null (perilaku lama: sesi pertama yang connected).
     */
    private function resellerLocalSessionId(WhatsappGateway $gw): ?string
    {
        $extra = is_array($gw->extra) ? $gw->extra : [];
        if (empty($extra['reseller_id'])) return null;
        $sid = (string) ($extra['session_id'] ?? '');
        return $sid !== '' ? $sid : null;
    }

    /**
     * Gateway WA reseller utk NOTIFIKASI PELANGGAN milik reseller. Non-null hanya bila
     * reseller mengaktifkan whatsapp_gateway_config.customer_notif DAN gateway-nya siap:
     *  - provider local → sesi Baileys reseller sedang connected;
     *  - provider lain  → token terisi.
     * Null → pakai gateway ISP seperti biasa.
     */
    public function resellerCustomerGateway(?\App\Models\Reseller $r): ?WhatsappGateway
    {
        if (!$r) return null;
        $cfg = (array) ($r->whatsapp_gateway_config ?? []);
        if (!filter_var($cfg['customer_notif'] ?? false, FILTER_VALIDATE_BOOLEAN)) return null;

        $provider = strtolower(trim((string) ($cfg['provider'] ?? '')));
        if ($provider === '') return null;
        if ($provider === 'local') {
            if (!ResellerWaSession::isConnected($r)) return null;
        } elseif (trim((string) ($cfg['token'] ?? '')) === '') {
            return null;
        }
        return static::forReseller($r);
    }

    /**
     * Coba kirim notifikasi pelanggan lewat WA reseller (bila pelanggan milik reseller &
     * resellerCustomerGateway() tersedia). True = terkirim → pemanggil selesai.
     * False = tidak berlaku / gagal → pemanggil lanjut perilaku lama (gateway ISP).
     * Channel notifikasi yang dimatikan admin tetap dihormati (tidak dikirim).
     */
    private function sendViaResellerGateway(?Customer $c, string $phone, string $type, array $vars, ?\App\Models\Reseller $reseller = null): bool
    {
        if (!$c || $phone === '') return false;
        try {
            $reseller = $reseller ?? ($c->reseller_id ? $c->reseller : null);
            if (!$reseller) return false;

            $channel = NotificationChannel::where('notification_type', $type)->first();
            if ($channel && !$channel->is_active) return false;

            $gw = $this->resellerCustomerGateway($reseller);
            if (!$gw) return false;

            // Template WA reseller kustom (Konfigurasi → Template WA) diutamakan untuk jenis
            // yang dikelola reseller — dikirim sebagai teks biasa (tanpa tombol/gambar ISP).
            $custom = $this->resellerCustomTemplate($reseller, $type);
            if ($custom !== null) {
                $message = $this->renderResellerTemplate($custom, $this->resellerTemplateVars($vars));
                if (trim($message) === '') return false;
                return $this->send($phone, $message, $gw, $type, $vars);
            }

            $message = $this->renderMessage($type, $vars, $gw);
            if ($message === null || $message === '') return false;

            return $this->send($phone, $message, $gw, $type, $vars,
                $this->getTemplateButtons($type, $vars),
                $this->getTemplateImage($type, $vars),
                $this->getTemplateFooter($type, $vars),
                $this->getTemplateUseButton($type));
        } catch (\Throwable $e) {
            \Log::warning('[WA reseller] gagal kirim notif pelanggan, fallback ke gateway ISP', [
                'customer_id' => $c->id, 'type' => $type, 'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /** Jenis notifikasi pelanggan yang punya template reseller (ResellerPortalController::templateTypes). */
    private const RESELLER_CUSTOMER_TEMPLATE_KEYS = ['invoice', 'payment_confirm', 'payment_reminder'];

    /** Template WA reseller KUSTOM (whatsapp_templates[key]); null → pakai template ISP. */
    private function resellerCustomTemplate(\App\Models\Reseller $reseller, string $type): ?string
    {
        if (!in_array($type, self::RESELLER_CUSTOMER_TEMPLATE_KEYS, true)) return null;
        $stored = (array) ($reseller->whatsapp_templates ?? []);
        $tpl    = $stored[$type] ?? null;
        return (is_string($tpl) && trim($tpl) !== '') ? $tpl : null;
    }

    /**
     * Petakan vars notifikasi ISP → vars template reseller. Template reseller menulis
     * "Rp {total}" sehingga total dikirim tanpa awalan "Rp"; metode = metode_bayar.
     */
    private function resellerTemplateVars(array $vars): array
    {
        $total = trim((string) ($vars['total'] ?? ''));
        $total = trim((string) preg_replace('/^Rp\.?\s*/i', '', $total));
        return array_merge($vars, [
            'nama_pelanggan' => (string) ($vars['nama_pelanggan'] ?? ''),
            'nomor_invoice'  => (string) ($vars['nomor_invoice'] ?? ''),
            'paket'          => (string) ($vars['paket'] ?? ''),
            'total'          => $total,
            'jatuh_tempo'    => (string) ($vars['jatuh_tempo'] ?? ''),
            'periode'        => (string) ($vars['periode'] ?? ''),
            'link_invoice'   => (string) ($vars['link_invoice'] ?? ''),
            'nama_isp'       => (string) ($vars['nama_isp'] ?? ''),
            'metode'         => (string) ($vars['metode'] ?? $vars['metode_bayar'] ?? ''),
            'tanggal_bayar'  => (string) ($vars['tanggal_bayar'] ?? ''),
            'sisa_hari'      => (string) ($vars['sisa_hari'] ?? ''),
        ]);
    }

    private function renderResellerTemplate(string $template, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            if (is_scalar($v) || $v === null) $map['{' . $k . '}'] = (string) $v;
        }
        return strtr($template, $map);
    }

    /**
     * Telegram bot reseller (tambahan, BUKAN pengganti WA) untuk notifikasi pelanggan
     * milik reseller. No-op untuk pelanggan tanpa reseller. Tidak pernah melempar —
     * hasilnya tidak mempengaruhi alur/return WhatsApp.
     */
    private function notifyResellerTelegram(?Customer $c, string $type, array $vars, ?\App\Models\Reseller $reseller = null): void
    {
        if (!$c) return;
        try {
            if (!$reseller && !$c->reseller_id) return;
            if (!class_exists(\App\Services\ResellerTelegram::class)) return;
            $reseller = $reseller ?? $c->reseller;
            if (!$reseller) return;

            // Channel yang dimatikan admin tetap dihormati (sama seperti WA reseller).
            $channel = NotificationChannel::where('notification_type', $type)->first();
            if ($channel && !$channel->is_active) return;

            \App\Services\ResellerTelegram::notify($reseller, 'customer', (int) $c->id, $type, $this->resellerTemplateVars($vars));
        } catch (\Throwable $e) {
            \Log::warning('[Telegram reseller] gagal kirim notif pelanggan', [
                'customer_id' => $c->id, 'type' => $type, 'error' => $e->getMessage(),
            ]);
        }
    }

    private function sendFonnte(WhatsappGateway $gw, string $phone, string $message): array
    {
        $r = Http::withHeaders(['Authorization' => $gw->api_key])
            ->post($gw->api_url, ['target' => $phone, 'message' => $message]);
        return $r->json() ?? [];
    }

    private function sendWablas(WhatsappGateway $gw, string $phone, string $message): array
    {
        $r = Http::withHeaders(['Authorization' => $gw->api_key])
            ->post($gw->api_url, ['phone' => $phone, 'message' => $message, 'secret' => $gw->api_key]);
        return $r->json() ?? [];
    }

    private function sendUltramsg(WhatsappGateway $gw, string $phone, string $message): array
    {
        $r = Http::post($gw->api_url, ['token' => $gw->api_key, 'to' => $phone, 'body' => $message]);
        return $r->json() ?? [];
    }

    private function sendPgtwa(WhatsappGateway $gw, string $phone, string $message, array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): array
    {
        // Prioritaskan URL & key dari settings (dikonfigurasi user), bukan DB yang bisa stale
        $rawUrl = setting('wa_gateway_url') ?: $gw->api_url ?: '';
        $apiKey = setting('wa_gateway_key') ?: $gw->api_key ?: '';

        if (!$rawUrl) throw new \Exception('PGTWA: URL gateway belum dikonfigurasi.');
        if (!$apiKey) throw new \Exception('PGTWA: API key gateway belum dikonfigurasi.');

        // Hapus suffix endpoint jika ada (/send-message, /send-button, dll)
        $base = rtrim(preg_replace('#/send(-\w+)?$#i', '', rtrim($rawUrl, '/')), '/');

        // /send-button butuh image, fallback ke /send-message jika tidak ada
        $useButton = ($useButtonEndpoint || !empty($buttons)) && !empty($image);

        if ($useButton) {
            $url     = $base . '/send-button';
            $payload = [
                'api_key' => $apiKey,
                'sender'  => $gw->sender_number,
                'phone'   => $phone,
                'number'  => $phone,
                'message' => $message,
                'image'   => $image,
                'button'  => $buttons,
            ];
            if ($footer) $payload['footer'] = $footer;
        } else {
            $url     = $base . '/send-message';
            $payload = [
                'api_key' => $apiKey,
                'sender'  => $gw->sender_number,
                'phone'   => $phone,
                'number'  => $phone,
                'message' => $message,
            ];
        }

        \Illuminate\Support\Facades\Log::debug('[PGTWA] Send', ['url' => $url, 'phone' => $phone, 'session' => $gw->sender_number]);

        $r = Http::withHeaders(['x-api-key' => $apiKey])
            ->timeout(15)
            ->post($url, $payload);

        if ($r->failed()) {
            throw new \Exception('PGTWA HTTP ' . $r->status() . ': ' . $r->body());
        }

        $json = $r->json() ?? [];
        if (!($json['status'] ?? $json['success'] ?? false)) {
            throw new \Exception($json['msg'] ?? $json['error'] ?? 'PGTWA: gagal mengirim pesan.');
        }

        return $json;
    }

    private function sendQiscus(WhatsappGateway $gw, string $phone, string $message, string $notificationType = '', array $vars = []): array
    {
        $extra     = $gw->extra ?? [];
        $appId     = trim($extra['app_id']    ?? '');
        $channelId = (int) ($extra['channel_id'] ?? 0);

        if (!$appId || !$channelId) {
            throw new \Exception('Qiscus: app_id dan channel_id wajib diisi. Channel ID harus angka integer.');
        }

        // Ambil konfigurasi template dari notification_channels
        $tplName       = '';
        $namespace     = '';
        $langCode      = 'id';
        $paramsMapping = [];

        if ($notificationType) {
            $ch = \App\Models\NotificationChannel::where('notification_type', $notificationType)->first();
            if ($ch && $ch->qiscus_template_name) {
                $tplName       = $ch->qiscus_template_name;
                $namespace     = $ch->qiscus_template_namespace ?? '';
                $langCode      = $ch->qiscus_language_code ?? 'id';
                $paramsMapping = $ch->qiscus_template_params
                    ? json_decode($ch->qiscus_template_params, true) ?? []
                    : [];
            }
        }

        if (!$tplName) {
            // Qiscus hanya mendukung pengiriman berbasis template (WhatsApp BSP).
            // Kirim free-text tidak didukung — log warning dan return sukses semu
            // agar tidak mengganggu alur notifikasi lain.
            throw new \Exception(
                $notificationType
                    ? 'Qiscus: template belum dikonfigurasi untuk notifikasi "' . $notificationType . '". Atur di halaman /qiscus.'
                    : 'Qiscus tidak mendukung kirim pesan bebas. Gunakan gateway lain untuk kirim manual.'
            );
        }

        // Normalize phone
        $phone = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }

        // Build parameters
        // Jika ada mapping (array nama variabel), gunakan $vars untuk ambil nilai sesuai urutan
        // Jika tidak ada mapping, kirim pesan sebagai 1 parameter (sanitized)
        // Pakai helper SHARED yang sama dengan sendQiscusWithCustomTemplate().
        // Jika vars kosong, fallback ke $message (kompatibel dengan kirim manual).
        if (!empty($paramsMapping) && !empty($vars)) {
            $parameters = $this->buildQiscusParameters($paramsMapping, $vars, $message);
        } else {
            $parameters = $this->buildQiscusParameters([], [], $message);
        }

        $url  = "https://omnichannel.qiscus.com/whatsapp/v1/{$appId}/{$channelId}/messages";
        $body = [
            'to'   => $phone,
            'type' => 'template',
            'template' => [
                'namespace' => $namespace,
                'name'      => $tplName,
                'language'  => ['policy' => 'deterministic', 'code' => $langCode],
                'components' => [
                    ['type' => 'body', 'parameters' => $parameters],
                ],
            ],
        ];

        $r = Http::withHeaders([
            'Qiscus-App-Id'     => $appId,
            'Qiscus-Secret-Key' => $gw->api_key,
            'Content-Type'      => 'application/json',
        ])->timeout(15)->post($url, $body);

        if ($r->failed()) {
            throw new \Exception('Qiscus error: ' . $r->status() . ' ' . $r->body());
        }

        return $r->json() ?? [];
    }

    private function sendCustom(WhatsappGateway $gw, string $phone, string $message): array
    {
        $r = Http::withHeaders(['Authorization' => 'Bearer ' . $gw->api_key])
            ->post($gw->api_url, ['phone' => $phone, 'message' => $message]);
        return $r->json() ?? [];
    }

    private function sendLocal(string $phone, string $message, ?string $sessionId = null): array
    {
        $url    = config('services.wa_gateway.url', 'http://localhost:3001');
        $apiKey = config('services.wa_gateway.key', '');

        $payload = ['phone' => $phone, 'message' => $message];
        // Pilih sesi/gateway lokal tertentu (opsional). Server fallback ke sesi
        // pertama yang connected bila session_id tak dikirim / tak terhubung.
        if ($sessionId) $payload['session_id'] = $sessionId;

        $r = Http::withHeaders(['x-api-key' => $apiKey])
            ->timeout(15)
            ->post("{$url}/api/send", $payload);

        if ($r->failed()) {
            throw new \Exception("WA Local Gateway error: " . $r->status() . ' ' . $r->body());
        }

        $data = $r->json();
        if (!($data['success'] ?? false)) {
            throw new \Exception($data['error'] ?? 'Unknown error from WA Gateway');
        }

        return $data;
    }

    /**
     * Kirim teks via gateway LOKAL pada SESI tertentu (session_id). Dicatat ke
     * WhatsappLog. Dipakai CS Online agar admin bisa memilih gateway/sesi lokal
     * yang sudah terdaftar. $sessionId kosong → sesi pertama yang connected.
     */
    public function sendLocalText(string $phone, string $message, ?string $sessionId = null): bool
    {
        $gateway = WhatsappGateway::where('provider', 'local')->first();
        $log = WhatsappLog::create([
            'phone'      => $phone,
            'message'    => $message,
            'gateway_id' => $gateway?->id,
            'status'     => 'pending',
        ]);
        try {
            $resp = $this->sendLocal($phone, $message, $sessionId);
            $log->update(['status' => 'sent', 'response' => json_encode($resp), 'sent_at' => now()]);
            return true;
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'response' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Kirim gambar via gateway lokal. $imageBase64 = base64 mentah (tanpa prefix data:).
     * Balikan array response gateway; lempar Exception bila gagal.
     */
    public function sendLocalImage(string $phone, string $imageBase64, string $caption = ''): array
    {
        $url    = config('services.wa_gateway.url', 'http://localhost:3001');
        $apiKey = config('services.wa_gateway.key', '');

        $r = Http::withHeaders(['x-api-key' => $apiKey])
            ->timeout(30)
            ->post("{$url}/api/send-media", ['phone' => $phone, 'image' => $imageBase64, 'caption' => $caption]);

        if ($r->failed()) {
            throw new \Exception("WA Local Gateway error: " . $r->status() . ' ' . $r->body());
        }

        $data = $r->json();
        if (!($data['success'] ?? false)) {
            throw new \Exception($data['error'] ?? 'Unknown error from WA Gateway');
        }

        return $data;
    }

    public function getLocalGatewayStatus(): array
    {
        $url    = config('services.wa_gateway.url', 'http://localhost:3001');
        $apiKey = config('services.wa_gateway.key', '');

        try {
            // /status = daftar SEMUA sesi (no-auth). Gateway multi-device: terhubung bila
            // ADA sesi mana pun yg connected — bukan hanya sesi bernama "default".
            // (sendLocal juga memakai sesi connected mana pun, jadi ini konsisten.)
            $r        = Http::withHeaders(['x-api-key' => $apiKey])->timeout(5)->get("{$url}/status");
            $sessions = $r->json('sessions') ?? [];
            $active   = collect($sessions)->firstWhere('status', 'connected');

            return [
                'status'    => $active ? 'connected' : ($sessions ? 'qr' : 'disconnected'),
                'connected' => (bool) $active,
                'phone'     => $active['phone'] ?? null,
                'sessions'  => $sessions,
            ];
        } catch (\Exception $e) {
            return ['status' => 'offline', 'connected' => false, 'error' => $e->getMessage()];
        }
    }

    public function broadcastViaLocal(string $message, array $phones, int $delayMs = 2000): bool
    {
        $url    = config('services.wa_gateway.url', 'http://localhost:3001');
        $apiKey = config('services.wa_gateway.key', '');

        $messages = array_map(fn($p) => ['phone' => $p, 'message' => $message], $phones);

        try {
            Http::withHeaders(['x-api-key' => $apiKey])
                ->timeout(10)
                ->post("{$url}/api/send-bulk", ['messages' => $messages, 'delay_ms' => $delayMs]);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Render pesan dari local template.
     * Untuk gateway Qiscus, local template tidak wajib ada.
     * Kembalikan null jika template tidak ada dan gateway bukan Qiscus.
     */
    private function renderMessage(string $type, array $vars, ?WhatsappGateway $gateway): ?string
    {
        $template = WhatsappTemplate::getByType($type);
        if ($template) return $template->render($vars);
        if ($gateway?->provider === 'qiscus') return '';
        return null;
    }

    /** Ambil buttons dari template (sudah di-render variabelnya). */
    private function getTemplateButtons(string $type, array $vars): array
    {
        $template = WhatsappTemplate::getByType($type);
        if (!$template || !$template->hasButtons()) return [];
        return $template->renderButtons($vars);
    }

    /** Ambil image_url dari template (sudah di-render variabelnya). */
    private function getTemplateImage(string $type, array $vars): string
    {
        $template = WhatsappTemplate::getByType($type);
        if (!$template || !$template->image_url) return '';
        $url = $template->image_url;
        foreach ($vars as $key => $val) { $url = str_replace('{'.$key.'}', $val, $url); }
        return $url;
    }

    /** Cek apakah template menggunakan endpoint send-button (message_type = button). */
    private function getTemplateUseButton(string $type): bool
    {
        $template = WhatsappTemplate::getByType($type);
        return $template?->isButtonMessage() ?? false;
    }

    /** Ambil footer dari template (sudah di-render variabelnya). */
    private function getTemplateFooter(string $type, array $vars): string
    {
        $template = WhatsappTemplate::getByType($type);
        if (!$template || !$template->footer) return '';
        $footer = $template->footer;
        foreach ($vars as $key => $val) { $footer = str_replace('{'.$key.'}', $val, $footer); }
        return $footer;
    }

    public function sendInvoiceNotification(Invoice $invoice, ?\App\Models\Reseller $reseller = null): bool
    {
        $invoice->load(['customer.package', 'customer.zone']);
        $c       = $invoice->customer;
        // AKUN INDUK: anggota mode tagihan gabungan + notify_members=0 → WA invoice per layanan tidak dikirim
        // (ditagih lewat tagihan gabungan ke PIC). true = dianggap tertangani (tak dicoba ulang). Gagal cek → false.
        if (\App\Support\Features\CustomerGroups::suppressInvoiceNotification($c)) return true;
        $gateway = NotificationChannel::gatewayFor('invoice');
        // Customer accessor `whatsapp_number` sudah normalize otomatis ke format 62xxx.
        $custWa = $c->whatsapp_number;

        // Nomor WA reseller — normalize manual karena Reseller belum punya accessor
        $resellerRaw = $reseller?->whatsapp ?: $reseller?->phone ?: '';
        $resellerWa  = preg_replace('/\D/', '', (string) $resellerRaw);
        if ($resellerWa !== '' && str_starts_with($resellerWa, '0')) $resellerWa = '62' . substr($resellerWa, 1);

        // Nomor WA Customer Service — fallback ke nomor telepon perusahaan
        $csWaRaw = setting('contact_cs_whatsapp', setting('company_phone', ''));
        $csWa    = preg_replace('/\D/', '', (string) $csWaRaw);
        if ($csWa !== '' && str_starts_with($csWa, '0')) $csWa = '62' . substr($csWa, 1);

        // Nomor WA Admin Pembayaran — fallback ke nomor CS
        $payWaRaw = setting('contact_payment_whatsapp', $csWaRaw);
        $payWa    = preg_replace('/\D/', '', (string) $payWaRaw);
        if ($payWa !== '' && str_starts_with($payWa, '0')) $payWa = '62' . substr($payWa, 1);

        $vars = [
            'nama_pelanggan'    => $c->name,
            'id_pelanggan'      => $c->customer_id,
            'alamat'            => $c->installation_address ?? $c->address ?? '',
            'no_hp'             => $custWa,
            'whatsapp'          => $custWa,
            'email'             => $c->email ?? '',
            'paket'             => $c->package?->name ?? '',
            'status'            => $c->status ?? '',
            'tanggal_bergabung' => $c->join_date ? \Carbon\Carbon::parse($c->join_date)->isoFormat('D MMMM YYYY') : '',
            'tanggal_tagihan'   => (string) ($c->billing_date ?? ''),
            'zona'              => $c->zone?->name ?? '',
            'pppoe_username'    => $c->pppoe_username ?? '',
            'pppoe_password'    => $c->pppoe_password ?? '',
            'vlan'              => $c->vlan ?? '',
            'nomor_invoice'     => $invoice->invoice_number,
            'periode'           => \Carbon\Carbon::parse($invoice->period_start)->isoFormat('D MMM')
                . ' - ' . \Carbon\Carbon::parse($invoice->period_end)->isoFormat('D MMM YYYY'),
            'total'             => 'Rp ' . number_format($invoice->total_amount, 0, ',', '.'),
            'total_amount'      => 'Rp ' . number_format($invoice->total_amount, 0, ',', '.'),
            'jatuh_tempo'       => \Carbon\Carbon::parse($invoice->due_date)->isoFormat('D MMMM YYYY'),
            'link_invoice'      => $invoice->publicUrl(),
            'link_bayar'        => $invoice->payUrl(),
            'nama_isp'              => setting('company_name', config('app.name')),
            'wa_cs'                 => $csWa,
            'wa_admin_pembayaran'   => $payWa,
            'nama_reseller'     => $reseller?->name ?? '',
            'no_hp_reseller'    => $resellerWa,
            'whatsapp_reseller' => $resellerWa,
        ];
        $vars += \App\Support\Features\Branch\BranchProfile::waVars($c); // MULTI CABANG: {cabang}, {cabang_alamat}, {cabang_wa}, {cabang_rekening}

        // Telegram bot reseller (tambahan) — dipanggil lebih dulu supaya tetap terkirim
        // walau WA gagal / gateway ISP belum ada (yang di bawah bisa throw).
        $this->notifyResellerTelegram($c, 'invoice', $vars, $reseller);

        // Kirim dulu dari WA reseller bila diaktifkan (customer_notif); gagal → gateway ISP.
        if ($this->sendViaResellerGateway($c, (string) $custWa, 'invoice', $vars, $reseller)) {
            return true;
        }
        if (!$gateway) {
            throw new \Exception('Gateway WhatsApp belum dikonfigurasi atau tidak aktif. Atur di menu WhatsApp → Konfigurasi Notifikasi.');
        }

        // Use reseller-specific Qiscus template if configured and gateway is Qiscus
        if ($reseller && $gateway->provider === 'qiscus' && !empty($reseller->qiscus_invoice_template)) {
            if ($custWa === '') {
                throw new \Exception('Pelanggan tidak memiliki nomor WhatsApp.');
            }
            $ok = $this->sendQiscusWithCustomTemplate($gateway, $custWa, $vars, $reseller->qiscus_invoice_template);
            if (!$ok) {
                $lastLog = WhatsappLog::where('phone', $custWa)->latest()->first();
                throw new \Exception($lastLog?->response ?? 'Gagal mengirim ke Qiscus. Cek Log WhatsApp.');
            }
            return true;
        }

        $message = $this->renderMessage('invoice', $vars, $gateway);
        if ($message === null) {
            throw new \Exception('Template WhatsApp "invoice" tidak ditemukan atau tidak aktif. Tambahkan template di menu WhatsApp → Templates.');
        }
        $ok = $this->send($custWa, $message, $gateway, 'invoice', $vars,
            $this->getTemplateButtons('invoice', $vars),
            $this->getTemplateImage('invoice', $vars),
            $this->getTemplateFooter('invoice', $vars),
            $this->getTemplateUseButton('invoice'));
        if (!$ok) {
            $lastLog = WhatsappLog::where('phone', $custWa)->latest()->first();
            $errMsg  = $lastLog?->response ?? 'Gagal mengirim ke gateway. Cek Log WhatsApp untuk detail.';
            throw new \Exception($errMsg);
        }
        return true;
    }

    /**
     * Kirim broadcast via template Qiscus custom (dari BroadcastTemplate). Gateway
     * default = gateway Qiscus aktif (atau default gateway). $tplConfig = array
     * dari BroadcastTemplate::toQiscusConfig().
     */
    public function sendQiscusBroadcast(string $phone, array $vars, array $tplConfig, ?WhatsappGateway $gateway = null): bool
    {
        $this->lastError = null;
        $gateway = $gateway
            ?? WhatsappGateway::where('provider', 'qiscus')->where('is_active', true)->first()
            ?? WhatsappGateway::getDefault();
        if (!$gateway) {
            $this->lastError = 'Tidak ada gateway WhatsApp yang tersedia.';
            return false;
        }
        if ($gateway->provider !== 'qiscus') {
            $this->lastError = 'Gateway aktif bukan Qiscus (provider: ' . $gateway->provider . ').';
            \Log::warning('[Broadcast Qiscus] gateway aktif bukan provider qiscus: ' . $gateway->provider);
            return false;
        }
        return $this->sendQiscusWithCustomTemplate($gateway, $phone, $vars, $tplConfig);
    }

    private function sendQiscusWithCustomTemplate(WhatsappGateway $gw, string $phone, array $vars, array $tplConfig): bool
    {
        // RESELLER OVERRIDE: jika tplConfig memiliki kredensial Qiscus sendiri,
        // pakai itu (template reseller biasanya hanya valid di app Qiscus reseller).
        // Tanpa override, kredensial admin dipakai → bisa 401 saat app berbeda.
        $extra        = $gw->extra ?? [];
        $resellerApp  = trim((string) ($tplConfig['qiscus_app_id']     ?? ''));
        $resellerSec  = trim((string) ($tplConfig['qiscus_secret_key'] ?? ''));
        $resellerChan = (int) ($tplConfig['qiscus_channel_id'] ?? 0);

        $useResellerCreds = $resellerApp !== '' && $resellerSec !== '' && $resellerChan > 0;
        $appId     = $useResellerCreds ? $resellerApp  : trim((string) ($extra['app_id'] ?? ''));
        $secretKey = $useResellerCreds ? $resellerSec  : (string) $gw->api_key;
        $channelId = $useResellerCreds ? $resellerChan : (int) ($extra['channel_id'] ?? 0);

        if (!$appId || !$channelId || !$secretKey) {
            $this->lastError = 'Kredensial Qiscus tidak lengkap (app_id/channel_id/secret_key). Cek Pengaturan → WhatsApp gateway Qiscus.';
            \Log::warning('[Qiscus reseller] kredensial tidak lengkap', [
                'use_reseller_creds' => $useResellerCreds,
                'app_id_empty'       => $appId === '',
                'channel_id_empty'   => $channelId === 0,
                'secret_empty'       => $secretKey === '',
            ]);
            return false;
        }

        $tplName       = $tplConfig['template_name'] ?? '';
        $namespace     = $tplConfig['template_namespace'] ?? '';
        $langCode      = $tplConfig['language_code'] ?? 'id';
        $paramsMapping = $tplConfig['template_params'] ?? [];

        if (!$tplName) {
            $this->lastError = 'Nama template Qiscus kosong.';
            return false;
        }

        // Normalize phone ke format internasional 62xxx (sama dengan sendQiscus())
        $phone = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '0')) $phone = '62' . substr($phone, 1);

        // Bangun parameters SESUAI mapping template. Bila mapping KOSONG → template
        // tidak punya variabel body ({{1}} dst), jadi kirim 0 parameter (JANGAN
        // fallback ke nomor telepon — Qiscus/Meta menolak dgn error 132000 "number of
        // params does not match" bila jumlah param ≠ jumlah variabel di template).
        $parameters = !empty($paramsMapping)
            ? $this->buildQiscusParameters($paramsMapping, $vars, $phone)
            : [];

        // Komponen body hanya disertakan bila template memang punya variabel.
        $components = [];
        if (!empty($parameters)) {
            $components[] = ['type' => 'body', 'parameters' => $parameters];
        }

        $payload = [
            'to'   => $phone,
            'type' => 'template',
            'template' => [
                'namespace' => $namespace,
                'name'      => $tplName,
                'language'  => ['policy' => 'deterministic', 'code' => $langCode],
                'components' => $components,
            ],
        ];

        // Log preview: tampilkan parameter yang dikirim untuk memudahkan debug
        $paramPreview = collect($parameters)->map(fn($p) => $p['text'] ?? '')->implode(' | ');
        $log = WhatsappLog::create([
            'phone'      => $phone,
            'message'    => "[qiscus-tpl:{$tplName}] {$paramPreview}",
            'gateway_id' => $gw->id,
            'status'     => 'pending',
        ]);

        try {
            $r = Http::withHeaders([
                'Qiscus-App-Id'     => $appId,
                'Qiscus-Secret-Key' => $secretKey,
                'Content-Type'      => 'application/json',
            ])->timeout(15)->post("https://omnichannel.qiscus.com/whatsapp/v1/{$appId}/{$channelId}/messages", $payload);

            if ($r->failed()) {
                // Diagnostik mendalam: include source kredensial supaya cepat tahu
                // apakah masalah ada di config admin atau reseller.
                $credSrc = $useResellerCreds ? 'reseller-override' : 'admin-fallback';
                $masked  = substr($appId, 0, 4) . '***' . substr($appId, -3);
                $detail  = "Qiscus error: " . $r->status() . " " . $r->body()
                    . " | creds={$credSrc} app_id={$masked} ch={$channelId} tpl={$tplName}"
                    . " | Payload params: " . json_encode($parameters);
                if ($r->status() === 401) {
                    $detail .= ' | HINT: 401 = kredensial salah. '
                        . ($useResellerCreds
                            ? 'Cek Qiscus App ID + Secret Key reseller di Kemitraan → Detail Reseller → Template Qiscus.'
                            : 'Reseller belum punya kredensial Qiscus sendiri & admin Qiscus tidak otorisasi template ini. Isi Qiscus App ID + Secret Key reseller di Kemitraan → Detail Reseller → Template Qiscus.');
                }
                throw new \Exception($detail);
            }
            $log->update(['status' => 'sent', 'response' => json_encode($r->json()), 'sent_at' => now()]);
            $this->lastError = null;
            return true;
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'response' => $e->getMessage()]);
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    /**
     * Helper SHARED untuk build parameter Qiscus dari mapping nama variabel + data vars.
     * Dipakai oleh sendQiscus() (invoice bulanan admin) dan sendQiscusWithCustomTemplate()
     * (invoice reseller). Logic sanitisasi identik supaya behaviour konsisten.
     *
     * Sanitization:
     * - Cast ke string (handle null, int, dll)
     * - Hapus newline & tab (Meta tolak)
     * - Compress 5+ spasi jadi 4 (Meta tolak "structural whitespace")
     * - Trim
     * - Empty → '-' (Meta error 131008 untuk text kosong)
     */
    private function buildQiscusParameters(array $paramsMapping, array $vars, string $fallback = ''): array
    {
        $sanitize = function ($value) {
            $text = (string) ($value ?? '');
            $text = preg_replace('/[\r\n\t]+/', ' ', $text);
            $text = preg_replace('/ {5,}/', '    ', $text);
            $text = trim($text);
            return $text;
        };

        // Normalize $paramsMapping ke array sederhana [name, name, ...]
        // Support 3 format yang mungkin tersimpan:
        //   - Array: ["nama","invoice","total"]           (admin format / array baru reseller)
        //   - Object: {"nomor_invoice":0,"nama":1}        (format lama reseller UI)
        //   - Object: {"0":"nama","1":"invoice"}          (indexed object)
        $isList = !empty($paramsMapping) && array_keys($paramsMapping) === range(0, count($paramsMapping) - 1);
        if (!$isList && !empty($paramsMapping)) {
            // Cek apakah value-nya numeric (format {name:index}) atau string (format {index:name})
            $firstValue = reset($paramsMapping);
            if (is_numeric($firstValue)) {
                // {name: index} → sort by value, ambil keys
                asort($paramsMapping, SORT_NUMERIC);
                $mapping = array_keys($paramsMapping);
            } else {
                // {index: name} → sort by key, ambil values
                ksort($paramsMapping, SORT_NUMERIC);
                $mapping = array_values($paramsMapping);
            }
        } else {
            $mapping = array_values($paramsMapping);
        }

        if (empty($mapping)) {
            // Tidak ada mapping — kirim fallback (phone) sebagai 1 parameter
            $text = $sanitize($fallback);
            if ($text === '') $text = '-';
            return [['type' => 'text', 'text' => $text]];
        }

        $parameters = [];
        foreach ($mapping as $varName) {
            // Kalau $varName bukan string (mis. user save dengan format salah)
            // → coerce ke string, fallback dash
            if (!is_string($varName)) {
                $parameters[] = ['type' => 'text', 'text' => '-'];
                continue;
            }
            $text = $sanitize($vars[$varName] ?? '');
            if ($text === '') $text = '-';
            $parameters[] = ['type' => 'text', 'text' => $text];
        }
        return $parameters;
    }

    public function sendPaymentReminder(Invoice $invoice, int $daysLeft = 3): bool
    {
        $invoice->loadMissing(['customer.package', 'customer.zone']);
        $c       = $invoice->customer;
        $gateway = NotificationChannel::gatewayFor('payment_reminder');
        $dueDate = $invoice->pending_due_date ?? $invoice->due_date;
        $vars    = [
            'nama_pelanggan'    => $c->name,
            'id_pelanggan'      => $c->customer_id,
            'alamat'            => $c->installation_address ?? $c->address ?? '',
            'no_hp'             => $c->whatsapp_number ?? '',
            'email'             => $c->email ?? '',
            'paket'             => $c->package?->name ?? '',
            'status'            => $c->status ?? '',
            'tanggal_bergabung' => $c->join_date ? \Carbon\Carbon::parse($c->join_date)->isoFormat('D MMMM YYYY') : '',
            'tanggal_tagihan'   => $c->billing_date ?? '',
            'zona'              => $c->zone?->name ?? '',
            'pppoe_username'    => $c->pppoe_username ?? '',
            'pppoe_password'    => $c->pppoe_password ?? '',
            'vlan'              => $c->vlan ?? '',
            'nomor_invoice'     => $invoice->invoice_number,
            'periode'           => \Carbon\Carbon::parse($invoice->period_start)->isoFormat('D MMM')
                . ' - ' . \Carbon\Carbon::parse($invoice->period_end)->isoFormat('D MMM YYYY'),
            'total'             => number_format($invoice->total_amount, 0, ',', '.'),
            'jatuh_tempo'       => \Carbon\Carbon::parse($dueDate)->isoFormat('D MMMM YYYY'),
            'sisa_hari'         => (string) $daysLeft,
            'link_invoice'      => $invoice->publicUrl(),
            'link_bayar'        => $invoice->payUrl(),
            'nama_isp'          => setting('company_name', config('app.name')),
        ];
        $vars += \App\Support\Features\Branch\BranchProfile::waVars($c); // MULTI CABANG
        // Telegram bot reseller (tambahan, tidak mempengaruhi hasil WA).
        $this->notifyResellerTelegram($c, 'payment_reminder', $vars);

        if ($this->sendViaResellerGateway($c, (string) ($c->whatsapp_number ?? ''), 'payment_reminder', $vars)) {
            return true;
        }
        $message = $this->renderMessage('payment_reminder', $vars, $gateway);
        if ($message === null) return false;
        return $this->send($c->whatsapp_number, $message, $gateway, 'payment_reminder', $vars,
            $this->getTemplateButtons('payment_reminder', $vars),
            $this->getTemplateImage('payment_reminder', $vars),
            $this->getTemplateFooter('payment_reminder', $vars),
            $this->getTemplateUseButton('payment_reminder'));
    }

    public function sendPaymentConfirmation(Invoice $invoice, ?\App\Models\Payment $payment = null): bool
    {
        $invoice->load(['customer.package', 'customer.zone']);
        $gateway = NotificationChannel::gatewayFor('payment_confirm');

        if (!$payment) {
            $invoice->loadMissing('payments');
            $payment = $invoice->payments->sortByDesc('paid_at')->first();
        }

        $methodLabel = match($payment?->method ?? '') {
            'cash'     => 'Cash / Tunai',
            'transfer' => 'Transfer Bank',
            'doku'     => 'DOKU' . ($payment->gateway ? ' - ' . $payment->gateway : ''),
            'midtrans' => 'Midtrans',
            'xendit'   => 'Xendit',
            default    => ucfirst($payment?->method ?? '-'),
        };

        $c    = $invoice->customer;
        $vars = [
            'nama_pelanggan'    => $c->name,
            'id_pelanggan'      => $c->customer_id,
            'alamat'            => $c->installation_address ?? $c->address ?? '',
            'no_hp'             => $c->whatsapp_number ?? '',
            'email'             => $c->email ?? '',
            'paket'             => $c->package?->name ?? '',
            'status'            => $c->status ?? '',
            'tanggal_bergabung' => $c->join_date ? \Carbon\Carbon::parse($c->join_date)->isoFormat('D MMMM YYYY') : '',
            'tanggal_tagihan'   => $c->billing_date ?? '',
            'zona'              => $c->zone?->name ?? '',
            'pppoe_username'    => $c->pppoe_username ?? '',
            'pppoe_password'    => $c->pppoe_password ?? '',
            'vlan'              => $c->vlan ?? '',
            'nomor_invoice'     => $invoice->invoice_number,
            'total'             => number_format($invoice->paid_amount, 0, ',', '.'),
            'tanggal_bayar'     => now()->isoFormat('D MMMM YYYY, HH:mm'),
            'metode_bayar'      => $methodLabel,
            'link_invoice'      => $invoice->publicUrl(),
            'link_bayar'        => $invoice->payUrl(),
            'nama_isp'          => setting('company_name', config('app.name')),
        ];
        $vars += \App\Support\Features\Branch\BranchProfile::waVars($c); // MULTI CABANG
        // Telegram bot reseller (tambahan) — sebelum alur WA yang bisa throw.
        $this->notifyResellerTelegram($c, 'payment_confirm', $vars);

        // Kirim dulu dari WA reseller bila diaktifkan (customer_notif); gagal → gateway ISP.
        if ($this->sendViaResellerGateway($c, (string) ($c->whatsapp_number ?? ''), 'payment_confirm', $vars)) {
            return true;
        }
        if (!$gateway) {
            throw new \Exception('Gateway WhatsApp belum dikonfigurasi atau tidak aktif. Atur di menu WhatsApp → Konfigurasi Notifikasi.');
        }
        $message = $this->renderMessage('payment_confirm', $vars, $gateway);
        if ($message === null) {
            throw new \Exception('Template WhatsApp "payment_confirm" tidak ditemukan atau tidak aktif. Tambahkan template di menu WhatsApp → Templates.');
        }
        $ok = $this->send($c->whatsapp_number, $message, $gateway, 'payment_confirm', $vars,
            $this->getTemplateButtons('payment_confirm', $vars),
            $this->getTemplateImage('payment_confirm', $vars),
            $this->getTemplateFooter('payment_confirm', $vars),
            $this->getTemplateUseButton('payment_confirm'));
        if (!$ok) {
            $lastLog = WhatsappLog::where('phone', $c->whatsapp_number)->latest()->first();
            $errMsg  = $lastLog?->response ?? 'Gagal mengirim ke gateway. Cek Log WhatsApp untuk detail.';
            throw new \Exception($errMsg);
        }
        return true;
    }

    public function sendSuspensionNotice(Customer $customer, Invoice $invoice): bool
    {
        // ── GUARD anti salah-kirim (terpusat untuk SEMUA pemanggil) ─────────────
        // Notifikasi "layanan ditangguhkan" HANYA boleh dikirim bila:
        //   (1) pelanggan BENAR-BENAR berstatus isolir SAAT INI (baca ulang dari DB —
        //       cegah race isolir↔reaktivasi: di-isolir lalu keburu di-reaktivasi), DAN
        //   (2) invoice yang direferensikan BELUM lunas/dibatalkan (cegah fallback ke
        //       invoice paid / titip-lunas yang bikin pelanggan lunas dapat notif).
        $conn = $customer->getConnectionName();
        $freshStatus = \App\Models\Customer::on($conn)->whereKey($customer->id)->value('service_status');
        if ($freshStatus !== 'isolir') {
            \Log::info('[Suspension] dilewati — pelanggan tidak berstatus isolir', [
                'customer_id' => $customer->id, 'service_status' => $freshStatus,
            ]);
            return false;
        }
        $invStatus = Invoice::on($conn)->whereKey($invoice->id)->value('status') ?? $invoice->status;
        if (in_array($invStatus, ['paid', 'cancelled'], true)) {
            \Log::info('[Suspension] dilewati — invoice referensi sudah ' . $invStatus, [
                'customer_id' => $customer->id, 'invoice' => $invoice->invoice_number,
            ]);
            return false;
        }

        $customer->loadMissing(['package', 'zone']);
        $gateway = NotificationChannel::gatewayFor('suspension');
        $vars    = [
            'nama_pelanggan'    => $customer->name,
            'id_pelanggan'      => $customer->customer_id,
            'alamat'            => $customer->installation_address ?? $customer->address ?? '',
            'no_hp'             => $customer->whatsapp_number ?? '',
            'email'             => $customer->email ?? '',
            'paket'             => $customer->package?->name ?? '',
            'status'            => $customer->status ?? '',
            'tanggal_bergabung' => $customer->join_date ? \Carbon\Carbon::parse($customer->join_date)->isoFormat('D MMMM YYYY') : '',
            'tanggal_tagihan'   => $customer->billing_date ?? '',
            'zona'              => $customer->zone?->name ?? '',
            'pppoe_username'    => $customer->pppoe_username ?? '',
            'pppoe_password'    => $customer->pppoe_password ?? '',
            'vlan'              => $customer->vlan ?? '',
            'nomor_invoice'     => $invoice->invoice_number,
            'total'             => number_format($invoice->total_amount, 0, ',', '.'),
            // Periode & jatuh tempo invoice yang memicu isolir — biar template bisa info ke pelanggan
            'periode'           => $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->isoFormat('MMMM YYYY') : '',
            'jatuh_tempo'       => $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->isoFormat('D MMMM YYYY') : '',
            // Link bayar & invoice — sengaja ditambahkan supaya template Qiscus bisa pakai
            // tombol/URL "Bayar Sekarang" dan "Lihat Invoice".
            'link_bayar'        => $invoice->payUrl(),
            'link_invoice'      => $invoice->publicUrl(),
            'nama_isp'          => setting('company_name', config('app.name')),
        ];
        $vars += \App\Support\Features\Branch\BranchProfile::waVars($customer); // MULTI CABANG
        if ($this->sendViaResellerGateway($customer, (string) ($customer->whatsapp_number ?? ''), 'suspension', $vars)) {
            return true;
        }
        $message = $this->renderMessage('suspension', $vars, $gateway);
        if ($message === null) return false;
        return $this->send($customer->whatsapp_number, $message, $gateway, 'suspension', $vars,
            $this->getTemplateButtons('suspension', $vars),
            $this->getTemplateImage('suspension', $vars),
            $this->getTemplateFooter('suspension', $vars),
            $this->getTemplateUseButton('suspension'));
    }

    /**
     * Broadcast ke pelanggan yang sedang isolir. Pakai notification_type
     * 'isolir_broadcast' (template Qiscus / WhatsappTemplate). Menyertakan info
     * total tunggakan + link bayar invoice terbaru yang belum lunas.
     */
    public function sendIsolirBroadcast(Customer $customer): bool
    {
        $type    = 'isolir_broadcast';
        $gateway = NotificationChannel::gatewayFor($type);
        $vars    = $this->isolirBroadcastVars($customer);

        if ($this->sendViaResellerGateway($customer, (string) ($customer->whatsapp_number ?? ''), $type, $vars)) {
            return true;
        }
        $message = $this->renderMessage($type, $vars, $gateway);
        if ($message === null) return false;
        return $this->send($customer->whatsapp_number, $message, $gateway, $type, $vars,
            $this->getTemplateButtons($type, $vars),
            $this->getTemplateImage($type, $vars),
            $this->getTemplateFooter($type, $vars),
            $this->getTemplateUseButton($type));
    }

    /**
     * Mode Aman Broadcast: teks broadcast isolir (template 'isolir_broadcast', teks saja) untuk
     * dimasukkan ke antrian. null → kirim langsung seperti biasa (pelanggan memakai gateway WA
     * reseller, atau template lokal tidak ada).
     */
    public function isolirBroadcastQueueText(Customer $customer, ?WhatsappGateway $gateway): ?string
    {
        if ($customer->reseller_id && $this->resellerCustomerGateway($customer->reseller)) return null;
        $message = $this->renderMessage('isolir_broadcast', $this->isolirBroadcastVars($customer), $gateway);
        return ($message === null || trim($message) === '') ? null : $message;
    }

    /** Variabel template broadcast isolir (tunggakan + link bayar invoice terbaru). */
    private function isolirBroadcastVars(Customer $customer): array
    {
        $customer->loadMissing(['package', 'zone']);
        $unpaid = $customer->invoices()
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->orderByDesc('invoice_date')->get();
        $totalTunggakan = $unpaid->sum(fn($i) => (float) $i->total_amount - (float) $i->paid_amount);
        $latest = $unpaid->first();

        return [
            'nama_pelanggan'    => $customer->name,
            'id_pelanggan'      => $customer->customer_id,
            'alamat'            => $customer->installation_address ?? $customer->address ?? '',
            'no_hp'             => $customer->whatsapp_number ?? '',
            'email'             => $customer->email ?? '',
            'paket'             => $customer->package?->name ?? '',
            'status'            => $customer->status ?? '',
            'zona'              => $customer->zone?->name ?? '',
            'pppoe_username'    => $customer->pppoe_username ?? '',
            'total_tunggakan'   => number_format($totalTunggakan, 0, ',', '.'),
            'jumlah_tagihan'    => (string) $unpaid->count(),
            'nomor_invoice'     => $latest?->invoice_number ?? '',
            'total'             => $latest ? number_format($latest->total_amount, 0, ',', '.') : '',
            'jatuh_tempo'       => $latest?->due_date ? \Carbon\Carbon::parse($latest->due_date)->isoFormat('D MMMM YYYY') : '',
            'link_bayar'        => $latest?->payUrl() ?? '',
            'link_invoice'      => $latest?->publicUrl() ?? '',
            'nama_isp'          => setting('company_name', config('app.name')),
        ];
    }

    public function sendCustomerStatusNotification(Customer $customer, string $type): bool
    {
        $customer->loadMissing(['package', 'zone']);
        $gateway = NotificationChannel::gatewayFor($type);
        $vars    = [
            'nama_pelanggan'    => $customer->name,
            'id_pelanggan'      => $customer->customer_id,
            'alamat'            => $customer->installation_address ?? $customer->address ?? '',
            'no_hp'             => $customer->whatsapp_number ?? '',
            'email'             => $customer->email ?? '',
            'paket'             => $customer->package?->name ?? '',
            'status'            => $customer->status ?? '',
            'tanggal_bergabung' => $customer->join_date ? \Carbon\Carbon::parse($customer->join_date)->isoFormat('D MMMM YYYY') : '',
            'zona'              => $customer->zone?->name ?? '',
            'pppoe_username'    => $customer->pppoe_username ?? '',
            'pppoe_password'    => $customer->pppoe_password ?? '',
            'vlan'              => $customer->vlan ?? '',
            'nama_isp'          => setting('company_name', config('app.name')),
        ];
        if ($this->sendViaResellerGateway($customer, (string) ($customer->whatsapp_number ?? ''), $type, $vars)) {
            return true;
        }
        $message = $this->renderMessage($type, $vars, $gateway);
        if ($message === null) return false;
        return $this->send($customer->whatsapp_number, $message, $gateway, $type, $vars,
            $this->getTemplateButtons($type, $vars),
            $this->getTemplateImage($type, $vars),
            $this->getTemplateFooter($type, $vars),
            $this->getTemplateUseButton($type));
    }

    public function sendTicketNotification(Ticket $ticket): void
    {
        $ticket->loadMissing(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians', 'prospect.package', 'prospect.zone']);
        $this->sendTicketTechNotification($ticket);
        $this->sendTicketCustomerNotification($ticket);
    }

    /**
     * Kirim notifikasi ke teknisi yang ditugaskan.
     * @param array|null $onlyIds Jika diisi, hanya kirim ke teknisi dengan ID tersebut.
     */
    public function sendTicketTechNotification(Ticket $ticket, ?array $onlyIds = null): void
    {
        $ticket->loadMissing(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians', 'prospect.package', 'prospect.zone']);

        $isInstall   = $ticket->type === 'pemasangan';
        $techChannel = $isInstall ? 'ticket_install'      : 'ticket_complaint';
        $techTplType = $isInstall ? 'ticket_install_tech' : 'ticket_assigned';
        $techGateway = NotificationChannel::gatewayFor($techChannel);
        if (!$techGateway) return;

        $vars = $this->buildTicketVars($ticket);

        foreach ($ticket->technicians as $tech) {
            if ($onlyIds !== null && !in_array($tech->id, $onlyIds)) continue;
            $phone = $tech->phone ?? '';
            if (!$phone) continue;

            $techVars = array_merge($vars, ['nama_teknisi' => $tech->name]);
            $message  = $this->renderMessage($techTplType, $techVars, $techGateway);
            if ($message === null) continue;
            $this->send($phone, $message, $techGateway, $techChannel, $techVars,
                $this->getTemplateButtons($techTplType, $techVars),
                $this->getTemplateImage($techTplType, $techVars),
                $this->getTemplateFooter($techTplType, $techVars),
                $this->getTemplateUseButton($techTplType));
        }
    }

    /** Kirim notifikasi ke pelanggan/calon pelanggan terkait tiket. */
    public function sendTicketCustomerNotification(Ticket $ticket): void
    {
        $ticket->loadMissing(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'prospect.package', 'prospect.zone']);

        $isInstall   = $ticket->type === 'pemasangan';
        $custChannel = $isInstall ? 'ticket_install_customer' : 'ticket_complaint_customer';
        $custGateway = NotificationChannel::gatewayFor($custChannel);
        if (!$custGateway) return;

        $vars  = $this->buildTicketVars($ticket);
        $phone = $ticket->customer?->whatsapp_number
              ?? $ticket->prospect?->whatsapp
              ?? '';
        if (!$phone) return;

        $message = $this->renderMessage($custChannel, $vars, $custGateway);
        if ($message === null) return;
        $this->send($phone, $message, $custGateway, $custChannel, $vars,
            $this->getTemplateButtons($custChannel, $vars),
            $this->getTemplateImage($custChannel, $vars),
            $this->getTemplateFooter($custChannel, $vars),
            $this->getTemplateUseButton($custChannel));
    }

    /** Bangun array variabel template untuk tiket (pelanggan atau calon pelanggan). */
    private function buildTicketVars(Ticket $ticket): array
    {
        $c = $ticket->customer;
        $p = $ticket->prospect;

        $priorityLabel = match($ticket->priority) {
            'low'      => 'Rendah',
            'medium'   => 'Normal',
            'high'     => 'Tinggi',
            'critical' => 'KRITIS',
            default    => $ticket->priority,
        };

        // Semua teknisi yang ditugaskan pada tiket ini (dipisah koma). '-' bila belum ada.
        $teknisiList = $ticket->technicians->pluck('name')->filter()->implode(', ');

        return [
            'nomor_tiket'     => $ticket->ticket_number,
            'judul_gangguan'  => $ticket->title,
            'judul_tiket'     => $ticket->title,
            'teknisi'         => $teknisiList !== '' ? $teknisiList : '-',
            'jenis_gangguan'  => $ticket->complaintType?->name ?? '-',
            'prioritas'       => $priorityLabel,
            'deskripsi'       => $ticket->description ?? '-',
            'waktu_lapor'     => $ticket->created_at->isoFormat('D MMM YYYY, HH:mm'),
            // Data pelanggan / calon pelanggan
            'nama_pelanggan'  => $c?->name ?? $p?->name ?? '-',
            'id_pelanggan'    => $c?->customer_id ?? '-',
            'no_hp_pelanggan' => $c?->whatsapp_number ?? $c?->phone ?? $p?->whatsapp ?? $p?->phone ?? '-',
            'alamat_pasang'   => $c?->installation_address ?? $c?->address ?? $p?->installation_address ?? $p?->address ?? '-',
            'zona'            => $c?->zone?->name ?? $p?->zone?->name ?? '-',
            'paket'           => $c?->package?->name ?? $p?->package?->name ?? '-',
            // Data teknis
            'pppoe_username'  => $c?->pppoe_username ?? $p?->pppoe_username ?? '-',
            'pppoe_password'  => $c?->pppoe_password ?? $p?->pppoe_password ?? '-',
            'vlan'            => $c?->vlan ?? $p?->vlan ?? '-',
            'ip_address'      => $c?->ip_address ?? $p?->ip_address ?? '-',
            'mac_address'     => $c?->mac_address ?? '-',
            // Data lapangan
            'olt_device'      => $c?->oltDevice?->name ?? '-',
            'olt_port'        => $c?->olt_port ?? $p?->olt_port ?? '-',
            'olt_sn'          => $c?->olt_sn ?? '-',
            'odp'             => $c?->odp?->name ?? '-',
            'koordinat'       => ($c?->latitude && $c?->longitude)
                                  ? $c->latitude . ',' . $c->longitude
                                  : (($p?->latitude && $p?->longitude) ? $p->latitude . ',' . $p->longitude : '-'),
            // link_maps: UTAMAKAN link Google Maps ASLI yg di-paste (maps_url),
            // fallback ke link dari koordinat hasil ekstraksi.
            'link_maps'       => ($c?->maps_share_url ?? $p?->maps_share_url) ?: '-',
            'nama_isp'        => setting('company_name', config('app.name')),
        ];
    }

    /**
     * Kirim notifikasi WhatsApp ke teknisi yang ditugaskan pada TIKET PROJECT.
     * @param array|null $onlyIds Jika diisi, hanya kirim ke teknisi dengan ID tersebut.
     */
    public function sendProjectTicketTechNotification(ProjectTicket $project, ?array $onlyIds = null): void
    {
        $project->loadMissing('technicians');

        $channel = 'ticket_project';
        $tplType = 'ticket_project_tech';
        $gateway = NotificationChannel::gatewayFor($channel);
        if (!$gateway) return; // channel dimatikan admin

        $vars = $this->buildProjectTicketVars($project);

        foreach ($project->technicians as $tech) {
            if ($onlyIds !== null && !in_array($tech->id, $onlyIds)) continue;
            $phone = $tech->phone ?? '';
            if (!$phone) continue;

            $techVars = array_merge($vars, ['nama_teknisi' => $tech->name]);
            $message  = $this->renderMessage($tplType, $techVars, $gateway);
            if ($message === null) continue;
            $this->send($phone, $message, $gateway, $channel, $techVars,
                $this->getTemplateButtons($tplType, $techVars),
                $this->getTemplateImage($tplType, $techVars),
                $this->getTemplateFooter($tplType, $techVars),
                $this->getTemplateUseButton($tplType));
        }
    }

    /** Bangun variabel template untuk tiket project. */
    private function buildProjectTicketVars(ProjectTicket $project): array
    {
        $teknisiList = $project->technicians->pluck('name')->filter()->implode(', ');
        $koordinat   = ($project->latitude && $project->longitude)
            ? $project->latitude . ',' . $project->longitude : '-';
        $linkMaps    = ($project->latitude && $project->longitude)
            ? 'https://maps.google.com/?q=' . $project->latitude . ',' . $project->longitude : '-';

        return [
            'nomor_project'  => $project->project_number,
            'nama_project'   => $project->name,
            'jenis_project'  => $project->type_label,
            'prioritas'      => $project->priority_label,
            'status_project' => $project->status_label,
            'lokasi'         => $project->location ?: '-',
            'deskripsi'      => $project->description ?: '-',
            'catatan'        => $project->notes ?: '-',
            'waktu_mulai'    => $project->start_date?->isoFormat('D MMM YYYY, HH:mm') ?? '-',
            'waktu_selesai'  => $project->target_date?->isoFormat('D MMM YYYY, HH:mm') ?? '-',
            'teknisi'        => $teknisiList !== '' ? $teknisiList : '-',
            'koordinat'      => $koordinat,
            'link_maps'      => $linkMaps,
            'nama_isp'       => setting('company_name', config('app.name')),
        ];
    }

    /**
     * Kirim notifikasi WhatsApp ke teknisi yang ditugaskan pada TIKET RELOKASI
     * (channel `ticket_relocation`, template `ticket_relocation_tech`).
     * @param array|null $onlyIds Jika diisi, hanya kirim ke teknisi dengan ID tersebut.
     * @return int Jumlah pesan yang berhasil dikirim.
     */
    public function sendRelocationTicketTechNotification(RelocationTicket $ticket, ?array $onlyIds = null): int
    {
        $channel = 'ticket_relocation';
        $tplType = 'ticket_relocation_tech';
        $gateway = NotificationChannel::gatewayFor($channel);
        if (!$gateway) return 0; // channel dimatikan admin

        $technicians = $this->relocationTechnicians($ticket);
        $vars = $this->buildRelocationTicketVars($ticket, $technicians);
        $sent = 0;

        foreach ($technicians as $tech) {
            if ($onlyIds !== null && !in_array($tech->id, $onlyIds)) continue;
            $phone = $tech->phone ?? '';
            if (!$phone) continue;

            $techVars = array_merge($vars, ['nama_teknisi' => $tech->name]);
            $message  = $this->renderMessage($tplType, $techVars, $gateway);
            if ($message === null) continue;
            $sent += (int) $this->send($phone, $message, $gateway, $channel, $techVars,
                $this->getTemplateButtons($tplType, $techVars),
                $this->getTemplateImage($tplType, $techVars),
                $this->getTemplateFooter($tplType, $techVars),
                $this->getTemplateUseButton($tplType));
        }
        return $sent;
    }

    /** Kirim notifikasi tiket relokasi ke pelanggan (channel & template `ticket_relocation_customer`). */
    public function sendRelocationTicketCustomerNotification(RelocationTicket $ticket): bool
    {
        $type    = 'ticket_relocation_customer';
        $gateway = NotificationChannel::gatewayFor($type);
        if (!$gateway) return false;

        $ticket->loadMissing(['customer.package', 'customer.zone']);
        $phone = $ticket->customer?->whatsapp_number ?? '';
        if (!$phone) return false;

        $vars    = $this->buildRelocationTicketVars($ticket, $this->relocationTechnicians($ticket));
        $message = $this->renderMessage($type, $vars, $gateway);
        if ($message === null) return false;
        return $this->send($phone, $message, $gateway, $type, $vars,
            $this->getTemplateButtons($type, $vars),
            $this->getTemplateImage($type, $vars),
            $this->getTemplateFooter($type, $vars),
            $this->getTemplateUseButton($type));
    }

    /** Teknisi tiket relokasi (technician_ids, fallback technician_id) beserta nomor HP-nya. */
    private function relocationTechnicians(RelocationTicket $ticket)
    {
        $ids = $ticket->technician_ids ?: array_filter([$ticket->technician_id]);
        if (!$ids) return collect();
        $users = \App\Models\User::whereIn('id', $ids)->get(['id', 'name', 'phone']);
        // Urutan sesuai penugasan (teknisi pertama = utama).
        return collect($ids)->map(fn ($id) => $users->firstWhere('id', $id))->filter()->values();
    }

    /** Bangun variabel template untuk tiket relokasi. */
    private function buildRelocationTicketVars(RelocationTicket $ticket, $technicians): array
    {
        $ticket->loadMissing(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp',
            'newOltDevice', 'newOdp', 'newZone', 'newMikrotik']);
        $c = $ticket->customer;

        $coord = fn ($lat, $lng) => ($lat && $lng) ? $lat . ',' . $lng : '-';
        $maps  = fn ($lat, $lng) => ($lat && $lng) ? 'https://maps.google.com/?q=' . $lat . ',' . $lng : '-';

        $perubahan = array_filter([
            $ticket->move_olt      ? 'Pindah OLT' . ($ticket->newOltDevice ? ' (' . $ticket->newOltDevice->name . ')' : '') : null,
            $ticket->move_odp      ? 'Pindah ODP' . ($ticket->newOdp ? ' (' . $ticket->newOdp->name . ')' : '') : null,
            $ticket->move_zone     ? 'Pindah Zona' . ($ticket->newZone ? ' (' . $ticket->newZone->name . ')' : '') : null,
            $ticket->move_mikrotik ? 'Pindah MikroTik' . ($ticket->newMikrotik ? ' (' . $ticket->newMikrotik->name . ')' : '') : null,
        ]);
        $teknisiList = $technicians->pluck('name')->filter()->implode(', ');

        return [
            'nomor_tiket'     => $ticket->ticket_number,
            'status_tiket'    => $ticket->status_label,
            'teknisi'         => $teknisiList !== '' ? $teknisiList : '-',
            'waktu_lapor'     => $ticket->created_at?->isoFormat('D MMM YYYY, HH:mm') ?? '-',
            'catatan'         => $ticket->notes ?: '-',
            // Pelanggan
            'nama_pelanggan'  => $c?->name ?? '-',
            'id_pelanggan'    => $c?->customer_id ?? '-',
            'no_hp_pelanggan' => ($c?->whatsapp_number ?: $c?->phone) ?: '-',
            'paket'           => $c?->package?->name ?? '-',
            'zona'            => $c?->zone?->name ?? '-',
            'pppoe_username'  => $c?->pppoe_username ?? '-',
            // Lokasi lama → baru
            'alamat_lama'     => $ticket->old_address ?: ($c?->installation_address ?? $c?->address ?? '-'),
            'koordinat_lama'  => $coord($ticket->old_latitude, $ticket->old_longitude),
            'link_maps_lama'  => $maps($ticket->old_latitude, $ticket->old_longitude),
            'alamat_baru'     => $ticket->new_address ?: '-',
            'koordinat'       => $coord($ticket->new_latitude, $ticket->new_longitude),
            'link_maps'       => $maps($ticket->new_latitude, $ticket->new_longitude),
            // Data teknis
            'olt_device'      => $c?->oltDevice?->name ?? '-',
            'olt_port'        => $c?->olt_port ?? '-',
            'odp'             => $c?->odp?->name ?? '-',
            'perubahan'       => $perubahan ? implode(', ', $perubahan) : 'Lokasi saja',
            'nama_isp'        => setting('company_name', config('app.name')),
        ];
    }

    public function broadcast(string $message, array $phones): array
    {
        $results = [];
        foreach ($phones as $phone) {
            $results[$phone] = $this->send($phone, $message);
        }
        return $results;
    }

    public function sendManualInvoiceNotification(\App\Models\Invoice $invoice): bool
    {
        $invoice->loadMissing(['customer.zone', 'items']);
        $c       = $invoice->customer;
        $gateway = NotificationChannel::gatewayFor('invoice_manual');
        if (!$gateway) {
            throw new \Exception('Gateway WhatsApp belum dikonfigurasi untuk Invoice Manual. Atur di menu WhatsApp → Konfigurasi Notifikasi.');
        }

        // Buat ringkasan item sebagai teks
        $itemLines = $invoice->items->map(function ($item) {
            $qty   = rtrim(rtrim(number_format($item->quantity, 2, ',', '.'), '0'), ',');
            $price = number_format($item->unit_price, 0, ',', '.');
            $total = number_format($item->total_price, 0, ',', '.');
            return "- {$item->description} ({$qty} x Rp {$price}) = Rp {$total}";
        })->implode("\n");

        $vars = [
            'nama_pelanggan'    => $c->name,
            'id_pelanggan'      => $c->customer_id,
            'alamat'            => $c->installation_address ?? $c->address ?? '',
            'no_hp'             => $c->whatsapp_number ?? '',
            'email'             => $c->email ?? '',
            'zona'              => $c->zone?->name ?? '',
            'pppoe_username'    => $c->pppoe_username ?? '',
            'pppoe_password'    => $c->pppoe_password ?? '',
            'vlan'              => $c->vlan ?? '',
            'nomor_invoice'     => $invoice->invoice_number,
            'tanggal_invoice'   => \Carbon\Carbon::parse($invoice->invoice_date)->isoFormat('D MMMM YYYY'),
            'jatuh_tempo'       => \Carbon\Carbon::parse($invoice->due_date)->isoFormat('D MMMM YYYY'),
            'daftar_item'       => $itemLines,
            'subtotal'          => number_format($invoice->subtotal, 0, ',', '.'),
            'pajak'             => number_format($invoice->tax_amount, 0, ',', '.'),
            'total'             => number_format($invoice->total_amount, 0, ',', '.'),
            'link_invoice'      => $invoice->publicUrl(),
            'link_bayar'        => $invoice->payUrl(),
            'catatan'           => $invoice->notes ?? '',
            'nama_isp'          => setting('company_name', config('app.name')),
        ];

        $message = $this->renderMessage('invoice_manual', $vars, $gateway);
        if ($message === null) {
            throw new \Exception('Template WhatsApp "invoice_manual" tidak ditemukan atau tidak aktif. Tambahkan template di menu WhatsApp → Templates.');
        }

        $ok = $this->send($c->whatsapp_number, $message, $gateway, 'invoice_manual', $vars,
            $this->getTemplateButtons('invoice_manual', $vars),
            $this->getTemplateImage('invoice_manual', $vars),
            $this->getTemplateFooter('invoice_manual', $vars),
            $this->getTemplateUseButton('invoice_manual'));

        if (!$ok) {
            $lastLog = \App\Models\WhatsappLog::where('phone', $c->whatsapp_number)->latest()->first();
            throw new \Exception($lastLog?->response ?? 'Gagal mengirim ke gateway. Cek Log WhatsApp.');
        }

        $invoice->update(['wa_notified_at' => now()]);
        return true;
    }

    /**
     * Kirim notifikasi WA ke calon pelanggan yang baru saja submit form public sales.
     * Mengkonfirmasi bahwa data request pemasangan-nya sudah diterima sistem.
     */
    public function sendInstallationRequestReceived(\App\Models\InstallationRequest $req): bool
    {
        $req->loadMissing(['package', 'creator']);

        if (empty($req->whatsapp)) return false;

        $gateway = NotificationChannel::gatewayFor('installation_request_received');
        if (!$gateway) return false;

        $vars = [
            'nama_pelanggan' => $req->name,
            'no_hp'          => $req->whatsapp,
            'nik'            => $req->nik ?? '-',
            'email'          => $req->email ?? '-',
            'alamat'         => $req->address ?? '-',
            'paket'          => $req->package?->name ?? '-',
            // Pendaftaran publik (landing / daftar online) tidak punya sales → "Customer Service".
            'nama_sales'     => $req->creator?->name ?? 'Customer Service',
            'nomor_request'  => '#' . $req->id,
            'tanggal_request'=> $req->created_at?->isoFormat('D MMMM YYYY, HH:mm') ?? now()->isoFormat('D MMMM YYYY, HH:mm'),
            'catatan'        => $req->notes ?? '',
            'nama_isp'       => setting('company_name', config('app.name')),
        ];

        // PENDAFTARAN ONLINE: link lacak status publik (/daftar/status/{token}).
        try {
            $vars['link_status'] = \App\Services\Signup\SignupService::trackUrl($req);
        } catch (\Throwable) {
            $vars['link_status'] = '';
        }

        $message = $this->renderMessage('installation_request_received', $vars, $gateway);
        if ($message === null) return false;

        // Template lama belum memakai {link_status} → tambahkan baris link di akhir pesan.
        if ($message !== '' && $vars['link_status'] !== '' && !str_contains($message, $vars['link_status'])) {
            $message .= "\n\n🔎 Pantau status pendaftaran Anda:\n" . $vars['link_status'];
        }

        return $this->send($req->whatsapp, $message, $gateway, 'installation_request_received', $vars,
            $this->getTemplateButtons('installation_request_received', $vars),
            $this->getTemplateImage('installation_request_received', $vars),
            $this->getTemplateFooter('installation_request_received', $vars),
            $this->getTemplateUseButton('installation_request_received'));
    }

    // ── Kirim ke GRUP WhatsApp (Notifikasi Grup) ─────────────────────────────
    // Provider yang mendukung grup:
    //  - local  : gateway Baileys bawaan (services.wa_gateway) — POST /api/send dgn JID grup.
    //  - pgtwa  : sesi gateway Baileys yang terdaftar sbg WhatsappGateway (sender_number =
    //             session_id) — POST {base}/send-message dgn number = JID grup.
    //  - fonnte : target = id grup (…@g.us); daftar grup via /get-whatsapp-group.
    // Provider lain (wablas, ultramsg, qiscus, custom) → tidak mendukung grup.
    // Catatan: tidak dicatat ke WhatsappLog (kolom phone varchar(20) terlalu pendek utk
    // JID grup) — pencatatan dilakukan pemanggil (notification_channel_logs).

    private const GROUP_PROVIDERS = ['local', 'pgtwa', 'fonnte'];

    /** Gateway efektif utk grup: gateway diberikan → itu; null → default; tak ada default → local. */
    private function groupGateway(?WhatsappGateway $gateway): ?WhatsappGateway
    {
        return $gateway ?? WhatsappGateway::getDefault();
    }

    private function groupProvider(?WhatsappGateway $gateway): string
    {
        $gw = $this->groupGateway($gateway);
        return $gw ? (string) $gw->provider : 'local';
    }

    public function supportsGroups(?WhatsappGateway $gateway): bool
    {
        return in_array($this->groupProvider($gateway), self::GROUP_PROVIDERS, true);
    }

    private static function isGroupJid(string $jid): bool
    {
        return (bool) preg_match('/^[0-9]+(-[0-9]+)?@g\.us$/', $jid);
    }

    /** Session lokal: argumen → extra.session_id gateway (mis. dari forReseller) → null (sesi connected pertama). */
    private function groupSessionId(?WhatsappGateway $gw, ?string $sessionId): ?string
    {
        $sid = $sessionId ?: (is_array($gw?->extra) ? ($gw->extra['session_id'] ?? null) : null);
        return $sid ? (string) $sid : null;
    }

    private function unsupportedGroupException(string $provider): \Exception
    {
        return new \Exception("Gateway WhatsApp \"{$provider}\" tidak mendukung pengiriman ke grup. Gunakan gateway Lokal (Baileys) atau Fonnte.");
    }

    private function fonnteBase(WhatsappGateway $gw): string
    {
        $u = parse_url((string) $gw->api_url);
        return !empty($u['host'])
            ? (($u['scheme'] ?? 'https') . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : ''))
            : 'https://api.fonnte.com';
    }

    /** [base URL tanpa suffix /send*, api key] utk gateway pgtwa (sama dgn sendPgtwa). */
    private function pgtwaBase(WhatsappGateway $gw): array
    {
        $rawUrl = setting('wa_gateway_url') ?: $gw->api_url ?: '';
        $apiKey = setting('wa_gateway_key') ?: $gw->api_key ?: '';
        if (!$rawUrl) throw new \Exception('PGTWA: URL gateway belum dikonfigurasi.');
        if (!$apiKey) throw new \Exception('PGTWA: API key gateway belum dikonfigurasi.');
        return [rtrim(preg_replace('#/send(-\w+)?$#i', '', rtrim($rawUrl, '/')), '/'), $apiKey];
    }

    private static function httpErr(string $label, $r): \Exception
    {
        return new \Exception($label . ' HTTP ' . $r->status() . ': ' . mb_strimwidth((string) $r->body(), 0, 300, '…'));
    }

    /**
     * Kirim teks ke grup WhatsApp. Lempar \Exception bila gagal (pesan berbahasa Indonesia).
     * $gateway null → gateway default (tanpa default → gateway lokal). $sessionId utk
     * local/pgtwa (null → extra.session_id / sender_number gateway → sesi connected pertama).
     */
    public function sendToGroup(string $groupJid, string $message, ?WhatsappGateway $gateway = null, ?string $sessionId = null): bool
    {
        $groupJid = trim($groupJid);
        if (!self::isGroupJid($groupJid)) {
            throw new \Exception("ID grup WhatsApp tidak valid: \"{$groupJid}\" (format: 120363xxxx@g.us).");
        }
        if (trim($message) === '') throw new \Exception('Pesan kosong.');

        $gw       = $this->groupGateway($gateway);
        $provider = $gw ? (string) $gw->provider : 'local';

        switch ($provider) {
            case 'local':
                $this->sendLocal($groupJid, $message, $this->groupSessionId($gw, $sessionId));
                return true;

            case 'pgtwa':
                [$base, $apiKey] = $this->pgtwaBase($gw);
                $r = Http::withHeaders(['x-api-key' => $apiKey])->timeout(10)->post($base . '/send-message', [
                    'api_key' => $apiKey,
                    'sender'  => $sessionId ?: $gw->sender_number,
                    'phone'   => $groupJid,
                    'number'  => $groupJid,
                    'message' => $message,
                ]);
                if ($r->failed()) throw self::httpErr('Gateway WA', $r);
                $json = $r->json() ?? [];
                if (!($json['status'] ?? $json['success'] ?? false)) {
                    throw new \Exception($json['msg'] ?? $json['error'] ?? 'Gateway WA: gagal mengirim pesan ke grup.');
                }
                return true;

            case 'fonnte':
                if (!$gw->api_key) throw new \Exception('Fonnte: token API belum dikonfigurasi.');
                $r = Http::withHeaders(['Authorization' => $gw->api_key])->timeout(10)
                    ->post($gw->api_url ?: 'https://api.fonnte.com/send', ['target' => $groupJid, 'message' => $message]);
                if ($r->failed()) throw self::httpErr('Fonnte', $r);
                $json = $r->json() ?? [];
                if (!($json['status'] ?? false)) {
                    $reason = $json['reason'] ?? $json['detail'] ?? $json['message'] ?? 'gagal mengirim pesan ke grup.';
                    throw new \Exception('Fonnte: ' . (is_string($reason) ? $reason : json_encode($reason)));
                }
                return true;

            default:
                throw $this->unsupportedGroupException($provider);
        }
    }

    /**
     * Daftar grup yang diikuti nomor gateway → [['id'=>'…@g.us','name'=>'…','participants'=>int]].
     * Lempar \Exception bila gateway tidak mendukung / gagal.
     */
    public function listGroups(?WhatsappGateway $gateway = null, ?string $sessionId = null): array
    {
        $gw       = $this->groupGateway($gateway);
        $provider = $gw ? (string) $gw->provider : 'local';

        $normalize = function (array $rows): array {
            $out = [];
            foreach ($rows as $g) {
                if (!is_array($g)) continue;
                $id = (string) ($g['id'] ?? $g['jid'] ?? '');
                if (!self::isGroupJid($id)) continue;
                $p = $g['participants'] ?? $g['size'] ?? 0;
                $out[] = [
                    'id'           => $id,
                    'name'         => (string) ($g['name'] ?? $g['subject'] ?? $id),
                    'participants' => is_array($p) ? count($p) : (int) $p,
                ];
            }
            usort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            return $out;
        };

        $fetchBaileys = function (string $base, string $apiKey, ?string $sid) use ($normalize): array {
            $r = Http::withHeaders(['x-api-key' => $apiKey])->timeout(20)
                ->get($base . '/api/groups', array_filter(['session_id' => $sid]));
            if ($r->status() === 404) throw new \Exception('Gateway WA belum mendukung daftar grup (endpoint /api/groups tidak ada) — perbarui service wa-gateway.');
            if ($r->status() === 503) throw new \Exception('Tidak ada sesi WhatsApp yang terhubung pada gateway.');
            if ($r->failed()) throw self::httpErr('Gateway WA', $r);
            $json = $r->json() ?? [];
            if (!($json['success'] ?? false)) throw new \Exception($json['error'] ?? 'Gagal mengambil daftar grup.');
            return $normalize((array) ($json['groups'] ?? []));
        };

        switch ($provider) {
            case 'local':
                $url = rtrim((string) config('services.wa_gateway.url', 'http://localhost:3001'), '/');
                return $fetchBaileys($url, (string) config('services.wa_gateway.key', ''), $this->groupSessionId($gw, $sessionId));

            case 'pgtwa':
                [$base, $apiKey] = $this->pgtwaBase($gw);
                return $fetchBaileys($base, $apiKey, $sessionId ?: $gw->sender_number);

            case 'fonnte':
                if (!$gw->api_key) throw new \Exception('Fonnte: token API belum dikonfigurasi.');
                $base = $this->fonnteBase($gw);
                $get = function () use ($gw, $base) {
                    $r = Http::withHeaders(['Authorization' => $gw->api_key])->timeout(20)->post($base . '/get-whatsapp-group');
                    if ($r->failed()) throw self::httpErr('Fonnte', $r);
                    return $r->json() ?? [];
                };
                $json = $get();
                if (empty($json['data'])) {
                    // Daftar grup Fonnte perlu di-refresh dulu (fetch-group), lalu ambil ulang.
                    Http::withHeaders(['Authorization' => $gw->api_key])->timeout(20)->post($base . '/fetch-group');
                    $json = $get();
                }
                if (!($json['status'] ?? false) && empty($json['data'])) {
                    $reason = $json['reason'] ?? $json['detail'] ?? 'gagal mengambil daftar grup.';
                    throw new \Exception('Fonnte: ' . (is_string($reason) ? $reason : json_encode($reason)));
                }
                return $normalize((array) ($json['data'] ?? []));

            default:
                throw $this->unsupportedGroupException($provider);
        }
    }

    /**
     * Gateway WA milik reseller (Reseller::whatsapp_gateway_config {provider, token, sender})
     * sbg WhatsappGateway TRANSIENT (tidak disimpan, id null) utk sendToGroup/listGroups/
     * supportsGroups. Return null bila reseller belum mengatur gateway (→ WA grup tidak tersedia).
     *  - provider local  → gateway Baileys bersama, sesi milik reseller sendiri
     *                      (ResellerWaSession::sessionId, "reseller-…") via extra.session_id.
     *  - provider fonnte → token reseller, https://api.fonnte.com/send.
     *  - provider lain   → dikembalikan apa adanya; supportsGroups() = false.
     */
    public static function forReseller(\App\Models\Reseller $r): ?WhatsappGateway
    {
        $cfg      = (array) ($r->whatsapp_gateway_config ?? []);
        $provider = strtolower(trim((string) ($cfg['provider'] ?? '')));
        if ($provider === '') return null;

        $gw = new WhatsappGateway();
        $gw->forceFill([
            'name'          => 'WA Mitra ' . ($r->name ?? ('#' . $r->id)),
            'provider'      => $provider,
            'api_url'       => match ($provider) {
                'fonnte' => 'https://api.fonnte.com/send',
                'local'  => rtrim((string) config('services.wa_gateway.url', 'http://localhost:3001'), '/'),
                default  => null,
            },
            'api_key'       => $provider === 'local' ? (string) config('services.wa_gateway.key', '') : ($cfg['token'] ?? null),
            'sender_number' => $cfg['sender'] ?? null,
            'extra'         => $provider === 'local'
                ? ['session_id' => ResellerWaSession::sessionId($r), 'reseller_id' => $r->id]
                : ['reseller_id' => $r->id],
            'is_active'     => true,
            'is_default'    => false,
        ]);
        return $gw;
    }
}
