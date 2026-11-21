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
 * Portal Reseller → Integrasi → Telegram Bot (ResellerTelegramController, route reseller.telegram*).
 * Satu baris = akun reseller. Mitra memasang bot Telegram miliknya sendiri (token @BotFather); pelanggan &
 * teknisi menautkan Telegram lewat deep link t.me/<bot>?start=<kode> (dibuat di portal web → Telegram Bot →
 * Tautan). Aksi: "Ubah Bot" (telegram.save: token/enabled/customer_notif/teknisi_notif — token kosong =
 * pertahankan token lama), "Template Pesan" (telegram.templates.save: templates[jenis]), "Sinkronkan"
 * (telegram.sync: ambil update bot / proses /start) dan "Kirim Tes" (telegram.test).
 */
class TelegramModule extends ResellerModule
{
    public function key(): string { return 'reseller-telegram'; }
    public function menuRoutes(): array { return ['reseller.telegram']; }
    public function title(): string { return 'Telegram Bot'; }
    public function icon(): string { return 'fa-brands fa-telegram'; }

    public function query(User $user, Request $request): Builder
    {
        return Reseller::whereKey($this->rid($user));
    }

    private static function cfg(Model $m): array
    {
        return (array) ($m->telegram_bot_config ?? []);
    }

    private static function hasToken(?Model $m): bool
    {
        return $m && trim((string) (self::cfg($m)['token'] ?? '')) !== '';
    }

    private static function isActive(Model $m): bool
    {
        return !empty(self::cfg($m)['enabled']) && self::hasToken($m);
    }

    /** Jenis template + default — sama dengan template WA (ResellerTelegram::templateTypes / controller portal). */
    private function templateTypes(): array
    {
        try {
            if (class_exists(\App\Services\ResellerTelegram::class) && method_exists(\App\Services\ResellerTelegram::class, 'templateTypes')) {
                $types = (array) \App\Services\ResellerTelegram::templateTypes();
                if ($types) return $types;
            }
        } catch (\Throwable) {}
        $c = app(ResellerPortalController::class);
        return \Closure::bind(function () { return $this->templateTypes(); }, $c, ResellerPortalController::class)();
    }

    /** Jumlah Telegram tertaut per jenis ['customer' => n, 'teknisi' => n] — tabel belum ada → 0. */
    private static function linkCounts(Model $m): array
    {
        $out = ['customer' => 0, 'teknisi' => 0];
        try {
            if (class_exists(\App\Models\ResellerTelegramLink::class)) {
                $rows = \App\Models\ResellerTelegramLink::where('reseller_id', $m->id)
                    ->selectRaw('linkable_type, COUNT(*) as n')->groupBy('linkable_type')->pluck('n', 'linkable_type');
                foreach ($rows as $type => $n) {
                    if (array_key_exists($type, $out)) $out[$type] = (int) $n;
                }
            }
        } catch (\Throwable) {}
        return $out;
    }

    private static function maskToken(Model $m): ?string
    {
        $t = (string) (self::cfg($m)['token'] ?? '');
        return $t === '' ? null : str_repeat('•', 4) . substr($t, -4);
    }

    public function row(Model $m): array
    {
        $c = self::cfg($m);
        $n = self::linkCounts($m);
        $user = (string) ($c['username'] ?? '');
        return [
            'id'       => $m->id,
            'title'    => 'Telegram Bot',
            'subtitle' => self::hasToken($m)
                ? ($user !== '' ? '@' . $user : 'Bot terpasang') . ' · ' . ($n['customer'] + $n['teknisi']) . ' tertaut'
                : 'Belum dikonfigurasi',
            'badge'    => self::isActive($m)
                ? ['label' => 'Aktif', 'tone' => 'success']
                : (self::hasToken($m) ? ['label' => 'Nonaktif', 'tone' => 'warning'] : ['label' => 'Belum diatur', 'tone' => 'neutral']),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('tg_enabled', 'Bot Aktif')->type('toggle')->value(fn ($m) => !empty(self::cfg($m)['enabled'])),
            Field::make('tg_username', 'Username Bot')->value(function ($m) {
                $u = (string) (self::cfg($m)['username'] ?? '');
                return $u === '' ? null : '@' . $u;
            }),
            Field::make('tg_bot_name', 'Nama Bot')->value(fn ($m) => self::cfg($m)['bot_name'] ?? null),
            Field::make('tg_token', 'Token Bot')->value(fn ($m) => self::maskToken($m)),
            Field::make('tg_customer_notif', 'Notif Pelanggan via Telegram')->type('toggle')
                ->value(fn ($m) => !empty(self::cfg($m)['customer_notif'])),
            Field::make('tg_teknisi_notif', 'Notif Teknisi via Telegram')->type('toggle')
                ->value(fn ($m) => !empty(self::cfg($m)['teknisi_notif'])),
        ];
    }

