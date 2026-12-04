<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\PartnerApi\ApiKey;
use App\Support\Features\PartnerApi\ApiLog;
use App\Support\Features\PartnerApi\PartnerApi;
use App\Support\Features\PartnerApi\UrlGuard;
use App\Support\Features\PartnerApi\Webhook;
use App\Support\Features\PartnerApi\WebhookDelivery;
use App\Support\Features\PartnerApi\Webhooks;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Admin: Integrasi Mitra — kunci API (buat/ubah/putar/cabut; kunci asli tampil SEKALI), webhook keluar (CRUD,
 * kirim tes, putar secret), log pengiriman (kirim ulang), log permintaan API, pengaturan, dokumentasi.
 * Permission: partner-api.index (lihat); aksi tulis wajib partner-api.index.edit (menu.access + dicek ulang di sini).
 * Data = koneksi default (perusahaan aktif); kunci & webhook milik perusahaan tempat dibuat.
 */
class PartnerApiAdminController extends Controller
{
    private const TABS = ['keys', 'webhooks', 'deliveries', 'logs', 'settings'];

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, PartnerApi::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Integrasi Mitra.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Integrasi Mitra belum ada. Jalankan php artisan migrate.');
    }

    private function back(string $tab, string $type, string $message)
    {
        return redirect()->route('partner-api.index', ['tab' => $tab])->with($type, $message);
    }

    // ── Halaman ──────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        if (!PartnerApi::ready()) return $this->notReady();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'keys';

        $data = [
            'tab'       => $tab,
            'settings'  => PartnerApi::settings(),
            'canManage' => $this->canManage(),
            'keys'      => ApiKey::orderByDesc('id')->get(),
            'webhooks'  => Webhook::orderByDesc('id')->get(),
            'newKey'    => session('partner_new_key'),
            'newSecret' => session('partner_new_secret'),
            'counts'    => [
                'keys'     => ApiKey::where('is_active', true)->count(),
                'webhooks' => Webhook::where('is_active', true)->count(),
                'pending'  => WebhookDelivery::where('status', 'pending')->count(),
                'failed24' => WebhookDelivery::where('status', 'failed')->where('updated_at', '>=', now()->subDay())->count(),
                'req24'    => ApiLog::where('created_at', '>=', now()->subDay())->count(),
            ],
        ];

        if ($tab === 'deliveries') {
            $q = WebhookDelivery::query()->with('webhook:id,name,url');
            if ($request->filled('status') && isset(WebhookDelivery::STATUSES[$request->query('status')])) $q->where('status', $request->query('status'));
            if ($request->filled('event')) $q->where('event', (string) $request->query('event'));
            if ($request->filled('webhook')) $q->where('webhook_id', (int) $request->query('webhook'));
            $data['deliveries'] = $q->orderByDesc('id')->paginate(50)->withQueryString();
        }
        if ($tab === 'logs') {
            $q = ApiLog::query();
            if ($request->filled('key')) $q->where('key_id', (int) $request->query('key'));
            if ($request->filled('status')) {
                $s = (string) $request->query('status');
                $s === 'error' ? $q->where('status', '>=', 400) : $q->where('status', '<', 400);
            }
            $data['logs'] = $q->orderByDesc('id')->paginate(50)->withQueryString();
        }

        return view('features.partner-api.index', $data);
    }

    public function docs()
    {
        return view('features.partner-api.docs', ['public' => false, 'baseUrl' => url('/api/partner/v1')]);
    }

    public function publicDocs()
    {
        abort_unless(PartnerApi::enabled(), 404);
        return view('features.partner-api.docs-public', ['public' => true, 'baseUrl' => url('/api/partner/v1')]);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate([
            'partner_api_rate_limit'       => 'nullable|integer|min:1|max:6000',
            'partner_api_log_days'         => 'nullable|integer|min:1|max:365',
            'partner_webhook_max_attempts' => 'nullable|integer|min:1|max:10',
            'partner_webhook_timeout'      => 'nullable|integer|min:2|max:30',
            'partner_webhook_log_days'     => 'nullable|integer|min:1|max:365',
        ]);
        PartnerApi::saveSettings([
            'partner_api_enabled'           => $request->boolean('partner_api_enabled') ? '1' : '0',
            'partner_api_rate_limit'        => $request->input('partner_api_rate_limit', 60),
            'partner_api_log_days'          => $request->input('partner_api_log_days', 30),
            'partner_webhook_max_attempts'  => $request->input('partner_webhook_max_attempts', 6),
            'partner_webhook_timeout'       => $request->input('partner_webhook_timeout', 10),
            'partner_webhook_allow_private' => $request->boolean('partner_webhook_allow_private') ? '1' : '0',
            'partner_webhook_log_days'      => $request->input('partner_webhook_log_days', 30),
        ]);
        return $this->back('settings', 'success', 'Pengaturan Integrasi Mitra disimpan.');
    }

    // ── Kunci API ────────────────────────────────────────────────────────────
    private function keyRules(): array
    {
        return [
            'name'         => 'required|string|max:120',
            'scopes'       => 'required|array|min:1',
            'scopes.*'     => 'string|in:' . implode(',', array_keys(PartnerApi::SCOPES)),
            'ip_allowlist' => 'nullable|string|max:2000',
            'rate_limit'   => 'nullable|integer|min:0|max:6000',
            'expires_at'   => 'nullable|date',
            'note'         => 'nullable|string|max:255',
        ];
    }

    private function expiry(Request $request): ?Carbon
    {
        return $request->filled('expires_at') ? Carbon::parse((string) $request->input('expires_at'))->endOfDay() : null;
    }

    public function storeKey(Request $request)
    {
        $this->authorizeManage();
        if (!PartnerApi::ready()) return $this->notReady();
        $data = $request->validate($this->keyRules(), ['scopes.required' => 'Pilih minimal satu scope.']);
        [$key, $plain] = PartnerApi::createKey([
            'name'         => $data['name'],
            'scopes'       => $data['scopes'],
            'ip_allowlist' => $data['ip_allowlist'] ?? null,
            'rate_limit'   => (int) ($data['rate_limit'] ?? 0),
            'expires_at'   => $this->expiry($request),
            'note'         => $data['note'] ?? null,
            'created_by'   => auth()->id(),
        ]);
        return redirect()->route('partner-api.index', ['tab' => 'keys'])
            ->with('success', "Kunci API \"{$key->name}\" dibuat. Salin sekarang — kunci tidak akan ditampilkan lagi.")
            ->with('partner_new_key', ['name' => $key->name, 'key' => $plain]);
    }

    public function updateKey(Request $request, int $key)
    {
        $this->authorizeManage();
        $k = ApiKey::findOrFail($key);
        $data = $request->validate($this->keyRules());
        $k->fill([
            'name'         => $data['name'],
            'scopes'       => PartnerApi::normalizeScopes($data['scopes']),
            'ip_allowlist' => PartnerApi::cleanAllowlist($data['ip_allowlist'] ?? null),
            'rate_limit'   => (int) ($data['rate_limit'] ?? 0),
            'expires_at'   => $this->expiry($request),
            'note'         => $data['note'] ?? null,
            'is_active'    => $request->boolean('is_active'),
        ])->save();
        return $this->back('keys', 'success', "Kunci API \"{$k->name}\" diperbarui.");
    }

    public function rotateKey(int $key)
    {
        $this->authorizeManage();
        $k = ApiKey::findOrFail($key);
        $plain = PartnerApi::rotateKey($k);
        return redirect()->route('partner-api.index', ['tab' => 'keys'])
            ->with('success', "Kunci API \"{$k->name}\" diganti. Kunci lama langsung tidak berlaku.")
            ->with('partner_new_key', ['name' => $k->name, 'key' => $plain]);
    }

    public function destroyKey(int $key)
    {
        $this->authorizeManage();
        $k = ApiKey::findOrFail($key);
        $name = $k->name;
        $k->delete();
        return $this->back('keys', 'success', "Kunci API \"{$name}\" dicabut (dihapus).");
    }

    // ── Webhook ──────────────────────────────────────────────────────────────
    private function webhookData(Request $request): array
    {
        $data = $request->validate([
            'name'     => 'required|string|max:120',
            'url'      => 'required|string|max:500',
            'events'   => 'required|array|min:1',
            'events.*' => 'string|in:' . implode(',', array_keys(PartnerApi::EVENTS)),
        ], ['events.required' => 'Pilih minimal satu event.']);
        if ($err = UrlGuard::formatError((string) $data['url'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['url' => $err]);
        }
        $data['events'] = array_values(array_intersect(array_keys(PartnerApi::EVENTS), $data['events']));
        $data['url'] = trim((string) $data['url']);
        return $data;
    }

    /** Peringatan (tidak menolak simpan) bila URL saat ini akan diblokir proteksi SSRF. */
    private function ssrfWarning(string $url): ?string
    {
        $g = UrlGuard::check($url);
        return $g['ok'] ? null : 'Perhatian: ' . $g['error'] . ' Pengiriman ke URL ini akan gagal.';
    }

    public function storeWebhook(Request $request)
    {
        $this->authorizeManage();
        if (!PartnerApi::ready()) return $this->notReady();
        $data = $this->webhookData($request);
        $secret = Webhooks::generateSecret();
        $hook = Webhook::create([
            'name' => $data['name'], 'url' => $data['url'], 'events' => $data['events'], 'secret' => $secret,
            'is_active' => true, 'created_by' => auth()->id(),
        ]);
        Webhooks::flushCache();
        $redirect = redirect()->route('partner-api.index', ['tab' => 'webhooks'])
            ->with('success', "Webhook \"{$hook->name}\" dibuat. Simpan secret-nya sekarang — tidak akan ditampilkan lagi.")
            ->with('partner_new_secret', ['name' => $hook->name, 'secret' => $secret]);
        if ($w = $this->ssrfWarning($hook->url)) $redirect->with('error', $w);
        return $redirect;
    }

    public function updateWebhook(Request $request, int $webhook)
    {
        $this->authorizeManage();
        $hook = Webhook::findOrFail($webhook);
        $data = $this->webhookData($request);
        $hook->fill(['name' => $data['name'], 'url' => $data['url'], 'events' => $data['events'], 'is_active' => $request->boolean('is_active')])->save();
        Webhooks::flushCache();
        $redirect = $this->back('webhooks', 'success', "Webhook \"{$hook->name}\" diperbarui.");
        if ($w = $this->ssrfWarning($hook->url)) $redirect->with('error', $w);
        return $redirect;
    }

    public function rotateSecret(int $webhook)
    {
        $this->authorizeManage();
        $hook = Webhook::findOrFail($webhook);
        $secret = Webhooks::generateSecret();
        $hook->secret = $secret;
        $hook->save();
        return redirect()->route('partner-api.index', ['tab' => 'webhooks'])
            ->with('success', "Secret webhook \"{$hook->name}\" diganti. Perbarui di sisi mitra — secret lama tidak berlaku.")
            ->with('partner_new_secret', ['name' => $hook->name, 'secret' => $secret]);
    }

    public function testWebhook(int $webhook)
    {
        $this->authorizeManage();
        $hook = Webhook::findOrFail($webhook);
        $d = Webhooks::sendTest($hook);
        return $d->status === 'sent'
            ? $this->back('webhooks', 'success', "Tes terkirim ke \"{$hook->name}\" — HTTP {$d->response_status} ({$d->duration_ms} ms).")
            : $this->back('webhooks', 'error', "Tes ke \"{$hook->name}\" gagal: " . ($d->error ?: 'HTTP ' . $d->response_status));
    }

    public function destroyWebhook(int $webhook)
    {
        $this->authorizeManage();
        $hook = Webhook::findOrFail($webhook);
        $name = $hook->name;
        WebhookDelivery::where('webhook_id', $hook->id)->where('status', 'pending')
            ->update(['status' => 'failed', 'error' => 'Webhook dihapus.', 'next_attempt_at' => null, 'updated_at' => now()]);
        $hook->delete();
        Webhooks::flushCache();
        return $this->back('webhooks', 'success', "Webhook \"{$name}\" dihapus.");
    }

    // ── Pengiriman ───────────────────────────────────────────────────────────
    public function delivery(int $delivery)
    {
        $d = WebhookDelivery::with('webhook:id,name,url')->findOrFail($delivery);
        return view('features.partner-api.delivery', ['d' => $d, 'canManage' => $this->canManage()]);
    }

    public function retryDelivery(int $delivery)
    {
        $this->authorizeManage();
        $d = WebhookDelivery::findOrFail($delivery);
        if ($d->status === 'sent') return $this->back('deliveries', 'error', 'Pengiriman ini sudah terkirim.');
        $r = Webhooks::retry($d);
        $d->refresh();
        return match ($r) {
            'sent'  => $this->back('deliveries', 'success', "Pengiriman #{$d->id} terkirim (HTTP {$d->response_status})."),
            'retry' => $this->back('deliveries', 'error', "Pengiriman #{$d->id} gagal lagi: {$d->error}. Dijadwalkan ulang otomatis."),
            default => $this->back('deliveries', 'error', "Pengiriman #{$d->id} gagal: {$d->error}"),
        };
    }
}
