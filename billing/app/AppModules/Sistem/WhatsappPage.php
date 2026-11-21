<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppPage;
use App\AppModules\Field;
use App\AppModules\Sistem\Support\RawAction;
use App\Models\NotificationChannel;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Models\WhatsappLog;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Sistem → WhatsApp (WhatsappController::index). Statistik log, status gateway lokal + sesi perangkat
 * (WhatsappService::getLocalGatewayStatus, sama dengan web), QR scan (bila status "qr") sebagai blok
 * image, daftar gateway, pengaturan WA, kanal notifikasi, log terbaru. Tulis lewat route web asli:
 * whatsapp.save-settings, whatsapp.send (tes kirim), whatsapp.broadcast, whatsapp.local-setup
 * (daftarkan/restart/logout gateway lokal), whatsapp.save-channels (satu kanal per aksi).
 * Gateway tak terjangkau → blok peringatan, bukan error.
 */
class WhatsappPage extends AppPage
{
    public const SESSION_LABELS = [
        'connected' => 'Online', 'qr' => 'Menunggu Scan', 'initializing' => 'Memulai',
        'authenticated' => 'Autentikasi', 'disconnected' => 'Terputus', 'error' => 'Error', 'offline' => 'Offline',
    ];

    public function key(): string { return 'whatsapp-gateway'; }
    public function menuRoutes(): array { return ['whatsapp.index']; }
    public function title(): string { return 'WhatsApp'; }
    public function icon(): string { return 'fa-brands fa-whatsapp'; }

    private ?array $statusCache = null;

    private function localStatus(): array
    {
        if ($this->statusCache !== null) return $this->statusCache;
        try {
            return $this->statusCache = app(WhatsappService::class)->getLocalGatewayStatus();
        } catch (\Throwable $e) {
            return $this->statusCache = ['status' => 'offline', 'connected' => false, 'error' => $e->getMessage()];
        }
    }