    public function detail(Model $m): array
    {
        $c = self::cfg($m);
        $n = self::linkCounts($m);
        $user = (string) ($c['username'] ?? '');

        $stored = (array) ($m->telegram_templates ?? []);
        $tpl = [];
        foreach ($this->templateTypes() as $k => $meta) {
            $tpl[] = self::line($meta['label'], $stored[$k] ?? null, isset($stored[$k]) ? 'Kustom' : 'Default');
        }

        $sections = [
            ['title' => 'Status Bot', 'fields' => [
                self::line('Status', self::isActive($m) ? 'active' : 'inactive',
                    self::isActive($m) ? 'Aktif' : (self::hasToken($m) ? 'Nonaktif' : 'Belum dikonfigurasi')),
                self::line('Bot', $user !== '' ? 't.me/' . $user : null),
                self::line('Pelanggan Tertaut', $n['customer']),
                self::line('Teknisi Tertaut', $n['teknisi']),
                self::line('Tautkan', null, $user !== ''
                    ? 'Buat link tautan pelanggan/teknisi lewat portal web (Integrasi → Telegram Bot → Tautan). Penerima cukup membuka link lalu menekan Start.'
                    : 'Pasang token bot dari @BotFather lewat "Ubah Bot" terlebih dahulu.'),
            ]],
            ['title' => 'Template Pesan', 'fields' => $tpl],
        ];

        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => $sections];
    }

    public function actions(): array
    {
        $types = $this->templateTypes();
        $tplFields = [];
        foreach ($types as $k => $meta) {
            $tplFields[] = Field::make('tpl_' . $k, $meta['label'])->type('textarea')->max(4000)
                ->help($meta['desc'] . ' Variabel: ' . implode(', ', array_map(fn ($v) => '{' . $v . '}', $meta['vars']))
                    . '. Format *tebal* dan _miring_ didukung.');
        }

        return [
            // Form config-telegram: token (kosong = pertahankan token lama), enabled, customer_notif, teknisi_notif.
            // Token tidak di-prefill (rahasia) — controller memverifikasi token baru lewat getMe.
            Action::make('edit', 'Ubah Bot')->route('reseller.telegram.save')->icon('fa-pen')->params(fn () => [])
                ->fields($this->prefill([
                    Field::make('tg_token', 'Token Bot (@BotFather)')->max(255)->input('token')
                        ->help('Kosongkan untuk mempertahankan token yang tersimpan.'),
                    Field::make('tg_enabled', 'Aktifkan bot')->type('toggle')->input('enabled'),
                    Field::make('tg_customer_notif', 'Kirim notifikasi pelanggan saya via Telegram')->type('toggle')->input('customer_notif')
                        ->help('Dikirim tambahan selain WhatsApp, hanya ke pelanggan yang sudah menautkan Telegram.'),
                    Field::make('tg_teknisi_notif', 'Kirim notifikasi tiket ke teknisi via Telegram')->type('toggle')->input('teknisi_notif')
                        ->help('Hanya ke teknisi yang sudah menautkan Telegram.'),
                ], fn ($m) => [
                    'tg_token' => null,
                    'tg_enabled' => !empty(self::cfg($m)['enabled']),
                    'tg_customer_notif' => !empty(self::cfg($m)['customer_notif']),
                    'tg_teknisi_notif' => !empty(self::cfg($m)['teknisi_notif']),
                ])),
            // Form telegram-templates: textarea templates[jenis]; kosong = pakai default.
            Action::make('templates', 'Template Pesan')->route('reseller.telegram.templates.save')->icon('fa-message')->tone('neutral')->params(fn () => [])
                ->fields($this->prefill($tplFields, function ($m) use ($types) {
                    $stored = (array) ($m->telegram_templates ?? []);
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
            // Ambil update bot sekarang (proses /start & /stop) — biasanya otomatis tiap menit oleh scheduler.
            Action::make('sync', 'Sinkronkan')->route('reseller.telegram.sync')->icon('fa-rotate')->tone('neutral')->params(fn () => [])
                ->visible(fn ($m) => $m === null || self::hasToken($m)),
            // Pesan tes ke Telegram tertaut pertama (atau chat id tertentu).
            Action::make('test', 'Kirim Tes')->route('reseller.telegram.test')->icon('fa-paper-plane')->tone('neutral')->params(fn () => [])
                ->fields([
                    Field::make('tg_chat_id', 'Chat ID (opsional)')->max(40)->input('chat_id')
                        ->help('Kosongkan untuk mengirim ke Telegram tertaut pertama.'),
                ])
                ->visible(fn ($m) => $m === null || self::isActive($m)),
        ];
    }
}
