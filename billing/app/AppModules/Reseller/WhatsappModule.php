<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\ResellerPortalController;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Integrasi → WhatsApp Gateway (ResellerPortalController::whatsappGatewayConfig).
 * Satu baris = akun reseller. Aksi "Ubah Gateway" (whatsapp.save: provider/token/sender) dan
 * "Template Pesan" (whatsapp.templates.save: templates[jenis]). Provider `local` = sesi WhatsApp milik
 * mitra sendiri (ResellerWaSession, sesi `reseller-*`): status ditampilkan di detail, aksi "Logout WhatsApp"
 * (whatsapp.local-logout). Scan QR tetap lewat portal web (HP tidak bisa memindai QR di layarnya sendiri).
 */
class WhatsappModule extends ResellerModule
{
    public const PROVIDERS = [
        'fonnte' => 'Fonnte', 'wablas' => 'Wablas', 'wablast' => 'Wablast', 'starsender' => 'Starsender',
        'zenziva' => 'Zenziva', 'ruangwa' => 'RuangWA', 'local' => 'Local Gateway (self-hosted)',
    ];

    public function key(): string { return 'reseller-whatsapp'; }
    public function menuRoutes(): array { return ['reseller.whatsapp']; }
    public function title(): string { return 'WhatsApp Gateway'; }
    public function icon(): string { return 'fa-brands fa-whatsapp'; }

    public function query(User $user, Request $request): Builder
    {
        return Reseller::whereKey($this->rid($user));
    }

    private static function cfg(Model $m): array
    {
        return (array) ($m->whatsapp_gateway_config ?? []);
    }

    /** Jenis template + default — dari ResellerPortalController::templateTypes() (private). */
    private function templateTypes(): array
    {
        $c = app(ResellerPortalController::class);
        return \Closure::bind(function () { return $this->templateTypes(); }, $c, ResellerPortalController::class)();
    }

    public function row(Model $m): array
    {
        $c = self::cfg($m);
        return [
            'id'       => $m->id,
            'title'    => 'WhatsApp Gateway',
            'subtitle' => isset($c['provider']) ? (self::PROVIDERS[$c['provider']] ?? $c['provider']) . (isset($c['sender']) ? ' · ' . $c['sender'] : '') : 'Belum dikonfigurasi',
            'badge'    => !empty($c['provider']) ? ['label' => 'Terkonfigurasi', 'tone' => 'success'] : ['label' => 'Belum diatur', 'tone' => 'neutral'],
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('wa_provider', 'Provider')->type('select')->options(self::PROVIDERS)->value(fn ($m) => self::cfg($m)['provider'] ?? null),
            Field::make('wa_token', 'API Token')->value(function ($m) {
                $t = (string) (self::cfg($m)['token'] ?? '');
                return $t === '' ? null : str_repeat('•', 4) . substr($t, -4);
            }),
            Field::make('wa_sender', 'Nomor Pengirim')->value(fn ($m) => self::cfg($m)['sender'] ?? null),
            Field::make('wa_customer_notif', 'Notif Pelanggan dari WA Ini')->type('toggle')
                ->value(fn ($m) => !empty(self::cfg($m)['customer_notif'])),
        ];
    }

    private static function isLocal(?Model $m): bool
    {
        return $m && (self::cfg($m)['provider'] ?? '') === 'local';
    }

    /** Status sesi WA milik mitra (provider local) — gateway mati → 'unreachable', tidak melempar. */
    private static function localStatus(Model $m): array
    {
        try {
            if ($m instanceof Reseller && class_exists(\App\Services\ResellerWaSession::class)) {
                return (array) \App\Services\ResellerWaSession::status($m);
            }
        } catch (\Throwable) {}
        return ['status' => 'unreachable', 'phone' => null, 'label' => 'Gateway tidak dapat dihubungi', 'connected' => false];
    }