    /** QR data-URL dari gateway (sama dengan WhatsappController::index). */
    private function qrDataUrl(): ?string
    {
        try {
            $url = config('services.wa_gateway.url', 'http://localhost:3001');
            $key = config('services.wa_gateway.key', '');
            $r = Http::withHeaders(['x-api-key' => $key])->timeout(5)->get("{$url}/api/qr");
            $qr = $r->json()['qr'] ?? null;
            return is_string($qr) && $qr !== '' ? $qr : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function settingsValues(): array
    {
        $s = Setting::getGroup('whatsapp_settings');
        return [
            'whatsapp_enabled'       => ($s['whatsapp_enabled']->value ?? '0') == '1',
            'whatsapp_send_invoice'  => ($s['whatsapp_send_invoice']->value ?? '0') == '1',
            'whatsapp_send_reminder' => ($s['whatsapp_send_reminder']->value ?? '0') == '1',
            'whatsapp_reminder_days' => (string) ($s['whatsapp_reminder_days']->value ?? '3'),
            'wa_send_interval'       => (string) ($s['wa_send_interval']->value ?? '2'),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $blocks = [[
            'type' => 'stats', 'items' => [
                ['label' => 'Terkirim', 'value' => $sent = WhatsappLog::where('status', 'sent')->count(), 'display' => self::num($sent), 'icon' => 'fa-check', 'tone' => 'success'],
                ['label' => 'Gagal', 'value' => $failed = WhatsappLog::where('status', 'failed')->count(), 'display' => self::num($failed), 'icon' => 'fa-xmark', 'tone' => 'danger'],
                ['label' => 'Hari Ini', 'value' => $today = WhatsappLog::whereDate('created_at', today())->count(), 'display' => self::num($today), 'icon' => 'fa-calendar-day', 'tone' => 'info'],
                ['label' => 'Gateway Aktif', 'value' => $gw = WhatsappGateway::where('is_active', true)->count(), 'display' => self::num($gw), 'icon' => 'fa-tower-broadcast', 'tone' => 'primary'],
            ],
        ]];

        // ── Gateway lokal ──
        $st = $this->localStatus();
        $status = (string) ($st['status'] ?? 'offline');
        if ($status === 'offline') {
            $blocks[] = ['type' => 'text', 'title' => 'Gateway WhatsApp Lokal', 'tone' => 'warning',
                'text' => 'Tidak bisa terhubung ke server gateway WhatsApp lokal.' . (!empty($st['error']) ? "\n" . mb_strimwidth((string) $st['error'], 0, 200, '…') : '')];
        } else {
            $blocks[] = ['type' => 'kv', 'title' => 'Gateway WhatsApp Lokal', 'items' => [
                ['label' => 'Status', 'display' => self::SESSION_LABELS[$status] ?? ucfirst($status), 'tone' => $status === 'connected' ? 'success' : ($status === 'qr' ? 'warning' : 'danger')],
                ['label' => 'Nomor', 'display' => $st['phone'] ?? '-'],
                ['label' => 'Jumlah Sesi', 'display' => (string) count((array) ($st['sessions'] ?? []))],
            ]];
        }
        if ($status === 'qr' && ($qr = $this->qrDataUrl())) {
            $blocks[] = ['type' => 'image', 'title' => 'Scan QR (WhatsApp → Perangkat Tertaut)', 'url' => $qr, 'height' => 280];
        }
        $sessions = collect((array) ($st['sessions'] ?? []));
        if ($sessions->isNotEmpty()) {
            $blocks[] = ['type' => 'list', 'title' => 'Perangkat / Sesi', 'items' => $sessions->map(fn ($s) => [
                'title'    => (string) ($s['name'] ?? $s['id'] ?? '-'),
                'subtitle' => trim(($s['id'] ?? '') . (!empty($s['phone']) ? ' · ' . $s['phone'] : '')),
                'badge'    => ['label' => self::SESSION_LABELS[$s['status'] ?? ''] ?? (string) ($s['status'] ?? '-'), 'tone' => ($s['status'] ?? '') === 'connected' ? 'success' : 'warning'],
                'icon'     => 'fa-mobile-screen',
            ])->values()->all()];
        }
        $blocks[] = ['type' => 'actions', 'items' => ['local-setup', 'test-send']];

        // ── Gateway terdaftar (sama dengan daftar gateway web: selain qiscus + qiscus terpisah) ──
        $match = function (WhatsappGateway $gw) use ($sessions) {
            $sn = trim((string) ($gw->sender_number ?? '')); $ph = trim((string) ($gw->extra['phone'] ?? '')); $name = trim((string) $gw->name);
            return $sessions->first(fn ($s) => ($sn !== '' && (($s['id'] ?? '') === $sn || ($s['phone'] ?? '') === $sn))
                || ($ph !== '' && (($s['phone'] ?? '') === $ph || ($s['id'] ?? '') === $ph))
                || ($name !== '' && strcasecmp((string) ($s['name'] ?? ''), $name) === 0));
        };
        $blocks[] = ['type' => 'list', 'title' => 'Gateway', 'empty' => 'Belum ada gateway.', 'items' => WhatsappGateway::orderBy('id')->get()->map(function ($gw) use ($match) {
            $num = $gw->provider === 'pgtwa' ? ($gw->extra['phone'] ?? $gw->sender_number) : $gw->sender_number;
            $sess = $gw->provider === 'qiscus' ? null : $match($gw);
            $badge = !$gw->is_active ? ['label' => 'Nonaktif', 'tone' => 'neutral']
                : ($sess ? ['label' => self::SESSION_LABELS[$sess['status'] ?? ''] ?? 'Offline', 'tone' => ($sess['status'] ?? '') === 'connected' ? 'success' : 'warning']
                    : ['label' => 'Aktif', 'tone' => 'success']);
            return [
                'title'    => $gw->name . ($gw->is_default ? ' (Default)' : ''),
                'subtitle' => $gw->provider . ($num ? ' | ' . $num : ''),
                'badge'    => $badge,
                'icon'     => 'fa-brands fa-whatsapp',
            ];
        })->all()];

        // ── Pengaturan ──
        $v = $this->settingsValues();
        $yn = fn (bool $b) => $b ? 'Aktif' : 'Nonaktif';
        $blocks[] = ['type' => 'kv', 'title' => 'Pengaturan WhatsApp', 'items' => [
            ['label' => 'WhatsApp Aktif', 'display' => $yn($v['whatsapp_enabled']), 'tone' => $v['whatsapp_enabled'] ? 'success' : 'neutral'],
            ['label' => 'Kirim Invoice', 'display' => $yn($v['whatsapp_send_invoice']), 'tone' => $v['whatsapp_send_invoice'] ? 'success' : 'neutral'],
            ['label' => 'Kirim Pengingat', 'display' => $yn($v['whatsapp_send_reminder']), 'tone' => $v['whatsapp_send_reminder'] ? 'success' : 'neutral'],
            ['label' => 'Hari Pengingat Sebelum Jatuh Tempo', 'display' => $v['whatsapp_reminder_days']],
            ['label' => 'Jeda Kirim per Invoice', 'display' => $v['wa_send_interval'] . ' detik'],
        ]];
        $blocks[] = ['type' => 'actions', 'items' => ['settings', 'channel', 'broadcast']];

        // ── Kanal notifikasi ──
        $blocks[] = ['type' => 'list', 'title' => 'Kanal Notifikasi', 'empty' => 'Belum ada kanal.', 'items' => NotificationChannel::with('gateway')->orderBy('id')->get()->map(fn ($c) => [
            'title'    => $c->label ?: $c->notification_type,
            'subtitle' => 'Gateway: ' . ($c->gateway?->name ?? 'Default') . ($c->qiscus_template_name ? ' · template ' . $c->qiscus_template_name : ''),
            'badge'    => $c->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
        ])->all()];

        // ── Log terbaru ──
        $blocks[] = ['type' => 'list', 'title' => 'Log Terbaru', 'empty' => 'Belum ada log.', 'items' => WhatsappLog::with('customer:id,name')->latest()->limit(10)->get()->map(fn ($l) => [
            'title'    => ($l->customer->name ?? null) ?: $l->phone,
            'subtitle' => mb_strimwidth((string) $l->message, 0, 120, '…'),
            'meta'     => $l->phone . ' · ' . $l->created_at?->timezone(Field::TZ)->format('d M Y H:i'),
            'badge'    => ['label' => $l->status, 'tone' => $l->status === 'sent' ? 'success' : ($l->status === 'failed' ? 'danger' : 'neutral')],
        ])->all()];

        return $blocks;
    }

    public function actions(): array
    {
        $v = $this->settingsValues();
        return [
            RawAction::make('settings', 'Pengaturan WA')->route('whatsapp.save-settings')->icon('fa-sliders')->global()->params(fn () => [])
                ->fields([
                    Field::make('whatsapp_enabled', 'Aktifkan WhatsApp')->type('toggle')->default($v['whatsapp_enabled']),
                    Field::make('whatsapp_send_invoice', 'Kirim Invoice')->type('toggle')->default($v['whatsapp_send_invoice']),
                    Field::make('whatsapp_send_reminder', 'Kirim Pengingat')->type('toggle')->default($v['whatsapp_send_reminder']),
                    Field::make('whatsapp_reminder_days', 'Hari Pengingat Sebelum Jatuh Tempo')->type('number')->min(0)->max(30)->default($v['whatsapp_reminder_days'])->help('0 = kirim di hari H'),
                    Field::make('wa_send_interval', 'Jeda Kirim per Invoice (detik)')->type('number')->min(0)->max(60)->default($v['wa_send_interval'])->help('Disarankan 1–5 detik'),
                ])
                ->input(function ($m, array $data) use ($v) {
                    $out = [];
                    foreach (['whatsapp_enabled', 'whatsapp_send_invoice', 'whatsapp_send_reminder'] as $k) {
                        $out[$k] = (array_key_exists($k, $data) ? filter_var($data[$k], FILTER_VALIDATE_BOOLEAN) : $v[$k]) ? '1' : '0';
                    }
                    foreach (['whatsapp_reminder_days', 'wa_send_interval'] as $k) {
                        $out[$k] = array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '' ? (string) $data[$k] : $v[$k];
                    }
                    return $out;
                }),
            Action::make('test-send', 'Tes Kirim Pesan')->route('whatsapp.send')->icon('fa-paper-plane')->tone('success')->global()->params(fn () => [])
                ->fields([
                    Field::make('phone', 'Nomor WA')->type('phone')->required()->placeholder('628xxx atau 08xxx'),
                    Field::make('message', 'Pesan')->type('textarea')->required(),
                ]),
            Action::make('broadcast', 'Broadcast Pesan')->route('whatsapp.broadcast')->icon('fa-bullhorn')->tone('warning')->global()->params(fn () => [])
                ->confirm('Kirim broadcast ke semua target?')
                ->fields([
                    Field::make('target', 'Target')->type('select')->required()->default('active')
                        ->options(['active' => 'Pelanggan Aktif', 'suspended' => 'Pelanggan Suspended', 'all' => 'Semua Pelanggan']),
                    Field::make('message', 'Pesan')->type('textarea')->required(),
                ]),
            Action::make('local-setup', 'Gateway Lokal')->route('whatsapp.local-setup')->icon('fa-server')->tone('neutral')->global()->params(fn () => [])
                ->fields([Field::make('action', 'Tindakan')->type('select')->required()
                    ->options(['register' => 'Daftarkan sebagai gateway default', 'restart' => 'Restart gateway', 'logout' => 'Logout WhatsApp'])]),
            RawAction::make('channel', 'Atur Kanal Notifikasi')->route('whatsapp.save-channels')->icon('fa-bell')->tone('neutral')->global()->params(fn () => [])
                ->fields([
                    Field::make('channel_id', 'Kanal')->type('select')->required()
                        ->options(fn () => NotificationChannel::orderBy('id')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label ?: $c->notification_type])->all()),
                    Field::make('gateway_id', 'Gateway')->type('select')->help('Kosongkan = default')
                        ->options(fn () => WhatsappGateway::orderBy('name')->get()->mapWithKeys(fn ($g) => [$g->id => $g->name . ' (' . $g->provider . ')'])->all()),
                    Field::make('is_active', 'Aktif')->type('toggle')->default(true),
                    Field::make('qiscus_template_name', 'Template Qiscus')->help('Diabaikan bila gateway Qiscus (diatur di halaman Qiscus)'),
                ])
                ->input(function ($m, array $data) {
                    $id = (int) ($data['channel_id'] ?? 0);
                    if ($id <= 0) return [];
                    return ['channels' => [$id => [
                        'gateway_id'           => (string) ($data['gateway_id'] ?? ''),
                        'is_active'            => filter_var($data['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                        'qiscus_template_name' => (string) ($data['qiscus_template_name'] ?? ''),
                    ]]];
                }),
        ];
    }
}