    public function detail(Model $m): array
    {
        $stored = (array) ($m->whatsapp_templates ?? []);
        $tpl = [];
        foreach ($this->templateTypes() as $k => $meta) {
            $tpl[] = self::line($meta['label'], $stored[$k] ?? null, isset($stored[$k]) ? 'Kustom' : 'Default');
        }
        $sections = [];
        if (self::isLocal($m)) {
            $st = self::localStatus($m);
            $connected = !empty($st['connected']);
            $sections[] = ['title' => 'Status WhatsApp Mitra', 'fields' => [
                self::line('Status', $st['status'] ?? null, (string) ($st['label'] ?? ($st['status'] ?? '-'))),
                self::line('Nomor Terhubung', $st['phone'] ?? null),
                self::line('Hubungkan', null, $connected
                    ? 'Sudah terhubung. Untuk ganti nomor: Logout WhatsApp lalu scan QR lagi lewat portal web.'
                    : 'Scan QR lewat portal web (Portal Reseller → Integrasi → WhatsApp Gateway) memakai WhatsApp di HP yang akan dipakai.'),
            ]];
        }
        $sections[] = ['title' => 'Template Pesan', 'fields' => $tpl];
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => $sections];
    }

    public function actions(): array
    {
        $types = $this->templateTypes();
        $tplFields = [];
        foreach ($types as $k => $meta) {
            $tplFields[] = Field::make('tpl_' . $k, $meta['label'])->type('textarea')->max(4000)
                ->help($meta['desc'] . ' Variabel: ' . implode(', ', array_map(fn ($v) => '{' . $v . '}', $meta['vars'])));
        }

        return [
            // Form config-whatsapp: wa_provider, wa_token, wa_sender (kosong = dihapus, sama dengan web),
            // + customer_notif (kirim notif pelanggan milik mitra dari WA ini; default mati).
            Action::make('edit', 'Ubah Gateway')->route('reseller.whatsapp.save')->icon('fa-pen')->params(fn () => [])
                ->fields($this->prefill([
                    Field::make('wa_provider', 'Provider')->type('select')->options(self::PROVIDERS),
                    Field::make('wa_token', 'API Token')->max(255),
                    Field::make('wa_sender', 'Nomor Pengirim')->max(50)->help('Provider Local: boleh dikosongkan — nomor mengikuti WhatsApp yang di-scan lewat portal web.'),
                    Field::make('wa_customer_notif', 'Kirim notifikasi pelanggan saya dari WhatsApp ini')->type('toggle')
                        ->help('Bila aktif & terhubung, notifikasi pelanggan Anda dikirim dari nomor ini; gagal → lewat WhatsApp ISP.'),
                ], fn ($m) => [
                    'wa_provider' => self::cfg($m)['provider'] ?? null, 'wa_token' => self::cfg($m)['token'] ?? null,
                    'wa_sender' => self::cfg($m)['sender'] ?? null, 'wa_customer_notif' => !empty(self::cfg($m)['customer_notif']),
                ]))
                ->input(function ($m, array $data) {
                    // Nama input web: customer_notif (checkbox) — dikirim '1'/'0'.
                    if (!array_key_exists('wa_customer_notif', $data)) return [];
                    $on = filter_var($data['wa_customer_notif'], FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
                    return ['customer_notif' => $on, 'wa_customer_notif' => $on];
                }),
            // Logout sesi WA milik mitra (provider local; sesi ISP tidak tersentuh). Scan ulang QR lewat portal web.
            Action::make('local_logout', 'Logout WhatsApp')->route('reseller.whatsapp.local-logout')->icon('fa-right-from-bracket')->tone('danger')
                ->params(fn () => [])
                ->confirm('Logout WhatsApp mitra dari gateway? Untuk menghubungkan lagi, scan QR lewat portal web.')
                ->visible(fn ($m) => $m === null || self::isLocal($m)),
            // Form config-wa-templates: textarea templates[jenis]; kosong = pakai default.
            Action::make('templates', 'Template Pesan')->route('reseller.whatsapp.templates.save')->icon('fa-message')->tone('neutral')->params(fn () => [])
                ->fields($this->prefill($tplFields, function ($m) use ($types) {
                    $stored = (array) ($m->whatsapp_templates ?? []);
                    $out = [];
                    foreach ($types as $k => $meta) $out['tpl_' . $k] = $stored[$k] ?? $meta['default'];
                    return $out;
                }))
                ->input(function ($m, array $data) use ($types) {
                    $tpl = [];
                    foreach ($types as $k => $_) {
                        if (array_key_exists('tpl_' . $k, $data)) $tpl[$k] = (string) $data['tpl_' . $k];
                    }
                    return ['templates' => $tpl];
                }),
        ];
    }
}
